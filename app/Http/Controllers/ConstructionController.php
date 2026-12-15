<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\ConstructionHandover;
use App\Models\ConstructionIpc;
use App\Models\Project;
use App\Services\Suite\ConstructionService;
use Illuminate\Http\Request;

class ConstructionController
{
    public function qsData(Request $r, ConstructionService $svc)
    {
        return response()->json($svc->qsDashboard($r->user(), $r->integer('project_id') ?: null));
    }

    public function siteData(Request $r, ConstructionService $svc)
    {
        return response()->json($svc->siteDashboard($r->user(), $r->integer('project_id') ?: null));
    }

    public function pmData(Request $r, ConstructionService $svc)
    {
        return response()->json($svc->pmDashboard($r->user(), $r->integer('project_id') ?: null));
    }

    public function storeUnit(Request $r, ConstructionService $svc)
    {
        $data = $r->validate([
            'project_id' => 'required|integer',
            'code' => 'required|string|max:40',
            'name' => 'required|string|max:160',
            'unit_type' => 'nullable|in:house,block,stand,zone,road_section',
            'status' => 'nullable|string|max:24',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['unit' => $svc->storeUnit($r->user(), $data), 'message' => 'Unit / House added to project.'], 201);
    }

    public function storeSurvey(Request $r, ConstructionService $svc)
    {
        $data = $r->validate([
            'project_id' => 'required|integer',
            'unit_id' => 'nullable|integer',
            'survey_type' => 'nullable|string|max:40',
            'reference' => 'nullable|string|max:60',
            'title' => 'required|string|max:180',
            'surveyor_name' => 'nullable|string|max:120',
            'survey_date' => 'required|date',
            'findings' => 'nullable|string|max:2000',
            'status' => 'nullable|string|max:24',
        ]);

        return response()->json(['survey' => $svc->storeSurvey($r->user(), $data), 'message' => 'Survey recorded.'], 201);
    }

    public function storeBoqItem(Request $r, ConstructionService $svc)
    {
        $data = $r->validate([
            'project_id' => 'required|integer',
            'unit_id' => 'nullable|integer',
            'boq_type' => 'required|in:approved,provisional,variation',
            'section_code' => 'nullable|string|max:40',
            'item_code' => 'nullable|string|max:40',
            'description' => 'required|string|max:255',
            'unit_of_measure' => 'required|string|max:24',
            'budget_qty' => 'required|numeric|min:0',
            'unit_rate' => 'required|numeric|min:0',
            'inventory_variant_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['boq_item' => $svc->storeBoqItem($r->user(), $data), 'message' => 'BOQ item added.'], 201);
    }

    public function storeIpc(Request $r, ConstructionService $svc)
    {
        $data = $r->validate([
            'project_id' => 'required|integer',
            'certificate_number' => 'nullable|string|max:60',
            'valuation_date' => 'required|date',
            'period_from' => 'nullable|date',
            'period_to' => 'nullable|date',
            'previous_certified' => 'nullable|numeric|min:0',
            'gross_valuation' => 'nullable|numeric|min:0',
            'retention_percent' => 'nullable|numeric|min:0|max:50',
            'advance_recovery' => 'nullable|numeric|min:0',
            'vat_rate' => 'nullable|numeric|min:0|max:50',
            'line_measurements' => 'nullable|array',
            'certified_by' => 'nullable|string|max:120',
            'client_rep' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json(['ipc' => $svc->storeIpc($r->user(), $data), 'message' => 'Interim Payment Certificate (IPC) created.'], 201);
    }

    public function updateIpcStatus(Request $r, int $id, ConstructionService $svc)
    {
        $data = $r->validate(['status' => 'required|in:draft,certified,invoiced,paid']);

        return response()->json(['ipc' => $svc->updateIpcStatus($r->user(), $id, $data['status']), 'message' => 'IPC status updated.']);
    }

    public function ipcCertificateView(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('construction.view'), 403);
        $ipc = ConstructionIpc::where('tenant_id', $r->user()->tenant_id)->findOrFail($id);
        $project = Project::where('tenant_id', $r->user()->tenant_id)->find($ipc->project_id);
        $company = Company::where('tenant_id', $r->user()->tenant_id)->first();

        return view('construction.ipc-certificate', compact('ipc', 'project', 'company'));
    }

    public function tagWarehouse(Request $r, int $id, ConstructionService $svc)
    {
        $data = $r->validate([
            'warehouse_type' => 'required|in:main_store,site_store',
            'project_id' => 'nullable|integer',
        ]);

        return response()->json(['warehouse' => $svc->tagWarehouse($r->user(), $id, $data), 'message' => 'Store classification updated.']);
    }

    public function storeSiteIssue(Request $r, ConstructionService $svc)
    {
        $data = $r->validate([
            'project_id' => 'required|integer',
            'unit_id' => 'nullable|integer',
            'boq_item_id' => 'nullable|integer',
            'source_warehouse_id' => 'nullable|integer',
            'site_warehouse_id' => 'nullable|integer',
            'movement_type' => 'required|in:main_to_site,site_to_unit,return_to_store',
            'product_variant_id' => 'nullable|integer',
            'item_description' => 'required|string|max:200',
            'unit_of_measure' => 'required|string|max:24',
            'quantity' => 'required|numeric|gt:0',
            'unit_cost' => 'nullable|numeric|min:0',
            'issue_date' => 'required|date',
            'issued_by_name' => 'nullable|string|max:120',
            'received_by_name' => 'nullable|string|max:120',
            'reference' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['issue' => $svc->storeSiteIssue($r->user(), $data), 'message' => 'Material movement recorded & reconciled against BOQ.'], 201);
    }

    public function storeGanttTask(Request $r, ConstructionService $svc)
    {
        $data = $r->validate([
            'project_id' => 'required|integer',
            'unit_id' => 'nullable|integer',
            'wbs_code' => 'nullable|string|max:32',
            'title' => 'required|string|max:180',
            'phase' => 'nullable|string|max:60',
            'planned_start' => 'required|date',
            'planned_end' => 'required|date|after_or_equal:planned_start',
            'progress_percent' => 'nullable|integer|min:0|max:100',
            'is_critical' => 'nullable|boolean',
            'assigned_to' => 'nullable|string|max:120',
            'delay_reason' => 'nullable|string|max:255',
            'eot_days_claimed' => 'nullable|integer|min:0',
        ]);

        return response()->json(['task' => $svc->storeGanttTask($r->user(), $data), 'message' => 'Programme task added to Gantt chart.'], 201);
    }

    public function updateGanttTask(Request $r, int $id, ConstructionService $svc)
    {
        $data = $r->validate([
            'progress_percent' => 'sometimes|integer|min:0|max:100',
            'actual_start' => 'nullable|date',
            'actual_end' => 'nullable|date',
            'delay_reason' => 'nullable|string|max:255',
            'eot_days_claimed' => 'sometimes|integer|min:0',
            'status' => 'sometimes|in:not_started,in_progress,delayed,completed',
            'is_critical' => 'sometimes|boolean',
            'assigned_to' => 'nullable|string|max:120',
        ]);

        return response()->json(['task' => $svc->updateGanttTask($r->user(), $id, $data), 'message' => 'Gantt task updated.']);
    }

    public function storeRisk(Request $r, ConstructionService $svc)
    {
        $data = $r->validate([
            'project_id' => 'required|integer',
            'title' => 'required|string|max:180',
            'category' => 'nullable|string|max:40',
            'likelihood' => 'required|integer|min:1|max:5',
            'impact' => 'required|integer|min:1|max:5',
            'cost_exposure' => 'nullable|numeric|min:0',
            'schedule_impact_days' => 'nullable|integer|min:0',
            'mitigation_plan' => 'nullable|string|max:2000',
            'owner_name' => 'nullable|string|max:120',
            'status' => 'nullable|in:open,mitigating,closed',
        ]);

        return response()->json(['risk' => $svc->storeRisk($r->user(), $data), 'message' => 'Project risk logged.'], 201);
    }

    public function storeQaqc(Request $r, ConstructionService $svc)
    {
        $data = $r->validate([
            'project_id' => 'required|integer',
            'unit_id' => 'nullable|integer',
            'stage_name' => 'required|string|max:140',
            'inspection_type' => 'nullable|string|max:40',
            'inspection_date' => 'required|date',
            'inspector_name' => 'required|string|max:120',
            'result' => 'required|in:pass,conditional,fail',
            'signed_by' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json(['certificate' => $svc->storeQaqc($r->user(), $data), 'message' => 'QA/QC Certificate issued.'], 201);
    }

    public function storeSheq(Request $r, ConstructionService $svc)
    {
        $data = $r->validate([
            'project_id' => 'required|integer',
            'record_type' => 'required|in:hira_meeting,toolbox_talk,permit_to_work,incident,near_miss,sheq_audit',
            'title' => 'required|string|max:180',
            'record_date' => 'required|date',
            'conducted_by' => 'required|string|max:120',
            'attendees_count' => 'nullable|integer|min:0',
            'hazards_identified' => 'nullable|string|max:2000',
            'control_measures' => 'nullable|string|max:2000',
            'severity' => 'nullable|in:low,medium,high,critical',
            'nssa_reportable' => 'nullable|boolean',
            'status' => 'nullable|in:open,closed,approved',
        ]);

        return response()->json(['record' => $svc->storeSheq($r->user(), $data), 'message' => 'SHEQ / HIRA record saved.'], 201);
    }

    public function storeHandover(Request $r, ConstructionService $svc)
    {
        $data = $r->validate([
            'project_id' => 'required|integer',
            'unit_id' => 'nullable|integer',
            'handover_type' => 'required|in:practical_completion,sectional_handover,final_completion',
            'handover_date' => 'required|date',
            'dlp_months' => 'nullable|integer|min:0|max:60',
            'retention_release_amount' => 'nullable|numeric|min:0',
            'snag_items' => 'nullable|array',
            'client_representative' => 'nullable|string|max:120',
            'contractor_representative' => 'nullable|string|max:120',
            'status' => 'nullable|in:snagging,practical_issued,final_issued',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json(['handover' => $svc->storeHandover($r->user(), $data), 'message' => 'Handover certificate & DLP schedule saved.'], 201);
    }

    public function handoverCertificateView(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('construction.view'), 403);
        $handover = ConstructionHandover::where('tenant_id', $r->user()->tenant_id)->findOrFail($id);
        $project = Project::where('tenant_id', $r->user()->tenant_id)->find($handover->project_id);
        $company = Company::where('tenant_id', $r->user()->tenant_id)->first();

        return view('construction.handover-certificate', compact('handover', 'project', 'company'));
    }

    public function aiAdvisory(Request $r, ConstructionService $svc)
    {
        $data = $r->validate(['project_id' => 'required|integer']);

        return response()->json($svc->aiProjectAdvisory($r->user(), (int) $data['project_id']));
    }
}
