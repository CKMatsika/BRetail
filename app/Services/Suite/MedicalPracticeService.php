<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Models\ProductVariant;
use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MedicalPracticeService
{
    private function tenantId(): int
    {
        return app(TenantContext::class)->requireId();
    }

    public function slugForTenant(int $tenantId): string
    {
        $company = Company::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
        $base = Str::slug($company?->name ?? 'clinic');

        return ($base ?: 'clinic').'-'.$tenantId;
    }

    public function overview(?int $tenantIdOverride = null): array
    {
        $tid = $tenantIdOverride ?? $this->tenantId();

        $patients = DB::table('clinic_patients')->where('tenant_id', $tid)->orderBy('full_name')->get();
        $appointments = DB::table('clinic_appointments')
            ->leftJoin('clinic_patients', 'clinic_appointments.patient_id', '=', 'clinic_patients.id')
            ->where('clinic_appointments.tenant_id', $tid)
            ->select('clinic_appointments.*', 'clinic_patients.full_name as patient_name', 'clinic_patients.phone as patient_phone', 'clinic_patients.medical_aid_society')
            ->orderByDesc('clinic_appointments.scheduled_at')
            ->limit(100)
            ->get();

        $encounters = DB::table('clinic_encounters')
            ->leftJoin('clinic_patients', 'clinic_encounters.patient_id', '=', 'clinic_patients.id')
            ->where('clinic_encounters.tenant_id', $tid)
            ->select('clinic_encounters.*', 'clinic_patients.full_name as patient_name', 'clinic_patients.phone as patient_phone', 'clinic_patients.medical_aid_society')
            ->orderByDesc('clinic_encounters.encounter_date')
            ->orderByDesc('clinic_encounters.id')
            ->limit(100)
            ->get()
            ->map(function ($e) {
                $e->consumables = $e->consumables_json ? json_decode($e->consumables_json, true) : [];

                return $e;
            });

        $consumablesCatalog = ProductVariant::withoutGlobalScopes()
            ->with('product:id,name,item_type')
            ->where('tenant_id', $tid)
            ->where('active', true)
            ->orderBy('sku')
            ->limit(200)
            ->get(['id', 'product_id', 'name', 'sku', 'selling_price']);

        $totalBilled = round((float) $encounters->sum('total_bill_usd'), 2);
        $totalCollected = round((float) $encounters->sum('amount_paid_usd'), 2);
        $pendingClaims = round((float) $encounters->whereIn('claim_status', ['pending', 'submitted'])->sum('medical_aid_claim_usd'), 2);
        $houseCallsCount = $appointments->where('visit_type', 'house_call')->whereIn('status', ['scheduled', 'en_route', 'in_progress'])->count();

        return [
            'kpis' => [
                'patients_count' => $patients->count(),
                'upcoming_house_calls' => $houseCallsCount,
                'encounters_count' => $encounters->count(),
                'total_billed_usd' => $totalBilled,
                'total_collected_usd' => $totalCollected,
                'pending_medical_aid_usd' => $pendingClaims,
            ],
            'mobile_app_url' => url('/clinic-app/'.$this->slugForTenant($tid)),
            'patients' => $patients,
            'appointments' => $appointments,
            'encounters' => $encounters,
            'consumables_catalog' => $consumablesCatalog,
        ];
    }

    public function createPatient(array $input, ?int $tenantIdOverride = null): object
    {
        $tid = $tenantIdOverride ?? $this->tenantId();
        $code = ! empty($input['patient_code'])
            ? strtoupper(trim($input['patient_code']))
            : 'PT-'.str_pad((string) (DB::table('clinic_patients')->where('tenant_id', $tid)->count() + 1), 4, '0', STR_PAD_LEFT);

        $id = DB::table('clinic_patients')->insertGetId([
            'tenant_id' => $tid,
            'patient_code' => $code,
            'full_name' => trim($input['full_name']),
            'phone' => $input['phone'] ?? null,
            'email' => $input['email'] ?? null,
            'date_of_birth' => $input['date_of_birth'] ?? null,
            'gender' => $input['gender'] ?? null,
            'address' => $input['address'] ?? null,
            'medical_aid_society' => $input['medical_aid_society'] ?? null,
            'medical_aid_number' => $input['medical_aid_number'] ?? null,
            'medical_aid_suffix' => $input['medical_aid_suffix'] ?? null,
            'allergies' => $input['allergies'] ?? null,
            'chronic_conditions' => $input['chronic_conditions'] ?? null,
            'next_of_kin' => $input['next_of_kin'] ?? null,
            'notes' => $input['notes'] ?? null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (! $tenantIdOverride) {
            Audit::record('medical.patient_created', (string) $id, ['code' => $code]);
        }

        return DB::table('clinic_patients')->where('id', $id)->first();
    }

    public function createAppointment(array $input, ?int $tenantIdOverride = null): object
    {
        $tid = $tenantIdOverride ?? $this->tenantId();
        $id = DB::table('clinic_appointments')->insertGetId([
            'tenant_id' => $tid,
            'patient_id' => (int) $input['patient_id'],
            'clinician_name' => trim($input['clinician_name'] ?? 'Lead Clinician'),
            'visit_type' => $input['visit_type'] ?? 'house_call',
            'scheduled_at' => $input['scheduled_at'],
            'address' => $input['address'] ?? null,
            'callout_fee_usd' => (float) ($input['callout_fee_usd'] ?? 0),
            'status' => 'scheduled',
            'notes' => $input['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('clinic_appointments')->where('id', $id)->first();
    }

    public function recordEncounter(array $input, ?int $tenantIdOverride = null): object
    {
        $tid = $tenantIdOverride ?? $this->tenantId();

        $consumables = [];
        $consumablesTotal = 0.0;
        foreach ($input['consumables'] ?? [] as $item) {
            $qty = (float) ($item['quantity'] ?? 0);
            $unitPrice = (float) ($item['unit_price'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $lineTotal = round($qty * $unitPrice, 2);
            $consumablesTotal += $lineTotal;
            $consumables[] = [
                'variant_id' => ! empty($item['variant_id']) ? (int) $item['variant_id'] : null,
                'name' => (string) ($item['name'] ?? 'Consumable'),
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'total' => $lineTotal,
            ];
        }

        $procedureFee = (float) ($input['procedure_fee_usd'] ?? 0);
        $calloutFee = (float) ($input['callout_fee_usd'] ?? 0);
        $totalBill = round($procedureFee + $calloutFee + $consumablesTotal, 2);
        $medAidClaim = min($totalBill, max(0, (float) ($input['medical_aid_claim_usd'] ?? 0)));
        $patientCopay = round(max(0, $totalBill - $medAidClaim), 2);
        $amountPaid = min($totalBill, max(0, (float) ($input['amount_paid_usd'] ?? $patientCopay)));
        $claimStatus = $medAidClaim > 0 ? ($input['claim_status'] ?? 'pending') : 'none';

        return DB::transaction(function () use (
            $tid,
            $input,
            $consumables,
            $consumablesTotal,
            $procedureFee,
            $calloutFee,
            $totalBill,
            $medAidClaim,
            $patientCopay,
            $amountPaid,
            $claimStatus,
            $tenantIdOverride
        ) {
            $id = DB::table('clinic_encounters')->insertGetId([
                'tenant_id' => $tid,
                'patient_id' => (int) $input['patient_id'],
                'appointment_id' => ! empty($input['appointment_id']) ? (int) $input['appointment_id'] : null,
                'encounter_date' => $input['encounter_date'] ?? AccountingLedger::today(),
                'clinician_name' => trim($input['clinician_name'] ?? 'Lead Clinician'),
                'specialty' => $input['specialty'] ?? 'wound_care',
                'chief_complaint' => $input['chief_complaint'] ?? null,
                'procedure_code' => $input['procedure_code'] ?? null,
                'procedure_name' => trim($input['procedure_name']),
                'procedure_fee_usd' => $procedureFee,
                'callout_fee_usd' => $calloutFee,
                'consumables_total_usd' => round($consumablesTotal, 2),
                'total_bill_usd' => $totalBill,
                'medical_aid_claim_usd' => $medAidClaim,
                'patient_copay_usd' => $patientCopay,
                'amount_paid_usd' => $amountPaid,
                'payment_method' => $input['payment_method'] ?? 'cash',
                'claim_status' => $claimStatus,
                'wound_site' => $input['wound_site'] ?? null,
                'wound_type' => $input['wound_type'] ?? null,
                'wound_length_cm' => isset($input['wound_length_cm']) && $input['wound_length_cm'] !== '' ? (float) $input['wound_length_cm'] : null,
                'wound_width_cm' => isset($input['wound_width_cm']) && $input['wound_width_cm'] !== '' ? (float) $input['wound_width_cm'] : null,
                'wound_depth_cm' => isset($input['wound_depth_cm']) && $input['wound_depth_cm'] !== '' ? (float) $input['wound_depth_cm'] : null,
                'wound_exudate' => $input['wound_exudate'] ?? null,
                'dressing_protocol' => $input['dressing_protocol'] ?? null,
                'next_visit_date' => $input['next_visit_date'] ?? null,
                'photo_data_url' => $input['photo_data_url'] ?? null,
                'consumables_json' => json_encode($consumables),
                'clinical_notes' => $input['clinical_notes'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (! empty($input['appointment_id'])) {
                DB::table('clinic_appointments')
                    ->where('tenant_id', $tid)
                    ->where('id', (int) $input['appointment_id'])
                    ->update(['status' => 'completed', 'updated_at' => now()]);
            }

            if (! $tenantIdOverride) {
                Audit::record('medical.encounter_recorded', (string) $id, [
                    'procedure' => $input['procedure_name'],
                    'total_bill_usd' => $totalBill,
                    'med_aid_usd' => $medAidClaim,
                ]);
            }

            return DB::table('clinic_encounters')->where('id', $id)->first();
        });
    }

    public function settleMedicalAidClaim(int $encounterId, string $status): object
    {
        $tid = $this->tenantId();
        $enc = DB::table('clinic_encounters')->where('tenant_id', $tid)->where('id', $encounterId)->first();
        abort_unless($enc, 404);

        $paid = $status === 'paid'
            ? round((float) $enc->patient_copay_usd + (float) $enc->medical_aid_claim_usd, 2)
            : (float) $enc->amount_paid_usd;

        DB::table('clinic_encounters')->where('id', $encounterId)->update([
            'claim_status' => $status,
            'amount_paid_usd' => $paid,
            'updated_at' => now(),
        ]);

        return DB::table('clinic_encounters')->where('id', $encounterId)->first();
    }
}
