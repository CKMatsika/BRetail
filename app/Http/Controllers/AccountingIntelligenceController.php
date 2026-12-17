<?php

namespace App\Http\Controllers;

use App\Services\Suite\AccountingIntelligenceService;
use Illuminate\Http\Request;

class AccountingIntelligenceController
{
    public function __construct(private readonly AccountingIntelligenceService $service) {}

    public function overview(Request $r)
    {
        abort_unless($r->user()->canDo('accounting.view'), 403);
        $divId = $r->query('division_id') ? (int) $r->query('division_id') : null;

        return response()->json($this->service->overview($r->user(), $r->query('fiscal_year'), $divId));
    }

    public function divisions(Request $r)
    {
        abort_unless($r->user()->canDo('accounting.view'), 403);

        return response()->json($this->service->divisionalConsolidation($r->user(), $r->query('fiscal_year')));
    }

    public function saveBudget(Request $r)
    {
        abort_unless($r->user()->canDo('accounting.manage') || $r->user()->canDo('accounting.view'), 403);
        $data = $r->validate([
            'account_id' => 'required|integer',
            'fiscal_year' => 'nullable|string|max:16',
            'annual_budget_usd' => 'nullable|numeric|min:0',
            'monthly_budget_usd' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:255',
        ]);

        $budget = $this->service->saveBudget($r->user(), $data);

        return response()->json([
            'budget' => $budget,
            'overview' => $this->service->overview($r->user(), $budget->fiscal_year),
        ], 201);
    }

    public function saveBankRule(Request $r)
    {
        abort_unless($r->user()->canDo('accounting.manage') || $r->user()->canDo('accounting.view'), 403);
        $data = $r->validate([
            'rule_name' => 'required|string|max:120',
            'match_keyword' => 'required|string|max:120',
            'direction' => 'nullable|in:any,money_in,money_out',
            'account_id' => 'required|integer',
            'vat_rate' => 'nullable|numeric|min:0|max:50',
        ]);

        $rule = $this->service->saveBankRule($r->user(), $data);

        return response()->json([
            'rule' => $rule,
            'overview' => $this->service->overview($r->user()),
        ], 201);
    }

    public function deleteBankRule(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('accounting.manage') || $r->user()->canDo('accounting.view'), 403);
        $this->service->deleteBankRule($r->user(), $id);

        return response()->json(['overview' => $this->service->overview($r->user())]);
    }

    public function toggleWatchlist(Request $r)
    {
        abort_unless($r->user()->canDo('accounting.view'), 403);
        $data = $r->validate(['account_id' => 'required|integer']);
        $pinned = $this->service->toggleWatchlist($r->user(), (int) $data['account_id']);

        return response()->json([
            'pinned' => $pinned,
            'overview' => $this->service->overview($r->user()),
        ]);
    }

    public function aiSuggestCategory(Request $r)
    {
        abort_unless($r->user()->canDo('accounting.view'), 403);
        $data = $r->validate([
            'narration' => 'required|string|max:300',
            'amount' => 'nullable|numeric',
        ]);

        return response()->json(
            $this->service->aiSuggestCategory($r->user(), $data['narration'], (float) ($data['amount'] ?? 0))
        );
    }

    public function aiCfoNarrative(Request $r)
    {
        abort_unless($r->user()->canDo('accounting.view'), 403);

        return response()->json($this->service->aiCfoNarrative($r->user()));
    }

    public function postAcceptedAaje(Request $r, int $adjustmentId)
    {
        abort_unless($r->user()->canDo('accounting.manage') || $r->user()->canDo('audit_practice.manage'), 403);

        return response()->json([
            ...$this->service->postAcceptedAaje($r->user(), $adjustmentId),
            'overview' => $this->service->overview($r->user()),
        ], 201);
    }
}
