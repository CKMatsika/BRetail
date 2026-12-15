<?php

namespace Tests\Feature;

use App\Models\ChartAccount;
use App\Models\Project;
use App\Models\Role;
use App\Models\StrategicKpi;
use App\Models\StrategicPlan;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StrategyModuleTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Board Chair',
            'email' => 'chair@betterlink.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Industries',
            'industry' => 'general',
            'base_currency' => 'USD',
            'branch_name' => 'Head Office',
            'branch_code' => 'HQ',
            'warehouse_name' => 'Main Store',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        TenantModule::updateOrCreate(
            ['tenant_id' => $owner->tenant_id, 'key' => 'strategy'],
            ['enabled' => true, 'settings' => ['preferred' => false]]
        );

        return $owner->fresh();
    }

    public function test_strategy_lifecycle_live_erp_reconciliation_and_board_target_lock(): void
    {
        $owner = $this->createOwner();

        // Enable live accounting and seed a posted live GL revenue journal + completed project
        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);
        DB::table('accounting_settings')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['live_enabled' => true]);

        $revAccount = ChartAccount::where('tenant_id', $owner->tenant_id)
            ->whereIn('type', ['revenue', 'income'])
            ->firstOrFail();
        $cashAccount = ChartAccount::where('tenant_id', $owner->tenant_id)
            ->where('is_cash', true)
            ->firstOrFail();

        $branchId = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
        $ledger = app(\App\Services\AccountingLedger::class);
        $ledger->system($owner, [
            'book' => 'live',
            'branch_id' => (int) $branchId,
            'date' => '2026-06-15',
            'source_type' => 'strategy_test',
            'source_id' => 'strat-rev-1',
            'reference' => 'STRAT-001',
            'description' => 'Strategic Revenue Posting',
            'cashflow' => 'operating',
            'lines' => [
                ['account_id' => $cashAccount->id, 'debit' => '85000.00', 'credit' => '0.00'],
                ['account_id' => $revAccount->id, 'debit' => '0.00', 'credit' => '85000.00'],
            ],
        ]);

        Project::create([
            'tenant_id' => $owner->tenant_id,
            'code' => 'PRJ-01',
            'name' => 'Harare Warehouse Fitout',
            'status' => 'completed',
            'budget_revenue' => 50000,
            'budget_cost' => 30000,
            'currency' => 'USD',
        ]);

        // 1. Page renders
        $this->actingAs($owner)->get('/strategy')->assertOk();

        // 2. Create Strategic Plan
        $planRes = $this->actingAs($owner)->postJson('/strategy/plans', [
            'title' => 'FY2026 Growth & Resilience Plan',
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
            'review_cadence' => 'quarterly',
            'vision' => 'Lead Zimbabwe enterprise software.',
            'mission' => 'Deliver unified operational control.',
        ])->assertCreated();

        $planId = $planRes->json('plan.id');

        // 3. Add Pillars
        $finPillar = $this->actingAs($owner)->postJson('/strategy/pillars', [
            'plan_id' => $planId,
            'name' => 'Financial Growth',
            'perspective' => 'financial',
            'weight_percent' => 60,
            'owner_name' => 'CFO',
        ])->assertCreated()->json('pillar.id');

        $opsPillar = $this->actingAs($owner)->postJson('/strategy/pillars', [
            'plan_id' => $planId,
            'name' => 'Operational Delivery',
            'perspective' => 'internal_operations',
            'weight_percent' => 40,
            'owner_name' => 'COO',
        ])->assertCreated()->json('pillar.id');

        // 4. Add Live ERP KPI (GL Revenue) + Completed Projects KPI + Manual KPI
        $revKpiId = $this->actingAs($owner)->postJson('/strategy/kpis', [
            'plan_id' => $planId,
            'pillar_id' => $finPillar,
            'department' => 'finance',
            'title' => 'Annual Posted GL Revenue',
            'unit' => 'USD',
            'metric_source' => 'gl_revenue',
            'target_value' => 100000,
            'weight_percent' => 100,
        ])->assertCreated()->json('kpi.id');

        $projKpiId = $this->actingAs($owner)->postJson('/strategy/kpis', [
            'plan_id' => $planId,
            'pillar_id' => $opsPillar,
            'department' => 'projects',
            'title' => 'Completed Client Projects',
            'unit' => 'count',
            'metric_source' => 'projects_completed',
            'target_value' => 2,
            'weight_percent' => 50,
        ])->assertCreated()->json('kpi.id');

        $manualKpiId = $this->actingAs($owner)->postJson('/strategy/kpis', [
            'plan_id' => $planId,
            'pillar_id' => $opsPillar,
            'department' => 'hr',
            'title' => 'Staff Retention Rate',
            'unit' => '%',
            'metric_source' => 'manual',
            'target_value' => 95,
            'current_value' => 90,
            'weight_percent' => 50,
        ])->assertCreated()->json('kpi.id');

        // Verify live ERP auto-reconciliation
        $dash = $this->actingAs($owner)->getJson("/strategy/data?plan_id={$planId}")->assertOk()->json();
        $kpisById = collect($dash['kpis'])->keyBy('id');

        $this->assertEquals(85000.0, $kpisById[$revKpiId]['effective_current_value']);
        $this->assertEquals(85.0, $kpisById[$revKpiId]['achievement_percent']);
        $this->assertEquals('on_track', $kpisById[$revKpiId]['rag_status']);
        $this->assertEquals(1.0, $kpisById[$projKpiId]['effective_current_value']);
        $this->assertEquals(50.0, $kpisById[$projKpiId]['achievement_percent']);
        $this->assertEquals('at_risk', $kpisById[$projKpiId]['rag_status']);

        // 5. Board Approve & Lock the Strategic Plan
        $this->actingAs($owner)->postJson("/strategy/plans/{$planId}/approve", [
            'status' => 'board_approved',
        ])->assertOk();

        $this->assertEquals('board_approved', StrategicPlan::withoutGlobalScopes()->find($planId)->status);

        // 6. General Manager (has strategy.manage & strategy.checkin, NO strategy.approve) is BLOCKED from altering locked KPI target
        app(TenantContext::class)->id = $owner->tenant_id;
        $gmRole = Role::where('tenant_id', $owner->tenant_id)->where('name', 'General Manager')->firstOrFail();
        $gm = new User([
            'name' => 'Operations GM',
            'email' => 'gm@betterlink.co.zw',
            'password' => 'Password123!',
            'active' => true,
        ]);
        $gm->tenant_id = $owner->tenant_id;
        $gm->role_id = $gmRole->id;
        $gm->save();

        // GM cannot alter approved target
        $this->actingAs($gm)->patchJson("/strategy/kpis/{$revKpiId}", [
            'plan_id' => $planId,
            'pillar_id' => $finPillar,
            'department' => 'finance',
            'title' => 'Annual Posted GL Revenue',
            'target_value' => 50000, // attempting to lower target mid-year!
            'weight_percent' => 100,
        ])->assertStatus(422);

        // GM cannot call Board approve endpoint
        $this->actingAs($gm)->postJson("/strategy/plans/{$planId}/approve", [
            'status' => 'draft',
        ])->assertStatus(403);

        // 7. GM CAN submit a periodic departmental check-in on manual KPI
        $this->actingAs($gm)->postJson('/strategy/checkins', [
            'kpi_id' => $manualKpiId,
            'period_label' => '2026-Q3',
            'reported_value' => 92,
            'variance_commentary' => 'Two resignations in Q3 offset by internal promotions.',
            'corrective_action' => 'Complete Q4 salary benchmark review.',
            'action_due_date' => '2026-11-15',
        ])->assertCreated();

        $this->assertEquals(92.0, (float) StrategicKpi::withoutGlobalScopes()->find($manualKpiId)->current_value);

        // 8. Printable Board Scorecard renders cleanly
        $this->actingAs($owner)->get("/strategy/plans/{$planId}/board-scorecard")
            ->assertOk()
            ->assertSee('FY2026 Growth &amp; Resilience Plan', false)
            ->assertSee('Annual Posted GL Revenue');

        // 9. Mistral AI Executive Strategy Brief (mocked HTTP)
        config(['services.mistral.key' => 'test-key']);
        Http::fake([
            'https://api.mistral.ai/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'executive_summary' => 'Execution is strong at 80%+ led by GL revenue.',
                            'top_wins' => ['GL revenue at 85% of annual target by mid-year.'],
                            'critical_variances' => ['Project completion is at 50% (1 of 2).'],
                            'departmental_interventions' => ['Expedite second project handover.'],
                            'board_recommendations' => ['Keep targets locked for Q4.'],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $brief = $this->actingAs($owner)->postJson("/strategy/plans/{$planId}/ai-brief")
            ->assertOk()
            ->json();

        $this->assertEquals('mistral', $brief['source']);
        $this->assertStringContainsString('Execution is strong', $brief['executive_summary']);
    }
}
