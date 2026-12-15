<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tag warehouses as Main Store or Site Store linked to a construction project
        if (Schema::hasTable('warehouses') && ! Schema::hasColumn('warehouses', 'warehouse_type')) {
            Schema::table('warehouses', function (Blueprint $t) {
                $t->string('warehouse_type', 24)->default('main_store')->after('name');
                $t->unsignedBigInteger('project_id')->nullable()->after('warehouse_type');
            });
        }

        // 1. Sites / Blocks / Houses / Stands within a Construction Project
        Schema::create('construction_units', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('project_id');
            $t->string('code', 40);
            $t->string('name', 160);
            $t->string('unit_type', 32)->default('house'); // house, block, stand, zone, road_section
            $t->string('status', 24)->default('in_progress'); // planned, in_progress, snagging, handed_over
            $t->string('handover_status', 24)->default('pending');
            $t->date('dlp_ends_on')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'project_id']);
        });

        // 2. Site Surveys & Drawings Register
        Schema::create('construction_surveys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('unit_id')->nullable();
            $t->string('survey_type', 40)->default('topographical'); // topographical, geotechnical, setting_out, quantity_survey, as_built
            $t->string('reference', 60)->nullable();
            $t->string('title', 180);
            $t->string('surveyor_name', 120)->nullable();
            $t->date('survey_date');
            $t->text('findings')->nullable();
            $t->string('status', 24)->default('completed');
            $t->timestamps();
            $t->index(['tenant_id', 'project_id']);
        });

        // 3. Master BOQ (Approved Contract, Provisional Sums, Variation Orders)
        Schema::create('construction_boq_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('unit_id')->nullable();
            $t->string('boq_type', 24)->default('approved'); // approved, provisional, variation
            $t->string('section_code', 40)->nullable();
            $t->string('item_code', 40)->nullable();
            $t->string('description', 255);
            $t->string('unit_of_measure', 24)->default('unit');
            $t->decimal('budget_qty', 18, 4)->default(0);
            $t->decimal('unit_rate', 18, 2)->default(0);
            $t->decimal('budget_amount', 18, 2)->default(0);
            $t->unsignedBigInteger('inventory_variant_id')->nullable();
            $t->string('status', 24)->default('approved'); // draft, approved, superseded
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'project_id', 'boq_type']);
        });

        // 4. Measured Work & Interim Payment Certificates (IPCs)
        Schema::create('construction_ipcs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('project_id');
            $t->string('certificate_number', 60);
            $t->date('valuation_date');
            $t->date('period_from')->nullable();
            $t->date('period_to')->nullable();
            $t->string('currency', 8)->default('USD');
            $t->string('status', 24)->default('draft'); // draft, certified, invoiced, paid
            $t->decimal('gross_valuation', 18, 2)->default(0);
            $t->decimal('previous_certified', 18, 2)->default(0);
            $t->decimal('this_period_gross', 18, 2)->default(0);
            $t->decimal('retention_percent', 6, 2)->default(5.00);
            $t->decimal('retention_amount', 18, 2)->default(0);
            $t->decimal('advance_recovery', 18, 2)->default(0);
            $t->decimal('net_before_vat', 18, 2)->default(0);
            $t->decimal('vat_rate', 6, 2)->default(15.50);
            $t->decimal('vat_amount', 18, 2)->default(0);
            $t->decimal('net_payable', 18, 2)->default(0);
            $t->json('line_measurements')->nullable();
            $t->string('certified_by', 120)->nullable();
            $t->string('client_rep', 120)->nullable();
            $t->unsignedBigInteger('trade_document_id')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'project_id']);
        });

        // 5. Material Movement & Site Store -> Unit/House/BOQ Allocations
        Schema::create('construction_site_issues', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('unit_id')->nullable();
            $t->unsignedBigInteger('boq_item_id')->nullable();
            $t->unsignedBigInteger('source_warehouse_id')->nullable(); // Main Store
            $t->unsignedBigInteger('site_warehouse_id')->nullable();   // Site Store
            $t->string('movement_type', 24)->default('site_to_unit');  // main_to_site, site_to_unit, return_to_store
            $t->unsignedBigInteger('product_variant_id')->nullable();
            $t->string('item_description', 200);
            $t->string('unit_of_measure', 24)->default('unit');
            $t->decimal('quantity', 18, 4)->default(0);
            $t->decimal('unit_cost', 18, 2)->default(0);
            $t->decimal('total_cost', 18, 2)->default(0);
            $t->date('issue_date');
            $t->string('issued_by_name', 120)->nullable();
            $t->string('received_by_name', 120)->nullable();
            $t->string('reference', 80)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'project_id', 'boq_item_id']);
        });

        // 6. Programme of Works (Gantt Chart) & Delay / EOT Tracking
        Schema::create('construction_gantt_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('unit_id')->nullable();
            $t->string('wbs_code', 32)->nullable();
            $t->string('title', 180);
            $t->string('phase', 60)->default('Superstructure');
            $t->date('planned_start');
            $t->date('planned_end');
            $t->date('actual_start')->nullable();
            $t->date('actual_end')->nullable();
            $t->unsignedTinyInteger('progress_percent')->default(0);
            $t->unsignedBigInteger('dependency_task_id')->nullable();
            $t->boolean('is_critical')->default(false);
            $t->string('assigned_to', 120)->nullable();
            $t->string('delay_reason', 255)->nullable();
            $t->unsignedSmallInteger('eot_days_claimed')->default(0);
            $t->string('status', 24)->default('not_started'); // not_started, in_progress, delayed, completed
            $t->timestamps();
            $t->index(['tenant_id', 'project_id']);
        });

        // 7. Project Risk Register
        Schema::create('construction_risks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('project_id');
            $t->string('title', 180);
            $t->string('category', 40)->default('schedule'); // schedule, cost, safety, technical, supply_chain, regulatory, weather
            $t->unsignedTinyInteger('likelihood')->default(3); // 1-5
            $t->unsignedTinyInteger('impact')->default(3);     // 1-5
            $t->unsignedTinyInteger('score')->default(9);
            $t->decimal('cost_exposure', 18, 2)->default(0);
            $t->unsignedSmallInteger('schedule_impact_days')->default(0);
            $t->text('mitigation_plan')->nullable();
            $t->string('owner_name', 120)->nullable();
            $t->string('status', 24)->default('open'); // open, mitigating, closed
            $t->timestamps();
            $t->index(['tenant_id', 'project_id']);
        });

        // 8. QA/QC Inspection & Test Certificates
        Schema::create('construction_qaqc_certificates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('unit_id')->nullable();
            $t->string('certificate_number', 60);
            $t->string('stage_name', 140); // e.g. Foundation Rebar, 28-Day Concrete Cube Test, Roofing Truss
            $t->string('inspection_type', 40)->default('stage_inspection'); // stage_inspection, material_test, commissioning, structural
            $t->date('inspection_date');
            $t->string('inspector_name', 120);
            $t->json('checklist_results')->nullable();
            $t->string('result', 24)->default('pass'); // pass, conditional, fail
            $t->string('signed_by', 120)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'project_id']);
        });

        // 9. SHEQ Documentation, HIRA Meetings, Permits & Incidents
        Schema::create('construction_sheq_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('project_id');
            $t->string('record_type', 32)->default('hira_meeting'); // hira_meeting, toolbox_talk, permit_to_work, incident, near_miss, sheq_audit
            $t->string('reference', 60)->nullable();
            $t->string('title', 180);
            $t->date('record_date');
            $t->string('conducted_by', 120);
            $t->unsignedSmallInteger('attendees_count')->default(0);
            $t->text('hazards_identified')->nullable();
            $t->text('control_measures')->nullable();
            $t->string('severity', 24)->default('low'); // low, medium, high, critical
            $t->boolean('nssa_reportable')->default(false);
            $t->string('status', 24)->default('open'); // open, closed, approved
            $t->timestamps();
            $t->index(['tenant_id', 'project_id', 'record_type']);
        });

        // 10. Snag Lists, DLP & Practical/Final Handover Certificates
        Schema::create('construction_handovers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('unit_id')->nullable();
            $t->string('handover_type', 32)->default('practical_completion'); // practical_completion, sectional_handover, final_completion
            $t->string('certificate_number', 60);
            $t->date('handover_date');
            $t->unsignedSmallInteger('dlp_months')->default(12);
            $t->date('dlp_end_date')->nullable();
            $t->decimal('retention_release_amount', 18, 2)->default(0);
            $t->json('snag_items')->nullable();
            $t->string('client_representative', 120)->nullable();
            $t->string('contractor_representative', 120)->nullable();
            $t->string('status', 24)->default('snagging'); // snagging, practical_issued, final_issued
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'project_id']);
        });

        // Grant construction permissions to existing roles
        $roleMap = [
            'General Manager' => ['construction.view', 'construction.manage'],
            'Branch Manager' => ['construction.view', 'construction.manage'],
            'Accountant' => ['construction.view', 'construction.manage'],
            'Purchasing Officer' => ['construction.view', 'construction.manage'],
            'Auditor' => ['construction.view'],
        ];
        foreach (DB::table('roles')->get() as $role) {
            $extra = $roleMap[$role->name] ?? [];
            if (! empty($extra)) {
                $existing = json_decode($role->permissions, true) ?: [];
                DB::table('roles')->where('id', $role->id)->update([
                    'permissions' => json_encode(array_values(array_unique([...$existing, ...$extra]))),
                ]);
            }
        }

        // Register construction modules for existing tenants (enabled if construction industry, else available as optional)
        $constructionKeys = ['construction_qs', 'construction_site', 'construction_pm'];
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $industry = DB::table('companies')->where('tenant_id', $tenantId)->value('industry');
            $isConstruction = $industry === 'construction';
            foreach ($constructionKeys as $mKey) {
                $exists = DB::table('tenant_modules')
                    ->where('tenant_id', $tenantId)
                    ->where('key', $mKey)
                    ->exists();
                if (! $exists) {
                    DB::table('tenant_modules')->insert([
                        'tenant_id' => $tenantId,
                        'key' => $mKey,
                        'enabled' => $isConstruction,
                        'settings' => json_encode(['preferred' => $isConstruction]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('construction_handovers');
        Schema::dropIfExists('construction_sheq_records');
        Schema::dropIfExists('construction_qaqc_certificates');
        Schema::dropIfExists('construction_risks');
        Schema::dropIfExists('construction_gantt_tasks');
        Schema::dropIfExists('construction_site_issues');
        Schema::dropIfExists('construction_ipcs');
        Schema::dropIfExists('construction_boq_items');
        Schema::dropIfExists('construction_surveys');
        Schema::dropIfExists('construction_units');

        if (Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'warehouse_type')) {
            Schema::table('warehouses', function (Blueprint $t) {
                $t->dropColumn(['warehouse_type', 'project_id']);
            });
        }
    }
};
