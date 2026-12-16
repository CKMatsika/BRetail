<?php

namespace Tests\Feature;

use App\Models\AssetFuelLog;
use App\Models\AssetMaintenanceLog;
use App\Models\AssetTyre;
use App\Models\Branch;
use App\Models\FixedAsset;
use App\Models\FreightLoad;
use App\Models\TenantModule;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FleetIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_fleet_contribution_disposal_tyre_brands_driver_scorecard_and_payroll_bonus_sync(): void
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Fleet Director',
            'email' => 'fleet@betterlink.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Haulage Pvt Ltd',
            'industry' => 'transport_logistics',
            'base_currency' => 'USD',
            'branch_name' => 'Harare Depot',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Harare Yard',
        ]);

        DB::table('tenant_subscriptions')->where('tenant_id', $owner->tenant_id)->update(['status' => 'active']);
        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['assets', 'logistics_freight'] as $k) {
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
        DB::table('accounting_settings')->where('tenant_id', $owner->tenant_id)->update(['live_enabled' => true]);

        $branch = Branch::where('tenant_id', $owner->tenant_id)->firstOrFail();

        // Truck 1: Profitable truck (AEZ-1001)
        $truckGood = FixedAsset::create([
            'tenant_id' => $owner->tenant_id,
            'branch_id' => $branch->id,
            'asset_tag' => 'TRK-01',
            'name' => 'Scania R500 #1',
            'category' => 'vehicle',
            'registration_number' => 'AEZ-1001',
            'purchase_date' => '2024-01-01',
            'purchase_cost' => 80000,
            'salvage_value' => 10000,
            'useful_life_months' => 60,
            'accumulated_depreciation' => 10000,
            'current_odometer' => 160000,
            'currency' => 'USD',
            'status' => 'active',
        ]);

        // Truck 2: High-repair disposal candidate (AEZ-9999: NBV $20k, repairs $9k => 45% > 35% => DISPOSE_REPLACE)
        $truckBad = FixedAsset::create([
            'tenant_id' => $owner->tenant_id,
            'branch_id' => $branch->id,
            'asset_tag' => 'TRK-02',
            'name' => 'Old Freightliner #2',
            'category' => 'vehicle',
            'registration_number' => 'AEZ-9999',
            'purchase_date' => '2019-01-01',
            'purchase_cost' => 60000,
            'salvage_value' => 5000,
            'useful_life_months' => 60,
            'accumulated_depreciation' => 40000,
            'current_odometer' => 480000,
            'currency' => 'USD',
            'status' => 'active',
        ]);

        AssetMaintenanceLog::create([
            'tenant_id' => $owner->tenant_id,
            'asset_id' => $truckBad->id,
            'service_date' => now()->format('Y-m-d'),
            'service_type' => 'repair',
            'vendor' => 'Harare Diesel Workshop',
            'cost' => 9000,
        ]);

        // Tyres: Michelin ($500 for 100,000km = $5/1000km) vs BudgetBrand ($300 for 30,000km = $10/1000km)
        AssetTyre::create([
            'tenant_id' => $owner->tenant_id,
            'asset_id' => $truckGood->id,
            'position' => 'Steer Left',
            'tyre_number' => 'MICH-001',
            'brand' => 'Michelin',
            'fitted_date' => '2025-01-01',
            'fitted_odometer' => 60000,
            'removed_odometer' => 160000,
            'cost' => 500,
            'status' => 'replaced',
        ]);
        AssetTyre::create([
            'tenant_id' => $owner->tenant_id,
            'asset_id' => $truckBad->id,
            'position' => 'Drive Left',
            'tyre_number' => 'BUD-001',
            'brand' => 'BudgetBrand',
            'fitted_date' => '2025-06-01',
            'fitted_odometer' => 450000,
            'removed_odometer' => 480000,
            'cost' => 300,
            'status' => 'damaged',
        ]);

        // Delivered Trips & Fuel Logs for Driver "Tapiwa Gondo" (35 L/100km <= 38 target!)
        FreightLoad::create([
            'tenant_id' => $owner->tenant_id,
            'branch_id' => $branch->id,
            'load_number' => 'LD-202612-0001',
            'cargo_description' => '30MT Fertiliser',
            'origin' => 'Beira',
            'destination' => 'Harare',
            'quantity' => 30,
            'unit' => 'MT',
            'loading_date' => now()->format('Y-m-d'),
            'target_rate_usd' => 2500,
            'client_billing_rate_usd' => 3200,
            'is_own_fleet' => true,
            'assigned_truck_reg' => 'AEZ-1001',
            'assigned_driver_name' => 'Tapiwa Gondo',
            'status' => 'delivered',
        ]);
        AssetFuelLog::create([
            'tenant_id' => $owner->tenant_id,
            'asset_id' => $truckGood->id,
            'fill_date' => now()->subDays(3)->format('Y-m-d'),
            'litres' => 175,
            'price_per_litre' => 1.60,
            'total_cost' => 280,
            'odometer' => 159000,
            'driver_name' => 'Tapiwa Gondo',
        ]);
        AssetFuelLog::create([
            'tenant_id' => $owner->tenant_id,
            'asset_id' => $truckGood->id,
            'fill_date' => now()->format('Y-m-d'),
            'litres' => 175,
            'price_per_litre' => 1.60,
            'total_cost' => 280,
            'odometer' => 160000,
            'driver_name' => 'Tapiwa Gondo',
        ]);

        // 1. Fetch Fleet Intelligence Analytics
        $intel = $this->actingAs($owner)->getJson('/assets/intelligence')->assertOk()->json();
        $byReg = collect($intel['assets_contribution'])->keyBy('registration_number');

        $this->assertEquals('RETAIN', $byReg['AEZ-1001']['recommendation']);
        $this->assertEquals('DISPOSE_REPLACE', $byReg['AEZ-9999']['recommendation']);
        $this->assertEquals(100.0, $byReg['AEZ-1001']['revenue_share_percent']);

        // Best tyre brand is Michelin ($5/1000km vs BudgetBrand $10/1000km)
        $this->assertEquals('Michelin', $intel['tyre_brands'][0]['brand']);
        $this->assertEquals(5.0, (float) $intel['tyre_brands'][0]['cost_per_1000km_usd']);

        // 2. AI Advisory (deterministic fallback when key not set)
        $adv = $this->actingAs($owner)->postJson('/assets/intelligence/ai-advisory')->assertOk()->json();
        $this->assertStringContainsString('Michelin', $adv['tyre_brand_verdict']);

        // 3. Calculate Driver Performance Bonuses & Sync to Payroll/GL
        $calc = $this->actingAs($owner)->postJson('/assets/bonuses/calculate', [
            'period_label' => '2026-12',
            'bonus_per_trip_usd' => 30,
            'fuel_saving_bonus_usd' => 50,
            'target_l100km' => 38,
            'theft_penalty_usd' => 100,
        ])->assertCreated()->json();

        $bonusId = $calc['bonuses'][0]['id'];
        // 1 trip ($30) + fuel saving bonus ($50, 35L/100km <= 38) = $80
        $this->assertEquals(80.0, (float) $calc['bonuses'][0]['net_bonus_usd']);

        $synced = $this->actingAs($owner)->postJson("/assets/bonuses/{$bonusId}/sync-payroll")
            ->assertOk()
            ->json('bonus');
        $this->assertEquals('synced_to_payroll', $synced['status']);
        $this->assertNotNull($synced['journal_batch_id']);
    }
}
