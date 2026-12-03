<?php

namespace App\Http\Controllers;

use App\Services\Suite\ServiceDeskService;
use Illuminate\Http\Request;

class ServiceDeskController
{
    public function data(Request $request, ServiceDeskService $service)
    {
        return response()->json(['data' => $service->list($request->user())]);
    }

    public function store(Request $request, ServiceDeskService $service)
    {
        $ticket = $service->store($request->user(), $request->all());

        return response()->json([
            'message' => "Service ticket {$ticket->ticket_number} created.",
            'ticket' => $ticket,
            'data' => $service->list($request->user()),
        ]);
    }

    public function updateStatus(Request $request, string $id, ServiceDeskService $service)
    {
        $ticket = $service->updateStatus($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => "Ticket {$ticket->ticket_number} updated.",
            'ticket' => $ticket,
            'data' => $service->list($request->user()),
        ]);
    }

    public function addLog(Request $request, string $id, ServiceDeskService $service)
    {
        $log = $service->addLog($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => 'Work log added.',
            'log' => $log,
            'data' => $service->list($request->user()),
        ]);
    }
}
