<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\FixedAsset;
use App\Models\TenantModule;
use App\Models\TradeDocument;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProjectsAndFleetEnhancementTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->u = app(Onboarding::class)->register([
            'name' => 'Fleet & Projects Owner',
            'email' => 'fleet@example.test',
            'password' => 'SecurePassword123',
            'company_name' => 'Betterlink Fleet & Projects',
            'industry' => 'general',
            'base_currency' => 'USD',
            'branch_name' => 'Harare HQ',
            'branch_code' => 'HQ',
            'warehouse_name' => 'Main Warehouse',
        ]);

        TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $this->u->tenant_id)
            ->whereIn('key', ['inventory', 'accounting', 'sales', 'purchasing', 'projects', 'assets'])
            ->update(['enabled' => true]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $this->u->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $this->u->tenant_id;
        $this->branch = Branch::firstOrFail();

        $today = AccountingLedger::today();
        app(AccountingSetup::class)->initialize($this->u, [
            'name' => 'FY',
            'starts_on' => substr($today, 0, 4).'-01-01',
            'ends_on' => substr($today, 0, 4).'-12-31',
        ]);
    }

    public function test_project_links_invoice_captures_direct_cost_once_and_generates_direct_pnl(): void
    {
        $this->actingAs($this->u);

        // Create a Sales Invoice TradeDocument directly for linking
        app(TenantContext::class)->id = $this->u->tenant_id;
        $inv = TradeDocument::create([
            'request_id' => (string) Str::uuid(),
            'book' => 'main',
            'branch_id' => $this->branch->id,
            'warehouse_id' => \App\Models\Warehouse::firstOrFail()->id,
            'actor_id' => $this->u->id,
            'kind' => 'invoice',
            'created_at' => now(),
            'number' => 'INV-PRJ-001',
            'reference' => 'PO-ACME-01',
            'party_name' => 'Acme Mining',
            'date' => AccountingLedger::today(),
            'status' => 'issued',
            'currency' => 'USD',
            'net' => '10000.0000',
            'tax' => '0.0000',
            'total' => '10000.0000',
            'items' => [['name' => 'Boiler Install', 'qty' => 1, 'unit_price' => 10000]],
            'payload_hash' => hash('sha256', Str::uuid()),
        ]);

        $expenseAcct = ChartAccount::where('type', 'expense')->firstOrFail();
        $cashAcct = ChartAccount::where('is_cash', true)->firstOrFail();

        // 1. Create Project
        $prjRes = $this->postJson('/projects', [
            'name' => 'Boiler Installation — Acme Mining',
            'budget_revenue' => 15000,
            'budget_cost' => 8000,
        ])->assertStatus(200);
        $projectId = $prjRes->json('project.id');

        // 2. Link Sales Invoice to Project
        $this->postJson("/projects/{$projectId}/documents", [
            'trade_document_id' => $inv->id,
            'role' => 'invoice',
        ])->assertStatus(200);

        // 3. Record Direct Cost WITH single-entry GL posting
        $costRes = $this->postJson("/projects/{$projectId}/costs", [
            'cost_date' => AccountingLedger::today(),
            'category' => 'materials',
            'description' => 'Steel piping & valves',
            'reference' => 'PV-101',
            'amount' => 3500,
            'post_to_accounting' => true,
            'expense_account_id' => $expenseAcct->id,
            'payment_account_id' => $cashAcct->id,
        ])->assertStatus(200);

        $this->assertNotNull($costRes->json('cost.journal_entry_id'));

        // 4. Verify Direct P&L numbers
        $dataRes = $this->getJson('/projects/data')->assertStatus(200);
        $project = collect($dataRes->json('data.projects'))->firstWhere('id', $projectId);

        $this->assertEquals(10000.0, (float) $project['invoiced_revenue']);
        $this->assertEquals(5000.0, (float) $project['uninvoiced_revenue']);
        $this->assertEquals(3500.0, (float) $project['actual_cost']);
        $this->assertEquals(6500.0, (float) $project['direct_gross_profit']);
        $this->assertSame('partially_invoiced', $project['billing_status']);

        // 5. Render Project Direct P&L PDF
        $this->get("/projects/{$projectId}/pnl-pdf")->assertStatus(200);
    }

    public function test_fleet_fuel_tyres_mileage_service_parts_single_entry_gl_and_gps_tracking(): void
    {
        $this->actingAs($this->u);
        $today = AccountingLedger::today();

        // 1. Register Vehicle with odometer 50,000 km, driver phone, and tracker IMEI
        $assetRes = $this->postJson('/assets', [
            'name' => 'Toyota Hilux 2.8 GD-6',
            'category' => 'vehicle',
            'registration_number' => 'AEZ-4821',
            'branch_id' => $this->branch->id,
            'purchase_date' => $today,
            'purchase_cost' => 45000,
            'useful_life_months' => 60,
            'current_odometer' => 50000,
            'driver_name' => 'Tendai Moyo',
            'driver_phone' => '+263772111222',
            'tracker_imei' => '358901234567890',
        ])->assertStatus(200);
        $assetId = $assetRes->json('asset.id');

        // 2. Fit a Tyre at 50,000 km (posted to Accounting GL once)
        $tyreRes = $this->postJson("/assets/{$assetId}/tyres", [
            'position' => 'Front Left',
            'tyre_number' => 'DOT-DL-99812',
            'brand' => 'Dunlop',
            'size' => '265/65R17',
            'fitted_date' => $today,
            'fitted_odometer' => 50000,
            'cost' => 220,
            'post_to_accounting' => true,
        ])->assertStatus(200);
        $this->assertNotNull($tyreRes->json('tyre.journal_entry_id'));

        // 3. Log Fuel at 52,500 km (posted to Accounting GL once -> updates odometer to 52,500)
        $fuelRes = $this->postJson("/assets/{$assetId}/fuel", [
            'fill_date' => $today,
            'litres' => 65,
            'total_cost' => 104,
            'odometer' => 52500,
            'station' => 'Zuva Samora',
            'post_to_accounting' => true,
        ])->assertStatus(200);
        $this->assertNotNull($fuelRes->json('fuel.journal_entry_id'));

        // 4. Log Scheduled Service at 55,000 km with Spare Parts & Brands -> updates odometer to 55,000
        $svcRes = $this->postJson("/assets/{$assetId}/maintenance", [
            'service_date' => $today,
            'service_type' => 'service',
            'vendor' => 'Toyota Zimbabwe',
            'odometer_reading' => '55000',
            'cost' => 380,
            'next_service_date' => now()->addMonths(6)->toDateString(),
            'next_service_odometer' => 65000,
            'post_to_accounting' => true,
            'parts_used' => [
                ['part_name' => 'Oil Filter', 'brand' => 'Bosch', 'quantity' => 1, 'unit_cost' => 25],
                ['part_name' => 'Air Filter', 'brand' => 'Fram', 'quantity' => 1, 'unit_cost' => 30],
                ['part_name' => 'Engine Oil 15W40', 'brand' => 'Castrol', 'quantity' => 7, 'unit_cost' => 12],
            ],
        ])->assertStatus(200);
        $this->assertNotNull($svcRes->json('log.journal_entry_id'));

        // 5. Verify Tyre Mileage Done = 55,000 - 50,000 = 5,000 km & Fleet Totals = 220 + 104 + 380 = 704
        $dataRes = $this->getJson('/assets/data')->assertStatus(200);
        $asset = collect($dataRes->json('data.assets'))->firstWhere('id', $assetId);

        $this->assertSame(55000, $asset['current_odometer']);
        $this->assertSame(5000, $asset['tyres'][0]['km_done']);
        $this->assertEquals(704.0, (float) $asset['fleet_totals']['total_running_cost']);
        $this->assertSame(65000, $asset['service_summary']['next_service_odometer']);
        $this->assertSame(10000, $asset['service_summary']['km_to_next_service']);

        // 6. Render Per-Asset Maintenance & Fleet Report PDF
        $this->get("/assets/{$assetId}/report-pdf")->assertStatus(200);

        // 7. Test Driver Smartphone Live GPS Portal & Ping
        $token = FixedAsset::withoutGlobalScopes()->findOrFail($assetId)->tracking_token;
        $this->get("/portal/fleet/track/{$token}")->assertStatus(200);
        $this->postJson("/portal/fleet/track/{$token}", [
            'latitude' => -17.8292,
            'longitude' => 31.0522,
            'speed_kmh' => 62.5,
            'odometer' => 55120,
            'notes' => 'En route to Msasa',
        ])->assertStatus(200)->assertJsonPath('status', 'ok');

        // 8. Test Hardware Telematics Webhook via IMEI
        $this->postJson('/api/v1/fleet/telemetry', [
            'imei' => '358901234567890',
            'lat' => -17.8310,
            'lon' => 31.0605,
            'speed' => 48.0,
            'odometer' => 55145,
            'ignition' => true,
        ])->assertStatus(200)->assertJsonPath('asset_tag', $asset['asset_tag']);

        $updated = FixedAsset::withoutGlobalScopes()->findOrFail($assetId);
        $this->assertSame(55145, $updated->current_odometer);
        $this->assertEquals(-17.8310, (float) $updated->last_latitude);
    }
}
