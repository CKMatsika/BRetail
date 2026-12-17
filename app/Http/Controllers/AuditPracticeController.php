<?php

namespace App\Http\Controllers;

use App\Services\Suite\AuditPracticeService;
use Illuminate\Http\Request;

class AuditPracticeController
{
    public function __construct(private readonly AuditPracticeService $service) {}

    public function practiceData(Request $r)
    {
        abort_unless($r->user()->canDo('audit_practice.view'), 403);

        return response()->json($this->service->practiceDashboard($r->user()));
    }

    public function internalData(Request $r)
    {
        abort_unless($r->user()->canDo('internal_audit.view'), 403);

        return response()->json($this->service->internalAuditDashboard($r->user()));
    }

    public function saveClient(Request $r)
    {
        abort_unless($r->user()->canDo('audit_practice.manage'), 403);
        $data = $r->validate([
            'client_name' => 'required|string|max:160',
            'bp_number' => 'nullable|string|max:60',
            'vat_number' => 'nullable|string|max:60',
            'service_scope' => 'nullable|string|max:40',
            'financial_year_end' => 'nullable|string|max:20',
            'partner_in_charge' => 'nullable|string|max:120',
            'vat_filing_status' => 'nullable|string|max:30',
            'qpd_status' => 'nullable|string|max:30',
            'monthly_close_status' => 'nullable|string|max:30',
            'auditor_portal_url' => 'nullable|string|max:255',
            'annual_retainer_usd' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json([
            'client' => $this->service->saveClient($r->user(), $data),
            'dashboard' => $this->service->practiceDashboard($r->user()),
        ], 201);
    }

    public function createEngagement(Request $r)
    {
        abort_unless($r->user()->canDo('audit_practice.manage') || $r->user()->canDo('internal_audit.manage'), 403);
        $data = $r->validate([
            'practice_client_id' => 'nullable|integer',
            'audit_type' => 'nullable|in:external_isa,internal_risk,forensic,tax_health',
            'client_or_unit_name' => 'required|string|max:160',
            'fiscal_year' => 'nullable|string|max:20',
            'lead_partner' => 'nullable|string|max:120',
            'audit_manager' => 'nullable|string|max:120',
            'independence_confirmed' => 'nullable|boolean',
            'materiality_basis' => 'nullable|in:pbt_5pct,revenue_1pct,assets_1pct',
            'benchmark_amount_usd' => 'nullable|numeric|min:0',
            'stage' => 'nullable|string|max:30',
        ]);

        $eng = $this->service->createEngagement($r->user(), $data);
        $isInternal = in_array($eng->audit_type, ['internal_risk', 'forensic'], true) && $r->boolean('internal_view');

        return response()->json([
            'engagement' => $eng,
            'dashboard' => $isInternal
                ? $this->service->internalAuditDashboard($r->user())
                : $this->service->practiceDashboard($r->user()),
        ], 201);
    }

    public function saveWorkingPaper(Request $r)
    {
        abort_unless($r->user()->canDo('audit_practice.manage') || $r->user()->canDo('internal_audit.manage'), 403);
        $data = $r->validate([
            'engagement_id' => 'required|integer',
            'wp_ref' => 'nullable|string|max:30',
            'section' => 'required|string|max:60',
            'title' => 'required|string|max:180',
            'isa_reference' => 'nullable|string|max:40',
            'test_result' => 'nullable|in:in_progress,pass,exception,reviewed',
            'sample_size' => 'nullable|integer|min:0',
            'sample_value_usd' => 'nullable|numeric|min:0',
            'procedures_and_conclusion' => 'nullable|string|max:4000',
        ]);

        return response()->json([
            'working_paper' => $this->service->saveWorkingPaper($r->user(), $data),
            'dashboard' => $r->boolean('internal_view')
                ? $this->service->internalAuditDashboard($r->user())
                : $this->service->practiceDashboard($r->user()),
        ], 201);
    }

    public function savePbc(Request $r)
    {
        abort_unless($r->user()->canDo('audit_practice.manage'), 403);
        $data = $r->validate([
            'engagement_id' => 'required|integer',
            'item_title' => 'required|string|max:180',
            'requested_from' => 'nullable|string|max:120',
            'due_date' => 'nullable|date',
            'status' => 'nullable|in:requested,provided,accepted,overdue',
            'client_notes' => 'nullable|string|max:2000',
        ]);

        return response()->json([
            'pbc' => $this->service->savePbcRequest($r->user(), $data),
            'dashboard' => $this->service->practiceDashboard($r->user()),
        ], 201);
    }

    public function updatePbc(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('audit_practice.manage'), 403);
        $data = $r->validate(['status' => 'required|in:requested,provided,accepted,overdue']);

        return response()->json([
            'pbc' => $this->service->updatePbcStatus($r->user(), $id, $data['status']),
            'dashboard' => $this->service->practiceDashboard($r->user()),
        ]);
    }

    public function saveAdjustment(Request $r)
    {
        abort_unless($r->user()->canDo('audit_practice.manage'), 403);
        $data = $r->validate([
            'engagement_id' => 'required|integer',
            'adjustment_type' => 'required|in:aaje,sum',
            'debit_account' => 'required|string|max:120',
            'credit_account' => 'required|string|max:120',
            'amount_usd' => 'required|numeric|min:0.01',
            'status' => 'nullable|in:proposed,accepted,waived_immaterial',
            'rationale' => 'nullable|string|max:2000',
        ]);

        return response()->json([
            'adjustment' => $this->service->saveAdjustment($r->user(), $data),
            'dashboard' => $this->service->practiceDashboard($r->user()),
        ], 201);
    }

    public function saveFinding(Request $r)
    {
        abort_unless($r->user()->canDo('audit_practice.manage') || $r->user()->canDo('internal_audit.manage'), 403);
        $data = $r->validate([
            'engagement_id' => 'nullable|integer',
            'audit_stream' => 'nullable|in:internal,external',
            'department_or_area' => 'required|string|max:100',
            'title' => 'required|string|max:180',
            'severity' => 'required|in:critical,high,medium,low',
            'criteria' => 'nullable|string|max:2000',
            'condition_detail' => 'nullable|string|max:2000',
            'root_cause' => 'nullable|string|max:2000',
            'impact_effect' => 'nullable|string|max:2000',
            'recommendation' => 'nullable|string|max:2000',
            'management_response' => 'nullable|string|max:2000',
            'action_owner' => 'nullable|string|max:120',
            'remediation_due_date' => 'nullable|date',
            'is_repeat_finding' => 'nullable|boolean',
        ]);

        $finding = $this->service->saveFinding($r->user(), $data);

        return response()->json([
            'finding' => $finding,
            'dashboard' => ($finding->audit_stream === 'internal')
                ? $this->service->internalAuditDashboard($r->user())
                : $this->service->practiceDashboard($r->user()),
        ], 201);
    }

    public function updateFinding(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('audit_practice.manage') || $r->user()->canDo('internal_audit.manage'), 403);
        $data = $r->validate([
            'status' => 'required|in:open,in_progress,remediated,overdue',
            'management_response' => 'nullable|string|max:2000',
        ]);

        $finding = $this->service->updateFindingStatus($r->user(), $id, $data);

        return response()->json([
            'finding' => $finding,
            'dashboard' => ($finding->audit_stream === 'internal')
                ? $this->service->internalAuditDashboard($r->user())
                : $this->service->practiceDashboard($r->user()),
        ]);
    }

    public function runAiForensicScan(Request $r)
    {
        abort_unless(
            $r->user()->canDo('accounting.view')
            || $r->user()->canDo('audit_practice.view')
            || $r->user()->canDo('internal_audit.view'),
            403
        );
        $from = $r->query('from') ?: $r->input('from');
        $to = $r->query('to') ?: $r->input('to');

        return response()->json($this->service->runForensicGlScan($r->user()->tenant_id, $from, $to, true));
    }

    public function draftManagementLetter(Request $r, int $engagementId)
    {
        abort_unless($r->user()->canDo('audit_practice.manage'), 403);

        return response()->json($this->service->draftAiManagementLetter($r->user(), $engagementId));
    }

    public function issueAuditorPass(Request $r)
    {
        abort_unless(
            $r->user()->canDo('accounting.manage')
            || $r->user()->canDo('audit_practice.manage')
            || $r->user()->canDo('internal_audit.manage'),
            403
        );
        $data = $r->validate([
            'auditor_firm_name' => 'required|string|max:160',
            'auditor_name' => 'required|string|max:120',
            'auditor_email' => 'nullable|email|max:160',
            'fiscal_year' => 'nullable|string|max:20',
            'valid_days' => 'nullable|integer|min:1|max:90',
        ]);

        $pass = $this->service->issueAuditorPass($r->user(), $data);

        return response()->json([
            'pass' => $pass,
            'portal_url' => url("/auditor-portal/{$pass->access_token}"),
        ], 201);
    }

    public function revokeAuditorPass(Request $r, int $id)
    {
        abort_unless(
            $r->user()->canDo('accounting.manage')
            || $r->user()->canDo('audit_practice.manage')
            || $r->user()->canDo('internal_audit.manage'),
            403
        );

        return response()->json(['pass' => $this->service->revokeAuditorPass($r->user(), $id)]);
    }
}
