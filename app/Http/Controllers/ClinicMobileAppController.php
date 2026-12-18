<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\Suite\MedicalPracticeService;
use Illuminate\Http\Request;

class ClinicMobileAppController extends Controller
{
    private function resolveTenant(string $slug): array
    {
        if (! preg_match('/-(\d+)$/', $slug, $m)) {
            abort(404, 'Clinic mobile workspace not found.');
        }
        $tenantId = (int) $m[1];
        $company = Company::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
        if (! $company) {
            abort(404, 'Clinic mobile workspace not found.');
        }

        app(\App\Services\TenantContext::class)->id = $tenantId;

        return [$tenantId, $company];
    }

    public function show(string $slug)
    {
        [$tenantId, $company] = $this->resolveTenant($slug);

        return view('clinic-app', [
            'slug' => $slug,
            'companyName' => $company->name,
            'currency' => $company->base_currency ?: 'USD',
            'logoUrl' => $company->logo_url,
        ]);
    }

    public function bootstrap(string $slug, MedicalPracticeService $service)
    {
        [$tenantId] = $this->resolveTenant($slug);

        return response()->json(['data' => $service->overview($tenantId)]);
    }

    public function recordHouseCall(Request $request, string $slug, MedicalPracticeService $service)
    {
        [$tenantId] = $this->resolveTenant($slug);
        $data = $request->validate([
            'patient_id' => 'required|integer',
            'appointment_id' => 'nullable|integer',
            'clinician_name' => 'required|string|max:120',
            'specialty' => 'nullable|string|max:40',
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

        $enc = $service->recordEncounter($data, $tenantId);

        return response()->json(['data' => $enc, 'message' => 'House call recorded, invoice generated & synced!']);
    }

    public function createPatient(Request $request, string $slug, MedicalPracticeService $service)
    {
        [$tenantId] = $this->resolveTenant($slug);
        $data = $request->validate([
            'full_name' => 'required|string|max:140',
            'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:500',
            'medical_aid_society' => 'nullable|string|max:80',
            'medical_aid_number' => 'nullable|string|max:60',
            'allergies' => 'nullable|string|max:500',
        ]);

        return response()->json(['data' => $service->createPatient($data, $tenantId), 'message' => 'Patient added.']);
    }
}
