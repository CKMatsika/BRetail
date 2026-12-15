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

        // 10. Printable RBZ Quarterly Return renders cleanly (including IFRS 9 section)
        $this->actingAs($owner)->get('/mfi/portfolio/rbz-return')
            ->assertOk()
            ->assertSee('RBZ Prudential Loan Book')
            ->assertSee('IFRS 9 3-Stage ECL')
            ->assertSee('Bulawayo Branch');

        // Verify IFRS 9 ECL & RBZ Reserve reconciliation metrics
        $this->assertArrayHasKey('ifrs9_total_ecl', $port['summary']);
        $this->assertArrayHasKey('rbz_regulatory_reserve_transfer', $port['summary']);
        $this->assertGreaterThan(0, $port['summary']['ifrs9_total_ecl']);
        $this->assertCount(3, $port['ifrs9_stages']);
    }

    public function test_white_label_borrower_mobile_app_pwa_and_self_service_repayment(): void
    {
        $owner = $this->createMfiOwner();
        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);
        DB::table('accounting_settings')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['live_enabled' => true]);

        $lending = $this->actingAs($owner)->getJson('/mfi/lending/data')->assertOk()->json();
        $slug = $lending['portal_slug'];
        $this->assertNotEmpty($slug);

        // Create a loan product
        $prodId = $this->actingAs($owner)->postJson('/mfi/products', [
            'code' => 'MOB-USD',
            'name' => 'Instant Mobile Salary Loan',
            'category' => 'private_payroll',
            'currency' => 'USD',
            'interest_method' => 'flat',
            'interest_rate_monthly' => 8,
            'establishment_fee_percent' => 4,
            'insurance_fee_percent' => 1,
            'min_amount' => 50,
            'max_amount' => 5000,
            'min_tenure_months' => 1,
            'max_tenure_months' => 12,
        ])->assertCreated()->json('product.id');

        // 1. Public Branded PWA & Manifest load without ERP login
        $this->get("/mfi-app/{$slug}")
            ->assertOk()
            ->assertSee('Betterlink Microfinance Pvt Ltd')
            ->assertSee('Instant Mobile Salary Loan');

        $this->get("/mfi-app/{$slug}/manifest.json")
            ->assertOk()
            ->assertJsonFragment(['display' => 'standalone']);

        // 2. Prospective client applies from mobile app
        $applyRes = $this->postJson("/mfi-app/{$slug}/apply", [
            'full_name' => 'Rumbidzai Chikwanda',
            'national_id' => '63-998877C63',
            'phone' => '+263774556677',
            'pin' => '4829',
            'employer_name' => 'Delta Beverages',
            'monthly_net_income' => 900,
            'product_id' => $prodId,
            'principal_amount' => 400,
            'tenure_months' => 4,
            'purpose' => 'Home Solar Setup',
        ])->assertCreated()->json();

        $token = $applyRes['token'];
        $loanId = $applyRes['loan']['id'];
        $this->assertNotEmpty($token);

        // 3. Client can sign in with Phone + PIN
        $loginRes = $this->postJson("/mfi-app/{$slug}/login", [
            'identifier' => '+263774556677',
            'pin' => '4829',
        ])->assertOk()->json();
        $token = $loginRes['token'];

        // 4. MFI approves & disburses the mobile application
        $this->actingAs($owner)->postJson("/mfi/loans/{$loanId}/approve", ['decision' => 'approved'])->assertOk();
        $this->actingAs($owner)->postJson("/mfi/loans/{$loanId}/disburse", [
            'disbursement_channel' => 'ecocash',
            'disbursement_reference' => 'ECO-MOB-01',
        ])->assertOk();

        // 5. Client checks live balance & schedule on phone
        $meBefore = $this->withHeader('X-Borrower-Token', $token)
            ->getJson("/mfi-app/{$slug}/me")
            ->assertOk()
            ->json();
        $balanceBefore = $meBefore['loans'][0]['outstanding_balance'];
        $this->assertGreaterThan(400, $balanceBefore);

        // 6. Client repays via EcoCash in the mobile app
        $this->withHeader('X-Borrower-Token', $token)
            ->postJson("/mfi-app/{$slug}/repay", [
                'loan_id' => $loanId,
                'amount' => 150.00,
                'channel' => 'ecocash',
                'reference' => 'MP261215.1630.X99',
            ])
            ->assertCreated();

        $meAfter = $this->withHeader('X-Borrower-Token', $token)
            ->getJson("/mfi-app/{$slug}/me")
            ->assertOk()
            ->json();
        $this->assertEquals(round($balanceBefore - 150.00, 2), $meAfter['loans'][0]['outstanding_balance']);
        $this->assertCount(1, $meAfter['repayments']);
    }
}
