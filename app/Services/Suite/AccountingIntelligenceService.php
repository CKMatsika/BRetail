<?php

namespace App\Services\Suite;

use App\Models\AccountBudget;
use App\Models\AccountingPeriod;
use App\Models\AccountWatchlistItem;
use App\Models\AuditAdjustment;
use App\Models\AuditorAccessPass;
use App\Models\BankAccount;
use App\Models\BankRule;
use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\Division;
use App\Models\JournalBatch;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Ai\MistralClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AccountingIntelligenceService
{
    public function __construct(
        private readonly MistralClient $ai,
        private readonly AuditPracticeService $auditService
    ) {}

    public function overview(User $u, ?string $fiscalYear = null, ?int $divisionId = null): array
    {
        $tid = $u->tenant_id;
        $fy = $fiscalYear ?: date('Y');
        $today = Carbon::today();
        $thisMonthStart = $today->copy()->startOfMonth()->toDateString();
        $thisMonthEnd = $today->copy()->endOfMonth()->toDateString();
        $lastMonthStart = $today->copy()->subMonth()->startOfMonth()->toDateString();
        $lastMonthEnd = $today->copy()->subMonth()->endOfMonth()->toDateString();
        $ytdStart = "{$fy}-01-01";
        $ytdEnd = "{$fy}-12-31";

        $branchIds = null;
        if ($divisionId && Schema::hasColumn('branches', 'division_id')) {
            $branchIds = Branch::where('tenant_id', $tid)->where('division_id', $divisionId)->pluck('id')->all();
        }

        $accounts = ChartAccount::where('tenant_id', $tid)->orderBy('code')->get()->keyBy('id');

        // Aggregate YTD, This Month, Last Month, and All-Time balances per account
        $allSums = $this->accountSums($tid, null, null, $branchIds);
        $ytdSums = $this->accountSums($tid, $ytdStart, $ytdEnd, $branchIds);
        $mtdSums = $this->accountSums($tid, $thisMonthStart, $thisMonthEnd, $branchIds);
        $prevMtdSums = $this->accountSums($tid, $lastMonthStart, $lastMonthEnd, $branchIds);

        $totalCash = 0.0;
        $totalAssets = 0.0;
        $totalLiabilities = 0.0;
        $totalEquity = 0.0;
        $ytdIncome = 0.0;
        $ytdExpense = 0.0;
        $ytdCogs = 0.0;
        $mtdIncome = 0.0;
        $mtdExpense = 0.0;
        $prevMtdIncome = 0.0;
        $prevMtdExpense = 0.0;
        $arBalance = 0.0;
        $apBalance = 0.0;

        foreach ($accounts as $acc) {
            $all = $allSums[$acc->id] ?? ['dr' => 0.0, 'cr' => 0.0];
            $ytd = $ytdSums[$acc->id] ?? ['dr' => 0.0, 'cr' => 0.0];
            $mtd = $mtdSums[$acc->id] ?? ['dr' => 0.0, 'cr' => 0.0];
            $prev = $prevMtdSums[$acc->id] ?? ['dr' => 0.0, 'cr' => 0.0];

            $closing = $all['dr'] - $all['cr'];
            $ytdNet = $ytd['dr'] - $ytd['cr'];
            $mtdNet = $mtd['dr'] - $mtd['cr'];
            $prevNet = $prev['dr'] - $prev['cr'];

            if ($acc->is_cash) {
                $totalCash += $closing;
            }
            if ($acc->type === 'asset') {
                $totalAssets += $closing;
                if (str_contains(strtolower($acc->name), 'receivable')) {
                    $arBalance += max(0.0, $closing);
                }
            } elseif ($acc->type === 'liability') {
                $totalLiabilities += -$closing;
                if (str_contains(strtolower($acc->name), 'payable')) {
                    $apBalance += max(0.0, -$closing);
                }
            } elseif ($acc->type === 'equity') {
                $totalEquity += -$closing;
            } elseif ($acc->type === 'income') {
                $ytdIncome += -$ytdNet;
                $mtdIncome += -$mtdNet;
                $prevMtdIncome += -$prevNet;
            } elseif ($acc->type === 'expense') {
                $ytdExpense += $ytdNet;
                $mtdExpense += $mtdNet;
                $prevMtdExpense += $prevNet;
                if (str_contains(strtolower($acc->name), 'cost of') || str_contains(strtolower($acc->report_group ?? ''), 'cogs')) {
                    $ytdCogs += $ytdNet;
                }
            }
        }

        $ytdNetProfit = round($ytdIncome - $ytdExpense, 2);
        $ytdGrossProfit = round($ytdIncome - $ytdCogs, 2);

        // 6-Month Cash In vs. Cash Out series
        $cashAccountIds = $accounts->where('is_cash', true)->pluck('id')->all();
        $cashFlow6m = [];
        for ($i = 5; $i >= 0; $i--) {
            $mStart = $today->copy()->subMonths($i)->startOfMonth();
            $mEnd = $today->copy()->subMonths($i)->endOfMonth();
            $in = 0.0;
            $out = 0.0;
            if (! empty($cashAccountIds)) {
                $q6 = DB::table('journal_lines')
                    ->join('journal_batches', 'journal_batches.id', '=', 'journal_lines.batch_id')
                    ->where('journal_batches.tenant_id', $tid)
                    ->where('journal_batches.status', 'posted')
                    ->whereIn('journal_lines.account_id', $cashAccountIds)
                    ->whereBetween('journal_batches.date', [$mStart->toDateString(), $mEnd->toDateString()]);
                if ($branchIds !== null) {
                    $q6->whereIn('journal_batches.branch_id', empty($branchIds) ? [-1] : $branchIds);
                }
                $row = $q6->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as cash_in, COALESCE(SUM(journal_lines.credit), 0) as cash_out')
                    ->first();
                $in = round((float) ($row->cash_in ?? 0), 2);
                $out = round((float) ($row->cash_out ?? 0), 2);
            }
            $cashFlow6m[] = [
                'month' => $mStart->format('M Y'),
                'cash_in' => $in,
                'cash_out' => $out,
                'net' => round($in - $out, 2),
            ];
        }

        // AR / AP Aging buckets from trade_documents
        $aging = $this->arApAging($tid, $today);
        if ($aging['ar_total'] > 0) {
            $arBalance = $aging['ar_total'];
        }
        if ($aging['ap_total'] > 0) {
            $apBalance = $aging['ap_total'];
        }

        // Upcoming ZIMRA Statutory Liabilities (from statutory_filings if table exists)
        $statutoryDue30 = 0.0;
        if (Schema::hasTable('statutory_filings') && Schema::hasColumn('statutory_filings', 'total_payable')) {
            $statutoryDue30 = round((float) DB::table('statutory_filings')
                ->where('tenant_id', $tid)
                ->whereIn('status', ['draft', 'pending', 'submitted'])
                ->selectRaw('COALESCE(SUM(total_payable - amount_paid), 0) as due')
                ->value('due'), 2);
            $statutoryDue30 = max(0.0, $statutoryDue30);
        }

        // 30 / 60 / 90-Day Cashflow Forecast
        $forecast = [
            [
                'horizon' => 'Next 30 Days',
                'opening_cash' => round($totalCash, 2),
                'expected_inflows' => round($aging['ar_buckets']['current'] + $aging['ar_buckets']['d1_30'], 2),
                'expected_outflows' => round($aging['ap_buckets']['current'] + $aging['ap_buckets']['d1_30'], 2),
                'zimra_statutories' => $statutoryDue30,
                'projected_cash' => round($totalCash + ($aging['ar_buckets']['current'] + $aging['ar_buckets']['d1_30']) - ($aging['ap_buckets']['current'] + $aging['ap_buckets']['d1_30']) - $statutoryDue30, 2),
            ],
            [
                'horizon' => '31–60 Days',
                'opening_cash' => round($totalCash + ($aging['ar_buckets']['current'] + $aging['ar_buckets']['d1_30']) - ($aging['ap_buckets']['current'] + $aging['ap_buckets']['d1_30']) - $statutoryDue30, 2),
                'expected_inflows' => round($aging['ar_buckets']['d31_60'], 2),
                'expected_outflows' => round($aging['ap_buckets']['d31_60'], 2),
                'zimra_statutories' => 0.0,
                'projected_cash' => round($totalCash + ($aging['ar_buckets']['current'] + $aging['ar_buckets']['d1_30'] + $aging['ar_buckets']['d31_60']) - ($aging['ap_buckets']['current'] + $aging['ap_buckets']['d1_30'] + $aging['ap_buckets']['d31_60']) - $statutoryDue30, 2),
            ],
            [
                'horizon' => '61–90+ Days',
                'opening_cash' => round($totalCash + ($aging['ar_buckets']['current'] + $aging['ar_buckets']['d1_30'] + $aging['ar_buckets']['d31_60']) - ($aging['ap_buckets']['current'] + $aging['ap_buckets']['d1_30'] + $aging['ap_buckets']['d31_60']) - $statutoryDue30, 2),
                'expected_inflows' => round($aging['ar_buckets']['d61_90'] + $aging['ar_buckets']['d90_plus'], 2),
                'expected_outflows' => round($aging['ap_buckets']['d61_90'] + $aging['ap_buckets']['d90_plus'], 2),
                'zimra_statutories' => 0.0,
                'projected_cash' => round($totalCash + $arBalance - $apBalance - $statutoryDue30, 2),
            ],
        ];

        // Bank Account Cards
        $bankCards = BankAccount::where('tenant_id', $tid)->get()->map(function ($b) use ($allSums) {
            $s = $allSums[$b->account_id] ?? ['dr' => 0.0, 'cr' => 0.0];

            return [
                'id' => $b->id,
                'name' => $b->name,
                'account_id' => $b->account_id,
                'gl_balance' => round($s['dr'] - $s['cr'], 2),
            ];
        })->values();

        // Budgets & Comparative P&L
        $budgets = AccountBudget::where('tenant_id', $tid)->where('fiscal_year', $fy)->get()->keyBy('account_id');
        $comparativePl = [];
        foreach ($accounts->whereIn('type', ['income', 'expense']) as $acc) {
            $mtd = $mtdSums[$acc->id] ?? ['dr' => 0.0, 'cr' => 0.0];
            $prev = $prevMtdSums[$acc->id] ?? ['dr' => 0.0, 'cr' => 0.0];
            $ytd = $ytdSums[$acc->id] ?? ['dr' => 0.0, 'cr' => 0.0];
            $sign = $acc->type === 'income' ? -1 : 1;
            $mtdVal = round(($mtd['dr'] - $mtd['cr']) * $sign, 2);
            $prevVal = round(($prev['dr'] - $prev['cr']) * $sign, 2);
            $ytdVal = round(($ytd['dr'] - $ytd['cr']) * $sign, 2);
            $b = $budgets->get($acc->id);
            $annualBudget = (float) ($b->annual_budget_usd ?? 0);
            $monthlyBudget = (float) ($b->monthly_budget_usd ?? 0);

            if ($mtdVal != 0 || $prevVal != 0 || $ytdVal != 0 || $annualBudget > 0) {
                $variance = round($ytdVal - $annualBudget, 2);
                $comparativePl[] = [
                    'account_id' => $acc->id,
                    'code' => $acc->code,
                    'name' => $acc->name,
                    'type' => $acc->type,
                    'this_month' => $mtdVal,
                    'last_month' => $prevVal,
                    'ytd_actual' => $ytdVal,
                    'monthly_budget' => $monthlyBudget,
                    'annual_budget' => $annualBudget,
                    'variance_usd' => $variance,
                    'variance_pct' => $annualBudget > 0 ? round(($variance / $annualBudget) * 100, 1) : null,
                ];
            }
        }

        // Account Watchlist (pinned accounts, or top 4 active accounts if none pinned)
        $pinnedIds = AccountWatchlistItem::where('tenant_id', $tid)->pluck('account_id')->all();
        $watchlistAccounts = ! empty($pinnedIds)
            ? $accounts->only($pinnedIds)
            : $accounts->whereIn('type', ['income', 'expense'])->take(4);

        $watchlist = $watchlistAccounts->map(function ($acc) use ($mtdSums, $ytdSums, $pinnedIds) {
            $mtd = $mtdSums[$acc->id] ?? ['dr' => 0.0, 'cr' => 0.0];
            $ytd = $ytdSums[$acc->id] ?? ['dr' => 0.0, 'cr' => 0.0];
            $sign = in_array($acc->type, ['income', 'liability', 'equity'], true) ? -1 : 1;

            return [
                'account_id' => $acc->id,
                'code' => $acc->code,
                'name' => $acc->name,
                'type' => $acc->type,
                'mtd' => round(($mtd['dr'] - $mtd['cr']) * $sign, 2),
                'ytd' => round(($ytd['dr'] - $ytd['cr']) * $sign, 2),
                'pinned' => in_array($acc->id, $pinnedIds, true),
            ];
        })->values();

        // Financial Health Ratios
        $monthlyBurn = max(1.0, $ytdExpense / max(1, (int) $today->format('n')));
        $ratios = [
            'gross_margin_pct' => $ytdIncome > 0 ? round(($ytdGrossProfit / $ytdIncome) * 100, 1) : 0.0,
            'net_margin_pct' => $ytdIncome > 0 ? round(($ytdNetProfit / $ytdIncome) * 100, 1) : 0.0,
            'current_ratio' => $totalLiabilities > 0 ? round($totalAssets / $totalLiabilities, 2) : ($totalAssets > 0 ? 9.99 : 0.0),
            'debtor_days' => $ytdIncome > 0 ? round(($arBalance / $ytdIncome) * 365, 0) : 0,
            'creditor_days' => $ytdExpense > 0 ? round(($apBalance / $ytdExpense) * 365, 0) : 0,
            'cash_runway_months' => $totalCash > 0 ? round($totalCash / $monthlyBurn, 1) : 0.0,
        ];

        // Bank Rules & Auditor Passes & Pending AAJEs
        $bankRules = BankRule::where('tenant_id', $tid)->orderBy('rule_name')->get()->map(function ($r) use ($accounts) {
            $acc = $accounts->get($r->account_id);

            return [
                ...$r->toArray(),
                'account_label' => $acc ? "{$acc->code} {$acc->name}" : "#{$r->account_id}",
            ];
        })->values();

        $auditorPasses = Schema::hasTable('auditor_access_passes')
            ? AuditorAccessPass::where('tenant_id', $tid)->orderByDesc('id')->get()->map(fn ($p) => [
                ...$p->toArray(),
                'portal_url' => url("/auditor-portal/{$p->access_token}"),
                'is_active' => ! $p->revoked_at && $p->expires_at && $p->expires_at->isFuture(),
            ])->values()
            : collect();

        $pendingAajes = Schema::hasTable('audit_adjustments')
            ? AuditAdjustment::where('tenant_id', $tid)->where('adjustment_type', 'aaje')->orderByDesc('id')->limit(30)->get()->values()
            : collect();

        $divisions = Schema::hasTable('divisions')
            ? Division::where('tenant_id', $tid)->orderBy('name')->get(['id', 'code', 'name', 'trading_name', 'head_name', 'invoice_prefix', 'active'])
            : collect();

        $divConsolidation = $divisions->isNotEmpty()
            ? $this->divisionalConsolidation($u, $fy)
            : null;

        return [
            'fiscal_year' => $fy,
            'active_division_id' => $divisionId,
            'divisions' => $divisions->values(),
            'divisional_consolidation' => $divConsolidation,
            'kpis' => [
                'total_cash_usd' => round($totalCash, 2),
                'net_profit_ytd_usd' => $ytdNetProfit,
                'income_ytd_usd' => round($ytdIncome, 2),
                'expense_ytd_usd' => round($ytdExpense, 2),
                'ar_owed_usd' => round($arBalance, 2),
                'ap_owed_usd' => round($apBalance, 2),
                'mtd_profit_usd' => round($mtdIncome - $mtdExpense, 2),
                'prev_mtd_profit_usd' => round($prevMtdIncome - $prevMtdExpense, 2),
            ],
            'ratios' => $ratios,
            'cashflow_6m' => $cashFlow6m,
            'cashflow_forecast' => $forecast,
            'ar_buckets' => $aging['ar_buckets'],
            'ap_buckets' => $aging['ap_buckets'],
            'bank_cards' => $bankCards,
            'watchlist' => $watchlist,
            'comparative_pl' => $comparativePl,
            'budgets' => $budgets->values(),
            'bank_rules' => $bankRules,
            'auditor_passes' => $auditorPasses,
            'pending_aajes' => $pendingAajes,
        ];
    }

    public function saveBudget(User $u, array $data): AccountBudget
    {
        $annual = (float) ($data['annual_budget_usd'] ?? 0);
        $monthly = isset($data['monthly_budget_usd']) && (float) $data['monthly_budget_usd'] > 0
            ? (float) $data['monthly_budget_usd']
            : round($annual / 12, 2);
        if ($annual <= 0 && $monthly > 0) {
            $annual = round($monthly * 12, 2);
        }

        return AccountBudget::updateOrCreate(
            [
                'tenant_id' => $u->tenant_id,
                'account_id' => (int) $data['account_id'],
                'fiscal_year' => (string) ($data['fiscal_year'] ?? date('Y')),
            ],
            [
                'annual_budget_usd' => $annual,
                'monthly_budget_usd' => $monthly,
                'notes' => $data['notes'] ?? null,
            ]
        );
    }

    public function saveBankRule(User $u, array $data): BankRule
    {
        return BankRule::create([
            'tenant_id' => $u->tenant_id,
            'rule_name' => $data['rule_name'],
            'match_keyword' => $data['match_keyword'],
            'direction' => $data['direction'] ?? 'any',
            'account_id' => (int) $data['account_id'],
            'vat_rate' => (float) ($data['vat_rate'] ?? 0),
            'active' => true,
        ]);
    }

    public function deleteBankRule(User $u, int $id): void
    {
        BankRule::where('tenant_id', $u->tenant_id)->findOrFail($id)->delete();
    }

    public function toggleWatchlist(User $u, int $accountId): bool
    {
        $existing = AccountWatchlistItem::where('tenant_id', $u->tenant_id)
            ->where('account_id', $accountId)
            ->first();
        if ($existing) {
            $existing->delete();

            return false;
        }
        AccountWatchlistItem::create([
            'tenant_id' => $u->tenant_id,
            'account_id' => $accountId,
        ]);

        return true;
    }

    public function aiSuggestCategory(User $u, string $narration, float $amount = 0): array
    {
        $tid = $u->tenant_id;
        $needle = strtolower(trim($narration));

        // 1. Check tenant Bank Rules first (instant 100% deterministic match)
        $rules = BankRule::where('tenant_id', $tid)->where('active', true)->get();
        foreach ($rules as $rule) {
            if ($rule->match_keyword !== '' && str_contains($needle, strtolower($rule->match_keyword))) {
                $acc = ChartAccount::where('tenant_id', $tid)->find($rule->account_id);

                return [
                    'source' => 'bank_rule',
                    'rule_name' => $rule->rule_name,
                    'account_id' => $rule->account_id,
                    'account_label' => $acc ? "{$acc->code} {$acc->name}" : "#{$rule->account_id}",
                    'vat_rate' => (float) $rule->vat_rate,
                    'confidence' => 98,
                    'reason' => "Matched bank rule '{$rule->rule_name}' on keyword '{$rule->match_keyword}'.",
                ];
            }
        }

        // 2. Ask Mistral AI if configured
        $accounts = ChartAccount::where('tenant_id', $tid)->where('active', true)->get(['id', 'code', 'name', 'type']);
        if ($this->ai->isConfigured() && $accounts->isNotEmpty()) {
            $accList = $accounts->map(fn ($a) => "{$a->id}: {$a->code} {$a->name} ({$a->type})")->implode('; ');
            $res = $this->ai->chatJson(
                "Categorize this Zimbabwe bank statement narration: '{$narration}' (Amount USD {$amount}). Choose the best matching account_id from: {$accList}. Return JSON with keys: account_id (int), vat_rate (number: 0 or 15), confidence (int 0-100), reason (string).",
                'You are an expert Zimbabwe Chartered Accountant performing bank statement auto-coding.'
            );
            if (is_array($res) && ! empty($res['account_id'])) {
                $acc = $accounts->firstWhere('id', (int) $res['account_id']);
                if ($acc) {
                    return [
                        'source' => 'mistral_ai',
                        'account_id' => $acc->id,
                        'account_label' => "{$acc->code} {$acc->name}",
                        'vat_rate' => (float) ($res['vat_rate'] ?? 0),
                        'confidence' => (int) ($res['confidence'] ?? 85),
                        'reason' => (string) ($res['reason'] ?? 'Suggested by Mistral AI.'),
                    ];
                }
            }
        }

        // 3. Heuristic fallback matching account name tokens
        $best = $accounts->first(fn ($a) => str_contains($needle, strtolower($a->name)))
            ?? $accounts->firstWhere('type', $amount >= 0 ? 'income' : 'expense')
            ?? $accounts->first();

        return [
            'source' => 'heuristic',
            'account_id' => $best?->id,
            'account_label' => $best ? "{$best->code} {$best->name}" : 'Unmapped',
            'vat_rate' => str_contains($needle, 'zesa') || str_contains($needle, 'econet') || str_contains($needle, 'fuel') ? 15.0 : 0.0,
            'confidence' => 65,
            'reason' => 'Suggested from Chart of Accounts profile. Create a Bank Rule to automate future matches.',
        ];
    }

    public function aiCfoNarrative(User $u): array
    {
        $ov = $this->overview($u);
        $payload = [
            'kpis' => $ov['kpis'],
            'ratios' => $ov['ratios'],
            'cashflow_forecast' => $ov['cashflow_forecast'],
        ];

        if ($this->ai->isConfigured()) {
            $res = $this->ai->chatJson(
                'Write a crisp, board-ready CFO Executive Commentary for this Zimbabwe organisation. Return JSON with keys: headline (string), narrative (string), cashflow_outlook (string), action_items (array of 3 strings). Data: '.json_encode($payload),
                'You are an experienced CFO advising an African enterprise on profitability, cashflow runway, debtors, and ZIMRA statutory readiness.'
            );
            if (is_array($res) && ! empty($res['narrative'])) {
                return ['source' => 'mistral_ai', ...$res];
            }
        }

        $k = $ov['kpis'];
        $r = $ov['ratios'];

        return [
            'source' => 'deterministic_cfo_engine',
            'headline' => $k['net_profit_ytd_usd'] >= 0 ? 'Profitable Operations with Active Cash Visibility' : 'Margin & Cashflow Tightening Required',
            'narrative' => 'YTD Revenue stands at $'.number_format($k['income_ytd_usd'], 2).' against Expenses of $'.number_format($k['expense_ytd_usd'], 2).', yielding Net Profit of $'.number_format($k['net_profit_ytd_usd'], 2)." ({$r['net_margin_pct']}% net margin). Cash & Bank holds \$".number_format($k['total_cash_usd'], 2)." ({$r['cash_runway_months']} months runway) with \$".number_format($k['ar_owed_usd'], 2).' in Accounts Receivable and $'.number_format($k['ap_owed_usd'], 2).' in Accounts Payable.',
            'cashflow_outlook' => 'Projected 30-day closing cash after receivables, payables, and ZIMRA statutory obligations is $'.number_format($ov['cashflow_forecast'][0]['projected_cash'] ?? 0, 2).'.',
            'action_items' => [
                'Accelerate collection on 60+ day receivables to shorten Debtor Days (currently '.$r['debtor_days'].' days).',
                'Review Budget vs. Actual variances in the Budget Manager before locking the month.',
                'Run the 100% ISA 240 GL Forensic Scanner before issuing monthly management accounts.',
            ],
        ];
    }

    /**
     * 1-Click Post an Audit Adjusting Journal Entry (AAJE) straight into live GL.
     */
    public function postAcceptedAaje(User $u, int $adjustmentId): array
    {
        $adj = AuditAdjustment::where('tenant_id', $u->tenant_id)->findOrFail($adjustmentId);
        $accounts = ChartAccount::where('tenant_id', $u->tenant_id)->get();

        $drAcc = $accounts->first(fn ($a) => str_contains(strtolower($a->name), strtolower($adj->debit_account)) || $a->code === $adj->debit_account)
            ?? $accounts->firstWhere('type', 'expense')
            ?? $accounts->firstOrFail();
        $crAcc = $accounts->first(fn ($a) => str_contains(strtolower($a->name), strtolower($adj->credit_account)) || $a->code === $adj->credit_account)
            ?? $accounts->firstWhere('type', 'liability')
            ?? $accounts->last();

        $branchId = (int) DB::table('branches')->where('tenant_id', $u->tenant_id)->value('id');
        $periodId = (int) AccountingPeriod::where('tenant_id', $u->tenant_id)->where('locked', false)->orderByDesc('id')->value('id');
        abort_unless($periodId > 0, 422, 'No unlocked fiscal period found to post AAJE.');

        $seq = (int) (JournalBatch::where('tenant_id', $u->tenant_id)->max('sequence') ?? 0) + 1;
        $sourceId = 'aaje-'.$adj->id.'-'.Str::random(6);

        $batch = DB::transaction(function () use ($u, $adj, $drAcc, $crAcc, $branchId, $periodId, $seq, $sourceId) {
            $b = JournalBatch::create([
                'tenant_id' => $u->tenant_id,
                'branch_id' => $branchId,
                'period_id' => $periodId,
                'actor_id' => $u->id,
                'sequence' => $seq,
                'book' => 'live',
                'currency' => 'USD',
                'number' => 'AAJE-'.date('Y').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'date' => now()->toDateString(),
                'status' => 'posted',
                'source_type' => 'audit_aaje',
                'source_id' => $sourceId,
                'payload_hash' => hash('sha256', $sourceId),
                'reference' => $adj->aaje_code,
                'description' => "Audit Adjustment {$adj->aaje_code}: ".($adj->rationale ?: "Dr {$drAcc->name} / Cr {$crAcc->name}"),
                'cashflow' => 'none',
                'created_at' => now(),
                'posted_at' => now(),
            ]);

            JournalLine::create(['tenant_id' => $u->tenant_id, 'batch_id' => $b->id, 'account_id' => $drAcc->id, 'debit' => $adj->amount_usd, 'credit' => 0]);
            JournalLine::create(['tenant_id' => $u->tenant_id, 'batch_id' => $b->id, 'account_id' => $crAcc->id, 'debit' => 0, 'credit' => $adj->amount_usd]);

            $adj->update(['status' => 'accepted']);

            return $b;
        });

        return [
            'adjustment' => $adj->fresh(),
            'journal_number' => $batch->number,
        ];
    }

    public function divisionalConsolidation(User $u, ?string $fiscalYear = null): array
    {
        $tid = $u->tenant_id;
        $fy = $fiscalYear ?: date('Y');
        $ytdStart = "{$fy}-01-01";
        $ytdEnd = "{$fy}-12-31";

        $accounts = ChartAccount::where('tenant_id', $tid)->get()->keyBy('id');
        $divisions = Schema::hasTable('divisions')
            ? Division::where('tenant_id', $tid)->with('branches:id,division_id,name,code')->orderBy('name')->get()
            : collect();
        $unassignedBranchIds = Schema::hasColumn('branches', 'division_id')
            ? Branch::where('tenant_id', $tid)->whereNull('division_id')->pluck('id')->all()
            : Branch::where('tenant_id', $tid)->pluck('id')->all();

        $computeBucket = function (string $code, string $name, ?int $divId, array $bIds, ?string $head) use ($tid, $ytdStart, $ytdEnd, $accounts): array {
            $all = $this->accountSums($tid, null, null, $bIds);
            $ytd = $this->accountSums($tid, $ytdStart, $ytdEnd, $bIds);
            $rev = 0.0;
            $exp = 0.0;
            $assets = 0.0;
            $liab = 0.0;
            $cash = 0.0;
            foreach ($accounts as $a) {
                $c = ($all[$a->id]['dr'] ?? 0.0) - ($all[$a->id]['cr'] ?? 0.0);
                $y = ($ytd[$a->id]['dr'] ?? 0.0) - ($ytd[$a->id]['cr'] ?? 0.0);
                if ($a->is_cash) {
                    $cash += $c;
                }
                if ($a->type === 'asset') {
                    $assets += $c;
                } elseif ($a->type === 'liability') {
                    $liab += -$c;
                } elseif ($a->type === 'income') {
                    $rev += -$y;
                } elseif ($a->type === 'expense') {
                    $exp += $y;
                }
            }
            $net = round($rev - $exp, 2);

            return [
                'division_id' => $divId,
                'code' => $code,
                'name' => $name,
                'head_name' => $head,
                'branch_count' => count($bIds),
                'revenue_usd' => round($rev, 2),
                'expense_usd' => round($exp, 2),
                'net_profit_usd' => $net,
                'net_margin_pct' => $rev > 0 ? round(($net / $rev) * 100, 1) : 0.0,
                'assets_usd' => round($assets, 2),
                'liabilities_usd' => round($liab, 2),
                'cash_usd' => round($cash, 2),
            ];
        };

        $rows = [];
        foreach ($divisions as $div) {
            $bIds = $div->branches->pluck('id')->all();
            $rows[] = $computeBucket($div->code, $div->name, $div->id, $bIds, $div->head_name);
        }
        if (! empty($unassignedBranchIds)) {
            $hq = $computeBucket('HQ', 'Corporate HQ / Unassigned Branches', null, $unassignedBranchIds, null);
            if ($hq['revenue_usd'] != 0 || $hq['expense_usd'] != 0 || $hq['assets_usd'] != 0 || empty($rows)) {
                $rows[] = $hq;
            }
        }

        $totalRev = array_sum(array_column($rows, 'revenue_usd'));
        $totalExp = array_sum(array_column($rows, 'expense_usd'));
        $totalNet = round($totalRev - $totalExp, 2);
        foreach ($rows as &$r) {
            $r['revenue_share_pct'] = $totalRev > 0 ? round(($r['revenue_usd'] / $totalRev) * 100, 1) : 0.0;
        }
        unset($r);

        return [
            'fiscal_year' => $fy,
            'rows' => $rows,
            'consolidated' => [
                'revenue_usd' => round($totalRev, 2),
                'expense_usd' => round($totalExp, 2),
                'net_profit_usd' => $totalNet,
                'net_margin_pct' => $totalRev > 0 ? round(($totalNet / $totalRev) * 100, 1) : 0.0,
                'assets_usd' => round(array_sum(array_column($rows, 'assets_usd')), 2),
                'liabilities_usd' => round(array_sum(array_column($rows, 'liabilities_usd')), 2),
                'cash_usd' => round(array_sum(array_column($rows, 'cash_usd')), 2),
            ],
        ];
    }

    private function accountSums(int $tenantId, ?string $from, ?string $to, ?array $branchIds = null): array
    {
        $q = DB::table('journal_lines')
            ->join('journal_batches', 'journal_batches.id', '=', 'journal_lines.batch_id')
            ->where('journal_batches.tenant_id', $tenantId)
            ->where('journal_batches.status', 'posted');

        if ($branchIds !== null) {
            $q->whereIn('journal_batches.branch_id', empty($branchIds) ? [-1] : $branchIds);
        }
        if ($from) {
            $q->where('journal_batches.date', '>=', $from);
        }
        if ($to) {
            $q->where('journal_batches.date', '<=', $to);
        }

        $rows = $q->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id, COALESCE(SUM(journal_lines.debit), 0) as dr, COALESCE(SUM(journal_lines.credit), 0) as cr')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[$r->account_id] = ['dr' => (float) $r->dr, 'cr' => (float) $r->cr];
        }

        return $out;
    }

    private function arApAging(int $tenantId, Carbon $today): array
    {
        $ar = ['current' => 0.0, 'd1_30' => 0.0, 'd31_60' => 0.0, 'd61_90' => 0.0, 'd90_plus' => 0.0];
        $ap = ['current' => 0.0, 'd1_30' => 0.0, 'd31_60' => 0.0, 'd61_90' => 0.0, 'd90_plus' => 0.0];

        if (! Schema::hasTable('trade_documents')) {
            return ['ar_buckets' => $ar, 'ap_buckets' => $ap, 'ar_total' => 0.0, 'ap_total' => 0.0];
        }

        $allocs = Schema::hasTable('trade_allocations')
            ? DB::table('trade_allocations')
                ->where('tenant_id', $tenantId)
                ->groupBy('document_id')
                ->selectRaw('document_id, SUM(amount) as paid')
                ->pluck('paid', 'document_id')
            : collect();

        $docs = DB::table('trade_documents')
            ->where('tenant_id', $tenantId)
            ->whereIn('kind', ['invoice', 'opening_receivable', 'bill', 'receipt', 'opening_payable'])
            ->get(['id', 'kind', 'total', 'due_on']);

        foreach ($docs as $doc) {
            $paid = (float) ($allocs[$doc->id] ?? 0);
            $open = round((float) $doc->total - $paid, 2);
            if ($open <= 0.01) {
                continue;
            }
            $days = $doc->due_on ? max(0, (int) Carbon::parse($doc->due_on)->diffInDays($today, false)) : 0;
            $bucket = $days === 0 ? 'current' : ($days <= 30 ? 'd1_30' : ($days <= 60 ? 'd31_60' : ($days <= 90 ? 'd61_90' : 'd90_plus')));

            if (in_array($doc->kind, ['invoice', 'opening_receivable'], true)) {
                $ar[$bucket] = round($ar[$bucket] + $open, 2);
            } else {
                $ap[$bucket] = round($ap[$bucket] + $open, 2);
            }
        }

        return [
            'ar_buckets' => $ar,
            'ap_buckets' => $ap,
            'ar_total' => round(array_sum($ar), 2),
            'ap_total' => round(array_sum($ap), 2),
        ];
    }
}
