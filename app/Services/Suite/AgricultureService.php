<?php

namespace App\Services\Suite;

use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\FertiliserBatchCoa;
use App\Models\FertiliserDispatch;
use App\Models\FertiliserLandedCost;
use App\Models\FertiliserSoilTest;
use App\Models\TobaccoAgronomyVisit;
use App\Models\TobaccoBaleSale;
use App\Models\TobaccoGrower;
use App\Models\TobaccoInputIssue;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;

class AgricultureService
{
    public const INPUT_CATEGORIES = [
        'seed' => 'Certified Tobacco Seed (Kutsaga)',
        'fertiliser' => 'Basal / Top Dressing Fertiliser',
        'chemicals' => 'Crop Protection Chemicals',
        'coal_fuel' => 'Curing Coal / Sustainable Wood',
        'wraps_twine' => 'Hessian Wraps & Twine',
        'hail_insurance' => 'Hail & Crop Insurance',
        'cash_advance' => 'Labour / Cash Advance',
    ];

    public const CROP_STAGES = [
        'seedbed' => 'Seedbed / Float Trays',
        'land_prep' => 'Land Preparation & Ridging',
        'planting' => 'Transplanting',
        'topping' => 'Topping & Suckering',
        'reaping' => 'Reaping / Harvesting',
        'curing' => 'Barn Curing',
        'grading' => 'Grading & Baling',
    ];

    // =========================================================================
    // TOBACCO CONTRACT GROWING (TIMB ZIMBABWE)
    // =========================================================================

    public function tobaccoDashboard(User $user, ?string $season = null): array
    {
        $tenantId = $user->tenant_id;
        $seasonFilter = $season ?: null;

        $growers = TobaccoGrower::where('tenant_id', $tenantId)
            ->when($seasonFilter, fn ($q) => $q->where('season', $seasonFilter))
            ->orderByDesc('id')
            ->get();

        $growerIds = $growers->pluck('id')->all();
        $inputs = empty($growerIds)
            ? collect()
            : TobaccoInputIssue::where('tenant_id', $tenantId)->whereIn('grower_id', $growerIds)->orderByDesc('id')->get();
        $visits = empty($growerIds)
            ? collect()
            : TobaccoAgronomyVisit::where('tenant_id', $tenantId)->whereIn('grower_id', $growerIds)->orderByDesc('visit_date')->get();
        $bales = empty($growerIds)
            ? collect()
            : TobaccoBaleSale::where('tenant_id', $tenantId)->whereIn('grower_id', $growerIds)->orderByDesc('id')->get();

        $inputsByGrower = $inputs->groupBy('grower_id');
        $visitsByGrower = $visits->groupBy('grower_id');
        $balesByGrower = $bales->groupBy('grower_id');
        $branchMap = Branch::where('tenant_id', $tenantId)->pluck('name', 'id');

        $enrichedGrowers = $growers->map(function (TobaccoGrower $g) use ($inputsByGrower, $visitsByGrower, $balesByGrower, $branchMap) {
            $gInputs = $inputsByGrower->get($g->id, collect());
            $gVisits = $visitsByGrower->get($g->id, collect());
            $gBales = $balesByGrower->get($g->id, collect());

            $principalInputs = round((float) $gInputs->sum('total_cost_usd'), 2);
            $interestDue = round($principalInputs * ((float) $g->interest_rate_seasonal / 100), 2);
            $totalLoanDue = round($principalInputs + $interestDue, 2);
            $recovered = round((float) $gBales->sum('stop_order_recovery_usd'), 2);
            $loanBalance = max(0.0, round($totalLoanDue - $recovered, 2));
            $timbMinTotal = round((float) $g->contracted_hectares * (float) $g->timb_min_package_per_ha, 2);
            $latestVisit = $gVisits->first();

            return [
                ...$g->toArray(),
                'branch_name' => $branchMap[$g->branch_id] ?? 'Head Office',
                'timb_min_total_usd' => $timbMinTotal,
                'inputs_disbursed_usd' => $principalInputs,
                'seasonal_interest_usd' => $interestDue,
                'total_loan_due_usd' => $totalLoanDue,
                'stop_order_recovered_usd' => $recovered,
                'loan_balance_usd' => $loanBalance,
                'timb_package_compliant' => $principalInputs >= $timbMinTotal,
                'total_kg_delivered' => round((float) $gBales->sum('mass_kg'), 2),
                'gross_sales_usd' => round((float) $gBales->sum('gross_proceeds_usd'), 2),
                'latest_crop_stage' => $latestVisit?->crop_stage,
                'estimated_yield_kg' => (float) ($latestVisit?->estimated_yield_kg ?? 0),
            ];
        })->values();

        $growerMap = $growers->keyBy('id');
        $totalKg = round((float) $bales->sum('mass_kg'), 2);
        $totalGross = round((float) $bales->sum('gross_proceeds_usd'), 2);

        return [
            'summary' => [
                'grower_count' => $enrichedGrowers->count(),
                'total_hectares' => round((float) $enrichedGrowers->sum('contracted_hectares'), 2),
                'total_inputs_disbursed_usd' => round((float) $enrichedGrowers->sum('inputs_disbursed_usd'), 2),
                'total_loan_due_usd' => round((float) $enrichedGrowers->sum('total_loan_due_usd'), 2),
                'total_recovered_usd' => round((float) $enrichedGrowers->sum('stop_order_recovered_usd'), 2),
                'outstanding_grower_debt_usd' => round((float) $enrichedGrowers->sum('loan_balance_usd'), 2),
                'total_kg_bought' => $totalKg,
                'avg_price_per_kg' => $totalKg > 0 ? round($totalGross / $totalKg, 2) : 0.0,
                'alp_compliant_count' => $enrichedGrowers->where('alp_compliant', true)->count(),
                'woodlot_compliant_count' => $enrichedGrowers->where('woodlot_compliant', true)->count(),
            ],
            'branches' => Branch::where('tenant_id', $tenantId)->get(['id', 'name', 'code']),
            'growers' => $enrichedGrowers,
            'inputs' => $inputs->take(100)->map(fn (TobaccoInputIssue $i) => [
                ...$i->toArray(),
                'grower_name' => $growerMap[$i->grower_id]?->full_name ?? 'Grower #'.$i->grower_id,
                'timb_grower_number' => $growerMap[$i->grower_id]?->timb_grower_number ?? '—',
            ])->values(),
            'visits' => $visits->take(100)->map(fn (TobaccoAgronomyVisit $v) => [
                ...$v->toArray(),
                'grower_name' => $growerMap[$v->grower_id]?->full_name ?? 'Grower #'.$v->grower_id,
                'timb_grower_number' => $growerMap[$v->grower_id]?->timb_grower_number ?? '—',
            ])->values(),
            'bales' => $bales->take(150)->map(fn (TobaccoBaleSale $b) => [
                ...$b->toArray(),
                'grower_name' => $growerMap[$b->grower_id]?->full_name ?? 'Grower #'.$b->grower_id,
                'timb_grower_number' => $growerMap[$b->grower_id]?->timb_grower_number ?? '—',
            ])->values(),
            'options' => [
                'input_categories' => self::INPUT_CATEGORIES,
                'crop_stages' => self::CROP_STAGES,
            ],
            'permissions' => [
                'can_field' => $user->canDo('agri.field'),
                'can_manage' => $user->canDo('agri.manage'),
            ],
        ];
    }

    public function saveGrower(User $user, array $data): TobaccoGrower
    {
        $branchId = ! empty($data['branch_id']) ? (int) $data['branch_id'] : (int) Branch::where('tenant_id', $user->tenant_id)->value('id');
        $growerClass = $data['grower_class'] ?? 'small_scale';
        $defaultMin = $growerClass === 'commercial' ? 4000.00 : 1000.00;

        $grower = TobaccoGrower::create([
            'tenant_id' => $user->tenant_id,
            'branch_id' => $branchId,
            'timb_grower_number' => strtoupper(trim($data['timb_grower_number'])),
            'full_name' => $data['full_name'],
            'national_id' => trim($data['national_id']),
            'phone' => trim($data['phone']),
            'season' => $data['season'] ?? '2026/27',
            'province' => $data['province'] ?? null,
            'district' => $data['district'] ?? null,
            'farm_name' => $data['farm_name'] ?? null,
            'grower_class' => $growerClass,
            'contracted_hectares' => (float) ($data['contracted_hectares'] ?? 1),
            'timb_min_package_per_ha' => (float) ($data['timb_min_package_per_ha'] ?? $defaultMin),
            'interest_rate_seasonal' => (float) ($data['interest_rate_seasonal'] ?? 12),
            'nostro_account' => $data['nostro_account'] ?? null,
            'zwg_account' => $data['zwg_account'] ?? null,
            'alp_compliant' => array_key_exists('alp_compliant', $data) ? (bool) $data['alp_compliant'] : true,
            'woodlot_compliant' => array_key_exists('woodlot_compliant', $data) ? (bool) $data['woodlot_compliant'] : true,
            'contract_status' => $data['contract_status'] ?? 'active',
        ]);
        Audit::record('agri.tobacco_grower.created', (string) $grower->id, ['timb' => $grower->timb_grower_number]);

        return $grower;
    }

    public function issueInput(User $user, array $data): TobaccoInputIssue
    {
        $grower = TobaccoGrower::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['grower_id']);
        $qty = round((float) $data['quantity'], 2);
        $unitCost = round((float) $data['unit_cost_usd'], 2);
        $total = round($qty * $unitCost, 2);
        $issueDate = $data['issue_date'] ?? now()->format('Y-m-d');
        $seq = TobaccoInputIssue::where('tenant_id', $user->tenant_id)->count() + 1;
        $voucher = 'INP-'.now()->format('Ym').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        $journalId = null;
        if ($this->isLiveAccountingEnabled($user->tenant_id) && $total > 0) {
            $growerLoanAcc = $this->ensureAccount($user->tenant_id, '1220', 'Grower Seasonal Input Loans Receivable', 'asset', false);
            $creditAcc = ($data['category'] ?? '') === 'cash_advance'
                ? (ChartAccount::where('tenant_id', $user->tenant_id)->where('is_cash', true)->first() ?? $this->ensureAccount($user->tenant_id, '1010', 'Cash & Bank', 'asset', true))
                : $this->ensureAccount($user->tenant_id, '1320', 'Agricultural Input Stores Inventory', 'asset', false);

            $batch = app(AccountingLedger::class)->system($user, [
                'book' => 'live',
                'branch_id' => (int) ($grower->branch_id ?: Branch::where('tenant_id', $user->tenant_id)->value('id')),
                'date' => $issueDate,
                'source_type' => 'tobacco_input_issue',
                'source_id' => $voucher,
                'reference' => $voucher,
                'description' => "TIMB Input Issue {$voucher} ({$grower->timb_grower_number})",
                'cashflow' => 'operating',
                'lines' => [
                    ['account_id' => $growerLoanAcc->id, 'debit' => number_format($total, 2, '.', ''), 'credit' => '0.00'],
                    ['account_id' => $creditAcc->id, 'debit' => '0.00', 'credit' => number_format($total, 2, '.', '')],
                ],
            ]);
            $journalId = $batch->id;
        }

        return TobaccoInputIssue::create([
            'tenant_id' => $user->tenant_id,
            'branch_id' => $grower->branch_id,
            'grower_id' => $grower->id,
            'season' => $grower->season,
            'voucher_number' => $voucher,
            'issue_date' => $issueDate,
            'category' => $data['category'] ?? 'fertiliser',
            'item_description' => $data['item_description'],
            'quantity' => $qty,
            'unit' => $data['unit'] ?? 'bags',
            'unit_cost_usd' => $unitCost,
            'total_cost_usd' => $total,
            'issued_by' => $user->id,
            'journal_batch_id' => $journalId,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function recordAgronomyVisit(User $user, array $data): TobaccoAgronomyVisit
    {
        $grower = TobaccoGrower::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['grower_id']);

        $visit = TobaccoAgronomyVisit::create([
            'tenant_id' => $user->tenant_id,
            'grower_id' => $grower->id,
            'visit_date' => $data['visit_date'] ?? now()->format('Y-m-d'),
            'crop_stage' => $data['crop_stage'] ?? 'planting',
            'planted_hectares' => (float) ($data['planted_hectares'] ?? $grower->contracted_hectares),
            'estimated_yield_kg' => (float) ($data['estimated_yield_kg'] ?? 0),
            'crop_health' => $data['crop_health'] ?? 'good',
            'alp_verified' => array_key_exists('alp_verified', $data) ? (bool) $data['alp_verified'] : true,
            'woodlot_verified' => array_key_exists('woodlot_verified', $data) ? (bool) $data['woodlot_verified'] : true,
            'field_officer_id' => $user->id,
            'recommendations' => $data['recommendations'] ?? null,
        ]);

        $grower->update([
            'alp_compliant' => $visit->alp_verified,
            'woodlot_compliant' => $visit->woodlot_verified,
        ]);

        return $visit;
    }

    public function recordBaleSale(User $user, array $data): TobaccoBaleSale
    {
        $grower = TobaccoGrower::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['grower_id']);
        $massKg = round((float) $data['mass_kg'], 2);
        $pricePerKg = round((float) $data['price_per_kg_usd'], 4);
        $gross = round($massKg * $pricePerKg, 2);

        // Standard Zimbabwe statutory tobacco levies
        $timbLevy = round($gross * 0.003125, 2); // 0.3125%
        $afforestLevy = round($gross * 0.0075, 2); // 0.75%
        $trbLevy = round($gross * 0.0025, 2); // 0.25%
        $totalLevies = round($timbLevy + $afforestLevy + $trbLevy, 2);
        $afterLevies = max(0.0, round($gross - $totalLevies, 2));

        // Compute grower's current outstanding seasonal loan balance for automatic stop-order recovery
        $totalInputs = (float) TobaccoInputIssue::where('tenant_id', $user->tenant_id)->where('grower_id', $grower->id)->sum('total_cost_usd');
        $totalLoanDue = round($totalInputs * (1 + ((float) $grower->interest_rate_seasonal / 100)), 2);
        $alreadyRecovered = (float) TobaccoBaleSale::where('tenant_id', $user->tenant_id)->where('grower_id', $grower->id)->sum('stop_order_recovery_usd');
        $remainingDebt = max(0.0, round($totalLoanDue - $alreadyRecovered, 2));

        $stopOrderRecovery = min($afterLevies, $remainingDebt);
        $netPayout = max(0.0, round($afterLevies - $stopOrderRecovery, 2));

        $rbzUsdPct = isset($data['rbz_usd_retention_percent']) ? (float) $data['rbz_usd_retention_percent'] : 75.00;
        $payoutUsdNostro = round($netPayout * ($rbzUsdPct / 100), 2);
        $payoutZwgEquiv = round($netPayout - $payoutUsdNostro, 2);

        $saleDate = $data['sale_date'] ?? now()->format('Y-m-d');
        $barcode = strtoupper(trim($data['bale_barcode']));

        $journalId = null;
        if ($this->isLiveAccountingEnabled($user->tenant_id) && $gross > 0) {
            $tobaccoStock = $this->ensureAccount($user->tenant_id, '1350', 'Green Leaf Tobacco Inventory', 'asset', false);
            $growerLoanAcc = $this->ensureAccount($user->tenant_id, '1220', 'Grower Seasonal Input Loans Receivable', 'asset', false);
            $leviesPayable = $this->ensureAccount($user->tenant_id, '2160', 'TIMB & Statutory Tobacco Levies Payable', 'liability', false);
            $growerPayable = $this->ensureAccount($user->tenant_id, '2165', 'Tobacco Grower Payouts Payable', 'liability', false);

            $lines = [
                ['account_id' => $tobaccoStock->id, 'debit' => number_format($gross, 2, '.', ''), 'credit' => '0.00'],
            ];
            if ($totalLevies > 0) {
                $lines[] = ['account_id' => $leviesPayable->id, 'debit' => '0.00', 'credit' => number_format($totalLevies, 2, '.', '')];
            }
            if ($stopOrderRecovery > 0) {
                $lines[] = ['account_id' => $growerLoanAcc->id, 'debit' => '0.00', 'credit' => number_format($stopOrderRecovery, 2, '.', '')];
            }
            if ($netPayout > 0) {
                $lines[] = ['account_id' => $growerPayable->id, 'debit' => '0.00', 'credit' => number_format($netPayout, 2, '.', '')];
            }

            $batch = app(AccountingLedger::class)->system($user, [
                'book' => 'live',
                'branch_id' => (int) ($grower->branch_id ?: Branch::where('tenant_id', $user->tenant_id)->value('id')),
                'date' => $saleDate,
                'source_type' => 'tobacco_bale_sale',
                'source_id' => $barcode,
                'reference' => $barcode,
                'description' => "Tobacco Bale {$barcode} ({$grower->timb_grower_number})",
                'cashflow' => 'operating',
                'lines' => $lines,
            ]);
            $journalId = $batch->id;
        }

        return TobaccoBaleSale::create([
            'tenant_id' => $user->tenant_id,
            'branch_id' => $grower->branch_id,
            'grower_id' => $grower->id,
            'season' => $grower->season,
            'bale_barcode' => $barcode,
            'sale_date' => $saleDate,
            'timb_grade' => strtoupper(trim($data['timb_grade'] ?? 'L1F')),
            'mass_kg' => $massKg,
            'price_per_kg_usd' => $pricePerKg,
            'gross_proceeds_usd' => $gross,
            'timb_levy_usd' => $timbLevy,
            'afforestation_levy_usd' => $afforestLevy,
            'trb_levy_usd' => $trbLevy,
            'stop_order_recovery_usd' => $stopOrderRecovery,
            'net_grower_payout_usd' => $netPayout,
            'rbz_usd_retention_percent' => $rbzUsdPct,
            'payout_usd_nostro' => $payoutUsdNostro,
            'payout_zwg_equivalent_usd' => $payoutZwgEquiv,
            'journal_batch_id' => $journalId,
        ]);
    }

    // =========================================================================
    // FERTILISER PLANT-TO-FARMER
    // =========================================================================

    public function fertiliserDashboard(User $user): array
    {
        $tenantId = $user->tenant_id;

        $landed = FertiliserLandedCost::where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();
        $coas = FertiliserBatchCoa::where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();
        $dispatches = FertiliserDispatch::where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();
        $soilTests = FertiliserSoilTest::where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();

        return [
            'summary' => [
                'raw_mt_imported' => round((float) $landed->sum('quantity_mt'), 2),
                'total_landed_spend_usd' => round((float) $landed->sum('total_landed_usd'), 2),
                'batches_passed_qc' => $coas->where('qc_status', 'passed')->count(),
                'batches_quarantined' => $coas->whereIn('qc_status', ['quarantined', 'rejected'])->count(),
                'total_dispatched_mt' => round((float) $dispatches->sum('net_weight_mt'), 2),
                'total_dispatched_bags' => (int) $dispatches->sum('bags_50kg'),
                'soil_tests_count' => $soilTests->count(),
            ],
            'landed_costs' => $landed,
            'batch_coas' => $coas,
            'dispatches' => $dispatches,
            'soil_tests' => $soilTests,
            'permissions' => [
                'can_field' => $user->canDo('agri.field'),
                'can_manage' => $user->canDo('agri.manage'),
            ],
        ];
    }

    public function saveLandedCost(User $user, array $data): FertiliserLandedCost
    {
        $qtyMt = max(0.001, (float) $data['quantity_mt']);
        $fob = (float) $data['fob_cost_usd'];
        $freight = (float) ($data['ocean_freight_usd'] ?? 0);
        $clearing = (float) ($data['port_clearing_usd'] ?? 0);
        $haulage = (float) ($data['inland_haulage_usd'] ?? 0);
        $total = round($fob + $freight + $clearing + $haulage, 2);
        $perMt = round($total / $qtyMt, 2);
        $per50kg = round($perMt / 20, 2);

        return FertiliserLandedCost::create([
            'tenant_id' => $user->tenant_id,
            'shipment_ref' => strtoupper(trim($data['shipment_ref'])),
            'raw_material' => $data['raw_material'],
            'port_of_entry' => $data['port_of_entry'] ?? 'Beira',
            'arrival_date' => $data['arrival_date'] ?? now()->format('Y-m-d'),
            'quantity_mt' => $qtyMt,
            'fob_cost_usd' => $fob,
            'ocean_freight_usd' => $freight,
            'port_clearing_usd' => $clearing,
            'inland_haulage_usd' => $haulage,
            'total_landed_usd' => $total,
            'cost_per_mt_usd' => $perMt,
            'cost_per_50kg_bag_usd' => $per50kg,
            'status' => $data['status'] ?? 'received',
        ]);
    }

    public function saveBatchCoa(User $user, array $data): FertiliserBatchCoa
    {
        $qtyMt = (float) $data['quantity_mt'];
        $bags = ! empty($data['bags_50kg']) ? (int) $data['bags_50kg'] : (int) round($qtyMt * 20);

        return FertiliserBatchCoa::create([
            'tenant_id' => $user->tenant_id,
            'batch_number' => strtoupper(trim($data['batch_number'])),
            'product_blend' => $data['product_blend'],
            'production_date' => $data['production_date'] ?? now()->format('Y-m-d'),
            'quantity_mt' => $qtyMt,
            'bags_50kg' => $bags,
            'target_n' => (float) ($data['target_n'] ?? 0),
            'target_p' => (float) ($data['target_p'] ?? 0),
            'target_k' => (float) ($data['target_k'] ?? 0),
            'target_s' => (float) ($data['target_s'] ?? 0),
            'actual_n' => (float) ($data['actual_n'] ?? 0),
            'actual_p' => (float) ($data['actual_p'] ?? 0),
            'actual_k' => (float) ($data['actual_k'] ?? 0),
            'actual_s' => (float) ($data['actual_s'] ?? 0),
            'moisture_percent' => (float) ($data['moisture_percent'] ?? 1.0),
            'qc_status' => $data['qc_status'] ?? 'passed',
            'analyst_name' => $data['analyst_name'] ?? $user->name,
            'lab_notes' => $data['lab_notes'] ?? null,
        ]);
    }

    public function saveDispatch(User $user, array $data): FertiliserDispatch
    {
        $gross = (float) ($data['gross_weight_mt'] ?? 0);
        $tare = (float) ($data['tare_weight_mt'] ?? 0);
        $net = isset($data['net_weight_mt']) && (float) $data['net_weight_mt'] > 0
            ? (float) $data['net_weight_mt']
            : max(0.0, round($gross - $tare, 3));
        $bags = ! empty($data['bags_50kg']) ? (int) $data['bags_50kg'] : (int) round($net * 20);
        $seq = FertiliserDispatch::where('tenant_id', $user->tenant_id)->count() + 1;
        $waybill = $data['waybill_number'] ?? ('WB-'.now()->format('Ym').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT));

        return FertiliserDispatch::create([
            'tenant_id' => $user->tenant_id,
            'branch_id' => ! empty($data['branch_id']) ? (int) $data['branch_id'] : (int) Branch::where('tenant_id', $user->tenant_id)->value('id'),
            'batch_coa_id' => ! empty($data['batch_coa_id']) ? (int) $data['batch_coa_id'] : null,
            'waybill_number' => strtoupper(trim($waybill)),
            'dispatch_date' => $data['dispatch_date'] ?? now()->format('Y-m-d'),
            'destination_type' => $data['destination_type'] ?? 'regional_depot',
            'destination_name' => $data['destination_name'],
            'product_blend' => $data['product_blend'],
            'truck_reg' => $data['truck_reg'] ?? null,
            'driver_name' => $data['driver_name'] ?? null,
            'gross_weight_mt' => $gross,
            'tare_weight_mt' => $tare,
            'net_weight_mt' => $net,
            'bags_50kg' => $bags,
            'status' => $data['status'] ?? 'dispatched',
            'pod_signed_by' => $data['pod_signed_by'] ?? null,
            'delivered_at' => ($data['status'] ?? '') === 'delivered' ? now() : null,
        ]);
    }

    public function saveSoilTest(User $user, array $data): FertiliserSoilTest
    {
        $ha = (float) ($data['hectares'] ?? 1);
        $ph = (float) ($data['soil_ph'] ?? 5.5);
        $basal = (float) ($data['basal_kg_per_ha'] ?? 600);
        $top = (float) ($data['top_dressing_kg_per_ha'] ?? 150);
        $lime = isset($data['lime_kg_per_ha']) ? (float) $data['lime_kg_per_ha'] : ($ph < 5.2 ? 1000.0 : 0.0);
        $totalBags = (int) ceil((($basal + $top + $lime) * $ha) / 50);

        return FertiliserSoilTest::create([
            'tenant_id' => $user->tenant_id,
            'farmer_name' => $data['farmer_name'],
            'district' => $data['district'] ?? null,
            'target_crop' => $data['target_crop'] ?? 'Tobacco',
            'hectares' => $ha,
            'soil_ph' => $ph,
            'recommended_blend' => $data['recommended_blend'] ?? 'Compound C (6-15-12) + AN',
            'basal_kg_per_ha' => $basal,
            'top_dressing_kg_per_ha' => $top,
            'lime_kg_per_ha' => $lime,
            'total_50kg_bags_required' => $totalBags,
            'agronomist_notes' => $data['agronomist_notes'] ?? null,
        ]);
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
