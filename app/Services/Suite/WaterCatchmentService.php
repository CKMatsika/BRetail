<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WaterCatchmentService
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

    public function overview(?int $tenantIdOverride = null): array
    {
        $tid = $tenantIdOverride ?? $this->tenantId();

        $divisions = DB::table('divisions')->where('tenant_id', $tid)->orderBy('code')->get(['id', 'code', 'name']);
        $divMap = $divisions->keyBy('id');

        $bodies = DB::table('water_bodies')->where('tenant_id', $tid)->orderBy('name')->get()->map(function ($b) use ($divMap) {
            $b->division_label = $b->division_id && isset($divMap[$b->division_id]) ? $divMap[$b->division_id]->code.' · '.$divMap[$b->division_id]->name : ($b->sub_catchment ?: 'Unassigned');

            return $b;
        });

        $gauging = DB::table('water_gauging_readings')
            ->join('water_bodies', 'water_gauging_readings.water_body_id', '=', 'water_bodies.id')
            ->where('water_gauging_readings.tenant_id', $tid)
            ->select('water_gauging_readings.*', 'water_bodies.name as water_body_name')
            ->orderByDesc('water_gauging_readings.reading_date')
            ->orderByDesc('water_gauging_readings.id')
            ->limit(100)
            ->get();

        $drillers = DB::table('water_drillers')->where('tenant_id', $tid)->orderBy('company_name')->get();
        $boreholes = DB::table('water_boreholes')
            ->leftJoin('water_bodies', 'water_boreholes.water_body_id', '=', 'water_bodies.id')
            ->leftJoin('water_drillers', 'water_boreholes.driller_id', '=', 'water_drillers.id')
            ->where('water_boreholes.tenant_id', $tid)
            ->select('water_boreholes.*', 'water_bodies.name as aquifer_name', 'water_drillers.company_name as driller_name')
            ->orderByDesc('water_boreholes.id')
            ->get();

        $permits = DB::table('water_permits')
            ->leftJoin('water_bodies', 'water_permits.water_body_id', '=', 'water_bodies.id')
            ->where('water_permits.tenant_id', $tid)
            ->select('water_permits.*', 'water_bodies.name as water_body_name')
            ->orderByDesc('water_permits.id')
            ->get();

        $meterReadings = DB::table('water_meter_readings')
            ->join('water_permits', 'water_meter_readings.permit_id', '=', 'water_permits.id')
            ->where('water_meter_readings.tenant_id', $tid)
            ->select('water_meter_readings.*', 'water_permits.permit_number', 'water_permits.applicant_name')
            ->orderByDesc('water_meter_readings.reading_date')
            ->orderByDesc('water_meter_readings.id')
            ->limit(100)
            ->get();

        $cases = DB::table('water_compliance_cases')
            ->leftJoin('water_permits', 'water_compliance_cases.permit_id', '=', 'water_permits.id')
            ->where('water_compliance_cases.tenant_id', $tid)
            ->select('water_compliance_cases.*', 'water_permits.permit_number')
            ->orderByDesc('water_compliance_cases.id')
            ->get();

        // Monthly/cumulative Catchment Water Balance: Inflows - Abstractions + Return Flows - Env Reserve
        $inflows = round((float) $gauging->sum('inflow_ml'), 2);
        $abstractions = round((float) $gauging->sum('abstraction_ml'), 2);
        $returns = round((float) $gauging->sum('return_flow_ml'), 2);
        $reserve = round((float) $gauging->sum('env_reserve_ml'), 2);

        return [
            'kpis' => [
                'water_bodies_count' => $bodies->count(),
                'avg_dam_level_pct' => $bodies->where('body_type', 'dam')->count() > 0 ? round((float) $bodies->where('body_type', 'dam')->avg('live_level_pct'), 1) : 0.0,
                'boreholes_count' => $boreholes->count(),
                'drillers_count' => $drillers->where('status', 'active')->count(),
                'active_permits' => $permits->where('status', 'active')->count(),
                'pending_permits' => $permits->where('status', 'pending')->count(),
                'unbilled_revenue_usd' => round((float) $meterReadings->where('billing_status', 'unbilled')->sum('amount_usd'), 2),
                'open_compliance_cases' => $cases->whereNotIn('status', ['resolved'])->count(),
                'water_balance_ml' => round($inflows - $abstractions + $returns - $reserve, 2),
                'inflows_ml' => $inflows,
                'abstractions_ml' => $abstractions,
                'over_abstraction_alerts' => $meterReadings->where('over_abstraction', true)->count(),
            ],
            'field_app_url' => url('/water-app/'.$this->slugForTenant($tid)),
            'portal_url' => url('/water-portal/'.$this->slugForTenant($tid)),
            'live_gl_enabled' => (bool) DB::table('accounting_settings')->where('tenant_id', $tid)->value('live_enabled'),
            'divisions' => $divisions,
            'water_bodies' => $bodies,
            'gauging' => $gauging,
            'drillers' => $drillers,
            'boreholes' => $boreholes,
            'permits' => $permits,
            'meter_readings' => $meterReadings,
            'compliance_cases' => $cases,
            'telemetry_logs' => app(WaterCatchmentPhase2Service::class)->telemetryLogs($tid),
            'p3' => app(WaterCatchmentPhase3Service::class)->extras($tid),
        ];
    }

    public function storeWaterBody(array $data): object
    {
        $tid = $this->tenantId();
        $id = DB::table('water_bodies')->insertGetId([
            'tenant_id' => $tid,
            'division_id' => ! empty($data['division_id']) ? (int) $data['division_id'] : null,
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'body_type' => $data['body_type'] ?? 'dam',
            'sub_catchment' => $data['sub_catchment'] ?? null,
            'capacity_ml' => (float) ($data['capacity_ml'] ?? 0),
            'live_level_pct' => (float) ($data['live_level_pct'] ?? 0),
            'dead_storage_ml' => (float) ($data['dead_storage_ml'] ?? 0),
            'safe_yield_ml_yr' => (float) ($data['safe_yield_ml_yr'] ?? 0),
            'evaporation_loss_ml' => (float) ($data['evaporation_loss_ml'] ?? 0),
            'gps_lat' => $data['gps_lat'] ?? null,
            'gps_lng' => $data['gps_lng'] ?? null,
            'status' => ((float) ($data['live_level_pct'] ?? 50)) >= 100 ? 'spilling' : (((float) ($data['live_level_pct'] ?? 50)) < 35 ? 'critical' : 'normal'),
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Audit::record('water.body_created', (string) $id, ['code' => $data['code']]);

        return DB::table('water_bodies')->where('id', $id)->first();
    }

    public function recordGauging(array $data, ?int $tenantIdOverride = null): object
    {
        $tid = $tenantIdOverride ?? $this->tenantId();
        $id = DB::table('water_gauging_readings')->insertGetId([
            'tenant_id' => $tid,
            'water_body_id' => (int) $data['water_body_id'],
            'reading_date' => $data['reading_date'] ?? AccountingLedger::today(),
            'inflow_ml' => (float) ($data['inflow_ml'] ?? 0),
            'abstraction_ml' => (float) ($data['abstraction_ml'] ?? 0),
            'return_flow_ml' => (float) ($data['return_flow_ml'] ?? 0),
            'env_reserve_ml' => (float) ($data['env_reserve_ml'] ?? 0),
            'level_pct' => isset($data['level_pct']) && $data['level_pct'] !== '' ? (float) $data['level_pct'] : null,
            'flow_m3_s' => isset($data['flow_m3_s']) && $data['flow_m3_s'] !== '' ? (float) $data['flow_m3_s'] : null,
            'rainfall_mm' => isset($data['rainfall_mm']) && $data['rainfall_mm'] !== '' ? (float) $data['rainfall_mm'] : null,
            'recorded_by' => $data['recorded_by'] ?? 'Field Officer',
            'gps_coords' => $data['gps_coords'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (isset($data['level_pct']) && $data['level_pct'] !== '') {
            $lvl = (float) $data['level_pct'];
            DB::table('water_bodies')
                ->where('tenant_id', $tid)
                ->where('id', (int) $data['water_body_id'])
                ->update([
                    'live_level_pct' => $lvl,
                    'status' => $lvl >= 100 ? 'spilling' : ($lvl < 35 ? 'critical' : ($lvl < 55 ? 'low' : 'normal')),
                    'updated_at' => now(),
                ]);
        }

        return DB::table('water_gauging_readings')->where('id', $id)->first();
    }

    public function storeDriller(array $data): object
    {
        $tid = $this->tenantId();
        $id = DB::table('water_drillers')->insertGetId([
            'tenant_id' => $tid,
            'license_number' => strtoupper(trim($data['license_number'])),
            'company_name' => trim($data['company_name']),
            'contact_name' => $data['contact_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'license_expiry' => $data['license_expiry'] ?? null,
            'rating' => (float) ($data['rating'] ?? 5.0),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('water_drillers')->where('id', $id)->first();
    }

    public function storeBorehole(array $data, ?int $tenantIdOverride = null): object
    {
        $tid = $tenantIdOverride ?? $this->tenantId();
        $latrineDist = isset($data['min_latrine_dist_m']) && $data['min_latrine_dist_m'] !== '' ? (float) $data['min_latrine_dist_m'] : null;
        $fuelDist = isset($data['min_fuel_dist_m']) && $data['min_fuel_dist_m'] !== '' ? (float) $data['min_fuel_dist_m'] : null;

        // Automatic siting separation-distance compliance rule (30m latrine, 50m fuel station)
        $flagged = ($latrineDist !== null && $latrineDist < 30) || ($fuelDist !== null && $fuelDist < 50);

        $id = DB::table('water_boreholes')->insertGetId([
            'tenant_id' => $tid,
            'water_body_id' => ! empty($data['water_body_id']) ? (int) $data['water_body_id'] : null,
            'driller_id' => ! empty($data['driller_id']) ? (int) $data['driller_id'] : null,
            'borehole_code' => strtoupper(trim($data['borehole_code'])),
            'owner_name' => trim($data['owner_name']),
            'sub_catchment' => $data['sub_catchment'] ?? null,
            'depth_m' => (float) ($data['depth_m'] ?? 0),
            'static_water_level_m' => (float) ($data['static_water_level_m'] ?? 0),
            'yield_l_per_sec' => (float) ($data['yield_l_per_sec'] ?? 0),
            'min_latrine_dist_m' => $latrineDist,
            'min_fuel_dist_m' => $fuelDist,
            'siting_clearance' => $flagged ? 'flagged' : 'approved',
            'water_quality_status' => $data['water_quality_status'] ?? 'potable',
            'gps_lat' => $data['gps_lat'] ?? null,
            'gps_lng' => $data['gps_lng'] ?? null,
            'status' => $data['status'] ?? 'functional',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('water_boreholes')->where('id', $id)->first();
    }

    public function storePermit(array $data): object
    {
        $tid = $this->tenantId();
        $num = 'WP-'.date('Y').'-'.str_pad((string) (DB::table('water_permits')->where('tenant_id', $tid)->count() + 1), 4, '0', STR_PAD_LEFT);
        $requested = (float) ($data['requested_ml_yr'] ?? 0);

        $id = DB::table('water_permits')->insertGetId([
            'tenant_id' => $tid,
            'division_id' => ! empty($data['division_id']) ? (int) $data['division_id'] : null,
            'water_body_id' => ! empty($data['water_body_id']) ? (int) $data['water_body_id'] : null,
            'permit_number' => $num,
            'applicant_name' => trim($data['applicant_name']),
            'applicant_phone' => $data['applicant_phone'] ?? null,
            'applicant_email' => $data['applicant_email'] ?? null,
            'permit_type' => $data['permit_type'] ?? 'abstraction',
            'user_class' => $data['user_class'] ?? 'commercial_farmer',
            'requested_ml_yr' => $requested,
            'approved_ml_yr' => 0,
            'tariff_per_ml_usd' => (float) ($data['tariff_per_ml_usd'] ?? 12.0),
            'approval_stage' => 'tier_1',
            'status' => 'pending',
            'verification_token' => Str::random(32),
            'conditions' => $data['conditions'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Audit::record('water.permit_applied', (string) $id, ['permit_number' => $num]);

        return DB::table('water_permits')->where('id', $id)->first();
    }

    /**
     * Configurable 3-Tier Approval Engine:
     * tier_1 (Technical Officer) -> tier_2 (Catchment Manager) -> tier_3 (Board / DG -> active permit with QR token).
     */
    public function decidePermit(int $permitId, string $decision, string $decidedBy, ?string $remarks = null, ?float $approvedMl = null): object
    {
        $tid = $this->tenantId();

        return DB::transaction(function () use ($tid, $permitId, $decision, $decidedBy, $remarks, $approvedMl) {
            $permit = DB::table('water_permits')->where('tenant_id', $tid)->where('id', $permitId)->first();
            abort_unless($permit, 404);
            abort_if(in_array($permit->approval_stage, ['approved', 'rejected'], true), 422, 'This permit decision is already finalized.');

            $currentTier = $permit->approval_stage;

            DB::table('water_permit_approvals')->insert([
                'tenant_id' => $tid,
                'permit_id' => $permitId,
                'tier' => $currentTier,
                'decision' => $decision,
                'decided_by' => $decidedBy,
                'remarks' => $remarks,
                'decided_at' => now(),
            ]);

            if ($decision === 'rejected') {
                DB::table('water_permits')->where('id', $permitId)->update([
                    'approval_stage' => 'rejected',
                    'status' => 'rejected',
                    'updated_at' => now(),
                ]);
            } elseif ($decision === 'approved') {
                if ($currentTier === 'tier_1') {
                    DB::table('water_permits')->where('id', $permitId)->update([
                        'approval_stage' => 'tier_2',
                        'updated_at' => now(),
                    ]);
                } elseif ($currentTier === 'tier_2') {
                    DB::table('water_permits')->where('id', $permitId)->update([
                        'approval_stage' => 'tier_3',
                        'approved_ml_yr' => $approvedMl !== null ? $approvedMl : (float) $permit->requested_ml_yr,
                        'updated_at' => now(),
                    ]);
                } elseif ($currentTier === 'tier_3') {
                    $finalMl = $approvedMl !== null ? $approvedMl : ((float) $permit->approved_ml_yr > 0 ? (float) $permit->approved_ml_yr : (float) $permit->requested_ml_yr);
                    DB::table('water_permits')->where('id', $permitId)->update([
                        'approval_stage' => 'approved',
                        'status' => 'active',
                        'approved_ml_yr' => $finalMl,
                        'issued_on' => AccountingLedger::today(),
                        'expires_on' => now()->addYear()->toDateString(),
                        'verification_token' => $permit->verification_token ?: Str::random(32),
                        'updated_at' => now(),
                    ]);

                    if ($permit->water_body_id) {
                        DB::table('water_bodies')
                            ->where('tenant_id', $tid)
                            ->where('id', $permit->water_body_id)
                            ->increment('allocated_ml_yr', $finalMl);
                    }
                }
            }

            Audit::record('water.permit_decision', (string) $permitId, ['tier' => $currentTier, 'decision' => $decision]);

            return DB::table('water_permits')->where('id', $permitId)->first();
        });
    }

    public function recordMeterReading(array $data, ?int $tenantIdOverride = null): object
    {
        $tid = $tenantIdOverride ?? $this->tenantId();
        $permit = DB::table('water_permits')->where('tenant_id', $tid)->where('id', (int) $data['permit_id'])->first();
        abort_unless($permit, 404);

        $prev = (float) ($data['previous_reading_ml'] ?? 0);
        $curr = (float) ($data['current_reading_ml'] ?? 0);
        $consumed = max(0, round($curr - $prev, 3));
        $tariff = (float) ($data['tariff_per_ml_usd'] ?? $permit->tariff_per_ml_usd ?? 12.0);
        $levy = (float) ($data['levy_usd'] ?? 0);

        $monthlyAllowance = (float) $permit->approved_ml_yr > 0 ? ((float) $permit->approved_ml_yr / 12.0) : 0.0;
        $over = $monthlyAllowance > 0 && $consumed > $monthlyAllowance;
        $amount = round(($consumed * $tariff) + $levy, 2);

        $id = DB::table('water_meter_readings')->insertGetId([
            'tenant_id' => $tid,
            'permit_id' => $permit->id,
            'reading_date' => $data['reading_date'] ?? AccountingLedger::today(),
            'billing_period' => $data['billing_period'] ?? date('Y-m'),
            'previous_reading_ml' => $prev,
            'current_reading_ml' => $curr,
            'consumed_ml' => $consumed,
            'tariff_per_ml_usd' => $tariff,
            'levy_usd' => $levy,
            'amount_usd' => $amount,
            'over_abstraction' => $over,
            'source' => $data['source'] ?? 'manual',
            'billing_status' => 'unbilled',
            'gps_coords' => $data['gps_coords'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Auto-open compliance warning when over-abstraction detected
        if ($over) {
            DB::table('water_compliance_cases')->insert([
                'tenant_id' => $tid,
                'permit_id' => $permit->id,
                'water_body_id' => $permit->water_body_id,
                'case_number' => 'WC-'.date('Y').'-'.str_pad((string) (DB::table('water_compliance_cases')->where('tenant_id', $tid)->count() + 1), 4, '0', STR_PAD_LEFT),
                'case_type' => 'over_abstraction',
                'severity' => 'high',
                'respondent_name' => $permit->applicant_name,
                'opened_on' => AccountingLedger::today(),
                'status' => 'open',
                'findings' => "Measured abstraction ({$consumed} ML) exceeded monthly pro-rata permit allowance (".round($monthlyAllowance, 2).' ML).',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return DB::table('water_meter_readings')->where('id', $id)->first();
    }

    public function storeComplianceCase(array $data): object
    {
        $tid = $this->tenantId();
        $num = 'WC-'.date('Y').'-'.str_pad((string) (DB::table('water_compliance_cases')->where('tenant_id', $tid)->count() + 1), 4, '0', STR_PAD_LEFT);
        $id = DB::table('water_compliance_cases')->insertGetId([
            'tenant_id' => $tid,
            'permit_id' => ! empty($data['permit_id']) ? (int) $data['permit_id'] : null,
            'water_body_id' => ! empty($data['water_body_id']) ? (int) $data['water_body_id'] : null,
            'case_number' => $num,
            'case_type' => $data['case_type'] ?? 'over_abstraction',
            'severity' => $data['severity'] ?? 'medium',
            'respondent_name' => trim($data['respondent_name']),
            'opened_on' => $data['opened_on'] ?? AccountingLedger::today(),
            'status' => 'open',
            'findings' => $data['findings'] ?? null,
            'action_taken' => $data['action_taken'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('water_compliance_cases')->where('id', $id)->first();
    }

    public function permitCertificateData(int $permitId): array
    {
        $tid = $this->tenantId();
        $company = Company::firstOrFail();
        $permit = DB::table('water_permits')
            ->leftJoin('water_bodies', 'water_permits.water_body_id', '=', 'water_bodies.id')
            ->where('water_permits.tenant_id', $tid)
            ->where('water_permits.id', $permitId)
            ->select('water_permits.*', 'water_bodies.name as water_body_name', 'water_bodies.sub_catchment')
            ->first();
        abort_unless($permit, 404);

        $approvals = DB::table('water_permit_approvals')
            ->where('tenant_id', $tid)
            ->where('permit_id', $permitId)
            ->orderBy('id')
            ->get();

        $verifyUrl = url('/water/verify/'.$permit->verification_token);

        return [
            'company' => $company,
            'permit' => $permit,
            'approvals' => $approvals,
            'verifyUrl' => $verifyUrl,
        ];
    }
}
