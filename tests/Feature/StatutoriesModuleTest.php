<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\FixedAsset;
use App\Models\PayrollRuleSet;
use App\Models\PayrollRun;
use App\Models\PayrollRunLine;
use App\Models\TenantModule;
use App\Models\TradeDocument;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class StatutoriesModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private Branch $branch;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->u = app(Onboarding::class)->register([
            'name' => 'Finance Director',
            'email' => 'statutories@example.test',
            'password' => 'SecurePassword123',
            'company_name' => 'Betterlink Industries Private Limited',
            'industry' => 'general',
            'base_currency' => 'USD',
            'branch_name' => 'Harare HQ',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Main Warehouse',
        ]);
        app(TenantContext::class)->id = $this->u->tenant_id;
        \Illuminate\Support\Facades\DB::table('tenant_subscriptions')
            ->where('tenant_id', $this->u->tenant_id)
            ->update(['status' => 'active']);
        $this->branch = Branch::where('tenant_id', $this->u->tenant_id)->firstOrFail();
        $this->warehouse = Warehouse::where('tenant_id', $this->u->tenant_id)->firstOrFail();

        TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $this->u->tenant_id)
            ->where('key', 'statutories')
            ->update(['enabled' => true]);
    }

    public function test_vat_working_file_adjustments_ai_opinion_and_final_return(): void
    {
        // Create 1 sales invoice (output VAT 155) and 1 supplier bill (input VAT 62)
        TradeDocument::create([
            'tenant_id' => $this->u->tenant_id,
            'warehouse_id' => $this->warehouse->id,
            'actor_id' => $this->u->id,
            'request_id' => (string) Str::uuid(),
            'payload_hash' => hash('sha256', 'inv-1'),
            'kind' => 'invoice',
            'book' => 'live',
            'number' => 'INV-2026-001',
            'reference' => 'PO-1',
            'party_name' => 'Acme Customer',
            'date' => '2026-12-10',
            'items' => [['description' => 'Enterprise Software', 'qty' => 1, 'price' => 1000]],
            'net' => 1000.00,
            'tax' => 155.00,
            'total' => 1155.00,
            'created_at' => now(),
        ]);

        TradeDocument::create([
            'tenant_id' => $this->u->tenant_id,
            'warehouse_id' => $this->warehouse->id,
            'actor_id' => $this->u->id,
            'request_id' => (string) Str::uuid(),
            'payload_hash' => hash('sha256', 'bill-1'),
            'kind' => 'bill',
            'book' => 'live',
            'number' => 'SUP-889',
            'reference' => 'BILL-1',
            'party_name' => 'Hardware Supplier',
            'date' => '2026-12-12',
            'items' => [['description' => 'Servers', 'qty' => 1, 'price' => 400]],
            'net' => 400.00,
            'tax' => 62.00,
            'total' => 462.00,
            'created_at' => now(),
        ]);

        $this->actingAs($this->u);

        // Update profile with TIN & VAT number
        $this->putJson('/statutories/profile', [
            'sector' => 'ict_services',
            'tin_number' => '2000123456',
            'vat_number' => '220098765',
            'vat_rate' => 15.50,
        ])->assertOk();

        // Create VAT Working File for Dec 2026
        $createRes = $this->postJson('/statutories/vat-working-files', [
            'period_label' => '2026-12',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
        ])->assertCreated();

        $wf = $createRes->json('working_file');
        $this->assertEquals(155.00, (float) $wf['output_vat']);
        $this->assertEquals(62.00, (float) $wf['input_vat']);
        $this->assertEquals(93.00, (float) $wf['net_vat_payable']);

        // Add manual disallowed input VAT adjustment (-10 input => net payable increases to 103)
        $patchRes = $this->patchJson("/statutories/vat-working-files/{$wf['id']}", [
            'adjustments' => [
                ['side' => 'input', 'description' => 'Disallowed entertainment VAT', 'amount' => -10.00],
            ],
            'status' => 'finalized',
        ])->assertOk();
        $this->assertEquals(103.00, (float) $patchRes->json('working_file.net_vat_payable'));

        // Generate Mistral AI advisory opinion
        config()->set('services.mistral.key', 'test-mistral-key');
        Http::fake([
            'https://api.mistral.ai/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => '{"opinion":"• VAT7 ready for TaRMS submission before 25 Jan."}'],
                ]],
            ], 200),
        ]);

        $aiRes = $this->postJson("/statutories/vat-working-files/{$wf['id']}/ai-opinion")->assertOk();
        $this->assertStringContainsString('TaRMS', (string) $aiRes->json('working_file.ai_opinion'));

        // Final printable VAT7 return renders cleanly
        $this->get("/statutories/vat-working-files/{$wf['id']}/return")
            ->assertOk()
            ->assertSee('ZIMRA VAT7')
            ->assertSee('103.00');
    }

    public function test_sia_capital_allowances_pmv_cap_and_qpd_schedule(): void
    {
        // Create 1 commercial truck ($40,000 -> 25% SIA = $10,000) and 1 passenger sedan ($25,000 -> capped at $10,000, 20% W&T = $2,000)
        FixedAsset::create([
            'tenant_id' => $this->u->tenant_id,
            'branch_id' => $this->branch->id,
            'asset_tag' => 'FLT-001',
            'name' => 'Isuzu Commercial Truck',
            'category' => 'vehicle',
            'purchase_date' => '2026-02-01',
            'purchase_cost' => 40000.00,
            'useful_life_months' => 60,
            'salvage_value' => 0,
            'status' => 'active',
        ]);

        FixedAsset::create([
            'tenant_id' => $this->u->tenant_id,
            'branch_id' => $this->branch->id,
            'asset_tag' => 'FLT-002',
            'name' => 'Executive Passenger Sedan',
            'category' => 'vehicle',
            'purchase_date' => '2026-03-01',
            'purchase_cost' => 25000.00,
            'useful_life_months' => 60,
            'salvage_value' => 0,
            'status' => 'active',
        ]);

        $this->actingAs($this->u);

        $syncRes = $this->postJson('/statutories/sia/sync-assets')->assertOk();
        $this->assertSame(2, $syncRes->json('synced'));

        $dash = $this->getJson('/statutories/data?tax_year=2026')->assertOk()->json();
        // Total 2026 allowance = 10,000 (25% SIA on 40k truck) + 2,000 (20% W&T on 10k capped sedan) = 12,000
        $this->assertEquals(12000.00, (float) $dash['sia_schedule']['totals']['current_year_allowance']);

        // Calculate QPDs on $112,000 profit -> minus $12,000 SIA = $100,000 taxable income
        // Annual tax = $25,000 corp tax + $750 AIDS levy = $25,750
        // QPD1 (10%) = $2,575; QPD2 (25%) = $6,437.50; QPD3 (35%) = $9,012.50; QPD4 (30%) = $7,725
        $qpdRes = $this->postJson('/statutories/qpds/calculate', [
            'tax_year' => 2026,
            'estimated_annual_profit' => 112000,
            'non_deductible_addbacks' => 0,
        ])->assertOk();

        $filings = collect($qpdRes->json('filings'))->keyBy('filing_type');
        $this->assertEquals(2575.00, (float) $filings['qpd_1']['total_payable']);
        $this->assertEquals(6437.50, (float) $filings['qpd_2']['total_payable']);
        $this->assertEquals(9012.50, (float) $filings['qpd_3']['total_payable']);
        $this->assertEquals(7725.00, (float) $filings['qpd_4']['total_payable']);
        $this->assertEquals(25750.00, (float) $filings['itf12c_final']['total_payable']);
    }

    public function test_payroll_statutories_paye_nssa_zimdef_and_sdf(): void
    {
        $employee = Employee::create([
            'tenant_id' => $this->u->tenant_id,
            'branch_id' => $this->branch->id,
            'employee_number' => 'EMP-001',
            'legal_name' => 'Tatenda Moyo',
            'job_title' => 'Accountant',
            'department' => 'Finance',
            'employment_type' => 'full_time',
            'start_date' => '2025-01-01',
            'status' => 'active',
        ]);

        $ruleSet = PayrollRuleSet::create([
            'tenant_id' => $this->u->tenant_id,
            'jurisdiction' => 'ZW',
            'currency' => 'USD',
            'frequency' => 'monthly',
            'effective_from' => '2026-01-01',
            'paye_bands' => [['min' => 0, 'max' => null, 'rate' => 0.20, 'deduction' => 0]],
            'aids_levy_rate' => 0.03,
            'nssa_employee_rate' => 0.045,
            'nssa_employer_rate' => 0.045,
            'nssa_ceiling' => 700,
            'nssa_ceiling_currency' => 'USD',
            'source_name' => 'ZIMRA 2026',
            'source_url' => 'https://www.zimra.co.zw',
            'status' => 'active',
        ]);

        $run = PayrollRun::create([
            'tenant_id' => $this->u->tenant_id,
            'request_key' => (string) Str::uuid(),
            'payload_hash' => hash('sha256', 'run-2026-12'),
            'rule_set_id' => $ruleSet->id,
            'branch_id' => $this->branch->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'currency' => 'USD',
            'status' => 'approved',
            'totals' => ['gross' => 10000],
        ]);

        PayrollRunLine::create([
            'tenant_id' => $this->u->tenant_id,
            'payroll_run_id' => $run->id,
            'employee_id' => $employee->id,
            'branch_id' => $this->branch->id,
            'snapshot' => ['employee_name' => 'Tatenda Moyo'],
            'gross_salary' => 10000.00,
            'taxable_income' => 9500.00,
            'paye' => 2000.00,
            'aids_levy' => 60.00,
            'nssa_employee' => 315.00,
            'nssa_employer' => 315.00,
            'net_pay' => 7625.00,
        ]);

        $this->actingAs($this->u);

        $res = $this->postJson('/statutories/payroll/generate', ['month' => '2026-12'])->assertOk();
        $filings = collect($res->json('filings'))->keyBy('filing_type');

        // PAYE + AIDS Levy = 2,060
        $this->assertEquals(2060.00, (float) $filings['paye_p2']['total_payable']);
        // NSSA POBS (630) + Retail WCIF (1.25% of 10,000 = 125) = 755
        $this->assertEquals(755.00, (float) $filings['nssa_p4']['total_payable']);
        // ZIMDEF (1% of 10,000) = 100
        $this->assertEquals(100.00, (float) $filings['zimdef']['total_payable']);
        // SDF (0.5% of 10,000) = 50
        $this->assertEquals(50.00, (float) $filings['sdf']['total_payable']);
    }
}
