<?php

namespace Tests\Feature;

use App\Models\PosCustomer;
use App\Models\ProductVariant;
use App\Models\TenantModule;
use App\Models\TradeDocument;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingLedger;
use App\Services\AccountingSetup;
use App\Services\Catalog;
use App\Services\Onboarding;
use App\Services\TenantContext;
use App\Services\TradeSales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnterpriseSuiteTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private Warehouse $w;

    private ProductVariant $v;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->u = app(Onboarding::class)->register([
            'name' => 'Owner',
            'email' => 'suite@example.test',
            'password' => 'SecurePassword123',
            'company_name' => 'Betterlink Industries',
            'industry' => 'general',
            'base_currency' => 'USD',
            'branch_name' => 'Main',
            'branch_code' => 'MAIN',
            'warehouse_name' => 'Main',
        ]);

        TenantModule::whereIn('key', ['inventory', 'accounting', 'sales', 'projects', 'crm', 'signatures', 'recurring', 'servicedesk', 'assets', 'campaigns'])->update(['enabled' => true]);
        DB::table('tenant_subscriptions')->where('tenant_id', $this->u->tenant_id)->update(['status' => 'active']);
        $this->w = Warehouse::first();
        $today = AccountingLedger::today();
        app(AccountingSetup::class)->initialize($this->u, [
            'name' => 'FY',
            'starts_on' => substr($today, 0, 4).'-01-01',
            'ends_on' => substr($today, 0, 4).'-12-31',
        ]);
        $p = app(Catalog::class)->product($this->u, ['name' => 'Boiler SLA', 'unit' => 'month', 'tax_class' => 'zero', 'warranty_months' => 0, 'active' => true, 'attributes' => []]);
        $this->v = app(Catalog::class)->variant($this->u, $p, ['name' => 'Monthly', 'sku' => 'SLA-M', 'cost_price' => '100', 'selling_price' => '500', 'wholesale_price' => '500', 'minimum_stock' => '0', 'reorder_level' => '0', 'active' => true, 'attributes' => []]);
    }

    public function test_projects_tasks_and_job_costing_margin(): void
    {
        $this->actingAs($this->u);

        $proj = $this->postJson('/projects', [
            'name' => 'Wedza Boiler Installation',
            'budget_revenue' => 10000,
            'budget_cost' => 6000,
        ])->assertOk()->json('project');

        $this->postJson("/projects/{$proj['id']}/tasks", ['title' => 'Commission burner'])->assertOk();
        $this->postJson("/projects/{$proj['id']}/costs", [
            'cost_date' => AccountingLedger::today(),
            'category' => 'materials',
            'description' => 'Steel piping & valves',
            'amount' => 2500,
        ])->assertOk();

        $listed = collect($this->getJson('/projects/data')->assertOk()->json('data.projects'))->firstWhere('id', $proj['id']);
        $this->assertEquals(2500, $listed['actual_cost']);
        $this->assertEquals(7500, $listed['projected_profit']);
        $this->assertEquals(75.0, $listed['margin_percent']);
    }

    public function test_crm_lead_pipeline_and_convert_to_sales_customer(): void
    {
        $this->actingAs($this->u);

        $lead = $this->postJson('/crm/leads', [
            'company_name' => 'Simboti Mining Co',
            'contact_name' => 'T. Moyo',
            'email' => 'tmoyo@simboti.co.zw',
            'phone' => '+263772111222',
            'expected_value' => 15000,
        ])->assertOk()->json('lead');

        $this->patchJson("/crm/leads/{$lead['id']}", ['stage' => 'proposal'])->assertOk();
        $this->postJson("/crm/leads/{$lead['id']}/convert-customer")->assertOk();

        $this->assertTrue(PosCustomer::withoutGlobalScopes()->where('name', 'Simboti Mining Co')->exists());
    }

    public function test_digital_signature_public_signing_embeds_on_quotation_print(): void
    {
        $customer = PosCustomer::create(['name' => 'Condor 41 Mt', 'email' => 'ops@condor.co.zw']);
        $quote = app(TradeSales::class)->quote($this->u, [
            'request_id' => (string) Str::uuid(),
            'warehouse_id' => $this->w->id,
            'customer_id' => $customer->id,
            'date' => AccountingLedger::today(),
            'due_on' => AccountingLedger::today(),
            'reference' => 'Boiler Quote',
            'items' => [['variant_id' => $this->v->id, 'quantity' => '1', 'unit_price' => '500', 'discount_percent' => '0']],
        ]);

        $this->actingAs($this->u);
        $sig = $this->postJson('/signatures', [
            'document_id' => $quote->id,
            'title' => 'Acceptance of '.$quote->number,
            'signer_name' => 'J. Chikwanda',
            'signer_email' => 'ops@condor.co.zw',
        ])->assertOk()->json('signature');

        // Customer signs via public URL
        $this->get($sig['signing_url'])->assertOk()->assertSee('Acceptance of '.$quote->number);
        $this->post($sig['signing_url'], [
            'action' => 'sign',
            'signer_name' => 'J. Chikwanda',
            'signer_title' => 'Operations Director',
            'signature_type' => 'typed',
            'signature_data' => 'J. Chikwanda',
        ])->assertRedirect();

        // Embedded electronic signature now appears on the printed quotation
        $this->actingAs($this->u)
            ->get('/trade/print/document/'.$quote->id)
            ->assertOk()
            ->assertSee('Electronically Signed & Accepted', false)
            ->assertSee('J. Chikwanda');
    }

    public function test_recurring_billing_schedule_generates_quote_and_advances_cycle(): void
    {
        $customer = PosCustomer::create(['name' => 'R Muriro Boilers', 'email' => 'billing@muriro.co.zw']);
        $this->actingAs($this->u);

        $schedule = $this->postJson('/recurring', [
            'name' => 'Monthly Maintenance Retainer',
            'customer_id' => $customer->id,
            'warehouse_id' => $this->w->id,
            'variant_id' => $this->v->id,
            'frequency' => 'monthly',
            'next_run_date' => AccountingLedger::today(),
            'quantity' => '1',
            'unit_price' => '500',
        ])->assertOk()->json('schedule');

        $run = $this->postJson("/recurring/{$schedule['id']}/run-now")->assertOk();
        $docId = $run->json('document.id');
        $this->assertNotNull($docId);

        app(TenantContext::class)->id = $this->u->tenant_id;
        $this->assertTrue(TradeDocument::where('id', $docId)->where('kind', 'quote')->exists());
    }

    public function test_service_desk_warranty_ticket_and_work_log(): void
    {
        $customer = PosCustomer::create(['name' => 'Wedza Clinic', 'phone' => '+263771999888']);
        $this->actingAs($this->u);

        $ticket = $this->postJson('/servicedesk/tickets', [
            'customer_id' => $customer->id,
            'product_name' => 'Industrial Boiler 500L',
            'serial_number' => 'BLR-99812',
            'subject' => 'Pressure valve leak under warranty',
            'category' => 'warranty',
            'priority' => 'high',
            'warranty_covered' => true,
        ])->assertOk()->json('ticket');

        $this->postJson("/servicedesk/tickets/{$ticket['id']}/logs", [
            'note' => 'Replaced safety relief valve',
            'hours_spent' => 2.5,
            'parts_cost' => 45,
        ])->assertOk();

        $this->patchJson("/servicedesk/tickets/{$ticket['id']}/status", ['status' => 'resolved'])
            ->assertOk()
            ->assertJsonPath('ticket.status', 'resolved');
    }

    public function test_fixed_asset_registration_expiry_alerts_and_accounting_depreciation(): void
    {
        $this->actingAs($this->u);

        $asset = $this->postJson('/assets', [
            'name' => 'Isuzu KB250 Service Truck',
            'category' => 'vehicle',
            'registration_number' => 'AFK-1234',
            'branch_id' => $this->w->branch_id,
            'purchase_date' => AccountingLedger::today(),
            'purchase_cost' => 12000,
            'salvage_value' => 0,
            'useful_life_months' => 60,
            'insurance_expiry' => now()->addDays(10)->toDateString(),
        ])->assertOk()->json('asset');

        $listed = collect($this->getJson('/assets/data')->assertOk()->json('data.assets'))->firstWhere('id', $asset['id']);
        $this->assertContains('Insurance expiring soon', $listed['alerts']);
        $this->assertEquals(200.0, $listed['monthly_depreciation']);

        $this->postJson("/assets/{$asset['id']}/depreciate")
            ->assertOk()
            ->assertJsonPath('journal.status', 'posted');

        $after = collect($this->getJson('/assets/data')->assertOk()->json('data.assets'))->firstWhere('id', $asset['id']);
        $this->assertEquals(11800.0, $after['net_book_value']);
    }

    public function test_whatsapp_and_email_campaign_dispatch(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        PosCustomer::create(['name' => 'Alpha Solar', 'email' => 'sales@alphasolar.co.zw', 'phone' => '+263772333444']);
        $this->actingAs($this->u);

        $campaign = $this->postJson('/campaigns', [
            'name' => 'Year End Boiler Service Promo',
            'channel' => 'both',
            'audience' => 'all_customers',
            'subject' => '20% Off Annual Servicing',
            'message' => 'Hello {name}, book your annual service this month!',
        ])->assertOk()->json('campaign');

        $res = $this->postJson("/campaigns/{$campaign['id']}/dispatch")->assertOk();
        $this->assertSame(1, $res->json('emails_sent'));
        $this->assertCount(1, $res->json('whatsapp_links'));
        $this->assertStringContainsString('https://wa.me/263772333444', $res->json('whatsapp_links.0.url'));
    }
}
