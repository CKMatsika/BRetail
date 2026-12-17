<?php

namespace Tests\Feature;

use App\Models\ChartAccount;
use App\Models\JournalBatch;
use App\Models\JournalLine;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditAndAiAccountingTest extends TestCase
{
    use RefreshDatabase;

    private function createAuditPracticeOwner(): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Senior Audit Partner CA(Z)',
            'email' => 'partner@zimaudit.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Chartered Accountants',
            'industry' => 'accounting_audit_firm',
            'base_currency' => 'USD',
            'branch_name' => 'Harare CBD',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Archive Vault',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['accounting', 'accounting_audit_practice', 'internal_audit'] as $k) {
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

        return $owner;
    }

    public function test_external_audit_practice_internal_audit_ai_gl_forensics_and_readonly_portal(): void
    {
        config(['services.mistral.key' => '']);
        $owner = $this->createAuditPracticeOwner();
        $branchId = (int) DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $periodId = (int) DB::table('accounting_periods')->where('tenant_id', $owner->tenant_id)->value('id');
        $cash = ChartAccount::where('tenant_id', $owner->tenant_id)->where('is_cash', true)->firstOrFail();
        $revenue = ChartAccount::where('tenant_id', $owner->tenant_id)->where('type', 'income')->firstOrFail();

        // Post a suspicious manual weekend round-dollar journal directly to Cash & Revenue (ISA 240 trigger!)
        $batch = JournalBatch::create([
            'tenant_id' => $owner->tenant_id,
            'branch_id' => $branchId,
            'period_id' => $periodId,
            'actor_id' => $owner->id,
            'sequence' => 9001,
            'book' => 'live',
            'currency' => 'USD',
            'number' => 'JRN-2026-9001',
            'date' => '2026-12-12', // Saturday!
            'status' => 'posted',
            'source_type' => 'manual',
            'source_id' => 'man-9001',
            'payload_hash' => hash('sha256', 'man-9001'),
            'reference' => 'MAN-OVERRIDE',
            'description' => 'Manual Saturday Revenue Adjustment',
            'cashflow' => 'operating',
            'created_at' => now(),
            'posted_at' => now(),
        ]);
        JournalLine::create(['tenant_id' => $owner->tenant_id, 'batch_id' => $batch->id, 'account_id' => $cash->id, 'debit' => 5000.00, 'credit' => 0]);
        JournalLine::create(['tenant_id' => $owner->tenant_id, 'batch_id' => $batch->id, 'account_id' => $revenue->id, 'debit' => 0, 'credit' => 5000.00]);

        // 1. Add a Practice Client with statutory tracking
        $this->actingAs($owner)->postJson('/audit-practice/clients', [
            'client_name' => 'Msasa Steel Pvt Ltd',
            'bp_number' => '200145892',
            'service_scope' => 'statutory_audit',
            'vat_filing_status' => 'overdue',
            'annual_retainer_usd' => 6000,
        ])->assertStatus(201);

        // 2. Create ISA External Audit Engagement & verify auto-computed ISA 320 Materiality
        $engRes = $this->actingAs($owner)->postJson('/audit-practice/engagements', [
            'client_or_unit_name' => 'Msasa Steel Pvt Ltd',
            'audit_type' => 'external_isa',
            'materiality_basis' => 'revenue_1pct',
            'benchmark_amount_usd' => 1000000,
        ])->assertStatus(201);
        $engId = $engRes->json('engagement.id');
        $this->assertEquals(10000.0, (float) $engRes->json('engagement.overall_materiality_usd'));
        $this->assertEquals(7500.0, (float) $engRes->json('engagement.performance_materiality_usd'));

        // 3. Log Working Paper, PBC Request, and Unadjusted SUM exceeding materiality
        $this->actingAs($owner)->postJson('/audit-practice/working-papers', [
            'engagement_id' => $engId,
            'section' => 'Revenue Cut-Off',
            'title' => 'MUS Sample Testing of Dec Invoices',
            'isa_reference' => 'ISA 530',
            'test_result' => 'exception',
            'sample_size' => 30,
            'sample_value_usd' => 250000,
        ])->assertStatus(201);

        $pbcRes = $this->actingAs($owner)->postJson('/audit-practice/pbc', [
            'engagement_id' => $engId,
            'item_title' => 'ZIMRA ITF263 Tax Clearance Certificate',
        ])->assertStatus(201);
        $this->actingAs($owner)->postJson('/audit-practice/pbc/'.$pbcRes->json('pbc.id'), ['status' => 'accepted'])->assertOk();

        $this->actingAs($owner)->postJson('/audit-practice/adjustments', [
            'engagement_id' => $engId,
            'adjustment_type' => 'sum',
            'debit_account' => 'Revenue',
            'credit_account' => 'Deferred Income',
            'amount_usd' => 15000,
            'rationale' => 'Unadjusted cut-off error exceeding $10,000 materiality',
        ])->assertStatus(201);

        // 4. Draft AI ISA 265 Management Letter (should recommend QUALIFIED because $15,000 > $10,000)
        $mlRes = $this->actingAs($owner)->postJson("/audit-practice/engagements/{$engId}/ai-management-letter")
            ->assertOk();
        $this->assertNotEmpty($mlRes->json('letter.executive_summary'));

        // 5. Run 100% Population AI GL Forensic Scan (must catch Manual Revenue/Cash Override, Weekend, Round Dollar, SoD!)
        $scanRes = $this->actingAs($owner)->getJson('/accounting/ai-audit-scan')->assertOk();
        $rules = collect($scanRes->json('flags'))->pluck('rule')->all();
        $this->assertContains('MANUAL_REVENUE_OR_CASH_OVERRIDE', $rules);
        $this->assertContains('WEEKEND_POSTING', $rules);
        $this->assertContains('ROUND_DOLLAR_MANUAL', $rules);
        $this->assertContains('SOD_SINGLE_ACTOR_HIGH_VALUE_MANUAL', $rules);
        $this->assertNotEmpty($scanRes->json('ai_commentary.executive_narrative'));

        // 6. Internal Audit Finding + Remediation Close
        $fRes = $this->actingAs($owner)->postJson('/audit-practice/findings', [
            'audit_stream' => 'internal',
            'department_or_area' => 'Treasury',
            'title' => 'Self-posted Saturday manual revenue journal',
            'severity' => 'critical',
            'action_owner' => 'Financial Controller',
        ])->assertStatus(201);
        $this->actingAs($owner)->postJson('/audit-practice/findings/'.$fRes->json('finding.id'), ['status' => 'remediated'])->assertOk();

        // 7. Issue Read-Only External Auditor Pass, access portal, then revoke and verify 403
        $passRes = $this->actingAs($owner)->postJson('/accounting/auditor-pass', [
            'auditor_firm_name' => 'BDO Zimbabwe Chartered Accountants',
            'auditor_name' => 'Tinashe Chikwanda CA(Z)',
            'valid_days' => 14,
        ])->assertStatus(201);
        $token = $passRes->json('pass.access_token');
        $passId = $passRes->json('pass.id');

        $this->get("/auditor-portal/{$token}")
            ->assertOk()
            ->assertSee('Read-Only Zero-Edit Access')
            ->assertSee('JRN-2026-9001');

        $this->actingAs($owner)->postJson("/accounting/auditor-pass/{$passId}/revoke")->assertOk();
        $this->get("/auditor-portal/{$token}")->assertStatus(403);
    }
}
