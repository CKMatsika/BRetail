<?php

namespace App\Services\Suite;

use App\Models\AccountMapping;
use App\Models\AccountingSetting;
use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\CrmLead;
use App\Models\LegalAiDraft;
use App\Models\LegalCourtDate;
use App\Models\LegalMatter;
use App\Models\LegalTimeEntry;
use App\Models\LegalTrustReconciliation;
use App\Models\LegalTrustTransaction;
use App\Models\LegalVaultDocument;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\Ai\MistralClient;
use App\Services\Audit;
use App\Services\Tender\DocumentTextExtractor;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class LegalService
{
    public const PRACTICE_AREAS = [
        'litigation' => 'Litigation & Dispute Resolution',
        'conveyancing' => 'Conveyancing & Property Law',
        'corporate' => 'Corporate & Commercial Law',
        'labour' => 'Labour & Employment Law',
        'estates' => 'Deceased Estates & Trusts',
        'family' => 'Family & Matrimonial Law',
        'ip' => 'Intellectual Property & ICT',
        'debt_collection' => 'Debt Recovery & Collections',
    ];

    public const AI_WORKFLOWS = [
        'letter_of_demand' => 'Letter of Demand (Zimbabwe)',
        'contract_draft' => 'Commercial Contract / Agreement Draft',
        'legal_opinion' => 'Formal Legal Opinion (Roman-Dutch / ZW Law)',
        'case_chronology' => 'Case Chronology & Issues Matrix',
        'pleading_outline' => 'Pleadings / Heads of Argument Outline',
        'board_resolution' => 'Company Board / Shareholder Resolution (COBE Act)',
        'custom_research' => 'Custom Legal Research & Analysis',
    ];

    private function permit(User $user, string $permission): void
    {
        abort_unless($user->canDo($permission), 403, 'Insufficient permissions for Legal Practice module.');
    }

    /**
     * Ensure LSZ & ZIMRA Legal Practice General Ledger accounts exist in the tenant's Chart of Accounts.
     *
     * @return array{trust_bank: ChartAccount, trust_creditors: ChartAccount, legal_debtors: ChartAccount, disbursements: ChartAccount, fee_income: ChartAccount, vat_output: ChartAccount, business_bank: ChartAccount}
     */
    private function ensureLegalGlAccounts(int $tenantId): array
    {
        $trustBank = ChartAccount::firstOrCreate(
            ['tenant_id' => $tenantId, 'code' => '1090'],
            ['name' => 'Client Trust Bank Account (LSZ s.13)', 'type' => 'asset', 'report_group' => 'Current assets', 'is_cash' => true, 'active' => true]
        );
        $trustCreditors = ChartAccount::firstOrCreate(
            ['tenant_id' => $tenantId, 'code' => '2090'],
            ['name' => 'Client Trust Creditors Liability (LSZ)', 'type' => 'liability', 'report_group' => 'Current liabilities', 'is_cash' => false, 'active' => true]
        );
        $legalDebtors = ChartAccount::firstOrCreate(
            ['tenant_id' => $tenantId, 'code' => '1150'],
            ['name' => 'Legal Debtors — Client Fee Accounts', 'type' => 'asset', 'report_group' => 'Current assets', 'is_cash' => false, 'active' => true]
        );
        $disbursements = ChartAccount::firstOrCreate(
            ['tenant_id' => $tenantId, 'code' => '1160'],
            ['name' => 'Client Recoverable Disbursements', 'type' => 'asset', 'report_group' => 'Current assets', 'is_cash' => false, 'active' => true]
        );
        $feeIncome = ChartAccount::firstOrCreate(
            ['tenant_id' => $tenantId, 'code' => '4110'],
            ['name' => 'Legal Professional Fee Income', 'type' => 'revenue', 'report_group' => 'Operating revenue', 'is_cash' => false, 'active' => true]
        );

        $vatMapping = AccountMapping::where('tenant_id', $tenantId)->where('role', 'tax_output')->first();
        $vatOutput = $vatMapping
            ? ChartAccount::find($vatMapping->account_id)
            : null;
        if (! $vatOutput) {
            $vatOutput = ChartAccount::firstOrCreate(
                ['tenant_id' => $tenantId, 'code' => '2110'],
                ['name' => 'Output VAT Payable (ZIMRA)', 'type' => 'liability', 'report_group' => 'Current liabilities', 'is_cash' => false, 'active' => true]
            );
        }

        $bankMapping = AccountMapping::where('tenant_id', $tenantId)->whereIn('role', ['bank', 'cash'])->first();
        $businessBank = $bankMapping ? ChartAccount::find($bankMapping->account_id) : null;
        if (! $businessBank) {
            $businessBank = ChartAccount::firstOrCreate(
                ['tenant_id' => $tenantId, 'code' => '1020'],
                ['name' => 'Business Operating Bank Account', 'type' => 'asset', 'report_group' => 'Current assets', 'is_cash' => true, 'active' => true]
            );
        }

        return [
            'trust_bank' => $trustBank,
            'trust_creditors' => $trustCreditors,
            'legal_debtors' => $legalDebtors,
            'disbursements' => $disbursements,
            'fee_income' => $feeIncome,
            'vat_output' => $vatOutput,
            'business_bank' => $businessBank,
        ];
    }

    private function postGlIfLive(User $user, string $sourceType, string $sourceId, string $date, string $reference, string $description, string $cashflow, array $lines): ?string
    {
        $setting = AccountingSetting::where('tenant_id', $user->tenant_id)->first();
        if (! $setting || ! $setting->live_enabled) {
            return null;
        }
        $branchId = $user->branches()->value('branches.id') ?: Branch::where('tenant_id', $user->tenant_id)->value('id');
        if (! $branchId) {
            return null;
        }

        try {
            $batch = app(AccountingLedger::class)->system($user, [
                'book' => 'live',
                'branch_id' => $branchId,
                'date' => $date,
                'reference' => $reference,
                'description' => $description,
                'cashflow' => $cashflow,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'lines' => $lines,
            ]);

            return $batch?->number;
        } catch (\Throwable $e) {
            Log::warning("Legal GL posting skipped ({$sourceType}:{$sourceId}): ".$e->getMessage());

            return null;
        }
    }

    public function practiceDashboard(User $user, ?int $matterId = null): array
    {
        $this->permit($user, 'legal.view');
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';
        $isSuperUser = in_array('*', $user->role?->permissions ?? [], true);
        $matters = LegalMatter::where('tenant_id', $user->tenant_id)
            ->orderByDesc('id')
            ->get()
            ->filter(function ($m) use ($user, $isSuperUser) {
                if (! $m->is_confidential || $isSuperUser) {
                    return true;
                }
                $allowed = is_array($m->ethical_wall_user_ids) ? $m->ethical_wall_user_ids : [];

                return in_array($user->id, array_map('intval', $allowed), true);
            })
            ->values();
        $activeMatterId = $matterId && $matters->contains('id', $matterId) ? $matterId : $matters->first()?->id;

        $allTrustTxs = LegalTrustTransaction::where('tenant_id', $user->tenant_id)->orderBy('id')->get();
        $approvedTrustTxs = $allTrustTxs->where('approval_status', 'approved');
        $pendingTrustTxs = $allTrustTxs->where('approval_status', 'pending_approval')->values();

        $trustByMatter = $approvedTrustTxs
            ->groupBy('matter_id')
            ->map(fn ($txs) => round((float) $txs->last()->running_balance, 2));

        $lastTrustDateByMatter = $approvedTrustTxs
            ->groupBy('matter_id')
            ->map(fn ($txs) => $txs->last()->transaction_date);

        $wipByMatter = LegalTimeEntry::where('tenant_id', $user->tenant_id)
            ->where('billable', true)
            ->where('billed', false)
            ->selectRaw('matter_id, COALESCE(SUM(amount), 0) as total')
            ->groupBy('matter_id')
            ->pluck('total', 'matter_id');

        $enrichedMatters = $matters->map(fn ($m) => [
            ...$m->toArray(),
            'trust_balance' => (float) ($trustByMatter[$m->id] ?? 0),
            'unbilled_wip' => round((float) ($wipByMatter[$m->id] ?? 0), 2),
        ])->values()->all();

        $today = now()->startOfDay();
        $courtDates = LegalCourtDate::where('tenant_id', $user->tenant_id)
            ->orderBy('event_date')
            ->limit(100)
            ->get()
            ->map(function ($d) use ($matters, $today) {
                $evDate = Carbon::parse($d->event_date)->startOfDay();
                $days = (int) $today->diffInDays($evDate, false);
                $urgency = in_array($d->status, ['completed', 'adjourned'], true)
                    ? $d->status
                    : ($days < 0 ? 'overdue' : ($days <= 7 ? 'due_soon' : 'upcoming'));
                $matter = $matters->firstWhere('id', $d->matter_id);

                return [
                    ...$d->toArray(),
                    'matter_number' => $matter?->matter_number,
                    'matter_title' => $matter?->title,
                    'days_remaining' => $days,
                    'urgency' => $urgency,
                ];
            })->values()->all();

        $timeEntries = $activeMatterId
            ? LegalTimeEntry::where('tenant_id', $user->tenant_id)->where('matter_id', $activeMatterId)->orderByDesc('entry_date')->orderByDesc('id')->get()->all()
            : [];

        $trustTransactions = $activeMatterId
            ? LegalTrustTransaction::where('tenant_id', $user->tenant_id)->where('matter_id', $activeMatterId)->orderByDesc('id')->get()->all()
            : [];

        // LSZ Trust GL Reconciliation Check (1090 Trust Bank vs 2090 Trust Creditors vs Sub-Ledger)
        $subLedgerTotal = round((float) $trustByMatter->sum(), 2);
        $liveAccounting = (bool) AccountingSetting::where('tenant_id', $user->tenant_id)->value('live_enabled');
        $glTrustBank = 0.0;
        $glTrustCreditors = 0.0;
        if ($liveAccounting) {
            $trustBankAcc = ChartAccount::where('tenant_id', $user->tenant_id)->where('code', '1090')->first();
            $trustCredAcc = ChartAccount::where('tenant_id', $user->tenant_id)->where('code', '2090')->first();
            $ledger = app(AccountingLedger::class);
            if ($trustBankAcc) {
                $glTrustBank = round((float) $ledger->balance($trustBankAcc->id, 'live'), 2);
            }
            if ($trustCredAcc) {
                // Liability is credit-normal, so invert Dr-Cr
                $glTrustCreditors = round(-(float) $ledger->balance($trustCredAcc->id, 'live'), 2);
            }
        }

        $reconciliations = LegalTrustReconciliation::where('tenant_id', $user->tenant_id)
            ->orderByDesc('reconciliation_month')
            ->limit(12)
            ->get();

        // Partner Supervision & LSZ Compliance Radar
        $dormantTrustMatters = [];
        $bylaw70eOverdue = [];
        $ninetyDaysAgo = now()->subDays(90)->startOfDay();
        foreach ($matters as $m) {
            $bal = (float) ($trustByMatter[$m->id] ?? 0);
            $lastTxDate = $lastTrustDateByMatter[$m->id] ?? null;
            if ($bal > 0 && $lastTxDate && Carbon::parse($lastTxDate)->lt($ninetyDaysAgo)) {
                $dormantTrustMatters[] = [
                    'matter_id' => $m->id,
                    'matter_number' => $m->matter_number,
                    'client_name' => $m->client_name,
                    'balance' => $bal,
                    'last_movement' => $lastTxDate instanceof \DateTimeInterface ? $lastTxDate->format('Y-m-d') : (string) $lastTxDate,
                ];
            }
            if ($lastTxDate && (! $m->last_statement_sent_at || Carbon::parse($m->last_statement_sent_at)->lt(Carbon::parse($lastTxDate)))) {
                $bylaw70eOverdue[] = [
                    'matter_id' => $m->id,
                    'matter_number' => $m->matter_number,
                    'client_name' => $m->client_name,
                    'balance' => $bal,
                ];
            }
        }
        $prevMonth = now()->subMonthNoOverflow()->format('Y-m');
        $prevMonthReconciled = $reconciliations->contains(fn ($r) => $r->reconciliation_month === $prevMonth && $r->is_balanced);

        $matterLookup = $matters->keyBy('id');
        $pendingApprovals = $pendingTrustTxs->map(fn ($t) => [
            ...$t->toArray(),
            'matter_number' => $matterLookup->get($t->matter_id)?->matter_number,
            'client_name' => $matterLookup->get($t->matter_id)?->client_name,
        ])->values()->all();

        return [
            'currency' => $currency,
            'practice_areas' => self::PRACTICE_AREAS,
            'active_matter_id' => $activeMatterId,
            'matters' => $enrichedMatters,
            'court_dates' => $courtDates,
            'time_entries' => $timeEntries,
            'trust_transactions' => $trustTransactions,
            'pending_trust_approvals' => $pendingApprovals,
            'trust_reconciliations' => $reconciliations->all(),
            'trust_reconciliation' => [
                'live_accounting_enabled' => $liveAccounting,
                'sub_ledger_total' => $subLedgerTotal,
                'gl_trust_bank_1090' => $glTrustBank,
                'gl_trust_creditors_2090' => $glTrustCreditors,
                'is_reconciled' => ! $liveAccounting || (abs($glTrustBank - $glTrustCreditors) < 0.01 && abs($glTrustBank - $subLedgerTotal) < 0.01),
            ],
            'partner_radar' => [
                'pending_trust_approvals_count' => count($pendingApprovals),
                'dormant_trust_count' => count($dormantTrustMatters),
                'dormant_trust_matters' => $dormantTrustMatters,
                'bylaw_70e_overdue_count' => count($bylaw70eOverdue),
                'bylaw_70e_overdue' => $bylaw70eOverdue,
                'prev_month' => $prevMonth,
                'prev_month_reconciled' => $prevMonthReconciled,
            ],
            'summary' => [
                'active_matters' => $matters->whereIn('status', ['open', 'active'])->count(),
                'total_trust_held' => $subLedgerTotal,
                'total_unbilled_wip' => round((float) $wipByMatter->sum(), 2),
                'urgent_court_dates' => collect($courtDates)->whereIn('urgency', ['overdue', 'due_soon'])->count(),
            ],
        ];
    }

    public function aiDashboard(User $user, ?int $matterId = null): array
    {
        $this->permit($user, 'legal.view');
        $matters = LegalMatter::where('tenant_id', $user->tenant_id)->orderByDesc('id')->get(['id', 'matter_number', 'title', 'practice_area', 'client_name', 'opposing_party', 'status']);
        $activeMatterId = $matterId && $matters->contains('id', $matterId) ? $matterId : $matters->first()?->id;

        $vaultDocs = LegalVaultDocument::where('tenant_id', $user->tenant_id)
            ->when($activeMatterId, fn ($q) => $q->where('matter_id', $activeMatterId))
            ->orderByDesc('id')
            ->get();

        $drafts = LegalAiDraft::where('tenant_id', $user->tenant_id)
            ->when($activeMatterId, fn ($q) => $q->where('matter_id', $activeMatterId))
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return [
            'active_matter_id' => $activeMatterId,
            'matters' => $matters->all(),
            'workflows' => self::AI_WORKFLOWS,
            'vault_documents' => $vaultDocs->all(),
            'ai_drafts' => $drafts->all(),
            'ai_configured' => app(MistralClient::class)->isConfigured(),
        ];
    }

    public function conflictCheck(User $user, string $query): array
    {
        $this->permit($user, 'legal.view');
        $q = strtolower(trim($query));
        if ($q === '') {
            return ['query' => '', 'has_conflict' => false, 'matches' => []];
        }

        $matches = [];
        $matters = LegalMatter::where('tenant_id', $user->tenant_id)->get();
        foreach ($matters as $m) {
            $hitRole = null;
            if (str_contains(strtolower((string) $m->client_name), $q)) {
                $hitRole = 'Existing Client';
            } elseif ($m->opposing_party && str_contains(strtolower((string) $m->opposing_party), $q)) {
                $hitRole = 'Opposing Party (HIGH CONFLICT RISK)';
            } elseif (str_contains(strtolower((string) $m->title), $q)) {
                $hitRole = 'Matter Title Reference';
            }
            if ($hitRole) {
                $matches[] = [
                    'source' => 'legal_matter',
                    'matter_number' => $m->matter_number,
                    'title' => $m->title,
                    'matched_role' => $hitRole,
                    'client_name' => $m->client_name,
                    'opposing_party' => $m->opposing_party,
                    'status' => $m->status,
                ];
            }
        }

        $leads = CrmLead::where('tenant_id', $user->tenant_id)
            ->whereRaw('LOWER(company_name) LIKE ?', ["%{$q}%"])
            ->limit(10)
            ->get();
        foreach ($leads as $lead) {
            $matches[] = [
                'source' => 'crm_lead',
                'matter_number' => 'CRM-'.$lead->id,
                'title' => $lead->company_name,
                'matched_role' => 'CRM Prospect / Client',
                'client_name' => $lead->company_name,
                'opposing_party' => null,
                'status' => $lead->stage ?? 'lead',
            ];
        }

        return ['query' => $query, 'has_conflict' => count($matches) > 0, 'matches' => $matches];
    }

    // ---- MATTERS FULL CRUD ----
    public function storeMatter(User $user, array $data): LegalMatter
    {
        $this->permit($user, 'legal.manage');
        $seq = LegalMatter::where('tenant_id', $user->tenant_id)->count() + 1;
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';

        $matter = LegalMatter::create([
            'tenant_id' => $user->tenant_id,
            'matter_number' => $data['matter_number'] ?? sprintf('MAT-%s-%03d', now()->format('Y'), $seq),
            'title' => $data['title'],
            'practice_area' => $data['practice_area'] ?? 'corporate',
            'client_name' => $data['client_name'],
            'opposing_party' => $data['opposing_party'] ?? null,
            'opposing_counsel' => $data['opposing_counsel'] ?? null,
            'court_forum' => $data['court_forum'] ?? null,
            'case_reference' => $data['case_reference'] ?? null,
            'lead_attorney' => $data['lead_attorney'] ?? $user->name,
            'billing_type' => $data['billing_type'] ?? 'hourly',
            'hourly_rate' => (float) ($data['hourly_rate'] ?? 150.00),
            'currency' => $currency,
            'status' => $data['status'] ?? 'active',
            'opened_on' => $data['opened_on'] ?? now()->toDateString(),
            'conflict_checked_at' => now(),
            'is_confidential' => (bool) ($data['is_confidential'] ?? false),
            'ethical_wall_user_ids' => $data['ethical_wall_user_ids'] ?? ($data['is_confidential'] ?? false ? [$user->id] : null),
            'notes' => $data['notes'] ?? null,
        ]);

        Audit::record('legal.matter_opened', (string) $matter->id, ['matter_number' => $matter->matter_number, 'client' => $matter->client_name]);

        return $matter;
    }

    public function updateMatter(User $user, int $id, array $data): LegalMatter
    {
        $this->permit($user, 'legal.manage');
        $matter = LegalMatter::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $matter->fill(collect($data)->only([
            'title', 'practice_area', 'client_name', 'opposing_party', 'opposing_counsel',
            'court_forum', 'case_reference', 'lead_attorney', 'billing_type', 'hourly_rate', 'status', 'notes',
            'is_confidential', 'ethical_wall_user_ids',
        ])->all());
        $matter->save();
        Audit::record('legal.matter_updated', (string) $matter->id, ['status' => $matter->status]);

        return $matter->fresh();
    }

    public function deleteMatter(User $user, int $id): void
    {
        $this->permit($user, 'legal.manage');
        $matter = LegalMatter::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $latestTrust = LegalTrustTransaction::where('tenant_id', $user->tenant_id)->where('matter_id', $matter->id)->orderByDesc('id')->first();
        if ($latestTrust && (float) $latestTrust->running_balance > 0) {
            throw ValidationException::withMessages(['matter' => 'LSZ Audit Rule: Cannot delete a matter while client trust funds remain held. Disburse or refund trust balance first.']);
        }
        LegalCourtDate::where('tenant_id', $user->tenant_id)->where('matter_id', $matter->id)->delete();
        LegalTimeEntry::where('tenant_id', $user->tenant_id)->where('matter_id', $matter->id)->delete();
        LegalVaultDocument::where('tenant_id', $user->tenant_id)->where('matter_id', $matter->id)->delete();
        LegalAiDraft::where('tenant_id', $user->tenant_id)->where('matter_id', $matter->id)->delete();
        $matter->delete();
        Audit::record('legal.matter_deleted', (string) $id);
    }

    // ---- COURT DIARY FULL CRUD ----
    public function storeCourtDate(User $user, array $data): LegalCourtDate
    {
        $this->permit($user, 'legal.manage');

        return LegalCourtDate::create([
            'tenant_id' => $user->tenant_id,
            'matter_id' => $data['matter_id'],
            'event_type' => $data['event_type'] ?? 'court_hearing',
            'title' => $data['title'],
            'court_or_forum' => $data['court_or_forum'] ?? null,
            'event_date' => $data['event_date'],
            'event_time' => $data['event_time'] ?? null,
            'assigned_to' => $data['assigned_to'] ?? $user->name,
            'status' => 'scheduled',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function updateCourtDate(User $user, int $id, array $data): LegalCourtDate
    {
        $this->permit($user, 'legal.manage');
        $row = LegalCourtDate::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $row->fill(collect($data)->only(['event_type', 'title', 'court_or_forum', 'event_date', 'event_time', 'assigned_to', 'status', 'notes'])->all());
        $row->save();

        return $row->fresh();
    }

    public function deleteCourtDate(User $user, int $id): void
    {
        $this->permit($user, 'legal.manage');
        LegalCourtDate::where('tenant_id', $user->tenant_id)->findOrFail($id)->delete();
    }

    // ---- TIME & DISBURSEMENTS FULL CRUD + BILL TO ACCOUNTING GL (ZIMRA 15.5% VAT) ----
    public function storeTimeEntry(User $user, array $data): LegalTimeEntry
    {
        $this->permit($user, 'legal.manage');
        $matter = LegalMatter::where('tenant_id', $user->tenant_id)->findOrFail($data['matter_id']);
        $type = $data['entry_type'] ?? 'time';
        $hours = (float) ($data['hours'] ?? 0);
        $rate = isset($data['rate']) && $data['rate'] !== '' ? (float) $data['rate'] : (float) $matter->hourly_rate;
        $amount = $type === 'time' ? round($hours * $rate, 2) : round((float) ($data['amount'] ?? 0), 2);

        return LegalTimeEntry::create([
            'tenant_id' => $user->tenant_id,
            'matter_id' => $matter->id,
            'entry_type' => $type,
            'entry_date' => $data['entry_date'] ?? now()->toDateString(),
            'attorney_name' => $data['attorney_name'] ?? $user->name,
            'description' => $data['description'],
            'hours' => $hours,
            'rate' => $rate,
            'amount' => $amount,
            'billable' => array_key_exists('billable', $data) ? (bool) $data['billable'] : true,
            'billed' => false,
            'reference' => $data['reference'] ?? null,
        ]);
    }

    public function updateTimeEntry(User $user, int $id, array $data): LegalTimeEntry
    {
        $this->permit($user, 'legal.manage');
        $entry = LegalTimeEntry::where('tenant_id', $user->tenant_id)->findOrFail($id);
        if ($entry->billed) {
            throw ValidationException::withMessages(['entry' => 'Already-billed entries cannot be edited.']);
        }
        $type = $data['entry_type'] ?? $entry->entry_type;
        $hours = array_key_exists('hours', $data) ? (float) $data['hours'] : (float) $entry->hours;
        $rate = array_key_exists('rate', $data) && $data['rate'] !== '' ? (float) $data['rate'] : (float) $entry->rate;
        $amount = $type === 'time'
            ? round($hours * $rate, 2)
            : round((float) ($data['amount'] ?? $entry->amount), 2);

        $entry->update([
            'entry_type' => $type,
            'entry_date' => $data['entry_date'] ?? $entry->entry_date,
            'description' => $data['description'] ?? $entry->description,
            'hours' => $hours,
            'rate' => $rate,
            'amount' => $amount,
        ]);

        return $entry->fresh();
    }

    public function deleteTimeEntry(User $user, int $id): void
    {
        $this->permit($user, 'legal.manage');
        $entry = LegalTimeEntry::where('tenant_id', $user->tenant_id)->findOrFail($id);
        if ($entry->billed) {
            throw ValidationException::withMessages(['entry' => 'Already-billed entries cannot be deleted.']);
        }
        $entry->delete();
    }

    /**
     * Bill all unbilled WIP & Disbursements on a Matter and post the full ZIMRA-compliant double-entry journal to Accounting GL.
     * - Professional Fees attract 15.5% ZIMRA Output VAT.
     * - Disbursements are zero-VAT pass-through recoveries.
     */
    public function billMatterWip(User $user, int $matterId, float $vatRate = 15.5): array
    {
        $this->permit($user, 'legal.manage');

        return DB::transaction(function () use ($user, $matterId, $vatRate) {
            $matter = LegalMatter::where('tenant_id', $user->tenant_id)->lockForUpdate()->findOrFail($matterId);
            $unbilled = LegalTimeEntry::where('tenant_id', $user->tenant_id)
                ->where('matter_id', $matter->id)
                ->where('billable', true)
                ->where('billed', false)
                ->get();

            if ($unbilled->isEmpty()) {
                throw ValidationException::withMessages(['billing' => 'No unbilled billable time or disbursements to invoice for this matter.']);
            }

            $feesNet = round((float) $unbilled->whereIn('entry_type', ['time', 'fixed_tariff'])->sum('amount'), 2);
            $disbursements = round((float) $unbilled->where('entry_type', 'disbursement')->sum('amount'), 2);
            $vatAmount = round($feesNet * ($vatRate / 100), 2);
            $grossTotal = round($feesNet + $vatAmount + $disbursements, 2);
            $feeNoteRef = 'FN-'.$matter->matter_number.'-'.now()->format('ymdHis');

            $gl = $this->ensureLegalGlAccounts($user->tenant_id);
            $lines = [
                ['account_id' => $gl['legal_debtors']->id, 'debit' => number_format($grossTotal, 4, '.', ''), 'credit' => '0.0000', 'description' => "Fee Note {$feeNoteRef} — {$matter->client_name}"],
            ];
            if ($feesNet > 0) {
                $lines[] = ['account_id' => $gl['fee_income']->id, 'debit' => '0.0000', 'credit' => number_format($feesNet, 4, '.', ''), 'description' => "Professional Legal Fees — {$matter->matter_number}"];
            }
            if ($vatAmount > 0) {
                $lines[] = ['account_id' => $gl['vat_output']->id, 'debit' => '0.0000', 'credit' => number_format($vatAmount, 4, '.', ''), 'description' => "ZIMRA Output VAT ({$vatRate}%) — {$feeNoteRef}"];
            }
            if ($disbursements > 0) {
                $lines[] = ['account_id' => $gl['disbursements']->id, 'debit' => '0.0000', 'credit' => number_format($disbursements, 4, '.', ''), 'description' => "Recoverable Disbursements — {$matter->matter_number}"];
            }

            $journalNo = $this->postGlIfLive(
                $user,
                'legal_fee_note',
                $feeNoteRef,
                now()->toDateString(),
                $feeNoteRef,
                "Legal Fee Note {$feeNoteRef} ({$matter->matter_number} · {$matter->client_name})",
                'operating',
                $lines
            );

            LegalTimeEntry::whereIn('id', $unbilled->pluck('id'))->update([
                'billed' => true,
                'reference' => $feeNoteRef,
            ]);

            Audit::record('legal.fee_note_billed', $feeNoteRef, [
                'matter_id' => $matter->id,
                'fees_net' => $feesNet,
                'vat' => $vatAmount,
                'disbursements' => $disbursements,
                'total' => $grossTotal,
                'journal' => $journalNo,
            ]);

            return [
                'fee_note_ref' => $feeNoteRef,
                'fees_net' => $feesNet,
                'vat_amount' => $vatAmount,
                'disbursements' => $disbursements,
                'total_billed' => $grossTotal,
                'journal_number' => $journalNo,
            ];
        });
    }

    /**
     * Record a strictly segregated Client Trust Account transaction with LSZ Zero-Overdraft Guard
     * AND automatic double-entry General Ledger posting (1090 Trust Bank / 2090 Trust Creditors / Business Bank).
     */
    public function recordTrustTransaction(User $user, array $data): LegalTrustTransaction
    {
        $this->permit($user, 'legal.manage');

        return DB::transaction(function () use ($user, $data) {
            $matter = LegalMatter::where('tenant_id', $user->tenant_id)->lockForUpdate()->findOrFail($data['matter_id']);
            $latest = LegalTrustTransaction::where('tenant_id', $user->tenant_id)
                ->where('matter_id', $matter->id)
                ->where('approval_status', 'approved')
                ->orderByDesc('id')
                ->first();
            $currentBalance = $latest ? (float) $latest->running_balance : 0.0;

            // Include pending outgoing trust requests so funds cannot be double-committed
            $pendingOutgoing = (float) LegalTrustTransaction::where('tenant_id', $user->tenant_id)
                ->where('matter_id', $matter->id)
                ->where('approval_status', 'pending_approval')
                ->whereIn('transaction_type', ['disbursement', 'fee_transfer', 'refund'])
                ->sum('amount');

            $type = $data['transaction_type'];
            $amount = round((float) $data['amount'], 2);
            $isCredit = $type === 'deposit';

            if (! $isCredit && ($currentBalance - $pendingOutgoing - $amount) < -0.001) {
                throw ValidationException::withMessages([
                    'amount' => sprintf(
                        'LSZ Trust Account Guard: Insufficient cleared client trust balance (%s %s available after pending approvals; cannot disburse %s %s).',
                        $matter->currency,
                        number_format(max(0, $currentBalance - $pendingOutgoing), 2),
                        $matter->currency,
                        number_format($amount, 2)
                    ),
                ]);
            }

            // Dual-signatory (Maker-Checker) approval applies automatically to outgoing payouts in multi-user firms (or when explicitly requested)
            $activeUserCount = User::where('tenant_id', $user->tenant_id)->where('active', true)->count();
            $needsDualApproval = ! $isCredit && (
                array_key_exists('require_dual_approval', $data)
                    ? (bool) $data['require_dual_approval']
                    : $activeUserCount > 1
            );

            $nextBalance = $needsDualApproval
                ? $currentBalance
                : ($isCredit ? round($currentBalance + $amount, 2) : round($currentBalance - $amount, 2));

            $tx = LegalTrustTransaction::create([
                'tenant_id' => $user->tenant_id,
                'matter_id' => $matter->id,
                'transaction_type' => $type,
                'transaction_date' => $data['transaction_date'] ?? now()->toDateString(),
                'reference' => $data['reference'] ?? null,
                'payee_or_payer' => $data['payee_or_payer'],
                'description' => $data['description'],
                'amount' => $amount,
                'currency' => $matter->currency,
                'running_balance' => $nextBalance,
                'approval_status' => $needsDualApproval ? 'pending_approval' : 'approved',
                'approved_by' => $needsDualApproval ? null : $user->id,
                'approved_at' => $needsDualApproval ? null : now(),
                'recorded_by' => $user->id,
            ]);

            if ($needsDualApproval) {
                Audit::record('legal.trust_pending_dual_approval', (string) $tx->id, [
                    'matter_id' => $matter->id,
                    'type' => $type,
                    'amount' => $amount,
                ]);

                return $tx->fresh();
            }

            return $this->finalizeAndPostTrustTransaction($user, $matter, $tx);
        });
    }

    /**
     * Second-Signatory Partner Approval for outgoing LSZ Trust Disbursements / Fee Transfers.
     */
    public function approveTrustTransaction(User $approver, int $txId): LegalTrustTransaction
    {
        $this->permit($approver, 'legal.manage');

        return DB::transaction(function () use ($approver, $txId) {
            $tx = LegalTrustTransaction::where('tenant_id', $approver->tenant_id)->lockForUpdate()->findOrFail($txId);
            if ($tx->approval_status !== 'pending_approval') {
                throw ValidationException::withMessages(['trust' => 'This trust transaction is not awaiting approval.']);
            }
            if ((int) $tx->recorded_by === (int) $approver->id) {
                throw ValidationException::withMessages(['trust' => 'LSZ Dual-Signatory Rule: The maker who initiated this trust payout cannot be the same person who approves it. A second signatory/partner must approve.']);
            }

            $matter = LegalMatter::where('tenant_id', $approver->tenant_id)->lockForUpdate()->findOrFail($tx->matter_id);
            $latest = LegalTrustTransaction::where('tenant_id', $approver->tenant_id)
                ->where('matter_id', $matter->id)
                ->where('approval_status', 'approved')
                ->orderByDesc('id')
                ->first();
            $currentBalance = $latest ? (float) $latest->running_balance : 0.0;
            $nextBalance = round($currentBalance - (float) $tx->amount, 2);

            if ($nextBalance < 0) {
                throw ValidationException::withMessages(['amount' => 'LSZ Trust Account Guard: Cleared balance is no longer sufficient to approve this disbursement.']);
            }

            $tx->update([
                'running_balance' => $nextBalance,
                'approval_status' => 'approved',
                'approved_by' => $approver->id,
                'approved_at' => now(),
            ]);

            return $this->finalizeAndPostTrustTransaction($approver, $matter, $tx->fresh());
        });
    }

    public function rejectTrustTransaction(User $approver, int $txId, string $reason): LegalTrustTransaction
    {
        $this->permit($approver, 'legal.manage');
        $tx = LegalTrustTransaction::where('tenant_id', $approver->tenant_id)->findOrFail($txId);
        if ($tx->approval_status !== 'pending_approval') {
            throw ValidationException::withMessages(['trust' => 'Only pending trust payouts can be rejected.']);
        }
        $tx->update([
            'approval_status' => 'rejected',
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'rejection_reason' => $reason,
        ]);
        Audit::record('legal.trust_rejected', (string) $tx->id, ['reason' => $reason]);

        return $tx->fresh();
    }

    private function finalizeAndPostTrustTransaction(User $user, LegalMatter $matter, LegalTrustTransaction $tx): LegalTrustTransaction
    {
        $gl = $this->ensureLegalGlAccounts($user->tenant_id);
        $amtStr = number_format((float) $tx->amount, 4, '.', '');
        $ref = $tx->reference ?: ('LSZ-TR-'.$tx->id);
        $type = $tx->transaction_type;

        if ($type === 'deposit') {
            $lines = [
                ['account_id' => $gl['trust_bank']->id, 'debit' => $amtStr, 'credit' => '0.0000', 'description' => "LSZ Trust Deposit — {$matter->matter_number} ({$tx->payee_or_payer})"],
                ['account_id' => $gl['trust_creditors']->id, 'debit' => '0.0000', 'credit' => $amtStr, 'description' => "Client Trust Liability — {$matter->matter_number}"],
            ];
        } elseif ($type === 'fee_transfer') {
            $lines = [
                ['account_id' => $gl['trust_creditors']->id, 'debit' => $amtStr, 'credit' => '0.0000', 'description' => "LSZ Trust Fee Transfer — {$matter->matter_number}"],
                ['account_id' => $gl['trust_bank']->id, 'debit' => '0.0000', 'credit' => $amtStr, 'description' => "Trust Bank Transfer to Business — {$matter->matter_number}"],
                ['account_id' => $gl['business_bank']->id, 'debit' => $amtStr, 'credit' => '0.0000', 'description' => "Fees Received from LSZ Trust — {$matter->matter_number}"],
                ['account_id' => $gl['legal_debtors']->id, 'debit' => '0.0000', 'credit' => $amtStr, 'description' => "Client Fee Account Settled — {$matter->client_name}"],
            ];
        } else {
            $lines = [
                ['account_id' => $gl['trust_creditors']->id, 'debit' => $amtStr, 'credit' => '0.0000', 'description' => "LSZ Trust {$type} — {$matter->matter_number} ({$tx->payee_or_payer})"],
                ['account_id' => $gl['trust_bank']->id, 'debit' => '0.0000', 'credit' => $amtStr, 'description' => "Trust Bank Payment — {$tx->description}"],
            ];
        }

        $journalNo = $this->postGlIfLive(
            $user,
            'legal_trust_tx',
            (string) $tx->id,
            $tx->transaction_date instanceof \DateTimeInterface ? $tx->transaction_date->format('Y-m-d') : (string) $tx->transaction_date,
            $ref,
            "LSZ Trust ({$type}) — {$matter->matter_number}: {$tx->description}",
            'operating',
            $lines
        );

        if ($journalNo && ! $tx->reference) {
            $tx->update(['reference' => $journalNo]);
        }

        Audit::record('legal.trust_transaction', (string) $tx->id, [
            'matter_id' => $matter->id,
            'type' => $type,
            'amount' => $tx->amount,
            'balance' => $tx->running_balance,
            'journal' => $journalNo,
        ]);

        return $tx->fresh();
    }

    /**
     * Save & certify a Monthly 3-Way Trust Reconciliation (LSZ Section 81 / By-Law 71C):
     * Adjusted Trust Bank Statement === Trust Cashbook GL (1090) === Sum of Individual Client Matter Ledgers.
     */
    public function saveTrustReconciliation(User $user, array $data): LegalTrustReconciliation
    {
        $this->permit($user, 'legal.manage');
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';

        $approvedTxs = LegalTrustTransaction::where('tenant_id', $user->tenant_id)
            ->where('approval_status', 'approved')
            ->orderBy('id')
            ->get();
        $matterBalances = $approvedTxs->groupBy('matter_id')->map(fn ($g) => round((float) $g->last()->running_balance, 2));
        $subLedgerTotal = round((float) $matterBalances->sum(), 2);
        $zeroNegative = $matterBalances->every(fn ($b) => $b >= 0);

        $liveAccounting = (bool) AccountingSetting::where('tenant_id', $user->tenant_id)->value('live_enabled');
        $cashbookBalance = $subLedgerTotal;
        if ($liveAccounting) {
            $trustBankAcc = ChartAccount::where('tenant_id', $user->tenant_id)->where('code', '1090')->first();
            if ($trustBankAcc) {
                $cashbookBalance = round((float) app(AccountingLedger::class)->balance($trustBankAcc->id, 'live'), 2);
            }
        }

        $bankStmt = round((float) $data['bank_statement_balance'], 2);
        $inTransit = round((float) ($data['deposits_in_transit'] ?? 0), 2);
        $unpresented = round((float) ($data['unpresented_payments'] ?? 0), 2);
        $adjustedBank = round($bankStmt + $inTransit - $unpresented, 2);

        $varBankCash = round($adjustedBank - $cashbookBalance, 2);
        $varCashClients = round($cashbookBalance - $subLedgerTotal, 2);
        $isBalanced = abs($varBankCash) < 0.01 && abs($varCashClients) < 0.01 && $zeroNegative;

        $recon = LegalTrustReconciliation::updateOrCreate(
            ['tenant_id' => $user->tenant_id, 'reconciliation_month' => $data['reconciliation_month']],
            [
                'statement_date' => $data['statement_date'] ?? now()->toDateString(),
                'currency' => $currency,
                'bank_statement_balance' => $bankStmt,
                'deposits_in_transit' => $inTransit,
                'unpresented_payments' => $unpresented,
                'adjusted_bank_balance' => $adjustedBank,
                'trust_cashbook_balance' => $cashbookBalance,
                'client_subledger_total' => $subLedgerTotal,
                'variance_bank_vs_cashbook' => $varBankCash,
                'variance_cashbook_vs_clients' => $varCashClients,
                'is_balanced' => $isBalanced,
                'zero_negative_ledgers' => $zeroNegative,
                'status' => $isBalanced ? 'certified' : 'draft',
                'prepared_by' => $user->id,
                'certified_by' => $isBalanced ? $user->id : null,
                'certified_at' => $isBalanced ? now() : null,
                'notes' => $data['notes'] ?? null,
            ]
        );

        Audit::record('legal.trust_3way_reconciled', $recon->reconciliation_month, [
            'is_balanced' => $isBalanced,
            'adjusted_bank' => $adjustedBank,
            'sub_ledger' => $subLedgerTotal,
        ]);

        return $recon->fresh();
    }

    /**
     * Record By-Law 70E Client Trust Statement Delivery.
     */
    public function markStatementDelivered(User $user, int $matterId): LegalMatter
    {
        $this->permit($user, 'legal.manage');
        $matter = LegalMatter::where('tenant_id', $user->tenant_id)->findOrFail($matterId);
        $matter->update(['last_statement_sent_at' => now()]);
        Audit::record('legal.bylaw_70e_statement_delivered', (string) $matter->id, ['matter_number' => $matter->matter_number]);

        return $matter->fresh();
    }

    /**
     * Built-in Zimbabwe LSZ General Tariff & Conveyancing Fee Calculator (S.I. 104 of 2024 aligned).
     */
    public function calculateLszTariff(array $data): array
    {
        $tariffType = $data['tariff_type'] ?? 'conveyancing_transfer';
        $propertyValue = max(0, (float) ($data['property_value'] ?? 0));
        $hours = max(0, (float) ($data['hours'] ?? 0));
        $vatRate = isset($data['vat_rate']) ? (float) $data['vat_rate'] : 15.5;

        $professionalFee = 0.0;
        $disbursements = 0.0;
        $breakdown = [];

        if ($tariffType === 'conveyancing_transfer') {
            // Sliding scale (S.I. 104 of 2024 aligned): 4% up to $50k, 3% ($50k-$250k), 2% ($250k-$500k), 1.5% above $500k
            $t1 = min($propertyValue, 50000);
            $t2 = min(max(0, $propertyValue - 50000), 200000);
            $t3 = min(max(0, $propertyValue - 250000), 250000);
            $t4 = max(0, $propertyValue - 500000);
            $professionalFee = max(500.0, round(($t1 * 0.04) + ($t2 * 0.03) + ($t3 * 0.02) + ($t4 * 0.015), 2));
            // Estimated Zimbabwe Deeds Office Stamp Duty (sliding scale ~1% to 4% simplified estimate)
            $stampDuty = round(($t1 * 0.01) + (min(max(0, $propertyValue - 50000), 100000) * 0.02) + (max(0, $propertyValue - 150000) * 0.04), 2);
            $deedsSearch = 50.00;
            $disbursements = round($stampDuty + $deedsSearch, 2);
            $breakdown = [
                ['label' => 'Conveyancing Transfer Fee (LSZ S.I. 104/2024 Scale)', 'amount' => $professionalFee, 'taxable' => true],
                ['label' => 'Estimated ZIMRA / Deeds Stamp Duty (Disbursement · 0% VAT)', 'amount' => $stampDuty, 'taxable' => false],
                ['label' => 'Deeds Office Lodgement & Search Fees (0% VAT)', 'amount' => $deedsSearch, 'taxable' => false],
            ];
        } elseif ($tariffType === 'mortgage_bond') {
            $professionalFee = max(400.0, round($propertyValue * 0.02, 2));
            $stampDuty = round($propertyValue * 0.004, 2);
            $disbursements = round($stampDuty + 40.0, 2);
            $breakdown = [
                ['label' => 'Mortgage Bond Registration Fee (LSZ Scale 2%)', 'amount' => $professionalFee, 'taxable' => true],
                ['label' => 'Bond Stamp Duty & Deeds Fee (0% VAT)', 'amount' => $disbursements, 'taxable' => false],
            ];
        } else {
            // LSZ General Tariff Hourly Practitioner Bands
            $rates = [
                'senior_partner' => ['label' => 'Senior Partner (15+ yrs)', 'rate' => 300.00],
                'partner' => ['label' => 'Partner (7–14 yrs)', 'rate' => 220.00],
                'associate' => ['label' => 'Professional Assistant / Associate', 'rate' => 150.00],
                'articled_clerk' => ['label' => 'Articled Clerk / Candidate Attorney', 'rate' => 80.00],
            ];
            $tier = $rates[$data['practitioner_tier'] ?? 'partner'] ?? $rates['partner'];
            $professionalFee = round($hours * $tier['rate'], 2);
            $breakdown = [
                ['label' => "{$tier['label']} ({$hours} hrs @ {$tier['rate']}/hr)", 'amount' => $professionalFee, 'taxable' => true],
            ];
        }

        $vat = round($professionalFee * ($vatRate / 100), 2);
        $total = round($professionalFee + $vat + $disbursements, 2);

        return [
            'tariff_type' => $tariffType,
            'professional_fee' => $professionalFee,
            'vat_rate' => $vatRate,
            'vat_amount' => $vat,
            'disbursements' => $disbursements,
            'total_estimate' => $total,
            'breakdown' => $breakdown,
        ];
    }

    // ---- BETTERLINK LEGAL AI VAULT & DRAFTING ----
    public function uploadVaultDocument(User $user, array $data, ?UploadedFile $file = null): LegalVaultDocument
    {
        $this->permit($user, 'legal.manage');
        $matter = LegalMatter::where('tenant_id', $user->tenant_id)->findOrFail($data['matter_id']);

        $fileName = null;
        $filePath = null;
        $mimeType = null;
        $extractedText = trim((string) ($data['pasted_text'] ?? ''));

        if ($file) {
            $fileName = $file->getClientOriginalName();
            $mimeType = $file->getClientMimeType();
            $filePath = $file->store("legal_vault/tenant_{$user->tenant_id}", 'local');
            $absPath = Storage::disk('local')->path($filePath);

            try {
                $ext = app(DocumentTextExtractor::class)->extract($absPath, $mimeType, $fileName);
                $text = is_array($ext) ? (string) ($ext['text'] ?? '') : (string) $ext;
                if (trim($text) !== '') {
                    $extractedText = trim($text);
                }
            } catch (\Throwable) {
                // Fallback to Mistral OCR below
            }

            $mistral = app(MistralClient::class);
            if (strlen($extractedText) < 100 && $mistral->isConfigured() && file_exists($absPath) && filesize($absPath) <= 10 * 1024 * 1024) {
                $ocr = $mistral->extractDocumentOcr(base64_encode(file_get_contents($absPath)), $mimeType ?: 'application/pdf', 45);
                if ($ocr) {
                    $extractedText = trim($ocr);
                }
            }
        }

        return LegalVaultDocument::create([
            'tenant_id' => $user->tenant_id,
            'matter_id' => $matter->id,
            'title' => $data['title'] ?: ($fileName ?: 'Legal Document'),
            'document_type' => $data['document_type'] ?? 'contract',
            'file_name' => $fileName,
            'file_path' => $filePath,
            'mime_type' => $mimeType,
            'extracted_text' => mb_substr($extractedText, 0, 60000),
            'uploaded_by' => $user->id,
        ]);
    }

    public function deleteVaultDocument(User $user, int $id): void
    {
        $this->permit($user, 'legal.manage');
        $doc = LegalVaultDocument::where('tenant_id', $user->tenant_id)->findOrFail($id);
        if ($doc->file_path && Storage::disk('local')->exists($doc->file_path)) {
            Storage::disk('local')->delete($doc->file_path);
        }
        $doc->delete();
    }

    /**
     * AI Contract & Legal Document Risk Review grounded in Zimbabwean Law.
     */
    public function reviewVaultDocument(User $user, int $docId): LegalVaultDocument
    {
        $this->permit($user, 'legal.manage');
        $doc = LegalVaultDocument::where('tenant_id', $user->tenant_id)->findOrFail($docId);
        $matter = LegalMatter::where('tenant_id', $user->tenant_id)->find($doc->matter_id);
        $mistral = app(MistralClient::class);

        $snippet = mb_substr((string) $doc->extracted_text, 0, 28000);
        $review = null;

        if ($mistral->isConfigured() && trim($snippet) !== '') {
            $prompt = <<<PROMPT
You are a Senior Partner & Zimbabwean Legal Counsel inside Betterlink Legal AI.
Perform a thorough contract and legal document risk review under Zimbabwean law (Roman-Dutch common law, Zimbabwe Statutes, Exchange Control/SI rules, Arbitration Act, COBE Act, Labour Act as applicable).

Matter: {$matter?->title} ({$matter?->practice_area}) · Client: {$matter?->client_name} · Opposing: {$matter?->opposing_party}
Document Title: {$doc->title} ({$doc->document_type})

DOCUMENT TEXT:
{$snippet}

Return ONLY valid JSON with these exact keys:
{
  "risk_level": "low | medium | high",
  "summary": "Concise 2-3 sentence executive summary of the document",
  "parties": ["Party A", "Party B"],
  "governing_law": "Identified governing law / jurisdiction or 'Not specified'",
  "key_dates": ["Important date or deadline 1", "Important date 2"],
  "red_flags": [{"clause": "Clause title", "issue": "Why it is risky for our client", "severity": "high | medium"}],
  "missing_clauses": ["Missing protection 1", "Missing protection 2"],
  "suggested_redlines": [{"clause": "Clause name", "proposed_wording": "Cleaner protective wording"}],
  "zimbabwe_law_notes": "Specific Zimbabwean statutory/enforceability notes (e.g. currency, stamp duty, LSZ, High Court jurisdiction)"
}
PROMPT;
            $review = $mistral->chatJson($prompt, null, [], 55);
        }

        if (! is_array($review) || empty($review['summary'])) {
            $review = [
                'risk_level' => 'medium',
                'summary' => "Document '{$doc->title}' indexed in Matter Vault (".strlen($snippet).' chars extracted). Review key obligations, termination clauses, and Zimbabwean jurisdiction provisions before signature.',
                'parties' => array_values(array_filter([$matter?->client_name, $matter?->opposing_party])),
                'governing_law' => 'Verify Zimbabwe Governing Law & Jurisdiction',
                'key_dates' => ['Confirm commencement, renewal, and notice deadlines'],
                'red_flags' => [['clause' => 'Manual Verification Required', 'issue' => 'Ensure MISTRAL_API_KEY is configured and document text is readable for deep clause analysis.', 'severity' => 'medium']],
                'missing_clauses' => ['Dispute resolution / Arbitration clause', 'Multi-currency payment & exchange rate clause (SI 185/2020)'],
                'suggested_redlines' => [],
                'zimbabwe_law_notes' => 'Verify compliance with Zimbabwean Roman-Dutch law and applicable statutory requirements.',
            ];
        }

        $doc->update(['ai_review' => $review, 'reviewed_at' => now()]);
        Audit::record('legal.ai_document_reviewed', (string) $doc->id, ['risk_level' => $review['risk_level'] ?? 'medium']);

        return $doc->fresh();
    }

    /**
     * AI Legal Drafting & Research Assistant grounded in Matter Vault documents.
     */
    public function generateAiDraft(User $user, array $data): LegalAiDraft
    {
        $this->permit($user, 'legal.manage');
        $matter = ! empty($data['matter_id'])
            ? LegalMatter::where('tenant_id', $user->tenant_id)->find($data['matter_id'])
            : null;
        $workflow = $data['workflow_type'] ?? 'legal_opinion';
        $workflowLabel = self::AI_WORKFLOWS[$workflow] ?? $workflow;
        $userPrompt = (string) $data['prompt'];

        $vaultContext = '';
        if ($matter) {
            $docs = LegalVaultDocument::where('tenant_id', $user->tenant_id)
                ->where('matter_id', $matter->id)
                ->orderByDesc('id')
                ->limit(4)
                ->get();
            foreach ($docs as $d) {
                $vaultContext .= "\n--- VAULT DOC: {$d->title} ({$d->document_type}) ---\n".mb_substr((string) $d->extracted_text, 0, 5000);
            }
        }

        $mistral = app(MistralClient::class);
        $content = null;
        $modelUsed = 'fallback_template';

        if ($mistral->isConfigured()) {
            $prompt = <<<PROMPT
You are a Senior Legal Practitioner in Zimbabwe (admitted attorney, notary public & conveyancer) working inside Betterlink Legal AI.
Draft a polished, well-structured {$workflowLabel} grounded in Zimbabwean law (Roman-Dutch common law & Zimbabwean Statutes).

MATTER CONTEXT:
Matter #: {$matter?->matter_number}
Title: {$matter?->title}
Practice Area: {$matter?->practice_area}
Client: {$matter?->client_name}
Opposing Party: {$matter?->opposing_party}
Court / Forum: {$matter?->court_forum}

USER INSTRUCTIONS:
{$userPrompt}

UPLOADED MATTER VAULT EXCERPTS:
{$vaultContext}

Return ONLY valid JSON with key "draft" containing the complete, formatted legal draft in clean markdown/plain text. Include a brief "[DRAFT — PARTNER REVIEW REQUIRED]" header.
PROMPT;
            $res = $mistral->chatJson($prompt, null, [], 60);
            if (is_array($res) && ! empty($res['draft'])) {
                $content = (string) $res['draft'];
                $modelUsed = (string) config('services.mistral.model', 'mistral-large-latest');
            }
        }

        if (! $content) {
            $content = "[DRAFT — PARTNER REVIEW REQUIRED]\n\n{$workflowLabel}\nMatter: ".($matter ? "{$matter->matter_number} · {$matter->title}" : 'General')."\nClient: ".($matter?->client_name ?? 'Client')."\nDate: ".now()->toDateString()."\n\nInstructions:\n{$userPrompt}\n\n1. Background & Facts\n[Insert verified facts and chronology]\n\n2. Legal Position (Zimbabwean Law)\n[Apply relevant Zimbabwean statutory and Roman-Dutch common law principles]\n\n3. Action Required / Prayer\n[Specify formal demand, relief sought, or operational clause]";
        }

        $draft = LegalAiDraft::create([
            'tenant_id' => $user->tenant_id,
            'matter_id' => $matter?->id,
            'workflow_type' => $workflow,
            'title' => $data['title'] ?: ($workflowLabel.($matter ? " — {$matter->matter_number}" : '')),
            'prompt' => $userPrompt,
            'content' => $content,
            'model_used' => $modelUsed,
            'status' => 'draft',
            'created_by' => $user->id,
        ]);

        Audit::record('legal.ai_draft_generated', (string) $draft->id, ['workflow' => $workflow, 'model' => $modelUsed]);

        return $draft;
    }

    public function updateDraft(User $user, int $id, array $data): LegalAiDraft
    {
        $this->permit($user, 'legal.manage');
        $draft = LegalAiDraft::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $draft->fill(collect($data)->only(['title', 'content', 'status'])->all());
        $draft->save();

        return $draft->fresh();
    }

    public function deleteDraft(User $user, int $id): void
    {
        $this->permit($user, 'legal.manage');
        LegalAiDraft::where('tenant_id', $user->tenant_id)->findOrFail($id)->delete();
    }
}
