<?php

namespace App\Http\Controllers;

use App\Services\Suite\FixedAssetService;
use Illuminate\Http\Request;

class FixedAssetController
{
    public function data(Request $request, FixedAssetService $service)
    {
        return response()->json(['data' => $service->list($request->user())]);
    }

    public function store(Request $request, FixedAssetService $service)
    {
        $asset = $service->store($request->user(), $request->all());

        return response()->json([
            'message' => "Asset {$asset->asset_tag} registered.",
            'asset' => $asset,
            'data' => $service->list($request->user()),
        ]);
    }

    public function addMaintenance(Request $request, string $id, FixedAssetService $service)
    {
        $log = $service->addMaintenance($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => 'Service / maintenance log recorded.',
            'log' => $log,
            'data' => $service->list($request->user()),
        ]);
    }

    public function depreciate(Request $request, string $id, FixedAssetService $service)
    {
        $result = $service->postMonthlyDepreciation($request->user(), (int) $id);

        return response()->json([
            ...$result,
            'data' => $service->list($request->user()),
        ]);
    }
}
