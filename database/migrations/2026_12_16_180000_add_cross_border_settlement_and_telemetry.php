<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('freight_transporters', function (Blueprint $t) {
            $t->string('bank_name', 100)->nullable()->after('zera_hazmat_permit');
            $t->string('bank_account_number', 80)->nullable()->after('bank_name');
            $t->string('ecocash_merchant_number', 60)->nullable()->after('bank_account_number');
        });

        Schema::create('freight_clearing_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('load_id');
            $t->string('border_post', 60)->default('Beitbridge'); // Beitbridge, Forbes/Machipanda, Chirundu, Plumtree, Nyamapanda
            $t->string('clearing_agency_name', 160);
            $t->string('agent_contact', 120)->nullable();
            $t->string('asycuda_entry_number', 80)->nullable();
            $t->string('paperwork_stage', 40)->default('docs_sent'); // docs_sent, entry_lodged, duty_paid, zimra_inspection, condemned_detained, release_issued, crossed_border
            $t->boolean('zimra_physical_inspection')->default(false);
            $t->boolean('zimra_condemned_detained')->default(false);
            $t->decimal('zimra_duty_usd', 18, 2)->default(0);
            $t->decimal('zimra_import_vat_usd', 18, 2)->default(0);
            $t->decimal('clearing_agency_fee_usd', 18, 2)->default(0);
            $t->date('border_arrival_date')->nullable();
            $t->date('border_exit_date')->nullable();
            $t->unsignedSmallInteger('free_standing_days')->default(2);
            $t->decimal('demurrage_rate_per_day_usd', 12, 2)->default(250.00);
            $t->unsignedSmallInteger('billable_demurrage_days')->default(0);
            $t->decimal('total_demurrage_usd', 18, 2)->default(0);
            $t->text('inspection_notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'load_id']);
        });

        Schema::create('freight_settlement_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('load_id');
            $t->unsignedBigInteger('transporter_id')->nullable();
            $t->string('entry_type', 32); // loading_advance_cash, fuel_advance_voucher, pod_balance_payout, short_delivery_claim, demurrage_credit
            $t->date('entry_date');
            $t->decimal('amount_usd', 18, 2);
            $t->decimal('fuel_litres', 12, 2)->nullable();
            $t->string('payment_channel', 32)->default('bank_eft'); // bank_eft, ecocash_business, innbucks_business, fuel_station_voucher
            $t->string('payout_reference', 80)->nullable();
            $t->string('status', 24)->default('approved'); // pending, approved, paid
            $t->unsignedBigInteger('journal_batch_id')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'load_id']);
        });

        Schema::create('freight_trip_expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('load_id');
            $t->date('expense_date');
            $t->string('category', 36)->default('driver_allowance'); // driver_allowance, border_runner, tollgates, weighbridge_permit, roadside_repair, fuel_topup
            $t->string('description', 200);
            $t->decimal('amount_usd', 18, 2);
            $t->string('paid_to', 120)->nullable();
            $t->string('receipt_ref', 80)->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'load_id']);
        });

        Schema::create('freight_telemetry_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('load_id')->nullable();
            $t->string('truck_reg', 40);
            $t->string('tracker_vendor', 40)->default('teltonika'); // teltonika, omnicomm, escort, wialon, cartrack, mix_telematics
            $t->decimal('latitude', 10, 6)->nullable();
            $t->decimal('longitude', 10, 6)->nullable();
            $t->decimal('speed_kmh', 8, 2)->default(0);
            $t->boolean('ignition_on')->default(true);
            $t->decimal('odometer_km', 14, 2)->default(0);
            $t->decimal('previous_fuel_litres', 12, 2)->default(0);
            $t->decimal('current_fuel_litres', 12, 2)->default(0);
            $t->decimal('fuel_delta_litres', 12, 2)->default(0);
            $t->decimal('expected_refill_litres', 12, 2)->nullable();
            $t->string('alert_type', 32)->default('normal'); // normal, siphon_suspected, refill_mismatch, excessive_burn, tank_cap_tamper
            $t->string('severity', 16)->default('info'); // info, warning, critical
            $t->string('alert_message', 255)->nullable();
            $t->timestamp('recorded_at');
            $t->timestamps();
            $t->index(['tenant_id', 'truck_reg', 'alert_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('freight_telemetry_logs');
        Schema::dropIfExists('freight_trip_expenses');
        Schema::dropIfExists('freight_settlement_items');
        Schema::dropIfExists('freight_clearing_records');
        Schema::table('freight_transporters', function (Blueprint $t) {
            $t->dropColumn(['bank_name', 'bank_account_number', 'ecocash_merchant_number']);
        });
    }
};
