<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\TenantModule;
use App\Models\TradeDocument;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_company_onboarding_profile_dossier_top_distributors_and_variety_comparator(): void
    {
        Storage::fake('local');

        $owner = app(Onboarding::class)->register([
            'name' => 'SeedCo Sales Director',
            'email' => 'sales@seedzim.co.zw',
            'password' => 'Password123!',
            'company_name' => 'K2 Seed Zimbabwe Pvt Ltd',
            'industry' => 'seed_company',
            'base_currency' => 'USD',
            'branch_name' => 'Harare Seed Depot',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Harare Main Vault',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        TenantModule::updateOrCreate(
            ['tenant_id' => $owner->tenant_id, 'key' => 'inventory'],
            ['enabled' => true, 'settings' => ['preferred' => true]]
        );

        // 1. Inventory Inertia page loads cleanly for seed_company profile
        $this->actingAs($owner)->get('/inventory')->assertOk();

        // 2. Create two Maize Seed Varieties with Seed Agronomy technical_specs
        $sc513Res = $this->actingAs($owner)->postJson('/inventory/products', [
            'item_type' => 'stock',
            'name' => 'SC 513 Hybrid Maize Seed',
            'brand' => 'Seed Co',
            'unit' => '10kg bag',
            'tax_class' => 'zero',
            'warranty_months' => 0,
            'attributes' => ['Pack Size' => '10kg'],
            'technical_specs' => [
                'crop_type' => 'Maize Hybrid',
                'maturity_group' => 'Early (126–135d)',
                'days_to_maturity' => '135 days',
                'yield_potential_tha' => '9 - 12 t/ha',
                'natural_regions' => 'Region IIa, IIb, III',
                'water_regime' => 'Dryland & Supplementary Irrigation',
                'germination_percent' => '96%',
            ],
            'active' => true,
        ])->assertCreated();
        $sc513Id = $sc513Res->json('data.id');

        $sc727Res = $this->actingAs($owner)->postJson('/inventory/products', [
            'item_type' => 'stock',
            'name' => 'SC 727 Hybrid Maize Seed',
            'brand' => 'Seed Co',
            'unit' => '10kg bag',
            'tax_class' => 'zero',
            'warranty_months' => 0,
            'attributes' => ['Pack Size' => '10kg'],
            'technical_specs' => [
                'crop_type' => 'Maize Hybrid',
                'maturity_group' => 'Late (>145d)',
                'days_to_maturity' => '152 days',
                'yield_potential_tha' => '14 - 18 t/ha',
                'natural_regions' => 'Region I, IIa',
                'water_regime' => 'Full Irrigation Recommended',
                'germination_percent' => '97%',
            ],
            'active' => true,
        ])->assertCreated();
        $sc727Id = $sc727Res->json('data.id');

        // 3. Upload Product Photo for SC 513
        $imgFile = UploadedFile::fake()->image('sc513.png', 200, 200);
        $this->actingAs($owner)->post("/inventory/products/{$sc513Id}/image", [
            'image' => $imgFile,
        ])->assertOk()->assertJsonStructure(['image_url']);

        // 4. Add SKU Variant + Depot Stock + B2B Distributor Sales
        app(TenantContext::class)->id = $owner->tenant_id;
        $wh = Warehouse::where('tenant_id', $owner->tenant_id)->firstOrFail();

        $v513 = ProductVariant::create([
            'tenant_id' => $owner->tenant_id,
            'product_id' => $sc513Id,
            'name' => '10kg Bag',
            'sku' => 'SC513-10KG',
            'cost_price' => '18.0000',
            'selling_price' => '28.0000',
            'wholesale_price' => '25.0000',
            'reorder_level' => '50.000',
            'minimum_stock' => '20.000',
            'active' => true,
            'attributes' => [],
        ]);

        StockBalance::create([
            'tenant_id' => $owner->tenant_id,
            'warehouse_id' => $wh->id,
            'variant_id' => $v513->id,
            'quantity' => '400.000',
            'average_cost' => '18.0000',
            'value' => '7200.0000',
        ]);

        // Seed 2 distributor invoices
        foreach ([
            ['party' => 'Farm & City Centre', 'qty' => 250, 'total' => 6250],
            ['party' => 'N. Richards Agro', 'qty' => 120, 'total' => 3000],
        ] as $idx => $sale) {
            TradeDocument::create([
                'tenant_id' => $owner->tenant_id,
                'warehouse_id' => $wh->id,
                'actor_id' => $owner->id,
                'request_id' => (string) Str::uuid(),
                'payload_hash' => hash('sha256', 'seed-inv-'.$idx),
                'kind' => 'invoice',
                'book' => 'live',
                'number' => 'INV-SEED-00'.($idx + 1),
                'reference' => 'REF-'.$idx,
                'party_name' => $sale['party'],
                'date' => now()->format('Y-m-d'),
                'items' => [
                    ['variant_id' => $v513->id, 'quantity' => $sale['qty'], 'unit_price' => 25, 'total' => $sale['total']],
                ],
                'net' => $sale['total'],
                'tax' => 0,
                'total' => $sale['total'],
                'created_at' => now(),
            ]);
        }

        // 5. Fetch 360° Product Intelligence Dossier
        $dossier = $this->actingAs($owner)->getJson("/inventory/products/{$sc513Id}/dossier")
            ->assertOk()
            ->json();

        $this->assertEquals('seed_company', $dossier['profile']['industry']);
        $this->assertEquals('9 - 12 t/ha', $dossier['product']['technical_specs']['yield_potential_tha']);
        $this->assertEquals('Region IIa, IIb, III', $dossier['product']['technical_specs']['natural_regions']);
        $this->assertNotNull($dossier['product']['image_url']);
        $this->assertEquals(370.0, $dossier['metrics']['sold_qty']);
        $this->assertEquals(9250.0, $dossier['metrics']['sold_revenue']);
        $this->assertEquals(400.0, $dossier['metrics']['on_hand_qty']);
        $this->assertEquals('Farm & City Centre', $dossier['top_distributors'][0]['name']);
        $this->assertEquals(6250.0, $dossier['top_distributors'][0]['revenue']);

        // 6. Compare SC 513 vs SC 727 side-by-side
        $comp = $this->actingAs($owner)->getJson("/inventory/compare?ids={$sc513Id},{$sc727Id}")
            ->assertOk()
            ->json();

        $this->assertCount(2, $comp['items']);
        $this->assertEquals('Compare Seed Varieties', $comp['profile']['comparator_label']);
        $this->assertEquals('SC 513 Hybrid Maize Seed', $comp['items'][0]['name']);
        $this->assertEquals('14 - 18 t/ha', $comp['items'][1]['technical_specs']['yield_potential_tha']);
    }
}
