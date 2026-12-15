<?php

namespace Tests\Feature;

use App\Models\ManagedDocument;
use App\Models\TenantModule;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CorporateGovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_corporate_governance_cobe_clm_board_briefs_and_document_hub_link(): void
    {
        $this->withoutVite();
        $user = app(Onboarding::class)->register([
            'name' => 'Company Secretary',
            'email' => 'cosec@betterlink.test',
            'password' => 'SecurePassword123',
            'company_name' => 'Betterlink Industries Private Limited',
            'industry' => 'ict_services',
            'base_currency' => 'USD',
            'branch_name' => 'Harare HQ',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Main Store',
        ]);
        app(TenantContext::class)->id = $user->tenant_id;
        DB::table('tenant_subscriptions')->where('tenant_id', $user->tenant_id)->update(['status' => 'active']);
        TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $user->tenant_id)
            ->where('key', 'corporate_governance')
            ->update(['enabled' => true]);

        // Seed a DocumentHub record to verify zero-duplication linking
        $doc = ManagedDocument::create([
            'tenant_id' => $user->tenant_id,
            'uploaded_by' => $user->id,
            'title' => 'Signed HQ Lease Agreement 2026',
            'original_filename' => 'hq-lease-2026.pdf',
            'storage_path' => 'documents/hq-lease-2026.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'detected_type' => 'general',
            'status' => 'processed',
        ]);

        $this->actingAs($user);
        $this->get('/corporate_governance')->assertOk();

        // 1. Contract linked to DocumentHub & expiring inside notice window (30d < 60d notice)
        $contract = $this->postJson('/governance/contracts', [
            'title' => 'HQ Office Lease',
            'counterparty' => 'Old Mutual Properties',
            'contract_type' => 'lease',
            'contract_value' => 48000,
            'start_date' => now()->subMonths(11)->toDateString(),
            'expiry_date' => now()->addDays(30)->toDateString(),
            'notice_days' => 60,
            'approval_stage' => 'signed',
            'managed_document_id' => $doc->id,
        ])->assertCreated()->json('contract');

        // 2. Board Meeting & Resolutions
        $this->postJson('/governance/meetings', [
            'meeting_type' => 'board',
            'title' => 'Q4 Board of Directors Meeting',
            'meeting_date' => now()->toDateString(),
            'chairperson' => 'Board Chair',
            'resolutions' => [['title' => 'Approve FY2027 Expansion Budget', 'status' => 'passed']],
            'managed_document_id' => $doc->id,
        ])->assertCreated();

        // 3. COBE Act Directors & Beneficial Owners
        $this->postJson('/governance/registers', [
            'register_type' => 'director',
            'full_name' => 'Clemence Matsika',
            'id_or_reg_number' => '63-123456-A-00',
            'role_or_class' => 'Managing Director',
            'shareholding_percent' => 60,
            'appointed_on' => '2020-01-15',
            'managed_document_id' => $doc->id,
        ])->assertCreated();

        // 4. External Counsel Brief (Over Budget + CFO Provision)
        $this->postJson('/governance/briefs', [
            'law_firm_name' => 'Harare Commercial Law Chambers',
            'matter_title' => 'Trademark Opposition',
            'category' => 'litigation',
            'fee_budget' => 5000,
            'actual_billed' => 6200,
            'contingent_liability_provision' => 15000,
            'risk_rating' => 'medium',
        ])->assertCreated();

        $dash = $this->getJson('/governance/data')->assertOk()->json();
        $this->assertSame(1, $dash['summary']['contracts_expiring_soon']);
        $this->assertSame('renewal_window', $dash['contracts'][0]['renewal_alert']);
        $this->assertSame('Signed HQ Lease Agreement 2026', $dash['contracts'][0]['linked_document_title']);
        $this->assertSame(1, $dash['summary']['active_directors']);
        $this->assertTrue($dash['briefs'][0]['over_budget']);
        $this->assertEquals(15000.00, (float) $dash['summary']['contingent_provisions']);

        // Clean CRUD delete test
        $this->deleteJson("/governance/contracts/{$contract['id']}")->assertOk();
    }
}
