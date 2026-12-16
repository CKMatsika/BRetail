<?php

namespace App\Http\Controllers;

use App\Services\Suite\LogisticsFuelService;
use Illuminate\Http\Request;

class LogisticsFuelController
{
    public function __construct(private readonly LogisticsFuelService $service) {}

    // --- LOGISTICS & DIRECT LOAD EXCHANGE ---
    public function freightData(Request $r)
    {
        abort_unless($r->user()->canDo('freight.view'), 403);

        return response()->json($this->service->freightDashboard($r->user()));
    }

    public function saveTransporter(Request $r)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $data = $r->validate([
            'company_name' => 'required|string|max:160',
            'contact_name' => 'required|string|max:120',
            'phone' => 'required|string|max:40',
            'email' => 'nullable|email|max:160',
            'zimra_tin' => 'nullable|string|max:40',
            'git_policy_number' => 'nullable|string|max:80',
            'git_expiry_date' => 'nullable|date',
            'zera_hazmat_permit' => 'nullable|string|max:80',
            'fleet_types' => 'nullable|string|max:200',
            'truck_count' => 'nullable|integer|min:1|max:1000',
            'verification_status' => 'nullable|in:pending,verified,suspended',
            'pin' => 'nullable|string|min:4|max:6',
        ]);

        $t = $this->service->saveTransporter($r->user(), $data);

        return response()->json(['transporter' => $t, 'dashboard' => $this->service->freightDashboard($r->user())], 201);
    }

    public function verifyTransporter(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $data = $r->validate(['status' => 'required|in:pending,verified,suspended']);
        $t = $this->service->verifyTransporter($r->user(), $id, $data['status']);

        return response()->json(['transporter' => $t, 'dashboard' => $this->service->freightDashboard($r->user())]);
    }

    public function createLoad(Request $r)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $data = $r->validate([
            'client_name' => 'nullable|string|max:160',
            'cargo_category' => 'required|string|max:40',
            'cargo_description' => 'required|string|max:200',
            'origin' => 'required|string|max:160',
            'destination' => 'required|string|max:160',
            'required_truck_type' => 'nullable|string|max:60',
            'quantity' => 'required|numeric|min:0.1',
            'unit' => 'nullable|string|max:20',
            'loading_date' => 'nullable|date',
            'target_rate_usd' => 'required|numeric|min:1',
            'client_billing_rate_usd' => 'nullable|numeric|min:0',
            'is_own_fleet' => 'nullable|boolean',
            'assigned_truck_reg' => 'nullable|string|max:40',
            'assigned_driver_name' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
        ]);

        $load = $this->service->createLoad($r->user(), $data);

        return response()->json(['load' => $load, 'dashboard' => $this->service->freightDashboard($r->user())], 201);
    }

    public function awardBid(Request $r, int $bidId)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $load = $this->service->awardBid($r->user(), $bidId);

        return response()->json(['load' => $load, 'dashboard' => $this->service->freightDashboard($r->user())]);
    }

    public function updateLoadFulfilment(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $data = $r->validate([
            'status' => 'required|in:awarded,loading,in_transit,delivered,cancelled',
            'loaded_quantity' => 'nullable|numeric|min:0',
            'delivered_quantity' => 'nullable|numeric|min:0',
            'pod_reference' => 'nullable|string|max:80',
        ]);

        $load = $this->service->updateLoadFulfilment($r->user(), $id, $data);

        return response()->json(['load' => $load, 'dashboard' => $this->service->freightDashboard($r->user())]);
    }

    public function saveStorageBooking(Request $r)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $data = $r->validate([
            'client_name' => 'required|string|max:160',
            'cargo_description' => 'required|string|max:200',
            'quantity' => 'required|numeric|min:0.1',
            'unit' => 'nullable|string|max:20',
            'check_in_date' => 'nullable|date',
            'check_out_date' => 'nullable|date',
            'rate_per_unit_day_usd' => 'nullable|numeric|min:0',
        ]);

        $booking = $this->service->saveStorageBooking($r->user(), $data);

        return response()->json(['booking' => $booking, 'dashboard' => $this->service->freightDashboard($r->user())], 201);
    }

    public function saveClearingRecord(Request $r)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $data = $r->validate([
            'load_id' => 'required|integer',
            'border_post' => 'required|string|max:60',
            'clearing_agency_name' => 'required|string|max:160',
            'agent_contact' => 'nullable|string|max:120',
            'asycuda_entry_number' => 'nullable|string|max:80',
            'paperwork_stage' => 'required|string|max:40',
            'zimra_physical_inspection' => 'nullable|boolean',
            'zimra_condemned_detained' => 'nullable|boolean',
            'zimra_duty_usd' => 'nullable|numeric|min:0',
            'zimra_import_vat_usd' => 'nullable|numeric|min:0',
            'clearing_agency_fee_usd' => 'nullable|numeric|min:0',
            'border_arrival_date' => 'nullable|date',
            'border_exit_date' => 'nullable|date',
            'free_standing_days' => 'nullable|integer|min:0|max:30',
            'demurrage_rate_per_day_usd' => 'nullable|numeric|min:0',
            'inspection_notes' => 'nullable|string|max:1500',
        ]);

        $rec = $this->service->saveClearingRecord($r->user(), $data);

        return response()->json(['clearing' => $rec, 'dashboard' => $this->service->freightDashboard($r->user())], 201);
    }

    public function saveSettlementItem(Request $r)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $data = $r->validate([
            'load_id' => 'required|integer',
            'entry_type' => 'required|in:loading_advance_cash,fuel_advance_voucher,pod_balance_payout,short_delivery_claim,demurrage_credit',
            'entry_date' => 'nullable|date',
            'amount_usd' => 'required|numeric|min:0.01',
            'fuel_litres' => 'nullable|numeric|min:0',
            'payment_channel' => 'nullable|string|max:32',
            'payout_reference' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:1000',
        ]);

        $item = $this->service->saveSettlementItem($r->user(), $data);

        return response()->json(['settlement' => $item, 'dashboard' => $this->service->freightDashboard($r->user())], 201);
    }

    public function exportPayoutCsv(Request $r)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $csv = $this->service->exportPayoutCsv($r->user());

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="transporter-bank-payouts-'.now()->format('Y-m-d').'.csv"',
        ]);
    }

    public function saveTripExpense(Request $r)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $data = $r->validate([
            'load_id' => 'required|integer',
            'expense_date' => 'nullable|date',
            'category' => 'required|string|max:36',
            'description' => 'required|string|max:200',
            'amount_usd' => 'required|numeric|min:0.01',
            'paid_to' => 'nullable|string|max:120',
            'receipt_ref' => 'nullable|string|max:80',
        ]);

        $exp = $this->service->saveTripExpense($r->user(), $data);

        return response()->json(['expense' => $exp, 'dashboard' => $this->service->freightDashboard($r->user())], 201);
    }

    public function ingestTelemetry(Request $r)
    {
        abort_unless($r->user()->canDo('freight.manage'), 403);
        $data = $r->validate([
            'load_id' => 'nullable|integer',
            'truck_reg' => 'required|string|max:40',
            'tracker_vendor' => 'nullable|string|max:40',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'speed_kmh' => 'nullable|numeric|min:0',
            'ignition_on' => 'nullable|boolean',
            'odometer_km' => 'nullable|numeric|min:0',
            'km_travelled' => 'nullable|numeric|min:0',
            'previous_fuel_litres' => 'required|numeric|min:0',
            'current_fuel_litres' => 'required|numeric|min:0',
            'expected_refill_litres' => 'nullable|numeric|min:0',
            'tank_cap_opened' => 'nullable|boolean',
        ]);

        $log = $this->service->ingestTelemetryPing($r->user()->tenant_id, $data);

        return response()->json(['telemetry' => $log, 'dashboard' => $this->service->freightDashboard($r->user())], 201);
    }

    public function freightPnl(Request $r)
    {
        abort_unless($r->user()->canDo('freight.view'), 403);

        return response()->json($this->service->freightPnl($r->user(), $r->query('from'), $r->query('to')));
    }

    public function freightPnlView(Request $r)
    {
        abort_unless($r->user()->canDo('freight.view'), 403);
        $pnl = $this->service->freightPnl($r->user(), $r->query('from'), $r->query('to'));
        $company = \App\Models\Company::where('tenant_id', $r->user()->tenant_id)->first();

        return view('logistics.freight-pnl', [
            'company' => $company,
            'pnl' => $pnl,
            'generatedAt' => now()->format('d M Y H:i'),
        ]);
    }

    // --- FUEL SERVICE STATION & FORECOURT ---
    public function fuelData(Request $r)
    {
        abort_unless($r->user()->canDo('fuel.view'), 403);

        return response()->json($this->service->fuelDashboard($r->user()));
    }

    public function saveTank(Request $r)
    {
        abort_unless($r->user()->canDo('fuel.manage'), 403);
        $data = $r->validate([
            'tank_code' => 'required|string|max:32',
            'fuel_grade' => 'required|string|max:40',
            'capacity_litres' => 'required|numeric|min:100',
            'current_book_litres' => 'nullable|numeric|min:0',
            'pump_price_usd' => 'required|numeric|min:0.01',
            'cost_per_litre_usd' => 'nullable|numeric|min:0',
        ]);

        $tank = $this->service->saveTank($r->user(), $data);

        return response()->json(['tank' => $tank, 'dashboard' => $this->service->fuelDashboard($r->user())], 201);
    }

    public function recordDelivery(Request $r)
    {
        abort_unless($r->user()->canDo('fuel.manage'), 403);
        $data = $r->validate([
            'tank_id' => 'required|integer',
            'delivery_date' => 'nullable|date',
            'waybill_number' => 'required|string|max:60',
            'supplier_name' => 'required|string|max:160',
            'tanker_reg' => 'nullable|string|max:40',
            'litres_delivered' => 'required|numeric|min:1',
            'unit_cost_usd' => 'nullable|numeric|min:0',
        ]);

        $delivery = $this->service->recordDelivery($r->user(), $data);

        return response()->json(['delivery' => $delivery, 'dashboard' => $this->service->fuelDashboard($r->user())], 201);
    }

    public function recordShift(Request $r)
    {
        abort_unless($r->user()->canDo('fuel.shift'), 403);
        $data = $r->validate([
            'tank_id' => 'required|integer',
            'shift_date' => 'nullable|date',
            'shift_name' => 'nullable|string|max:32',
            'pump_nozzle' => 'required|string|max:40',
            'attendant_name' => 'required|string|max:120',
            'opening_meter' => 'required|numeric|min:0',
            'closing_meter' => 'required|numeric|min:0',
            'unit_price_usd' => 'nullable|numeric|min:0.01',
            'cash_collected_usd' => 'nullable|numeric|min:0',
            'card_ecocash_usd' => 'nullable|numeric|min:0',
            'fleet_coupons_usd' => 'nullable|numeric|min:0',
        ]);

        $shift = $this->service->recordShift($r->user(), $data);

        return response()->json(['shift' => $shift, 'dashboard' => $this->service->fuelDashboard($r->user())], 201);
    }

    public function recordDip(Request $r)
    {
        abort_unless($r->user()->canDo('fuel.shift'), 403);
        $data = $r->validate([
            'tank_id' => 'required|integer',
            'dip_date' => 'nullable|date',
            'physical_dip_litres' => 'required|numeric|min:0',
            'sync_book_to_dip' => 'nullable|boolean',
            'notes' => 'nullable|string|max:1000',
        ]);

        $dip = $this->service->recordDip($r->user(), $data);

        return response()->json(['dip' => $dip, 'dashboard' => $this->service->fuelDashboard($r->user())], 201);
    }

    public function saveFleetAccount(Request $r)
    {
        abort_unless($r->user()->canDo('fuel.manage'), 403);
        $data = $r->validate([
            'company_name' => 'required|string|max:160',
            'contact_phone' => 'nullable|string|max:40',
            'credit_limit_usd' => 'required|numeric|min:0',
            'current_balance_usd' => 'nullable|numeric|min:0',
            'allowed_vehicles' => 'nullable|string|max:255',
        ]);

        $acc = $this->service->saveFleetAccount($r->user(), $data);

        return response()->json(['account' => $acc, 'dashboard' => $this->service->fuelDashboard($r->user())], 201);
    }
}
