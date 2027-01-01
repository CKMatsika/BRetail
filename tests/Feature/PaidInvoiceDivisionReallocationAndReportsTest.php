<?php

namespace Tests\Feature;

use App\Models\ChartAccount;
use App\Models\Division;
use App\Models\PosCustomer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\TenantModule;
use App\Models\Warehouse;
use App\Services\AccountingLedger;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use App\Services\TradeLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaidInvoiceDivisionReallocationAndReportsTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenant(): array
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Group CFO',
            'email' => 'cfo@betterlink.co.zw',
            'password' => 'SecretPassword123!',
            'company_name' => 'Betterlink Group Holdings',
            'industry' => 'general',
            'base_currency' => 'USD',
            'branch_name' => 'Harare HQ',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Main Store',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['accounting', 'inventory', 'sales', 'purchasing', 'reports'] as $k) {
            TenantModule::updateOrCreate(
                ['tenant_id' => $owner->tenant_id, 'key' => $k],
                ['enabled' => true, 'settings' => ['preferred' => true]],
            );
        }

        $year = substr(AccountingLedger::today(), 0, 4);
        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY'.$year,
            'starts_on' => $year.'-01-01',
            'ends_on' => $year.'-12-31',
        ]);

        $warehouse = Warehouse::firstOrFail();
        $cashAccount = ChartAccount::where('is_cash', true)->where('active', true)->firstOrFail();
        $product = Product::create([
            'name' => 'Advisory Service',
            'item_type' => 'service',
            'tax_class' => 'zero',
            'attributes' => [],
            'active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Standard',
            'sku' => 'ADV-01',
            'selling_price' => '100.00',
            'attributes' => [],
            'active' => true,
        ]);

        $con = Division::create([
            'tenant_id' => $owner->tenant_id,
            'code' => 'CON',
            'name' => 'Construction Division',
            'active' => true,
        ]);
        $log = Division::create([
            'tenant_id' => $owner->tenant_id,
            'code' => 'LOG',
            'name' => 'Logistics Division',
            'active' => true,
        ]);

        return [$owner, $warehouse, $cashAccount, $variant, $con, $log];
    }

    public function test_paid_invoice_reallocation_preserves_payments_and_reconciles_divisional_and_consolidated_reports(): void
    {
        [$owner, $warehouse, $cashAccount, $variant, $con, $log] = $this->setupTenant();
        $today = AccountingLedger::today();
        $from = substr($today, 0, 4).'-01-01';
        $customer = PosCustomer::create(['tenant_id' => $owner->tenant_id, 'name' => 'Alpha Corp']);

        $makeInvoice = function (string $ref, string $qty, string $price) use ($owner, $warehouse, $customer, $variant, $today): array {
            return $this->actingAs($owner)->postJson('/trade/direct-invoices', [
                'request_id' => (string) Str::uuid(),
                'warehouse_id' => $warehouse->id,
                'customer_id' => $customer->id,
                'date' => $today,
                'reference' => $ref,
                'items' => [['variant_id' => $variant->id, 'quantity' => $qty, 'unit_price' => $price, 'discount_percent' => '0']],
            ])->assertOk()->json('data');
        };

        // Invoice 1: $1,000 — paid in full (exclusive receipt)
        $inv1 = $makeInvoice('INV-CON-1', '10', '100');
        $pay1 = $this->actingAs($owner)->postJson('/trade/settlements/'.$inv1['id'], [
            'request_id' => (string) Str::uuid(),
            'date' => $today,
            'reference' => 'RCP-001',
            'account_id' => $cashAccount->id,
            'amount' => '1000.00',
        ])->assertOk()->json('data');

        // Invoice 2: $600 — paid in full (will be reallocated via Edit Invoice Details)
        $inv2 = $makeInvoice('INV-LOG-2', '6', '100');
        $this->actingAs($owner)->postJson('/trade/settlements/'.$inv2['id'], [
            'request_id' => (string) Str::uuid(),
            'date' => $today,
            'reference' => 'RCP-002',
            'account_id' => $cashAccount->id,
            'amount' => '600.00',
        ])->assertOk();

        // Invoice 3 ($400) & Invoice 4 ($500) — settled by ONE shared lump-sum receipt ($900)
        $inv3 = $makeInvoice('INV-CON-3', '4', '100');
        $inv4 = $makeInvoice('INV-HQ-4', '5', '100');
        $sharedReceipt = $this->actingAs($owner)->postJson('/trade/settlements/'.$inv3['id'], [
            'request_id' => (string) Str::uuid(),
            'date' => $today,
            'reference' => 'RCP-SHARED',
            'account_id' => $cashAccount->id,
            'amount' => '900.00',
        ])->assertOk()->json('data');

        // Allocate remaining $500 unallocated credit from shared receipt onto Invoice 4
        $this->actingAs($owner)->postJson('/trade/allocate-receipt/'.$sharedReceipt['id'], [
            'target_id' => $inv4['id'],
            'amount' => '500.00',
            'date' => $today,
        ])->assertOk();

        // 1. Reallocate PAID Invoice 1 -> CON (must keep payment intact & move exclusive receipt)
        $res1 = $this->actingAs($owner)->postJson('/trade/invoice-division/'.$inv1['id'], [
            'division_id' => $con->id,
            'reason' => 'Belongs to Construction project',
            'cascade_payments' => true,
        ])->assertOk();

        $this->assertEquals(1, (int) $res1->json('data.cascaded_payments'));
        $this->assertEquals(2, (int) $res1->json('data.synced_journals')); // invoice journal + receipt journal

        // Payment on Invoice 1 must remain completely intact (outstanding == 0.0000)
        app(TenantContext::class)->id = $owner->tenant_id;
        $ledger = app(TradeLedger::class);
        $this->assertEquals('0.0000', $ledger->outstanding(\App\Models\TradeDocument::findOrFail($inv1['id'])));

        // Exclusive receipt should have followed Invoice 1 into CON
        $pay1AllocDiv = DB::table('division_allocations')
            ->where('entity_type', 'trade_document')
            ->where('entity_id', $pay1['id'])
            ->value('division_id');
        $this->assertEquals($con->id, (int) $pay1AllocDiv);

        // 2. Reallocate PAID Invoice 2 -> LOG via Edit Invoice Details drawer
        $this->actingAs($owner)->postJson('/trade/invoice-details/'.$inv2['id'], [
            'request_id' => (string) Str::uuid(),
            'reference' => 'INV-LOG-2-REV',
            'notes' => 'Reallocated to Logistics without removing payment',
            'division_id' => $log->id,
            'cascade_payments' => true,
        ])->assertOk();

        app(TenantContext::class)->id = $owner->tenant_id;
        $this->assertEquals('0.0000', $ledger->outstanding(\App\Models\TradeDocument::findOrFail($inv2['id'])));

        // 3. Reallocate Invoice 3 -> CON (shared lump-sum receipt MUST be safely skipped!)
        $res3 = $this->actingAs($owner)->postJson('/trade/invoice-division/'.$inv3['id'], [
            'division_id' => $con->id,
            'cascade_payments' => true,
        ])->assertOk();

        $this->assertEquals(0, (int) $res3->json('data.cascaded_payments'));
        $this->assertNotEmpty($res3->json('data.skipped_shared_payments'));

        // Both Invoice 3 & Invoice 4 must STILL be paid in full
        app(TenantContext::class)->id = $owner->tenant_id;
        $this->assertEquals('0.0000', $ledger->outstanding(\App\Models\TradeDocument::findOrFail($inv3['id'])));
        $this->assertEquals('0.0000', $ledger->outstanding(\App\Models\TradeDocument::findOrFail($inv4['id'])));

        // 4. Verify Divisional & Consolidated Accounting Reports reconcile EXACTLY
        $book = DB::table('accounting_settings')->where('tenant_id', $owner->tenant_id)->value('live_enabled') ? 'live' : 'training';

        $consolidated = $this->actingAs($owner)->getJson("/accounting/reports?book={$book}&from={$from}&to={$today}")
            ->assertOk()
            ->json('data');

        $this->assertEquals(2500.0, (float) $consolidated['profit_loss']['income']);
        $this->assertEquals(2500.0, (float) $consolidated['consolidated_totals']['income']);

        $byCode = collect($consolidated['division_summary'])->keyBy('code');
        $this->assertEquals(1400.0, (float) $byCode['CON']['income']); // INV-1 ($1,000) + INV-3 ($400)
        $this->assertEquals(600.0, (float) $byCode['LOG']['income']);  // INV-2 ($600)
        $this->assertEquals(500.0, (float) $byCode['HQ']['income']);   // INV-4 ($500)

        // Single-division filter check (CON only)
        $conOnly = $this->actingAs($owner)->getJson("/accounting/reports?book={$book}&from={$from}&to={$today}&division_id={$con->id}")
            ->assertOk()
            ->json('data');
        $this->assertEquals(1400.0, (float) $conOnly['profit_loss']['income']);

        // Single-division filter check (LOG only)
        $logOnly = $this->actingAs($owner)->getJson("/accounting/reports?book={$book}&from={$from}&to={$today}&division_id={$log->id}")
            ->assertOk()
            ->json('data');
        $this->assertEquals(600.0, (float) $logOnly['profit_loss']['income']);

        // 5. Verify journal_batches source works cleanly in Division Reallocation screen
        $jb = $this->actingAs($owner)->getJson('/company/divisions/transactions?source=journal_batches&division_id=all')
            ->assertOk();
        $this->assertGreaterThan(0, count($jb->json('data.rows')));

        // 6. Verify Cashbook direct payment, Manual Journal, and Direct Supplier Bill accept division_id at capture time
        app(TenantContext::class)->id = $owner->tenant_id;
        $expenseAccount = ChartAccount::where('type', 'expense')->where('active', true)->firstOrFail();
        $branch = \App\Models\Branch::firstOrFail();

        $cbBatch = $this->actingAs($owner)->postJson('/accounting/cashbook', [
            'request_id' => (string) Str::uuid(),
            'book' => $book,
            'branch_id' => $branch->id,
            'division_id' => $log->id,
            'date' => $today,
            'kind' => 'payment',
            'cash_account_id' => $cashAccount->id,
            'offset_account_id' => $expenseAccount->id,
            'amount' => '150.00',
            'reference' => 'CB-FUEL-01',
            'description' => 'Direct cashbook fuel bill for Logistics',
            'cashflow' => 'operating',
        ])->assertOk()->json('data');

        $this->assertEquals($log->id, (int) DB::table('division_allocations')
            ->where('entity_type', 'journal_batch')
            ->where('entity_id', $cbBatch['id'])
            ->value('division_id'));

        app(TenantContext::class)->id = $owner->tenant_id;
        $supplier = \App\Models\Supplier::create([
            'tenant_id' => $owner->tenant_id,
            'code' => 'SUP-DIV-1',
            'name' => 'Site Hardware Ltd',
            'terms_days' => 30,
            'active' => true,
        ]);

        $directBill = $this->actingAs($owner)->postJson('/trade/direct-bills', [
            'request_id' => (string) Str::uuid(),
            'warehouse_id' => $warehouse->id,
            'supplier_id' => $supplier->id,
            'division_id' => $con->id,
            'date' => $today,
            'due_on' => $today,
            'reference' => 'BILL-CON-100',
            'tax_rate' => '0',
            'items' => [['account_id' => $expenseAccount->id, 'description' => 'Site consumables', 'quantity' => '1', 'unit_cost' => '250.00']],
        ])->assertOk()->json('data');

        $this->assertEquals($con->id, (int) DB::table('division_allocations')
            ->where('entity_type', 'trade_document')
            ->where('entity_id', $directBill['id'])
            ->value('division_id'));

        // Re-check consolidated vs divisional P&L expenses & net profit
        $after = $this->actingAs($owner)->getJson("/accounting/reports?book={$book}&from={$from}&to={$today}")
            ->assertOk()
            ->json('data');

        $byCodeAfter = collect($after['division_summary'])->keyBy('code');
        $this->assertEquals(250.0, (float) $byCodeAfter['CON']['expense']);
        $this->assertEquals(150.0, (float) $byCodeAfter['LOG']['expense']);
        $this->assertEquals(400.0, (float) $after['consolidated_totals']['expense']);
        $this->assertEquals(2100.0, (float) $after['consolidated_totals']['profit']); // 2500 income - 400 expense

        // Direct invoice captured straight into LOG
        $directLogInv = $this->actingAs($owner)->postJson('/trade/direct-invoices', [
            'request_id' => (string) Str::uuid(),
            'warehouse_id' => $warehouse->id,
            'customer_id' => $customer->id,
            'division_id' => $log->id,
            'date' => $today,
            'reference' => 'DIR-LOG-10',
            'items' => [['variant_id' => $variant->id, 'quantity' => '2', 'unit_price' => '100', 'discount_percent' => '0']],
        ])->assertOk()->json('data');

        $this->assertEquals($log->id, (int) DB::table('division_allocations')
            ->where('entity_type', 'trade_document')
            ->where('entity_id', $directLogInv['id'])
            ->value('division_id'));
    }
}
