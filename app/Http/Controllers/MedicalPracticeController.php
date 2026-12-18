<?php

namespace App\Http\Controllers;

use App\Services\Suite\MedicalPracticeService;
use Illuminate\Http\Request;

class MedicalPracticeController extends Controller
{
    public function overview(MedicalPracticeService $service)
    {
        return response()->json(['data' => $service->overview()]);
    }

    public function storePatient(Request $request, MedicalPracticeService $service)
    {
        $data = $request->validate([
            'full_name' => 'required|string|max:140',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:140',
            'date_of_birth' => 'nullable|date',
            'gender' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:500',
            'medical_aid_society' => 'nullable|string|max:80',
            'medical_aid_number' => 'nullable|string|max:60',
            'medical_aid_suffix' => 'nullable|string|max:16',
            'allergies' => 'nullable|string|max:500',
            'chronic_conditions' => 'nullable|string|max:500',
            'next_of_kin' => 'nullable|string|max:140',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->createPatient($data), 'message' => 'Patient registered.']);
    }

    public function storeAppointment(Request $request, MedicalPracticeService $service)
    {
        $data = $request->validate([
            'patient_id' => 'required|integer',
            'clinician_name' => 'required|string|max:120',
            'visit_type' => 'required|string|max:40',
            'scheduled_at' => 'required|date',
            'address' => 'nullable|string|max:500',
            'callout_fee_usd' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->createAppointment($data), 'message' => 'Appointment / House call scheduled.']);
    }

    public function storeEncounter(Request $request, MedicalPracticeService $service)
    {
        $data = $request->validate([
            'patient_id' => 'required|integer',
            'appointment_id' => 'nullable|integer',
            'encounter_date' => 'nullable|date',
            'clinician_name' => 'required|string|max:120',
            'specialty' => 'required|string|max:40',
            'chief_complaint' => 'nullable|string|max:200',
            'procedure_code' => 'nullable|string|max:40',
            'procedure_name' => 'required|string|max:160',
            'procedure_fee_usd' => 'required|numeric|min:0',
            'callout_fee_usd' => 'nullable|numeric|min:0',
            'medical_aid_claim_usd' => 'nullable|numeric|min:0',
            'amount_paid_usd' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:40',
            'wound_site' => 'nullable|string|max:100',
            'wound_type' => 'nullable|string|max:80',
            'wound_length_cm' => 'nullable|numeric|min:0',
            'wound_width_cm' => 'nullable|numeric|min:0',
            'wound_depth_cm' => 'nullable|numeric|min:0',
            'wound_exudate' => 'nullable|string|max:60',
            'dressing_protocol' => 'nullable|string|max:500',
            'next_visit_date' => 'nullable|date',
            'photo_data_url' => 'nullable|string',
            'consumables' => 'nullable|array',
            'clinical_notes' => 'nullable|string|max:2000',
        ]);

        return response()->json(['data' => $service->recordEncounter($data), 'message' => 'Clinical encounter, consumables & billing saved.']);
    }

    public function updateClaimStatus(Request $request, int $id, MedicalPracticeService $service)
    {
        $data = $request->validate(['claim_status' => 'required|in:pending,submitted,paid,shortfall']);

        return response()->json(['data' => $service->settleMedicalAidClaim($id, $data['claim_status']), 'message' => 'Medical Aid claim status updated.']);
    }
}
