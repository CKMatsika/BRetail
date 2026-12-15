<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Models\CrmLead;
use App\Models\LegalAiDraft;
use App\Models\LegalCourtDate;
use App\Models\LegalMatter;
use App\Models\LegalTimeEntry;
use App\Models\LegalTrustTransaction;
use App\Models\LegalVaultDocument;
use App\Models\User;
use App\Services\Ai\MistralClient;
use App\Services\Audit;
use App\Services\Tender\DocumentTextExtractor;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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

    public function practiceDashboard(User $user, ?int $matterId = null): array
    {
        $this->permit($user, 'legal.view');
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';
        $matters = LegalMatter::where('tenant_id', $user->tenant_id)->orderByDesc('id')->get();
        $activeMatterId = $matterId && $matters->contains('id', $matterId) ? $matterId : $matters->first()?->id;

        // Compute live trust balances & unbilled WIP per matter
        $trustByMatter = LegalTrustTransaction::where('tenant_id', $user->tenant_id)
            ->orderBy('id')
            ->get()
            ->groupBy('matter_id')
            ->map(fn ($txs) => round((float) $txs->last()->running_balance, 2));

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

        return [
            'currency' => $currency,
            'practice_areas' => self::PRACTICE_AREAS,
            'active_matter_id' => $activeMatterId,
            'matters' => $enrichedMatters,
            'court_dates' => $courtDates,
            'time_entries' => $timeEntries,
            'trust_transactions' => $trustTransactions,
            'summary' => [
                'active_matters' => $matters->whereIn('status', ['open', 'active'])->count(),
                'total_trust_held' => round((float) $trustByMatter->sum(), 2),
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

    /**
     * Automated Conflict-of-Interest Check across all firm matters & CRM leads.
     */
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

        return [
            'query' => $query,
            'has_conflict' => count($matches) > 0,
            'matches' => $matches,
        ];
    }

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
            'status' => 'active',
            'opened_on' => $data['opened_on'] ?? now()->toDateString(),
            'conflict_checked_at' => now(),
            'notes' => $data['notes'] ?? null,
        ]);

        Audit::record('legal.matter_opened', (string) $matter->id, ['matter_number' => $matter->matter_number, 'client' => $matter->client_name]);

        return $matter;
    }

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

    public function updateCourtDateStatus(User $user, int $id, string $status): LegalCourtDate
    {
        $this->permit($user, 'legal.manage');
        $row = LegalCourtDate::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $row->update(['status' => $status]);

        return $row->fresh();
    }

    public function storeTimeEntry(User $user, array $data): LegalTimeEntry
    {
        $this->permit($user, 'legal.manage');
        $matter = LegalMatter::where('tenant_id', $user->tenant_id)->findOrFail($data['matter_id']);
        $type = $data['entry_type'] ?? 'time';
        $hours = (float) ($data['hours'] ?? 0);
        $rate = isset($data['rate']) && $data['rate'] !== '' ? (float) $data['rate'] : (float) $matter->hourly_rate;
        $amount = $type === 'time'
            ? round($hours * $rate, 2)
            : round((float) ($data['amount'] ?? 0), 2);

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

    /**
     * Record a strictly segregated Client Trust Account transaction with LSZ Zero-Overdraft Guard.
     */
    public function recordTrustTransaction(User $user, array $data): LegalTrustTransaction
    {
        $this->permit($user, 'legal.manage');

        return DB::transaction(function () use ($user, $data) {
            $matter = LegalMatter::where('tenant_id', $user->tenant_id)->lockForUpdate()->findOrFail($data['matter_id']);
            $latest = LegalTrustTransaction::where('tenant_id', $user->tenant_id)
                ->where('matter_id', $matter->id)
                ->orderByDesc('id')
                ->first();
            $currentBalance = $latest ? (float) $latest->running_balance : 0.0;

            $type = $data['transaction_type'];
            $amount = round((float) $data['amount'], 2);
            $isCredit = $type === 'deposit';
            $nextBalance = $isCredit
                ? round($currentBalance + $amount, 2)
                : round($currentBalance - $amount, 2);

            if ($nextBalance < 0) {
                throw ValidationException::withMessages([
                    'amount' => sprintf(
                        'LSZ Trust Account Guard: Insufficient client trust balance (%s %s available; cannot disburse %s %s).',
                        $matter->currency,
                        number_format($currentBalance, 2),
                        $matter->currency,
                        number_format($amount, 2)
                    ),
                ]);
            }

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
                'recorded_by' => $user->id,
            ]);

            Audit::record('legal.trust_transaction', (string) $tx->id, [
                'matter_id' => $matter->id,
                'type' => $type,
                'amount' => $amount,
                'balance' => $nextBalance,
            ]);

            return $tx;
        });
    }

    // ---- HARVEY-STYLE LEGAL AI VAULT & DRAFTING ----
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

            // If scanned PDF/image with little text, run Mistral OCR automatically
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

    /**
     * Harvey-style AI Contract & Document Risk Review grounded in Zimbabwean Law.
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
Perform a thorough Harvey-style contract/legal document review under Zimbabwean law (Roman-Dutch common law, Zimbabwe Statutes, Exchange Control/SI rules, Arbitration Act, COBE Act, Labour Act as applicable).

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
                'red_flags' => [['clause' => 'Manual Verification Required', 'issue' => 'Configure MISTRAL_API_KEY or ensure readable document text for deep AI clause redlining.', 'severity' => 'medium']],
                'missing_clauses' => ['Dispute resolution / Arbitration clause', 'Multi-currency payment & exchange rate clause (SI 185/2020)'],
                'suggested_redlines' => [],
                'zimbabwe_law_notes' => 'Verify compliance with Zimbabwean Roman-Dutch law and applicable statutory requirements.',
            ];
        }

        $doc->update([
            'ai_review' => $review,
            'reviewed_at' => now(),
        ]);

        Audit::record('legal.ai_document_reviewed', (string) $doc->id, ['risk_level' => $review['risk_level'] ?? 'medium']);

        return $doc->fresh();
    }

    /**
     * Harvey-style Legal Drafting & Research Assistant grounded in Matter Vault documents.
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

    public function updateDraftStatus(User $user, int $id, string $status): LegalAiDraft
    {
        $this->permit($user, 'legal.manage');
        $draft = LegalAiDraft::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $draft->update(['status' => $status]);

        return $draft->fresh();
    }
}
