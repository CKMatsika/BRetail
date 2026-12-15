<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ConstructionBoqItem;
use App\Models\ConstructionQaqcCertificate;
use App\Models\ConstructionSiteIssue;
use App\Models\ConstructionUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Project;
use App\Models\ProjectCost;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Manufacturing;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManufacturingConstructionBridgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_window_manufacturing_reconciles_to_boq_site_store_job_costing_and_qaqc(): void
    {
        $this->withoutVite();
        $user = app(Onboarding::class)->register([
            'name' => 'Factory & Site Manager',
            'email' => 'windows@example.test',
            'password' => 'SecurePassword123',
            'company_name' => 'Betterlink Aluminium & Construction',
            'industry' => 'construction',
            'base_currency' => 'USD',
            'branch_name' => 'Harare Factory',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Main Factory Store',
        ]);
        app(TenantContext::class)->id = $user->tenant_id;
        DB::table('tenant_subscriptions')->where('tenant_id', $user->tenant_id)->update(['status' => 'active']);

        $branch = Branch::firstOrFail();
        $factoryStore = Warehouse::firstOrFail();

        $project = Project::create([
            'tenant_id' => $user->tenant_id,
            'code' => 'PRJ-WIN-01',
            'name' => 'Mount Pleasant Townhouses',
            'budget_revenue' => 250000,
            'budget_cost' => 180000,
            'status' => 'in_progress',
        ]);

        $siteStore = Warehouse::create([
            'branch_id' => $branch->id,
            'name' => 'Mount Pleasant Site Store',
            'warehouse_type' => 'site_store',
            'project_id' => $project->id,
        ]);

        $unit = ConstructionUnit::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $project->id,
            'code' => 'HSE-14',
            'name' => 'House 14',
            'unit_type' => 'house',
        ]);

        $boq = ConstructionBoqItem::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $project->id,
            'unit_id' => $unit->id,
            'boq_type' => 'approved',
            'item_code' => 'W1.01',
            'description' => 'Aluminium Sliding Window 1500x1200 Bronze',
            'unit_of_measure' => 'units',
            'budget_qty' => 8,
            'unit_rate' => 150.00,
            'budget_amount' => 1200.00,
        ]);

        // Create raw material (Aluminium Profile) & finished window stock items
        $aluProd = Product::create(['name' => 'Aluminium Profile 6m', 'item_type' => 'stock', 'active' => true, 'attributes' => []]);
        $aluVar = ProductVariant::create(['product_id' => $aluProd->id, 'name' => 'Bronze', 'sku' => 'ALU-6M', 'cost_price' => 20.00, 'active' => true, 'attributes' => []]);

        $winProd = Product::create(['name' => 'Aluminium Sliding Window', 'item_type' => 'stock', 'active' => true, 'attributes' => []]);
        $winVar = ProductVariant::create(['product_id' => $winProd->id, 'name' => '1500x1200 Bronze', 'sku' => 'WIN-1512', 'cost_price' => 0, 'active' => true, 'attributes' => []]);

        // Seed 50 lengths of Aluminium Profile @ $20 in Factory Store
        StockBalance::create([
            'warehouse_id' => $factoryStore->id,
            'variant_id' => $aluVar->id,
            'quantity' => '50.000',
            'value' => '1000.0000',
            'average_cost' => '20.0000',
        ]);

        $mfg = app(Manufacturing::class);

        // Recipe: 1 Window needs 2 lengths of Aluminium + 10% offcut wastage = 2.2 lengths per window
        $recipe = $mfg->saveRecipe($user, [
            'name' => 'Sliding Window 1500x1200',
            'output_variant_id' => $winVar->id,
            'batch_quantity' => 1,
            'active' => true,
            'lines' => [
                ['variant_id' => $aluVar->id, 'quantity' => 2, 'wastage_percent' => 10],
            ],
        ]);

        // Order 8 Windows for House 14 BOQ -> 8 * 2.2 = 17.6 lengths @ $20 = $352 material + $160 labour + $80 overhead = $592 total ($74/window)
        $order = $mfg->createOrder($user, [
            'recipe_id' => $recipe->id,
            'warehouse_id' => $factoryStore->id,
            'destination_warehouse_id' => $siteStore->id,
            'project_id' => $project->id,
            'unit_id' => $unit->id,
            'boq_item_id' => $boq->id,
            'quantity' => 8,
            'labor_cost' => 160.00,
            'overhead_cost' => 80.00,
            'specifications' => '1500x1200 Bronze Powder-Coated',
            'auto_issue_to_site' => true,
            'auto_create_qaqc' => true,
        ]);

        $mfg->complete($user, $order);
        $order->refresh();

        $this->assertSame('completed', $order->status);
        $this->assertEquals(352.00, round((float) $order->material_cost, 2));
        $this->assertEquals(592.00, round((float) $order->total_cost, 2));

        // 1. Raw materials deducted from Factory Store (50 - 17.6 = 32.4)
        $aluBal = StockBalance::where('warehouse_id', $factoryStore->id)->where('variant_id', $aluVar->id)->firstOrFail();
        $this->assertEquals(32.4, round((float) $aluBal->quantity, 2));

        // 2. Finished windows received into Site Store (8 units @ $74.00 landed unit cost)
        $siteWinBal = StockBalance::where('warehouse_id', $siteStore->id)->where('variant_id', $winVar->id)->firstOrFail();
        $this->assertEquals(8.0, (float) $siteWinBal->quantity);
        $this->assertEquals(74.00, round((float) $siteWinBal->average_cost, 2));

        // 3. Auto-created ConstructionSiteIssue linked to House 14 & BOQ line
        $issue = ConstructionSiteIssue::where('boq_item_id', $boq->id)->first();
        $this->assertNotNull($issue);
        $this->assertEquals(8.0, (float) $issue->quantity);
        $this->assertEquals(592.00, (float) $issue->total_cost);

        // 4. Auto-posted to Project Job Costing P&L
        $cost = ProjectCost::where('project_id', $project->id)->where('reference', $order->reference)->first();
        $this->assertNotNull($cost);
        $this->assertEquals(592.00, (float) $cost->amount);

        // 5. Auto-generated Factory QA/QC Certificate
        $qaqc = ConstructionQaqcCertificate::where('project_id', $project->id)->first();
        $this->assertNotNull($qaqc);
        $this->assertStringContainsString('Factory QA/QC', $qaqc->stage_name);
    }
}
