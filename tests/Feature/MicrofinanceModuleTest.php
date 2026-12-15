<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\MfiLoan;
use App\Models\MfiLoanSchedule;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MicrofinanceModuleTest extends TestCase
{
    use RefreshDatabase;

    private function createMfiOwner(): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'MFI Managing Director',
            'email' => 'md@zimmfi.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Microfinance Pvt Ltd',
            'industry' => 'microfinance',
            'base_currency' => 'USD',
            'branch_name' => 'Harare CBD',
            'branch_code' => 'HRE',
            'warehouse_name' => 'HRE Vault',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['microfinance_lending', 'microfinance_portfolio'] as $k) {
            TenantModule::updateOrCreate(
                ['tenant_id' => $owner->tenant_id, 'key' => $k],
                ['enabled' => true, 'settings' => ['preferred' => true]]
            );
        }

        return $owner->fresh();
    }

    public function test_full_multi_branch_microfinance_lifecycle_gl_ssb_and_rbz_par(): void
    {
        $owner = $this->createMfiOwner();

        // Enable live accounting so disbursement, repayment & RBZ provisioning post real GL journals
        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);
        DB::table('accounting_settings')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['live_enabled' => true]);

        // Add a second branch (Bulawayo)
        $byoBranch = Branch::create([
            'tenant_id' => $owner->tenant_id,
            'name' => 'Bulawayo Branch',
            'code' => 'BYO',
            'active' => true,
        ]);

        // 1. Both pages render
        $this->actingAs($owner)->get('/microfinance_lending')->assertOk();
        $this->actingAs($owner)->get('/microfinance_portfolio')->assertOk();

        // 2. Create SSB Loan Product
        $prodRes = $this->actingAs($owner)->postJson('/mfi/products', [
            'code' => 'SSB-USD',
            'name' => 'Civil Service SSB Loan',
            'category' => 'salary_ssb',
            'currency' => 'USD',
            'interest_method' => 'flat',
            'interest_rate_monthly' => 10,
            'establishment_fee_percent' => 5,
            'insurance_fee_percent' => 1,
            'min_amount' => 100,
            'max_amount' => 10000,
            'min_tenure_months' => 1,
            'max_tenure_months' => 12,
            'max_dti_percent' => 45,
        ])->assertCreated();
        $productId = $prodRes->json('product.id');

        // 3. Register Borrower in Bulawayo Branch with EC Number
        $brwRes = $this->actingAs($owner)->postJson('/mfi/borrowers', [
            'branch_id' => $byoBranch->id,
            'full_name' => 'Tendai Moyo',
            'gender' => 'female',
            'national_id' => '08-234567B08',
            'phone' => '+263771234567',
            'borrower_type' => 'civil_servant',
            'ec_number' => 'EC778899Z',
            'employer_name' => 'Ministry of Primary Education',
            'sector' => 'consumption',
            'monthly_net_income' => 600,
            'payout_channel' => 'ecocash',
            'kyc_status' => 'verified',
        ])->assertCreated();
        $borrowerId = $brwRes->json('borrower.id');

        // 4. Originate Loan ($500 for 5 months @ 10% flat => $100 prin + $50 int = $150/mo, DTI = 25% <= 45%)
        $loanRes = $this->actingAs($owner)->postJson('/mfi/loans', [
            'branch_id' => $byoBranch->id,
            'borrower_id' => $borrowerId,
            'product_id' => $productId,
            'principal_amount' => 500,
            'tenure_months' => 5,
            'first_repayment_date' => now()->subDays(45)->format('Y-m-d'), // backdated to test PAR 31-60
            'purpose' => 'School Fees',
        ])->assertCreated();
        $loanId = $loanRes->json('loan.id');

        $this->assertEquals(5, MfiLoanSchedule::withoutGlobalScopes()->where('loan_id', $loanId)->count());

        // 5. Pledge Collateral
        $this->actingAs($owner)->postJson('/mfi/collaterals', [
            'loan_id' => $loanId,
            'collateral_type' => 'motor_vehicle',
            'description' => '2016 Honda Fit',
            'identifier' => 'AFG-4821',
            'forced_sale_value' => 2500,
            'market_value' => 3500,
        ])->assertCreated();

        // 6. Approve & Disburse Loan -> posts Live GL journal
        $this->actingAs($owner)->postJson("/mfi/loans/{$loanId}/approve", [
            'decision' => 'approved',
            'notes' => 'DTI within policy',
        ])->assertOk();

        $this->actingAs($owner)->postJson("/mfi/loans/{$loanId}/disburse", [
            'disbursement_date' => now()->subDays(75)->format('Y-m-d'),
            'disbursement_channel' => 'ecocash',
            'disbursement_reference' => 'ECO-991122',
        ])->assertOk();

        $disbursed = MfiLoan::withoutGlobalScopes()->find($loanId);
        $this->assertEquals('active', $disbursed->status);
        $this->assertNotNull($disbursed->disbursement_journal_id);

        // 7. Portfolio Risk & RBZ PAR Aging (first instalment is 45 days overdue => Substandard 20%)
        $port = $this->actingAs($owner)->getJson('/mfi/portfolio/data')->assertOk()->json();
        $this->assertGreaterThan(0, $port['summary']['par_30_balance']);
        $this->assertEquals(100.0, $port['summary']['par_30_ratio']);
        $this->assertGreaterThan(0, $port['summary']['required_provision']);

        // 8. Post RBZ Provisioning Journal to Live GL
        $provRes = $this->actingAs($owner)->postJson('/mfi/portfolio/post-provision')->assertOk()->json();
        $this->assertTrue($provRes['result']['posted']);
        $this->assertNotNull($provRes['result']['journal_batch_id']);

        // 9. Process SSB Bulk Deduction Batch matching EC778899Z -> receipts & posts GL
        $batchRes = $this->actingAs($owner)->postJson('/mfi/ssb-batch', [
            'batch_code' => 'SSB-202612',
            'payment_date' => now()->format('Y-m-d'),
            'channel' => 'ssb_deduction',
            'items' => [
                ['ec_number' => 'EC778899Z', 'amount' => 180.00], // covers instalment 1 ($100 prin + $50 int + $30 fees)
                ['ec_number' => 'EC000000X', 'amount' => 50.00],  // unmatched
            ],
        ])->assertCreated()->json();

        $this->assertEquals(1, $batchRes['batch']['matched_count']);
        $this->assertEquals(1, $batchRes['batch']['unmatched_count']);
        $this->assertEquals(180.0, $batchRes['batch']['total_collected']);

        // 10. Printable RBZ Quarterly Return renders cleanly
        $this->actingAs($owner)->get('/mfi/portfolio/rbz-return')
            ->assertOk()
            ->assertSee('RBZ Prudential Loan Book')
            ->assertSee('Bulawayo Branch');
    }
}
