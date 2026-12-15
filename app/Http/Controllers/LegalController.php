<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\LegalMatter;
use App\Models\LegalTimeEntry;
use App\Models\LegalTrustTransaction;
use App\Services\Suite\LegalService;
use Illuminate\Http\Request;

class LegalController
{
    public function practiceData(Request $r, LegalService $svc)
    {
        return response()->json($svc->practiceDashboard($r->user(), $r->integer('matter_id') ?: null));
    }

    public function conflictCheck(Request $r, LegalService $svc)
    {
        $data = $r->validate(['q' => 'required|string|max:160']);

        return response()->json($svc->conflictCheck($r->user(), $data['q']));
    }

    public function storeMatter(Request $r, LegalService $svc)
    {
        $data = $r->validate([
            'matter_number' => 'nullable|string|max:40',
            'title' => 'required|string|max:200',
            'practice_area' => 'required|string|max:40',
            'client_name' => 'required|string|max:160',
            'opposing_party' => 'nullable|string|max:160',
            'opposing_counsel' => 'nullable|string|max:160',
            'court_forum' => 'nullable|string|max:120',
            'case_reference' => 'nullable|string|max:80',
            'lead_attorney' => 'nullable|string|max:120',
            'billing_type' => 'nullable|in:hourly,tariff_fixed,retainer,contingency',
            'hourly_rate' => 'nullable|numeric|min:0',
            'opened_on' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json(['matter' => $svc->storeMatter($r->user(), $data), 'message' => 'Legal matter opened.'], 201);
    }

    public function updateMatter(Request $r, int $id, LegalService $svc)
    {
        $data = $r->validate([
            'title' => 'sometimes|string|max:200',
            'practice_area' => 'sometimes|string|max:40',
            'client_name' => 'sometimes|string|max:160',
            'opposing_party' => 'nullable|string|max:160',
            'opposing_counsel' => 'nullable|string|max:160',
            'court_forum' => 'nullable|string|max:120',
            'case_reference' => 'nullable|string|max:80',
            'lead_attorney' => 'nullable|string|max:120',
            'billing_type' => 'sometimes|in:hourly,tariff_fixed,retainer,contingency',
            'hourly_rate' => 'sometimes|numeric|min:0',
            'status' => 'sometimes|in:open,active,stayed,closed',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json(['matter' => $svc->updateMatter($r->user(), $id, $data), 'message' => 'Matter updated.']);
    }

    public function destroyMatter(Request $r, int $id, LegalService $svc)
    {
        $svc->deleteMatter($r->user(), $id);

        return response()->json(['message' => 'Matter deleted.']);
    }

    public function storeCourtDate(Request $r, LegalService $svc)
    {
        $data = $r->validate([
            'matter_id' => 'required|integer',
            'event_type' => 'required|in:court_hearing,filing_deadline,prescription_date,deeds_lodgement,client_consultation,arbitration',
            'title' => 'required|string|max:180',
            'court_or_forum' => 'nullable|string|max:120',
            'event_date' => 'required|date',
            'event_time' => 'nullable|string|max:20',
            'assigned_to' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json(['court_date' => $svc->storeCourtDate($r->user(), $data), 'message' => 'Court / filing date added to diary.'], 201);
    }

    public function updateCourtDate(Request $r, int $id, LegalService $svc)
    {
        $data = $r->validate([
            'event_type' => 'sometimes|in:court_hearing,filing_deadline,prescription_date,deeds_lodgement,client_consultation,arbitration',
            'title' => 'sometimes|string|max:180',
            'court_or_forum' => 'nullable|string|max:120',
            'event_date' => 'sometimes|date',
            'event_time' => 'nullable|string|max:20',
            'assigned_to' => 'nullable|string|max:120',
            'status' => 'sometimes|in:scheduled,completed,adjourned,missed',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json(['court_date' => $svc->updateCourtDate($r->user(), $id, $data), 'message' => 'Court diary entry updated.']);
    }

    public function destroyCourtDate(Request $r, int $id, LegalService $svc)
    {
        $svc->deleteCourtDate($r->user(), $id);

        return response()->json(['message' => 'Court diary entry deleted.']);
    }

    public function storeTimeEntry(Request $r, LegalService $svc)
    {
        $data = $r->validate([
            'matter_id' => 'required|integer',
            'entry_type' => 'required|in:time,disbursement,fixed_tariff',
            'entry_date' => 'required|date',
            'attorney_name' => 'nullable|string|max:120',
            'description' => 'required|string|max:255',
            'hours' => 'nullable|numeric|min:0',
            'rate' => 'nullable|numeric|min:0',
            'amount' => 'nullable|numeric|min:0',
            'billable' => 'nullable|boolean',
            'reference' => 'nullable|string|max:80',
        ]);

        return response()->json(['entry' => $svc->storeTimeEntry($r->user(), $data), 'message' => 'Time / disbursement entry recorded.'], 201);
    }

    public function updateTimeEntry(Request $r, int $id, LegalService $svc)
    {
        $data = $r->validate([
            'entry_type' => 'sometimes|in:time,disbursement,fixed_tariff',
            'entry_date' => 'sometimes|date',
            'description' => 'sometimes|string|max:255',
            'hours' => 'nullable|numeric|min:0',
            'rate' => 'nullable|numeric|min:0',
            'amount' => 'nullable|numeric|min:0',
        ]);

        return response()->json(['entry' => $svc->updateTimeEntry($r->user(), $id, $data), 'message' => 'Time / disbursement entry updated.']);
    }

    public function destroyTimeEntry(Request $r, int $id, LegalService $svc)
    {
        $svc->deleteTimeEntry($r->user(), $id);

        return response()->json(['message' => 'Unbilled entry deleted.']);
    }

    public function billMatterWip(Request $r, int $id, LegalService $svc)
    {
        $data = $r->validate(['vat_rate' => 'nullable|numeric|min:0|max:50']);
        $res = $svc->billMatterWip($r->user(), $id, (float) ($data['vat_rate'] ?? 15.5));

        return response()->json([
            ...$res,
            'message' => "Fee Note {$res['fee_note_ref']} billed (Total {$res['total_billed']} incl. VAT {$res['vat_amount']})"
                .($res['journal_number'] ? " & posted to Accounting GL ({$res['journal_number']})." : '.'),
        ]);
    }

    public function storeTrustTransaction(Request $r, LegalService $svc)
    {
        $data = $r->validate([
            'matter_id' => 'required|integer',
            'transaction_type' => 'required|in:deposit,disbursement,fee_transfer,refund',
            'transaction_date' => 'required|date',
            'reference' => 'nullable|string|max:80',
            'payee_or_payer' => 'required|string|max:160',
            'description' => 'required|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'require_dual_approval' => 'nullable|boolean',
        ]);

        $tx = $svc->recordTrustTransaction($r->user(), $data);
        $msg = $tx->approval_status === 'pending_approval'
            ? 'Trust payout queued for Dual-Signatory Partner Approval (LSZ Maker-Checker).'
            : 'LSZ client trust transaction recorded & posted to General Ledger.';

        return response()->json(['transaction' => $tx, 'message' => $msg], 201);
    }

    public function approveTrustTransaction(Request $r, int $id, LegalService $svc)
    {
        $tx = $svc->approveTrustTransaction($r->user(), $id);

        return response()->json(['transaction' => $tx, 'message' => 'Trust payout approved by 2nd signatory & posted to General Ledger.']);
    }

    public function rejectTrustTransaction(Request $r, int $id, LegalService $svc)
    {
        $data = $r->validate(['reason' => 'required|string|max:255']);
        $tx = $svc->rejectTrustTransaction($r->user(), $id, $data['reason']);

        return response()->json(['transaction' => $tx, 'message' => 'Trust payout request rejected.']);
    }

    public function saveTrustReconciliation(Request $r, LegalService $svc)
    {
        $data = $r->validate([
            'reconciliation_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'statement_date' => 'required|date',
            'bank_statement_balance' => 'required|numeric',
            'deposits_in_transit' => 'nullable|numeric|min:0',
            'unpresented_payments' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
        ]);

        $recon = $svc->saveTrustReconciliation($r->user(), $data);
        $msg = $recon->is_balanced
            ? "3-Way Trust Reconciliation for {$recon->reconciliation_month} CERTIFIED (Balanced ✓)."
            : "3-Way Trust Reconciliation saved as Draft — variance detected, resolve before certifying.";

        return response()->json(['reconciliation' => $recon, 'message' => $msg], 201);
    }

    public function markStatementDelivered(Request $r, int $id, LegalService $svc)
    {
        $matter = $svc->markStatementDelivered($r->user(), $id);

        return response()->json(['matter' => $matter, 'message' => 'By-Law 70E client statement delivery logged.']);
    }

    public function calculateTariff(Request $r, LegalService $svc)
    {
        $data = $r->validate([
            'tariff_type' => 'required|in:conveyancing_transfer,mortgage_bond,general_hourly',
            'property_value' => 'nullable|numeric|min:0',
            'hours' => 'nullable|numeric|min:0',
            'practitioner_tier' => 'nullable|in:senior_partner,partner,associate,articled_clerk',
            'vat_rate' => 'nullable|numeric|min:0|max:50',
        ]);

        return response()->json($svc->calculateLszTariff($data));
    }

    public function auditPackView(Request $r, LegalService $svc)
    {
        abort_unless($r->user()->canDo('legal.view'), 403);
        $dash = $svc->practiceDashboard($r->user());
        $company = Company::where('tenant_id', $r->user()->tenant_id)->first();

        return view('legal.audit-pack', [
            'company' => $company,
            'dash' => $dash,
        ]);
    }

    public function matterStatementView(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('legal.view'), 403);
        $matter = LegalMatter::where('tenant_id', $r->user()->tenant_id)->findOrFail($id);
        $company = Company::where('tenant_id', $r->user()->tenant_id)->first();
        $entries = LegalTimeEntry::where('tenant_id', $r->user()->tenant_id)->where('matter_id', $matter->id)->orderBy('entry_date')->get();
        $trusts = LegalTrustTransaction::where('tenant_id', $r->user()->tenant_id)->where('matter_id', $matter->id)->orderBy('id')->get();
        $trustBalance = $trusts->last()?->running_balance ?? 0;

        return view('legal.matter-statement', compact('matter', 'company', 'entries', 'trusts', 'trustBalance'));
    }

    // ---- BETTERLINK LEGAL AI ----
    public function aiData(Request $r, LegalService $svc)
    {
        return response()->json($svc->aiDashboard($r->user(), $r->integer('matter_id') ?: null));
    }

    public function uploadVaultDocument(Request $r, LegalService $svc)
    {
        $data = $r->validate([
            'matter_id' => 'required|integer',
            'title' => 'nullable|string|max:200',
            'document_type' => 'nullable|in:contract,pleading,deed,affidavit,correspondence,legislation,opinion',
            'pasted_text' => 'nullable|string|max:60000',
            'file' => 'nullable|file|max:12288',
        ]);

        $doc = $svc->uploadVaultDocument($r->user(), $data, $r->file('file'));

        return response()->json(['document' => $doc, 'message' => 'Document added to Matter Vault.'], 201);
    }

    public function destroyVaultDocument(Request $r, int $id, LegalService $svc)
    {
        $svc->deleteVaultDocument($r->user(), $id);

        return response()->json(['message' => 'Vault document deleted.']);
    }

    public function reviewVaultDocument(Request $r, int $id, LegalService $svc)
    {
        $doc = $svc->reviewVaultDocument($r->user(), $id);

        return response()->json(['document' => $doc, 'message' => 'AI Contract & Risk Review completed.']);
    }

    public function generateDraft(Request $r, LegalService $svc)
    {
        $data = $r->validate([
            'matter_id' => 'nullable|integer',
            'workflow_type' => 'required|string|max:40',
            'title' => 'nullable|string|max:200',
            'prompt' => 'required|string|max:8000',
        ]);

        $draft = $svc->generateAiDraft($r->user(), $data);

        return response()->json(['draft' => $draft, 'message' => 'Legal AI draft generated (Partner review required).'], 201);
    }

    public function updateDraft(Request $r, int $id, LegalService $svc)
    {
        $data = $r->validate([
            'title' => 'sometimes|string|max:200',
            'content' => 'sometimes|string',
            'status' => 'sometimes|in:draft,partner_reviewed,approved',
        ]);

        return response()->json(['draft' => $svc->updateDraft($r->user(), $id, $data), 'message' => 'Legal draft saved.']);
    }

    public function destroyDraft(Request $r, int $id, LegalService $svc)
    {
        $svc->deleteDraft($r->user(), $id);

        return response()->json(['message' => 'Legal draft deleted.']);
    }
}
