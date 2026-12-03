<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Models\PosCustomer;
use App\Models\Project;
use App\Models\ProjectCost;
use App\Models\ProjectTask;
use App\Models\Tender;
use App\Models\TenantModule;
use App\Models\TradeDocument;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\Validator;

final class ProjectService
{
    public function list(User $user): array
    {
        abort_unless($user->canDo('projects.view'), 403);

        $projects = Project::with(['customer:id,name', 'tasks', 'costs'])
            ->latest('id')
            ->get()
            ->map(function (Project $p) {
                $actualCost = (float) $p->costs->sum('amount');
                $budgetRev = (float) $p->budget_revenue;
                $budgetCost = (float) $p->budget_cost;
                $projectedProfit = $budgetRev - $actualCost;
                $marginPct = $budgetRev > 0 ? round(($projectedProfit / $budgetRev) * 100, 1) : 0;
                $totalTasks = $p->tasks->count();
                $doneTasks = $p->tasks->where('status', 'done')->count();

                return [
                    ...$p->toArray(),
                    'actual_cost' => round($actualCost, 2),
                    'projected_profit' => round($projectedProfit, 2),
                    'margin_percent' => $marginPct,
                    'budget_utilization_percent' => $budgetCost > 0 ? round(($actualCost / $budgetCost) * 100, 1) : 0,
                    'task_progress' => ['done' => $doneTasks, 'total' => $totalTasks],
                ];
            });

        $enabled = TenantModule::where('enabled', true)->pluck('key')->all();

        return [
            'projects' => $projects,
            'stats' => [
                'active' => $projects->whereIn('status', ['planning', 'in_progress'])->count(),
                'completed' => $projects->where('status', 'completed')->count(),
                'total_budget_revenue' => round((float) $projects->sum('budget_revenue'), 2),
                'total_actual_cost' => round((float) $projects->sum('actual_cost'), 2),
            ],
            'currency' => Company::first()?->base_currency ?? 'USD',
            'lookups' => [
                'customers' => PosCustomer::orderBy('name')->get(['id', 'name']),
                'tenders' => in_array('tenders', $enabled, true) ? Tender::latest('id')->limit(50)->get(['id', 'reference_number', 'title']) : [],
                'quotes' => TradeDocument::current()->where('kind', 'quote')->latest('id')->limit(50)->get(['id', 'number', 'party_name', 'total']),
            ],
        ];
    }

    public function store(User $user, array $input): Project
    {
        abort_unless($user->canDo('projects.manage'), 403);

        $d = Validator::make($input, [
            'code' => 'nullable|string|max:40',
            'name' => 'required|string|max:200',
            'customer_id' => 'nullable|integer',
            'tender_id' => 'nullable|integer',
            'quote_id' => 'nullable|integer',
            'status' => 'nullable|in:planning,in_progress,on_hold,completed,cancelled',
            'start_date' => 'nullable|date_format:Y-m-d',
            'due_date' => 'nullable|date_format:Y-m-d',
            'currency' => 'nullable|string|size:3',
            'budget_revenue' => 'nullable|numeric|min:0',
            'budget_cost' => 'nullable|numeric|min:0',
            'manager_name' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:3000',
        ])->validate();

        $code = trim((string) ($d['code'] ?? ''));
        if ($code === '') {
            $next = (int) Project::max('id') + 1;
            $code = 'PRJ-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        }

        $project = Project::create([
            'code' => strtoupper($code),
            'name' => trim($d['name']),
            'customer_id' => $d['customer_id'] ?? null,
            'tender_id' => $d['tender_id'] ?? null,
            'quote_id' => $d['quote_id'] ?? null,
            'status' => $d['status'] ?? 'planning',
            'start_date' => $d['start_date'] ?? now()->toDateString(),
            'due_date' => $d['due_date'] ?? null,
            'currency' => strtoupper($d['currency'] ?? (Company::first()?->base_currency ?? 'USD')),
            'budget_revenue' => $d['budget_revenue'] ?? 0,
            'budget_cost' => $d['budget_cost'] ?? 0,
            'manager_name' => $d['manager_name'] ?? $user->name,
            'description' => $d['description'] ?? null,
        ]);

        Audit::record('projects.created', (string) $project->id, ['code' => $project->code]);

        return $project;
    }

    public function update(User $user, int $id, array $input): Project
    {
        abort_unless($user->canDo('projects.manage'), 403);
        $project = Project::findOrFail($id);

        $d = Validator::make($input, [
            'name' => 'sometimes|required|string|max:200',
            'status' => 'sometimes|in:planning,in_progress,on_hold,completed,cancelled',
            'start_date' => 'nullable|date_format:Y-m-d',
            'due_date' => 'nullable|date_format:Y-m-d',
            'budget_revenue' => 'nullable|numeric|min:0',
            'budget_cost' => 'nullable|numeric|min:0',
            'manager_name' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:3000',
        ])->validate();

        $project->fill($d)->save();
        Audit::record('projects.updated', (string) $project->id, ['status' => $project->status]);

        return $project;
    }

    public function addTask(User $user, int $projectId, array $input): ProjectTask
    {
        abort_unless($user->canDo('projects.manage'), 403);
        $project = Project::findOrFail($projectId);

        $d = Validator::make($input, [
            'title' => 'required|string|max:200',
            'status' => 'nullable|in:todo,in_progress,done',
            'due_date' => 'nullable|date_format:Y-m-d',
            'assigned_to' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
        ])->validate();

        return ProjectTask::create([
            'project_id' => $project->id,
            'title' => trim($d['title']),
            'status' => $d['status'] ?? 'todo',
            'due_date' => $d['due_date'] ?? null,
            'assigned_to' => $d['assigned_to'] ?? null,
            'notes' => $d['notes'] ?? null,
        ]);
    }

    public function updateTask(User $user, int $taskId, array $input): ProjectTask
    {
        abort_unless($user->canDo('projects.manage'), 403);
        $task = ProjectTask::findOrFail($taskId);

        $d = Validator::make($input, [
            'status' => 'required|in:todo,in_progress,done',
        ])->validate();

        $task->update($d);

        return $task;
    }

    public function addCost(User $user, int $projectId, array $input): ProjectCost
    {
        abort_unless($user->canDo('projects.manage'), 403);
        $project = Project::findOrFail($projectId);

        $d = Validator::make($input, [
            'cost_date' => 'required|date_format:Y-m-d',
            'category' => 'required|in:materials,labor,subcontractor,equipment,transport,other',
            'description' => 'required|string|max:255',
            'reference' => 'nullable|string|max:100',
            'amount' => 'required|numeric|gt:0',
        ])->validate();

        $cost = ProjectCost::create([
            'project_id' => $project->id,
            'cost_date' => $d['cost_date'],
            'category' => $d['category'],
            'description' => trim($d['description']),
            'reference' => $d['reference'] ?? null,
            'amount' => $d['amount'],
            'recorded_by' => $user->id,
        ]);

        Audit::record('projects.cost_recorded', (string) $cost->id, ['project_id' => $project->id, 'amount' => $d['amount']]);

        return $cost;
    }

    public function deleteCost(User $user, int $costId): void
    {
        abort_unless($user->canDo('projects.manage'), 403);
        ProjectCost::findOrFail($costId)->delete();
    }
}
