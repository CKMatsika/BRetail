<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // --- TOBACCO CONTRACT GROWING (TIMB ZIMBABWE) ---
        Schema::create('tobacco_growers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable(); // Regional depot/branch
            $t->string('timb_grower_number', 40);
            $t->string('full_name', 160);
            $t->string('national_id', 64);
            $t->string('phone', 40);
            $t->string('season', 20)->default('2026/27');
            $t->string('province', 64)->nullable();
            $t->string('district', 64)->nullable();
            $t->string('farm_name', 160)->nullable();
            $t->string('grower_class', 24)->default('small_scale'); // small_scale, commercial
            $t->decimal('contracted_hectares', 10, 2)->default(1.00);
            $t->decimal('timb_min_package_per_ha', 18, 2)->default(1000.00); // TIMB minimum USD/ha threshold
            $t->decimal('interest_rate_seasonal', 6, 2)->default(12.00); // Seasonal interest %
            $t->string('nostro_account', 120)->nullable();
            $t->string('zwg_account', 120)->nullable();
            $t->boolean('alp_compliant')->default(true); // Agricultural Labour Practices (zero child labour)
            $t->boolean('woodlot_compliant')->default(true); // TIMB Sustainable Afforestation / Coal compliance
            $t->string('contract_status', 24)->default('active'); // draft, active, suspended, completed
            $t->timestamps();
            $t->index(['tenant_id', 'season', 'contract_status']);
            $t->index(['tenant_id', 'timb_grower_number']);
        });

        Schema::create('tobacco_input_issues', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('grower_id');
            $t->string('season', 20)->default('2026/27');
            $t->string('voucher_number', 40);
            $t->date('issue_date');
            $t->string('category', 32)->default('fertiliser'); // seed, fertiliser, chemicals, coal_fuel, wraps_twine, hail_insurance, cash_advance
            $t->string('item_description', 200);
            $t->decimal('quantity', 14, 2)->default(1);
            $t->string('unit', 24)->default('bags');
            $t->decimal('unit_cost_usd', 18, 2)->default(0);
            $t->decimal('total_cost_usd', 18, 2)->default(0);
            $t->unsignedBigInteger('issued_by')->nullable();
            $t->unsignedBigInteger('journal_batch_id')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'grower_id', 'season']);
        });

        Schema::create('tobacco_agronomy_visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('grower_id');
            $t->date('visit_date');
            $t->string('crop_stage', 32)->default('planting'); // seedbed, land_prep, planting, topping, reaping, curing, grading
            $t->decimal('planted_hectares', 10, 2)->default(0);
            $t->decimal('estimated_yield_kg', 14, 2)->default(0);
            $t->string('crop_health', 24)->default('good'); // excellent, good, fair, stressed_drought, hail_damaged
            $t->boolean('alp_verified')->default(true);
            $t->boolean('woodlot_verified')->default(true);
            $t->unsignedBigInteger('field_officer_id')->nullable();
            $t->text('recommendations')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'grower_id', 'visit_date']);
        });

        Schema::create('tobacco_bale_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('grower_id');
            $t->string('season', 20)->default('2026/27');
            $t->string('bale_barcode', 60);
            $t->date('sale_date');
            $t->string('timb_grade', 24)->default('L1F'); // L1F, L2O, X3L, P1L, T2K, etc.
            $t->decimal('mass_kg', 12, 2);
            $t->decimal('price_per_kg_usd', 12, 4);
            $t->decimal('gross_proceeds_usd', 18, 2);
            $t->decimal('timb_levy_usd', 18, 2)->default(0);
            $t->decimal('afforestation_levy_usd', 18, 2)->default(0);
            $t->decimal('trb_levy_usd', 18, 2)->default(0);
            $t->decimal('stop_order_recovery_usd', 18, 2)->default(0);
            $t->decimal('net_grower_payout_usd', 18, 2)->default(0);
            $t->decimal('rbz_usd_retention_percent', 5, 2)->default(75.00);
            $t->decimal('payout_usd_nostro', 18, 2)->default(0);
            $t->decimal('payout_zwg_equivalent_usd', 18, 2)->default(0);
            $t->unsignedBigInteger('journal_batch_id')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'grower_id', 'season']);
        });

        // --- FERTILISER PLANT-TO-FARMER ---
        Schema::create('fertiliser_landed_costs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('shipment_ref', 60);
            $t->string('raw_material', 120); // Urea, MAP, DAP, MOP, Ammonium Nitrate, Gypsum
            $t->string('port_of_entry', 60)->default('Beira'); // Beira, Durban, Forbes Border, Beitbridge
            $t->date('arrival_date');
            $t->decimal('quantity_mt', 14, 3);
            $t->decimal('fob_cost_usd', 18, 2);
            $t->decimal('ocean_freight_usd', 18, 2)->default(0);
            $t->decimal('port_clearing_usd', 18, 2)->default(0);
            $t->decimal('inland_haulage_usd', 18, 2)->default(0);
            $t->decimal('total_landed_usd', 18, 2);
            $t->decimal('cost_per_mt_usd', 18, 2);
            $t->decimal('cost_per_50kg_bag_usd', 18, 2);
            $t->string('status', 24)->default('received'); // in_transit, cleared, received
            $t->timestamps();
            $t->index(['tenant_id', 'arrival_date']);
        });

        Schema::create('fertiliser_batch_coas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('batch_number', 60);
            $t->string('product_blend', 120); // Compound D (7-14-7), Compound C (6-15-12), Compound S, AN (34.5%)
            $t->date('production_date');
            $t->decimal('quantity_mt', 14, 3);
            $t->unsignedInteger('bags_50kg')->default(0);
            $t->decimal('target_n', 6, 2)->default(0);
            $t->decimal('target_p', 6, 2)->default(0);
            $t->decimal('target_k', 6, 2)->default(0);
            $t->decimal('target_s', 6, 2)->default(0);
            $t->decimal('actual_n', 6, 2)->default(0);
            $t->decimal('actual_p', 6, 2)->default(0);
            $t->decimal('actual_k', 6, 2)->default(0);
            $t->decimal('actual_s', 6, 2)->default(0);
            $t->decimal('moisture_percent', 6, 2)->default(1.0);
            $t->string('qc_status', 24)->default('passed'); // pending_lab, passed, quarantined, rejected
            $t->string('analyst_name', 120)->nullable();
            $t->text('lab_notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'qc_status']);
        });

        Schema::create('fertiliser_dispatches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('batch_coa_id')->nullable();
            $t->string('waybill_number', 60);
            $t->date('dispatch_date');
            $t->string('destination_type', 32)->default('regional_depot'); // regional_depot, agro_dealer, commercial_farm, tobacco_merchant
            $t->string('destination_name', 160);
            $t->string('product_blend', 120);
            $t->string('truck_reg', 40)->nullable();
            $t->string('driver_name', 120)->nullable();
            $t->decimal('gross_weight_mt', 12, 3)->default(0);
            $t->decimal('tare_weight_mt', 12, 3)->default(0);
            $t->decimal('net_weight_mt', 12, 3)->default(0);
            $t->unsignedInteger('bags_50kg')->default(0);
            $t->string('status', 24)->default('dispatched'); // dispatched, in_transit, delivered
            $t->string('pod_signed_by', 120)->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'dispatch_date']);
        });

        Schema::create('fertiliser_soil_tests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('farmer_name', 160);
            $t->string('district', 80)->nullable();
            $t->string('target_crop', 60)->default('Tobacco');
            $t->decimal('hectares', 10, 2)->default(1);
            $t->decimal('soil_ph', 5, 2)->default(5.5);
            $t->string('recommended_blend', 120);
            $t->decimal('basal_kg_per_ha', 10, 2)->default(600);
            $t->decimal('top_dressing_kg_per_ha', 10, 2)->default(150);
            $t->decimal('lime_kg_per_ha', 10, 2)->default(0);
            $t->unsignedInteger('total_50kg_bags_required')->default(0);
            $t->text('agronomist_notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'target_crop']);
        });

        // Grant permissions to existing roles
        $roleMap = [
            'General Manager' => ['agri.view', 'agri.field', 'agri.manage'],
            'Branch Manager' => ['agri.view', 'agri.field', 'agri.manage'],
            'Accountant' => ['agri.view', 'agri.manage'],
            'Sales Assistant' => ['agri.view', 'agri.field'],
            'Purchasing Officer' => ['agri.view', 'agri.field'],
            'Auditor' => ['agri.view'],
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

        // Register agriculture modules for existing tenants (disabled by default until opted-in or preset applied)
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            foreach (['agri_tobacco', 'agri_fertiliser'] as $modKey) {
                $exists = DB::table('tenant_modules')
                    ->where('tenant_id', $tenantId)
                    ->where('key', $modKey)
                    ->exists();
                if (! $exists) {
                    DB::table('tenant_modules')->insert([
                        'tenant_id' => $tenantId,
                        'key' => $modKey,
                        'enabled' => false,
                        'settings' => json_encode(['preferred' => false]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fertiliser_soil_tests');
        Schema::dropIfExists('fertiliser_dispatches');
        Schema::dropIfExists('fertiliser_batch_coas');
        Schema::dropIfExists('fertiliser_landed_costs');
        Schema::dropIfExists('tobacco_bale_sales');
        Schema::dropIfExists('tobacco_agronomy_visits');
        Schema::dropIfExists('tobacco_input_issues');
        Schema::dropIfExists('tobacco_growers');
    }
};
