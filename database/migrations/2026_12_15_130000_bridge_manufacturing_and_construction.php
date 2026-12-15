<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('production_recipe_lines') && ! Schema::hasColumn('production_recipe_lines', 'wastage_percent')) {
            Schema::table('production_recipe_lines', function (Blueprint $t) {
                $t->decimal('wastage_percent', 6, 2)->default(0)->after('quantity');
            });
        }

        if (Schema::hasTable('production_orders') && ! Schema::hasColumn('production_orders', 'project_id')) {
            Schema::table('production_orders', function (Blueprint $t) {
                $t->unsignedBigInteger('project_id')->nullable()->after('warehouse_id');
                $t->unsignedBigInteger('unit_id')->nullable()->after('project_id');
                $t->unsignedBigInteger('boq_item_id')->nullable()->after('unit_id');
                $t->unsignedBigInteger('destination_warehouse_id')->nullable()->after('boq_item_id');
                $t->boolean('auto_issue_to_site')->default(false)->after('destination_warehouse_id');
                $t->boolean('auto_create_qaqc')->default(false)->after('auto_issue_to_site');
                $t->decimal('labor_cost', 18, 2)->default(0)->after('material_cost');
                $t->decimal('overhead_cost', 18, 2)->default(0)->after('labor_cost');
                $t->decimal('total_cost', 24, 4)->nullable()->after('overhead_cost');
                $t->string('specifications', 255)->nullable()->after('notes');
                $t->index(['tenant_id', 'project_id', 'boq_item_id']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('production_orders') && Schema::hasColumn('production_orders', 'project_id')) {
            Schema::table('production_orders', function (Blueprint $t) {
                $t->dropIndex(['tenant_id', 'project_id', 'boq_item_id']);
                $t->dropColumn([
                    'project_id', 'unit_id', 'boq_item_id', 'destination_warehouse_id',
                    'auto_issue_to_site', 'auto_create_qaqc', 'labor_cost', 'overhead_cost',
                    'total_cost', 'specifications',
                ]);
            });
        }

        if (Schema::hasTable('production_recipe_lines') && Schema::hasColumn('production_recipe_lines', 'wastage_percent')) {
            Schema::table('production_recipe_lines', function (Blueprint $t) {
                $t->dropColumn('wastage_percent');
            });
        }
    }
};
