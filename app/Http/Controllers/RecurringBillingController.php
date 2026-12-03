<?php

namespace App\Http\Controllers;

use App\Services\Suite\RecurringBillingService;
use Illuminate\Http\Request;

class RecurringBillingController
{
    public function data(Request $request, RecurringBillingService $service)
    {
        return response()->json(['data' => $service->list($request->user())]);
    }

    public function store(Request $request, RecurringBillingService $service)
    {
        $schedule = $service->store($request->user(), $request->all());

        return response()->json([
            'message' => "Recurring schedule \"{$schedule->name}\" created.",
            'schedule' => $schedule,
            'data' => $service->list($request->user()),
        ]);
    }

    public function updateStatus(Request $request, string $id, RecurringBillingService $service)
    {
        $schedule = $service->updateStatus($request->user(), (int) $id, (string) $request->input('status'));

        return response()->json([
            'message' => "Schedule marked as {$schedule->status}.",
            'data' => $service->list($request->user()),
        ]);
    }

    public function runNow(Request $request, string $id, RecurringBillingService $service)
    {
        $result = $service->runNow($request->user(), (int) $id);

        return response()->json([
            ...$result,
            'data' => $service->list($request->user()),
        ]);
    }

    public function destroy(Request $request, string $id, RecurringBillingService $service)
    {
        $service->delete($request->user(), (int) $id);

        return response()->json([
            'message' => 'Recurring schedule deleted.',
            'data' => $service->list($request->user()),
        ]);
    }
}
