<?php

namespace Tests\Feature;

use App\Models\PosCustomer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\TenantModule;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingLedger;
use App\Services\AccountingSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class QuoteArchiveAndAiGuideTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): array
    {
        $this->post('/register', [
            'name' => 'Test Owner',
            'email' => 'guide-owner@example.com',
            'password' => 'SecretPassword123!',
            'password_confirmation' => 'SecretPassword123!',
            'company_name' => 'Betterlink Guide Co',
            'industry' => 'general',
            'base_currency' => 'USD',
            'branch_name' => 'HQ',
            'branch_code' => 'HQ01',
            'warehouse_name' => 'Main Warehouse',
            'financial_year_start' => '01-01',
            'tax_label' => 'VAT',
            'tax_rate' => '15',
            'invoice_prefix' => 'INV',
        ])->assertRedirect('/dashboard');

        $owner = User::where('email', 'guide-owner@example.com')->firstOrFail();
        \Illuminate\Support\Facades\DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);
        app(\App\Services\TenantContext::class)->id = $owner->tenant_id;
        $this->actingAs($owner);

        foreach (['accounting', 'inventory', 'sales', 'purchasing'] as $mod) {
            TenantModule::updateOrCreate(
                ['tenant_id' => $owner->tenant_id, 'key' => $mod],
                ['enabled' => true, 'settings' => []],
            );
        }

        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);

        $warehouse = Warehouse::firstOrFail();
        $product = Product::create(['name' => 'Consulting Day', 'item_type' => 'service', 'tax_class' => 'zero', 'attributes' => [], 'active' => true]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => 'Standard', 'sku' => 'CON-01', 'selling_price' => '500.00', 'attributes' => [], 'active' => true]);

        return [$owner, $warehouse, $variant];
    }

    public function test_quote_archive_unarchive_and_ai_tour_guide(): void
    {
        [$owner, $warehouse, $variant] = $this->createOwner();
        $customer = PosCustomer::create(['tenant_id' => $owner->tenant_id, 'name' => 'Test Client']);

        // 1. Create a quotation
        $quoteResp = $this->actingAs($owner)->postJson('/trade/quotes', [
            'request_id' => (string) Str::uuid(),
            'warehouse_id' => $warehouse->id,
            'customer_id' => $customer->id,
            'date' => AccountingLedger::today(),
            'due_on' => AccountingLedger::today(),
            'reference' => 'Q-ARCH-1',
            'items' => [['variant_id' => $variant->id, 'quantity' => '2', 'unit_price' => '500', 'discount_percent' => '0']],
        ])->assertOk();

        $quoteId = $quoteResp->json('data.id');

        // 2. Archive quotation
        $this->actingAs($owner)->postJson("/trade/quotes/{$quoteId}/archive", ['reason' => 'Client declined'])
            ->assertOk();

        $data = $this->actingAs($owner)->getJson('/trade/data')->assertOk();
        $qDoc = collect($data->json('data.documents'))->firstWhere('id', $quoteId);
        $this->assertTrue((bool) ($qDoc['quote_archived'] ?? false));

        // 3. Archived quotation cannot be invoiced until restored
        $this->actingAs($owner)->postJson("/trade/invoices/{$quoteId}", [
            'request_id' => (string) Str::uuid(),
            'date' => AccountingLedger::today(),
            'accepted' => true,
        ])->assertStatus(422);

        // 4. Restore quotation
        $this->actingAs($owner)->postJson("/trade/quotes/{$quoteId}/unarchive")->assertOk();
        $data2 = $this->actingAs($owner)->getJson('/trade/data')->assertOk();
        $qDoc2 = collect($data2->json('data.documents'))->firstWhere('id', $quoteId);
        $this->assertFalse((bool) ($qDoc2['quote_archived'] ?? true));

        // 5. AI Guide contextual brief & navigation chat
        $this->actingAs($owner)->getJson('/ai-guide/brief?section=purchasing')
            ->assertOk()
            ->assertJsonPath('data.section', 'purchasing')
            ->assertJsonPath('data.title', 'Procurement & Payables');

        $ask = $this->actingAs($owner)->postJson('/ai-guide/ask', [
            'question' => 'Where do I check my ZIMRA VAT threshold?',
            'section' => 'sales',
        ])->assertOk();

        $this->assertNotEmpty($ask->json('data.answer'));
        $hrefs = collect($ask->json('data.actions'))->pluck('href')->all();
        $this->assertContains('/statutories', $hrefs);
    }
}
