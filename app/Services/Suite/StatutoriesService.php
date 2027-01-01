<?php

namespace App\Services\Suite;

use App\Models\AccountingPurchase;
use App\Models\BankAccount;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\FixedAsset;
use App\Models\PayrollRun;
use App\Models\PayrollRunLine;
use App\Models\PosSale;
use App\Models\StatutoryFiling;
use App\Models\StatutoryProfile;
use App\Models\TaxCapitalAllowance;
use App\Models\TradeDocument;
use App\Models\User;
use App\Models\VatWorkingFile;
use App\Services\Ai\MistralClient;
use App\Services\Audit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final class StatutoriesService
{
    public const SECTORS = [
        'retail' => ['label' => 'Retail & Wholesale', 'wcif' => 1.25, 'corp_tax' => 25.00, 'nec_hint' => 'NEC Commercial Sectors'],
        'manufacturing' => ['label' => 'Manufacturing & Industrial', 'wcif' => 2.25, 'corp_tax' => 25.00, 'nec_hint' => 'NEC Engineering / Food / Manufacturing'],
        'mining' => ['label' => 'Mining & Quarrying', 'wcif' => 3.50, 'corp_tax' => 25.00, 'nec_hint' => 'NEC Mining Industry'],
        'agriculture' => ['label' => 'Agriculture & Agro-Processing', 'wcif' => 2.00, 'corp_tax' => 25.00, 'nec_hint' => 'NEC Agricultural Industry'],
        'construction' => ['label' => 'Construction & Engineering', 'wcif' => 3.00, 'corp_tax' => 25.00, 'nec_hint' => 'NEC Construction Industry'],
        'transport_logistics' => ['label' => 'Transport, Fleet & Logistics', 'wcif' => 2.50, 'corp_tax' => 25.00, 'nec_hint' => 'NEC Transport Operating Industry'],
        'hospitality' => ['label' => 'Hospitality & Tourism', 'wcif' => 1.50, 'corp_tax' => 25.00, 'nec_hint' => 'NEC Catering & Tourism'],
        'ict_services' => ['label' => 'ICT, Software & Professional Services', 'wcif' => 0.80, 'corp_tax' => 25.00, 'nec_hint' => 'NEC Commercial / ICT'],
        'financial_services' => ['label' => 'Financial Services & Microfinance', 'wcif' => 0.80, 'corp_tax' => 25.00, 'nec_hint' => 'NEC Banking / Finance'],
        'ngo_public' => ['label' => 'NGO, Education & Public Sector', 'wcif' => 1.00, 'corp_tax' => 0.00, 'nec_hint' => 'NEC Welfare & Educational Institutions'],
        'other' => ['label' => 'General / Multi-Sector Enterprise', 'wcif' => 1.50, 'corp_tax' => 25.00, 'nec_hint' => 'Applicable Sector NEC'],
    ];

    public const TAX_CLASSES = [
        'machinery_plant' => ['label' => 'Machinery, Plant & Equipment (SIA 25% × 4 yrs)', 'default_method' => 'sia_25_4yr', 'default_rate' => 25.00],
        'commercial_vehicle' => ['label' => 'Commercial Motor Vehicle / Truck / Fleet (SIA 25% × 4 yrs)', 'default_method' => 'sia_25_4yr', 'default_rate' => 25.00],
        'passenger_motor_vehicle' => ['label' => 'Passenger Motor Vehicle (PMV Cap · W&T 20% × 5 yrs)', 'default_method' => 'wear_and_tear', 'default_rate' => 20.00],
        'computer_it' => ['label' => 'Computers, Servers & Software (SIA 25% × 4 yrs)', 'default_method' => 'sia_25_4yr', 'default_rate' => 25.00],
        'furniture_fittings' => ['label' => 'Furniture, Fixtures & Office Equipment (SIA 25% × 4 yrs)', 'default_method' => 'sia_25_4yr', 'default_rate' => 25.00],
        'industrial_building' => ['label' => 'Industrial Building / Factory (SIA 25% or 5% W&T)', 'default_method' => 'sia_25_4yr', 'default_rate' => 25.00],
        'commercial_building' => ['label' => 'Commercial Building (2.5% Straight-Line)', 'default_method' => 'commercial_building_2_5', 'default_rate' => 2.50],
        'farm_improvement' => ['label' => 'Farm Improvements / Agricultural Capex (SIA 25% × 4 yrs)', 'default_method' => 'sia_25_4yr', 'default_rate' => 25.00],
        'mining_capex' => ['label' => 'Mining Capital Expenditure (100% Redemption)', 'default_method' => 'mining_100', 'default_rate' => 100.00],
        'other' => ['label' => 'Other Qualifying Asset (W&T 10% Straight-Line)', 'default_method' => 'wear_and_tear', 'default_rate' => 10.00],
    ];

    private function permit(User $user, string $permission): void
    {
        abort_unless($user->canDo($permission), 403, 'Insufficient permissions for Tax & Statutories.');
    }

    public function getOrCreateProfile(User $user): StatutoryProfile
    {
        return StatutoryProfile::firstOrCreate(
            ['tenant_id' => $user->tenant_id],
            [
                'sector' => 'retail',
                'vat_registered' => true,
                'vat_category' => 'C_monthly',
                'vat_rate' => 15.50,
                'corporate_tax_rate' => 25.00,
                'aids_levy_rate' => 3.00,
                'zimdef_rate' => 1.00,
                'sdf_rate' => 0.50,
                'wcif_rate' => 1.50,
                'nec_rate' => 0.00,
                'pmv_cost_cap' => 10000.00,
                'fiscal_year_start_month' => 1,
            ]
        );
    }

    public function updateProfile(User $user, array $data): StatutoryProfile
    {
        $this->permit($user, 'statutories.manage');
        $profile = $this->getOrCreateProfile($user);
        $profile->fill([
            'sector' => $data['sector'] ?? $profile->sector,
            'tin_number' => $data['tin_number'] ?? $profile->tin_number,
            'vat_number' => $data['vat_number'] ?? $profile->vat_number,
            'bp_number' => $data['bp_number'] ?? $profile->bp_number,
            'nssa_number' => $data['nssa_number'] ?? $profile->nssa_number,
            'zimdef_number' => $data['zimdef_number'] ?? $profile->zimdef_number,
            'sdf_number' => $data['sdf_number'] ?? $profile->sdf_number,
            'nec_name' => $data['nec_name'] ?? $profile->nec_name,
            'vat_registered' => array_key_exists('vat_registered', $data) ? (bool) $data['vat_registered'] : $profile->vat_registered,
            'vat_category' => $data['vat_category'] ?? $profile->vat_category,
            'vat_rate' => isset($data['vat_rate']) ? (float) $data['vat_rate'] : $profile->vat_rate,
            'corporate_tax_rate' => isset($data['corporate_tax_rate']) ? (float) $data['corporate_tax_rate'] : $profile->corporate_tax_rate,
            'aids_levy_rate' => isset($data['aids_levy_rate']) ? (float) $data['aids_levy_rate'] : $profile->aids_levy_rate,
            'zimdef_rate' => isset($data['zimdef_rate']) ? (float) $data['zimdef_rate'] : $profile->zimdef_rate,
            'sdf_rate' => isset($data['sdf_rate']) ? (float) $data['sdf_rate'] : $profile->sdf_rate,
            'wcif_rate' => isset($data['wcif_rate']) ? (float) $data['wcif_rate'] : $profile->wcif_rate,
            'nec_rate' => isset($data['nec_rate']) ? (float) $data['nec_rate'] : $profile->nec_rate,
            'pmv_cost_cap' => isset($data['pmv_cost_cap']) ? (float) $data['pmv_cost_cap'] : $profile->pmv_cost_cap,
            'fiscal_year_start_month' => isset($data['fiscal_year_start_month']) ? (int) $data['fiscal_year_start_month'] : $profile->fiscal_year_start_month,
        ]);
        $profile->save();
        Audit::record('statutories.profile_updated', (string) $profile->id, ['sector' => $profile->sector]);

        return $profile->fresh();
    }

    public function dashboard(User $user, ?int $taxYear = null): array
    {
        $this->permit($user, 'statutories.view');
        $year = $taxYear ?: (int) now()->year;
        $profile = $this->getOrCreateProfile($user);
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';

        $vatFiles = VatWorkingFile::where('tenant_id', $user->tenant_id)
            ->orderByDesc('period_start')
            ->limit(24)
            ->get();

        $filings = StatutoryFiling::where('tenant_id', $user->tenant_id)
            ->where('tax_year', $year)
            ->orderBy('due_date')
            ->get();

        $payrollFilings = $filings->whereIn('filing_type', ['paye_p2', 'nssa_p4', 'zimdef', 'sdf', 'nec'])->values();
        $qpdFilings = $filings->whereIn('filing_type', ['qpd_1', 'qpd_2', 'qpd_3', 'qpd_4', 'itf12c_final'])->values();

        // Capital Allowances / SIA schedule for selected tax year
        $allowances = TaxCapitalAllowance::where('tenant_id', $user->tenant_id)
            ->orderBy('date_brought_into_use')
            ->get();
        $siaSchedule = $this->buildSiaSchedule($allowances, $year);

        $syncedAssetIds = $allowances->pluck('fixed_asset_id')->filter()->all();
        $unsyncedFixedAssetsCount = FixedAsset::where('tenant_id', $user->tenant_id)
            ->where('status', '!=', 'disposed')
            ->when(! empty($syncedAssetIds), fn ($q) => $q->whereNotIn('id', $syncedAssetIds))
            ->count();

        // Live GL Accounting Profit Before Tax for the selected tax year
        $glProfitSummary = $this->computeGlProfitBeforeTax($user->tenant_id, $year);

        // Live Bank & Cashflow Snapshot + Opinion
        $unpaidVat = (float) $vatFiles->whereNotIn('status', ['paid'])->filter(fn ($v) => (float) $v->net_vat_payable > 0)->sum('net_vat_payable');
        $unpaidFilings = (float) $filings->whereNotIn('status', ['paid'])->sum(fn ($f) => max(0, (float) $f->total_payable - (float) $f->amount_paid));
        $cashflow = $this->buildCashflowOpinion($user->tenant_id, $unpaidVat + $unpaidFilings, $currency);

        // Deadline alerts & calendar
        $deadlines = $this->buildDeadlineAlerts($profile, $vatFiles, $filings, $year, $currency);

        // Areas of concern across the entire statutory picture
        $concerns = $this->buildSystemConcerns($profile, $vatFiles, $filings, $siaSchedule, $unsyncedFixedAssetsCount, $cashflow, $deadlines);

        // Payroll runs summary available for generation
        $recentPayrollMonths = PayrollRun::where('tenant_id', $user->tenant_id)
            ->orderByDesc('period_start')
            ->limit(12)
            ->get(['id', 'period_start', 'period_end', 'status', 'currency', 'totals'])
            ->map(fn ($r) => [
                'id' => $r->id,
                'month' => Carbon::parse($r->period_start)->format('Y-m'),
                'period_start' => $r->period_start instanceof \DateTimeInterface ? $r->period_start->format('Y-m-d') : (string) $r->period_start,
                'period_end' => $r->period_end instanceof \DateTimeInterface ? $r->period_end->format('Y-m-d') : (string) $r->period_end,
                'status' => $r->status,
                'currency' => $r->currency,
            ])->values()->all();

        $effectiveCorpRate = round((float) $profile->corporate_tax_rate * (1 + ((float) $profile->aids_levy_rate / 100)), 2);

        $vatThreshold = $this->computeVatThresholdMonitor($user->tenant_id, $profile);

        return [
            'tax_year' => $year,
            'currency' => $currency,
            'profile' => $profile,
            'vat_threshold_monitor' => $vatThreshold,
            'effective_corporate_tax_rate' => $effectiveCorpRate,
            'sectors' => self::SECTORS,
            'tax_classes' => self::TAX_CLASSES,
            'summary' => [
                'overdue_count' => collect($deadlines)->where('urgency', 'overdue')->count(),
                'due_soon_count' => collect($deadlines)->where('urgency', 'due_soon')->count(),
                'unpaid_vat' => round($unpaidVat, 2),
                'unpaid_other_statutories' => round($unpaidFilings, 2),
                'total_statutory_due' => round($unpaidVat + $unpaidFilings, 2),
                'annual_sia_allowance' => $siaSchedule['totals']['current_year_allowance'],
                'ytd_accounting_profit' => $glProfitSummary['profit_before_tax'],
                'unsynced_fixed_assets' => $unsyncedFixedAssetsCount,
            ],
            'cashflow' => $cashflow,
            'deadlines' => $deadlines,
            'concerns' => $concerns,
            'vat_working_files' => $vatFiles->values()->all(),
            'payroll_filings' => $payrollFilings->all(),
            'recent_payroll_months' => $recentPayrollMonths,
            'qpd_filings' => $qpdFilings->all(),
            'gl_profit_summary' => $glProfitSummary,
            'sia_schedule' => $siaSchedule,
            'ai_configured' => app(MistralClient::class)->isConfigured(),
        ];
    }

    /**
     * Create a VAT working file by pulling live Sales, POS, Bills & Purchases for the period.
     */
    public function createVatWorkingFile(User $user, array $data): VatWorkingFile
    {
        $this->permit($user, 'statutories.manage');
        $profile = $this->getOrCreateProfile($user);
        $periodStart = Carbon::parse($data['period_start'])->startOfDay();
        $periodEnd = Carbon::parse($data['period_end'])->endOfDay();
        $dueDate = $periodEnd->copy()->addMonthNoOverflow()->day(25);
        $currency = strtoupper((string) ($data['currency'] ?? Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD'));
        $vatRate = isset($data['vat_rate']) ? (float) $data['vat_rate'] : (float) $profile->vat_rate;
        $label = $data['period_label'] ?? $periodStart->format('Y-m');

        $transactions = $this->pullVatTransactions($user->tenant_id, $periodStart, $periodEnd);
        $adjustments = is_array($data['adjustments'] ?? null) ? $data['adjustments'] : [];
        $importVat = (float) ($data['import_vat'] ?? 0);
        $exemptSales = (float) ($data['exempt_sales'] ?? 0);

        $computed = $this->recalculateVatTotals($transactions, $adjustments, $importVat, $exemptSales, $vatRate);
        $concerns = $this->analyzeVatConcerns($transactions, $computed, $profile, $vatRate);
        $cashflow = $this->buildCashflowOpinion($user->tenant_id, max(0, $computed['net_vat_payable']), $currency);

        $workingFile = VatWorkingFile::create([
            'tenant_id' => $user->tenant_id,
            'period_label' => $label,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'due_date' => $dueDate->toDateString(),
            'currency' => $currency,
            'vat_rate' => $vatRate,
            'status' => 'draft',
            ...$computed,
            'transactions_snapshot' => $transactions,
            'adjustments' => $adjustments,
            'concerns' => $concerns,
            'cashflow_snapshot' => $cashflow,
            'notes' => $data['notes'] ?? null,
            'created_by' => $user->id,
        ]);

        Audit::record('statutories.vat_working_file_created', (string) $workingFile->id, [
            'period' => $label,
            'net_vat_payable' => $workingFile->net_vat_payable,
        ]);

        return $workingFile->fresh();
    }

    /**
     * Edit an existing VAT working file (toggle transactions, edit adjustments, import VAT, status, ZIMRA receipt).
     */
    public function updateVatWorkingFile(User $user, int $id, array $data): VatWorkingFile
    {
        $this->permit($user, 'statutories.manage');
        $file = VatWorkingFile::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $profile = $this->getOrCreateProfile($user);

        $transactions = is_array($data['transactions_snapshot'] ?? null)
            ? $data['transactions_snapshot']
            : ($file->transactions_snapshot ?? []);

        if (! empty($data['refresh_transactions'])) {
            $transactions = $this->pullVatTransactions(
                $user->tenant_id,
                Carbon::parse($file->period_start)->startOfDay(),
                Carbon::parse($file->period_end)->endOfDay()
            );
        }

        $adjustments = array_key_exists('adjustments', $data) && is_array($data['adjustments'])
            ? $data['adjustments']
            : ($file->adjustments ?? []);

        $importVat = array_key_exists('import_vat', $data) ? (float) $data['import_vat'] : (float) $file->import_vat;
        $exemptSales = array_key_exists('exempt_sales', $data) ? (float) $data['exempt_sales'] : (float) $file->exempt_sales;
        $vatRate = array_key_exists('vat_rate', $data) ? (float) $data['vat_rate'] : (float) $file->vat_rate;

        $computed = $this->recalculateVatTotals($transactions, $adjustments, $importVat, $exemptSales, $vatRate);
        $concerns = $this->analyzeVatConcerns($transactions, $computed, $profile, $vatRate);
        $cashflow = $this->buildCashflowOpinion($user->tenant_id, max(0, $computed['net_vat_payable']), $file->currency);

        $newStatus = $data['status'] ?? $file->status;
        $updates = [
            ...$computed,
            'vat_rate' => $vatRate,
            'status' => $newStatus,
            'transactions_snapshot' => $transactions,
            'adjustments' => $adjustments,
            'concerns' => $concerns,
            'cashflow_snapshot' => $cashflow,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $file->notes,
            'zimra_receipt_number' => array_key_exists('zimra_receipt_number', $data) ? $data['zimra_receipt_number'] : $file->zimra_receipt_number,
        ];

        if ($newStatus === 'finalized' && ! $file->finalized_by) {
            $updates['finalized_by'] = $user->id;
        }
        if ($newStatus === 'submitted' && ! $file->submitted_at) {
            $updates['submitted_at'] = now();
        }
        if ($newStatus === 'paid' && ! $file->paid_at) {
            $updates['paid_at'] = now();
            if (! $file->submitted_at) {
                $updates['submitted_at'] = now();
            }
        }

        $file->update($updates);
        Audit::record('statutories.vat_working_file_updated', (string) $file->id, [
            'status' => $file->status,
            'net_vat_payable' => $file->net_vat_payable,
        ]);

        return $file->fresh();
    }

    /**
     * Ask Mistral AI for a Zimbabwe ZIMRA VAT & Cashflow Risk Opinion on a VAT working file.
     */
    public function generateVatAiOpinion(User $user, int $id): VatWorkingFile
    {
        $this->permit($user, 'statutories.manage');
        $file = VatWorkingFile::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $profile = $this->getOrCreateProfile($user);
        $mistral = app(MistralClient::class);

        $summaryPayload = json_encode([
            'sector' => $profile->sector,
            'period' => $file->period_label,
            'due_date' => $file->due_date?->toDateString(),
            'currency' => $file->currency,
            'vat_rate' => (float) $file->vat_rate,
            'standard_rated_sales' => (float) $file->standard_rated_sales,
            'zero_rated_sales' => (float) $file->zero_rated_sales,
            'exempt_sales' => (float) $file->exempt_sales,
            'output_vat' => (float) $file->output_vat,
            'standard_rated_purchases' => (float) $file->standard_rated_purchases,
            'import_vat' => (float) $file->import_vat,
            'input_vat' => (float) $file->input_vat,
            'output_adjustments' => (float) $file->output_adjustments,
            'input_adjustments' => (float) $file->input_adjustments,
            'net_vat_payable' => (float) $file->net_vat_payable,
            'detected_concerns' => $file->concerns,
            'cashflow' => $file->cashflow_snapshot,
        ], JSON_PRETTY_PRINT);

        $opinion = null;
        if ($mistral->isConfigured()) {
            $prompt = <<<PROMPT
You are a senior Zimbabwe Chartered Accountant and ZIMRA Tax Advisor inside Betterlink One ERP.
Review this VAT7 working file and bank cashflow snapshot:
{$summaryPayload}

Return ONLY valid JSON with key "opinion" containing a concise, executive 4-6 bullet advisory covering:
1. ZIMRA VAT7 audit risk assessment (flagging any anomalies, input/output ratio, refund triggers, or documentation checks).
2. Cashflow & liquidity readiness to settle before the 25th due date.
3. Concrete pre-submission actions before filing on ZIMRA TaRMS.
PROMPT;
            $res = $mistral->chatJson($prompt, null, [], 35);
            if (is_array($res) && ! empty($res['opinion'])) {
                $opinion = is_array($res['opinion'])
                    ? implode("\n", array_map(fn ($line) => '• '.ltrim((string) $line, "•- "), $res['opinion']))
                    : (string) $res['opinion'];
            }
        }

        if (! $opinion) {
            $cf = $file->cashflow_snapshot ?? [];
            $concernCount = count($file->concerns ?? []);
            $opinion = sprintf(
                "• Net VAT position for %s is %s %s (Output VAT: %s, Input VAT: %s).\n• Automated audit check flagged %d area(s) of concern requiring verification before TaRMS submission.\n• Cashflow assessment: %s\n• Ensure all supplier tax invoices carry valid ZIMRA TIN/VAT numbers and fiscal QR codes before finalizing.",
                $file->period_label,
                $file->currency,
                number_format((float) $file->net_vat_payable, 2),
                number_format((float) $file->output_vat, 2),
                number_format((float) $file->input_vat, 2),
                $concernCount,
                $cf['opinion'] ?? 'Review bank balances prior to payment.'
            );
        }

        $file->update(['ai_opinion' => $opinion]);

        return $file->fresh();
    }

    /**
     * Generate PAYE (P2), NSSA (P4), ZIMDEF (1%), SDF (0.5%), and NEC filings from Payroll runs.
     */
    public function generatePayrollStatutories(User $user, string $month): array
    {
        $this->permit($user, 'statutories.manage');
        $profile = $this->getOrCreateProfile($user);
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $year = (int) $start->year;

        $runs = PayrollRun::where('tenant_id', $user->tenant_id)
            ->whereDate('period_start', '<=', $end->toDateString())
            ->whereDate('period_end', '>=', $start->toDateString())
            ->get();

        $runIds = $runs->pluck('id')->all();
        $lines = empty($runIds)
            ? collect()
            : PayrollRunLine::where('tenant_id', $user->tenant_id)->whereIn('payroll_run_id', $runIds)->get();

        $currency = $runs->first()?->currency ?: (Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD');
        $gross = round((float) $lines->sum('gross_salary'), 2);
        $taxable = round((float) $lines->sum('taxable_income'), 2);
        $paye = round((float) $lines->sum('paye'), 2);
        $aidsLevy = round((float) $lines->sum('aids_levy'), 2);
        $nssaEmp = round((float) $lines->sum('nssa_employee'), 2);
        $nssaEr = round((float) $lines->sum('nssa_employer'), 2);
        $headcount = $lines->pluck('employee_id')->unique()->count();

        $wcif = round($gross * ((float) $profile->wcif_rate / 100), 2);
        $zimdef = round($gross * ((float) $profile->zimdef_rate / 100), 2);
        $sdf = round($gross * ((float) $profile->sdf_rate / 100), 2);
        $nec = round($gross * ((float) $profile->nec_rate / 100), 2);

        $due10 = $end->copy()->addMonthNoOverflow()->day(10)->toDateString();
        $due15 = $end->copy()->addMonthNoOverflow()->day(15)->toDateString();

        $definitions = [
            [
                'filing_type' => 'paye_p2',
                'due_date' => $due10,
                'base_amount' => $taxable,
                'rate_percent' => 0,
                'tax_amount' => $paye,
                'levy_amount' => $aidsLevy,
                'total_payable' => round($paye + $aidsLevy, 2),
                'breakdown' => [
                    'return_form' => 'ZIMRA P2 (PAYE & AIDS Levy)',
                    'employees' => $headcount,
                    'payroll_runs' => count($runIds),
                    'gross_payroll' => $gross,
                    'taxable_income' => $taxable,
                    'paye' => $paye,
                    'aids_levy_3pct' => $aidsLevy,
                ],
            ],
            [
                'filing_type' => 'nssa_p4',
                'due_date' => $due10,
                'base_amount' => $gross,
                'rate_percent' => (float) $profile->wcif_rate,
                'tax_amount' => round($nssaEmp + $nssaEr, 2),
                'levy_amount' => $wcif,
                'total_payable' => round($nssaEmp + $nssaEr + $wcif, 2),
                'breakdown' => [
                    'return_form' => 'NSSA P4 (POBS + WCIF)',
                    'employees' => $headcount,
                    'nssa_employee_pobs' => $nssaEmp,
                    'nssa_employer_pobs' => $nssaEr,
                    'wcif_rate_percent' => (float) $profile->wcif_rate,
                    'wcif_employer' => $wcif,
                ],
            ],
            [
                'filing_type' => 'zimdef',
                'due_date' => $due15,
                'base_amount' => $gross,
                'rate_percent' => (float) $profile->zimdef_rate,
                'tax_amount' => $zimdef,
                'levy_amount' => 0,
                'total_payable' => $zimdef,
                'breakdown' => [
                    'return_form' => 'ZIMDEF Training Levy (1% Gross Wage Bill)',
                    'employees' => $headcount,
                    'gross_payroll' => $gross,
                    'rate_percent' => (float) $profile->zimdef_rate,
                ],
            ],
            [
                'filing_type' => 'sdf',
                'due_date' => $due15,
                'base_amount' => $gross,
                'rate_percent' => (float) $profile->sdf_rate,
                'tax_amount' => $sdf,
                'levy_amount' => 0,
                'total_payable' => $sdf,
                'breakdown' => [
                    'return_form' => 'Standards Development Fund (SDF 0.5% Levy)',
                    'employees' => $headcount,
                    'gross_payroll' => $gross,
                    'rate_percent' => (float) $profile->sdf_rate,
                ],
            ],
        ];

        if ((float) $profile->nec_rate > 0) {
            $definitions[] = [
                'filing_type' => 'nec',
                'due_date' => $due10,
                'base_amount' => $gross,
                'rate_percent' => (float) $profile->nec_rate,
                'tax_amount' => $nec,
                'levy_amount' => 0,
                'total_payable' => $nec,
                'breakdown' => [
                    'return_form' => ($profile->nec_name ?: 'Sector NEC').' Levy',
                    'employees' => $headcount,
                    'gross_payroll' => $gross,
                    'rate_percent' => (float) $profile->nec_rate,
                ],
            ];
        }

        $created = [];
        foreach ($definitions as $def) {
            $filing = StatutoryFiling::updateOrCreate(
                [
                    'tenant_id' => $user->tenant_id,
                    'filing_type' => $def['filing_type'],
                    'period_label' => $month,
                ],
                [
                    'tax_year' => $year,
                    'period_start' => $start->toDateString(),
                    'period_end' => $end->toDateString(),
                    'due_date' => $def['due_date'],
                    'currency' => $currency,
                    'base_amount' => $def['base_amount'],
                    'rate_percent' => $def['rate_percent'],
                    'tax_amount' => $def['tax_amount'],
                    'levy_amount' => $def['levy_amount'],
                    'total_payable' => $def['total_payable'],
                    'calculation_breakdown' => $def['breakdown'],
                    'created_by' => $user->id,
                ]
            );
            $created[] = $filing;
        }

        Audit::record('statutories.payroll_generated', $month, [
            'runs' => count($runIds),
            'gross' => $gross,
            'paye_total' => $paye + $aidsLevy,
        ]);

        return $created;
    }

    /**
     * Calculate and upsert Zimbabwe QPD 1-4 (10%, 25%, 35%, 30%) + Final ITF 12C reconciliation.
     */
    public function calculateQpdSchedule(User $user, int $taxYear, array $data = []): array
    {
        $this->permit($user, 'statutories.manage');
        $profile = $this->getOrCreateProfile($user);
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';

        $glProfit = $this->computeGlProfitBeforeTax($user->tenant_id, $taxYear);
        $allowances = TaxCapitalAllowance::where('tenant_id', $user->tenant_id)->get();
        $siaSchedule = $this->buildSiaSchedule($allowances, $taxYear);
        $totalCapitalAllowances = (float) $siaSchedule['totals']['current_year_allowance'];

        $accountingProfit = array_key_exists('estimated_annual_profit', $data) && $data['estimated_annual_profit'] !== null && $data['estimated_annual_profit'] !== ''
            ? (float) $data['estimated_annual_profit']
            : (float) $glProfit['profit_before_tax'];
        $addBacks = (float) ($data['non_deductible_addbacks'] ?? 0);
        $otherDeductions = (float) ($data['other_tax_deductions'] ?? 0);
        $assessedLossBf = (float) ($data['assessed_loss_bf'] ?? 0);

        $taxableIncome = max(0, round($accountingProfit + $addBacks - $totalCapitalAllowances - $otherDeductions - $assessedLossBf, 2));
        $corpRate = (float) $profile->corporate_tax_rate;
        $aidsRate = (float) $profile->aids_levy_rate;
        $annualCorpTax = round($taxableIncome * ($corpRate / 100), 2);
        $annualAidsLevy = round($annualCorpTax * ($aidsRate / 100), 2);
        $totalAnnualTax = round($annualCorpTax + $annualAidsLevy, 2);

        $qpds = [
            ['type' => 'qpd_1', 'label' => "{$taxYear}-QPD1", 'pct' => 10.00, 'start' => "{$taxYear}-01-01", 'end' => "{$taxYear}-03-31", 'due' => "{$taxYear}-03-25"],
            ['type' => 'qpd_2', 'label' => "{$taxYear}-QPD2", 'pct' => 25.00, 'start' => "{$taxYear}-04-01", 'end' => "{$taxYear}-06-30", 'due' => "{$taxYear}-06-25"],
            ['type' => 'qpd_3', 'label' => "{$taxYear}-QPD3", 'pct' => 35.00, 'start' => "{$taxYear}-07-01", 'end' => "{$taxYear}-09-30", 'due' => "{$taxYear}-09-25"],
            ['type' => 'qpd_4', 'label' => "{$taxYear}-QPD4", 'pct' => 30.00, 'start' => "{$taxYear}-10-01", 'end' => "{$taxYear}-12-31", 'due' => "{$taxYear}-12-20"],
        ];

        $saved = [];
        $totalQpdsPaid = 0.0;

        foreach ($qpds as $q) {
            $qTax = round($annualCorpTax * ($q['pct'] / 100), 2);
            $qLevy = round($annualAidsLevy * ($q['pct'] / 100), 2);
            $qTotal = round($qTax + $qLevy, 2);

            $existing = StatutoryFiling::where('tenant_id', $user->tenant_id)
                ->where('filing_type', $q['type'])
                ->where('tax_year', $taxYear)
                ->first();

            $alreadyPaid = $existing ? (float) $existing->amount_paid : 0.0;
            $totalQpdsPaid += $alreadyPaid;

            $filing = StatutoryFiling::updateOrCreate(
                [
                    'tenant_id' => $user->tenant_id,
                    'filing_type' => $q['type'],
                    'tax_year' => $taxYear,
                ],
                [
                    'period_label' => $q['label'],
                    'period_start' => $q['start'],
                    'period_end' => $q['end'],
                    'due_date' => $q['due'],
                    'currency' => $currency,
                    'base_amount' => $taxableIncome,
                    'rate_percent' => round($corpRate * (1 + $aidsRate / 100), 4),
                    'qpd_percentage' => $q['pct'],
                    'tax_amount' => $qTax,
                    'levy_amount' => $qLevy,
                    'total_payable' => $qTotal,
                    'calculation_breakdown' => [
                        'return_form' => 'ZIMRA ITF 12B (Provisional Tax QPD)',
                        'accounting_profit' => $accountingProfit,
                        'non_deductible_addbacks' => $addBacks,
                        'sia_capital_allowances' => $totalCapitalAllowances,
                        'other_tax_deductions' => $otherDeductions,
                        'assessed_loss_bf' => $assessedLossBf,
                        'estimated_taxable_income' => $taxableIncome,
                        'annual_corp_tax' => $annualCorpTax,
                        'annual_aids_levy' => $annualAidsLevy,
                        'annual_total_tax' => $totalAnnualTax,
                        'qpd_percentage' => $q['pct'],
                    ],
                    'created_by' => $user->id,
                ]
            );
            $saved[] = $filing;
        }

        // Final Annual Income Tax Return (ITF 12C) — due 30 April of following year
        $finalBalance = round($totalAnnualTax - $totalQpdsPaid, 2);
        $finalFiling = StatutoryFiling::updateOrCreate(
            [
                'tenant_id' => $user->tenant_id,
                'filing_type' => 'itf12c_final',
                'tax_year' => $taxYear,
            ],
            [
                'period_label' => "{$taxYear}-FINAL",
                'period_start' => "{$taxYear}-01-01",
                'period_end' => "{$taxYear}-12-31",
                'due_date' => ($taxYear + 1).'-04-30',
                'currency' => $currency,
                'base_amount' => $taxableIncome,
                'rate_percent' => round($corpRate * (1 + $aidsRate / 100), 4),
                'qpd_percentage' => 100.00,
                'tax_amount' => $annualCorpTax,
                'levy_amount' => $annualAidsLevy,
                'total_payable' => max(0, $finalBalance),
                'calculation_breakdown' => [
                    'return_form' => 'ZIMRA ITF 12C (Final Corporate Income Tax Return)',
                    'accounting_profit' => $accountingProfit,
                    'non_deductible_addbacks' => $addBacks,
                    'sia_capital_allowances' => $totalCapitalAllowances,
                    'other_tax_deductions' => $otherDeductions,
                    'assessed_loss_bf' => $assessedLossBf,
                    'taxable_income' => $taxableIncome,
                    'annual_corp_tax' => $annualCorpTax,
                    'annual_aids_levy' => $annualAidsLevy,
                    'annual_total_tax' => $totalAnnualTax,
                    'qpds_paid_to_date' => round($totalQpdsPaid, 2),
                    'final_balance_due_or_refund' => $finalBalance,
                ],
                'created_by' => $user->id,
            ]
        );
        $saved[] = $finalFiling;

        Audit::record('statutories.qpd_calculated', (string) $taxYear, [
            'taxable_income' => $taxableIncome,
            'annual_total_tax' => $totalAnnualTax,
            'sia_allowances' => $totalCapitalAllowances,
        ]);

        return $saved;
    }

    /**
     * Sync active Fixed Assets into the ZIMRA 4th Schedule SIA & Capital Allowances register.
     */
    public function syncFixedAssetsToSia(User $user): array
    {
        $this->permit($user, 'statutories.manage');
        $profile = $this->getOrCreateProfile($user);
        $assets = FixedAsset::where('tenant_id', $user->tenant_id)
            ->where('status', '!=', 'disposed')
            ->get();

        $synced = 0;
        foreach ($assets as $asset) {
            $exists = TaxCapitalAllowance::where('tenant_id', $user->tenant_id)
                ->where('fixed_asset_id', $asset->id)
                ->exists();
            if ($exists) {
                continue;
            }

            $cat = strtolower((string) ($asset->category ?? ''));
            $name = strtolower((string) ($asset->name ?? ''));
            $taxClass = 'machinery_plant';
            if (str_contains($cat, 'vehicle') || str_contains($cat, 'fleet') || str_contains($name, 'truck') || str_contains($name, 'hilux') || str_contains($name, 'van')) {
                $taxClass = (str_contains($name, 'sedan') || str_contains($name, 'saloon') || str_contains($name, 'passenger'))
                    ? 'passenger_motor_vehicle'
                    : 'commercial_vehicle';
            } elseif (str_contains($cat, 'it') || str_contains($cat, 'computer') || str_contains($name, 'laptop') || str_contains($name, 'server')) {
                $taxClass = 'computer_it';
            } elseif (str_contains($cat, 'furniture') || str_contains($cat, 'office')) {
                $taxClass = 'furniture_fittings';
            } elseif (str_contains($cat, 'building') || str_contains($cat, 'property')) {
                $taxClass = 'commercial_building';
            }

            $meta = self::TAX_CLASSES[$taxClass] ?? self::TAX_CLASSES['machinery_plant'];
            $cost = (float) ($asset->purchase_cost ?? 0);
            $taxBase = $taxClass === 'passenger_motor_vehicle'
                ? min($cost, (float) $profile->pmv_cost_cap)
                : $cost;
            $dateInUse = $asset->purchase_date ? Carbon::parse($asset->purchase_date) : now();

            TaxCapitalAllowance::create([
                'tenant_id' => $user->tenant_id,
                'fixed_asset_id' => $asset->id,
                'asset_name' => $asset->name,
                'asset_tag' => $asset->asset_tag,
                'tax_class' => $taxClass,
                'date_brought_into_use' => $dateInUse->toDateString(),
                'acquisition_cost' => $cost,
                'tax_cost_base' => $taxBase,
                'allowance_method' => $meta['default_method'],
                'sia_elected' => $meta['default_method'] === 'sia_25_4yr',
                'annual_rate_percent' => $meta['default_rate'],
                'first_tax_year' => (int) $dateInUse->year,
                'prior_claimed_allowance' => 0,
            ]);
            $synced++;
        }

        Audit::record('statutories.sia_assets_synced', (string) $synced, ['tenant_id' => $user->tenant_id]);

        return ['synced' => $synced];
    }

    /**
     * Create or update a Capital Allowance / SIA schedule entry.
     */
    public function saveCapitalAllowance(User $user, array $data, ?int $id = null): TaxCapitalAllowance
    {
        $this->permit($user, 'statutories.manage');
        $profile = $this->getOrCreateProfile($user);
        $taxClass = $data['tax_class'] ?? 'machinery_plant';
        $meta = self::TAX_CLASSES[$taxClass] ?? self::TAX_CLASSES['machinery_plant'];
        $method = $data['allowance_method'] ?? $meta['default_method'];
        $rate = isset($data['annual_rate_percent']) ? (float) $data['annual_rate_percent'] : $meta['default_rate'];
        $cost = (float) ($data['acquisition_cost'] ?? 0);
        $taxBase = isset($data['tax_cost_base']) && $data['tax_cost_base'] !== ''
            ? (float) $data['tax_cost_base']
            : ($taxClass === 'passenger_motor_vehicle' ? min($cost, (float) $profile->pmv_cost_cap) : $cost);

        $dateInUse = Carbon::parse($data['date_brought_into_use'] ?? now());
        $payload = [
            'tenant_id' => $user->tenant_id,
            'fixed_asset_id' => $data['fixed_asset_id'] ?? null,
            'asset_name' => $data['asset_name'],
            'asset_tag' => $data['asset_tag'] ?? null,
            'tax_class' => $taxClass,
            'date_brought_into_use' => $dateInUse->toDateString(),
            'acquisition_cost' => $cost,
            'tax_cost_base' => $taxBase,
            'allowance_method' => $method,
            'sia_elected' => $method === 'sia_25_4yr',
            'annual_rate_percent' => $rate,
            'first_tax_year' => isset($data['first_tax_year']) ? (int) $data['first_tax_year'] : (int) $dateInUse->year,
            'prior_claimed_allowance' => (float) ($data['prior_claimed_allowance'] ?? 0),
            'disposed_on' => $data['disposed_on'] ?? null,
            'disposal_proceeds' => isset($data['disposal_proceeds']) && $data['disposal_proceeds'] !== '' ? (float) $data['disposal_proceeds'] : null,
            'notes' => $data['notes'] ?? null,
        ];

        if ($id) {
            $row = TaxCapitalAllowance::where('tenant_id', $user->tenant_id)->findOrFail($id);
            $row->update($payload);

            return $row->fresh();
        }

        return TaxCapitalAllowance::create($payload);
    }

    public function updateFiling(User $user, int $id, array $data): StatutoryFiling
    {
        $this->permit($user, 'statutories.manage');
        $filing = StatutoryFiling::where('tenant_id', $user->tenant_id)->findOrFail($id);

        $status = $data['status'] ?? $filing->status;
        $penalties = array_key_exists('penalties_interest', $data) ? (float) $data['penalties_interest'] : (float) $filing->penalties_interest;
        $totalPayable = round((float) $filing->tax_amount + (float) $filing->levy_amount + $penalties, 2);
        if ($filing->filing_type === 'itf12c_final' && isset($filing->calculation_breakdown['final_balance_due_or_refund'])) {
            $totalPayable = max(0, round((float) $filing->calculation_breakdown['final_balance_due_or_refund'] + $penalties, 2));
        }

        $amountPaid = array_key_exists('amount_paid', $data) ? (float) $data['amount_paid'] : (float) $filing->amount_paid;
        if ($status === 'paid' && $amountPaid <= 0) {
            $amountPaid = $totalPayable;
        }

        $updates = [
            'status' => $status,
            'penalties_interest' => $penalties,
            'total_payable' => $totalPayable,
            'amount_paid' => $amountPaid,
            'reference_number' => array_key_exists('reference_number', $data) ? $data['reference_number'] : $filing->reference_number,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $filing->notes,
        ];

        if ($status === 'submitted' && ! $filing->submitted_at) {
            $updates['submitted_at'] = now();
        }
        if ($status === 'paid' && ! $filing->paid_at) {
            $updates['paid_at'] = now();
            if (! $filing->submitted_at) {
                $updates['submitted_at'] = now();
            }
        }

        $filing->update($updates);
        Audit::record('statutories.filing_updated', (string) $filing->id, [
            'type' => $filing->filing_type,
            'status' => $filing->status,
            'amount_paid' => $filing->amount_paid,
        ]);

        return $filing->fresh();
    }

    /**
     * Build ZIMRA 4th Schedule year-by-year SIA & Wear-and-Tear schedule.
     */
    private function buildSiaSchedule($allowances, int $taxYear): array
    {
        $rows = [];
        $totalCost = 0.0;
        $totalTaxBase = 0.0;
        $totalCurrentYear = 0.0;
        $totalCumulative = 0.0;
        $totalTwdv = 0.0;

        foreach ($allowances as $item) {
            $base = (float) $item->tax_cost_base;
            $firstYear = (int) $item->first_tax_year;
            $method = (string) $item->allowance_method;
            $rate = (float) $item->annual_rate_percent;

            $yearIndex = $taxYear - $firstYear + 1; // 1 = Year of acquisition (SIA year)
            $currentYearAllowance = 0.0;
            $cumulativeBefore = (float) $item->prior_claimed_allowance;
            $label = 'Not yet in use';

            if ($yearIndex >= 1 && $base > 0) {
                $annualAmount = match ($method) {
                    'sia_25_4yr' => round($base * 0.25, 2),
                    'mining_100' => round($base, 2),
                    'commercial_building_2_5' => round($base * 0.025, 2),
                    'industrial_building_5' => round($base * 0.05, 2),
                    default => round($base * ($rate / 100), 2),
                };

                $maxYears = match ($method) {
                    'sia_25_4yr' => 4,
                    'mining_100' => 1,
                    'commercial_building_2_5' => 40,
                    'industrial_building_5' => 20,
                    default => max(1, (int) ceil(100 / max(1, $rate))),
                };

                $priorYears = min($maxYears, max(0, $yearIndex - 1));
                $computedPrior = min($base, round($priorYears * $annualAmount, 2));
                $cumulativeBefore = max($cumulativeBefore, $computedPrior);
                $remaining = max(0, round($base - $cumulativeBefore, 2));

                if ($item->disposed_on && Carbon::parse($item->disposed_on)->year < $taxYear) {
                    $currentYearAllowance = 0.0;
                    $label = 'Disposed prior year';
                } elseif ($yearIndex <= $maxYears && $remaining > 0) {
                    $currentYearAllowance = min($remaining, $annualAmount);
                    if ($method === 'sia_25_4yr') {
                        $label = $yearIndex === 1 ? 'Year 1 · 25% SIA' : "Year {$yearIndex} · 25% Accelerated W&T";
                    } elseif ($method === 'mining_100') {
                        $label = '100% Mining Capital Redemption';
                    } else {
                        $label = "Year {$yearIndex} · {$rate}% Wear & Tear";
                    }
                } else {
                    $label = 'Fully Written Down (TWDV 0)';
                }
            }

            $cumulativeAfter = min($base, round($cumulativeBefore + $currentYearAllowance, 2));
            $twdv = max(0, round($base - $cumulativeAfter, 2));

            $totalCost += (float) $item->acquisition_cost;
            $totalTaxBase += $base;
            $totalCurrentYear += $currentYearAllowance;
            $totalCumulative += $cumulativeAfter;
            $totalTwdv += $twdv;

            $rows[] = [
                'id' => $item->id,
                'fixed_asset_id' => $item->fixed_asset_id,
                'asset_name' => $item->asset_name,
                'asset_tag' => $item->asset_tag,
                'tax_class' => $item->tax_class,
                'tax_class_label' => self::TAX_CLASSES[$item->tax_class]['label'] ?? $item->tax_class,
                'date_brought_into_use' => $item->date_brought_into_use?->toDateString(),
                'first_tax_year' => $firstYear,
                'allowance_method' => $method,
                'sia_elected' => (bool) $item->sia_elected,
                'annual_rate_percent' => $rate,
                'acquisition_cost' => round((float) $item->acquisition_cost, 2),
                'tax_cost_base' => round($base, 2),
                'pmv_capped' => $item->tax_class === 'passenger_motor_vehicle' && (float) $item->acquisition_cost > $base,
                'stage_label' => $label,
                'current_year_allowance' => round($currentYearAllowance, 2),
                'cumulative_allowance' => round($cumulativeAfter, 2),
                'twdv' => round($twdv, 2),
            ];
        }

        return [
            'tax_year' => $taxYear,
            'rows' => $rows,
            'totals' => [
                'acquisition_cost' => round($totalCost, 2),
                'tax_cost_base' => round($totalTaxBase, 2),
                'current_year_allowance' => round($totalCurrentYear, 2),
                'cumulative_allowance' => round($totalCumulative, 2),
                'twdv' => round($totalTwdv, 2),
            ],
        ];
    }

    private function pullVatTransactions(int $tenantId, Carbon $start, Carbon $end): array
    {
        $rows = [];

        // 1. Trade Documents (Invoices, Credit Notes, Supplier Bills, Debit Notes)
        $reversedCodBillIds = \Illuminate\Support\Facades\Schema::hasTable('cashbook_trade_links')
            ? DB::table('cashbook_trade_links')
                ->where('tenant_id', $tenantId)
                ->whereNotNull('reversed_at')
                ->pluck('bill_document_id')
                ->map(fn ($v) => (int) $v)
                ->all()
            : [];

        $docs = TradeDocument::where('tenant_id', $tenantId)
            ->where('book', 'live')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('date')
            ->get();

        foreach ($docs as $d) {
            if (in_array((int) $d->id, $reversedCodBillIds, true)) {
                continue; // Exclude reversed COD cashbook bills so Input VAT stays accurate
            }
            $kind = strtolower((string) $d->kind);
            $isOutput = in_array($kind, ['invoice', 'sales_invoice', 'credit_note', 'sales_credit_note'], true);
            $isInput = in_array($kind, ['bill', 'supplier_bill', 'purchase_invoice', 'debit_note', 'purchase_debit_note'], true);
            if (! $isOutput && ! $isInput) {
                continue;
            }
            $sign = str_contains($kind, 'credit') || str_contains($kind, 'debit') ? -1 : 1;
            $rows[] = [
                'key' => 'td_'.$d->id,
                'source' => 'trade_document',
                'side' => $isOutput ? 'output' : 'input',
                'date' => $d->date instanceof \DateTimeInterface ? $d->date->format('Y-m-d') : (string) $d->date,
                'number' => $d->number,
                'reference' => $d->reference,
                'party_name' => $d->party_name,
                'kind' => $d->kind,
                'net' => round($sign * (float) $d->net, 2),
                'tax' => round($sign * (float) $d->tax, 2),
                'total' => round($sign * (float) $d->total, 2),
                'included' => true,
            ];
        }

        // 2. Live POS Sales
        $posSales = PosSale::where('tenant_id', $tenantId)
            ->where('mode', 'live')
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('created_at')
            ->get();

        foreach ($posSales as $s) {
            $rows[] = [
                'key' => 'pos_'.$s->id,
                'source' => 'pos_sale',
                'side' => 'output',
                'date' => $s->created_at?->toDateString() ?? '',
                'number' => $s->receipt_number,
                'reference' => $s->warehouse_name,
                'party_name' => $s->customer_name ?: 'Walk-in POS Customer',
                'kind' => 'pos_sale',
                'net' => round((float) $s->subtotal - (float) $s->discount, 2),
                'tax' => round((float) $s->tax, 2),
                'total' => round((float) $s->total, 2),
                'included' => true,
            ];
        }

        // 3. Direct Accounting Purchases
        $purchases = AccountingPurchase::where('tenant_id', $tenantId)
            ->where('book', 'live')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('date')
            ->get();

        foreach ($purchases as $p) {
            $rows[] = [
                'key' => 'ap_'.$p->id,
                'source' => 'accounting_purchase',
                'side' => 'input',
                'date' => $p->date instanceof \DateTimeInterface ? $p->date->format('Y-m-d') : (string) $p->date,
                'number' => $p->invoice_number,
                'reference' => $p->settlement,
                'party_name' => $p->supplier_name,
                'kind' => 'purchase',
                'net' => round((float) $p->net, 2),
                'tax' => round((float) $p->tax, 2),
                'total' => round((float) $p->total, 2),
                'included' => true,
            ];
        }

        // 4. VAT-bearing Direct Cashbook Entries (non-supplier receipts/payments with tax lines, excluding reversed)
        $taxRoleAccounts = \App\Models\AccountMapping::where('tenant_id', $tenantId)
            ->whereIn('role', ['tax_receivable', 'tax_payable'])
            ->pluck('role', 'account_id')
            ->all();

        if (! empty($taxRoleAccounts)) {
            $cbBatches = \App\Models\JournalBatch::where('tenant_id', $tenantId)
                ->where('book', 'live')
                ->where('source_type', 'cashbook')
                ->where('status', 'posted')
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->with('lines.account')
                ->get();

            $reversedCbIds = \App\Models\JournalBatch::where('tenant_id', $tenantId)
                ->where('book', 'live')
                ->where('source_type', 'reversal')
                ->whereIn('source_id', $cbBatches->pluck('id')->map(fn ($id) => (string) $id))
                ->pluck('source_id')
                ->flip();

            foreach ($cbBatches as $cb) {
                if ($reversedCbIds->has((string) $cb->id)) {
                    continue;
                }
                $taxAmt = 0.0;
                $side = null;
                $netAmt = 0.0;
                $totalAmt = 0.0;
                foreach ($cb->lines as $ln) {
                    $role = $taxRoleAccounts[$ln->account_id] ?? null;
                    if ($role === 'tax_receivable' && (float) $ln->debit > 0) {
                        $side = 'input';
                        $taxAmt += (float) $ln->debit;
                    } elseif ($role === 'tax_payable' && (float) $ln->credit > 0) {
                        $side = 'output';
                        $taxAmt += (float) $ln->credit;
                    } elseif ($ln->account?->is_cash) {
                        $totalAmt += (float) ((float) $ln->debit > 0 ? $ln->debit : $ln->credit);
                    } else {
                        $netAmt += (float) ((float) $ln->debit > 0 ? $ln->debit : $ln->credit);
                    }
                }
                if ($side !== null && $taxAmt > 0.009) {
                    $rows[] = [
                        'key' => 'cb_'.$cb->id,
                        'source' => 'cashbook',
                        'side' => $side,
                        'date' => $cb->date instanceof \DateTimeInterface ? $cb->date->format('Y-m-d') : (string) $cb->date,
                        'number' => $cb->number,
                        'reference' => $cb->reference,
                        'party_name' => 'Direct Cashbook ('.$cb->description.')',
                        'kind' => $side === 'output' ? 'cashbook_receipt' : 'cashbook_payment',
                        'net' => round($netAmt, 2),
                        'tax' => round($taxAmt, 2),
                        'total' => round($totalAmt > 0 ? $totalAmt : $netAmt + $taxAmt, 2),
                        'included' => true,
                    ];
                }
            }
        }

        return $rows;
    }

    private function recalculateVatTotals(array $transactions, array $adjustments, float $importVat, float $exemptSales, float $vatRate): array
    {
        $stdSales = 0.0;
        $zeroSales = 0.0;
        $outputVat = 0.0;
        $stdPurchases = 0.0;
        $inputVat = 0.0;

        foreach ($transactions as $tx) {
            if (array_key_exists('included', $tx) && ! $tx['included']) {
                continue;
            }
            $net = (float) ($tx['net'] ?? 0);
            $tax = (float) ($tx['tax'] ?? 0);
            if (($tx['side'] ?? '') === 'output') {
                if (abs($tax) > 0.009) {
                    $stdSales += $net;
                    $outputVat += $tax;
                } else {
                    $zeroSales += $net;
                }
            } else {
                $stdPurchases += $net;
                $inputVat += $tax;
            }
        }

        $outputAdj = 0.0;
        $inputAdj = 0.0;
        foreach ($adjustments as $adj) {
            $amt = (float) ($adj['amount'] ?? 0);
            if (($adj['side'] ?? '') === 'output') {
                $outputAdj += $amt;
            } else {
                $inputAdj += $amt;
            }
        }

        $totalOutput = round($outputVat + $outputAdj, 2);
        $totalInput = round($inputVat + $importVat + $inputAdj, 2);
        $netPayable = round($totalOutput - $totalInput, 2);

        return [
            'standard_rated_sales' => round($stdSales, 2),
            'zero_rated_sales' => round($zeroSales, 2),
            'exempt_sales' => round($exemptSales, 2),
            'output_vat' => round($outputVat, 2),
            'standard_rated_purchases' => round($stdPurchases, 2),
            'import_vat' => round($importVat, 2),
            'input_vat' => round($inputVat, 2),
            'output_adjustments' => round($outputAdj, 2),
            'input_adjustments' => round($inputAdj, 2),
            'net_vat_payable' => $netPayable,
        ];
    }

    private function analyzeVatConcerns(array $transactions, array $computed, StatutoryProfile $profile, float $vatRate): array
    {
        $concerns = [];

        if (! $profile->vat_number || ! $profile->tin_number) {
            $concerns[] = [
                'severity' => 'high',
                'code' => 'missing_zimra_ids',
                'title' => 'Missing ZIMRA TIN or VAT Registration Number',
                'detail' => 'Update your Statutory Profile with your ZIMRA TIN and VAT number before submitting VAT7 on TaRMS.',
            ];
        }

        if ($computed['net_vat_payable'] < 0) {
            $concerns[] = [
                'severity' => 'high',
                'code' => 'vat_refund_trigger',
                'title' => 'VAT Refund Position — High ZIMRA Audit Probability',
                'detail' => 'Net VAT is negative (refund claim of '.number_format(abs($computed['net_vat_payable']), 2).'). ZIMRA typically audits refund returns; ensure all supplier fiscal tax invoices and Bills of Entry are on file.',
            ];
        }

        if ($computed['output_vat'] > 0 && ($computed['input_vat'] / $computed['output_vat']) > 0.85) {
            $ratio = round(($computed['input_vat'] / $computed['output_vat']) * 100, 1);
            $concerns[] = [
                'severity' => 'medium',
                'code' => 'high_input_ratio',
                'title' => "Input VAT is {$ratio}% of Output VAT",
                'detail' => 'A high input-to-output VAT ratio (>85%) can attract ZIMRA desk verification. Confirm no prohibited input claims (passenger vehicles, entertainment, staff teas) were included.',
            ];
        }

        $rateMismatches = 0;
        $missingRefs = 0;
        foreach ($transactions as $tx) {
            if (array_key_exists('included', $tx) && ! $tx['included']) {
                continue;
            }
            $net = abs((float) ($tx['net'] ?? 0));
            $tax = abs((float) ($tx['tax'] ?? 0));
            if ($net > 50 && $tax > 0) {
                $effective = ($tax / $net) * 100;
                if (abs($effective - $vatRate) > 1.5) {
                    $rateMismatches++;
                }
            }
            if (($tx['side'] ?? '') === 'input' && trim((string) ($tx['number'] ?? '')) === '') {
                $missingRefs++;
            }
        }

        if ($rateMismatches > 0) {
            $concerns[] = [
                'severity' => 'medium',
                'code' => 'vat_rate_variance',
                'title' => "{$rateMismatches} Transaction(s) Deviate from {$vatRate}% VAT Rate",
                'detail' => "Check these invoices/bills for mixed zero-rated items, old 15% rate usage, or tax-inclusive entry errors.",
            ];
        }

        if ($missingRefs > 0) {
            $concerns[] = [
                'severity' => 'high',
                'code' => 'missing_supplier_invoice_no',
                'title' => "{$missingRefs} Input VAT Claim(s) Missing Supplier Invoice Number",
                'detail' => 'ZIMRA disallows input VAT claims without a valid fiscal tax invoice number.',
            ];
        }

        if ($computed['zero_rated_sales'] > 0 && $computed['standard_rated_sales'] > 0 && ($computed['zero_rated_sales'] / ($computed['standard_rated_sales'] + $computed['zero_rated_sales'])) > 0.4) {
            $concerns[] = [
                'severity' => 'medium',
                'code' => 'high_zero_rated_share',
                'title' => 'Over 40% of Sales Recorded at 0% VAT',
                'detail' => 'Verify that zero-rated sales genuinely qualify under the Zimbabwe VAT Act (e.g., exports with CD1/Bill of Entry or basic foodstuffs) and are not unconfigured POS tax codes.',
            ];
        }

        return $concerns;
    }

    private function buildCashflowOpinion(int $tenantId, float $totalStatutoryDue, string $currency): array
    {
        $cashAccounts = ChartAccount::where('tenant_id', $tenantId)
            ->where('active', true)
            ->where(function ($q) {
                $q->where('is_cash', true)
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%bank%'])
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%cash%']);
            })
            ->get(['id', 'code', 'name']);

        $bankMap = BankAccount::where('tenant_id', $tenantId)
            ->where('active', true)
            ->get()
            ->keyBy('account_id');

        $accountIds = $cashAccounts->pluck('id')->all();
        $balances = empty($accountIds)
            ? collect()
            : DB::table('journal_lines')
                ->join('journal_batches', 'journal_batches.id', '=', 'journal_lines.batch_id')
                ->where('journal_lines.tenant_id', $tenantId)
                ->where('journal_batches.tenant_id', $tenantId)
                ->where('journal_batches.book', 'live')
                ->where('journal_batches.status', 'posted')
                ->whereIn('journal_lines.account_id', $accountIds)
                ->groupBy('journal_lines.account_id')
                ->selectRaw('journal_lines.account_id, COALESCE(SUM(journal_lines.debit - journal_lines.credit), 0) as balance')
                ->pluck('balance', 'account_id');

        $accountsList = [];
        $totalCash = 0.0;
        foreach ($cashAccounts as $acc) {
            $bal = round((float) ($balances[$acc->id] ?? 0), 2);
            $bank = $bankMap->get($acc->id);
            $accountsList[] = [
                'account_id' => $acc->id,
                'code' => $acc->code,
                'name' => $bank ? $bank->name : $acc->name,
                'currency' => $bank ? $bank->currency : $currency,
                'balance' => $bal,
            ];
            $totalCash += $bal;
        }

        $totalCash = round($totalCash, 2);
        $totalDue = round(max(0, $totalStatutoryDue), 2);
        $netAfter = round($totalCash - $totalDue, 2);
        $coverage = $totalDue > 0 ? round($totalCash / $totalDue, 2) : null;

        if ($totalDue <= 0) {
            $status = 'healthy';
            $opinion = "No unpaid statutory liabilities are currently outstanding. Available bank & cash balance is {$currency} ".number_format($totalCash, 2).'.';
        } elseif ($totalCash >= $totalDue * 2) {
            $status = 'healthy';
            $opinion = "Strong liquidity ({$coverage}× coverage). Bank & cash balances ({$currency} ".number_format($totalCash, 2).") comfortably cover upcoming statutory obligations ({$currency} ".number_format($totalDue, 2)."), leaving {$currency} ".number_format($netAfter, 2).' operating headroom.';
        } elseif ($totalCash >= $totalDue) {
            $status = 'watch';
            $pct = round(($totalDue / max(0.01, $totalCash)) * 100, 1);
            $opinion = "Tight cashflow ({$coverage}× coverage). Settling {$currency} ".number_format($totalDue, 2)." in statutories will consume {$pct}% of your current bank & cash balance ({$currency} ".number_format($totalCash, 2).'). Prioritize receivables collection before due dates.';
        } else {
            $shortfall = round($totalDue - $totalCash, 2);
            $status = 'critical';
            $opinion = "Cashflow shortfall of {$currency} ".number_format($shortfall, 2).". Current bank & cash balances ({$currency} ".number_format($totalCash, 2).") are insufficient to cover upcoming statutory liabilities ({$currency} ".number_format($totalDue, 2).'). Arrange funding, accelerate debtor collections, or request a ZIMRA payment plan before penalties (100% + interest) apply.';
        }

        return [
            'currency' => $currency,
            'accounts' => $accountsList,
            'total_cash_available' => $totalCash,
            'total_statutory_due' => $totalDue,
            'net_after_statutories' => $netAfter,
            'coverage_ratio' => $coverage,
            'status' => $status,
            'opinion' => $opinion,
        ];
    }

    private function computeGlProfitBeforeTax(int $tenantId, int $taxYear): array
    {
        $rows = DB::table('journal_lines')
            ->join('journal_batches', 'journal_batches.id', '=', 'journal_lines.batch_id')
            ->join('chart_accounts', 'chart_accounts.id', '=', 'journal_lines.account_id')
            ->where('journal_lines.tenant_id', $tenantId)
            ->where('journal_batches.tenant_id', $tenantId)
            ->where('journal_batches.book', 'live')
            ->where('journal_batches.status', 'posted')
            ->whereBetween('journal_batches.date', ["{$taxYear}-01-01", "{$taxYear}-12-31"])
            ->whereIn('chart_accounts.type', ['revenue', 'income', 'expense', 'expenses', 'cogs'])
            ->groupBy('chart_accounts.type')
            ->selectRaw('chart_accounts.type, COALESCE(SUM(journal_lines.credit - journal_lines.debit), 0) as net_credit')
            ->pluck('net_credit', 'type');

        $revenue = round((float) ($rows['revenue'] ?? 0) + (float) ($rows['income'] ?? 0), 2);
        $expenses = round(-((float) ($rows['expense'] ?? 0) + (float) ($rows['expenses'] ?? 0) + (float) ($rows['cogs'] ?? 0)), 2);

        return [
            'tax_year' => $taxYear,
            'revenue' => $revenue,
            'expenses' => $expenses,
            'profit_before_tax' => round($revenue - $expenses, 2),
        ];
    }

    private function computeVatThresholdMonitor(int $tenantId, StatutoryProfile $profile): array
    {
        $threshold = 25000.00; // Zimbabwe ZIMRA statutory VAT registration threshold (USD $25,000 rolling 12 months)
        $since = now()->subDays(365)->toDateString();

        $invoiceSales = (float) TradeDocument::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('kind', 'invoice')
            ->where('date', '>=', $since)
            ->sum('net');

        $posSales = \Illuminate\Support\Facades\Schema::hasTable('pos_sales')
            ? (float) DB::table('pos_sales')
                ->where('tenant_id', $tenantId)
                ->where('created_at', '>=', now()->subDays(365))
                ->sum('total')
            : 0.0;

        $rolling12m = round($invoiceSales + $posSales, 2);
        $pct = round(min(999.0, ($rolling12m / $threshold) * 100), 1);
        $registered = (bool) $profile->vat_registered;

        if ($registered) {
            $status = 'registered';
            $advisory = 'VAT Registered with ZIMRA (Category '.($profile->vat_category ?: 'C').'). Rolling 12-month taxable sales stand at $'.number_format($rolling12m, 2).' ('.$pct.'% of the $25,000 threshold). Ensure monthly/bi-monthly VAT 7 returns and FDMS fiscalisation remain current.';
        } elseif ($rolling12m >= $threshold) {
            $status = 'mandatory_registration_required';
            $advisory = 'URGENT: Rolling 12-month sales ($'.number_format($rolling12m, 2).') have EXCEEDED the ZIMRA mandatory VAT registration threshold of USD $25,000 (VAT Act [Chapter 23:12]). Register for VAT immediately on ZIMRA TaRMS (Form REV1) and enable ZIMRA FDMS fiscalisation to avoid 100% penalties and backdated assessments.';
        } elseif ($rolling12m >= ($threshold * 0.8)) {
            $status = 'approaching_threshold';
            $advisory = 'WATCH: Rolling 12-month sales ($'.number_format($rolling12m, 2).' — '.$pct.'% of $25,000) are approaching ZIMRA\'s mandatory VAT registration threshold. Prepare your ZIMRA TaRMS VAT application and Virtual Fiscal Device (FDMS) before crossing $25,000.';
        } else {
            $status = 'below_threshold';
            $advisory = 'Rolling 12-month sales ($'.number_format($rolling12m, 2).' — '.$pct.'% of $25,000) are currently below ZIMRA\'s mandatory $25,000 VAT registration threshold. Betterlink One tracks every invoice and POS sale automatically and will alert you at 80% ($20,000) and 100% ($25,000).';
        }

        return [
            'rolling_12m_sales_usd' => $rolling12m,
            'threshold_usd' => $threshold,
            'utilization_pct' => $pct,
            'remaining_headroom_usd' => round(max(0.0, $threshold - $rolling12m), 2),
            'vat_registered' => $registered,
            'status' => $status,
            'advisory' => $advisory,
        ];
    }

    private function buildDeadlineAlerts(StatutoryProfile $profile, $vatFiles, $filings, int $year, string $currency): array
    {
        $today = now()->startOfDay();
        $prevMonth = $today->copy()->subMonthNoOverflow();
        $prevLabel = $prevMonth->format('Y-m');
        $currMonthStart = $today->copy()->startOfMonth();

        $items = [];

        // Monthly cycle items for the previous month (due this month)
        $monthlyTargets = [
            ['code' => 'paye_p2', 'label' => "PAYE (P2 Return) — {$prevLabel}", 'day' => 10, 'authority' => 'ZIMRA'],
            ['code' => 'nssa_p4', 'label' => "NSSA (P4 POBS & WCIF) — {$prevLabel}", 'day' => 10, 'authority' => 'NSSA'],
            ['code' => 'zimdef', 'label' => "ZIMDEF Training Levy (1%) — {$prevLabel}", 'day' => 15, 'authority' => 'ZIMDEF'],
            ['code' => 'sdf', 'label' => "Standards Development Fund (0.5%) — {$prevLabel}", 'day' => 15, 'authority' => 'SDF'],
        ];
        if ($profile->vat_registered) {
            $monthlyTargets[] = ['code' => 'vat7', 'label' => "VAT7 Return — {$prevLabel}", 'day' => 25, 'authority' => 'ZIMRA'];
        }

        foreach ($monthlyTargets as $mt) {
            $due = $currMonthStart->copy()->day($mt['day']);
            $status = 'not_started';
            $amount = 0.0;

            if ($mt['code'] === 'vat7') {
                $match = $vatFiles->firstWhere('period_label', $prevLabel);
                if ($match) {
                    $status = $match->status;
                    $amount = (float) $match->net_vat_payable;
                }
            } else {
                $match = $filings->first(fn ($f) => $f->filing_type === $mt['code'] && $f->period_label === $prevLabel);
                if ($match) {
                    $status = $match->status;
                    $amount = (float) $match->total_payable;
                }
            }

            $items[] = $this->formatDeadlineRow($mt['code'], $mt['label'], $mt['authority'], $due, $status, $amount, $currency, $today);
        }

        // Quarterly QPD Deadlines for selected tax year
        $qpdTargets = [
            ['code' => 'qpd_1', 'label' => "QPD 1 (10% Provisional Tax) — {$year}", 'due' => Carbon::create($year, 3, 25)],
            ['code' => 'qpd_2', 'label' => "QPD 2 (25% Provisional Tax) — {$year}", 'due' => Carbon::create($year, 6, 25)],
            ['code' => 'qpd_3', 'label' => "QPD 3 (35% Provisional Tax) — {$year}", 'due' => Carbon::create($year, 9, 25)],
            ['code' => 'qpd_4', 'label' => "QPD 4 (30% Provisional Tax) — {$year}", 'due' => Carbon::create($year, 12, 20)],
            ['code' => 'itf12c_final', 'label' => "Final Income Tax (ITF 12C) — {$year}", 'due' => Carbon::create($year + 1, 4, 30)],
        ];

        foreach ($qpdTargets as $qt) {
            $match = $filings->first(fn ($f) => $f->filing_type === $qt['code'] && (int) $f->tax_year === $year);
            $status = $match ? $match->status : 'not_started';
            $amount = $match ? (float) $match->total_payable : 0.0;
            $items[] = $this->formatDeadlineRow($qt['code'], $qt['label'], 'ZIMRA', $qt['due'], $status, $amount, $currency, $today);
        }

        usort($items, fn ($a, $b) => strcmp($a['due_date'], $b['due_date']));

        return $items;
    }

    private function formatDeadlineRow(string $code, string $label, string $authority, Carbon $due, string $status, float $amount, string $currency, Carbon $today): array
    {
        $daysRemaining = (int) $today->diffInDays($due, false);
        if (in_array($status, ['paid', 'submitted'], true)) {
            $urgency = $status;
        } elseif ($daysRemaining < 0) {
            $urgency = 'overdue';
        } elseif ($daysRemaining <= 7) {
            $urgency = 'due_soon';
        } else {
            $urgency = 'upcoming';
        }

        return [
            'code' => $code,
            'label' => $label,
            'authority' => $authority,
            'due_date' => $due->toDateString(),
            'days_remaining' => $daysRemaining,
            'status' => $status,
            'urgency' => $urgency,
            'amount' => round($amount, 2),
            'currency' => $currency,
        ];
    }

    private function buildSystemConcerns(
        StatutoryProfile $profile,
        $vatFiles,
        $filings,
        array $siaSchedule,
        int $unsyncedFixedAssetsCount,
        array $cashflow,
        array $deadlines
    ): array {
        $concerns = [];

        if ($cashflow['status'] === 'critical') {
            $concerns[] = [
                'severity' => 'high',
                'area' => 'Cashflow',
                'title' => 'Bank Balances Cannot Cover Upcoming Statutory Obligations',
                'detail' => $cashflow['opinion'],
            ];
        } elseif ($cashflow['status'] === 'watch') {
            $concerns[] = [
                'severity' => 'medium',
                'area' => 'Cashflow',
                'title' => 'Tight Liquidity for Upcoming Statutory Payments',
                'detail' => $cashflow['opinion'],
            ];
        }

        $overdue = collect($deadlines)->where('urgency', 'overdue');
        if ($overdue->isNotEmpty()) {
            $concerns[] = [
                'severity' => 'high',
                'area' => 'Deadlines',
                'title' => $overdue->count().' Overdue Statutory Return(s) Risk ZIMRA/NSSA Penalties',
                'detail' => 'Overdue: '.$overdue->pluck('label')->take(3)->implode(', ').'. Late ZIMRA returns attract civil penalties and interest.',
            ];
        }

        if ($unsyncedFixedAssetsCount > 0) {
            $concerns[] = [
                'severity' => 'medium',
                'area' => 'SIA / Capital Allowances',
                'title' => "{$unsyncedFixedAssetsCount} Fixed Asset(s) Not Yet Claimed in SIA Tax Schedule",
                'detail' => 'Sync your Fixed Assets & Fleet register into the SIA schedule to legally reduce your QPD and ITF 12C corporate tax bill.',
            ];
        }

        $cappedPmvs = collect($siaSchedule['rows'])->where('pmv_capped', true)->count();
        if ($cappedPmvs > 0) {
            $concerns[] = [
                'severity' => 'low',
                'area' => 'SIA / Capital Allowances',
                'title' => "{$cappedPmvs} Passenger Motor Vehicle(s) Capped Under ZIMRA 4th Schedule",
                'detail' => 'Tax cost base was automatically capped at '.number_format((float) $profile->pmv_cost_cap, 2).' per ZIMRA Passenger Motor Vehicle rules.',
            ];
        }

        $latestVat = $vatFiles->first();
        if ($latestVat && ! empty($latestVat->concerns)) {
            foreach (array_slice($latestVat->concerns, 0, 3) as $vc) {
                $concerns[] = [
                    'severity' => $vc['severity'] ?? 'medium',
                    'area' => 'VAT ('.$latestVat->period_label.')',
                    'title' => $vc['title'] ?? 'VAT Review Needed',
                    'detail' => $vc['detail'] ?? '',
                ];
            }
        }

        return $concerns;
    }
}
