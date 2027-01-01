<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\Division;
use App\Models\JournalLine;
use App\Models\TenantModule;
use App\Models\TradeDocument;
use App\Services\AccountingLedger;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\Suite\StatutoriesService;
use App\Services\TenantContext;
use App\Services\TradeLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashbookCodSupplierAndTaxSyncTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenant(): array
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Finance Manager',
            'email' => 'fin@betterlinkfab.co.zw',
            'password' => 'SecretPassword123!',
            'company_name' => 'Betterlink Fabrications',
            'industry' => 'general',
            'base_currency' => 'USD',
            'branch_name' => 'Main branch',
            'branch_code' => 'MAIN',
            'warehouse_name' => 'Main Store',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['accounting', 'inventory', 'purchasing', 'sales', 'statutories'] as $k) {
            TenantModule::updateOrCreate(
                ['tenant_id' => $owner->tenant_id, 'key' => $k],
                ['enabled' => true, 'settings' => ['preferred' => true]],
            );
        }

        $today = AccountingLedger::today();
        $year = substr($today, 0, 4);
        $monthStart = substr($today, 0, 7).'-01';
        $monthEnd = substr($today, 0, 7).'-'.date('t', strtotime($today));
        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY'.$year,
            'starts_on' => $year.'-01-01',
            'ends_on' => $year.'-12-31',
        ]);

        DB::table('accounting_settings')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['live_enabled' => true]);

        $branch = Branch::firstOrFail();
        $drawerId = app(AccountingLedger::class)->account('cash')->id;
        $bank = ChartAccount::where('is_cash', true)
            ->where('id', '!=', $drawerId)
            ->where('active', true)
            ->firstOrFail();
        $expense = ChartAccount::where('type', 'expense')->where('active', true)->firstOrFail();
        $income = ChartAccount::where('type', 'income')->where('active', true)->firstOrFail();

        $div = Division::create([
            'tenant_id' => $owner->tenant_id,
            'code' => 'MF01',
            'name' => 'Mining Fabrications',
            'active' => true,
        ]);

        // Seed opening bank balance of $1,000.00 via Cashbook Receipt
        $this->actingAs($owner)->postJson('/accounting/cashbook', [
            'request_id' => (string) Str::uuid(),
            'book' => 'live',
            'branch_id' => $branch->id,
            'date' => $today,
            'kind' => 'receipt',
            'cash_account_id' => $bank->id,
            'offset_account_id' => $income->id,
            'amount' => '1000.00',
            'reference' => 'OPEN-DEP',
            'description' => 'Opening capital deposit',
            'cashflow' => 'financing',
        ])->assertOk();

        return [$owner, $branch, $bank, $expense, $div, $today, $monthStart, $monthEnd];
    }

    public function test_cashbook_cod_supplier_bill_auto_payment_and_zimra_vat_sync_end_to_end(): void
    {
        [$owner, $branch, $bank, $expense, $div, $today, $monthStart, $monthEnd] = $this->setupTenant();

        // 1. Quick-add Supplier right from Cashbook
        $supplier = $this->actingAs($owner)->postJson('/accounting/quick-supplier', [
            'name' => 'Steel Supply Co',
            'phone' => '+263771234567',
            'email' => 'accounts@steelsupply.co.zw',
        ])->assertOk()->json('data');
        $this->assertEquals('Steel Supply Co', $supplier['name']);

        // 2. COD Supplier Payment — Tax INCLUSIVE (default: $115.00 incl 15% VAT -> $100 net + $15 VAT)
        $this->actingAs($owner)->postJson('/accounting/cashbook', [
            'request_id' => (string) Str::uuid(),
            'book' => 'live',
            'branch_id' => $branch->id,
            'division_id' => $div->id,
            'supplier_id' => $supplier['id'],
            'date' => $today,
            'kind' => 'payment',
            'cash_account_id' => $bank->id,
            'offset_account_id' => $expense->id,
            'amount' => '115.00',
            'tax_rate' => '15',
            'tax_mode' => 'inclusive',
            'reference' => 'INV-1049',
            'description' => 'Direct steel plates purchase',
            'cashflow' => 'operating',
        ])->assertOk();

        // 3. COD Supplier Payment — Tax EXCLUSIVE ($100.00 excl 15% VAT -> $100 net + $15 VAT = $115 gross)
        $cod2 = $this->actingAs($owner)->postJson('/accounting/cashbook', [
            'request_id' => (string) Str::uuid(),
            'book' => 'live',
            'branch_id' => $branch->id,
            'division_id' => $div->id,
            'supplier_id' => $supplier['id'],
            'date' => $today,
            'kind' => 'payment',
            'cash_account_id' => $bank->id,
            'offset_account_id' => $expense->id,
            'amount' => '100.00',
            'tax_rate' => '15',
            'tax_mode' => 'exclusive',
            'reference' => 'INV-1050',
            'description' => 'Welding rods purchase',
            'cashflow' => 'operating',
        ])->assertOk()->json('data');

        // 4. Non-Supplier Direct Cashbook Payment with VAT ($46.00 incl 15% VAT -> $40 net + $6 VAT)
        $this->actingAs($owner)->postJson('/accounting/cashbook', [
            'request_id' => (string) Str::uuid(),
            'book' => 'live',
            'branch_id' => $branch->id,
            'division_id' => $div->id,
            'date' => $today,
            'kind' => 'payment',
            'cash_account_id' => $bank->id,
            'offset_account_id' => $expense->id,
            'amount' => '46.00',
            'tax_rate' => '15',
            'tax_mode' => 'inclusive',
            'reference' => 'SLIP-828',
            'description' => 'Petty cash workshop consumables',
            'cashflow' => 'operating',
        ])->assertOk();

        // Verify Supplier Bills exist, are marked Paid (0.00 outstanding), and linked to Supplier Statement
        app(TenantContext::class)->id = $owner->tenant_id;
        $bills = TradeDocument::where('kind', 'bill')->where('supplier_id', $supplier['id'])->get();
        $this->assertCount(2, $bills);
        $tradeLedger = app(TradeLedger::class);
        foreach ($bills as $b) {
            $this->assertEquals('115.00', number_format((float) $b->total, 2, '.', ''));
            $this->assertEquals('15.00', number_format((float) $b->tax, 2, '.', ''));
            $this->assertEquals('0.0000', $tradeLedger->outstanding($b));
        }

        // Verify Cashbook Transactions endpoint returns COD rows with supplier metadata
        $acctData = $this->actingAs($owner)->getJson('/accounting/data?book=live')->assertOk()->json('data');
        $codRows = collect($acctData['cashbook_transactions'])->where('is_cod_bill', true);
        $this->assertCount(2, $codRows);
        $this->assertTrue($codRows->every(fn ($r) => $r['supplier_name'] === 'Steel Supply Co' && $r['division_code'] === 'MF01'));

        // Verify Supplier Statement shows both Bills and COD Payments
        $stmt = $this->actingAs($owner)->getJson('/trade/statement/supplier/'.$supplier['id'])
            ->assertOk()
            ->json();
        $this->assertGreaterThanOrEqual(4, count($stmt['entries']));

        // 5. Verify Tax Management (ZIMRA VAT Working File) pulls ALL 3 Input VAT items with ZERO double-counting!
        app(TenantContext::class)->id = $owner->tenant_id;
        $vatFile1 = app(StatutoriesService::class)->createVatWorkingFile($owner, [
            'period_start' => $monthStart,
            'period_end' => $monthEnd,
            'vat_rate' => 15.0,
            'period_label' => substr($today, 0, 7),
        ]);
        $this->assertEquals(240.00, (float) $vatFile1->standard_rated_purchases); // 100 + 100 + 40
        $this->assertEquals(36.00, (float) $vatFile1->input_vat); // 15 + 15 + 6

        // 6. Reverse COD Bill #2 via Cashbook -> GL reverses AND next VAT file excludes the reversed COD bill!
        $this->actingAs($owner)->postJson('/accounting/cashbook-reverse/'.$cod2['id'], [
            'date' => $today,
            'reason' => 'Duplicate supplier invoice captured in error',
        ])->assertOk();

        app(TenantContext::class)->id = $owner->tenant_id;
        $vatFile2 = app(StatutoriesService::class)->createVatWorkingFile($owner, [
            'period_start' => $monthStart,
            'period_end' => $monthEnd,
            'vat_rate' => 15.0,
            'period_label' => substr($today, 0, 7).'-REV',
        ]);
        $this->assertEquals(140.00, (float) $vatFile2->standard_rated_purchases); // 100 + 40 (reversed COD removed!)
        $this->assertEquals(21.00, (float) $vatFile2->input_vat); // 15 + 6

        // Confirm General Ledger stays 100% balanced (Debits === Credits)
        $debits = round((float) JournalLine::sum('debit'), 2);
        $credits = round((float) JournalLine::sum('credit'), 2);
        $this->assertEquals($debits, $credits);

        // 7. Verify true cumulative GL cash_account_balances is returned for Cashbook Bank Tabs
        $acctAfter = $this->actingAs($owner)->getJson('/accounting/data?book=live')->assertOk()->json('data');
        $this->assertArrayHasKey((string) $bank->id, $acctAfter['cash_account_balances']);
        // 1000 deposit - 115 COD#1 - 115 COD#2 - 46 direct + 115 reversal COD#2 = 839.00
        $this->assertEquals(839.00, (float) $acctAfter['cash_account_balances'][(string) $bank->id]);

        // 8. Verify Period Lock & Unlock (owner controls locking/reopening anytime!)
        app(TenantContext::class)->id = $owner->tenant_id;
        $period = \App\Models\AccountingPeriod::firstOrFail();
        $this->assertFalse($period->locked);
        $this->actingAs($owner)->postJson('/accounting/lock/'.$period->id, [])->assertOk();
        $this->assertTrue((bool) DB::table('accounting_periods')->where('id', $period->id)->value('locked'));
        $this->actingAs($owner)->postJson('/accounting/unlock/'.$period->id, [])->assertOk();
        $this->assertFalse((bool) DB::table('accounting_periods')->where('id', $period->id)->value('locked'));
    }
}
