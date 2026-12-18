<?php

namespace App\Http\Controllers;

use App\Services\Suite\CrmService;
use Illuminate\Http\Request;

class CrmController
{
    public function data(Request $request, CrmService $service)
    {
        return response()->json(['data' => $service->list($request->user())]);
    }

    public function store(Request $request, CrmService $service)
    {
        $lead = $service->store($request->user(), $request->all());

        return response()->json([
            'message' => 'Lead created.',
            'lead' => $lead,
            'data' => $service->list($request->user()),
        ]);
    }

    public function update(Request $request, string $id, CrmService $service)
    {
        $lead = $service->update($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => 'Lead updated.',
            'lead' => $lead,
            'data' => $service->list($request->user()),
        ]);
    }

    public function addActivity(Request $request, string $id, CrmService $service)
    {
        $activity = $service->addActivity($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => 'Activity logged.',
            'activity' => $activity,
            'data' => $service->list($request->user()),
        ]);
    }

    public function convertCustomer(Request $request, string $id, CrmService $service)
    {
        $result = $service->convertToCustomer($request->user(), (int) $id, $request->boolean('for_quote'));

        return response()->json([
            ...$result,
            'data' => $service->list($request->user()),
        ]);
    }

    public function aiFollowUp(Request $request, string $id, CrmService $service)
    {
        return response()->json($service->aiFollowUp($request->user(), (int) $id));
    }

    public function destroy(Request $request, string $id, CrmService $service)
    {
        $service->delete($request->user(), (int) $id);

        return response()->json([
            'message' => 'Lead deleted.',
            'data' => $service->list($request->user()),
        ]);
    }
}
