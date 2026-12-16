<?php

namespace App\Services\Suite;

use App\Models\AssetFuelLog;
use App\Models\AssetMaintenanceLog;
use App\Models\AssetTyre;
use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\FixedAsset;
use App\Models\FleetDriverBonus;
use App\Models\FreightLoad;
use App\Models\FreightTelemetryLog;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\Ai\MistralClient;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FleetIntelligenceService
{
    public function __construct(private readonly MistralClient $mistral) {}

    public function analytics(User $user, ?string $from = null, ?string $to = null): array
    {
        $tenantId = $user->tenant_id;
        $dateFrom = $from ?: now()->startOfYear()->format('Y-m-d');
        $dateTo = $to ?: now()->endOfYear()->format('Y-m-d');

        $assets = FixedAsset::where('tenant_id', $tenantId)->get();
        $assetIds = $assets->pluck('id')->all();

        $fuelLogs = empty($assetIds)
            ? collect()
            : AssetFuelLog::where('tenant_id', $tenantId)
                ->whereIn('asset_id', $assetIds)
                ->whereBetween('fill_date', [$dateFrom, $dateTo])
                ->orderBy('odometer')
                ->get();

        $maintLogs = empty($assetIds)
            ? collect()
            : AssetMaintenanceLog::where('tenant_id', $tenantId)
                ->whereIn('asset_id', $assetIds)
                ->whereBetween('service_date', [$dateFrom, $dateTo])
                ->get();

        $tyres = empty($assetIds)
            ? collect()
            : AssetTyre::where('tenant_id', $tenantId)
                ->whereIn('asset_id', $assetIds)
                ->get();

        $loads = DB::getSchemaBuilder()->hasTable('freight_loads')
            ? FreightLoad::where('tenant_id', $tenantId)
                ->whereBetween('loading_date', [$dateFrom, $dateTo])
                ->where('status', '!=', 'cancelled')
                ->get()
            : collect();

        $telemetryAlerts = DB::getSchemaBuilder()->hasTable('freight_telemetry_logs')
            ? FreightTelemetryLog::where('tenant_id', $tenantId)
                ->where('severity', 'critical')
                ->whereBetween('recorded_at', [$dateFrom.' 00:00:00', $dateTo.' 23:59:59'])
                ->get()
            : collect();

        $fuelByAsset = $fuelLogs->groupBy('asset_id');
        $maintByAsset = $maintLogs->groupBy('asset_id');
        $tyreByAsset = $tyres->groupBy('asset_id');
        $loadsByReg = $loads->groupBy(fn ($l) => strtoupper(trim((string) ($l->assigned_truck_reg ?: ''))));
        $alertsByReg = $telemetryAlerts->groupBy(fn ($t) => strtoupper(trim((string) $t->truck_reg)));

        // 1. Truck / Asset Revenue & Cost Contribution + Disposal Recommendation
        $assetRows = $assets->map(function (FixedAsset $a) use ($fuelByAsset, $maintByAsset, $tyreByAsset, $loadsByReg, $alertsByReg) {
            $reg = strtoupper(trim((string) ($a->registration_number ?: $a->name)));
            $aFuel = $fuelByAsset->get($a->id, collect());
            $aMaint = $maintByAsset->get($a->id, collect());
            $aTyres = $tyreByAsset->get($a->id, collect());
            $aLoads = $loadsByReg->get($reg, collect());

            $rev = round((float) $aLoads->sum('client_billing_rate_usd'), 2);
            $fuelCost = round((float) $aFuel->sum('total_cost'), 2);
            $maintCost = round((float) $aMaint->sum('cost'), 2);
            $tyreCost = round((float) $aTyres->sum('cost'), 2);
            $totalCost = round($fuelCost + $maintCost + $tyreCost, 2);
            $net = round($rev - $totalCost, 2);

            $nbv = max((float) $a->salvage_value, round((float) $a->purchase_cost - (float) $a->accumulated_depreciation, 2));
            $maintToNbv = $nbv > 0 ? round(($maintCost / $nbv) * 100, 1) : 0.0;

            $recommendation = 'RETAIN';
            $reason = 'Healthy operating ratio.';
            if ($maintToNbv >= 35.0 || ($rev > 0 && $net < 0 && $maintCost > 0)) {
                $recommendation = 'DISPOSE_REPLACE';
                $reason = $maintToNbv >= 35.0
                    ? "Repairs ({$maintToNbv}% of NBV) exceed 35% disposal threshold."
                    : 'Negative net contribution due to high running costs.';
            } elseif ($maintToNbv >= 20.0 || $aMaint->count() >= 5) {
                $recommendation = 'MONITOR_OVERHAUL';
                $reason = "Elevated maintenance ({$maintToNbv}% of NBV / {$aMaint->count()} workshop visits).";
            }

            return [
                'id' => $a->id,
                'asset_tag' => $a->asset_tag,
                'name' => $a->name,
                'registration_number' => $reg,
                'category' => $a->category,
                'nbv_usd' => $nbv,
                'trips_count' => $aLoads->count(),
                'revenue_usd' => $rev,
                'fuel_cost_usd' => $fuelCost,
                'maintenance_cost_usd' => $maintCost,
                'tyre_cost_usd' => $tyreCost,
                'total_cost_usd' => $totalCost,
                'net_contribution_usd' => $net,
                'maint_to_nbv_percent' => $maintToNbv,
                'theft_alerts' => $alertsByReg->get($reg, collect())->count(),
                'recommendation' => $recommendation,
                'reason' => $reason,
            ];
        })->values();

        $totalFleetRev = round((float) $assetRows->sum('revenue_usd'), 2);
        $totalFleetCost = round((float) $assetRows->sum('total_cost_usd'), 2);

        $assetRows = $assetRows->map(fn ($r) => [
            ...$r,
            'revenue_share_percent' => $totalFleetRev > 0 ? round(($r['revenue_usd'] / $totalFleetRev) * 100, 1) : 0.0,
            'cost_share_percent' => $totalFleetCost > 0 ? round(($r['total_cost_usd'] / $totalFleetCost) * 100, 1) : 0.0,
        ])->sortByDesc('net_contribution_usd')->values();

        // 2. Tyre Brand Performance (Cost per 1,000 km)
        $assetOdoMap = $assets->pluck('current_odometer', 'id');
        $tyreBrands = $tyres->groupBy(fn (AssetTyre $t) => trim($t->brand) ?: 'Unknown')->map(function ($group, $brand) use ($assetOdoMap) {
            $totalCost = round((float) $group->sum('cost'), 2);
            $totalKm = 0.0;
            foreach ($group as $t) {
                $endOdo = (int) ($t->removed_odometer ?: ($assetOdoMap[$t->asset_id] ?? 0));
                $startOdo = (int) $t->fitted_odometer;
                if ($endOdo > $startOdo) {
                    $totalKm += ($endOdo - $startOdo);
                }
            }
            $count = $group->count();
            $damaged = $group->where('status', 'damaged')->count();
            $costPer1000Km = $totalKm > 0 ? round(($totalCost / ($totalKm / 1000)), 2) : 0.0;

            return [
                'brand' => $brand,
                'tyres_count' => $count,
                'damaged_count' => $damaged,
                'damage_rate_percent' => $count > 0 ? round(($damaged / $count) * 100, 1) : 0.0,
                'total_cost_usd' => $totalCost,
                'total_km' => round($totalKm, 0),
                'avg_km_per_tyre' => $count > 0 ? round($totalKm / $count, 0) : 0,
                'cost_per_1000km_usd' => $costPer1000Km,
            ];
        })->sortBy(fn ($b) => $b['cost_per_1000km_usd'] > 0 ? $b['cost_per_1000km_usd'] : 999999)->values();

        // 3. Driver / Operator Analytics Scorecard
        $driverMap = [];
        foreach ($loads as $l) {
            $dName = trim((string) ($l->assigned_driver_name ?: ''));
            if ($dName === '') {
                continue;
            }
            $driverMap[$dName] ??= ['driver_name' => $dName, 'trips' => 0, 'revenue_usd' => 0.0, 'litres' => 0.0, 'odos' => [], 'theft_alerts' => 0];
            if ($l->status === 'delivered') {
                $driverMap[$dName]['trips']++;
            }
            $driverMap[$dName]['revenue_usd'] += (float) $l->client_billing_rate_usd;
            $reg = strtoupper(trim((string) ($l->assigned_truck_reg ?: '')));
            if ($reg !== '' && $alertsByReg->has($reg)) {
                $driverMap[$dName]['theft_alerts'] += $alertsByReg->get($reg)->count();
            }
        }
        foreach ($fuelLogs as $fl) {
            $dName = trim((string) ($fl->driver_name ?: ''));
            if ($dName === '') {
                continue;
            }
            $driverMap[$dName] ??= ['driver_name' => $dName, 'trips' => 0, 'revenue_usd' => 0.0, 'litres' => 0.0, 'odos' => [], 'theft_alerts' => 0];
            $driverMap[$dName]['litres'] += (float) $fl->litres;
            if ($fl->odometer) {
                $driverMap[$dName]['odos'][] = (int) $fl->odometer;
            }
        }

        $drivers = collect($driverMap)->map(function ($d) {
            $km = count($d['odos']) >= 2 ? (max($d['odos']) - min($d['odos'])) : 0;
            $lPer100 = ($km > 0 && $d['litres'] > 0) ? round(($d['litres'] / $km) * 100, 2) : 0.0;

            $score = 75.0 + min(15.0, $d['trips'] * 3.0);
            if ($lPer100 > 0 && $lPer100 <= 38.0) {
                $score += 10.0;
            } elseif ($lPer100 > 48.0) {
                $score -= 10.0;
            }
            $score -= ($d['theft_alerts'] * 25.0);
            $score = round(max(0.0, min(100.0, $score)), 1);

            return [
                'driver_name' => $d['driver_name'],
                'trips_completed' => $d['trips'],
                'revenue_generated_usd' => round($d['revenue_usd'], 2),
                'litres_used' => round($d['litres'], 1),
                'km_logged' => $km,
                'fuel_efficiency_l100km' => $lPer100,
                'theft_alerts_count' => $d['theft_alerts'],
                'performance_score' => $score,
            ];
        })->sortByDesc('performance_score')->values();

        $bonuses = FleetDriverBonus::where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();

        return [
            'period' => ['from' => $dateFrom, 'to' => $dateTo],
            'summary' => [
                'total_fleet_revenue_usd' => $totalFleetRev,
                'total_fleet_cost_usd' => $totalFleetCost,
                'net_fleet_contribution_usd' => round($totalFleetRev - $totalFleetCost, 2),
                'dispose_candidates' => $assetRows->where('recommendation', 'DISPOSE_REPLACE')->count(),
                'top_tyre_brand' => $tyreBrands->first()['brand'] ?? '—',
                'drivers_tracked' => $drivers->count(),
            ],
            'assets_contribution' => $assetRows,
            'tyre_brands' => $tyreBrands,
            'drivers' => $drivers,
            'bonuses' => $bonuses,
            'ai_configured' => $this->mistral->isConfigured(),
        ];
    }

    public function generateAiAdvisory(User $user, ?string $from = null, ?string $to = null): array
    {
        $intel = $this->analytics($user, $from, $to);
        $ai = null;

        if ($this->mistral->isConfigured()) {
            $sys = 'You are a Zimbabwean Fleet & Asset Optimization Advisor. Return ONLY valid JSON with keys: executive_summary (string), disposal_recommendations (array of strings), tyre_brand_verdict (string), driver_coaching (array of strings).';
            $prompt = "Analyse this live Betterlink One Fleet & Tyre dataset and advise which trucks to dispose/replace, which tyre brand gives lowest cost per 1000km, and driver coaching/bonus guidance:\n".json_encode([
                'summary' => $intel['summary'],
                'assets' => $intel['assets_contribution'],
                'tyre_brands' => $intel['tyre_brands'],
                'drivers' => $intel['drivers'],
            ], JSON_PRETTY_PRINT);
            $ai = $this->mistral->chatJson($prompt, $sys, [], 45);
        }

        if (is_array($ai) && ! empty($ai['executive_summary'])) {
            return ['source' => 'mistral', 'generated_at' => now()->format('Y-m-d H:i'), ...$ai];
        }

        $dispose = collect($intel['assets_contribution'])->where('recommendation', 'DISPOSE_REPLACE');
        $bestTyre = collect($intel['tyre_brands'])->first();

        return [
            'source' => 'deterministic',
            'generated_at' => now()->format('Y-m-d H:i'),
            'executive_summary' => sprintf(
                'Fleet generated $%s against $%s in direct running costs ($%s net contribution). %d asset(s) flagged for disposal/replacement review.',
                number_format($intel['summary']['total_fleet_revenue_usd'], 2),
                number_format($intel['summary']['total_fleet_cost_usd'], 2),
                number_format($intel['summary']['net_fleet_contribution_usd'], 2),
                $dispose->count()
            ),
            'disposal_recommendations' => $dispose->isEmpty()
                ? ['No assets currently breach the 35% maintenance-to-NBV disposal threshold.']
                : $dispose->map(fn ($a) => "{$a['registration_number']} ({$a['name']}): {$a['reason']}")->values()->all(),
            'tyre_brand_verdict' => $bestTyre
                ? "{$bestTyre['brand']} leads with \${$bestTyre['cost_per_1000km_usd']} per 1,000km across {$bestTyre['tyres_count']} tyres ({$bestTyre['damage_rate_percent']}% damage rate)."
                : 'Log tyre odometer removals to benchmark cost per 1,000km by brand.',
            'driver_coaching' => collect($intel['drivers'])->take(3)->map(fn ($d) => "{$d['driver_name']}: Score {$d['performance_score']}/100 ({$d['trips_completed']} trips, {$d['theft_alerts_count']} theft alerts).")->values()->all(),
        ];
    }

    public function calculateBonuses(User $user, array $data): array
    {
        $period = trim($data['period_label']);
        $perTrip = (float) ($data['bonus_per_trip_usd'] ?? 25);
        $fuelBonus = (float) ($data['fuel_saving_bonus_usd'] ?? 50);
        $targetL100 = (float) ($data['target_l100km'] ?? 38);
        $theftPenalty = (float) ($data['theft_penalty_usd'] ?? 100);

        $intel = $this->analytics($user, $data['from'] ?? null, $data['to'] ?? null);
        $created = [];

        foreach ($intel['drivers'] as $d) {
            $base = round($d['trips_completed'] * $perTrip, 2);
            $saving = ($d['fuel_efficiency_l100km'] > 0 && $d['fuel_efficiency_l100km'] <= $targetL100 && $d['theft_alerts_count'] === 0) ? $fuelBonus : 0.0;
            $penalty = round($d['theft_alerts_count'] * $theftPenalty, 2);
            $net = max(0.0, round($base + $saving - $penalty, 2));

            $row = FleetDriverBonus::updateOrCreate(
                ['tenant_id' => $user->tenant_id, 'period_label' => $period, 'driver_name' => $d['driver_name']],
                [
                    'trips_completed' => $d['trips_completed'],
                    'revenue_generated_usd' => $d['revenue_generated_usd'],
                    'fuel_efficiency_l100km' => $d['fuel_efficiency_l100km'],
                    'theft_alerts_count' => $d['theft_alerts_count'],
                    'performance_score' => $d['performance_score'],
                    'base_trip_bonus_usd' => $base,
                    'fuel_saving_bonus_usd' => $saving,
                    'penalty_deduction_usd' => $penalty,
                    'net_bonus_usd' => $net,
                    'status' => 'draft',
                ]
            );
            $created[] = $row;
        }

        return $created;
    }

    public function syncBonusToPayroll(User $user, int $bonusId): FleetDriverBonus
    {
        $bonus = FleetDriverBonus::where('tenant_id', $user->tenant_id)->findOrFail($bonusId);
        $journalId = $bonus->journal_batch_id;

        $liveEnabled = (bool) DB::table('accounting_settings')->where('tenant_id', $user->tenant_id)->value('live_enabled');
        if ($liveEnabled && (float) $bonus->net_bonus_usd > 0 && ! $journalId) {
            $expAcc = ChartAccount::where('tenant_id', $user->tenant_id)->where('code', '5410')->first()
                ?? ChartAccount::create(['tenant_id' => $user->tenant_id, 'code' => '5410', 'name' => 'Driver Trip Bonuses Expense', 'type' => 'expense', 'report_group' => 'expense', 'is_cash' => false, 'active' => true]);
            $payAcc = ChartAccount::where('tenant_id', $user->tenant_id)->where('code', '2210')->first()
                ?? ChartAccount::create(['tenant_id' => $user->tenant_id, 'code' => '2210', 'name' => 'Payroll Bonuses Payable', 'type' => 'liability', 'report_group' => 'liability', 'is_cash' => false, 'active' => true]);

            $batch = app(AccountingLedger::class)->system($user, [
                'book' => 'live',
                'branch_id' => (int) Branch::where('tenant_id', $user->tenant_id)->value('id'),
                'date' => now()->format('Y-m-d'),
                'source_type' => 'fleet_driver_bonus',
                'source_id' => 'bonus-'.$bonus->id.'-'.Str::uuid(),
                'reference' => "DRV-BONUS-{$bonus->period_label}",
                'description' => "Driver Trip Bonus ({$bonus->period_label}) — {$bonus->driver_name}",
                'cashflow' => 'operating',
                'lines' => [
                    ['account_id' => $expAcc->id, 'debit' => number_format((float) $bonus->net_bonus_usd, 2, '.', ''), 'credit' => '0.00'],
                    ['account_id' => $payAcc->id, 'debit' => '0.00', 'credit' => number_format((float) $bonus->net_bonus_usd, 2, '.', '')],
                ],
            ]);
            $journalId = $batch->id;
        }

        $bonus->update([
            'status' => 'synced_to_payroll',
            'approved_by' => $user->id,
            'payroll_synced_at' => now(),
            'journal_batch_id' => $journalId,
        ]);

        Audit::record('fleet.bonus.synced_payroll', (string) $bonus->id, ['driver' => $bonus->driver_name, 'net_bonus' => (float) $bonus->net_bonus_usd]);

        return $bonus->fresh();
    }
}
