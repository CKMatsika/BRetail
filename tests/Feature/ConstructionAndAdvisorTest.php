<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectCost;
use App\Models\StatutoryProfile;
use App\Models\TenantModule;
use App\Models\Warehouse;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConstructionAndAdvisorTest extends TestCase
{
    use RefreshDatabase;

    private function onboardConstructionTenant()
    {
        $this->withoutVite();
        $user = app(Onboarding::class)->register([
            'name' => 'Site Director',
            'email' => 'build@example.test',
            'password' => 'SecurePassword123',
            'company_name' => 'Betterlink Civil & Construction',
            'industry' => 'construction',
            'base_currency' => 'USD',
            'branch_name' => 'Harare Yard',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Central Yard Store',
        ]);
        app(TenantContext::class)->id = $user->tenant_id;
        DB::table('tenant_subscriptions')->where('tenant_id', $user->tenant_id)->update(['status' => 'active']);

        return $user;
    }

    public function test_construction_onboarding_auto_enables_recommended_modules_and_statutory_sector(): void
    {
        $user = $this->onboardConstructionTenant();

        $enabledKeys = TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $user->tenant_id)
            ->where('enabled', true)
            ->pluck('key')
            ->all();

        $this->assertContains('construction_qs', $enabledKeys);
        $this->assertContains('construction_site', $enabledKeys);
        $this->assertContains('construction_pm', $enabledKeys);
        $this->assertContains('statutories', $enabledKeys);
        $this->assertNotContains('pos', $enabledKeys);

        $profile = StatutoryProfile::withoutGlobalScopes()->where('tenant_id', $user->tenant_id)->first();
        $this->assertNotNull($profile);
        $this->assertSame('construction', $profile->sector);
        $this->assertEquals(3.00, (float) $profile->wcif_rate);
    }

    public function test_full_construction_qs_site_reconciliation_and_pm_lifecycle(): void
    {
        $user = $this->onboardConstructionTenant();
        $this->actingAs($user);

        $project = Project::create([
            'tenant_id' => $user->tenant_id,
            'code' => 'PRJ-001',
            'name' => 'Borrowdale 20-House Cluster',
            'budget_revenue' => 500000,
            'budget_cost' => 420000,
            'status' => 'in_progress',
        ]);

        // Verify all 3 Construction module pages render cleanly
        $this->get('/construction_qs')->assertOk();
        $this->get('/construction_site')->assertOk();
        $this->get('/construction_pm')->assertOk();

        // 1. Unit, Survey, BOQ & IPC
        $unit = $this->postJson('/construction/units', [
            'project_id' => $project->id,
            'code' => 'HSE-14',
            'name' => 'House 14',
            'unit_type' => 'house',
        ])->assertCreated()->json('unit');

        $this->postJson('/construction/surveys', [
            'project_id' => $project->id,
            'unit_id' => $unit['id'],
            'title' => 'Setting Out Survey House 14',
            'survey_type' => 'setting_out',
            'survey_date' => '2026-12-01',
        ])->assertCreated();

        $boq = $this->postJson('/construction/boq-items', [
            'project_id' => $project->id,
            'unit_id' => $unit['id'],
            'boq_type' => 'approved',
            'item_code' => 'B1.01',
            'description' => 'PPC Cement 50kg Bags',
            'unit_of_measure' => 'bags',
            'budget_qty' => 100,
            'unit_rate' => 12.00,
        ])->assertCreated()->json('boq_item');

        // IPC measuring 50 bags @ $12 = $600 gross; 5% retention ($30) => $570 net; 15.5% VAT ($88.35) => $658.35 payable
        $ipc = $this->postJson('/construction/ipcs', [
            'project_id' => $project->id,
            'valuation_date' => '2026-12-15',
            'retention_percent' => 5,
            'vat_rate' => 15.5,
            'line_measurements' => [
                ['boq_item_id' => $boq['id'], 'cumulative_qty' => 50],
            ],
        ])->assertCreated()->json('ipc');

        $this->assertEquals(600.00, (float) $ipc['gross_valuation']);
        $this->assertEquals(30.00, (float) $ipc['retention_amount']);
        $this->assertEquals(658.35, (float) $ipc['net_payable']);

        $this->get("/construction/ipcs/{$ipc['id']}/certificate")
            ->assertOk()
            ->assertSee('INTERIM PAYMENT CERTIFICATE')
            ->assertSee('658.35');

        // 2. Site Store & Material Issue exceeding BOQ budget (120 bags vs 100 budgeted -> OVERRUN!)
        $wh = Warehouse::withoutGlobalScopes()->where('tenant_id', $user->tenant_id)->firstOrFail();
        $this->patchJson("/construction/warehouses/{$wh->id}/tag", [
            'warehouse_type' => 'site_store',
            'project_id' => $project->id,
        ])->assertOk();

        $this->postJson('/construction/site-issues', [
            'project_id' => $project->id,
            'unit_id' => $unit['id'],
            'boq_item_id' => $boq['id'],
            'site_warehouse_id' => $wh->id,
            'movement_type' => 'site_to_unit',
            'item_description' => 'PPC Cement 50kg Bags',
            'unit_of_measure' => 'bags',
            'quantity' => 120,
            'unit_cost' => 11.50,
            'issue_date' => '2026-12-14',
            'received_by_name' => 'Foreman Sibanda',
        ])->assertCreated();

        $siteDash = $this->getJson("/construction/site/data?project_id={$project->id}")->assertOk()->json();
        $this->assertSame(1, $siteDash['overrun_count']);
        $this->assertSame('overrun', $siteDash['reconciliation'][0]['flag']);
        $this->assertEquals(-20.0, (float) $siteDash['reconciliation'][0]['variance_qty']);
        $this->assertTrue(ProjectCost::withoutGlobalScopes()->where('project_id', $project->id)->where('category', 'materials')->exists());

        // 3. PM: Overdue Gantt Task (triggers Delay Prompt), Risk, QA/QC, SHEQ/HIRA & Handover
        $this->postJson('/construction/gantt-tasks', [
            'project_id' => $project->id,
            'unit_id' => $unit['id'],
            'wbs_code' => '1.1',
            'title' => 'Foundation Concrete Pour',
            'phase' => 'Substructure',
            'planned_start' => '2026-11-01',
            'planned_end' => '2026-11-20',
            'progress_percent' => 60,
            'is_critical' => true,
        ])->assertCreated();

        $this->postJson('/construction/risks', [
            'project_id' => $project->id,
            'title' => 'Heavy rains delaying excavation',
            'category' => 'weather',
            'likelihood' => 4,
            'impact' => 4,
            'cost_exposure' => 5000,
        ])->assertCreated();

        $this->postJson('/construction/qaqc', [
            'project_id' => $project->id,
            'unit_id' => $unit['id'],
            'stage_name' => '28-Day Concrete Cube Test',
            'inspection_date' => '2026-12-15',
            'inspector_name' => 'Eng. Moyo',
            'result' => 'pass',
        ])->assertCreated();

        $this->postJson('/construction/sheq', [
            'project_id' => $project->id,
            'record_type' => 'hira_meeting',
            'title' => 'Trench Excavation HIRA',
            'record_date' => '2026-12-15',
            'conducted_by' => 'SHEQ Officer',
            'attendees_count' => 18,
            'hazards_identified' => 'Trench collapse',
            'control_measures' => 'Shoring & barricading',
        ])->assertCreated();

        $handover = $this->postJson('/construction/handovers', [
            'project_id' => $project->id,
            'unit_id' => $unit['id'],
            'handover_type' => 'practical_completion',
            'handover_date' => '2026-12-15',
            'dlp_months' => 12,
            'retention_release_amount' => 15000,
            'snag_items' => [['description' => 'Touch-up kitchen paint', 'status' => 'open']],
        ])->assertCreated()->json('handover');

        $pmDash = $this->getJson("/construction/pm/data?project_id={$project->id}")->assertOk()->json();
        $this->assertCount(1, $pmDash['delay_prompts']);
        $this->assertTrue($pmDash['gantt_tasks'][0]['is_delayed']);
        $this->assertSame(16, $pmDash['risks'][0]['score']);
        $this->assertCount(1, $pmDash['qaqc_certificates']);
        $this->assertCount(1, $pmDash['sheq_records']);

        $this->get("/construction/handovers/{$handover['id']}/certificate")
            ->assertOk()
            ->assertSee('PRACTICAL COMPLETION CERTIFICATE')
            ->assertSee('Touch-up kitchen paint');
    }
}
