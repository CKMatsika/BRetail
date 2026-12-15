<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\Suite\StrategyService;
use Illuminate\Http\Request;

class StrategyController
{
    public function __construct(private readonly StrategyService $service) {}

    public function data(Request $r)
    {
        abort_unless($r->user()->canDo('strategy.view'), 403);
        $planId = $r->integer('plan_id') ?: null;

        return response()->json($this->service->dashboard($r->user(), $planId));
    }

    public function savePlan(Request $r, ?int $id = null)
    {
        abort_unless($r->user()->canDo('strategy.manage'), 403);
        $data = $r->validate([
            'title' => 'required|string|max:200',
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'review_cadence' => 'nullable|in:monthly,quarterly,semi_annual',
            'vision' => 'nullable|string|max:2000',
            'mission' => 'nullable|string|max:2000',
        ]);

        $plan = $this->service->savePlan($r->user(), $data, $id);

        return response()->json([
            'plan' => $plan,
            'dashboard' => $this->service->dashboard($r->user(), $plan->id),
        ], $id ? 200 : 201);
    }

    public function deletePlan(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('strategy.manage'), 403);
        $this->service->deletePlan($r->user(), $id);

        return response()->json(['dashboard' => $this->service->dashboard($r->user())]);
    }

    public function approvePlan(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('strategy.approve'), 403);
        $data = $r->validate([
            'status' => 'nullable|in:draft,board_approved,active,closed',
        ]);

        $plan = $this->service->approvePlan($r->user(), $id, $data['status'] ?? 'board_approved');

        return response()->json([
            'plan' => $plan,
            'dashboard' => $this->service->dashboard($r->user(), $plan->id),
        ]);
    }

    public function savePillar(Request $r, ?int $id = null)
    {
        abort_unless($r->user()->canDo('strategy.manage'), 403);
        $data = $r->validate([
            'plan_id' => 'required|integer',
            'name' => 'required|string|max:160',
            'perspective' => 'nullable|in:financial,customer,internal_operations,people_learning,governance_esg',
            'weight_percent' => 'required|numeric|min:0|max:100',
            'owner_name' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:2000',
        ]);

        $pillar = $this->service->savePillar($r->user(), $data, $id);

        return response()->json([
            'pillar' => $pillar,
            'dashboard' => $this->service->dashboard($r->user(), $pillar->plan_id),
        ], $id ? 200 : 201);
    }

    public function deletePillar(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('strategy.manage'), 403);
        $planId = $r->integer('plan_id') ?: null;
        $this->service->deletePillar($r->user(), $id);

        return response()->json(['dashboard' => $this->service->dashboard($r->user(), $planId)]);
    }

    public function saveKpi(Request $r, ?int $id = null)
    {
        abort_unless($r->user()->canDo('strategy.manage'), 403);
        $data = $r->validate([
            'plan_id' => 'required|integer',
            'pillar_id' => 'required|integer',
            'department' => 'required|string|max:40',
            'title' => 'required|string|max:200',
            'unit' => 'nullable|string|max:24',
            'metric_source' => 'nullable|in:manual,gl_revenue,gl_profit,gl_cash_balance,projects_completed,tenders_won,compliance_score',
            'baseline_value' => 'nullable|numeric',
            'target_value' => 'required|numeric',
            'current_value' => 'nullable|numeric',
            'weight_percent' => 'nullable|numeric|min:0|max:100',
            'owner_name' => 'nullable|string|max:120',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
        ]);

        $kpi = $this->service->saveKpi($r->user(), $data, $id);

        return response()->json([
            'kpi' => $kpi,
            'dashboard' => $this->service->dashboard($r->user(), $kpi->plan_id),
        ], $id ? 200 : 201);
    }

    public function deleteKpi(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('strategy.manage'), 403);
        $planId = $r->integer('plan_id') ?: null;
        $this->service->deleteKpi($r->user(), $id);

        return response()->json(['dashboard' => $this->service->dashboard($r->user(), $planId)]);
    }

    public function recordCheckin(Request $r)
    {
        abort_unless($r->user()->canDo('strategy.checkin'), 403);
        $data = $r->validate([
            'kpi_id' => 'required|integer',
            'period_label' => 'required|string|max:32',
            'reported_value' => 'nullable|numeric',
            'variance_commentary' => 'nullable|string|max:3000',
            'corrective_action' => 'nullable|string|max:3000',
            'action_due_date' => 'nullable|date',
        ]);

        $checkin = $this->service->recordCheckin($r->user(), $data);

        return response()->json([
            'checkin' => $checkin,
            'dashboard' => $this->service->dashboard($r->user(), $checkin->plan_id),
        ], 201);
    }

    public function aiBrief(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('strategy.view'), 403);

        return response()->json($this->service->generateAiBrief($r->user(), $id));
    }

    public function boardScorecardView(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('strategy.view'), 403);
        $board = $this->service->dashboard($r->user(), $id);
        abort_unless($board['active_plan'] !== null, 404);
        $company = Company::where('tenant_id', $r->user()->tenant_id)->first();

        return view('strategy.board-scorecard', [
            'company' => $company,
            'board' => $board,
            'generatedAt' => now()->format('d M Y H:i'),
        ]);
    }
}
