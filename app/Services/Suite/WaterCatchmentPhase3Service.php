<?php

namespace App\Services\Suite;

use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WaterCatchmentPhase3Service
{
    private function tenantId(): int
    {
        return app(TenantContext::class)->requireId();
    }

    public function extras(?int $tidOverride = null): array
    {
        $tid = $tidOverride ?? $this->tenantId();

        $samples = DB::table('water_quality_samples')
            ->leftJoin('water_bodies', 'water_quality_samples.water_body_id', '=', 'water_bodies.id')
            ->leftJoin('water_boreholes', 'water_quality_samples.borehole_id', '=', 'water_boreholes.id')
            ->where('water_quality_samples.tenant_id', $tid)
            ->select('water_quality_samples.*', 'water_bodies.name as water_body_name', 'water_boreholes.borehole_code')
            ->orderByDesc('water_quality_samples.id')
            ->limit(100)
            ->get();

        $wetlands = DB::table('water_wetlands')->where('tenant_id', $tid)->orderBy('name')->get();
        $forecasts = $this->hydrologyForecast($tid);

        $cutoff = now()->addDays(90)->toDateString();
        $renewalsDue = DB::table('water_permits')
            ->where('tenant_id', $tid)
            ->where('status', 'active')
            ->whereNotNull('expires_on')
            ->where('expires_on', '<=', $cutoff)
            ->orderBy('expires_on')
            ->get();

        return [
            'quality_samples' => $samples,
            'quality_breaches' => $samples->where('compliance_status', 'breach')->count(),
            'wetlands' => $wetlands,
            'forecasts' => $forecasts,
            'renewals_due' => $renewalsDue,
        ];
    }

    /**
     * Log lab sample and auto-grade against EMA / WHO potable & effluent thresholds.
     * Automatically opens a compliance enforcement case on any parameter breach!
     */
    public function storeQualitySample(array $data): object
    {
        $tid = $this->tenantId();
        $breaches = [];

        if (isset($data['ph']) && $data['ph'] !== '' && ((float) $data['ph'] < 6.5 || (float) $data['ph'] > 8.5)) {
            $breaches[] = "pH {$data['ph']} outside 6.5–8.5";
        }
        if (isset($data['turbidity_ntu']) && $data['turbidity_ntu'] !== '' && (float) $data['turbidity_ntu'] > 5.0) {
            $breaches[] = "Turbidity {$data['turbidity_ntu']} NTU > 5.0";
        }
        if (isset($data['tds_mg_l']) && $data['tds_mg_l'] !== '' && (float) $data['tds_mg_l'] > 1000.0) {
            $breaches[] = "TDS {$data['tds_mg_l']} mg/L > 1000";
        }
        if (isset($data['bod_mg_l']) && $data['bod_mg_l'] !== '' && (float) $data['bod_mg_l'] > 30.0) {
            $breaches[] = "BOD {$data['bod_mg_l']} mg/L > 30";
        }
        if (isset($data['ecoli_cfu']) && $data['ecoli_cfu'] !== '' && (float) $data['ecoli_cfu'] > 0) {
            $breaches[] = "E. coli {$data['ecoli_cfu']} CFU/100mL > 0";
        }
        if (isset($data['nitrate_mg_l']) && $data['nitrate_mg_l'] !== '' && (float) $data['nitrate_mg_l'] > 50.0) {
            $breaches[] = "Nitrate {$data['nitrate_mg_l']} mg/L > 50";
        }

        $isBreach = ! empty($breaches);
        $seq = DB::table('water_quality_samples')->where('tenant_id', $tid)->count() + 1;
        $code = ! empty($data['sample_code']) ? strtoupper(trim($data['sample_code'])) : 'WQ-'.date('Y').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        $id = DB::table('water_quality_samples')->insertGetId([
            'tenant_id' => $tid,
            'water_body_id' => ! empty($data['water_body_id']) ? (int) $data['water_body_id'] : null,
            'borehole_id' => ! empty($data['borehole_id']) ? (int) $data['borehole_id'] : null,
            'sample_code' => $code,
            'sampled_on' => $data['sampled_on'] ?? AccountingLedger::today(),
            'lab_name' => $data['lab_name'] ?? 'Catchment Water Lab',
            'ph' => isset($data['ph']) && $data['ph'] !== '' ? (float) $data['ph'] : null,
            'turbidity_ntu' => isset($data['turbidity_ntu']) && $data['turbidity_ntu'] !== '' ? (float) $data['turbidity_ntu'] : null,
            'tds_mg_l' => isset($data['tds_mg_l']) && $data['tds_mg_l'] !== '' ? (float) $data['tds_mg_l'] : null,
            'bod_mg_l' => isset($data['bod_mg_l']) && $data['bod_mg_l'] !== '' ? (float) $data['bod_mg_l'] : null,
            'ecoli_cfu' => isset($data['ecoli_cfu']) && $data['ecoli_cfu'] !== '' ? (float) $data['ecoli_cfu'] : null,
            'nitrate_mg_l' => isset($data['nitrate_mg_l']) && $data['nitrate_mg_l'] !== '' ? (float) $data['nitrate_mg_l'] : null,
            'compliance_status' => $isBreach ? 'breach' : 'compliant',
            'breach_notes' => $isBreach ? implode('; ', $breaches) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($isBreach) {
            DB::table('water_compliance_cases')->insert([
                'tenant_id' => $tid,
                'water_body_id' => ! empty($data['water_body_id']) ? (int) $data['water_body_id'] : null,
                'case_number' => 'WC-'.date('Y').'-'.str_pad((string) (DB::table('water_compliance_cases')->where('tenant_id', $tid)->count() + 1), 4, '0', STR_PAD_LEFT),
                'case_type' => 'water_quality',
                'severity' => 'high',
                'respondent_name' => 'Lab Sample '.$code,
                'opened_on' => AccountingLedger::today(),
                'status' => 'open',
                'findings' => 'EMA/WHO threshold breach detected: '.implode('; ', $breaches),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return DB::table('water_quality_samples')->where('id', $id)->first();
    }

    public function storeWetland(array $data): object
    {
        $tid = $this->tenantId();
        $id = DB::table('water_wetlands')->insertGetId([
            'tenant_id' => $tid,
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'sub_catchment' => $data['sub_catchment'] ?? null,
            'area_ha' => (float) ($data['area_ha'] ?? 0),
            'buffer_zone_m' => (int) ($data['buffer_zone_m'] ?? 30),
            'protection_status' => $data['protection_status'] ?? 'intact',
            'gps_lat' => $data['gps_lat'] ?? null,
            'gps_lng' => $data['gps_lng'] ?? null,
            'restoration_plan' => $data['restoration_plan'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('water_wetlands')->where('id', $id)->first();
    }

    /**
     * Predictive Drought & Reservoir Trajectory Forecasting (30-day & 90-day projections).
     */
    public function hydrologyForecast(?int $tidOverride = null): array
    {
        $tid = $tidOverride ?? $this->tenantId();
        $bodies = DB::table('water_bodies')->where('tenant_id', $tid)->where('body_type', 'dam')->get();
        $out = [];

        foreach ($bodies as $b) {
            $cap = (float) $b->capacity_ml;
            $lvl = (float) $b->live_level_pct;
            if ($cap <= 0) {
                $cap = 1000.0;
            }
            $currentMl = ($lvl / 100.0) * $cap;

            // Monthly net drawdown based on allocated permits + evaporation vs recent gauging inflow
            $dailyOut = ((float) $b->allocated_ml_yr + (float) $b->evaporation_loss_ml) / 365.0;
            $recentGauging = DB::table('water_gauging_readings')
                ->where('tenant_id', $tid)
                ->where('water_body_id', $b->id)
                ->orderByDesc('reading_date')
                ->limit(10)
                ->get();

            $avgInflow = $recentGauging->count() > 0 ? (float) $recentGauging->avg('inflow_ml') : 0.0;
            $dailyNet = $avgInflow - $dailyOut;

            $proj30Ml = max(0, min($cap, $currentMl + ($dailyNet * 30)));
            $proj90Ml = max(0, min($cap, $currentMl + ($dailyNet * 90)));
            $proj30Pct = round(($proj30Ml / $cap) * 100, 1);
            $proj90Pct = round(($proj90Ml / $cap) * 100, 1);

            $criticalMl = 0.25 * $cap;
            $daysToCritical = ($dailyNet < 0 && $currentMl > $criticalMl)
                ? (int) ceil(($currentMl - $criticalMl) / abs($dailyNet))
                : null;

            $risk = match (true) {
                $lvl < 25 || $proj30Pct < 25 => 'severe',
                $proj90Pct < 35 => 'high',
                $proj90Pct < 55 => 'moderate',
                default => 'low',
            };

            $out[] = [
                'water_body_id' => $b->id,
                'code' => $b->code,
                'name' => $b->name,
                'current_pct' => round($lvl, 1),
                'daily_net_ml' => round($dailyNet, 2),
                'projected_30d_pct' => $proj30Pct,
                'projected_90d_pct' => $proj90Pct,
                'days_to_critical' => $daysToCritical,
                'drought_risk' => $risk,
            ];
        }

        return $out;
    }

    public function renewPermit(int $permitId, string $decidedBy): object
    {
        $tid = $this->tenantId();

        return DB::transaction(function () use ($tid, $permitId, $decidedBy) {
            $permit = DB::table('water_permits')->where('tenant_id', $tid)->where('id', $permitId)->first();
            abort_unless($permit, 404);

            $baseDate = $permit->expires_on && $permit->expires_on > now()->toDateString()
                ? now()->parse($permit->expires_on)
                : now();
            $newExpiry = $baseDate->addYear()->toDateString();

            DB::table('water_permits')->where('id', $permitId)->update([
                'expires_on' => $newExpiry,
                'status' => 'active',
                'renewal_count' => (int) ($permit->renewal_count ?? 0) + 1,
                'updated_at' => now(),
            ]);

            DB::table('water_permit_approvals')->insert([
                'tenant_id' => $tid,
                'permit_id' => $permitId,
                'tier' => 'renewal',
                'decision' => 'approved',
                'decided_by' => $decidedBy,
                'remarks' => "Permit renewed through {$newExpiry}.",
                'decided_at' => now(),
            ]);

            Audit::record('water.permit_renewed', (string) $permitId, ['new_expiry' => $newExpiry]);

            return DB::table('water_permits')->where('id', $permitId)->first();
        });
    }

    public function transferPermit(int $permitId, array $data, string $decidedBy): object
    {
        $tid = $this->tenantId();

        return DB::transaction(function () use ($tid, $permitId, $data, $decidedBy) {
            $permit = DB::table('water_permits')->where('tenant_id', $tid)->where('id', $permitId)->first();
            abort_unless($permit, 404);

            $oldHolder = $permit->applicant_name;
            DB::table('water_permits')->where('id', $permitId)->update([
                'applicant_name' => trim($data['new_holder_name']),
                'applicant_phone' => $data['new_holder_phone'] ?? $permit->applicant_phone,
                'applicant_email' => $data['new_holder_email'] ?? $permit->applicant_email,
                'updated_at' => now(),
            ]);

            DB::table('water_permit_approvals')->insert([
                'tenant_id' => $tid,
                'permit_id' => $permitId,
                'tier' => 'transfer',
                'decision' => 'approved',
                'decided_by' => $decidedBy,
                'remarks' => "Transferred from {$oldHolder} to {$data['new_holder_name']}".(! empty($data['reason']) ? " — {$data['reason']}" : ''),
                'decided_at' => now(),
            ]);

            Audit::record('water.permit_transferred', (string) $permitId, ['from' => $oldHolder, 'to' => $data['new_holder_name']]);

            return DB::table('water_permits')->where('id', $permitId)->first();
        });
    }

    public function publicSubmitApplication(int $tid, array $data): object
    {
        $num = 'WP-'.date('Y').'-'.str_pad((string) (DB::table('water_permits')->where('tenant_id', $tid)->count() + 1), 4, '0', STR_PAD_LEFT);
        $id = DB::table('water_permits')->insertGetId([
            'tenant_id' => $tid,
            'water_body_id' => ! empty($data['water_body_id']) ? (int) $data['water_body_id'] : null,
            'permit_number' => $num,
            'applicant_name' => trim($data['applicant_name']),
            'applicant_phone' => $data['applicant_phone'] ?? null,
            'applicant_email' => $data['applicant_email'] ?? null,
            'permit_type' => $data['permit_type'] ?? 'abstraction',
            'user_class' => $data['user_class'] ?? 'commercial_farmer',
            'requested_ml_yr' => (float) $data['requested_ml_yr'],
            'approved_ml_yr' => 0,
            'tariff_per_ml_usd' => 12.00,
            'approval_stage' => 'tier_1',
            'status' => 'pending',
            'verification_token' => Str::random(32),
            'source_channel' => 'public_portal',
            'conditions' => $data['purpose'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('water_permits')
            ->where('id', $id)
            ->select('id', 'permit_number', 'applicant_name', 'approval_stage', 'status', 'verification_token')
            ->first();
    }

    public function executiveCsv(): string
    {
        $tid = $this->tenantId();
        $bodies = DB::table('water_bodies')->where('tenant_id', $tid)->get();
        $permits = DB::table('water_permits')->where('tenant_id', $tid)->get();
        $meters = DB::table('water_meter_readings')->where('tenant_id', $tid)->get();
        $samples = DB::table('water_quality_samples')->where('tenant_id', $tid)->get();
        $cases = DB::table('water_compliance_cases')->where('tenant_id', $tid)->get();

        $lines = [
            ['Metric', 'Value'],
            ['Water Bodies Registered', $bodies->count()],
            ['Average Dam Level %', $bodies->where('body_type', 'dam')->count() > 0 ? round((float) $bodies->where('body_type', 'dam')->avg('live_level_pct'), 1) : 0],
            ['Total Safe Yield (ML/yr)', number_format((float) $bodies->sum('safe_yield_ml_yr'), 2, '.', '')],
            ['Total Allocated (ML/yr)', number_format((float) $bodies->sum('allocated_ml_yr'), 2, '.', '')],
            ['Active Permits', $permits->where('status', 'active')->count()],
            ['Pending Applications', $permits->where('status', 'pending')->count()],
            ['Total Metered Abstraction (ML)', number_format((float) $meters->sum('consumed_ml'), 3, '.', '')],
            ['Total Metered Revenue Billed (USD)', number_format((float) $meters->where('billing_status', 'billed')->sum('amount_usd'), 2, '.', '')],
            ['Unbilled Revenue (USD)', number_format((float) $meters->where('billing_status', 'unbilled')->sum('amount_usd'), 2, '.', '')],
            ['Lab Water Quality Samples', $samples->count()],
            ['Lab Threshold Breaches', $samples->where('compliance_status', 'breach')->count()],
            ['Open Enforcement Cases', $cases->whereNotIn('status', ['resolved'])->count()],
        ];

        return collect($lines)->map(fn ($r) => '"'.implode('","', array_map(fn ($v) => str_replace('"', '""', (string) $v), $r)).'"')->implode("\n");
    }
}
