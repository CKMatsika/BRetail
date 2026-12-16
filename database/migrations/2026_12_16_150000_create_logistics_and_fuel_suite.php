<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // =====================================================================
        // PART 1: LOGISTICS, 3PL WAREHOUSING & DIRECT LOAD EXCHANGE
        // =====================================================================
        Schema::create('freight_transporters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('transporter_code', 32);
            $t->string('company_name', 160);
            $t->string('contact_name', 120);
            $t->string('phone', 40);
            $t->string('email', 160)->nullable();
            $t->string('zimra_tin', 40)->nullable();
            $t->string('git_policy_number', 80)->nullable(); // Goods-in-Transit Insurance
            $t->date('git_expiry_date')->nullable();
            $t->string('zera_hazmat_permit', 80)->nullable(); // For Fuel Movers
            $t->string('fleet_types', 200)->default('30MT Flatbed, Tri-Axle Link');
            $t->unsignedSmallInteger('truck_count')->default(1);
            $t->string('verification_status', 24)->default('pending'); // pending, verified, suspended
            $t->decimal('rating', 4, 2)->default(5.00);
            $t->string('portal_pin_hash', 255)->nullable();
            $t->string('portal_token', 80)->nullable()->index();
            $t->timestamps();
            $t->index(['tenant_id', 'verification_status']);
        });

        Schema::create('freight_loads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('load_number', 40);
            $t->string('cargo_category', 40)->default('agri_inputs'); // fuel_bulk, agri_inputs, tobacco_bales, grain_maize, construction, mining_chrome, general_3pl
            $t->string('cargo_description', 200);
            $t->string('origin', 160);
            $t->string('destination', 160);
            $t->string('required_truck_type', 60)->default('30MT Flatbed');
            $t->decimal('quantity', 14, 2)->default(30);
            $t->string('unit', 20)->default('MT'); // MT, Litres, Bales, Pallets
            $t->date('loading_date');
            $t->string('currency', 10)->default('USD');
            $t->decimal('target_rate_usd', 18, 2); // Shipper's InDrive-style target offer
            $t->decimal('agreed_rate_usd', 18, 2)->nullable();
            $t->unsignedBigInteger('awarded_transporter_id')->nullable();
            $t->string('assigned_truck_reg', 40)->nullable();
            $t->string('assigned_driver_name', 120)->nullable();
            $t->string('status', 28)->default('open_for_bids'); // open_for_bids, awarded, loading, in_transit, delivered, cancelled
            $t->decimal('loaded_quantity', 14, 2)->nullable();
            $t->decimal('delivered_quantity', 14, 2)->nullable();
            $t->string('pod_reference', 80)->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->unsignedBigInteger('journal_batch_id')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'status']);
        });

        Schema::create('freight_load_bids', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('load_id');
            $t->unsignedBigInteger('transporter_id');
            $t->decimal('bid_amount_usd', 18, 2);
            $t->string('truck_reg', 40);
            $t->string('driver_name', 120);
            $t->string('driver_phone', 40)->nullable();
            $t->boolean('accepted_target_rate')->default(false);
            $t->string('status', 24)->default('submitted'); // submitted, awarded, rejected
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'load_id', 'status']);
        });

        Schema::create('freight_storage_bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('booking_number', 40);
            $t->string('client_name', 160);
            $t->string('cargo_description', 200);
            $t->decimal('quantity', 14, 2);
            $t->string('unit', 20)->default('MT'); // MT, Pallets, Bags
            $t->date('check_in_date');
            $t->date('check_out_date')->nullable();
            $t->decimal('rate_per_unit_day_usd', 12, 4)->default(0.50);
            $t->decimal('total_charge_usd', 18, 2)->default(0);
            $t->string('status', 24)->default('stored'); // stored, released, billed
            $t->timestamps();
            $t->index(['tenant_id', 'status']);
        });

        // =====================================================================
        // PART 2: FUEL SERVICE STATION & FORECOURT RETAIL
        // =====================================================================
        Schema::create('fuel_tanks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('tank_code', 32);
            $t->string('fuel_grade', 40); // Diesel 50ppm, Petrol Blend E10, Unleaded, Paraffin, LP Gas
            $t->decimal('capacity_litres', 14, 2)->default(45000);
            $t->decimal('current_book_litres', 14, 2)->default(0);
            $t->decimal('pump_price_usd', 10, 4)->default(1.60);
            $t->decimal('cost_per_litre_usd', 10, 4)->default(1.38);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['tenant_id', 'branch_id']);
        });

        Schema::create('fuel_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('tank_id');
            $t->date('delivery_date');
            $t->string('waybill_number', 60);
            $t->string('supplier_name', 160);
            $t->string('tanker_reg', 40)->nullable();
            $t->decimal('litres_delivered', 14, 2);
            $t->decimal('unit_cost_usd', 10, 4);
            $t->decimal('total_cost_usd', 18, 2);
            $t->timestamps();
            $t->index(['tenant_id', 'tank_id']);
        });

        Schema::create('fuel_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('tank_id');
            $t->date('shift_date');
            $t->string('shift_name', 32)->default('Morning'); // Morning, Afternoon, Night
            $t->string('pump_nozzle', 40); // e.g. Pump 1 - Diesel
            $t->string('attendant_name', 120);
            $t->decimal('opening_meter', 16, 2);
            $t->decimal('closing_meter', 16, 2);
            $t->decimal('litres_sold', 14, 2);
            $t->decimal('unit_price_usd', 10, 4);
            $t->decimal('expected_sales_usd', 18, 2);
            $t->decimal('cash_collected_usd', 18, 2)->default(0);
            $t->decimal('card_ecocash_usd', 18, 2)->default(0);
            $t->decimal('fleet_coupons_usd', 18, 2)->default(0);
            $t->decimal('variance_usd', 18, 2)->default(0); // Actual collected - Expected
            $t->unsignedBigInteger('journal_batch_id')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'shift_date']);
        });

        Schema::create('fuel_tank_dips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('tank_id');
            $t->date('dip_date');
            $t->decimal('book_litres', 14, 2);
            $t->decimal('physical_dip_litres', 14, 2);
            $t->decimal('variance_litres', 14, 2);
            $t->decimal('variance_percent', 8, 3);
            $t->boolean('alert_triggered')->default(false); // True if |variance| > 0.5%
            $t->string('recorded_by_name', 120)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'tank_id', 'dip_date']);
        });

        Schema::create('fuel_fleet_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('account_code', 32);
            $t->string('company_name', 160);
            $t->string('contact_phone', 40)->nullable();
            $t->decimal('credit_limit_usd', 18, 2)->default(5000);
            $t->decimal('current_balance_usd', 18, 2)->default(0);
            $t->string('allowed_vehicles', 255)->nullable(); // Comma-separated vehicle regs
            $t->string('status', 20)->default('active');
            $t->timestamps();
            $t->index(['tenant_id', 'status']);
        });

        // Grant permissions to existing roles
        $roleMap = [
            'General Manager' => ['freight.view', 'freight.manage', 'fuel.view', 'fuel.shift', 'fuel.manage'],
            'Branch Manager' => ['freight.view', 'freight.manage', 'fuel.view', 'fuel.shift', 'fuel.manage'],
            'Accountant' => ['freight.view', 'freight.manage', 'fuel.view', 'fuel.manage'],
            'Sales Assistant' => ['freight.view', 'fuel.view', 'fuel.shift'],
            'Auditor' => ['freight.view', 'fuel.view'],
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

        // Register modules for existing tenants (disabled by default until enabled or preset applied)
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            foreach (['logistics_freight', 'fuel_forecourt'] as $modKey) {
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
        Schema::dropIfExists('fuel_fleet_accounts');
        Schema::dropIfExists('fuel_tank_dips');
        Schema::dropIfExists('fuel_shifts');
        Schema::dropIfExists('fuel_deliveries');
        Schema::dropIfExists('fuel_tanks');
        Schema::dropIfExists('freight_storage_bookings');
        Schema::dropIfExists('freight_load_bids');
        Schema::dropIfExists('freight_loads');
        Schema::dropIfExists('freight_transporters');
    }
};
