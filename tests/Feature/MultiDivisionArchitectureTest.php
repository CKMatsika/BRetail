<?php

namespace Tests\Feature;

use App\Models\Branch;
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

class MultiDivisionArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private function createGroupOwner(): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Group Managing Director',
            'email' => 'gmd@betterlink.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Industries Group Pvt Ltd',
            'industry' => 'construction',
            'base_currency' => 'USD',
            'branch_name' => 'Harare Civil Office',
            'branch_code' => 'HRE-CIV',
            'warehouse_name' => 'Civil Yard',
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

    public function test_divisions_branch_assignment_standalone_divisional_pnl_and_group_consolidation(): void
    {
        $owner = $this->createGroupOwner();
        $branch1 = Branch::where('tenant_id', $owner->tenant_id)->firstOrFail();
        $branch2 = Branch::create([
            'tenant_id' => $owner->tenant_id,
            'name' => 'Msasa Fleet Depot',
            'code' => 'MSA-LOG',
            'active' => true,
        ]);

        // 1. Create 2 Operating Divisions: Construction & Logistics
        $div1 = $this->actingAs($owner)->postJson('/divisions', [
            'name' => 'Construction & Civil Division',
            'code' => 'CON',
            'head_name' => 'Eng. Tatenda Moyo',
            'invoice_prefix' => 'CON-INV',
        ])->assertStatus(201)->json('division');

        $div2 = $this->actingAs($owner)->postJson('/divisions', [
            'name' => 'Logistics & Fleet Division',
            'code' => 'LOG',
            'head_name' => 'Farai Ndlovu',
            'invoice_prefix' => 'LOG-INV',
        ])->assertStatus(201)->json('division');

        // 2. Assign Branch 1 -> Construction, Branch 2 -> Logistics
        $this->actingAs($owner)->postJson("/divisions/branches/{$branch1->id}/assign", ['division_id' => $div1['id']])->assertOk();
        $this->actingAs($owner)->postJson("/divisions/branches/{$branch2->id}/assign", ['division_id' => $div2['id']])->assertOk();

        // 3. Post live Revenue & Expense journals into each Division's branch
        app(TenantContext::class)->id = $owner->tenant_id;
        $periodId = (int) DB::table('accounting_periods')->where('tenant_id', $owner->tenant_id)->value('id');
        $cash = ChartAccount::where('tenant_id', $owner->tenant_id)->where('is_cash', true)->firstOrFail();
        $rev = ChartAccount::where('tenant_id', $owner->tenant_id)->where('type', 'income')->firstOrFail();
        $exp = ChartAccount::where('tenant_id', $owner->tenant_id)->where('type', 'expense')->firstOrFail();

        // Construction: $10,000 rev, $4,000 exp -> $6,000 net profit
        $b1 = JournalBatch::create([
            'tenant_id' => $owner->tenant_id, 'branch_id' => $branch1->id, 'period_id' => $periodId, 'actor_id' => $owner->id,
            'sequence' => 101, 'book' => 'live', 'currency' => 'USD', 'number' => 'JRN-CON-1', 'date' => date('Y').'-06-15',
            'status' => 'posted', 'source_type' => 'manual', 'source_id' => 'con-1', 'payload_hash' => hash('sha256', 'con-1'),
            'reference' => 'IPC-01', 'description' => 'Construction IPC Revenue & Cost', 'cashflow' => 'operating',
            'created_at' => now(), 'posted_at' => now(),
        ]);
        JournalLine::create(['tenant_id' => $owner->tenant_id, 'batch_id' => $b1->id, 'account_id' => $cash->id, 'debit' => 6000, 'credit' => 0]);
        JournalLine::create(['tenant_id' => $owner->tenant_id, 'batch_id' => $b1->id, 'account_id' => $exp->id, 'debit' => 4000, 'credit' => 0]);
        JournalLine::create(['tenant_id' => $owner->tenant_id, 'batch_id' => $b1->id, 'account_id' => $rev->id, 'debit' => 0, 'credit' => 10000]);

        // Logistics: $5,000 rev, $1,000 exp -> $4,000 net profit
        $b2 = JournalBatch::create([
            'tenant_id' => $owner->tenant_id, 'branch_id' => $branch2->id, 'period_id' => $periodId, 'actor_id' => $owner->id,
            'sequence' => 102, 'book' => 'live', 'currency' => 'USD', 'number' => 'JRN-LOG-1', 'date' => date('Y').'-06-16',
            'status' => 'posted', 'source_type' => 'manual', 'source_id' => 'log-1', 'payload_hash' => hash('sha256', 'log-1'),
            'reference' => 'LD-01', 'description' => 'Logistics Freight Revenue & Cost', 'cashflow' => 'operating',
            'created_at' => now(), 'posted_at' => now(),
        ]);
        JournalLine::create(['tenant_id' => $owner->tenant_id, 'batch_id' => $b2->id, 'account_id' => $cash->id, 'debit' => 4000, 'credit' => 0]);
        JournalLine::create(['tenant_id' => $owner->tenant_id, 'batch_id' => $b2->id, 'account_id' => $exp->id, 'debit' => 1000, 'credit' => 0]);
        JournalLine::create(['tenant_id' => $owner->tenant_id, 'batch_id' => $b2->id, 'account_id' => $rev->id, 'debit' => 0, 'credit' => 5000]);

        // 4. Verify Side-by-Side Divisional Consolidation ($15,000 rev, $5,000 exp, $10,000 net profit)
        $cons = $this->actingAs($owner)->getJson('/accounting/intelligence/divisions')->assertOk();
        $this->assertEquals(15000.0, (float) $cons->json('consolidated.revenue_usd'));
        $this->assertEquals(5000.0, (float) $cons->json('consolidated.expense_usd'));
        $this->assertEquals(10000.0, (float) $cons->json('consolidated.net_profit_usd'));

        // 5. Verify Standalone Divisional Overview Filter (Logistics Division ONLY = $5,000 rev / $4,000 profit)
        $logOv = $this->actingAs($owner)->getJson("/accounting/intelligence/overview?division_id={$div2['id']}")->assertOk();
        $this->assertEquals(5000.0, (float) $logOv->json('kpis.income_ytd_usd'));
        $this->assertEquals(4000.0, (float) $logOv->json('kpis.net_profit_ytd_usd'));
    }
}
