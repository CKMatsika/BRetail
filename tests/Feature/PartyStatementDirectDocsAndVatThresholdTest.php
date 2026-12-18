<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\PosCustomer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StatutoryProfile;
use App\Models\Supplier;
use App\Models\TenantModule;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingLedger;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\Suite\StatutoriesService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PartyStatementDirectDocsAndVatThresholdTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): array
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Finance Director',
            'email' => 'fd@betterlink.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Commercial House',
            'industry' => 'accounting_audit_firm',
            'base_currency' => 'USD',
            'branch_name' => 'Harare HQ',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Main Warehouse',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['accounting', 'inventory', 'sales', 'purchasing', 'statutories'] as $k) {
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

        $warehouse = Warehouse::firstOrFail();
        $product = Product::create(['name' => 'Solar Inverter 5kVA', 'item_type' => 'product', 'tax_class' => 'zero', 'attributes' => [], 'active' => true]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => 'Standard', 'sku' => 'SOL-5K', 'selling_price' => '1500.00', 'attributes' => [], 'active' => true]);

        return [$owner, $warehouse, $variant];
    }

    public function test_direct_invoice_direct_grv_company_policy_party_statements_and_zimra_vat_threshold(): void
    {
        [$owner, $warehouse, $variant] = $this->createOwner();

        $customer = PosCustomer::create(['tenant_id' => $owner->tenant_id, 'name' => 'Hande High School', 'email' => 'bursar@hande.ac.zw']);
        $supplier = Supplier::create(['tenant_id' => $owner->tenant_id, 'code' => 'SUP-01', 'name' => 'Sunsynk Distributors', 'phone' => '+263771122334']);

        // 1. Direct GRV without PO succeeds by default
        $this->actingAs($owner)->postJson('/trade/direct-receipts', [
            'request_id' => (string) Str::uuid(),
            'warehouse_id' => $warehouse->id,
            'supplier_id' => $supplier->id,
            'date' => AccountingLedger::today(),
            'reference' => 'DN-8801',
            'items' => [['variant_id' => $variant->id, 'quantity' => '25', 'unit_cost' => '800']],
        ])->assertOk();

        // 2. Direct Customer Invoice without Quotation succeeds by default ($28,000 -> exceeds ZIMRA $25k VAT threshold!)
        $this->actingAs($owner)->postJson('/trade/direct-invoices', [
            'request_id' => (string) Str::uuid(),
            'warehouse_id' => $warehouse->id,
            'customer_id' => $customer->id,
            'date' => AccountingLedger::today(),
            'reference' => 'DIRECT-PO-99',
            'items' => [['variant_id' => $variant->id, 'quantity' => '20', 'unit_price' => '1400', 'discount_percent' => '0']],
        ])->assertOk();

        // 3. Customer & Supplier Statements (JSON GL + Printable PDF Statement)
        $stmt = $this->actingAs($owner)->getJson("/trade/statement/customer/{$customer->id}")->assertOk();
        $this->assertEquals(28000.0, (float) $stmt->json('totals.closing_balance'));
        $this->actingAs($owner)->get("/trade/statement/customer/{$customer->id}/print")
            ->assertOk()
            ->assertSee('Hande High School')
            ->assertSee('CUSTOMER STATEMENT OF ACCOUNT');

        $this->actingAs($owner)->getJson("/trade/statement/supplier/{$supplier->id}")->assertOk();

        // 4. Disable direct invoicing in Company Settings -> must now reject direct invoice!
        app(TenantContext::class)->id = $owner->tenant_id;
        $company = Company::firstOrFail();
        $company->update(['settings' => [...$company->settings, 'allow_direct_invoice_without_quote' => false]]);

        $this->actingAs($owner)->postJson('/trade/direct-invoices', [
            'request_id' => (string) Str::uuid(),
            'warehouse_id' => $warehouse->id,
            'customer_id' => $customer->id,
            'date' => AccountingLedger::today(),
            'items' => [['variant_id' => $variant->id, 'quantity' => '1', 'unit_price' => '100']],
        ])->assertStatus(422);

        // 5. ZIMRA $25,000 VAT Registration Threshold Monitor flags mandatory registration for non-VAT-registered company!
        app(TenantContext::class)->id = $owner->tenant_id;
        StatutoryProfile::updateOrCreate(
            ['tenant_id' => $owner->tenant_id],
            ['vat_registered' => false, 'sector' => 'retail']
        );
        $statDash = app(StatutoriesService::class)->dashboard($owner);
        $this->assertSame('mandatory_registration_required', $statDash['vat_threshold_monitor']['status']);
        $this->assertGreaterThanOrEqual(28000.0, (float) $statDash['vat_threshold_monitor']['rolling_12m_sales_usd']);
    }
}
