<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\PosCustomer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\TenantModule;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingLedger;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FarmMedicalAndDivisionReallocationTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): array
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Group Director',
            'email' => 'director@betterlink.co.zw',
            'password' => 'SecretPassword123!',
            'company_name' => 'Betterlink Agro & Health',
            'industry' => 'farm_estate',
            'base_currency' => 'USD',
            'branch_name' => 'Harare HQ',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Main Store',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['accounting', 'inventory', 'sales', 'purchasing', 'farm_estate', 'medical_practice'] as $k) {
            TenantModule::updateOrCreate(
                ['tenant_id' => $owner->tenant_id, 'key' => $k],
                ['enabled' => true, 'settings' => ['preferred' => true]],
            );
        }

        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);

        $warehouse = Warehouse::firstOrFail();
        $product = Product::create(['name' => 'Compound D Fertiliser', 'item_type' => 'service', 'tax_class' => 'zero', 'attributes' => [], 'active' => true]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => '50kg Bag', 'sku' => 'FERT-D', 'selling_price' => '40.00', 'attributes' => [], 'active' => true]);

        return [$owner, $warehouse, $variant];
    }

    public function test_farm_estate_medical_mobile_pwa_and_historical_division_reallocation(): void
    {
        [$owner, $warehouse, $variant] = $this->createOwner();

        // 1. FARM & AGRICULTURAL ESTATE
        $block = $this->actingAs($owner)->postJson('/farm-estate/blocks', [
            'code' => 'BLK-N1',
            'name' => 'North Pivot Block',
            'hectares' => 50,
            'irrigation_type' => 'pivot',
            'enterprise_type' => 'crop',
        ])->assertOk()->json('data');

        $season = $this->actingAs($owner)->postJson('/farm-estate/seasons', [
            'block_id' => $block['id'],
            'season_name' => '2026/27 Summer',
            'crop_name' => 'Maize',
            'variety' => 'SC 513',
            'planted_hectares' => 45,
            'budget_usd' => 35000,
            'expected_yield_tons' => 360,
        ])->assertOk()->json('data');

        $herd = $this->actingAs($owner)->postJson('/farm-estate/herds', [
            'herd_code' => 'P-01',
            'species' => 'broilers',
            'breed' => 'Cobb 500',
            'initial_count' => 2000,
        ])->assertOk()->json('data');

        $this->actingAs($owner)->postJson('/farm-estate/operations', [
            'crop_season_id' => $season['id'],
            'operation_type' => 'fertilising',
            'variant_id' => $variant->id,
            'quantity' => 100,
            'unit_cost_usd' => 35,
        ])->assertOk();

        $this->actingAs($owner)->postJson('/farm-estate/operations', [
            'crop_season_id' => $season['id'],
            'operation_type' => 'harvest',
            'yield_qty' => 340,
            'yield_unit' => 'tons',
            'revenue_usd' => 102000,
        ])->assertOk();

        $farmOv = $this->actingAs($owner)->getJson('/farm-estate/overview')->assertOk();
        $this->assertEquals(50.0, (float) $farmOv->json('data.kpis.total_hectares'));
        $this->assertEquals(2000, (int) $farmOv->json('data.kpis.total_livestock'));
        $this->assertEquals(3500.0, (float) $farmOv->json('data.kpis.total_cost_usd'));
        $this->assertEquals(102000.0, (float) $farmOv->json('data.kpis.total_revenue_usd'));

        // 2. MEDICAL, DENTAL & MOBILE WOUND CARE HOUSE-CALL PWA
        $patient = $this->actingAs($owner)->postJson('/medical-practice/patients', [
            'full_name' => 'Mrs M. Moyo',
            'phone' => '+263771234567',
            'address' => '14 Borrowdale Rd, Harare',
            'medical_aid_society' => 'CIMAS',
            'medical_aid_number' => 'CM-88210',
        ])->assertOk()->json('data');

        $medOv = $this->actingAs($owner)->getJson('/medical-practice/overview')->assertOk();
        $mobileUrl = $medOv->json('data.mobile_app_url');
        $slug = basename(parse_url($mobileUrl, PHP_URL_PATH));

        $this->get("/clinic-app/{$slug}")->assertOk()->assertSee('House-Call App');

        $enc = $this->postJson("/clinic-app/{$slug}/house-call", [
            'patient_id' => $patient['id'],
            'clinician_name' => 'Sr. T. Matsika (Wound Care Specialist)',
            'specialty' => 'wound_care',
            'procedure_name' => 'Diabetic Foot Ulcer Debridement & Silver Dressing',
            'procedure_fee_usd' => 45,
            'callout_fee_usd' => 25,
            'medical_aid_claim_usd' => 50,
            'amount_paid_usd' => 35,
            'payment_method' => 'ecocash',
            'wound_site' => 'Right Heel',
            'wound_length_cm' => 3.5,
            'wound_width_cm' => 2.1,
            'consumables' => [
                ['name' => 'Silver Alginate Dressing', 'quantity' => 1, 'unit_price' => 15],
            ],
        ])->assertOk()->json('data');

        $this->assertEquals(85.0, (float) $enc['total_bill_usd']);
        $this->assertEquals(50.0, (float) $enc['medical_aid_claim_usd']);
        $this->assertEquals(35.0, (float) $enc['patient_copay_usd']);

        $this->actingAs($owner)->patchJson("/medical-practice/encounters/{$enc['id']}/claim", [
            'claim_status' => 'paid',
        ])->assertOk()->assertJsonPath('data.claim_status', 'paid');

        // 3. HISTORICAL TRANSACTION DIVISION REALLOCATION
        app(TenantContext::class)->id = $owner->tenant_id;
        $division = Division::create([
            'tenant_id' => $owner->tenant_id,
            'code' => 'AGRO',
            'name' => 'Agro Estates Division',
            'active' => true,
        ]);

        $customer = PosCustomer::create(['tenant_id' => $owner->tenant_id, 'name' => 'GMB Depot']);
        $inv = $this->actingAs($owner)->postJson('/trade/direct-invoices', [
            'request_id' => (string) Str::uuid(),
            'warehouse_id' => $warehouse->id,
            'customer_id' => $customer->id,
            'date' => AccountingLedger::today(),
            'reference' => 'HIST-INV-01',
            'items' => [['variant_id' => $variant->id, 'quantity' => '10', 'unit_price' => '40', 'discount_percent' => '0']],
        ])->assertOk()->json('data');

        $unalloc = $this->actingAs($owner)->getJson('/company/divisions/transactions?source=trade_documents&division_id=unallocated')
            ->assertOk();
        $this->assertTrue(collect($unalloc->json('data.rows'))->contains('id', $inv['id']));

        $this->actingAs($owner)->postJson('/company/divisions/reallocate', [
            'source' => 'trade_documents',
            'ids' => [$inv['id']],
            'division_id' => $division->id,
        ])->assertOk()->assertJsonPath('data.updated', 1);

        $this->assertEquals(
            $division->id,
            (int) DB::table('division_allocations')
                ->where('tenant_id', $owner->tenant_id)
                ->where('entity_type', 'trade_document')
                ->where('entity_id', $inv['id'])
                ->value('division_id'),
        );
    }
}
