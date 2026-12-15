<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FertiliserBatchCoa;
use App\Services\Suite\AgricultureService;
use Illuminate\Http\Request;

class AgricultureController
{
    public function __construct(private readonly AgricultureService $service) {}

    // --- TOBACCO CONTRACT GROWING ---
    public function tobaccoData(Request $r)
    {
        abort_unless($r->user()->canDo('agri.view'), 403);

        return response()->json($this->service->tobaccoDashboard($r->user(), $r->query('season')));
    }

    public function saveGrower(Request $r)
    {
        abort_unless($r->user()->canDo('agri.field'), 403);
        $data = $r->validate([
            'branch_id' => 'nullable|integer',
            'timb_grower_number' => 'required|string|max:40',
            'full_name' => 'required|string|max:160',
            'national_id' => 'required|string|max:64',
            'phone' => 'required|string|max:40',
            'season' => 'nullable|string|max:20',
            'province' => 'nullable|string|max:64',
            'district' => 'nullable|string|max:64',
            'farm_name' => 'nullable|string|max:160',
            'grower_class' => 'nullable|in:small_scale,commercial',
            'contracted_hectares' => 'required|numeric|min:0.1',
            'timb_min_package_per_ha' => 'nullable|numeric|min:0',
            'interest_rate_seasonal' => 'nullable|numeric|min:0|max:100',
            'nostro_account' => 'nullable|string|max:120',
            'zwg_account' => 'nullable|string|max:120',
            'alp_compliant' => 'nullable|boolean',
            'woodlot_compliant' => 'nullable|boolean',
        ]);

        $grower = $this->service->saveGrower($r->user(), $data);

        return response()->json(['grower' => $grower, 'dashboard' => $this->service->tobaccoDashboard($r->user())], 201);
    }

    public function issueInput(Request $r)
    {
        abort_unless($r->user()->canDo('agri.field'), 403);
        $data = $r->validate([
            'grower_id' => 'required|integer',
            'issue_date' => 'nullable|date',
            'category' => 'required|string|max:32',
            'item_description' => 'required|string|max:200',
            'quantity' => 'required|numeric|min:0.01',
            'unit' => 'nullable|string|max:24',
            'unit_cost_usd' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $issue = $this->service->issueInput($r->user(), $data);

        return response()->json(['issue' => $issue, 'dashboard' => $this->service->tobaccoDashboard($r->user())], 201);
    }

    public function recordAgronomyVisit(Request $r)
    {
        abort_unless($r->user()->canDo('agri.field'), 403);
        $data = $r->validate([
            'grower_id' => 'required|integer',
            'visit_date' => 'nullable|date',
            'crop_stage' => 'required|string|max:32',
            'planted_hectares' => 'nullable|numeric|min:0',
            'estimated_yield_kg' => 'nullable|numeric|min:0',
            'crop_health' => 'nullable|string|max:24',
            'alp_verified' => 'nullable|boolean',
            'woodlot_verified' => 'nullable|boolean',
            'recommendations' => 'nullable|string|max:2000',
        ]);

        $visit = $this->service->recordAgronomyVisit($r->user(), $data);

        return response()->json(['visit' => $visit, 'dashboard' => $this->service->tobaccoDashboard($r->user())], 201);
    }

    public function recordBaleSale(Request $r)
    {
        abort_unless($r->user()->canDo('agri.manage'), 403);
        $data = $r->validate([
            'grower_id' => 'required|integer',
            'bale_barcode' => 'required|string|max:60',
            'sale_date' => 'nullable|date',
            'timb_grade' => 'required|string|max:24',
            'mass_kg' => 'required|numeric|min:1',
            'price_per_kg_usd' => 'required|numeric|min:0.01',
            'rbz_usd_retention_percent' => 'nullable|numeric|min:0|max:100',
        ]);

        $bale = $this->service->recordBaleSale($r->user(), $data);

        return response()->json(['bale' => $bale, 'dashboard' => $this->service->tobaccoDashboard($r->user())], 201);
    }

    public function timbReturnView(Request $r)
    {
        abort_unless($r->user()->canDo('agri.view'), 403);
        $board = $this->service->tobaccoDashboard($r->user(), $r->query('season'));
        $company = Company::where('tenant_id', $r->user()->tenant_id)->first();

        return view('agriculture.timb-return', [
            'company' => $company,
            'board' => $board,
            'generatedAt' => now()->format('d M Y H:i'),
        ]);
    }

    // --- FERTILISER PLANT-TO-FARMER ---
    public function fertiliserData(Request $r)
    {
        abort_unless($r->user()->canDo('agri.view'), 403);

        return response()->json($this->service->fertiliserDashboard($r->user()));
    }

    public function saveLandedCost(Request $r)
    {
        abort_unless($r->user()->canDo('agri.manage'), 403);
        $data = $r->validate([
            'shipment_ref' => 'required|string|max:60',
            'raw_material' => 'required|string|max:120',
            'port_of_entry' => 'nullable|string|max:60',
            'arrival_date' => 'nullable|date',
            'quantity_mt' => 'required|numeric|min:0.1',
            'fob_cost_usd' => 'required|numeric|min:0',
            'ocean_freight_usd' => 'nullable|numeric|min:0',
            'port_clearing_usd' => 'nullable|numeric|min:0',
            'inland_haulage_usd' => 'nullable|numeric|min:0',
            'status' => 'nullable|string|max:24',
        ]);

        $cost = $this->service->saveLandedCost($r->user(), $data);

        return response()->json(['landed_cost' => $cost, 'dashboard' => $this->service->fertiliserDashboard($r->user())], 201);
    }

    public function saveBatchCoa(Request $r)
    {
        abort_unless($r->user()->canDo('agri.manage'), 403);
        $data = $r->validate([
            'batch_number' => 'required|string|max:60',
            'product_blend' => 'required|string|max:120',
            'production_date' => 'nullable|date',
            'quantity_mt' => 'required|numeric|min:0.1',
            'bags_50kg' => 'nullable|integer|min:1',
            'target_n' => 'nullable|numeric|min:0|max:100',
            'target_p' => 'nullable|numeric|min:0|max:100',
            'target_k' => 'nullable|numeric|min:0|max:100',
            'target_s' => 'nullable|numeric|min:0|max:100',
            'actual_n' => 'nullable|numeric|min:0|max:100',
            'actual_p' => 'nullable|numeric|min:0|max:100',
            'actual_k' => 'nullable|numeric|min:0|max:100',
            'actual_s' => 'nullable|numeric|min:0|max:100',
            'moisture_percent' => 'nullable|numeric|min:0|max:50',
            'qc_status' => 'nullable|in:pending_lab,passed,quarantined,rejected',
            'analyst_name' => 'nullable|string|max:120',
            'lab_notes' => 'nullable|string|max:1000',
        ]);

        $coa = $this->service->saveBatchCoa($r->user(), $data);

        return response()->json(['coa' => $coa, 'dashboard' => $this->service->fertiliserDashboard($r->user())], 201);
    }

    public function saveDispatch(Request $r)
    {
        abort_unless($r->user()->canDo('agri.field'), 403);
        $data = $r->validate([
            'batch_coa_id' => 'nullable|integer',
            'waybill_number' => 'nullable|string|max:60',
            'dispatch_date' => 'nullable|date',
            'destination_type' => 'required|string|max:32',
            'destination_name' => 'required|string|max:160',
            'product_blend' => 'required|string|max:120',
            'truck_reg' => 'nullable|string|max:40',
            'driver_name' => 'nullable|string|max:120',
            'gross_weight_mt' => 'nullable|numeric|min:0',
            'tare_weight_mt' => 'nullable|numeric|min:0',
            'net_weight_mt' => 'nullable|numeric|min:0',
            'bags_50kg' => 'nullable|integer|min:0',
            'status' => 'nullable|in:dispatched,in_transit,delivered',
            'pod_signed_by' => 'nullable|string|max:120',
        ]);

        $dispatch = $this->service->saveDispatch($r->user(), $data);

        return response()->json(['dispatch' => $dispatch, 'dashboard' => $this->service->fertiliserDashboard($r->user())], 201);
    }

    public function saveSoilTest(Request $r)
    {
        abort_unless($r->user()->canDo('agri.field'), 403);
        $data = $r->validate([
            'farmer_name' => 'required|string|max:160',
            'district' => 'nullable|string|max:80',
            'target_crop' => 'required|string|max:60',
            'hectares' => 'required|numeric|min:0.1',
            'soil_ph' => 'required|numeric|min:3|max:10',
            'recommended_blend' => 'required|string|max:120',
            'basal_kg_per_ha' => 'nullable|numeric|min:0',
            'top_dressing_kg_per_ha' => 'nullable|numeric|min:0',
            'lime_kg_per_ha' => 'nullable|numeric|min:0',
            'agronomist_notes' => 'nullable|string|max:1000',
        ]);

        $soil = $this->service->saveSoilTest($r->user(), $data);

        return response()->json(['soil_test' => $soil, 'dashboard' => $this->service->fertiliserDashboard($r->user())], 201);
    }

    public function batchCoaView(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('agri.view'), 403);
        $coa = FertiliserBatchCoa::where('tenant_id', $r->user()->tenant_id)->findOrFail($id);
        $company = Company::where('tenant_id', $r->user()->tenant_id)->first();

        return view('agriculture.fertiliser-coa', [
            'company' => $company,
            'coa' => $coa,
            'generatedAt' => now()->format('d M Y H:i'),
        ]);
    }
}
