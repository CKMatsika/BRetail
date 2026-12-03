<?php

namespace App\Http\Controllers;

use App\Services\Suite\CampaignService;
use Illuminate\Http\Request;

class CampaignController
{
    public function data(Request $request, CampaignService $service)
    {
        return response()->json(['data' => $service->list($request->user())]);
    }

    public function store(Request $request, CampaignService $service)
    {
        $campaign = $service->store($request->user(), $request->all());

        return response()->json([
            'message' => "Campaign \"{$campaign->name}\" saved.",
            'campaign' => $campaign,
            'data' => $service->list($request->user()),
        ]);
    }

    public function dispatch(Request $request, string $id, CampaignService $service)
    {
        $result = $service->dispatch($request->user(), (int) $id);

        return response()->json([
            ...$result,
            'data' => $service->list($request->user()),
        ]);
    }

    public function destroy(Request $request, string $id, CampaignService $service)
    {
        $service->delete($request->user(), (int) $id);

        return response()->json([
            'message' => 'Campaign deleted.',
            'data' => $service->list($request->user()),
        ]);
    }
}
