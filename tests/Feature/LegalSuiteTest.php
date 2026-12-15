<?php

namespace Tests\Feature;

use App\Models\ChartAccount;
use App\Models\TenantModule;
use App\Services\AccountingLedger;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LegalSuiteTest extends TestCase
{
    use RefreshDatabase;

    private function onboardLawFirm(bool $enableLiveAccounting = false)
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

        if ($enableLiveAccounting) {
            $setup = app(AccountingSetup::class);
            $setup->initialize($user, ['name' => 'FY2026', 'starts_on' => now()->startOfYear()->toDateString(), 'ends_on' => now()->endOfYear()->toDateString()]);
            DB::table('accounting_settings')->where('tenant_id', $user->tenant_id)->update(['live_enabled' => true]);
        }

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

    public function test_full_crud_lsz_trust_gl_integration_zimra_vat_billing_and_legal_ai(): void
    {
        $user = $this->onboardLawFirm(true);
        $this->actingAs($user);

        // 1. Open & Edit Matter (CRUD)
        $matter = $this->postJson('/legal/matters', [
            'title' => 'Commercial Lease Dispute — Borrowdale',
            'practice_area' => 'litigation',
            'client_name' => 'ZimTech Holdings',
            'opposing_party' => 'Apex Properties Pvt Ltd',
            'court_forum' => 'High Court of Zimbabwe',
            'hourly_rate' => 200,
        ])->assertCreated()->json('matter');

        $this->patchJson("/legal/matters/{$matter['id']}", [
            'title' => 'Commercial Lease Dispute — Borrowdale Office Park',
            'status' => 'active',
        ])->assertOk();

        // 2. Conflict check detects Apex Properties as opposing party
        $conflict = $this->getJson('/legal/conflict-check?q=Apex+Properties')->assertOk()->json();
        $this->assertTrue($conflict['has_conflict']);

        // 3. Court Diary CRUD (Create, Edit, Delete)
        $cd = $this->postJson('/legal/court-dates', [
            'matter_id' => $matter['id'],
            'event_type' => 'filing_deadline',
            'title' => 'File Heads of Argument',
            'event_date' => now()->addDays(3)->toDateString(),
        ])->assertCreated()->json('court_date');
        $this->patchJson("/legal/court-dates/{$cd['id']}", ['title' => 'File Heads of Argument (Urgent)', 'status' => 'completed'])->assertOk();
        $this->deleteJson("/legal/court-dates/{$cd['id']}")->assertOk();

        // 4. Time & Disbursements CRUD + Bill WIP to Live General Ledger (+15.5% ZIMRA VAT on fees, 0% on disbursements)
        $timeEntry = $this->postJson('/legal/time-entries', [
            'matter_id' => $matter['id'],
            'entry_type' => 'time',
            'entry_date' => now()->toDateString(),
            'description' => 'Drafting Heads of Argument',
            'hours' => 5.0, // 5 * $200 = $1,000 fees -> 15.5% VAT = $155
        ])->assertCreated()->json('entry');

        $this->patchJson("/legal/time-entries/{$timeEntry['id']}", ['description' => 'Drafting Heads of Argument & Consultation'])->assertOk();

        $this->postJson('/legal/time-entries', [
            'matter_id' => $matter['id'],
            'entry_type' => 'disbursement',
            'entry_date' => now()->toDateString(),
            'description' => 'Sheriff Service Fee (Zero-VAT Disbursement)',
            'amount' => 100.00,
        ])->assertCreated();

        $billed = $this->postJson("/legal/matters/{$matter['id']}/bill-wip", ['vat_rate' => 15.5])->assertOk()->json();
        $this->assertEquals(1000.00, (float) $billed['fees_net']);
        $this->assertEquals(155.00, (float) $billed['vat_amount']);
        $this->assertEquals(100.00, (float) $billed['disbursements']);
        $this->assertEquals(1255.00, (float) $billed['total_billed']);
        $this->assertNotEmpty($billed['journal_number']);

        // 5. LSZ Client Trust Account + Live GL Posting + Zero-Overdraft Guard
        $dep = $this->postJson('/legal/trust-transactions', [
            'matter_id' => $matter['id'],
            'transaction_type' => 'deposit',
            'transaction_date' => now()->toDateString(),
            'payee_or_payer' => 'ZimTech Holdings',
            'description' => 'Client trust retainer deposit',
            'amount' => 5000.00,
        ])->assertCreated()->json('transaction');
        $this->assertEquals(5000.00, (float) $dep['running_balance']);

        // Transfer $1,255 from LSZ Trust Bank to Business Bank to settle the Fee Note (4-line GL journal)
        $xfer = $this->postJson('/legal/trust-transactions', [
            'matter_id' => $matter['id'],
            'transaction_type' => 'fee_transfer',
            'transaction_date' => now()->toDateString(),
            'payee_or_payer' => 'Matsika & Associates Business Account',
            'description' => 'LSZ Fee Transfer for '.$billed['fee_note_ref'],
            'amount' => 1255.00,
        ])->assertCreated()->json('transaction');
        $this->assertEquals(3745.00, (float) $xfer['running_balance']);

        // Attempting to overdraw trust balance ($4,000 > $3,745) must be blocked!
        $this->postJson('/legal/trust-transactions', [
            'matter_id' => $matter['id'],
            'transaction_type' => 'disbursement',
            'transaction_date' => now()->toDateString(),
            'payee_or_payer' => 'Unauthorized',
            'description' => 'Overdraw attempt',
            'amount' => 4000.00,
        ])->assertStatus(422);

        // Attempting to delete matter while trust funds > 0 must be blocked by LSZ audit rule!
        $this->deleteJson("/legal/matters/{$matter['id']}")->assertStatus(422);

        // Verify live LSZ Trust Reconciliation in GL: 1090 Trust Bank === 2090 Trust Creditors === Sub-Ledger ($3,745)
        $dash = $this->getJson("/legal/practice/data?matter_id={$matter['id']}")->assertOk()->json();
        $this->assertTrue($dash['trust_reconciliation']['is_reconciled']);
        $this->assertEquals(3745.00, (float) $dash['trust_reconciliation']['gl_trust_bank_1090']);
        $this->assertEquals(3745.00, (float) $dash['trust_reconciliation']['gl_trust_creditors_2090']);
        $this->assertEquals(3745.00, (float) $dash['trust_reconciliation']['sub_ledger_total']);

        // Verify Legal Debtors (1150) is now $0.00 (billed $1,255, settled $1,255 from trust!)
        app(TenantContext::class)->id = $user->tenant_id;
        $debtorsAcc = ChartAccount::where('code', '1150')->firstOrFail();
        $this->assertEquals(0.00, round((float) app(AccountingLedger::class)->balance($debtorsAcc->id, 'live'), 2));

        // 6. Betterlink Legal AI Vault Review & Draft CRUD (faked Mistral API)
        config()->set('services.mistral.key', 'test-mistral-key');
        Http::fake([
            'https://api.mistral.ai/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'risk_level' => 'high',
                                'summary' => 'Lease contains an uncapped landlord indemnity.',
                                'parties' => ['ZimTech Holdings', 'Apex Properties Pvt Ltd'],
                                'governing_law' => 'Laws of Zimbabwe',
                                'key_dates' => ['Notice: 30 days'],
                                'red_flags' => [['clause' => 'Clause 9', 'issue' => 'Unlimited liability', 'severity' => 'high']],
                                'missing_clauses' => ['Arbitration clause'],
                                'suggested_redlines' => [['clause' => 'Clause 9', 'proposed_wording' => 'Capped at 6 months rental.']],
                                'zimbabwe_law_notes' => 'Verify SI 185/2020 compliance.',
                            ]),
                        ],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => ['content' => json_encode(['draft' => '[DRAFT — PARTNER REVIEW REQUIRED] Letter of Demand...'])],
                    ]],
                ], 200),
        ]);

        $doc = $this->postJson('/legal/ai/vault', [
            'matter_id' => $matter['id'],
            'title' => 'Borrowdale Commercial Lease',
            'document_type' => 'contract',
            'pasted_text' => 'COMMERCIAL LEASE AGREEMENT. Clause 9: Unlimited indemnity.',
        ])->assertCreated()->json('document');

        $this->postJson("/legal/ai/vault/{$doc['id']}/review")->assertOk();
        $this->deleteJson("/legal/ai/vault/{$doc['id']}")->assertOk();

        $draft = $this->postJson('/legal/ai/drafts', [
            'matter_id' => $matter['id'],
            'workflow_type' => 'letter_of_demand',
            'title' => 'Letter of Demand',
            'prompt' => 'Draft a 7-day letter of demand.',
        ])->assertCreated()->json('draft');

        $this->patchJson("/legal/ai/drafts/{$draft['id']}", ['content' => 'Updated partner-edited letter of demand.', 'status' => 'partner_reviewed'])->assertOk();
        $this->deleteJson("/legal/ai/drafts/{$draft['id']}")->assertOk();
    }

    public function test_lsz_dual_signatory_3way_reconciliation_tariff_bylaw_70e_and_audit_pack(): void
    {
        $partner1 = $this->onboardLawFirm(true);
        $partner2 = new \App\Models\User([
            'name' => 'Senior Partner Two',
            'email' => 'partner2@lawfirm.test',
            'password' => 'SecurePassword123',
            'active' => true,
        ]);
        $partner2->tenant_id = $partner1->tenant_id;
        $partner2->role_id = $partner1->role_id;
        $partner2->save();
        $branchId = $partner1->branches()->value('branches.id');
        $partner2->branches()->attach($branchId, ['tenant_id' => $partner1->tenant_id]);

        $this->actingAs($partner1);

        $matter = $this->postJson('/legal/matters', [
            'title' => 'Stand 888 Conveyancing Transfer',
            'practice_area' => 'conveyancing',
            'client_name' => 'Harare Estates Ltd',
            'hourly_rate' => 250,
            'is_confidential' => true,
        ])->assertCreated()->json('matter');

        // Deposit $10,000 into LSZ Trust
        $this->postJson('/legal/trust-transactions', [
            'matter_id' => $matter['id'],
            'transaction_type' => 'deposit',
            'transaction_date' => now()->toDateString(),
            'payee_or_payer' => 'Harare Estates Ltd',
            'description' => 'Conveyancing purchase escrow',
            'amount' => 10000.00,
        ])->assertCreated();

        // Multi-user firm -> outgoing disbursement automatically queues for 2nd signatory approval!
        $pending = $this->postJson('/legal/trust-transactions', [
            'matter_id' => $matter['id'],
            'transaction_type' => 'disbursement',
            'transaction_date' => now()->toDateString(),
            'payee_or_payer' => 'ZIMRA Capital Gains Tax',
            'description' => 'CGT Clearance Payment',
            'amount' => 2500.00,
        ])->assertCreated()->json('transaction');
        $this->assertSame('pending_approval', $pending['approval_status']);

        // Maker (partner1) CANNOT approve their own trust payout (422)
        $this->postJson("/legal/trust-transactions/{$pending['id']}/approve")->assertStatus(422);

        // Second signatory (partner2) approves -> posts to GL & balance drops to $7,500
        $this->actingAs($partner2);
        $approved = $this->postJson("/legal/trust-transactions/{$pending['id']}/approve")->assertOk()->json('transaction');
        $this->assertSame('approved', $approved['approval_status']);
        $this->assertEquals(7500.00, (float) $approved['running_balance']);

        // Monthly 3-Way Trust Reconciliation (Bank $7,500 = GL 1090 $7,500 = Client Sub-Ledger $7,500)
        $recon = $this->postJson('/legal/trust-reconciliations', [
            'reconciliation_month' => now()->format('Y-m'),
            'statement_date' => now()->toDateString(),
            'bank_statement_balance' => 7500.00,
            'deposits_in_transit' => 0,
            'unpresented_payments' => 0,
        ])->assertCreated()->json('reconciliation');
        $this->assertTrue($recon['is_balanced']);
        $this->assertSame('certified', $recon['status']);

        // LSZ Conveyancing Tariff Calculator (S.I. 104 of 2024) on $100,000 property
        // 4% on $50k ($2,000) + 3% on $50k ($1,500) = $3,500 fee + 15.5% VAT ($542.50)
        $tariff = $this->postJson('/legal/tariff-calculate', [
            'tariff_type' => 'conveyancing_transfer',
            'property_value' => 100000,
        ])->assertOk()->json();
        $this->assertEquals(3500.00, (float) $tariff['professional_fee']);
        $this->assertEquals(542.50, (float) $tariff['vat_amount']);

        // By-Law 70E Client Statement Delivery Log
        $this->postJson("/legal/matters/{$matter['id']}/statement-delivered")->assertOk();

        // One-Click Printable LSZ Section 81 / By-Law 71C Audit Pack
        $this->get('/legal/audit-pack')
            ->assertOk()
            ->assertSee('LAW SOCIETY OF ZIMBABWE (LSZ) — TRUST AUDIT PACK')
            ->assertSee('7,500.00');
    }
}
