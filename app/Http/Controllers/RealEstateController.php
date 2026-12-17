<?php

namespace App\Http\Controllers;

use App\Services\Suite\RealEstateService;
use Illuminate\Http\Request;

class RealEstateController
{
    public function __construct(private readonly RealEstateService $service) {}

    public function data(Request $r)
    {
        abort_unless($r->user()->canDo('property.view'), 403);

        return response()->json($this->service->dashboard($r->user()));
    }

    public function saveProperty(Request $r)
    {
        abort_unless($r->user()->canDo('property.manage'), 403);
        $data = $r->validate([
            'name' => 'required|string|max:160',
            'property_type' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'landlord_name' => 'nullable|string|max:160',
            'landlord_bank_details' => 'nullable|string|max:255',
            'commission_percent' => 'nullable|numeric|min:0|max:50',
            'total_gla_sqm' => 'nullable|numeric|min:0',
            'market_valuation_usd' => 'nullable|numeric|min:0',
            'municipal_account' => 'nullable|string|max:80',
        ]);

        return response()->json([
            'property' => $this->service->saveProperty($r->user(), $data),
            'dashboard' => $this->service->dashboard($r->user()),
        ], 201);
    }

    public function saveUnit(Request $r)
    {
        abort_unless($r->user()->canDo('property.manage'), 403);
        $data = $r->validate([
            'property_id' => 'required|integer',
            'unit_code' => 'required|string|max:40',
            'unit_type' => 'nullable|string|max:40',
            'area_sqm' => 'nullable|numeric|min:0',
            'monthly_rent_usd' => 'required|numeric|min:0',
            'monthly_levy_usd' => 'nullable|numeric|min:0',
            'zesa_meter' => 'nullable|string|max:60',
        ]);

        return response()->json([
            'unit' => $this->service->saveUnit($r->user(), $data),
            'dashboard' => $this->service->dashboard($r->user()),
        ], 201);
    }

    public function createLease(Request $r)
    {
        abort_unless($r->user()->canDo('property.manage'), 403);
        $data = $r->validate([
            'unit_id' => 'required|integer',
            'tenant_name' => 'required|string|max:160',
            'tenant_phone' => 'required|string|max:40',
            'tenant_email' => 'nullable|email|max:160',
            'portal_pin' => 'nullable|string|min:4|max:6',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'monthly_rent_usd' => 'nullable|numeric|min:0',
            'monthly_levy_usd' => 'nullable|numeric|min:0',
            'deposit_held_usd' => 'nullable|numeric|min:0',
            'escalation_percent' => 'nullable|numeric|min:0|max:100',
        ]);

        return response()->json([
            'lease' => $this->service->createLease($r->user(), $data),
            'dashboard' => $this->service->dashboard($r->user()),
        ], 201);
    }

    public function generateRentRoll(Request $r)
    {
        abort_unless($r->user()->canDo('property.manage'), 403);
        $data = $r->validate(['billing_month' => 'required|string|max:16']);

        return response()->json([
            ...$this->service->generateRentRoll($r->user(), $data['billing_month']),
            'dashboard' => $this->service->dashboard($r->user()),
        ], 201);
    }

    public function recordPayment(Request $r, int $invoiceId)
    {
        abort_unless($r->user()->canDo('property.manage'), 403);
        $data = $r->validate([
            'amount_usd' => 'required|numeric|min:0.01',
            'payment_ref' => 'nullable|string|max:100',
        ]);

        return response()->json([
            'invoice' => $this->service->recordRentPayment($r->user(), $r->user()->tenant_id, $invoiceId, (float) $data['amount_usd'], $data['payment_ref'] ?? 'BANK-EFT'),
            'dashboard' => $this->service->dashboard($r->user()),
        ]);
    }

    public function generateDisbursement(Request $r)
    {
        abort_unless($r->user()->canDo('property.manage'), 403);
        $data = $r->validate([
            'property_id' => 'required|integer',
            'period_month' => 'required|string|max:16',
        ]);

        return response()->json([
            'disbursement' => $this->service->generateLandlordDisbursement($r->user(), (int) $data['property_id'], $data['period_month']),
            'dashboard' => $this->service->dashboard($r->user()),
        ], 201);
    }

    public function saveTicket(Request $r)
    {
        abort_unless($r->user()->canDo('property.manage'), 403);
        $data = $r->validate([
            'property_id' => 'required|integer',
            'lease_id' => 'nullable|integer',
            'reported_by' => 'nullable|string|max:120',
            'category' => 'nullable|string|max:40',
            'description' => 'required|string|max:500',
            'charge_to' => 'nullable|in:landlord,tenant,agency',
            'cost_usd' => 'nullable|numeric|min:0',
            'status' => 'nullable|in:open,in_progress,resolved',
        ]);

        return response()->json([
            'ticket' => $this->service->saveTicket($r->user()->tenant_id, $data),
            'dashboard' => $this->service->dashboard($r->user()),
        ], 201);
    }

    public function saveStandSale(Request $r)
    {
        abort_unless($r->user()->canDo('property.manage'), 403);
        $data = $r->validate([
            'property_id' => 'required|integer',
            'stand_or_unit_ref' => 'required|string|max:60',
            'area_sqm' => 'nullable|numeric|min:0',
            'buyer_name' => 'required|string|max:160',
            'buyer_phone' => 'nullable|string|max:40',
            'sale_price_usd' => 'required|numeric|min:1',
            'deposit_paid_usd' => 'nullable|numeric|min:0',
            'instalments_paid_usd' => 'nullable|numeric|min:0',
            'tenure_months' => 'nullable|integer|min:1|max:240',
            'title_stage' => 'nullable|string|max:32',
        ]);

        return response()->json([
            'stand_sale' => $this->service->saveStandSale($r->user(), $data),
            'dashboard' => $this->service->dashboard($r->user()),
        ], 201);
    }
}
