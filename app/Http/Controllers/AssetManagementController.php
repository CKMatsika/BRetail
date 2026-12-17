<?php

namespace App\Http\Controllers;

use App\Services\Suite\AssetManagementService;
use Illuminate\Http\Request;

class AssetManagementController
{
    public function __construct(private readonly AssetManagementService $service) {}

    public function data(Request $r)
    {
        abort_unless($r->user()->canDo('asset_mgmt.view'), 403);

        return response()->json($this->service->dashboard($r->user()));
    }

    public function saveMandate(Request $r)
    {
        abort_unless($r->user()->canDo('asset_mgmt.manage'), 403);
        $data = $r->validate([
            'client_or_fund_name' => 'required|string|max:160',
            'mandate_type' => 'nullable|string|max:40',
            'currency' => 'nullable|string|max:8',
            'custodian_bank' => 'nullable|string|max:120',
            'units_in_issue' => 'nullable|numeric|min:1',
            'management_fee_pct' => 'nullable|numeric|min:0|max:20',
            'performance_fee_pct' => 'nullable|numeric|min:0|max:50',
            'prescribed_asset_min_pct' => 'nullable|numeric|min:0|max:100',
            'cash_balance_usd' => 'nullable|numeric|min:0',
        ]);

        return response()->json([
            'mandate' => $this->service->saveMandate($r->user(), $data),
            'dashboard' => $this->service->dashboard($r->user()),
        ], 201);
    }

    public function saveHolding(Request $r)
    {
        abort_unless($r->user()->canDo('asset_mgmt.manage'), 403);
        $data = $r->validate([
            'mandate_id' => 'required|integer',
            'asset_class' => 'required|string|max:40',
            'instrument_name' => 'required|string|max:160',
            'ticker_or_isin' => 'nullable|string|max:40',
            'quantity' => 'nullable|numeric|min:0',
            'cost_basis_usd' => 'required|numeric|min:0',
            'market_value_usd' => 'required|numeric|min:0',
            'is_prescribed_asset' => 'nullable|boolean',
        ]);

        return response()->json([
            'holding' => $this->service->saveHolding($r->user(), $data),
            'dashboard' => $this->service->dashboard($r->user()),
        ], 201);
    }

    public function billFee(Request $r)
    {
        abort_unless($r->user()->canDo('asset_mgmt.manage'), 403);
        $data = $r->validate([
            'mandate_id' => 'required|integer',
            'period_label' => 'required|string|max:24',
            'performance_fee_usd' => 'nullable|numeric|min:0',
        ]);

        return response()->json([
            'billing' => $this->service->billMandateFee($r->user(), (int) $data['mandate_id'], $data['period_label'], (float) ($data['performance_fee_usd'] ?? 0)),
            'dashboard' => $this->service->dashboard($r->user()),
        ], 201);
    }

    public function aiCommentary(Request $r)
    {
        abort_unless($r->user()->canDo('asset_mgmt.view'), 403);

        return response()->json($this->service->aiPortfolioCommentary($r->user()));
    }
}
