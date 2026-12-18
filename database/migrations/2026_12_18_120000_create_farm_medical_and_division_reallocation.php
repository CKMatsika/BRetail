<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add nullable division_id to historical transaction tables for safe analytical reallocation
        foreach (['trade_documents', 'purchase_orders', 'pos_sales', 'journal_entries'] as $tbl) {
            if (Schema::hasTable($tbl) && ! Schema::hasColumn($tbl, 'division_id')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->unsignedBigInteger('division_id')->nullable()->index();
                });
            }
        }

        // 2. Farm & Agricultural Estates tables
        if (! Schema::hasTable('farm_blocks')) {
            Schema::create('farm_blocks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('branch_id')->nullable()->index();
                $table->string('code', 32);
                $table->string('name', 120);
                $table->decimal('hectares', 10, 2)->default(0);
                $table->string('soil_type', 60)->nullable();
                $table->string('irrigation_type', 40)->default('dryland');
                $table->string('enterprise_type', 40)->default('crop');
                $table->string('status', 30)->default('active');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('farm_crop_seasons')) {
            Schema::create('farm_crop_seasons', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('block_id')->index();
                $table->string('season_name', 60);
                $table->string('crop_name', 80);
                $table->string('variety', 80)->nullable();
                $table->decimal('planted_hectares', 10, 2)->default(0);
                $table->date('planting_date')->nullable();
                $table->date('expected_harvest_date')->nullable();
                $table->decimal('budget_usd', 14, 2)->default(0);
                $table->decimal('actual_cost_usd', 14, 2)->default(0);
                $table->decimal('expected_yield_tons', 12, 2)->default(0);
                $table->decimal('actual_yield_tons', 12, 2)->default(0);
                $table->decimal('revenue_usd', 14, 2)->default(0);
                $table->string('status', 30)->default('growing');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('farm_livestock_herds')) {
            Schema::create('farm_livestock_herds', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('branch_id')->nullable()->index();
                $table->string('herd_code', 32);
                $table->string('species', 40);
                $table->string('breed', 80)->nullable();
                $table->integer('initial_count')->default(0);
                $table->integer('current_count')->default(0);
                $table->integer('mortality_count')->default(0);
                $table->integer('births_count')->default(0);
                $table->date('next_vaccination_date')->nullable();
                $table->date('next_dipping_date')->nullable();
                $table->decimal('feed_cost_usd', 14, 2)->default(0);
                $table->decimal('vet_cost_usd', 14, 2)->default(0);
                $table->decimal('revenue_usd', 14, 2)->default(0);
                $table->string('status', 30)->default('active');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('farm_operations')) {
            Schema::create('farm_operations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('block_id')->nullable()->index();
                $table->unsignedBigInteger('crop_season_id')->nullable()->index();
                $table->unsignedBigInteger('herd_id')->nullable()->index();
                $table->date('operation_date');
                $table->string('operation_type', 40);
                $table->unsignedBigInteger('variant_id')->nullable();
                $table->string('item_label', 140)->nullable();
                $table->decimal('quantity', 12, 3)->default(0);
                $table->decimal('unit_cost_usd', 14, 4)->default(0);
                $table->decimal('total_cost_usd', 14, 2)->default(0);
                $table->decimal('yield_qty', 12, 2)->default(0);
                $table->string('yield_unit', 30)->nullable();
                $table->decimal('revenue_usd', 14, 2)->default(0);
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->timestamps();
            });
        }

        // 3. Medical, Dental, Surgery & Mobile Wound Care Practice tables
        if (! Schema::hasTable('clinic_patients')) {
            Schema::create('clinic_patients', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('patient_code', 32);
                $table->string('full_name', 140);
                $table->string('phone', 40)->nullable();
                $table->string('email', 140)->nullable();
                $table->date('date_of_birth')->nullable();
                $table->string('gender', 20)->nullable();
                $table->text('address')->nullable();
                $table->string('medical_aid_society', 80)->nullable();
                $table->string('medical_aid_number', 60)->nullable();
                $table->string('medical_aid_suffix', 16)->nullable();
                $table->text('allergies')->nullable();
                $table->text('chronic_conditions')->nullable();
                $table->string('next_of_kin', 140)->nullable();
                $table->text('notes')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('clinic_appointments')) {
            Schema::create('clinic_appointments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('patient_id')->index();
                $table->string('clinician_name', 120);
                $table->string('visit_type', 40)->default('house_call');
                $table->dateTime('scheduled_at');
                $table->text('address')->nullable();
                $table->decimal('callout_fee_usd', 12, 2)->default(0);
                $table->string('status', 30)->default('scheduled');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('clinic_encounters')) {
            Schema::create('clinic_encounters', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('patient_id')->index();
                $table->unsignedBigInteger('appointment_id')->nullable()->index();
                $table->date('encounter_date');
                $table->string('clinician_name', 120);
                $table->string('specialty', 40)->default('wound_care');
                $table->string('chief_complaint', 200)->nullable();
                $table->string('procedure_code', 40)->nullable();
                $table->string('procedure_name', 160);
                $table->decimal('procedure_fee_usd', 12, 2)->default(0);
                $table->decimal('callout_fee_usd', 12, 2)->default(0);
                $table->decimal('consumables_total_usd', 12, 2)->default(0);
                $table->decimal('total_bill_usd', 12, 2)->default(0);
                $table->decimal('medical_aid_claim_usd', 12, 2)->default(0);
                $table->decimal('patient_copay_usd', 12, 2)->default(0);
                $table->decimal('amount_paid_usd', 12, 2)->default(0);
                $table->string('payment_method', 40)->default('cash');
                $table->string('claim_status', 30)->default('none');
                $table->string('wound_site', 100)->nullable();
                $table->string('wound_type', 80)->nullable();
                $table->decimal('wound_length_cm', 6, 2)->nullable();
                $table->decimal('wound_width_cm', 6, 2)->nullable();
                $table->decimal('wound_depth_cm', 6, 2)->nullable();
                $table->string('wound_exudate', 60)->nullable();
                $table->text('dressing_protocol')->nullable();
                $table->date('next_visit_date')->nullable();
                $table->longText('photo_data_url')->nullable();
                $table->json('consumables_json')->nullable();
                $table->text('clinical_notes')->nullable();
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->timestamps();
            });
        }

        // Seed module rows (disabled by default) for existing tenants so they appear in /modules
        if (Schema::hasTable('tenants') && Schema::hasTable('tenant_modules')) {
            $tenantIds = DB::table('tenants')->pluck('id');
            foreach ($tenantIds as $tid) {
                foreach (['farm_estate', 'medical_practice'] as $modKey) {
                    $exists = DB::table('tenant_modules')
                        ->where('tenant_id', $tid)
                        ->where('key', $modKey)
                        ->exists();
                    if (! $exists) {
                        DB::table('tenant_modules')->insert([
                            'tenant_id' => $tid,
                            'key' => $modKey,
                            'enabled' => false,
                            'settings' => json_encode([]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_encounters');
        Schema::dropIfExists('clinic_appointments');
        Schema::dropIfExists('clinic_patients');
        Schema::dropIfExists('farm_operations');
        Schema::dropIfExists('farm_livestock_herds');
        Schema::dropIfExists('farm_crop_seasons');
        Schema::dropIfExists('farm_blocks');
    }
};
