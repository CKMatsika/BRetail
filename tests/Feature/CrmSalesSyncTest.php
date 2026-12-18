<?php

namespace Tests\Feature;

use App\Models\CrmLead;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmSalesSyncTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Sales Director',
            'email' => 'sales@betterlink.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Commercial Pvt Ltd',
            'industry' => 'accounting_audit_firm',
            'base_currency' => 'USD',
            'branch_name' => 'Harare HQ',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Main Office',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['accounting', 'inventory', 'sales', 'crm'] as $k) {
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

    public function test_crm_convert_and_quote_weighted_pipeline_activity_log_and_ai_followup(): void
    {
        config(['services.mistral.key' => '']);
        $owner = $this->createOwner();

        // 1. Create a CRM Lead ($10,000)
        $createRes = $this->actingAs($owner)->postJson('/crm/leads', [
            'company_name' => 'Innscor Africa Ltd',
            'contact_name' => 'Tatenda Moyo',
            'email' => 'procurement@innscor.co.zw',
            'phone' => '+263771002003',
            'source' => 'linkedin',
            'expected_value' => 10000,
        ])->assertOk();
        $leadId = $createRes->json('lead.id');
        $this->assertEquals(1000.0, (float) $createRes->json('data.stats.weighted_pipeline')); // 10% of $10,000

        // 2. Log a WhatsApp / Call activity on the timeline
        $this->actingAs($owner)->postJson("/crm/leads/{$leadId}/activities", [
            'type' => 'whatsapp',
            'subject' => 'Sent company profile & demo video',
            'notes' => 'Requested formal quotation for 50 seats',
        ])->assertOk();

        // 3. 1-Click Convert & Quote -> creates Sales customer, moves stage to 'proposal' (65% = $6,500), returns deep-link!
        $convRes = $this->actingAs($owner)->postJson("/crm/leads/{$leadId}/convert-customer", [
            'for_quote' => true,
        ])->assertOk();

        $customerId = $convRes->json('customer_id');
        $this->assertNotNull($customerId);
        $this->assertSame("/sales?tab=quotes&customer_id={$customerId}", $convRes->json('quote_url'));
        $this->assertEquals(6500.0, (float) $convRes->json('data.stats.weighted_pipeline')); // 65% of $10,000

        app(TenantContext::class)->id = $owner->tenant_id;
        $this->assertSame('proposal', CrmLead::findOrFail($leadId)->stage);

        // 4. AI Follow-Up Coach drafts Email + WhatsApp message
        $this->actingAs($owner)->postJson("/crm/leads/{$leadId}/ai-followup")
            ->assertOk()
            ->assertJsonStructure(['next_best_action', 'email_subject', 'email_body', 'whatsapp_message']);
    }
}
