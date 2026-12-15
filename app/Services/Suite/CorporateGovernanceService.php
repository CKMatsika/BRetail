<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Models\ComplianceDocument;
use App\Models\CorporateContract;
use App\Models\ExternalCounselBrief;
use App\Models\GovernanceMeeting;
use App\Models\GovernanceRegister;
use App\Models\ManagedDocument;
use App\Models\User;
use App\Services\Audit;
use Carbon\Carbon;

final class CorporateGovernanceService
{
    private function permit(User $user, string $permission): void
    {
        abort_unless($user->canDo($permission), 403, 'Insufficient permissions for Corporate Governance.');
    }

    public function dashboard(User $user): array
    {
        $this->permit($user, 'governance.view');
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';
        $today = now()->startOfDay();

        $registers = GovernanceRegister::where('tenant_id', $user->tenant_id)->orderBy('register_type')->orderBy('full_name')->get();
        $meetings = GovernanceMeeting::where('tenant_id', $user->tenant_id)->orderByDesc('meeting_date')->get();
        $rawContracts = CorporateContract::where('tenant_id', $user->tenant_id)->orderBy('expiry_date')->get();
        $briefs = ExternalCounselBrief::where('tenant_id', $user->tenant_id)->orderByDesc('id')->get();

        // Bridge to Document Management Hub (no duplicate uploads!)
        $managedDocs = ManagedDocument::where('tenant_id', $user->tenant_id)
            ->orderByDesc('id')
            ->limit(150)
            ->get(['id', 'title', 'original_filename', 'detected_type', 'created_at']);
        $docMap = $managedDocs->keyBy('id');

        // Enrich contracts with Renewal & Expiry Radar alerts
        $contracts = [];
        $expiringSoonCount = 0;
        $expiredCount = 0;
        foreach ($rawContracts as $c) {
            $daysLeft = $c->expiry_date ? (int) $today->diffInDays(Carbon::parse($c->expiry_date)->startOfDay(), false) : null;
            $renewalAlert = 'ok';
            if ($daysLeft !== null && ! in_array($c->approval_stage, ['terminated', 'expired'], true)) {
                if ($daysLeft < 0) {
                    $renewalAlert = 'expired';
                    $expiredCount++;
                } elseif ($daysLeft <= (int) $c->notice_days) {
                    $renewalAlert = 'renewal_window';
                    $expiringSoonCount++;
                }
            }
            $linkedDoc = $c->managed_document_id ? $docMap->get($c->managed_document_id) : null;
            $contracts[] = [
                ...$c->toArray(),
                'days_to_expiry' => $daysLeft,
                'renewal_alert' => $renewalAlert,
                'linked_document_title' => $linkedDoc?->title ?: $linkedDoc?->original_filename,
            ];
        }

        // Bridge to Compliance Vault (ZIMRA, PRAZ, CR6, NSSA certificates)
        $complianceActive = ComplianceDocument::where('tenant_id', $user->tenant_id)->where('is_active', true)->get();
        $complianceExpiring = $complianceActive->filter(fn ($d) => in_array($d->calculateComputedStatus(), ['expiring_soon', 'expired'], true))->count();

        $totalExternalBudget = round((float) $briefs->where('status', 'active')->sum('fee_budget'), 2);
        $totalExternalActual = round((float) $briefs->where('status', 'active')->sum('actual_billed'), 2);
        $totalProvisions = round((float) $briefs->where('status', 'active')->sum('contingent_liability_provision'), 2);

        return [
            'currency' => $currency,
            'registers' => $registers->map(fn ($r) => [
                ...$r->toArray(),
                'linked_document_title' => $r->managed_document_id ? ($docMap->get($r->managed_document_id)?->title ?: $docMap->get($r->managed_document_id)?->original_filename) : null,
            ])->all(),
            'meetings' => $meetings->map(fn ($m) => [
                ...$m->toArray(),
                'linked_document_title' => $m->managed_document_id ? ($docMap->get($m->managed_document_id)?->title ?: $docMap->get($m->managed_document_id)?->original_filename) : null,
            ])->all(),
            'contracts' => $contracts,
            'briefs' => $briefs->map(fn ($b) => [
                ...$b->toArray(),
                'over_budget' => (float) $b->fee_budget > 0 && (float) $b->actual_billed > (float) $b->fee_budget,
                'linked_document_title' => $b->managed_document_id ? ($docMap->get($b->managed_document_id)?->title ?: $docMap->get($b->managed_document_id)?->original_filename) : null,
            ])->all(),
            'managed_documents' => $managedDocs->all(),
            'summary' => [
                'active_directors' => $registers->where('register_type', 'director')->where('status', 'active')->count(),
                'shareholders_count' => $registers->where('register_type', 'shareholder')->where('status', 'active')->count(),
                'ubo_count' => $registers->where('register_type', 'beneficial_owner')->where('status', 'active')->count(),
                'contracts_expiring_soon' => $expiringSoonCount,
                'contracts_expired' => $expiredCount,
                'compliance_certs_active' => $complianceActive->count(),
                'compliance_certs_attention' => $complianceExpiring,
                'external_legal_budget' => $totalExternalBudget,
                'external_legal_actual' => $totalExternalActual,
                'contingent_provisions' => $totalProvisions,
            ],
        ];
    }

    // ---- COBE REGISTERS CRUD ----
    public function saveRegister(User $user, array $data, ?int $id = null): GovernanceRegister
    {
        $this->permit($user, 'governance.manage');
        $payload = [
            'tenant_id' => $user->tenant_id,
            'register_type' => $data['register_type'] ?? 'director',
            'full_name' => $data['full_name'],
            'id_or_reg_number' => $data['id_or_reg_number'] ?? null,
            'role_or_class' => $data['role_or_class'] ?? null,
            'shareholding_count' => (float) ($data['shareholding_count'] ?? 0),
            'shareholding_percent' => (float) ($data['shareholding_percent'] ?? 0),
            'appointed_on' => $data['appointed_on'] ?? null,
            'resigned_on' => $data['resigned_on'] ?? null,
            'status' => $data['status'] ?? 'active',
            'managed_document_id' => $data['managed_document_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
        if ($id) {
            $row = GovernanceRegister::where('tenant_id', $user->tenant_id)->findOrFail($id);
            $row->update($payload);

            return $row->fresh();
        }

        return GovernanceRegister::create($payload);
    }

    public function deleteRegister(User $user, int $id): void
    {
        $this->permit($user, 'governance.manage');
        GovernanceRegister::where('tenant_id', $user->tenant_id)->findOrFail($id)->delete();
    }

    // ---- BOARD MEETINGS & RESOLUTIONS CRUD ----
    public function saveMeeting(User $user, array $data, ?int $id = null): GovernanceMeeting
    {
        $this->permit($user, 'governance.manage');
        $payload = [
            'tenant_id' => $user->tenant_id,
            'meeting_type' => $data['meeting_type'] ?? 'board',
            'title' => $data['title'],
            'meeting_date' => $data['meeting_date'],
            'location_or_link' => $data['location_or_link'] ?? null,
            'chairperson' => $data['chairperson'] ?? null,
            'quorum_met' => array_key_exists('quorum_met', $data) ? (bool) $data['quorum_met'] : true,
            'attendees_summary' => $data['attendees_summary'] ?? null,
            'minutes_summary' => $data['minutes_summary'] ?? null,
            'resolutions' => is_array($data['resolutions'] ?? null) ? $data['resolutions'] : [],
            'status' => $data['status'] ?? 'scheduled',
            'managed_document_id' => $data['managed_document_id'] ?? null,
        ];
        if ($id) {
            $row = GovernanceMeeting::where('tenant_id', $user->tenant_id)->findOrFail($id);
            $row->update($payload);

            return $row->fresh();
        }

        return GovernanceMeeting::create($payload);
    }

    public function deleteMeeting(User $user, int $id): void
    {
        $this->permit($user, 'governance.manage');
        GovernanceMeeting::where('tenant_id', $user->tenant_id)->findOrFail($id)->delete();
    }

    // ---- CONTRACTS (CLM) CRUD ----
    public function saveContract(User $user, array $data, ?int $id = null): CorporateContract
    {
        $this->permit($user, 'governance.manage');
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';
        $seq = CorporateContract::where('tenant_id', $user->tenant_id)->count() + 1;

        $payload = [
            'tenant_id' => $user->tenant_id,
            'contract_number' => $data['contract_number'] ?? sprintf('CTR-%s-%03d', now()->format('Y'), $seq),
            'title' => $data['title'],
            'counterparty' => $data['counterparty'],
            'contract_type' => $data['contract_type'] ?? 'supplier',
            'currency' => $data['currency'] ?? $currency,
            'contract_value' => (float) ($data['contract_value'] ?? 0),
            'start_date' => $data['start_date'],
            'expiry_date' => $data['expiry_date'] ?? null,
            'notice_days' => (int) ($data['notice_days'] ?? 60),
            'auto_renews' => (bool) ($data['auto_renews'] ?? false),
            'owner_name' => $data['owner_name'] ?? $user->name,
            'approval_stage' => $data['approval_stage'] ?? 'draft',
            'managed_document_id' => $data['managed_document_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        if ($id) {
            $row = CorporateContract::where('tenant_id', $user->tenant_id)->findOrFail($id);
            unset($payload['contract_number']);
            $row->update($payload);
            Audit::record('governance.contract_updated', (string) $row->id, ['stage' => $row->approval_stage]);

            return $row->fresh();
        }

        $row = CorporateContract::create($payload);
        Audit::record('governance.contract_created', (string) $row->id, ['number' => $row->contract_number]);

        return $row;
    }

    public function deleteContract(User $user, int $id): void
    {
        $this->permit($user, 'governance.manage');
        CorporateContract::where('tenant_id', $user->tenant_id)->findOrFail($id)->delete();
    }

    // ---- EXTERNAL COUNSEL BRIEFS & SPEND CRUD ----
    public function saveBrief(User $user, array $data, ?int $id = null): ExternalCounselBrief
    {
        $this->permit($user, 'governance.manage');
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';
        $seq = ExternalCounselBrief::where('tenant_id', $user->tenant_id)->count() + 1;

        $payload = [
            'tenant_id' => $user->tenant_id,
            'brief_number' => $data['brief_number'] ?? sprintf('EXT-%s-%03d', now()->format('Y'), $seq),
            'law_firm_name' => $data['law_firm_name'],
            'lead_counsel' => $data['lead_counsel'] ?? null,
            'matter_title' => $data['matter_title'],
            'category' => $data['category'] ?? 'litigation',
            'currency' => $data['currency'] ?? $currency,
            'fee_budget' => (float) ($data['fee_budget'] ?? 0),
            'actual_billed' => (float) ($data['actual_billed'] ?? 0),
            'contingent_liability_provision' => (float) ($data['contingent_liability_provision'] ?? 0),
            'risk_rating' => $data['risk_rating'] ?? 'medium',
            'status' => $data['status'] ?? 'active',
            'managed_document_id' => $data['managed_document_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        if ($id) {
            $row = ExternalCounselBrief::where('tenant_id', $user->tenant_id)->findOrFail($id);
            unset($payload['brief_number']);
            $row->update($payload);

            return $row->fresh();
        }

        return ExternalCounselBrief::create($payload);
    }

    public function deleteBrief(User $user, int $id): void
    {
        $this->permit($user, 'governance.manage');
        ExternalCounselBrief::where('tenant_id', $user->tenant_id)->findOrFail($id)->delete();
    }
}
