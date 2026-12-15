<?php

namespace Tests\Feature;

use App\Models\TenantModule;
use App\Models\User;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AgricultureSuiteTest extends TestCase
{
    use RefreshDatabase;

    private function createAgriOwner(): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Agri Director',
            'email' => 'director@zimagri.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Agro-Inputs & Leaf Pvt Ltd',
            'industry' => 'tobacco_contract',
            'base_currency' => 'USD',
            'branch_name' => 'Karoi Depot',
            'branch_code' => 'KRI',
            'warehouse_name' => 'Karoi Input Store',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['agri_tobacco', 'agri_fertiliser'] as $k) {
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

    public function test_tobacco_contract_timb_lifecycle_stop_order_and_rbz_split(): void
    {
        $owner = $this->createAgriOwner();

        $this->actingAs($owner)->get('/agri_tobacco')->assertOk();

        // 1. Register TIMB Grower (2 ha @ $1000/ha min, 10% seasonal interest)
        $growerId = $this->actingAs($owner)->postJson('/agri/tobacco/growers', [
            'timb_grower_number' => 'V445566',
            'full_name' => 'Farai Nyathi',
            'national_id' => '63-554433A63',
            'phone' => '+263772112233',
            'season' => '2026/27',
            'district' => 'Hurungwe',
            'grower_class' => 'small_scale',
            'contracted_hectares' => 2.0,
            'timb_min_package_per_ha' => 1000.0,
            'interest_rate_seasonal' => 10.0,
        ])->assertCreated()->json('grower.id');

        // 2. Issue $2,000 of Compound C Fertiliser -> posts Grower Loan to Live GL ($2,200 total due with 10% interest)
        $issueRes = $this->actingAs($owner)->postJson('/agri/tobacco/inputs', [
            'grower_id' => $growerId,
            'category' => 'fertiliser',
            'item_description' => 'Compound C (6-15-12) 50kg',
            'quantity' => 50,
            'unit' => 'bags',
            'unit_cost_usd' => 40.00,
        ])->assertCreated()->json();
        $this->assertNotNull($issueRes['issue']['journal_batch_id']);
        $this->assertTrue($issueRes['dashboard']['growers'][0]['timb_package_compliant']);

        // 3. Log Agronomy Visit
        $this->actingAs($owner)->postJson('/agri/tobacco/visits', [
            'grower_id' => $growerId,
            'crop_stage' => 'reaping',
            'planted_hectares' => 2.0,
            'estimated_yield_kg' => 4500,
            'crop_health' => 'excellent',
            'alp_verified' => true,
            'woodlot_verified' => true,
        ])->assertCreated();

        // 4. Record Contract Sales Floor Bale (1000kg @ $4.00/kg = $4,000 gross -> levies deducted, full $2,200 stop-order recovered, 75%/25% RBZ split)
        $baleRes = $this->actingAs($owner)->postJson('/agri/tobacco/bales', [
            'grower_id' => $growerId,
            'bale_barcode' => 'TIMB-26-0001',
            'timb_grade' => 'L1F',
            'mass_kg' => 1000,
            'price_per_kg_usd' => 4.00,
            'rbz_usd_retention_percent' => 75,
        ])->assertCreated()->json();

        $bale = $baleRes['bale'];
        $this->assertEquals(4000.0, (float) $bale['gross_proceeds_usd']);
        $this->assertEquals(2200.0, (float) $bale['stop_order_recovery_usd']);
        $this->assertGreaterThan(1000.0, (float) $bale['payout_usd_nostro']);
        $this->assertGreaterThan(300.0, (float) $bale['payout_zwg_equivalent_usd']);
        $this->assertNotNull($bale['journal_batch_id']);
        $this->assertEquals(0.0, $baleRes['dashboard']['growers'][0]['loan_balance_usd']);

        // 5. Printable TIMB Contractor Return renders
        $this->actingAs($owner)->get('/agri/tobacco/timb-return')
            ->assertOk()
            ->assertSee('TIMB Zimbabwe')
            ->assertSee('V445566');
    }

    public function test_fertiliser_plant_to_farmer_landed_cost_coa_weighbridge_and_soil(): void
    {
        $owner = $this->createAgriOwner();

        $this->actingAs($owner)->get('/agri_fertiliser')->assertOk();

        // 1. Import Landed Cost (500 MT Urea via Beira => $250,000 total => $500/MT => $25/50kg bag)
        $landed = $this->actingAs($owner)->postJson('/agri/fertiliser/landed-costs', [
            'shipment_ref' => 'BEIRA-UREA-01',
            'raw_material' => 'Urea 46% N',
            'port_of_entry' => 'Beira',
            'quantity_mt' => 500,
            'fob_cost_usd' => 180000,
            'ocean_freight_usd' => 30000,
            'port_clearing_usd' => 10000,
            'inland_haulage_usd' => 30000,
        ])->assertCreated()->json('landed_cost');

        $this->assertEquals(250000.0, (float) $landed['total_landed_usd']);
        $this->assertEquals(500.0, (float) $landed['cost_per_mt_usd']);
        $this->assertEquals(25.0, (float) $landed['cost_per_50kg_bag_usd']);

        // 2. Batch N-P-K-S CoA (100 MT => 2000 bags) & Printable CoA
        $coaId = $this->actingAs($owner)->postJson('/agri/fertiliser/batch-coas', [
            'batch_number' => 'BCH-COMPC-01',
            'product_blend' => 'Compound C (6-15-12)',
            'quantity_mt' => 100,
            'target_n' => 6,
            'target_p' => 15,
            'target_k' => 12,
            'actual_n' => 6.1,
            'actual_p' => 15.0,
            'actual_k' => 12.1,
            'moisture_percent' => 0.8,
            'qc_status' => 'passed',
        ])->assertCreated()->json('coa.id');

        $this->actingAs($owner)->get("/agri/fertiliser/batch-coas/{$coaId}/print")
            ->assertOk()
            ->assertSee('BCH-COMPC-01')
            ->assertSee('Certificate of Analysis');

        // 3. Weighbridge Dispatch (46.5 MT gross - 16.5 MT tare = 30 MT net = 600 x 50kg bags)
        $disp = $this->actingAs($owner)->postJson('/agri/fertiliser/dispatches', [
            'batch_coa_id' => $coaId,
            'destination_type' => 'tobacco_merchant',
            'destination_name' => 'Karoi Tobacco Depot',
            'product_blend' => 'Compound C (6-15-12)',
            'truck_reg' => 'AEZ-8821',
            'gross_weight_mt' => 46.5,
            'tare_weight_mt' => 16.5,
        ])->assertCreated()->json('dispatch');

        $this->assertEquals(30.0, (float) $disp['net_weight_mt']);
        $this->assertEquals(600, (int) $disp['bags_50kg']);

        // 4. Soil Test Prescription (acidic soil pH 4.9 => auto-recommends 1000kg/ha lime + basal + top)
        $soil = $this->actingAs($owner)->postJson('/agri/fertiliser/soil-tests', [
            'farmer_name' => 'Nyathi Estates',
            'district' => 'Marondera',
            'target_crop' => 'Tobacco',
            'hectares' => 4,
            'soil_ph' => 4.9,
            'recommended_blend' => 'Compound C + AN + Agric Lime',
            'basal_kg_per_ha' => 600,
            'top_dressing_kg_per_ha' => 150,
        ])->assertCreated()->json('soil_test');

        $this->assertEquals(1000.0, (float) $soil['lime_kg_per_ha']);
        $this->assertEquals(140, (int) $soil['total_50kg_bags_required']);
    }
}
