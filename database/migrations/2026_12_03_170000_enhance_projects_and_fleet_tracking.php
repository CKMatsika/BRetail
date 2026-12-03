<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Projects & Jobs: link immutable TradeDocuments (invoices, credit_notes, quotes, bills) to a Project
        Schema::create('project_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->unsignedBigInteger('trade_document_id');
            $table->string('role', 30)->default('invoice'); // invoice, credit_note, quote, bill
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'trade_document_id']);
            $table->index(['tenant_id', 'trade_document_id']);
        });

        Schema::table('project_costs', function (Blueprint $table) {
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('trade_document_id')->nullable();
        });

        // 2. Assets & Fleet: odometer, driver contact, telematics IMEI, live GPS coordinates, default expense account
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->unsignedInteger('current_odometer')->default(0);
            $table->string('driver_name', 120)->nullable();
            $table->string('driver_phone', 40)->nullable();
            $table->string('tracker_imei', 60)->nullable();
            $table->string('tracking_token', 64)->nullable()->unique();
            $table->unsignedBigInteger('default_expense_account_id')->nullable();
            $table->decimal('last_latitude', 10, 7)->nullable();
            $table->decimal('last_longitude', 10, 7)->nullable();
            $table->decimal('last_speed_kmh', 6, 2)->nullable();
            $table->timestamp('last_tracked_at')->nullable();
        });

        // 3. Enhance asset_maintenance_logs for Service & Repairs (next service odometer, structured spare parts & brands, GL link)
        Schema::table('asset_maintenance_logs', function (Blueprint $table) {
            $table->unsignedInteger('next_service_odometer')->nullable();
            $table->json('parts_used')->nullable(); // [{part_name, brand, part_number, quantity, unit_cost}]
            $table->unsignedBigInteger('expense_account_id')->nullable();
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('trade_document_id')->nullable();
        });

        // 4. Dedicated Vehicle Fuel Logs (single-entry GL posting or linked supplier bill)
        Schema::create('asset_fuel_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('fixed_assets')->cascadeOnDelete();
            $table->date('fill_date');
            $table->decimal('litres', 10, 2);
            $table->decimal('price_per_litre', 10, 2)->default(0);
            $table->decimal('total_cost', 14, 2);
            $table->unsignedInteger('odometer')->nullable();
            $table->string('station', 160)->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->string('payment_method', 40)->default('cash'); // cash, bank, fuel_card, bill
            $table->string('reference', 80)->nullable();
            $table->unsignedBigInteger('expense_account_id')->nullable();
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('trade_document_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'asset_id', 'fill_date']);
        });

        // 5. Dedicated Vehicle Tyre Register (position, serial/DOT number, brand, fitted odometer -> mileage done)
        Schema::create('asset_tyres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('fixed_assets')->cascadeOnDelete();
            $table->string('position', 40); // Front Left, Front Right, Rear Left, Rear Right, Rear Left Inner, Spare, etc.
            $table->string('tyre_number', 80); // Serial / DOT / Brand Number
            $table->string('brand', 100);
            $table->string('size', 60)->nullable(); // e.g. 265/65R17
            $table->date('fitted_date');
            $table->unsignedInteger('fitted_odometer')->default(0);
            $table->date('removed_date')->nullable();
            $table->unsignedInteger('removed_odometer')->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->string('status', 20)->default('fitted'); // fitted, rotated, replaced, damaged
            $table->unsignedBigInteger('expense_account_id')->nullable();
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('trade_document_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'asset_id', 'status']);
        });

        // 6. Unified Fleet GPS Tracking Pings (Driver Smartphone Live Link + Hardware Telematics Webhook)
        Schema::create('asset_tracking_pings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('fixed_assets')->cascadeOnDelete();
            $table->string('source', 30)->default('driver_phone'); // driver_phone, telematics
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('speed_kmh', 6, 2)->nullable();
            $table->unsignedSmallInteger('heading')->nullable();
            $table->unsignedInteger('odometer')->nullable();
            $table->boolean('ignition')->nullable();
            $table->string('driver_phone', 40)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->index(['tenant_id', 'asset_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_tracking_pings');
        Schema::dropIfExists('asset_tyres');
        Schema::dropIfExists('asset_fuel_logs');
        Schema::dropIfExists('project_documents');

        Schema::table('asset_maintenance_logs', function (Blueprint $table) {
            $table->dropColumn(['next_service_odometer', 'parts_used', 'expense_account_id', 'payment_account_id', 'journal_entry_id', 'trade_document_id']);
        });
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropColumn(['current_odometer', 'driver_name', 'driver_phone', 'tracker_imei', 'tracking_token', 'default_expense_account_id', 'last_latitude', 'last_longitude', 'last_speed_kmh', 'last_tracked_at']);
        });
        Schema::table('project_costs', function (Blueprint $table) {
            $table->dropColumn(['journal_entry_id', 'trade_document_id']);
        });
    }
};
