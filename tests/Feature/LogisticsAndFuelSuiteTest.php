<?php

namespace Tests\Feature;

use App\Models\FuelTank;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LogisticsAndFuelSuiteTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Fleet & Fuel Director',
            'email' => 'ops@zimfreight.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Logistics & Fuel Pvt Ltd',
            'industry' => 'transport_logistics',
            'base_currency' => 'USD',
            'branch_name' => 'Msasa Depot',
            'branch_code' => 'MSA',
            'warehouse_name' => 'Msasa 3PL Warehouse',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['logistics_freight', 'fuel_forecourt'] as $k) {
            TenantModule::updateOrCreate(
                ['tenant_id' => $owner->tenant_id, 'key' => $k],
                ['enabled' => true, 'settings' => ['preferred' => true]]
            );
        }

        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);
        DB::table('accounting_settings')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['live_enabled' => true]);

        return $owner->fresh();
    }

    public function test_direct_load_exchange_indrive_bidding_transporter_pwa_and_pod_gl(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)->get('/logistics_freight')->assertOk();
        $dash = $this->actingAs($owner)->getJson('/freight/data')->assertOk()->json();
        $slug = $dash['portal_slug'];

        // 1. Transporter App PWA & Manifest load publicly
        $this->get("/freight-app/{$slug}")->assertOk()->assertSee('Direct Transporter Load Exchange');
        $this->get("/freight-app/{$slug}/manifest.json")->assertOk()->assertJsonFragment(['display' => 'standalone']);

        // 2. Transporter self-registers via Mobile App
        $reg = $this->postJson("/freight-app/{$slug}/register", [
            'company_name' => 'Zambezi Bulk Haulage Pvt Ltd',
            'contact_name' => 'Tinashe Moyo',
            'phone' => '+263773112233',
            'pin' => '5544',
            'git_policy_number' => 'GIT-ZIM-9901',
            'zera_hazmat_permit' => 'ZERA-HZ-442',
            'fleet_types' => '30MT Flatbed, 40000L Fuel Tanker',
            'truck_count' => 8,
        ])->assertCreated()->json();
        $transporterId = $reg['transporter']['id'];
        $token = $reg['token'];

        // 3. Shipper verifies the transporter & posts a Load ($1,500 target offer)
        $this->actingAs($owner)->postJson("/freight/transporters/{$transporterId}/verify", ['status' => 'verified'])->assertOk();

        $loadId = $this->actingAs($owner)->postJson('/freight/loads', [
            'client_name' => 'CBZ Agro-Yield',
            'cargo_category' => 'agri_inputs',
            'cargo_description' => '30MT Compound C Fertiliser (CBZ Agro-Yield)',
            'origin' => 'Harare Msasa Plant',
            'destination' => 'Karoi GMB Depot',
            'required_truck_type' => '30MT Flatbed',
            'quantity' => 30,
            'unit' => 'MT',
            'target_rate_usd' => 1500,
            'client_billing_rate_usd' => 4500,
        ])->assertCreated()->json('load.id');

        // 4. Transporter submits InDrive-style counter-offer bid ($1,420) from Mobile App
        $bidId = $this->withHeader('X-Transporter-Token', $token)
            ->postJson("/freight-app/{$slug}/bid", [
                'load_id' => $loadId,
                'accept_target_rate' => false,
                'bid_amount_usd' => 1420,
                'truck_reg' => 'AEZ-9981',
                'driver_name' => 'Blessing Ncube',
            ])->assertCreated()->json('bid.id');

        // 5. Shipper awards bid in 1 click
        $this->actingAs($owner)->postJson("/freight/bids/{$bidId}/award")->assertOk();

        // 6. Transporter confirms POD delivery from phone -> auto-posts Live GL Freight Payable!
        $podRes = $this->withHeader('X-Transporter-Token', $token)
            ->postJson("/freight-app/{$slug}/trips/{$loadId}", [
                'status' => 'delivered',
                'delivered_quantity' => 30,
                'pod_reference' => 'POD-KAROI-881',
            ])->assertOk()->json('load');

        $this->assertEquals('delivered', $podRes['status']);
        $this->assertEquals(1420.0, (float) $podRes['agreed_rate_usd']);
        $this->assertNotNull($podRes['journal_batch_id']);

        // 7. 3PL Warehouse storage booking
        $stor = $this->actingAs($owner)->postJson('/freight/storage', [
            'client_name' => 'CBZ Agribusiness',
            'cargo_description' => '200MT Maize Seed Buffer Stock',
            'quantity' => 200,
            'unit' => 'MT',
            'check_in_date' => now()->subDays(10)->format('Y-m-d'),
            'check_out_date' => now()->format('Y-m-d'),
            'rate_per_unit_day_usd' => 0.40,
        ])->assertCreated()->json('booking');

        $this->assertEquals(800.0, (float) $stor['total_charge_usd']);

        // 8. Cross-Border Clearing (ZIMRA Condemnation + 5 border days - 2 free = 3 billable days * $250 = $750 demurrage)
        $clr = $this->actingAs($owner)->postJson('/freight/clearing', [
            'load_id' => $loadId,
            'border_post' => 'Forbes / Machipanda',
            'clearing_agency_name' => 'Manica Freight Clearing',
            'asycuda_entry_number' => 'ZW-ASY-2026-9910',
            'paperwork_stage' => 'condemned_detained',
            'zimra_duty_usd' => 1200,
            'zimra_import_vat_usd' => 450,
            'clearing_agency_fee_usd' => 300,
            'border_arrival_date' => now()->subDays(5)->format('Y-m-d'),
            'border_exit_date' => now()->format('Y-m-d'),
            'free_standing_days' => 2,
            'demurrage_rate_per_day_usd' => 250,
            'inspection_notes' => 'ZIMRA physical inspection hold',
        ])->assertCreated()->json('clearing');

        $this->assertTrue((bool) $clr['zimra_condemned_detained']);
        $this->assertEquals(3, (int) $clr['billable_demurrage_days']);
        $this->assertEquals(750.0, (float) $clr['total_demurrage_usd']);

        // 9. Split Settlement: Loading Cash Advance ($500) + Fuel Advance Voucher ($600 / 375L)
        $this->actingAs($owner)->postJson('/freight/settlements', [
            'load_id' => $loadId,
            'entry_type' => 'loading_advance_cash',
            'amount_usd' => 500,
            'payment_channel' => 'bank_eft',
            'payout_reference' => 'CBZ-EFT-101',
        ])->assertCreated();

        $this->actingAs($owner)->postJson('/freight/settlements', [
            'load_id' => $loadId,
            'entry_type' => 'fuel_advance_voucher',
            'amount_usd' => 600,
            'fuel_litres' => 375,
            'payment_channel' => 'fuel_station_voucher',
            'payout_reference' => 'FUEL-VCH-44',
        ])->assertCreated();

        // Net POD Balance = $1420 agreed + $750 demurrage - $500 cash adv - $600 fuel adv = $1070
        $afterSettle = $this->actingAs($owner)->getJson('/freight/data')->assertOk()->json();
        $this->assertEquals(1070.0, (float) $afterSettle['loads'][0]['net_pod_balance_usd']);

        // Export Bank / EcoCash Payout CSV
        $this->actingAs($owner)->get('/freight/payouts/export-csv')
            ->assertOk()
            ->assertSee('Zambezi Bulk Haulage Pvt Ltd')
            ->assertSee('1070');

        // 10. Driver & Border Runner Trip Expense
        $this->actingAs($owner)->postJson('/freight/trip-expenses', [
            'load_id' => $loadId,
            'category' => 'border_runner',
            'description' => 'Forbes border runner & gate facilitation',
            'amount_usd' => 85,
            'paid_to' => 'Border Runner Agent',
        ])->assertCreated();

        // 11. Anti-Theft Fuel Telemetry Webhook: Stationary Siphon (-80L @ 0 km/h) & Fake Refill Receipt (500L voucher vs 380L actual)
        $siphon = $this->postJson("/freight-app/{$slug}/telemetry", [
            'load_id' => $loadId,
            'truck_reg' => 'AEZ-9981',
            'tracker_vendor' => 'teltonika',
            'speed_kmh' => 0,
            'ignition_on' => false,
            'previous_fuel_litres' => 600,
            'current_fuel_litres' => 520,
        ])->assertCreated()->json('telemetry');

        $this->assertEquals('siphon_suspected', $siphon['alert_type']);
        $this->assertEquals('critical', $siphon['severity']);

        $mismatch = $this->postJson("/freight-app/{$slug}/telemetry", [
            'load_id' => $loadId,
            'truck_reg' => 'AEZ-9981',
            'tracker_vendor' => 'omnicomm',
            'speed_kmh' => 0,
            'ignition_on' => false,
            'previous_fuel_litres' => 200,
            'current_fuel_litres' => 580,
            'expected_refill_litres' => 500,
        ])->assertCreated()->json('telemetry');

        $this->assertEquals('refill_mismatch', $mismatch['alert_type']);
        $this->assertEquals('critical', $mismatch['severity']);

        // 12. Periodic Per-Load & Per-Truck P&L (Revenue $4,500 - Subcontract $1,420 - Clearing/Demurrage $2,700 - Trip Exp $85 = $295 Net Profit)
        $this->assertNotNull($podRes['revenue_journal_id']);
        $this->assertNotNull($clr['journal_batch_id']);
        $pnl = $this->actingAs($owner)->getJson('/freight/pnl')->assertOk()->json();
        $this->assertEquals(4500.0, (float) $pnl['totals']['revenue_usd']);
        $this->assertEquals(295.0, (float) $pnl['totals']['net_profit_usd']);
        $this->assertEquals('AEZ-9981', $pnl['per_truck'][0]['truck_reg']);
        $this->assertEquals(295.0, (float) $pnl['per_truck'][0]['net_profit_usd']);

        $this->actingAs($owner)->get('/freight/pnl/print')
            ->assertOk()
            ->assertSee('Periodic Income Statement')
            ->assertSee('AEZ-9981');

        // 13. Non-Logistics Organisation Isolation: Law Firm does NOT see Logistics or Fuel Forecourt
        $lawOwner = app(Onboarding::class)->register([
            'name' => 'Managing Partner',
            'email' => 'partner@zimlaw.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Moyo & Partners Legal',
            'industry' => 'law_firm',
            'base_currency' => 'USD',
            'branch_name' => 'Harare Chambers',
            'branch_code' => 'CHM',
            'warehouse_name' => 'Library',
        ]);
        DB::table('tenant_subscriptions')->where('tenant_id', $lawOwner->tenant_id)->update(['status' => 'active']);
        $this->actingAs($lawOwner)->get('/logistics_freight')->assertStatus(403);
        $this->actingAs($lawOwner)->get('/fuel_forecourt')->assertStatus(403);
    }

    public function test_fuel_forecourt_tanks_delivery_shift_gl_dip_alert_and_fleet_accounts(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)->get('/fuel_forecourt')->assertOk();

        // 1. Add Diesel Underground Tank (10,000L opening @ $1.60/L)
        $tankId = $this->actingAs($owner)->postJson('/fuel/tanks', [
            'tank_code' => 'T1-D50',
            'fuel_grade' => 'Diesel 50ppm',
            'capacity_litres' => 45000,
            'current_book_litres' => 10000,
            'pump_price_usd' => 1.60,
            'cost_per_litre_usd' => 1.38,
        ])->assertCreated()->json('tank.id');

        // 2. Receive Bulk Tanker Delivery (+20,000L => 30,000L book stock)
        $this->actingAs($owner)->postJson('/fuel/deliveries', [
            'tank_id' => $tankId,
            'waybill_number' => 'NOIC-WB-7712',
            'supplier_name' => 'NOIC Msasa',
            'tanker_reg' => 'AFG-1122',
            'litres_delivered' => 20000,
            'unit_cost_usd' => 1.38,
        ])->assertCreated();

        // 3. Close Morning Pump Shift (1,000L sold => $1,600 expected; collected $1,580 => -$20 shortage, posts GL, book stock -> 29,000L)
        $shift = $this->actingAs($owner)->postJson('/fuel/shifts', [
            'tank_id' => $tankId,
            'shift_name' => 'Morning',
            'pump_nozzle' => 'Pump 1 - Diesel',
            'attendant_name' => 'Simba Choto',
            'opening_meter' => 50000,
            'closing_meter' => 51000,
            'cash_collected_usd' => 1000,
            'card_ecocash_usd' => 400,
            'fleet_coupons_usd' => 180,
        ])->assertCreated()->json('shift');

        $this->assertEquals(1000.0, (float) $shift['litres_sold']);
        $this->assertEquals(1600.0, (float) $shift['expected_sales_usd']);
        $this->assertEquals(-20.0, (float) $shift['variance_usd']);
        $this->assertNotNull($shift['journal_batch_id']);
        $this->assertEquals(29000.0, (float) FuelTank::withoutGlobalScopes()->find($tankId)->current_book_litres);

        // 4. Physical Dip shows 28,500L vs 29,000L book (-500L = -1.724% > 0.5% => ZERA alert triggered!)
        $dip = $this->actingAs($owner)->postJson('/fuel/dips', [
            'tank_id' => $tankId,
            'physical_dip_litres' => 28500,
            'notes' => 'Investigate underground line loss',
        ])->assertCreated()->json('dip');

        $this->assertEquals(-500.0, (float) $dip['variance_litres']);
        $this->assertTrue((bool) $dip['alert_triggered']);

        // 5. Corporate Fleet Fuel Account
        $this->actingAs($owner)->postJson('/fuel/fleets', [
            'company_name' => 'Swift Transport Pvt Ltd',
            'contact_phone' => '+263772000111',
            'credit_limit_usd' => 15000,
            'allowed_vehicles' => 'AEZ-1001, AEZ-1002',
        ])->assertCreated();
    }
}
