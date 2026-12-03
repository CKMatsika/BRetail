<?php

namespace App\Http\Controllers;

use App\Services\Suite\ProjectService;
use Illuminate\Http\Request;

class ProjectController
{
    public function data(Request $request, ProjectService $service)
    {
        return response()->json(['data' => $service->list($request->user())]);
    }

    public function store(Request $request, ProjectService $service)
    {
        $project = $service->store($request->user(), $request->all());

        return response()->json([
            'message' => "Project {$project->code} created.",
            'project' => $project,
            'data' => $service->list($request->user()),
        ]);
    }

    public function update(Request $request, string $id, ProjectService $service)
    {
        $project = $service->update($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => 'Project updated.',
            'project' => $project,
            'data' => $service->list($request->user()),
        ]);
    }

    public function addTask(Request $request, string $id, ProjectService $service)
    {
        $task = $service->addTask($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => 'Task added.',
            'task' => $task,
            'data' => $service->list($request->user()),
        ]);
    }

    public function updateTask(Request $request, string $taskId, ProjectService $service)
    {
        $task = $service->updateTask($request->user(), (int) $taskId, $request->all());

        return response()->json([
            'message' => 'Task updated.',
            'task' => $task,
            'data' => $service->list($request->user()),
        ]);
    }

    public function addCost(Request $request, string $id, ProjectService $service)
    {
        $cost = $service->addCost($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => 'Job cost recorded.',
            'cost' => $cost,
            'data' => $service->list($request->user()),
        ]);
    }

    public function deleteCost(Request $request, string $costId, ProjectService $service)
    {
        $service->deleteCost($request->user(), (int) $costId);

        return response()->json([
            'message' => 'Cost entry removed.',
            'data' => $service->list($request->user()),
        ]);
    }
}
