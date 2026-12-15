<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategic_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('title', 200);
            $t->date('period_start');
            $t->date('period_end');
            $t->string('review_cadence', 24)->default('quarterly'); // monthly, quarterly, semi_annual
            $t->text('vision')->nullable();
            $t->text('mission')->nullable();
            $t->string('status', 24)->default('draft'); // draft, board_approved, active, closed
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'status']);
        });

        Schema::create('strategic_pillars', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('plan_id');
            $t->string('name', 160);
            $t->string('perspective', 32)->default('financial'); // financial, customer, internal_operations, people_learning, governance_esg
            $t->decimal('weight_percent', 6, 2)->default(25.00);
            $t->string('owner_name', 120)->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'plan_id']);
        });

        Schema::create('strategic_kpis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('plan_id');
            $t->unsignedBigInteger('pillar_id');
            $t->string('department', 40)->default('executive'); // executive, finance, sales, operations, projects, procurement, hr, legal_cosec, it
            $t->string('title', 200);
            $t->string('unit', 24)->default('USD'); // USD, %, count, days
            $t->string('metric_source', 32)->default('manual'); // manual, gl_revenue, gl_profit, gl_cash_balance, projects_completed, tenders_won, compliance_score
            $t->decimal('baseline_value', 18, 2)->default(0);
            $t->decimal('target_value', 18, 2)->default(0);
            $t->decimal('current_value', 18, 2)->default(0);
            $t->decimal('weight_percent', 6, 2)->default(10.00);
            $t->string('owner_name', 120)->nullable();
            $t->date('due_date')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'plan_id', 'department']);
        });

        Schema::create('strategic_checkins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('plan_id');
            $t->unsignedBigInteger('kpi_id');
            $t->string('period_label', 32); // e.g. 2026-Q4, 2026-12
            $t->decimal('reported_value', 18, 2)->default(0);
            $t->string('rag_status', 20)->default('on_track'); // on_track, at_risk, off_track
            $t->text('variance_commentary')->nullable();
            $t->text('corrective_action')->nullable();
            $t->date('action_due_date')->nullable();
            $t->unsignedBigInteger('submitted_by')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'plan_id', 'kpi_id']);
        });

        // Grant granular strategy permissions to existing roles
        $roleMap = [
            'General Manager' => ['strategy.view', 'strategy.checkin', 'strategy.manage'],
            'Branch Manager' => ['strategy.view', 'strategy.checkin'],
            'Accountant' => ['strategy.view', 'strategy.checkin'],
            'HR Officer' => ['strategy.view', 'strategy.checkin'],
            'Purchasing Officer' => ['strategy.view', 'strategy.checkin'],
            'Inventory Manager' => ['strategy.view', 'strategy.checkin'],
            'Auditor' => ['strategy.view'],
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

        // Register strategy module for existing tenants
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $exists = DB::table('tenant_modules')
                ->where('tenant_id', $tenantId)
                ->where('key', 'strategy')
                ->exists();
            if (! $exists) {
                DB::table('tenant_modules')->insert([
                    'tenant_id' => $tenantId,
                    'key' => 'strategy',
                    'enabled' => true,
                    'settings' => json_encode(['preferred' => false]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('strategic_checkins');
        Schema::dropIfExists('strategic_kpis');
        Schema::dropIfExists('strategic_pillars');
        Schema::dropIfExists('strategic_plans');
    }
};
