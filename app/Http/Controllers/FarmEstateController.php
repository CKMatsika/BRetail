<?php

namespace App\Http\Controllers;

use App\Services\Suite\FarmEstateService;
use Illuminate\Http\Request;

class FarmEstateController extends Controller
{
    public function overview(FarmEstateService $service)
    {
        return response()->json(['data' => $service->overview()]);
    }

    public function storeBlock(Request $request, FarmEstateService $service)
    {
        $data = $request->validate([
            'code' => 'required|string|max:32',
            'name' => 'required|string|max:120',
            'hectares' => 'required|numeric|min:0',
            'soil_type' => 'nullable|string|max:60',
            'irrigation_type' => 'nullable|string|max:40',
            'enterprise_type' => 'nullable|string|max:40',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->createBlock($data), 'message' => 'Farm block saved.']);
    }

    public function storeSeason(Request $request, FarmEstateService $service)
    {
        $data = $request->validate([
            'block_id' => 'required|integer',
            'season_name' => 'required|string|max:60',
            'crop_name' => 'required|string|max:80',
            'variety' => 'nullable|string|max:80',
            'planted_hectares' => 'required|numeric|min:0',
            'planting_date' => 'nullable|date',
            'expected_harvest_date' => 'nullable|date',
            'budget_usd' => 'nullable|numeric|min:0',
            'expected_yield_tons' => 'nullable|numeric|min:0',
        ]);

        return response()->json(['data' => $service->createSeason($data), 'message' => 'Crop season created.']);
    }

    public function storeHerd(Request $request, FarmEstateService $service)
    {
        $data = $request->validate([
            'herd_code' => 'required|string|max:32',
            'species' => 'required|string|max:40',
            'breed' => 'nullable|string|max:80',
            'initial_count' => 'required|integer|min:0',
            'next_vaccination_date' => 'nullable|date',
            'next_dipping_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->createHerd($data), 'message' => 'Livestock herd registered.']);
    }

    public function storeOperation(Request $request, FarmEstateService $service)
    {
        $data = $request->validate([
            'block_id' => 'nullable|integer',
            'crop_season_id' => 'nullable|integer',
            'herd_id' => 'nullable|integer',
            'operation_date' => 'nullable|date',
            'operation_type' => 'required|string|max:40',
            'variant_id' => 'nullable|integer',
            'item_label' => 'nullable|string|max:140',
            'quantity' => 'nullable|numeric|min:0',
            'unit_cost_usd' => 'nullable|numeric|min:0',
            'total_cost_usd' => 'nullable|numeric|min:0',
            'yield_qty' => 'nullable|numeric|min:0',
            'yield_unit' => 'nullable|string|max:30',
            'revenue_usd' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->logOperation($data), 'message' => 'Farm operation recorded.']);
    }
}
