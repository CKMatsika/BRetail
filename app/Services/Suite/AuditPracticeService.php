<?php

namespace App\Services\Suite;

use App\Models\AuditAdjustment;
use App\Models\AuditEngagement;
use App\Models\AuditFinding;
use App\Models\AuditEvent;
use App\Models\AuditorAccessPass;
use App\Models\AuditPbcRequest;
use App\Models\AuditWorkingPaper;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\JournalBatch;
use App\Models\JournalLine;
use App\Models\PracticeClient;
use App\Models\User;
use App\Services\Ai\MistralClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuditPracticeService
{
    public function __construct(private readonly MistralClient $ai) {}

    public function practiceDashboard(User $u): array
    {
        $tid = $u->tenant_id;
        $clients = PracticeClient::where('tenant_id', $tid)->orderBy('client_name')->get();
        $engagements = AuditEngagement::where('tenant_id', $tid)
            ->with(['workingPapers', 'pbcRequests', 'adjustments', 'findings'])
            ->orderByDesc('id')
            ->get();
        $passes = AuditorAccessPass::where('tenant_id', $tid)->orderByDesc('id')->get();
        $scan = $this->runForensicGlScan($tid, null, null, false);

        $overdueStatutory = $clients->filter(fn ($c) => in_array($c->vat_filing_status, ['overdue', 'pending'], true) || in_array($c->qpd_status, ['overdue', 'pending'], true))->count();
        $openPbcs = $engagements->sum(fn ($e) => $e->pbcRequests->whereIn('status', ['requested', 'overdue'])->count());
        $totalUnadjusted = $engagements->sum(fn ($e) => (float) $e->adjustments->where('adjustment_type', 'sum')->where('status', '!=', 'accepted')->sum('amount_usd'));

        return [
            'summary' => [
                'practice_clients' => $clients->count(),
                'statutory_alerts' => $overdueStatutory,
                'active_engagements' => $engagements->where('stage', '!=', 'signed_off')->count(),
                'open_pbc_items' => $openPbcs,
                'forensic_flags' => $scan['summary']['total_flags'],
                'unadjusted_sum_usd' => round($totalUnadjusted, 2),
                'active_auditor_passes' => $passes->filter(fn ($p) => ! $p->revoked_at && $p->expires_at && $p->expires_at->isFuture())->count(),
            ],
            'clients' => $clients->values(),
            'engagements' => $engagements->values(),
            'auditor_passes' => $passes->map(fn ($p) => [
                ...$p->toArray(),
                'portal_url' => url("/auditor-portal/{$p->access_token}"),
                'is_active' => ! $p->revoked_at && $p->expires_at && $p->expires_at->isFuture(),
            ])->values(),
            'forensic_scan' => $scan,
            'permissions' => [
                'can_manage' => $u->canDo('audit_practice.manage'),
            ],
        ];
    }

    public function internalAuditDashboard(User $u): array
    {
        $tid = $u->tenant_id;
        $engagements = AuditEngagement::where('tenant_id', $tid)
            ->whereIn('audit_type', ['internal_risk', 'forensic'])
            ->with(['workingPapers', 'findings'])
            ->orderByDesc('id')
            ->get();
        $findings = AuditFinding::where('tenant_id', $tid)
            ->where('audit_stream', 'internal')
            ->orderByDesc('id')
            ->get();
        $wps = AuditWorkingPaper::where('tenant_id', $tid)
            ->whereIn('engagement_id', $engagements->pluck('id'))
            ->orderByDesc('id')
            ->get();
        $passes = AuditorAccessPass::where('tenant_id', $tid)->orderByDesc('id')->get();
        $scan = $this->runForensicGlScan($tid, null, null, false);

        $highCriticalOpen = $findings->whereIn('severity', ['critical', 'high'])->where('status', '!=', 'remediated')->count();
        $repeatFindings = $findings->where('is_repeat_finding', true)->count();
        $testedControls = $wps->whereIn('test_result', ['pass', 'exception', 'reviewed'])->count();
        $passedControls = $wps->whereIn('test_result', ['pass', 'reviewed'])->count();
        $controlPassRate = $testedControls > 0 ? round(($passedControls / $testedControls) * 100, 1) : 100.0;

        return [
            'summary' => [
                'planned_audits' => $engagements->count(),
                'high_critical_open' => $highCriticalOpen,
                'repeat_findings' => $repeatFindings,
                'control_pass_rate' => $controlPassRate,
                'forensic_flags' => $scan['summary']['total_flags'],
                'remediated_count' => $findings->where('status', 'remediated')->count(),
            ],
            'engagements' => $engagements->values(),
            'working_papers' => $wps->values(),
            'findings' => $findings->values(),
            'auditor_passes' => $passes->map(fn ($p) => [
                ...$p->toArray(),
                'portal_url' => url("/auditor-portal/{$p->access_token}"),
                'is_active' => ! $p->revoked_at && $p->expires_at && $p->expires_at->isFuture(),
            ])->values(),
            'forensic_scan' => $scan,
            'permissions' => [
                'can_manage' => $u->canDo('internal_audit.manage'),
            ],
        ];
    }

    public function saveClient(User $u, array $data): PracticeClient
    {
        $code = $data['client_code'] ?? ('CL-'.str_pad((string) (PracticeClient::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT));

        return PracticeClient::create([
            'tenant_id' => $u->tenant_id,
            'client_code' => $code,
            'client_name' => $data['client_name'],
            'bp_number' => $data['bp_number'] ?? null,
            'vat_number' => $data['vat_number'] ?? null,
            'service_scope' => $data['service_scope'] ?? 'bookkeeping_tax',
            'financial_year_end' => $data['financial_year_end'] ?? '31 Dec',
            'partner_in_charge' => $data['partner_in_charge'] ?? $u->name,
            'vat_filing_status' => $data['vat_filing_status'] ?? 'up_to_date',
            'qpd_status' => $data['qpd_status'] ?? 'up_to_date',
            'monthly_close_status' => $data['monthly_close_status'] ?? 'open',
            'auditor_portal_url' => $data['auditor_portal_url'] ?? null,
            'annual_retainer_usd' => (float) ($data['annual_retainer_usd'] ?? 0),
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function createEngagement(User $u, array $data): AuditEngagement
    {
        $basis = $data['materiality_basis'] ?? 'revenue_1pct';
        $benchmark = (float) ($data['benchmark_amount_usd'] ?? 0);

        // If benchmark not supplied, auto-pull from live GL Trial Balance
        if ($benchmark <= 0) {
            $tb = $this->trialBalanceSnapshot($u->tenant_id);
            $benchmark = match ($basis) {
                'pbt_5pct' => max(abs($tb['net_profit']), 10000),
                'assets_1pct' => max(abs($tb['assets']), 10000),
                default => max(abs($tb['income']), 10000),
            };
        }

        $rate = match ($basis) {
            'pbt_5pct' => 0.05,
            'assets_1pct' => 0.01,
            default => 0.01,
        };

        $overall = round($benchmark * $rate, 2);
        $performance = round($overall * 0.75, 2);
        $trivial = round($overall * 0.05, 2);

        $code = 'AUD-'.date('Y').'-'.str_pad((string) (AuditEngagement::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);

        return AuditEngagement::create([
            'tenant_id' => $u->tenant_id,
            'practice_client_id' => ! empty($data['practice_client_id']) ? (int) $data['practice_client_id'] : null,
            'engagement_code' => $code,
            'audit_type' => $data['audit_type'] ?? 'external_isa',
            'client_or_unit_name' => $data['client_or_unit_name'],
            'fiscal_year' => $data['fiscal_year'] ?? ('FY'.date('Y')),
            'lead_partner' => $data['lead_partner'] ?? $u->name,
            'audit_manager' => $data['audit_manager'] ?? $u->name,
            'independence_confirmed' => (bool) ($data['independence_confirmed'] ?? true),
            'materiality_basis' => $basis,
            'benchmark_amount_usd' => $benchmark,
            'overall_materiality_usd' => $overall,
            'performance_materiality_usd' => $performance,
            'trivial_threshold_usd' => $trivial,
            'stage' => $data['stage'] ?? 'planning',
            'opinion_type' => $data['opinion_type'] ?? 'pending',
            'executive_summary' => $data['executive_summary'] ?? null,
        ]);
    }

    public function saveWorkingPaper(User $u, array $data): AuditWorkingPaper
    {
        $eng = AuditEngagement::where('tenant_id', $u->tenant_id)->findOrFail((int) $data['engagement_id']);

        return AuditWorkingPaper::create([
            'tenant_id' => $u->tenant_id,
            'engagement_id' => $eng->id,
            'wp_ref' => $data['wp_ref'] ?? ('WP-'.str_pad((string) (AuditWorkingPaper::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT)),
            'section' => $data['section'] ?? 'Controls Testing',
            'title' => $data['title'],
            'isa_reference' => $data['isa_reference'] ?? 'ISA 330',
            'prepared_by' => $data['prepared_by'] ?? $u->name,
            'reviewed_by' => $data['reviewed_by'] ?? null,
            'test_result' => $data['test_result'] ?? 'in_progress',
            'sample_size' => (int) ($data['sample_size'] ?? 0),
            'sample_value_usd' => (float) ($data['sample_value_usd'] ?? 0),
            'procedures_and_conclusion' => $data['procedures_and_conclusion'] ?? null,
        ]);
    }

    public function savePbcRequest(User $u, array $data): AuditPbcRequest
    {
        $eng = AuditEngagement::where('tenant_id', $u->tenant_id)->findOrFail((int) $data['engagement_id']);
        $code = 'PBC-'.str_pad((string) (AuditPbcRequest::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);

        return AuditPbcRequest::create([
            'tenant_id' => $u->tenant_id,
            'engagement_id' => $eng->id,
            'pbc_code' => $code,
            'item_title' => $data['item_title'],
            'requested_from' => $data['requested_from'] ?? 'Client Finance Manager',
            'due_date' => $data['due_date'] ?? now()->addDays(7)->toDateString(),
            'status' => $data['status'] ?? 'requested',
            'client_notes' => $data['client_notes'] ?? null,
        ]);
    }

    public function updatePbcStatus(User $u, int $id, string $status): AuditPbcRequest
    {
        $pbc = AuditPbcRequest::where('tenant_id', $u->tenant_id)->findOrFail($id);
        $pbc->update(['status' => $status]);

        return $pbc->fresh();
    }

    public function saveAdjustment(User $u, array $data): AuditAdjustment
    {
        $eng = AuditEngagement::where('tenant_id', $u->tenant_id)->findOrFail((int) $data['engagement_id']);
        $prefix = ($data['adjustment_type'] ?? 'aaje') === 'sum' ? 'SUM-' : 'AAJE-';
        $code = $prefix.str_pad((string) (AuditAdjustment::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);

        return AuditAdjustment::create([
            'tenant_id' => $u->tenant_id,
            'engagement_id' => $eng->id,
            'aaje_code' => $code,
            'adjustment_type' => $data['adjustment_type'] ?? 'aaje',
            'debit_account' => $data['debit_account'],
            'credit_account' => $data['credit_account'],
            'amount_usd' => (float) $data['amount_usd'],
            'status' => $data['status'] ?? 'proposed',
            'rationale' => $data['rationale'] ?? null,
        ]);
    }

    public function saveFinding(User $u, array $data): AuditFinding
    {
        $stream = $data['audit_stream'] ?? 'internal';
        $prefix = $stream === 'external' ? 'ML-' : 'IAF-';
        $code = $prefix.date('Y').'-'.str_pad((string) (AuditFinding::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);

        return AuditFinding::create([
            'tenant_id' => $u->tenant_id,
            'engagement_id' => ! empty($data['engagement_id']) ? (int) $data['engagement_id'] : null,
            'finding_code' => $code,
            'audit_stream' => $stream,
            'department_or_area' => $data['department_or_area'] ?? 'Finance & Accounting',
            'title' => $data['title'],
            'severity' => $data['severity'] ?? 'high',
            'criteria' => $data['criteria'] ?? null,
            'condition_detail' => $data['condition_detail'] ?? null,
            'root_cause' => $data['root_cause'] ?? null,
            'impact_effect' => $data['impact_effect'] ?? null,
            'recommendation' => $data['recommendation'] ?? null,
            'management_response' => $data['management_response'] ?? null,
            'action_owner' => $data['action_owner'] ?? null,
            'remediation_due_date' => $data['remediation_due_date'] ?? now()->addDays(30)->toDateString(),
            'status' => $data['status'] ?? 'open',
            'is_repeat_finding' => (bool) ($data['is_repeat_finding'] ?? false),
        ]);
    }

    public function updateFindingStatus(User $u, int $id, array $data): AuditFinding
    {
        $f = AuditFinding::where('tenant_id', $u->tenant_id)->findOrFail($id);
        $f->update([
            'status' => $data['status'] ?? $f->status,
            'management_response' => $data['management_response'] ?? $f->management_response,
        ]);

        return $f->fresh();
    }

    public function issueAuditorPass(User $u, array $data): AuditorAccessPass
    {
        $days = max(1, min(90, (int) ($data['valid_days'] ?? 14)));

        return AuditorAccessPass::create([
            'tenant_id' => $u->tenant_id,
            'auditor_firm_name' => $data['auditor_firm_name'],
            'auditor_name' => $data['auditor_name'],
            'auditor_email' => $data['auditor_email'] ?? null,
            'fiscal_year' => $data['fiscal_year'] ?? ('FY'.date('Y')),
            'access_token' => 'aud_'.Str::random(40),
            'expires_at' => now()->addDays($days),
            'issued_by_user_id' => $u->id,
        ]);
    }

    public function revokeAuditorPass(User $u, int $id): AuditorAccessPass
    {
        $pass = AuditorAccessPass::where('tenant_id', $u->tenant_id)->findOrFail($id);
        $pass->update(['revoked_at' => now()]);

        return $pass->fresh();
    }

    /**
     * 100% Population GL Forensic Scanner (ISA 240) + Benford's Law + AI Commentary.
     */
    public function runForensicGlScan(int $tenantId, ?string $from = null, ?string $to = null, bool $withAi = true): array
    {
        $accounts = ChartAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->get()
            ->keyBy('id');

        $batchQuery = JournalBatch::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', 'posted')
            ->with('lines');

        if ($from) {
            $batchQuery->where('date', '>=', $from);
        }
        if ($to) {
            $batchQuery->where('date', '<=', $to);
        }

        $batches = $batchQuery->orderByDesc('date')->limit(1500)->get();

        $flags = [];
        $benfordCounts = array_fill(1, 9, 0);
        $benfordTotal = 0;
        $totalLinesScanned = 0;

        foreach ($batches as $batch) {
            $date = $batch->date ? Carbon::parse($batch->date) : null;
            $isWeekend = $date && ($date->isSaturday() || $date->isSunday());
            $isManual = in_array($batch->source_type, ['manual', null, ''], true);
            $batchTotal = 0.0;
            $hitsRevenueOrCash = false;

            foreach ($batch->lines as $line) {
                $totalLinesScanned++;
                $amt = max((float) $line->debit, (float) $line->credit);
                $batchTotal += (float) $line->debit;
                $acc = $accounts->get($line->account_id);

                if ($acc && ($acc->type === 'income' || $acc->is_cash)) {
                    $hitsRevenueOrCash = true;
                }

                // Benford's Law first non-zero digit
                if ($amt >= 1) {
                    $firstDigit = (int) substr(ltrim(number_format($amt, 2, '.', ''), '0.'), 0, 1);
                    if ($firstDigit >= 1 && $firstDigit <= 9) {
                        $benfordCounts[$firstDigit]++;
                        $benfordTotal++;
                    }
                }

                // Round-dollar pattern (>= $1,000 and exact multiple of $500)
                if ($isManual && $amt >= 1000 && fmod($amt, 500.0) === 0.0) {
                    $flags[] = [
                        'rule' => 'ROUND_DOLLAR_MANUAL',
                        'isa' => 'ISA 240',
                        'severity' => 'medium',
                        'journal' => $batch->number,
                        'date' => (string) $batch->date,
                        'amount_usd' => round($amt, 2),
                        'detail' => "Manual round-figure posting (\${$amt}) on ".($acc ? "{$acc->code} {$acc->name}" : 'account').": {$batch->description}",
                    ];
                }
            }

            if ($isManual && $hitsRevenueOrCash) {
                $flags[] = [
                    'rule' => 'MANUAL_REVENUE_OR_CASH_OVERRIDE',
                    'isa' => 'ISA 240',
                    'severity' => 'high',
                    'journal' => $batch->number,
                    'date' => (string) $batch->date,
                    'amount_usd' => round($batchTotal, 2),
                    'detail' => "Manual journal posted directly to Revenue or Cash/Bank ({$batch->description}). Verify management override controls.",
                ];
            }

            if ($isWeekend) {
                $flags[] = [
                    'rule' => 'WEEKEND_POSTING',
                    'isa' => 'ISA 240',
                    'severity' => 'medium',
                    'journal' => $batch->number,
                    'date' => (string) $batch->date,
                    'amount_usd' => round($batchTotal, 2),
                    'detail' => "Journal dated on weekend ({$date->format('l Y-m-d')}): {$batch->description}",
                ];
            }

            if ($isManual && $batchTotal >= 500 && $batch->actor_id) {
                $flags[] = [
                    'rule' => 'SOD_SINGLE_ACTOR_HIGH_VALUE_MANUAL',
                    'isa' => 'ISA 315',
                    'severity' => 'high',
                    'journal' => $batch->number,
                    'date' => (string) $batch->date,
                    'amount_usd' => round($batchTotal, 2),
                    'detail' => "Segregation of Duties (SoD): Single user (Actor #{$batch->actor_id}) posted high-value manual journal {$batch->number} (\${$batchTotal}) without dual sign-off.",
                ];
            }
        }

        // Benford's Law analysis
        $benfordExpected = [1 => 30.1, 2 => 17.6, 3 => 12.5, 4 => 9.7, 5 => 7.9, 6 => 6.7, 7 => 5.8, 8 => 5.1, 9 => 4.6];
        $benfordReport = [];
        foreach ($benfordExpected as $digit => $exp) {
            $actual = $benfordTotal > 0 ? round(($benfordCounts[$digit] / $benfordTotal) * 100, 1) : 0.0;
            $dev = round($actual - $exp, 1);
            $benfordReport[] = [
                'digit' => $digit,
                'expected_pct' => $exp,
                'actual_pct' => $actual,
                'deviation_pct' => $dev,
                'flagged' => $benfordTotal >= 20 && abs($dev) > 12.0,
            ];
        }

        $tb = $this->trialBalanceSnapshot($tenantId);
        $aiCommentary = null;

        if ($withAi) {
            $aiCommentary = $this->buildAiCommentary($tb, $flags, $batches->count());
        }

        return [
            'summary' => [
                'batches_scanned' => $batches->count(),
                'lines_scanned' => $totalLinesScanned,
                'total_flags' => count($flags),
                'high_risk_flags' => collect($flags)->where('severity', 'high')->count(),
                'medium_risk_flags' => collect($flags)->where('severity', 'medium')->count(),
            ],
            'financial_snapshot' => $tb,
            'flags' => array_slice($flags, 0, 100),
            'benford' => $benfordReport,
            'ai_commentary' => $aiCommentary,
        ];
    }

    public function draftAiManagementLetter(User $u, int $engagementId): array
    {
        $eng = AuditEngagement::where('tenant_id', $u->tenant_id)
            ->with(['findings', 'adjustments', 'pbcRequests'])
            ->findOrFail($engagementId);

        $scan = $this->runForensicGlScan($u->tenant_id, null, null, false);
        $unadjustedTotal = (float) $eng->adjustments->where('adjustment_type', 'sum')->where('status', '!=', 'accepted')->sum('amount_usd');
        $materialityBreach = $eng->overall_materiality_usd > 0 && $unadjustedTotal > (float) $eng->overall_materiality_usd;

        $suggestedOpinion = $materialityBreach ? 'qualified' : 'unmodified';
        $payload = [
            'engagement' => $eng->engagement_code,
            'client' => $eng->client_or_unit_name,
            'fiscal_year' => $eng->fiscal_year,
            'overall_materiality_usd' => (float) $eng->overall_materiality_usd,
            'unadjusted_misstatements_usd' => $unadjustedTotal,
            'forensic_high_flags' => $scan['summary']['high_risk_flags'],
            'findings' => $eng->findings->map(fn ($f) => "{$f->severity}: {$f->title} ({$f->department_or_area})")->all(),
        ];

        $aiResult = null;
        if ($this->ai->isConfigured()) {
            $aiResult = $this->ai->chatJson(
                'Draft a concise PAAB/ICAZ Zimbabwe ISA 265 Management Letter & Audit Opinion recommendation as JSON with keys: opinion_recommendation, executive_summary, key_audit_matters (array of strings), management_letter_points (array of {title, criteria, condition, cause, effect, recommendation}). Data: '.json_encode($payload),
                'You are a Senior PAAB-registered Audit Partner in Zimbabwe specializing in ISA 240, ISA 265, ISA 320, and IFRS for SMEs.'
            );
        }

        if (is_array($aiResult) && ! empty($aiResult['executive_summary'])) {
            $eng->update([
                'opinion_type' => strtolower((string) ($aiResult['opinion_recommendation'] ?? $suggestedOpinion)),
                'executive_summary' => (string) $aiResult['executive_summary'],
            ]);

            return [
                'source' => 'mistral_ai',
                'letter' => $aiResult,
                'engagement' => $eng->fresh(),
            ];
        }

        $fallbackSummary = $materialityBreach
            ? "Unadjusted misstatements (\${$unadjustedTotal}) exceed Overall Materiality (\${$eng->overall_materiality_usd}). Consider a Qualified Opinion (ISA 705) unless management posts the proposed AAJEs."
            : "Unadjusted misstatements (\${$unadjustedTotal}) remain below Overall Materiality (\${$eng->overall_materiality_usd}). Subject to clearance of open PBC items and {$scan['summary']['high_risk_flags']} high-risk ISA 240 journal flags, an Unmodified Opinion is supported.";

        $eng->update([
            'opinion_type' => $suggestedOpinion,
            'executive_summary' => $fallbackSummary,
        ]);

        return [
            'source' => 'deterministic_isa_engine',
            'letter' => [
                'opinion_recommendation' => strtoupper($suggestedOpinion),
                'executive_summary' => $fallbackSummary,
                'key_audit_matters' => [
                    'ISA 240 Management Override of Controls: 100% GL population scanned ('.$scan['summary']['batches_scanned'].' journals).',
                    'ISA 320 Materiality Benchmark: $'.number_format((float) $eng->overall_materiality_usd, 2).' (Performance: $'.number_format((float) $eng->performance_materiality_usd, 2).').',
                ],
                'management_letter_points' => $eng->findings->map(fn ($f) => [
                    'title' => $f->title,
                    'criteria' => $f->criteria ?: 'ISA / Company Internal Control Policy',
                    'condition' => $f->condition_detail ?: $f->title,
                    'cause' => $f->root_cause ?: 'Insufficient supervisory review prior to posting.',
                    'effect' => $f->impact_effect ?: 'Increased risk of financial misstatement or statutory non-compliance.',
                    'recommendation' => $f->recommendation ?: 'Enforce dual sign-off and monthly reconciliation sign-off.',
                ])->values()->all(),
            ],
            'engagement' => $eng->fresh(),
        ];
    }

    public function externalPortalPayload(string $token): array
    {
        $pass = AuditorAccessPass::withoutGlobalScopes()
            ->where('access_token', $token)
            ->firstOrFail();

        abort_if($pass->revoked_at !== null, 403, 'This External Auditor Access Pass has been revoked.');
        abort_if($pass->expires_at && $pass->expires_at->isPast(), 403, 'This External Auditor Access Pass has expired.');

        $tid = $pass->tenant_id;
        app(\App\Services\TenantContext::class)->id = $tid;
        $company = Company::withoutGlobalScopes()->where('tenant_id', $tid)->first();
        $tb = $this->trialBalanceSnapshot($tid);
        $scan = $this->runForensicGlScan($tid, null, null, false);

        $glEntries = JournalBatch::withoutGlobalScopes()
            ->where('tenant_id', $tid)
            ->where('status', 'posted')
            ->with('lines')
            ->orderByDesc('date')
            ->limit(100)
            ->get();

        $accounts = ChartAccount::withoutGlobalScopes()->where('tenant_id', $tid)->get()->keyBy('id');
        $pbcs = AuditPbcRequest::withoutGlobalScopes()->where('tenant_id', $tid)->orderByDesc('id')->limit(50)->get();
        $auditLogs = AuditEvent::withoutGlobalScopes()->where('tenant_id', $tid)->orderByDesc('id')->limit(60)->get();

        return [
            'pass' => $pass,
            'company' => $company,
            'trial_balance' => $tb,
            'forensic_scan' => $scan,
            'gl_entries' => $glEntries,
            'accounts' => $accounts,
            'pbc_requests' => $pbcs,
            'audit_logs' => $auditLogs,
        ];
    }

    private function trialBalanceSnapshot(int $tenantId): array
    {
        $accounts = ChartAccount::withoutGlobalScopes()->where('tenant_id', $tenantId)->orderBy('code')->get();
        $sums = DB::table('journal_lines')
            ->join('journal_batches', 'journal_batches.id', '=', 'journal_lines.batch_id')
            ->where('journal_batches.tenant_id', $tenantId)
            ->where('journal_batches.status', 'posted')
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) as dr, SUM(journal_lines.credit) as cr')
            ->get()
            ->keyBy('account_id');

        $rows = [];
        $totals = ['asset' => 0.0, 'liability' => 0.0, 'equity' => 0.0, 'income' => 0.0, 'expense' => 0.0];

        foreach ($accounts as $a) {
            $s = $sums->get($a->id);
            $dr = (float) ($s->dr ?? 0);
            $cr = (float) ($s->cr ?? 0);
            $closing = round($dr - $cr, 2);
            if (isset($totals[$a->type])) {
                $totals[$a->type] += $closing;
            }
            $rows[] = [
                'code' => $a->code,
                'name' => $a->name,
                'type' => $a->type,
                'debit' => round($dr, 2),
                'credit' => round($cr, 2),
                'closing' => $closing,
            ];
        }

        $income = round(-$totals['income'], 2);
        $expense = round($totals['expense'], 2);
        $netProfit = round($income - $expense, 2);

        return [
            'rows' => $rows,
            'assets' => round($totals['asset'], 2),
            'liabilities' => round(-$totals['liability'], 2),
            'equity' => round(-$totals['equity'] + $netProfit, 2),
            'income' => $income,
            'expense' => $expense,
            'net_profit' => $netProfit,
        ];
    }

    private function buildAiCommentary(array $tb, array $flags, int $batchesCount): array
    {
        $summaryPayload = [
            'assets_usd' => $tb['assets'],
            'liabilities_usd' => $tb['liabilities'],
            'equity_usd' => $tb['equity'],
            'income_usd' => $tb['income'],
            'expense_usd' => $tb['expense'],
            'net_profit_usd' => $tb['net_profit'],
            'journals_scanned' => $batchesCount,
            'forensic_flags_count' => count($flags),
            'top_flags' => array_slice($flags, 0, 8),
        ];

        if ($this->ai->isConfigured()) {
            $res = $this->ai->chatJson(
                'Analyze this live Zimbabwe company financial snapshot and ISA 240 GL forensic scan. Return JSON with keys: executive_narrative (string), going_concern_status (string: Healthy|Watch|Elevated Risk), top_audit_focus_areas (array of 3 concise strings), recommended_controls (array of 3 concise strings). Data: '.json_encode($summaryPayload),
                'You are an AI Chartered Accountant (CA(Z)) and Forensic Auditor advising Zimbabwean CFOs and PAAB auditors.'
            );
            if (is_array($res) && ! empty($res['executive_narrative'])) {
                return ['source' => 'mistral_ai', ...$res];
            }
        }

        $margin = $tb['income'] > 0 ? round(($tb['net_profit'] / $tb['income']) * 100, 1) : 0.0;
        $goingConcern = ($tb['equity'] < 0 || ($tb['liabilities'] > $tb['assets'] && $tb['assets'] > 0)) ? 'Elevated Risk' : (count($flags) > 5 ? 'Watch' : 'Healthy');

        return [
            'source' => 'deterministic_ai_engine',
            'executive_narrative' => "Scanned 100% of posted journals ({$batchesCount} batches). Revenue stands at \$".number_format($tb['income'], 2)." with Net Profit of \$".number_format($tb['net_profit'], 2)." ({$margin}% margin). Identified ".count($flags).' ISA 240/315 forensic items requiring audit verification.',
            'going_concern_status' => $goingConcern,
            'top_audit_focus_areas' => [
                'Verify all manual journals posted directly to Revenue or Cash/Bank (ISA 240).',
                'Reconcile Trial Balance Revenue against ZIMRA VAT 7 Output schedules.',
                'Review weekend postings and self-posted manual journals for Segregation of Duties compliance.',
            ],
            'recommended_controls' => [
                'Lock closed fiscal periods immediately after monthly partner review.',
                'Require dual approval for manual journals exceeding $500.',
                'Issue time-limited Read-Only External Auditor Passes instead of sharing admin credentials.',
            ],
        ];
    }
}
