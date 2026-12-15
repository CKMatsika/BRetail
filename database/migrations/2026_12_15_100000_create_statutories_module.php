<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statutory_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('sector', 40)->default('retail');
            $t->string('tin_number', 60)->nullable();
            $t->string('vat_number', 60)->nullable();
            $t->string('bp_number', 60)->nullable();
            $t->string('nssa_number', 60)->nullable();
            $t->string('zimdef_number', 60)->nullable();
            $t->string('sdf_number', 60)->nullable();
            $t->string('nec_name', 120)->nullable();
            $t->boolean('vat_registered')->default(true);
            $t->string('vat_category', 24)->default('C_monthly');
            $t->decimal('vat_rate', 6, 2)->default(15.50);
            $t->decimal('corporate_tax_rate', 6, 2)->default(25.00);
            $t->decimal('aids_levy_rate', 6, 2)->default(3.00);
            $t->decimal('zimdef_rate', 6, 2)->default(1.00);
            $t->decimal('sdf_rate', 6, 2)->default(0.50);
            $t->decimal('wcif_rate', 6, 2)->default(1.50);
            $t->decimal('nec_rate', 6, 2)->default(0.00);
            $t->decimal('pmv_cost_cap', 18, 2)->default(10000.00);
            $t->unsignedTinyInteger('fiscal_year_start_month')->default(1);
            $t->timestamps();
            $t->unique('tenant_id');
        });

        Schema::create('vat_working_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('period_label', 30);
            $t->date('period_start');
            $t->date('period_end');
            $t->date('due_date');
            $t->string('currency', 8)->default('USD');
            $t->decimal('vat_rate', 6, 2)->default(15.50);
            $t->string('status', 24)->default('draft');
            $t->decimal('standard_rated_sales', 18, 2)->default(0);
            $t->decimal('zero_rated_sales', 18, 2)->default(0);
            $t->decimal('exempt_sales', 18, 2)->default(0);
            $t->decimal('output_vat', 18, 2)->default(0);
            $t->decimal('standard_rated_purchases', 18, 2)->default(0);
            $t->decimal('import_vat', 18, 2)->default(0);
            $t->decimal('input_vat', 18, 2)->default(0);
            $t->decimal('output_adjustments', 18, 2)->default(0);
            $t->decimal('input_adjustments', 18, 2)->default(0);
            $t->decimal('net_vat_payable', 18, 2)->default(0);
            $t->json('transactions_snapshot')->nullable();
            $t->json('adjustments')->nullable();
            $t->json('concerns')->nullable();
            $t->json('cashflow_snapshot')->nullable();
            $t->text('ai_opinion')->nullable();
            $t->string('zimra_receipt_number', 80)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('finalized_by')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'period_start', 'period_end']);
        });

        Schema::create('statutory_filings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('filing_type', 32);
            $t->unsignedSmallInteger('tax_year');
            $t->string('period_label', 32);
            $t->date('period_start');
            $t->date('period_end');
            $t->date('due_date');
            $t->string('currency', 8)->default('USD');
            $t->string('status', 24)->default('draft');
            $t->decimal('base_amount', 18, 2)->default(0);
            $t->decimal('rate_percent', 8, 4)->default(0);
            $t->decimal('qpd_percentage', 6, 2)->nullable();
            $t->decimal('tax_amount', 18, 2)->default(0);
            $t->decimal('levy_amount', 18, 2)->default(0);
            $t->decimal('penalties_interest', 18, 2)->default(0);
            $t->decimal('total_payable', 18, 2)->default(0);
            $t->decimal('amount_paid', 18, 2)->default(0);
            $t->json('calculation_breakdown')->nullable();
            $t->string('reference_number', 80)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'filing_type', 'tax_year']);
        });

        Schema::create('tax_capital_allowances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('fixed_asset_id')->nullable();
            $t->string('asset_name', 160);
            $t->string('asset_tag', 60)->nullable();
            $t->string('tax_class', 40)->default('machinery_plant');
            $t->date('date_brought_into_use');
            $t->decimal('acquisition_cost', 18, 2)->default(0);
            $t->decimal('tax_cost_base', 18, 2)->default(0);
            $t->string('allowance_method', 32)->default('sia_25_4yr');
            $t->boolean('sia_elected')->default(true);
            $t->decimal('annual_rate_percent', 6, 2)->default(25.00);
            $t->unsignedSmallInteger('first_tax_year');
            $t->decimal('prior_claimed_allowance', 18, 2)->default(0);
            $t->date('disposed_on')->nullable();
            $t->decimal('disposal_proceeds', 18, 2)->nullable();
            $t->decimal('recoupment_amount', 18, 2)->default(0);
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'first_tax_year']);
            $t->unique(['tenant_id', 'fixed_asset_id']);
        });

        // Grant statutories permissions to existing roles and enable module for existing tenants
        $roleMap = [
            'General Manager' => ['statutories.view', 'statutories.manage'],
            'Branch Manager' => ['statutories.view', 'statutories.manage'],
            'Accountant' => ['statutories.view', 'statutories.manage'],
            'Auditor' => ['statutories.view'],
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

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $exists = DB::table('tenant_modules')
                ->where('tenant_id', $tenantId)
                ->where('key', 'statutories')
                ->exists();
            if (! $exists) {
                DB::table('tenant_modules')->insert([
                    'tenant_id' => $tenantId,
                    'key' => 'statutories',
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
        Schema::dropIfExists('tax_capital_allowances');
        Schema::dropIfExists('statutory_filings');
        Schema::dropIfExists('vat_working_files');
        Schema::dropIfExists('statutory_profiles');
    }
};
