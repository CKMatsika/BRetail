<?php

namespace Tests\Feature;

use App\Models\TenantModule;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LegalSuiteTest extends TestCase
{
    use RefreshDatabase;

    private function onboardLawFirm()
    {
        $this->withoutVite();
        $user = app(Onboarding::class)->register([
            'name' => 'Managing Partner',
            'email' => 'partner@lawfirm.test',
            'password' => 'SecurePassword123',
            'company_name' => 'Matsika & Associates Legal Practitioners',
            'industry' => 'law_firm',
            'base_currency' => 'USD',
            'branch_name' => 'Harare Chambers',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Chambers Archive',
        ]);
        app(TenantContext::class)->id = $user->tenant_id;
        DB::table('tenant_subscriptions')->where('tenant_id', $user->tenant_id)->update(['status' => 'active']);

        return $user;
    }

    public function test_law_firm_onboarding_enables_legal_modules_and_pages_render(): void
    {
        $user = $this->onboardLawFirm();
        $enabled = TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $user->tenant_id)
            ->where('enabled', true)
            ->pluck('key')
            ->all();

        $this->assertContains('legal_practice', $enabled);
        $this->assertContains('legal_ai', $enabled);
        $this->assertNotContains('pos', $enabled);
        $this->assertNotContains('construction_qs', $enabled);

        $this->actingAs($user);
        $this->get('/legal_practice')->assertOk();
        $this->get('/legal_ai')->assertOk();
    }

    public function test_conflict_check_lsz_trust_guard_and_harvey_style_legal_ai(): void
    {
        $user = $this->onboardLawFirm();
        $this->actingAs($user);

        // 1. Open Matter
        $matter = $this->postJson('/legal/matters', [
            'title' => 'Commercial Lease Dispute — Borrowdale Office Park',
            'practice_area' => 'litigation',
            'client_name' => 'ZimTech Holdings',
            'opposing_party' => 'Apex Properties Pvt Ltd',
            'court_forum' => 'High Court of Zimbabwe',
            'hourly_rate' => 200,
        ])->assertCreated()->json('matter');

        // 2. Conflict check detects Apex Properties as opposing party
        $conflict = $this->getJson('/legal/conflict-check?q=Apex+Properties')->assertOk()->json();
        $this->assertTrue($conflict['has_conflict']);
        $this->assertStringContainsString('Opposing Party', $conflict['matches'][0]['matched_role']);

        // 3. Court date & billable time
        $this->postJson('/legal/court-dates', [
            'matter_id' => $matter['id'],
            'event_type' => 'filing_deadline',
            'title' => 'File Heads of Argument',
            'court_or_forum' => 'High Court Harare',
            'event_date' => now()->addDays(3)->toDateString(),
        ])->assertCreated();

        $this->postJson('/legal/time-entries', [
            'matter_id' => $matter['id'],
            'entry_type' => 'time',
            'entry_date' => now()->toDateString(),
            'description' => 'Drafting Heads of Argument & consultation',
            'hours' => 2.5,
        ])->assertCreated();

        // 4. LSZ Client Trust Account + Zero-Overdraft Guard
        $dep = $this->postJson('/legal/trust-transactions', [
            'matter_id' => $matter['id'],
            'transaction_type' => 'deposit',
            'transaction_date' => now()->toDateString(),
            'payee_or_payer' => 'ZimTech Holdings',
            'description' => 'Litigation trust retainer deposit',
            'amount' => 5000.00,
        ])->assertCreated()->json('transaction');
        $this->assertEquals(5000.00, (float) $dep['running_balance']);

        $disb = $this->postJson('/legal/trust-transactions', [
            'matter_id' => $matter['id'],
            'transaction_type' => 'disbursement',
            'transaction_date' => now()->toDateString(),
            'payee_or_payer' => 'Sheriff of Zimbabwe',
            'description' => 'Service of summons fees',
            'amount' => 1500.00,
        ])->assertCreated()->json('transaction');
        $this->assertEquals(3500.00, (float) $disb['running_balance']);

        // Attempting to overdraw trust balance ($4,000 > $3,500) must be blocked!
        $this->postJson('/legal/trust-transactions', [
            'matter_id' => $matter['id'],
            'transaction_type' => 'disbursement',
            'transaction_date' => now()->toDateString(),
            'payee_or_payer' => 'Unauthorized',
            'description' => 'Overdraw attempt',
            'amount' => 4000.00,
        ])->assertStatus(422);

        // Printable Fee Note & Trust Statement renders cleanly
        $this->get("/legal/matters/{$matter['id']}/statement")
            ->assertOk()
            ->assertSee('PRO-FORMA FEE NOTE')
            ->assertSee('3,500.00');

        // 5. Harvey-style Legal AI Vault Review & Drafting (with faked Mistral API)
        config()->set('services.mistral.key', 'test-mistral-key');
        Http::fake([
            'https://api.mistral.ai/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'risk_level' => 'high',
                                'summary' => 'Lease contains an uncapped landlord indemnity and lacks SI 185/2020 multi-currency clarity.',
                                'parties' => ['ZimTech Holdings', 'Apex Properties Pvt Ltd'],
                                'governing_law' => 'Laws of Zimbabwe',
                                'key_dates' => ['Termination notice: 30 days'],
                                'red_flags' => [['clause' => 'Clause 9 Indemnity', 'issue' => 'Unlimited tenant liability', 'severity' => 'high']],
                                'missing_clauses' => ['Arbitration under Arbitration Act [Chapter 7:15]'],
                                'suggested_redlines' => [['clause' => 'Clause 9', 'proposed_wording' => 'Liability capped at 6 months rental.']],
                                'zimbabwe_law_notes' => 'Ensure USD/ZWG payment terms comply with SI 185/2020.',
                            ]),
                        ],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'draft' => "[DRAFT — PARTNER REVIEW REQUIRED]\n\nLETTER OF DEMAND\nDear Apex Properties Pvt Ltd,\nWe act for ZimTech Holdings...",
                            ]),
                        ],
                    ]],
                ], 200),
        ]);

        $doc = $this->postJson('/legal/ai/vault', [
            'matter_id' => $matter['id'],
            'title' => 'Borrowdale Commercial Lease',
            'document_type' => 'contract',
            'pasted_text' => 'COMMERCIAL LEASE AGREEMENT between Apex Properties Pvt Ltd and ZimTech Holdings. Clause 9: Tenant indemnifies Landlord without limit.',
        ])->assertCreated()->json('document');

        $reviewed = $this->postJson("/legal/ai/vault/{$doc['id']}/review")->assertOk()->json('document');
        $this->assertSame('high', $reviewed['ai_review']['risk_level']);
        $this->assertStringContainsString('SI 185/2020', $reviewed['ai_review']['zimbabwe_law_notes']);

        $draft = $this->postJson('/legal/ai/drafts', [
            'matter_id' => $matter['id'],
            'workflow_type' => 'letter_of_demand',
            'title' => 'Letter of Demand — Lease Breach',
            'prompt' => 'Draft a 7-day letter of demand for unlawful lock-out and refund of deposit.',
        ])->assertCreated()->json('draft');
        $this->assertStringContainsString('PARTNER REVIEW REQUIRED', $draft['content']);
    }
}
