<?php

namespace Tests\Feature;

use App\Models\PosCustomer;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommandCenterTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Executive Director',
            'email' => 'ceo@betterlink.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Command Corp',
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

        foreach (['accounting', 'sales', 'purchasing', 'statutories'] as $k) {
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

    public function test_global_command_search_and_live_action_reminders(): void
    {
        $owner = $this->createOwner();

        PosCustomer::create([
            'tenant_id' => $owner->tenant_id,
            'name' => 'ZimPlats Mining Group',
            'phone' => '+263779001122',
            'email' => 'accounts@zimplats.co.zw',
        ]);

        // 1. Global search finds the customer
        $search = $this->actingAs($owner)->getJson('/command-center/search?q=ZimPlats')
            ->assertOk();
        $this->assertCount(1, $search->json('results'));
        $this->assertSame('ZimPlats Mining Group', $search->json('results.0.title'));

        // 2. Live reminders endpoint returns structured reminders + executive finance KPIs
        $rem = $this->actingAs($owner)->getJson('/command-center/reminders')
            ->assertOk()
            ->assertJsonStructure([
                'reminders',
                'finance_kpis' => ['total_cash_usd', 'net_profit_ytd_usd', 'ar_owed_usd', 'ap_owed_usd'],
            ]);

        $this->assertIsArray($rem->json('reminders'));
    }
}
