<?php

namespace App\Services\Suite;

use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\DivisionAllocationService;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WaterCatchmentPhase2Service
{
    private function tenantId(): int
    {
        return app(TenantContext::class)->requireId();
    }

    public function slugForTenant(int $tenantId): string
    {
        $company = Company::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
        $base = Str::slug($company?->name ?? 'catchment');

        return ($base ?: 'catchment').'-'.$tenantId;
    }

    public function portalUrl(int $tenantId): string
    {
        return url('/water-portal/'.$this->slugForTenant($tenantId));
    }

    /**
     * Auto-invoice unbilled water meter readings into Betterlink One Accounts Receivable / GL.
     */
    public function billMetersToGl(User $user, ?array $readingIds = null): array
    {
        $tid = $this->tenantId();
        $q = DB::table('water_meter_readings')
            ->join('water_permits', 'water_meter_readings.permit_id', '=', 'water_permits.id')
            ->where('water_meter_readings.tenant_id', $tid)
            ->where('water_meter_readings.billing_status', 'unbilled')
            ->select('water_meter_readings.*', 'water_permits.permit_number', 'water_permits.applicant_name', 'water_permits.division_id');

        if (! empty($readingIds)) {
            $q->whereIn('water_meter_readings.id', array_map('intval', $readingIds));
        }

        $readings = $q->orderBy('water_meter_readings.id')->get();
        $liveGl = $this->isLiveAccountingEnabled($tid);
        $invoiced = 0;
        $glPosted = 0;
        $totalAmount = 0.0;

        foreach ($readings as $r) {
            $amount = round((float) $r->amount_usd, 2);
            if ($amount <= 0) {
                continue;
            }

            $seq = DB::table('water_meter_readings')->where('tenant_id', $tid)->whereNotNull('invoice_ref')->count() + 1;
            $invRef = 'WTR-'.date('Y').'-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
            $journalId = null;

            if ($liveGl) {
                $arAcc = $this->ensureAccount($tid, '1240', 'Water Charges Receivable', 'asset', false);
                $revAcc = $this->ensureAccount($tid, '4200', 'Water Abstraction & Tariff Revenue', 'income', false);

                $batch = app(AccountingLedger::class)->system($user, [
                    'book' => 'live',
                    'branch_id' => (int) Branch::where('tenant_id', $tid)->value('id'),
                    'date' => AccountingLedger::today(),
                    'source_type' => 'water_meter_invoice',
                    'source_id' => $invRef,
                    'reference' => $invRef,
                    'description' => "Water Tariff Invoice {$invRef} — {$r->permit_number} ({$r->applicant_name}, {$r->consumed_ml} ML)",
                    'cashflow' => 'operating',
                    'lines' => [
                        ['account_id' => $arAcc->id, 'debit' => number_format($amount, 2, '.', ''), 'credit' => '0.00'],
                        ['account_id' => $revAcc->id, 'debit' => '0.00', 'credit' => number_format($amount, 2, '.', '')],
                    ],
                ]);
                $journalId = $batch?->id;
                if ($journalId) {
                    $glPosted++;
                    if ($r->division_id) {
                        app(DivisionAllocationService::class)->reallocate($user, 'journal_batches', [$journalId], (int) $r->division_id, 'Water tariff sub-catchment allocation', false);
                    }
                }
            }

            DB::table('water_meter_readings')->where('id', $r->id)->update([
                'billing_status' => 'billed',
                'invoice_ref' => $invRef,
                'journal_batch_id' => $journalId,
                'invoiced_at' => now(),
                'updated_at' => now(),
            ]);

            $invoiced++;
            $totalAmount += $amount;
        }

        Audit::record('water.meters_billed_to_gl', (string) $invoiced, ['total_usd' => round($totalAmount, 2), 'gl_posted' => $glPosted]);

        return [
            'invoiced_count' => $invoiced,
            'gl_posted_count' => $glPosted,
            'total_usd' => round($totalAmount, 2),
            'gl_status' => $liveGl ? 'posted' : 'skipped_no_live_gl',
        ];
    }

    /**
     * Ingest automated IoT / SCADA telemetry packet for dams, rivers, or smart flow meters.
     */
    public function ingestTelemetry(int $tid, array $data): object
    {
        $level = isset($data['level_pct']) && $data['level_pct'] !== '' ? (float) $data['level_pct'] : null;
        $flow = isset($data['flow_m3_s']) && $data['flow_m3_s'] !== '' ? (float) $data['flow_m3_s'] : null;
        $cumMl = isset($data['cumulative_ml']) && $data['cumulative_ml'] !== '' ? (float) $data['cumulative_ml'] : null;
        $battery = isset($data['battery_pct']) && $data['battery_pct'] !== '' ? (float) $data['battery_pct'] : null;

        $alerts = [];
        if ($level !== null && $level < 25) {
            $alerts[] = "Critical low water level ({$level}%)";
        } elseif ($level !== null && $level >= 100) {
            $alerts[] = "Spilling threshold reached ({$level}%)";
        }
        if ($battery !== null && $battery < 15) {
            $alerts[] = "Low sensor battery ({$battery}%)";
        }

        $bodyId = ! empty($data['water_body_id']) ? (int) $data['water_body_id'] : null;
        if (! $bodyId && ! empty($data['station_code'])) {
            $match = DB::table('water_bodies')
                ->where('tenant_id', $tid)
                ->whereRaw('UPPER(code) = ?', [strtoupper(trim($data['station_code']))])
                ->first();
            $bodyId = $match?->id;
        }

        $id = DB::table('water_telemetry_logs')->insertGetId([
            'tenant_id' => $tid,
            'water_body_id' => $bodyId,
            'permit_id' => ! empty($data['permit_id']) ? (int) $data['permit_id'] : null,
            'station_code' => strtoupper(trim($data['station_code'])),
            'recorded_at' => $data['recorded_at'] ?? now(),
            'level_pct' => $level,
            'flow_m3_s' => $flow,
            'cumulative_ml' => $cumMl,
            'battery_pct' => $battery,
            'signal_dbm' => isset($data['signal_dbm']) ? (int) $data['signal_dbm'] : null,
            'alert_flag' => ! empty($alerts),
            'alert_reason' => ! empty($alerts) ? implode('; ', $alerts) : null,
            'payload_json' => json_encode($data),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Live-update water body level when matched
        if ($bodyId && $level !== null) {
            DB::table('water_bodies')
                ->where('tenant_id', $tid)
                ->where('id', $bodyId)
                ->update([
                    'live_level_pct' => $level,
                    'status' => $level >= 100 ? 'spilling' : ($level < 35 ? 'critical' : ($level < 55 ? 'low' : 'normal')),
                    'updated_at' => now(),
                ]);
        }

        return DB::table('water_telemetry_logs')->where('id', $id)->first();
    }

    public function telemetryLogs(int $tid): array
    {
        return DB::table('water_telemetry_logs')
            ->leftJoin('water_bodies', 'water_telemetry_logs.water_body_id', '=', 'water_bodies.id')
            ->where('water_telemetry_logs.tenant_id', $tid)
            ->select('water_telemetry_logs.*', 'water_bodies.name as water_body_name')
            ->orderByDesc('water_telemetry_logs.id')
            ->limit(60)
            ->get()
            ->all();
    }

    /**
     * Privacy-safe public stakeholder transparency portal dataset.
     */
    public function publicPortalData(int $tid): array
    {
        $company = Company::withoutGlobalScopes()->where('tenant_id', $tid)->firstOrFail();

        $bodies = DB::table('water_bodies')
            ->where('tenant_id', $tid)
            ->select('id', 'code', 'name', 'body_type', 'sub_catchment', 'capacity_ml', 'live_level_pct', 'safe_yield_ml_yr', 'allocated_ml_yr', 'gps_lat', 'gps_lng', 'status')
            ->orderBy('name')
            ->get();

        $gauging = DB::table('water_gauging_readings')
            ->where('tenant_id', $tid)
            ->get(['inflow_ml', 'abstraction_ml', 'return_flow_ml', 'env_reserve_ml']);

        $drillers = DB::table('water_drillers')
            ->where('tenant_id', $tid)
            ->where('status', 'active')
            ->select('license_number', 'company_name', 'license_expiry', 'rating', 'status')
            ->orderBy('company_name')
            ->get();

        $activePermits = DB::table('water_permits')->where('tenant_id', $tid)->where('status', 'active')->count();
        $inflows = round((float) $gauging->sum('inflow_ml'), 2);
        $abstractions = round((float) $gauging->sum('abstraction_ml'), 2);
        $returns = round((float) $gauging->sum('return_flow_ml'), 2);
        $reserve = round((float) $gauging->sum('env_reserve_ml'), 2);

        return [
            'authority_name' => $company->name,
            'avg_dam_level_pct' => $bodies->where('body_type', 'dam')->count() > 0 ? round((float) $bodies->where('body_type', 'dam')->avg('live_level_pct'), 1) : 0.0,
            'water_balance_ml' => round($inflows - $abstractions + $returns - $reserve, 2),
            'active_permits_count' => $activePermits,
            'bodies' => $bodies,
            'drillers' => $drillers,
        ];
    }

    private function isLiveAccountingEnabled(int $tenantId): bool
    {
        return (bool) DB::table('accounting_settings')
            ->where('tenant_id', $tenantId)
            ->value('live_enabled');
    }

    private function ensureAccount(int $tenantId, string $code, string $name, string $type, bool $isCash): ChartAccount
    {
        $existing = ChartAccount::where('tenant_id', $tenantId)->where('code', $code)->first();
        if ($existing) {
            return $existing;
        }

        return ChartAccount::create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'report_group' => $type,
            'is_cash' => $isCash,
            'active' => true,
        ]);
    }
}
