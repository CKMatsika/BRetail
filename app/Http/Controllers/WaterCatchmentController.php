<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\Suite\WaterCatchmentPhase2Service;
use App\Services\Suite\WaterCatchmentPhase3Service;
use App\Services\Suite\WaterCatchmentService;
use App\Services\TenantContext;
use Illuminate\Http\Request;

class WaterCatchmentController extends Controller
{
    public function overview(WaterCatchmentService $service)
    {
        return response()->json(['data' => $service->overview()]);
    }

    public function storeWaterBody(Request $request, WaterCatchmentService $service)
    {
        $data = $request->validate([
            'code' => 'required|string|max:32',
            'name' => 'required|string|max:140',
            'body_type' => 'nullable|string|max:40',
            'division_id' => 'nullable|integer',
            'sub_catchment' => 'nullable|string|max:120',
            'capacity_ml' => 'nullable|numeric|min:0',
            'live_level_pct' => 'nullable|numeric|min:0|max:150',
            'dead_storage_ml' => 'nullable|numeric|min:0',
            'safe_yield_ml_yr' => 'nullable|numeric|min:0',
            'evaporation_loss_ml' => 'nullable|numeric|min:0',
            'gps_lat' => 'nullable|string|max:32',
            'gps_lng' => 'nullable|string|max:32',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->storeWaterBody($data), 'message' => 'Water body registered.']);
    }

    public function recordGauging(Request $request, WaterCatchmentService $service)
    {
        $data = $request->validate([
            'water_body_id' => 'required|integer',
            'reading_date' => 'nullable|date',
            'inflow_ml' => 'nullable|numeric|min:0',
            'abstraction_ml' => 'nullable|numeric|min:0',
            'return_flow_ml' => 'nullable|numeric|min:0',
            'env_reserve_ml' => 'nullable|numeric|min:0',
            'level_pct' => 'nullable|numeric|min:0|max:150',
            'flow_m3_s' => 'nullable|numeric|min:0',
            'rainfall_mm' => 'nullable|numeric|min:0',
            'recorded_by' => 'nullable|string|max:120',
            'gps_coords' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->recordGauging($data), 'message' => 'Gauging & water balance reading recorded.']);
    }

    public function storeDriller(Request $request, WaterCatchmentService $service)
    {
        $data = $request->validate([
            'license_number' => 'required|string|max:40',
            'company_name' => 'required|string|max:140',
            'contact_name' => 'nullable|string|max:120',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:140',
            'license_expiry' => 'nullable|date',
            'rating' => 'nullable|numeric|min:1|max:5',
        ]);

        return response()->json(['data' => $service->storeDriller($data), 'message' => 'Driller registered & licensed.']);
    }

    public function storeBorehole(Request $request, WaterCatchmentService $service)
    {
        $data = $request->validate([
            'water_body_id' => 'nullable|integer',
            'driller_id' => 'nullable|integer',
            'borehole_code' => 'required|string|max:40',
            'owner_name' => 'required|string|max:140',
            'sub_catchment' => 'nullable|string|max:120',
            'depth_m' => 'nullable|numeric|min:0',
            'static_water_level_m' => 'nullable|numeric|min:0',
            'yield_l_per_sec' => 'nullable|numeric|min:0',
            'min_latrine_dist_m' => 'nullable|numeric|min:0',
            'min_fuel_dist_m' => 'nullable|numeric|min:0',
            'water_quality_status' => 'nullable|string|max:24',
            'gps_lat' => 'nullable|string|max:32',
            'gps_lng' => 'nullable|string|max:32',
            'status' => 'nullable|string|max:24',
        ]);
        $bh = $service->storeBorehole($data);
        $msg = $bh->siting_clearance === 'flagged'
            ? 'Borehole registered — FLAGGED: siting distance below statutory buffer (30m latrine / 50m fuel).'
            : 'Borehole registered and siting cleared.';

        return response()->json(['data' => $bh, 'message' => $msg]);
    }

    public function storePermit(Request $request, WaterCatchmentService $service)
    {
        $data = $request->validate([
            'division_id' => 'nullable|integer',
            'water_body_id' => 'nullable|integer',
            'applicant_name' => 'required|string|max:140',
            'applicant_phone' => 'nullable|string|max:40',
            'applicant_email' => 'nullable|email|max:140',
            'permit_type' => 'nullable|string|max:40',
            'user_class' => 'nullable|string|max:40',
            'requested_ml_yr' => 'required|numeric|min:0',
            'tariff_per_ml_usd' => 'nullable|numeric|min:0',
            'conditions' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->storePermit($data), 'message' => 'Permit application submitted to Tier 1 review.']);
    }

    public function decidePermit(Request $request, int $id, WaterCatchmentService $service)
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'remarks' => 'nullable|string|max:1000',
            'approved_ml_yr' => 'nullable|numeric|min:0',
        ]);
        $permit = $service->decidePermit(
            $id,
            $data['decision'],
            $request->user()->name,
            $data['remarks'] ?? null,
            isset($data['approved_ml_yr']) ? (float) $data['approved_ml_yr'] : null,
        );

        return response()->json([
            'data' => $permit,
            'message' => $permit->status === 'active'
                ? 'Tier 3 final approval granted! Permit issued with QR certificate.'
                : 'Permit updated: stage is now '.strtoupper(str_replace('_', ' ', $permit->approval_stage)).'.',
        ]);
    }

    public function recordMeter(Request $request, WaterCatchmentService $service)
    {
        $data = $request->validate([
            'permit_id' => 'required|integer',
            'reading_date' => 'nullable|date',
            'billing_period' => 'nullable|string|max:20',
            'previous_reading_ml' => 'required|numeric|min:0',
            'current_reading_ml' => 'required|numeric|min:0',
            'tariff_per_ml_usd' => 'nullable|numeric|min:0',
            'levy_usd' => 'nullable|numeric|min:0',
            'source' => 'nullable|string|max:24',
            'gps_coords' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:1000',
        ]);
        $reading = $service->recordMeterReading($data);
        $msg = $reading->over_abstraction
            ? 'Meter reading saved — OVER-ABSTRACTION alert raised and compliance case opened!'
            : 'Meter reading saved and billable amount calculated.';

        return response()->json(['data' => $reading, 'message' => $msg]);
    }

    public function storeComplianceCase(Request $request, WaterCatchmentService $service)
    {
        $data = $request->validate([
            'permit_id' => 'nullable|integer',
            'water_body_id' => 'nullable|integer',
            'case_type' => 'required|string|max:40',
            'severity' => 'required|in:low,medium,high,critical',
            'respondent_name' => 'required|string|max:140',
            'findings' => 'nullable|string|max:2000',
            'action_taken' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->storeComplianceCase($data), 'message' => 'Enforcement case opened.']);
    }

    public function permitCertificate(int $id, WaterCatchmentService $service)
    {
        return view('water.permit-certificate', $service->permitCertificateData($id));
    }

    // Public QR verification endpoint for issued water permits
    public function verifyPermit(string $token)
    {
        $permit = \Illuminate\Support\Facades\DB::table('water_permits')
            ->where('verification_token', $token)
            ->first();
        abort_unless($permit, 404, 'Water permit certificate not found.');

        $company = Company::withoutGlobalScopes()->where('tenant_id', $permit->tenant_id)->first();

        return response()->json([
            'valid' => $permit->status === 'active',
            'authority' => $company?->name,
            'permit_number' => $permit->permit_number,
            'holder' => $permit->applicant_name,
            'type' => $permit->permit_type,
            'approved_ml_yr' => (float) $permit->approved_ml_yr,
            'status' => $permit->status,
            'expires_on' => $permit->expires_on,
        ]);
    }

    // Field Officer Mobile PWA (/water-app/{slug})
    private function resolveSlug(string $slug): array
    {
        if (! preg_match('/-(\d+)$/', $slug, $m)) {
            abort(404);
        }
        $tid = (int) $m[1];
        $company = Company::withoutGlobalScopes()->where('tenant_id', $tid)->first();
        abort_unless($company, 404);
        app(TenantContext::class)->id = $tid;

        return [$tid, $company];
    }

    public function fieldApp(string $slug)
    {
        [$tid, $company] = $this->resolveSlug($slug);

        return view('water.field-app', [
            'slug' => $slug,
            'authorityName' => $company->name,
        ]);
    }

    public function fieldBootstrap(string $slug, WaterCatchmentService $service)
    {
        [$tid] = $this->resolveSlug($slug);

        return response()->json(['data' => $service->overview($tid)]);
    }

    public function fieldMeterSubmit(Request $request, string $slug, WaterCatchmentService $service)
    {
        [$tid] = $this->resolveSlug($slug);
        $data = $request->validate([
            'permit_id' => 'required|integer',
            'previous_reading_ml' => 'required|numeric|min:0',
            'current_reading_ml' => 'required|numeric|min:0',
            'gps_coords' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:1000',
        ]);
        $data['source'] = 'field_app';
        $reading = $service->recordMeterReading($data, $tid);

        return response()->json(['data' => $reading, 'message' => 'Field meter reading synced!']);
    }

    // ─── PHASE 2: Auto-Invoice to GL, IoT Telemetry & Public Stakeholder Portal ───

    public function billMetersToGl(Request $request, WaterCatchmentPhase2Service $p2)
    {
        $data = $request->validate([
            'reading_ids' => 'nullable|array',
            'reading_ids.*' => 'integer',
        ]);
        $res = $p2->billMetersToGl($request->user(), $data['reading_ids'] ?? null);
        $msg = $res['invoiced_count'] === 0
            ? 'No unbilled meter readings found.'
            : "Billed {$res['invoiced_count']} reading(s) totaling \${$res['total_usd']}"
                .($res['gl_posted_count'] ? " · {$res['gl_posted_count']} posted to GL." : ' (GL live book disabled — billing refs assigned).');

        return response()->json(['data' => $res, 'message' => $msg]);
    }

    public function ingestTelemetry(Request $request, string $slug, WaterCatchmentPhase2Service $p2)
    {
        [$tid] = $this->resolveSlug($slug);
        $data = $request->validate([
            'station_code' => 'required|string|max:40',
            'water_body_id' => 'nullable|integer',
            'permit_id' => 'nullable|integer',
            'level_pct' => 'nullable|numeric|min:0|max:150',
            'flow_m3_s' => 'nullable|numeric|min:0',
            'cumulative_ml' => 'nullable|numeric|min:0',
            'battery_pct' => 'nullable|numeric|min:0|max:100',
            'signal_dbm' => 'nullable|integer|min:-150|max:0',
            'recorded_at' => 'nullable|date',
        ]);
        $log = $p2->ingestTelemetry($tid, $data);

        return response()->json([
            'data' => $log,
            'message' => $log->alert_flag ? "Telemetry logged — ALERT: {$log->alert_reason}" : 'Telemetry packet recorded.',
        ]);
    }

    public function stakeholderPortal(string $slug, WaterCatchmentPhase2Service $p2)
    {
        [$tid] = $this->resolveSlug($slug);

        return view('water.stakeholder-portal', [
            'slug' => $slug,
            'portal' => $p2->publicPortalData($tid),
        ]);
    }

    // ─── PHASE 3: Water Quality Lab, Wetlands, Forecasting, Renewals/Transfers, Self-Service Portal, CSV ───

    public function storeQualitySample(Request $request, WaterCatchmentPhase3Service $p3)
    {
        $data = $request->validate([
            'water_body_id' => 'nullable|integer',
            'borehole_id' => 'nullable|integer',
            'sample_code' => 'nullable|string|max:40',
            'sampled_on' => 'nullable|date',
            'lab_name' => 'nullable|string|max:120',
            'ph' => 'nullable|numeric|min:0|max:14',
            'turbidity_ntu' => 'nullable|numeric|min:0',
            'tds_mg_l' => 'nullable|numeric|min:0',
            'bod_mg_l' => 'nullable|numeric|min:0',
            'ecoli_cfu' => 'nullable|numeric|min:0',
            'nitrate_mg_l' => 'nullable|numeric|min:0',
        ]);
        $s = $p3->storeQualitySample($data);

        return response()->json([
            'data' => $s,
            'message' => $s->compliance_status === 'breach'
                ? "Lab sample logged — EMA/WHO BREACH ({$s->breach_notes})! Compliance case auto-opened."
                : 'Lab sample logged — compliant with EMA/WHO thresholds.',
        ]);
    }

    public function storeWetland(Request $request, WaterCatchmentPhase3Service $p3)
    {
        $data = $request->validate([
            'code' => 'required|string|max:32',
            'name' => 'required|string|max:140',
            'sub_catchment' => 'nullable|string|max:120',
            'area_ha' => 'nullable|numeric|min:0',
            'buffer_zone_m' => 'nullable|integer|min:0',
            'protection_status' => 'nullable|in:intact,threatened,degraded,restored',
            'gps_lat' => 'nullable|string|max:32',
            'gps_lng' => 'nullable|string|max:32',
            'restoration_plan' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $p3->storeWetland($data), 'message' => 'Protected wetland registered.']);
    }

    public function renewPermit(Request $request, int $id, WaterCatchmentPhase3Service $p3)
    {
        return response()->json(['data' => $p3->renewPermit($id, $request->user()->name), 'message' => 'Permit renewed for 12 months.']);
    }

    public function transferPermit(Request $request, int $id, WaterCatchmentPhase3Service $p3)
    {
        $data = $request->validate([
            'new_holder_name' => 'required|string|max:140',
            'new_holder_phone' => 'nullable|string|max:40',
            'new_holder_email' => 'nullable|email|max:140',
            'reason' => 'nullable|string|max:500',
        ]);

        return response()->json(['data' => $p3->transferPermit($id, $data, $request->user()->name), 'message' => 'Permit transferred & audited.']);
    }

    public function publicApplyPermit(Request $request, string $slug, WaterCatchmentPhase3Service $p3)
    {
        [$tid] = $this->resolveSlug($slug);
        $data = $request->validate([
            'applicant_name' => 'required|string|max:140',
            'applicant_phone' => 'nullable|string|max:40',
            'applicant_email' => 'nullable|email|max:140',
            'water_body_id' => 'nullable|integer',
            'permit_type' => 'nullable|string|max:40',
            'user_class' => 'nullable|string|max:40',
            'requested_ml_yr' => 'required|numeric|min:0.1',
            'purpose' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $p3->publicSubmitApplication($tid, $data), 'message' => 'Permit application submitted to Tier 1 review!']);
    }

    public function executiveCsv(WaterCatchmentPhase3Service $p3)
    {
        return response($p3->executiveCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="zinwa-executive-pack.csv"',
        ]);
    }
}
