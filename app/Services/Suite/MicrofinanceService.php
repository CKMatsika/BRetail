<?php

namespace App\Services\Suite;

use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\MfiBorrower;
use App\Models\MfiCollateral;
use App\Models\MfiLoan;
use App\Models\MfiLoanProduct;
use App\Models\MfiLoanSchedule;
use App\Models\MfiRepayment;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\Audit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MicrofinanceService
{
    public const PRODUCT_CATEGORIES = [
        'salary_ssb' => 'Salary-Based (SSB Civil Service)',
        'private_payroll' => 'Private Sector Payroll',
        'sme_working_capital' => 'SME Working Capital',
        'asset_backed' => 'Asset-Backed / Collateral Loan',
        'group_solidarity' => 'Group / Solidarity (Mukando)',
        'order_finance' => 'Order / Invoice Finance',
    ];

    public const SECTORS = [
        'consumption' => 'Consumption / Personal',
        'agriculture' => 'Agriculture & Farming',
        'retail_trade' => 'Retail & Wholesale Trade',
        'manufacturing' => 'Manufacturing & Artisanal',
        'services' => 'Services & Professions',
        'housing' => 'Housing & Home Improvement',
        'transport' => 'Transport & Logistics',
    ];

    public const CHANNELS = [
        'ssb_deduction' => 'SSB Civil Service Deduction',
        'payroll_deduction' => 'Corporate Payroll Deduction',
        'ecocash' => 'EcoCash Mobile Money',
        'innbucks' => 'InnBucks',
        'bank_transfer' => 'Bank Transfer / RTGS / ZIPIT',
        'cash_vault' => 'Branch Cash Vault',
    ];

    private function allowedBranchIds(User $user): ?array
    {
        if ($user->role?->company_wide) {
            return null;
        }

        return $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
    }

    private function scopeBranch($query, ?array $branchIds)
    {
        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        return $query;
    }

    public function lendingDashboard(User $user, ?int $branchFilter = null): array
    {
        $tenantId = $user->tenant_id;
        $allowed = $this->allowedBranchIds($user);

        $branches = Branch::where('tenant_id', $tenantId)
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))
            ->get(['id', 'name', 'code']);
        $branchMap = $branches->pluck('name', 'id');

        $products = MfiLoanProduct::where('tenant_id', $tenantId)->orderBy('id')->get();
        $productMap = $products->keyBy('id');

        $borrowersQ = $this->scopeBranch(MfiBorrower::where('tenant_id', $tenantId), $allowed);
        if ($branchFilter) {
            $borrowersQ->where('branch_id', $branchFilter);
        }
        $borrowers = $borrowersQ->orderByDesc('id')->limit(200)->get();
        $borrowerMap = $borrowers->keyBy('id');

        $loansQ = $this->scopeBranch(MfiLoan::where('tenant_id', $tenantId), $allowed);
        if ($branchFilter) {
            $loansQ->where('branch_id', $branchFilter);
        }
        $loans = $loansQ->orderByDesc('id')->limit(200)->get();

        $loanIds = $loans->pluck('id')->all();
        $schedulesByLoan = empty($loanIds)
            ? collect()
            : MfiLoanSchedule::where('tenant_id', $tenantId)
                ->whereIn('loan_id', $loanIds)
                ->orderBy('instalment_no')
                ->get()
                ->groupBy('loan_id');

        $collaterals = empty($loanIds)
            ? collect()
            : MfiCollateral::where('tenant_id', $tenantId)->whereIn('loan_id', $loanIds)->orderByDesc('id')->get();
        $collateralByLoan = $collaterals->groupBy('loan_id');

        $repaymentsQ = $this->scopeBranch(MfiRepayment::where('tenant_id', $tenantId), $allowed);
        if ($branchFilter) {
            $repaymentsQ->where('branch_id', $branchFilter);
        }
        $repayments = $repaymentsQ->orderByDesc('id')->limit(100)->get();
        $loanMap = $loans->keyBy('id');
        $userNames = User::where('tenant_id', $tenantId)->pluck('name', 'id');

        $enrichedLoans = $loans->map(function (MfiLoan $loan) use ($borrowerMap, $productMap, $branchMap, $schedulesByLoan, $collateralByLoan, $userNames) {
            $b = $borrowerMap->get($loan->borrower_id);
            $p = $productMap->get($loan->product_id);
            $sched = $schedulesByLoan->get($loan->id, collect());
            $colls = $collateralByLoan->get($loan->id, collect());
            $totalFsv = (float) $colls->sum('forced_sale_value');
            $ltv = $totalFsv > 0 ? round(((float) $loan->principal_amount / $totalFsv) * 100, 1) : null;
            $daysArrears = $this->computeDaysInArrears($sched);

            return [
                'id' => $loan->id,
                'loan_number' => $loan->loan_number,
                'branch_id' => $loan->branch_id,
                'branch_name' => $branchMap[$loan->branch_id] ?? 'Head Office',
                'borrower_id' => $loan->borrower_id,
                'borrower_name' => $b?->full_name ?? 'Borrower #'.$loan->borrower_id,
                'borrower_code' => $b?->borrower_code,
                'ec_number' => $b?->ec_number,
                'product_id' => $loan->product_id,
                'product_name' => $p?->name ?? 'Product #'.$loan->product_id,
                'loan_officer_name' => $userNames[$loan->loan_officer_id] ?? 'Unassigned',
                'currency' => $loan->currency,
                'principal_amount' => (float) $loan->principal_amount,
                'tenure_months' => $loan->tenure_months,
                'interest_method' => $loan->interest_method,
                'interest_rate_monthly' => (float) $loan->interest_rate_monthly,
                'establishment_fee' => (float) $loan->establishment_fee,
                'insurance_fee' => (float) $loan->insurance_fee,
                'total_interest' => (float) $loan->total_interest,
                'total_repayable' => (float) $loan->total_repayable,
                'monthly_instalment' => (float) $loan->monthly_instalment,
                'principal_paid' => (float) $loan->principal_paid,
                'interest_paid' => (float) $loan->interest_paid,
                'outstanding_balance' => (float) $loan->outstanding_balance,
                'dti_ratio_percent' => (float) $loan->dti_ratio_percent,
                'status' => $loan->status,
                'application_date' => $loan->application_date?->format('Y-m-d'),
                'disbursement_date' => $loan->disbursement_date?->format('Y-m-d'),
                'maturity_date' => $loan->maturity_date?->format('Y-m-d'),
                'disbursement_channel' => $loan->disbursement_channel,
                'disbursement_reference' => $loan->disbursement_reference,
                'days_in_arrears' => $daysArrears,
                'collateral_fsv' => round($totalFsv, 2),
                'ltv_percent' => $ltv,
                'purpose' => $loan->purpose,
                'schedule' => $sched->map(fn (MfiLoanSchedule $s) => [
                    'id' => $s->id,
                    'instalment_no' => $s->instalment_no,
                    'due_date' => $s->due_date?->format('Y-m-d'),
                    'principal_due' => (float) $s->principal_due,
                    'interest_due' => (float) $s->interest_due,
                    'fees_due' => (float) $s->fees_due,
                    'total_due' => (float) $s->total_due,
                    'principal_paid' => (float) $s->principal_paid,
                    'interest_paid' => (float) $s->interest_paid,
                    'status' => $s->status,
                ])->values(),
            ];
        })->values();

        $activeLoans = $enrichedLoans->whereIn('status', ['active', 'defaulted']);
        $company = \App\Models\Company::where('tenant_id', $tenantId)->first();
        $portalSlug = $company?->mfi_portal_slug ?: (\Illuminate\Support\Str::slug($company?->name ?: 'mfi').'-'.$tenantId);
        if ($company && ! $company->mfi_portal_slug) {
            $company->update(['mfi_portal_slug' => $portalSlug]);
        }

        return [
            'portal_slug' => $portalSlug,
            'borrower_app_url' => url('/mfi-app/'.$portalSlug),
            'summary' => [
                'active_loan_count' => $activeLoans->count(),
                'pending_approval_count' => $enrichedLoans->where('status', 'pending_approval')->count(),
                'total_disbursed_principal' => round((float) $enrichedLoans->whereIn('status', ['active', 'defaulted', 'settled'])->sum('principal_amount'), 2),
                'outstanding_book' => round((float) $activeLoans->sum('outstanding_balance'), 2),
                'total_collected' => round((float) $repayments->sum('amount'), 2),
                'borrower_count' => $borrowers->count(),
                'verified_kyc_count' => $borrowers->where('kyc_status', 'verified')->count(),
            ],
            'branches' => $branches,
            'products' => $products,
            'borrowers' => $borrowers->map(fn (MfiBorrower $b) => [
                ...$b->toArray(),
                'branch_name' => $branchMap[$b->branch_id] ?? 'Head Office',
            ])->values(),
            'loans' => $enrichedLoans,
            'collaterals' => $collaterals->map(fn (MfiCollateral $c) => [
                ...$c->toArray(),
                'loan_number' => $loanMap[$c->loan_id]?->loan_number ?? 'Loan #'.$c->loan_id,
            ])->values(),
            'repayments' => $repayments->map(fn (MfiRepayment $r) => [
                ...$r->toArray(),
                'loan_number' => $loanMap[$r->loan_id]?->loan_number ?? 'Loan #'.$r->loan_id,
                'recorded_by_name' => $userNames[$r->recorded_by] ?? 'System',
            ])->values(),
            'options' => [
                'categories' => self::PRODUCT_CATEGORIES,
                'sectors' => self::SECTORS,
                'channels' => self::CHANNELS,
            ],
            'permissions' => [
                'can_originate' => $user->canDo('mfi.originate'),
                'can_approve' => $user->canDo('mfi.approve'),
                'can_manage' => $user->canDo('mfi.manage'),
            ],
        ];
    }

    public function portfolioDashboard(User $user, ?int $branchFilter = null): array
    {
        $tenantId = $user->tenant_id;
        $allowed = $this->allowedBranchIds($user);

        $branches = Branch::where('tenant_id', $tenantId)
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))
            ->get(['id', 'name', 'code']);
        $branchMap = $branches->pluck('name', 'id');

        $loansQ = $this->scopeBranch(
            MfiLoan::where('tenant_id', $tenantId)->whereIn('status', ['active', 'defaulted']),
            $allowed
        );
        if ($branchFilter) {
            $loansQ->where('branch_id', $branchFilter);
        }
        $loans = $loansQ->get();
        $loanIds = $loans->pluck('id')->all();

        $schedulesByLoan = empty($loanIds)
            ? collect()
            : MfiLoanSchedule::where('tenant_id', $tenantId)
                ->whereIn('loan_id', $loanIds)
                ->orderBy('instalment_no')
                ->get()
                ->groupBy('loan_id');

        $borrowers = MfiBorrower::where('tenant_id', $tenantId)
            ->whereIn('id', $loans->pluck('borrower_id')->unique()->all())
            ->get()
            ->keyBy('id');

        $collateralFsvByLoan = empty($loanIds)
            ? collect()
            : MfiCollateral::where('tenant_id', $tenantId)
                ->whereIn('loan_id', $loanIds)
                ->whereIn('custody_status', ['pledged', 'held_in_vault'])
                ->groupBy('loan_id')
                ->selectRaw('loan_id, COALESCE(SUM(forced_sale_value), 0) as total_fsv')
                ->pluck('total_fsv', 'loan_id');

        $userNames = User::where('tenant_id', $tenantId)->pluck('name', 'id');

        $buckets = [
            'standard' => ['label' => 'Standard (Current, 0 Days)', 'rate' => 1.0, 'count' => 0, 'balance' => 0.0, 'provision' => 0.0],
            'special_mention' => ['label' => 'Special Mention (PAR 1–30)', 'rate' => 5.0, 'count' => 0, 'balance' => 0.0, 'provision' => 0.0],
            'substandard' => ['label' => 'Substandard (PAR 31–60)', 'rate' => 20.0, 'count' => 0, 'balance' => 0.0, 'provision' => 0.0],
            'doubtful' => ['label' => 'Doubtful (PAR 61–90)', 'rate' => 50.0, 'count' => 0, 'balance' => 0.0, 'provision' => 0.0],
            'loss' => ['label' => 'Loss / NPL (PAR 90+)', 'rate' => 100.0, 'count' => 0, 'balance' => 0.0, 'provision' => 0.0],
        ];

        $ifrs9Stages = [
            'stage_1' => ['stage' => 'Stage 1', 'label' => 'Stage 1 — 12-Month ECL (0–30 Days)', 'pd_percent' => 2.5, 'count' => 0, 'ead' => 0.0, 'ecl' => 0.0],
            'stage_2' => ['stage' => 'Stage 2', 'label' => 'Stage 2 — Lifetime ECL / SICR (31–90 Days)', 'pd_percent' => 25.0, 'count' => 0, 'ead' => 0.0, 'ecl' => 0.0],
            'stage_3' => ['stage' => 'Stage 3', 'label' => 'Stage 3 — Credit-Impaired / NPL (>90 Days)', 'pd_percent' => 100.0, 'count' => 0, 'ead' => 0.0, 'ecl' => 0.0],
        ];

        $loanRiskRows = [];
        $par30Balance = 0.0;
        $par90Balance = 0.0;
        $totalBook = 0.0;

        foreach ($loans as $loan) {
            $bal = (float) $loan->outstanding_balance;
            $totalBook += $bal;
            $days = $this->computeDaysInArrears($schedulesByLoan->get($loan->id, collect()));
            $class = $this->classifyRbzBucket($days);
            $rate = $buckets[$class]['rate'];
            $prov = round($bal * ($rate / 100), 2);

            $buckets[$class]['count']++;
            $buckets[$class]['balance'] = round($buckets[$class]['balance'] + $bal, 2);
            $buckets[$class]['provision'] = round($buckets[$class]['provision'] + $prov, 2);

            // IFRS 9 3-Stage ECL calculation (PD * Collateral-Adjusted LGD * EAD)
            $stageKey = $days > 90 ? 'stage_3' : ($days > 30 ? 'stage_2' : 'stage_1');
            $pd = $ifrs9Stages[$stageKey]['pd_percent'] / 100.0;
            $fsv = (float) ($collateralFsvByLoan[$loan->id] ?? 0);
            if ($fsv > 0 && $bal > 0) {
                $recoveryRate = min(0.85, ($fsv * 0.80) / $bal);
                $lgd = max(0.15, 1.0 - $recoveryRate);
            } else {
                $lgd = 0.65;
            }
            $ecl = round($bal * $pd * $lgd, 2);
            $ifrs9Stages[$stageKey]['count']++;
            $ifrs9Stages[$stageKey]['ead'] = round($ifrs9Stages[$stageKey]['ead'] + $bal, 2);
            $ifrs9Stages[$stageKey]['ecl'] = round($ifrs9Stages[$stageKey]['ecl'] + $ecl, 2);

            if ($days > 30) {
                $par30Balance += $bal;
            }
            if ($days > 90) {
                $par90Balance += $bal;
            }

            $borrower = $borrowers->get($loan->borrower_id);
            $loanRiskRows[] = [
                'id' => $loan->id,
                'loan_number' => $loan->loan_number,
                'branch_id' => $loan->branch_id,
                'branch_name' => $branchMap[$loan->branch_id] ?? 'Head Office',
                'loan_officer_id' => $loan->loan_officer_id,
                'loan_officer_name' => $userNames[$loan->loan_officer_id] ?? 'Unassigned',
                'borrower_name' => $borrower?->full_name ?? 'Borrower #'.$loan->borrower_id,
                'gender' => $borrower?->gender ?? 'unspecified',
                'sector' => $borrower?->sector ?? 'consumption',
                'currency' => $loan->currency,
                'outstanding_balance' => round($bal, 2),
                'days_in_arrears' => $days,
                'rbz_class' => $class,
                'rbz_class_label' => $buckets[$class]['label'],
                'provision_rate' => $rate,
                'required_provision' => $prov,
                'ifrs9_stage' => $ifrs9Stages[$stageKey]['stage'],
                'lgd_percent' => round($lgd * 100, 1),
                'ifrs9_ecl' => $ecl,
            ];
        }

        $riskCol = collect($loanRiskRows);
        $totalRequiredProvision = round((float) collect($buckets)->sum('provision'), 2);
        $ifrs9TotalEcl = round((float) collect($ifrs9Stages)->sum('ecl'), 2);
        $regulatoryReserveTransfer = max(0.0, round($totalRequiredProvision - $ifrs9TotalEcl, 2));
        $par30Ratio = $totalBook > 0 ? round(($par30Balance / $totalBook) * 100, 2) : 0.0;
        $par90Ratio = $totalBook > 0 ? round(($par90Balance / $totalBook) * 100, 2) : 0.0;

        // Branch breakdown
        $branchScorecard = $riskCol->groupBy('branch_name')->map(function ($rows, $bName) {
            $bal = (float) $rows->sum('outstanding_balance');
            $p30 = (float) $rows->where('days_in_arrears', '>', 30)->sum('outstanding_balance');

            return [
                'branch_name' => $bName,
                'loan_count' => $rows->count(),
                'outstanding_balance' => round($bal, 2),
                'par_30_balance' => round($p30, 2),
                'par_30_ratio' => $bal > 0 ? round(($p30 / $bal) * 100, 2) : 0.0,
                'required_provision' => round((float) $rows->sum('required_provision'), 2),
            ];
        })->values();

        // Loan officer breakdown
        $officerScorecard = $riskCol->groupBy('loan_officer_name')->map(function ($rows, $oName) {
            $bal = (float) $rows->sum('outstanding_balance');
            $p30 = (float) $rows->where('days_in_arrears', '>', 30)->sum('outstanding_balance');

            return [
                'officer_name' => $oName,
                'loan_count' => $rows->count(),
                'outstanding_balance' => round($bal, 2),
                'par_30_ratio' => $bal > 0 ? round(($p30 / $bal) * 100, 2) : 0.0,
                'required_provision' => round((float) $rows->sum('required_provision'), 2),
            ];
        })->values();

        // Sector & Gender breakdown for RBZ Quarterly Return
        $sectorBreakdown = $riskCol->groupBy('sector')->map(fn ($rows, $s) => [
            'sector' => $s,
            'sector_label' => self::SECTORS[$s] ?? ucfirst($s),
            'loan_count' => $rows->count(),
            'outstanding_balance' => round((float) $rows->sum('outstanding_balance'), 2),
        ])->values();

        $genderBreakdown = $riskCol->groupBy('gender')->map(fn ($rows, $g) => [
            'gender' => ucfirst($g),
            'loan_count' => $rows->count(),
            'outstanding_balance' => round((float) $rows->sum('outstanding_balance'), 2),
        ])->values();

        return [
            'summary' => [
                'active_loans' => $loans->count(),
                'gross_loan_portfolio' => round($totalBook, 2),
                'par_30_balance' => round($par30Balance, 2),
                'par_30_ratio' => $par30Ratio,
                'par_90_balance' => round($par90Balance, 2),
                'par_90_ratio' => $par90Ratio,
                'required_provision' => $totalRequiredProvision,
                'ifrs9_total_ecl' => $ifrs9TotalEcl,
                'rbz_regulatory_reserve_transfer' => $regulatoryReserveTransfer,
                'net_loan_portfolio' => round(max(0, $totalBook - max($totalRequiredProvision, $ifrs9TotalEcl)), 2),
            ],
            'rbz_buckets' => array_values($buckets),
            'ifrs9_stages' => array_values($ifrs9Stages),
            'branch_scorecard' => $branchScorecard,
            'officer_scorecard' => $officerScorecard,
            'sector_breakdown' => $sectorBreakdown,
            'gender_breakdown' => $genderBreakdown,
            'watchlist' => $riskCol->where('days_in_arrears', '>', 0)->sortByDesc('days_in_arrears')->values(),
            'branches' => $branches,
            'permissions' => [
                'can_manage' => $user->canDo('mfi.manage'),
                'can_approve' => $user->canDo('mfi.approve'),
            ],
        ];
    }

    public function saveProduct(User $user, array $data, ?int $id = null): MfiLoanProduct
    {
        $payload = [
            'code' => strtoupper(trim($data['code'])),
            'name' => $data['name'],
            'category' => $data['category'] ?? 'salary_ssb',
            'currency' => strtoupper($data['currency'] ?? 'USD'),
            'interest_method' => $data['interest_method'] ?? 'reducing_balance',
            'interest_rate_monthly' => (float) ($data['interest_rate_monthly'] ?? 10),
            'establishment_fee_percent' => (float) ($data['establishment_fee_percent'] ?? 5),
            'insurance_fee_percent' => (float) ($data['insurance_fee_percent'] ?? 1),
            'penalty_rate_monthly' => (float) ($data['penalty_rate_monthly'] ?? 5),
            'min_amount' => (float) ($data['min_amount'] ?? 50),
            'max_amount' => (float) ($data['max_amount'] ?? 25000),
            'min_tenure_months' => (int) ($data['min_tenure_months'] ?? 1),
            'max_tenure_months' => (int) ($data['max_tenure_months'] ?? 24),
            'max_dti_percent' => (float) ($data['max_dti_percent'] ?? 40),
            'requires_collateral' => (bool) ($data['requires_collateral'] ?? false),
            'active' => array_key_exists('active', $data) ? (bool) $data['active'] : true,
        ];

        if ($id) {
            $product = MfiLoanProduct::where('tenant_id', $user->tenant_id)->findOrFail($id);
            $product->update($payload);

            return $product;
        }

        return MfiLoanProduct::create(['tenant_id' => $user->tenant_id, ...$payload]);
    }

    public function saveBorrower(User $user, array $data, ?int $id = null): MfiBorrower
    {
        $branchId = ! empty($data['branch_id'])
            ? (int) $data['branch_id']
            : (int) ($user->branches()->value('branches.id') ?: Branch::where('tenant_id', $user->tenant_id)->value('id'));

        $payload = [
            'branch_id' => $branchId,
            'full_name' => $data['full_name'],
            'gender' => $data['gender'] ?? 'unspecified',
            'national_id' => trim($data['national_id']),
            'phone' => trim($data['phone']),
            'email' => $data['email'] ?? null,
            'borrower_type' => $data['borrower_type'] ?? 'civil_servant',
            'ec_number' => ! empty($data['ec_number']) ? strtoupper(trim($data['ec_number'])) : null,
            'employer_name' => $data['employer_name'] ?? null,
            'sector' => $data['sector'] ?? 'consumption',
            'monthly_net_income' => (float) ($data['monthly_net_income'] ?? 0),
            'payout_channel' => $data['payout_channel'] ?? 'ecocash',
            'payout_account' => $data['payout_account'] ?? null,
            'next_of_kin_name' => $data['next_of_kin_name'] ?? null,
            'next_of_kin_phone' => $data['next_of_kin_phone'] ?? null,
            'kyc_status' => $data['kyc_status'] ?? 'pending',
            'is_pep' => (bool) ($data['is_pep'] ?? false),
            'managed_document_id' => ! empty($data['managed_document_id']) ? (int) $data['managed_document_id'] : null,
            'address' => $data['address'] ?? null,
        ];

        if ($id) {
            $borrower = MfiBorrower::where('tenant_id', $user->tenant_id)->findOrFail($id);
            $borrower->update($payload);

            return $borrower;
        }

        $nextSeq = MfiBorrower::where('tenant_id', $user->tenant_id)->count() + 1;
        $code = 'BRW-'.str_pad((string) $nextSeq, 5, '0', STR_PAD_LEFT);

        return MfiBorrower::create([
            'tenant_id' => $user->tenant_id,
            'borrower_code' => $code,
            ...$payload,
        ]);
    }

    public function createLoan(User $user, array $data): MfiLoan
    {
        $borrower = MfiBorrower::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['borrower_id']);
        if ($borrower->kyc_status === 'rejected') {
            throw ValidationException::withMessages(['borrower_id' => 'Cannot originate a loan for a KYC-rejected borrower.']);
        }

        $product = MfiLoanProduct::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['product_id']);
        $principal = round((float) $data['principal_amount'], 2);
        $tenure = (int) $data['tenure_months'];

        if ($principal < (float) $product->min_amount || $principal > (float) $product->max_amount) {
            throw ValidationException::withMessages([
                'principal_amount' => "Principal must be between {$product->min_amount} and {$product->max_amount} {$product->currency}.",
            ]);
        }
        if ($tenure < $product->min_tenure_months || $tenure > $product->max_tenure_months) {
            throw ValidationException::withMessages([
                'tenure_months' => "Tenure must be between {$product->min_tenure_months} and {$product->max_tenure_months} months.",
            ]);
        }

        $rate = isset($data['interest_rate_monthly']) ? (float) $data['interest_rate_monthly'] : (float) $product->interest_rate_monthly;
        $method = $data['interest_method'] ?? $product->interest_method;
        $estFee = round($principal * ((float) $product->establishment_fee_percent / 100), 2);
        $insFee = round($principal * ((float) $product->insurance_fee_percent / 100), 2);

        $appDate = ! empty($data['application_date']) ? Carbon::parse($data['application_date']) : now();
        $firstRepay = ! empty($data['first_repayment_date'])
            ? Carbon::parse($data['first_repayment_date'])
            : $appDate->copy()->addMonth();

        $scheduleRows = $this->buildSchedule($principal, $tenure, $rate, $method, $firstRepay);
        $totalInterest = round((float) collect($scheduleRows)->sum('interest_due'), 2);
        $totalRepayable = round($principal + $totalInterest + $estFee + $insFee, 2);
        $monthlyInstalment = count($scheduleRows) > 0 ? (float) $scheduleRows[0]['total_due'] : 0.0;

        $netIncome = (float) $borrower->monthly_net_income;
        $dti = $netIncome > 0 ? round(($monthlyInstalment / $netIncome) * 100, 2) : 0.0;

        if ($netIncome > 0 && $dti > (float) $product->max_dti_percent && empty($data['override_dti'])) {
            throw ValidationException::withMessages([
                'principal_amount' => "Affordability check failed: monthly instalment ({$monthlyInstalment}) is {$dti}% of net income, exceeding product DTI cap of {$product->max_dti_percent}%.",
            ]);
        }

        return DB::transaction(function () use ($user, $borrower, $product, $data, $principal, $tenure, $rate, $method, $estFee, $insFee, $totalInterest, $totalRepayable, $monthlyInstalment, $dti, $appDate, $firstRepay, $scheduleRows) {
            $seq = MfiLoan::where('tenant_id', $user->tenant_id)->count() + 1;
            $loanNo = 'LN-'.now()->format('Ym').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $branchId = ! empty($data['branch_id']) ? (int) $data['branch_id'] : $borrower->branch_id;

            $loan = MfiLoan::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $branchId,
                'borrower_id' => $borrower->id,
                'product_id' => $product->id,
                'loan_officer_id' => $user->id,
                'loan_number' => $loanNo,
                'currency' => $product->currency,
                'principal_amount' => $principal,
                'tenure_months' => $tenure,
                'interest_method' => $method,
                'interest_rate_monthly' => $rate,
                'establishment_fee' => $estFee,
                'insurance_fee' => $insFee,
                'total_interest' => $totalInterest,
                'total_repayable' => $totalRepayable,
                'monthly_instalment' => $monthlyInstalment,
                'outstanding_balance' => $totalRepayable,
                'dti_ratio_percent' => $dti,
                'status' => 'pending_approval',
                'application_date' => $appDate->format('Y-m-d'),
                'first_repayment_date' => $firstRepay->format('Y-m-d'),
                'maturity_date' => end($scheduleRows)['due_date'],
                'purpose' => $data['purpose'] ?? null,
            ]);

            foreach ($scheduleRows as $idx => $row) {
                $feesDue = $idx === 0 ? round($estFee + $insFee, 2) : 0.0;
                MfiLoanSchedule::create([
                    'tenant_id' => $user->tenant_id,
                    'loan_id' => $loan->id,
                    'instalment_no' => $row['instalment_no'],
                    'due_date' => $row['due_date'],
                    'principal_due' => $row['principal_due'],
                    'interest_due' => $row['interest_due'],
                    'fees_due' => $feesDue,
                    'total_due' => round($row['principal_due'] + $row['interest_due'] + $feesDue, 2),
                    'status' => 'pending',
                ]);
            }

            Audit::record('mfi.loan.created', (string) $loan->id, ['loan_number' => $loan->loan_number, 'principal' => $principal]);

            return $loan;
        });
    }

    public function approveLoan(User $user, int $loanId, string $decision = 'approved', ?string $notes = null): MfiLoan
    {
        abort_unless($user->canDo('mfi.approve'), 403, 'Credit approval permission (mfi.approve) is required.');
        $loan = MfiLoan::where('tenant_id', $user->tenant_id)->findOrFail($loanId);

        if ($loan->status !== 'pending_approval') {
            throw ValidationException::withMessages(['status' => 'Only pending applications can be approved or rejected.']);
        }

        $newStatus = $decision === 'rejected' ? 'rejected' : 'approved';
        $loan->update([
            'status' => $newStatus,
            'approved_by' => $user->id,
            'approved_at' => now(),
            'approval_notes' => $notes,
        ]);

        Audit::record("mfi.loan.{$newStatus}", (string) $loan->id, ['loan_number' => $loan->loan_number]);

        return $loan;
    }

    public function disburseLoan(User $user, int $loanId, array $data): MfiLoan
    {
        abort_unless($user->canDo('mfi.approve'), 403, 'Disbursement requires mfi.approve permission.');
        $loan = MfiLoan::where('tenant_id', $user->tenant_id)->findOrFail($loanId);

        if (! in_array($loan->status, ['approved', 'pending_approval'], true)) {
            throw ValidationException::withMessages(['status' => 'Loan must be approved before disbursement.']);
        }

        return DB::transaction(function () use ($user, $loan, $data) {
            $disbDate = ! empty($data['disbursement_date']) ? Carbon::parse($data['disbursement_date']) : now();
            $channel = $data['disbursement_channel'] ?? 'ecocash';
            $ref = $data['disbursement_reference'] ?? ('DISB-'.$loan->loan_number);

            $journalId = $this->postDisbursementJournal($user, $loan, $disbDate->format('Y-m-d'), $ref);

            $loan->update([
                'status' => 'active',
                'approved_by' => $loan->approved_by ?: $user->id,
                'approved_at' => $loan->approved_at ?: now(),
                'disbursement_date' => $disbDate->format('Y-m-d'),
                'disbursement_channel' => $channel,
                'disbursement_reference' => $ref,
                'disbursed_by' => $user->id,
                'disbursement_journal_id' => $journalId,
            ]);

            Audit::record('mfi.loan.disbursed', (string) $loan->id, [
                'loan_number' => $loan->loan_number,
                'principal' => (float) $loan->principal_amount,
                'channel' => $channel,
            ]);

            return $loan->fresh();
        });
    }

    public function recordRepayment(User $user, array $data): MfiRepayment
    {
        $loan = MfiLoan::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['loan_id']);
        if (! in_array($loan->status, ['active', 'defaulted'], true)) {
            throw ValidationException::withMessages(['loan_id' => 'Repayments can only be posted to active or defaulted loans.']);
        }

        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Repayment amount must be positive.']);
        }

        return DB::transaction(function () use ($user, $loan, $data, $amount) {
            $payDate = ! empty($data['payment_date']) ? Carbon::parse($data['payment_date'])->format('Y-m-d') : now()->format('Y-m-d');
            $remaining = $amount;

            // Waterfall 1: Penalties
            $unpaidPenalties = max(0.0, round((float) $loan->penalties_charged - (float) $loan->penalties_paid, 2));
            $allocPenalty = min($remaining, $unpaidPenalties);
            $remaining = round($remaining - $allocPenalty, 2);

            $allocInterest = 0.0;
            $allocFees = 0.0;
            $allocPrincipal = 0.0;

            $schedules = MfiLoanSchedule::where('tenant_id', $user->tenant_id)
                ->where('loan_id', $loan->id)
                ->where('status', '!=', 'paid')
                ->orderBy('instalment_no')
                ->get();

            foreach ($schedules as $s) {
                if ($remaining <= 0) {
                    break;
                }

                // Waterfall 2: Interest
                $intRem = max(0.0, round((float) $s->interest_due - (float) $s->interest_paid, 2));
                $payInt = min($remaining, $intRem);
                $remaining = round($remaining - $payInt, 2);
                $allocInterest = round($allocInterest + $payInt, 2);

                // Waterfall 3: Fees
                $feeRem = max(0.0, round((float) $s->fees_due - (float) $s->fees_paid, 2));
                $payFee = min($remaining, $feeRem);
                $remaining = round($remaining - $payFee, 2);
                $allocFees = round($allocFees + $payFee, 2);

                // Waterfall 4: Principal
                $prinRem = max(0.0, round((float) $s->principal_due - (float) $s->principal_paid, 2));
                $payPrin = min($remaining, $prinRem);
                $remaining = round($remaining - $payPrin, 2);
                $allocPrincipal = round($allocPrincipal + $payPrin, 2);

                $newInt = round((float) $s->interest_paid + $payInt, 2);
                $newFee = round((float) $s->fees_paid + $payFee, 2);
                $newPrin = round((float) $s->principal_paid + $payPrin, 2);
                $totalPaidLine = round($newInt + $newFee + $newPrin, 2);
                $lineStatus = $totalPaidLine >= ((float) $s->total_due - 0.01) ? 'paid' : 'partial';

                $s->update([
                    'interest_paid' => $newInt,
                    'fees_paid' => $newFee,
                    'principal_paid' => $newPrin,
                    'status' => $lineStatus,
                    'paid_date' => $lineStatus === 'paid' ? $payDate : $s->paid_date,
                ]);
            }

            // Any overpayment reduces principal directly
            if ($remaining > 0) {
                $allocPrincipal = round($allocPrincipal + $remaining, 2);
            }

            $seq = MfiRepayment::where('tenant_id', $user->tenant_id)->count() + 1;
            $receiptNo = 'RCPT-'.now()->format('Ym').'-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);

            $journalId = $this->postRepaymentJournal(
                $user,
                $loan,
                $payDate,
                $receiptNo,
                $amount,
                $allocPenalty,
                $allocInterest,
                round($allocPrincipal + $allocFees, 2)
            );

            $repayment = MfiRepayment::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $loan->branch_id,
                'loan_id' => $loan->id,
                'receipt_number' => $receiptNo,
                'payment_date' => $payDate,
                'currency' => $loan->currency,
                'amount' => $amount,
                'allocated_penalty' => $allocPenalty,
                'allocated_interest' => $allocInterest,
                'allocated_fees' => $allocFees,
                'allocated_principal' => $allocPrincipal,
                'channel' => $data['channel'] ?? 'cash_vault',
                'reference' => $data['reference'] ?? null,
                'batch_code' => $data['batch_code'] ?? null,
                'recorded_by' => $user->id,
                'journal_batch_id' => $journalId,
                'notes' => $data['notes'] ?? null,
            ]);

            $newPrinPaid = round((float) $loan->principal_paid + $allocPrincipal, 2);
            $newIntPaid = round((float) $loan->interest_paid + $allocInterest, 2);
            $newFeePaid = round((float) $loan->fees_paid + $allocFees, 2);
            $newPenPaid = round((float) $loan->penalties_paid + $allocPenalty, 2);
            $newBalance = max(0.0, round((float) $loan->total_repayable + (float) $loan->penalties_charged - ($newPrinPaid + $newIntPaid + $newFeePaid + $newPenPaid), 2));

            $loan->update([
                'principal_paid' => $newPrinPaid,
                'interest_paid' => $newIntPaid,
                'fees_paid' => $newFeePaid,
                'penalties_paid' => $newPenPaid,
                'outstanding_balance' => $newBalance,
                'status' => $newBalance <= 0.01 ? 'settled' : $loan->status,
            ]);

            Audit::record('mfi.repayment.recorded', (string) $repayment->id, [
                'loan_number' => $loan->loan_number,
                'amount' => $amount,
            ]);

            return $repayment;
        });
    }

    public function processSsbBatch(User $user, array $data): array
    {
        abort_unless($user->canDo('mfi.manage'), 403);
        $batchCode = trim($data['batch_code'] ?? ('SSB-'.now()->format('Ym')));
        $payDate = $data['payment_date'] ?? now()->format('Y-m-d');
        $channel = $data['channel'] ?? 'ssb_deduction';
        $items = $data['items'] ?? [];

        $matched = [];
        $unmatched = [];

        foreach ($items as $row) {
            $ec = strtoupper(trim((string) ($row['ec_number'] ?? '')));
            $loanNo = strtoupper(trim((string) ($row['loan_number'] ?? '')));
            $amt = round((float) ($row['amount'] ?? 0), 2);
            if ($amt <= 0) {
                continue;
            }

            $loan = null;
            if ($loanNo !== '') {
                $loan = MfiLoan::where('tenant_id', $user->tenant_id)
                    ->where('loan_number', $loanNo)
                    ->whereIn('status', ['active', 'defaulted'])
                    ->first();
            }
            if (! $loan && $ec !== '') {
                $borrowerIds = MfiBorrower::where('tenant_id', $user->tenant_id)
                    ->where('ec_number', $ec)
                    ->pluck('id');
                if ($borrowerIds->isNotEmpty()) {
                    $loan = MfiLoan::where('tenant_id', $user->tenant_id)
                        ->whereIn('borrower_id', $borrowerIds)
                        ->whereIn('status', ['active', 'defaulted'])
                        ->orderBy('id')
                        ->first();
                }
            }

            if (! $loan) {
                $unmatched[] = ['ec_number' => $ec, 'loan_number' => $loanNo, 'amount' => $amt, 'reason' => 'No active loan matched'];
                continue;
            }

            $receipt = $this->recordRepayment($user, [
                'loan_id' => $loan->id,
                'payment_date' => $payDate,
                'amount' => $amt,
                'channel' => $channel,
                'reference' => $batchCode,
                'batch_code' => $batchCode,
                'notes' => "Bulk {$channel} remittance ({$batchCode})",
            ]);

            $matched[] = [
                'loan_number' => $loan->loan_number,
                'ec_number' => $ec,
                'amount' => $amt,
                'receipt_number' => $receipt->receipt_number,
            ];
        }

        return [
            'batch_code' => $batchCode,
            'matched_count' => count($matched),
            'unmatched_count' => count($unmatched),
            'total_collected' => round((float) collect($matched)->sum('amount'), 2),
            'matched' => $matched,
            'unmatched' => $unmatched,
        ];
    }

    public function saveCollateral(User $user, array $data): MfiCollateral
    {
        $loan = MfiLoan::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['loan_id']);

        return MfiCollateral::create([
            'tenant_id' => $user->tenant_id,
            'loan_id' => $loan->id,
            'collateral_type' => $data['collateral_type'] ?? 'motor_vehicle',
            'description' => $data['description'],
            'identifier' => $data['identifier'] ?? null,
            'forced_sale_value' => (float) ($data['forced_sale_value'] ?? 0),
            'market_value' => (float) ($data['market_value'] ?? 0),
            'custody_status' => $data['custody_status'] ?? 'pledged',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function postRbzProvision(User $user): array
    {
        abort_unless($user->canDo('mfi.manage'), 403);
        $portfolio = $this->portfolioDashboard($user);
        $rbzRequired = (float) $portfolio['summary']['required_provision'];
        $ifrs9Ecl = (float) $portfolio['summary']['ifrs9_total_ecl'];
        $regReserve = (float) $portfolio['summary']['rbz_regulatory_reserve_transfer'];

        if ($rbzRequired <= 0 && $ifrs9Ecl <= 0) {
            return ['posted' => false, 'amount' => 0, 'message' => 'No IFRS 9 ECL or RBZ provision required for current loan book.'];
        }

        $journalId = null;
        if ($this->isLiveAccountingEnabled($user->tenant_id)) {
            $provExp = $this->ensureAccount($user->tenant_id, '5910', 'Provision for Credit Losses (IFRS 9 ECL)', 'expense', false);
            $allowance = $this->ensureAccount($user->tenant_id, '1219', 'Allowance for Loan Losses (IFRS 9)', 'asset', false);
            $branchId = (int) (Branch::where('tenant_id', $user->tenant_id)->value('id') ?: 0);

            $lines = [];
            if ($ifrs9Ecl > 0) {
                $lines[] = ['account_id' => $provExp->id, 'debit' => number_format($ifrs9Ecl, 2, '.', ''), 'credit' => '0.00'];
                $lines[] = ['account_id' => $allowance->id, 'debit' => '0.00', 'credit' => number_format($ifrs9Ecl, 2, '.', '')];
            }
            if ($regReserve > 0) {
                $retained = $this->ensureAccount($user->tenant_id, '3200', 'Retained Earnings', 'equity', false);
                $rbzRes = $this->ensureAccount($user->tenant_id, '3250', 'Regulatory Credit Risk Reserve (RBZ)', 'equity', false);
                $lines[] = ['account_id' => $retained->id, 'debit' => number_format($regReserve, 2, '.', ''), 'credit' => '0.00'];
                $lines[] = ['account_id' => $rbzRes->id, 'debit' => '0.00', 'credit' => number_format($regReserve, 2, '.', '')];
            }

            if (! empty($lines)) {
                $batch = app(AccountingLedger::class)->system($user, [
                    'book' => 'live',
                    'branch_id' => $branchId,
                    'date' => now()->format('Y-m-d'),
                    'source_type' => 'mfi_ifrs9_rbz_provision',
                    'source_id' => 'prov-'.now()->format('YmdHis'),
                    'reference' => 'IFRS9-RBZ-'.now()->format('Ym'),
                    'description' => 'IFRS 9 ECL & RBZ Regulatory Credit Risk Reserve Reconciliation',
                    'cashflow' => 'none',
                    'lines' => $lines,
                ]);
                $journalId = $batch->id;
            }
        }

        Audit::record('mfi.rbz_provision.posted', (string) ($journalId ?? 'memo'), [
            'ifrs9_ecl' => $ifrs9Ecl,
            'rbz_required' => $rbzRequired,
            'rbz_regulatory_reserve' => $regReserve,
        ]);

        return [
            'posted' => true,
            'amount' => $ifrs9Ecl,
            'ifrs9_ecl' => $ifrs9Ecl,
            'rbz_required' => $rbzRequired,
            'rbz_regulatory_reserve' => $regReserve,
            'journal_batch_id' => $journalId,
            'message' => $journalId
                ? "IFRS 9 ECL ({$ifrs9Ecl}) expensed & RBZ Regulatory Reserve transfer ({$regReserve}) posted to Live GL (Journal #{$journalId})."
                : "IFRS 9 ECL ({$ifrs9Ecl}) and RBZ Reserve ({$regReserve}) computed. Enable Live Accounting to auto-post GL journals.",
        ];
    }

    public function buildSchedule(float $principal, int $tenure, float $monthlyRatePct, string $method, Carbon $firstDueDate): array
    {
        $rows = [];
        $r = $monthlyRatePct / 100.0;

        if ($method === 'flat' || $r <= 0) {
            $monthlyPrin = round($principal / $tenure, 2);
            $monthlyInt = round($principal * $r, 2);
            $remPrin = $principal;

            for ($i = 1; $i <= $tenure; $i++) {
                $pDue = $i === $tenure ? round($remPrin, 2) : $monthlyPrin;
                $remPrin = round($remPrin - $pDue, 2);
                $rows[] = [
                    'instalment_no' => $i,
                    'due_date' => $firstDueDate->copy()->addMonths($i - 1)->format('Y-m-d'),
                    'principal_due' => $pDue,
                    'interest_due' => $monthlyInt,
                    'total_due' => round($pDue + $monthlyInt, 2),
                ];
            }

            return $rows;
        }

        // Reducing balance (standard PMT)
        $factor = pow(1 + $r, $tenure);
        $pmt = round($principal * (($r * $factor) / ($factor - 1)), 2);
        $remPrin = $principal;

        for ($i = 1; $i <= $tenure; $i++) {
            $intDue = round($remPrin * $r, 2);
            $pDue = $i === $tenure ? round($remPrin, 2) : round($pmt - $intDue, 2);
            $remPrin = round($remPrin - $pDue, 2);
            $rows[] = [
                'instalment_no' => $i,
                'due_date' => $firstDueDate->copy()->addMonths($i - 1)->format('Y-m-d'),
                'principal_due' => $pDue,
                'interest_due' => $intDue,
                'total_due' => round($pDue + $intDue, 2),
            ];
        }

        return $rows;
    }

    private function computeDaysInArrears($schedules): int
    {
        $today = now()->startOfDay();
        $earliestUnpaid = $schedules
            ->filter(fn (MfiLoanSchedule $s) => $s->status !== 'paid' && $s->due_date && $s->due_date->lt($today))
            ->sortBy('due_date')
            ->first();

        if (! $earliestUnpaid) {
            return 0;
        }

        return (int) $earliestUnpaid->due_date->diffInDays($today);
    }

    private function classifyRbzBucket(int $days): string
    {
        if ($days <= 0) {
            return 'standard';
        }
        if ($days <= 30) {
            return 'special_mention';
        }
        if ($days <= 60) {
            return 'substandard';
        }
        if ($days <= 90) {
            return 'doubtful';
        }

        return 'loss';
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

    private function postDisbursementJournal(User $user, MfiLoan $loan, string $date, string $ref): ?int
    {
        if (! $this->isLiveAccountingEnabled($user->tenant_id)) {
            return null;
        }

        $cash = ChartAccount::where('tenant_id', $user->tenant_id)->where('is_cash', true)->first();
        if (! $cash) {
            return null;
        }

        $loansRec = $this->ensureAccount($user->tenant_id, '1210', 'Loans & Advances Receivable', 'asset', false);
        $feeIncome = $this->ensureAccount($user->tenant_id, '4125', 'Loan Establishment & Admin Fee Income', 'revenue', false);

        $principal = round((float) $loan->principal_amount, 2);
        $fees = round((float) $loan->establishment_fee + (float) $loan->insurance_fee, 2);
        $totalDr = round($principal + $fees, 2);

        $lines = [
            ['account_id' => $loansRec->id, 'debit' => number_format($totalDr, 2, '.', ''), 'credit' => '0.00'],
            ['account_id' => $cash->id, 'debit' => '0.00', 'credit' => number_format($principal, 2, '.', '')],
        ];
        if ($fees > 0) {
            $lines[] = ['account_id' => $feeIncome->id, 'debit' => '0.00', 'credit' => number_format($fees, 2, '.', '')];
        }

        $batch = app(AccountingLedger::class)->system($user, [
            'book' => 'live',
            'branch_id' => (int) ($loan->branch_id ?: Branch::where('tenant_id', $user->tenant_id)->value('id')),
            'date' => $date,
            'source_type' => 'mfi_disbursement',
            'source_id' => 'loan-'.$loan->id,
            'reference' => $ref,
            'description' => "Loan Disbursement {$loan->loan_number}",
            'cashflow' => 'operating',
            'lines' => $lines,
        ]);

        return $batch->id;
    }

    private function postRepaymentJournal(
        User $user,
        MfiLoan $loan,
        string $date,
        string $ref,
        float $totalAmount,
        float $penalty,
        float $interest,
        float $principalAndFees
    ): ?int {
        if (! $this->isLiveAccountingEnabled($user->tenant_id)) {
            return null;
        }

        $cash = ChartAccount::where('tenant_id', $user->tenant_id)->where('is_cash', true)->first();
        if (! $cash) {
            return null;
        }

        $loansRec = $this->ensureAccount($user->tenant_id, '1210', 'Loans & Advances Receivable', 'asset', false);
        $intIncome = $this->ensureAccount($user->tenant_id, '4120', 'Loan Interest Income', 'revenue', false);
        $penIncome = $this->ensureAccount($user->tenant_id, '4126', 'Loan Penalty & Default Income', 'revenue', false);

        $lines = [
            ['account_id' => $cash->id, 'debit' => number_format($totalAmount, 2, '.', ''), 'credit' => '0.00'],
        ];
        if ($principalAndFees > 0) {
            $lines[] = ['account_id' => $loansRec->id, 'debit' => '0.00', 'credit' => number_format($principalAndFees, 2, '.', '')];
        }
        if ($interest > 0) {
            $lines[] = ['account_id' => $intIncome->id, 'debit' => '0.00', 'credit' => number_format($interest, 2, '.', '')];
        }
        if ($penalty > 0) {
            $lines[] = ['account_id' => $penIncome->id, 'debit' => '0.00', 'credit' => number_format($penalty, 2, '.', '')];
        }

        $batch = app(AccountingLedger::class)->system($user, [
            'book' => 'live',
            'branch_id' => (int) ($loan->branch_id ?: Branch::where('tenant_id', $user->tenant_id)->value('id')),
            'date' => $date,
            'source_type' => 'mfi_repayment',
            'source_id' => $ref,
            'reference' => $ref,
            'description' => "Loan Repayment {$loan->loan_number}",
            'cashflow' => 'operating',
            'lines' => $lines,
        ]);

        return $batch->id;
    }
}
