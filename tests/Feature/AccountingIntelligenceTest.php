<?php

namespace Tests\Feature;

use App\Models\AuditAdjustment;
use App\Models\AuditEngagement;
use App\Models\ChartAccount;
use App\Models\JournalBatch;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountingIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Chief Financial Officer',
            'email' => 'cfo@betterlink.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Enterprise Pvt Ltd',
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

        TenantModule::updateOrCreate(
            ['tenant_id' => $owner->tenant_id, 'key' => 'accounting'],
            ['enabled' => true, 'settings' => ['preferred' => true]]
        );

        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);

        return $owner;
    }

    public function test_cfo_overview_budgets_bank_rules_ai_categorizer_narrative_and_aaje_posting(): void
    {
        config(['services.mistral.key' => '']);
        $owner = $this->createOwner();

        $expenseAcc = ChartAccount::where('tenant_id', $owner->tenant_id)->where('type', 'expense')->firstOrFail();

        // 1. Overview KPIs, 6m cashflow, 30/60/90 forecast & ratios
        $this->actingAs($owner)->getJson('/accounting/intelligence/overview')
            ->assertOk()
            ->assertJsonStructure([
                'kpis' => ['total_cash_usd', 'net_profit_ytd_usd', 'ar_owed_usd', 'ap_owed_usd'],
                'ratios' => ['gross_margin_pct', 'net_margin_pct', 'current_ratio', 'cash_runway_months'],
                'cashflow_6m',
                'cashflow_forecast',
                'ar_buckets',
                'ap_buckets',
                'comparative_pl',
            ]);

        // 2. Save Budget & verify monthly auto-split + Comparative P&L presence
        $bRes = $this->actingAs($owner)->postJson('/accounting/intelligence/budgets', [
            'account_id' => $expenseAcc->id,
            'fiscal_year' => date('Y'),
            'annual_budget_usd' => 24000,
            'notes' => 'FY Approved Budget',
        ])->assertStatus(201);
        $this->assertEquals(2000.0, (float) $bRes->json('budget.monthly_budget_usd'));

        // 3. Pin Watchlist account
        $this->actingAs($owner)->postJson('/accounting/intelligence/watchlist/toggle', [
            'account_id' => $expenseAcc->id,
        ])->assertOk()->assertJsonPath('pinned', true);

        // 4. Create Bank Coding Rule & verify AI Categorizer matches it with 98% confidence
        $ruleRes = $this->actingAs($owner)->postJson('/accounting/intelligence/bank-rules', [
            'rule_name' => 'ZESA Prepaid Power',
            'match_keyword' => 'ZESA',
            'direction' => 'money_out',
            'account_id' => $expenseAcc->id,
            'vat_rate' => 15,
        ])->assertStatus(201);

        $catRes = $this->actingAs($owner)->postJson('/accounting/intelligence/ai-categorize', [
            'narration' => 'RTGS PAYMENT ZESA HARARE NORTH',
            'amount' => -450,
        ])->assertOk();
        $catRes->assertJsonPath('source', 'bank_rule')
            ->assertJsonPath('account_id', $expenseAcc->id)
            ->assertJsonPath('vat_rate', 15);

        // Delete Bank Rule
        $this->actingAs($owner)->deleteJson('/accounting/intelligence/bank-rules/'.$ruleRes->json('rule.id'))->assertOk();

        // 5. AI CFO Narrative
        $this->actingAs($owner)->getJson('/accounting/intelligence/ai-cfo-narrative')
            ->assertOk()
            ->assertJsonStructure(['headline', 'narrative', 'cashflow_outlook', 'action_items']);

        // 6. 1-Click Post Accepted AAJE into Live GL
        app(TenantContext::class)->id = $owner->tenant_id;
        $eng = AuditEngagement::create([
            'tenant_id' => $owner->tenant_id,
            'engagement_code' => 'AUD-2026-001',
            'audit_type' => 'external_isa',
            'client_or_unit_name' => 'Betterlink Enterprise',
            'fiscal_year' => 'FY2026',
        ]);
        $aaje = AuditAdjustment::create([
            'tenant_id' => $owner->tenant_id,
            'engagement_id' => $eng->id,
            'aaje_code' => 'AAJE-001',
            'adjustment_type' => 'aaje',
            'debit_account' => $expenseAcc->name,
            'credit_account' => 'Payable',
            'amount_usd' => 1250.00,
            'status' => 'proposed',
            'rationale' => 'Accrued year-end audit fee',
        ]);

        $postRes = $this->actingAs($owner)->postJson("/accounting/intelligence/aaje/{$aaje->id}/post")
            ->assertStatus(201)
            ->assertJsonPath('adjustment.status', 'accepted');

        app(TenantContext::class)->id = $owner->tenant_id;
        $this->assertTrue(
            JournalBatch::where('tenant_id', $owner->tenant_id)
                ->where('number', $postRes->json('journal_number'))
                ->where('source_type', 'audit_aaje')
                ->exists()
        );
    }
}
