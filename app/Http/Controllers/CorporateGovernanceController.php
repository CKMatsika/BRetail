<?php

namespace App\Http\Controllers;

use App\Services\Suite\CorporateGovernanceService;
use Illuminate\Http\Request;

class CorporateGovernanceController
{
    public function data(Request $r, CorporateGovernanceService $svc)
    {
        return response()->json($svc->dashboard($r->user()));
    }

    public function saveRegister(Request $r, CorporateGovernanceService $svc, ?int $id = null)
    {
        $data = $r->validate([
            'register_type' => 'required|in:director,shareholder,beneficial_owner,company_officer,subsidiary',
            'full_name' => 'required|string|max:180',
            'id_or_reg_number' => 'nullable|string|max:80',
            'role_or_class' => 'nullable|string|max:120',
            'shareholding_count' => 'nullable|numeric|min:0',
            'shareholding_percent' => 'nullable|numeric|min:0|max:100',
            'appointed_on' => 'nullable|date',
            'resigned_on' => 'nullable|date',
            'status' => 'nullable|in:active,resigned,transferred',
            'managed_document_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:1500',
        ]);

        return response()->json(['register' => $svc->saveRegister($r->user(), $data, $id), 'message' => $id ? 'COBE register entry updated.' : 'COBE register entry added.'], $id ? 200 : 201);
    }

    public function deleteRegister(Request $r, int $id, CorporateGovernanceService $svc)
    {
        $svc->deleteRegister($r->user(), $id);

        return response()->json(['message' => 'COBE register entry deleted.']);
    }

    public function saveMeeting(Request $r, CorporateGovernanceService $svc, ?int $id = null)
    {
        $data = $r->validate([
            'meeting_type' => 'required|in:board,agm,egm,audit_risk,remco',
            'title' => 'required|string|max:200',
            'meeting_date' => 'required|date',
            'location_or_link' => 'nullable|string|max:180',
            'chairperson' => 'nullable|string|max:120',
            'quorum_met' => 'nullable|boolean',
            'attendees_summary' => 'nullable|string|max:255',
            'minutes_summary' => 'nullable|string|max:4000',
            'resolutions' => 'nullable|array',
            'status' => 'nullable|in:scheduled,held,minutes_approved',
            'managed_document_id' => 'nullable|integer',
        ]);

        return response()->json(['meeting' => $svc->saveMeeting($r->user(), $data, $id), 'message' => $id ? 'Meeting & resolutions updated.' : 'Board / AGM meeting scheduled.'], $id ? 200 : 201);
    }

    public function deleteMeeting(Request $r, int $id, CorporateGovernanceService $svc)
    {
        $svc->deleteMeeting($r->user(), $id);

        return response()->json(['message' => 'Meeting deleted.']);
    }

    public function saveContract(Request $r, CorporateGovernanceService $svc, ?int $id = null)
    {
        $data = $r->validate([
            'title' => 'required|string|max:200',
            'counterparty' => 'required|string|max:180',
            'contract_type' => 'required|in:supplier,client_sla,lease,loan_facility,joint_venture,employment,nda,insurance',
            'contract_value' => 'nullable|numeric|min:0',
            'start_date' => 'required|date',
            'expiry_date' => 'nullable|date|after_or_equal:start_date',
            'notice_days' => 'nullable|integer|min:0|max:365',
            'auto_renews' => 'nullable|boolean',
            'owner_name' => 'nullable|string|max:120',
            'approval_stage' => 'nullable|in:draft,legal_review,finance_review,ceo_approved,signed,expired,terminated',
            'managed_document_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json(['contract' => $svc->saveContract($r->user(), $data, $id), 'message' => $id ? 'Contract updated.' : 'Contract added to CLM register.'], $id ? 200 : 201);
    }

    public function deleteContract(Request $r, int $id, CorporateGovernanceService $svc)
    {
        $svc->deleteContract($r->user(), $id);

        return response()->json(['message' => 'Contract deleted.']);
    }

    public function saveBrief(Request $r, CorporateGovernanceService $svc, ?int $id = null)
    {
        $data = $r->validate([
            'law_firm_name' => 'required|string|max:180',
            'lead_counsel' => 'nullable|string|max:120',
            'matter_title' => 'required|string|max:200',
            'category' => 'nullable|in:litigation,corporate,labour,regulatory,conveyancing',
            'fee_budget' => 'nullable|numeric|min:0',
            'actual_billed' => 'nullable|numeric|min:0',
            'contingent_liability_provision' => 'nullable|numeric|min:0',
            'risk_rating' => 'nullable|in:low,medium,high',
            'status' => 'nullable|in:active,settled,closed',
            'managed_document_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json(['brief' => $svc->saveBrief($r->user(), $data, $id), 'message' => $id ? 'External counsel brief updated.' : 'External counsel brief logged.'], $id ? 200 : 201);
    }

    public function deleteBrief(Request $r, int $id, CorporateGovernanceService $svc)
    {
        $svc->deleteBrief($r->user(), $id);

        return response()->json(['message' => 'External counsel brief deleted.']);
    }
}
