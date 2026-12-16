<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('freight_loads', function (Blueprint $t) {
            $t->string('client_name', 160)->nullable()->after('load_number');
            $t->decimal('client_billing_rate_usd', 18, 2)->default(0)->after('target_rate_usd');
            $t->boolean('is_own_fleet')->default(false)->after('client_billing_rate_usd');
            $t->unsignedBigInteger('revenue_journal_id')->nullable()->after('journal_batch_id');
        });

        Schema::table('freight_clearing_records', function (Blueprint $t) {
            $t->unsignedBigInteger('journal_batch_id')->nullable()->after('total_demurrage_usd');
        });

        Schema::table('freight_trip_expenses', function (Blueprint $t) {
            $t->unsignedBigInteger('journal_batch_id')->nullable()->after('receipt_ref');
        });
    }

    public function down(): void
    {
        Schema::table('freight_trip_expenses', function (Blueprint $t) {
            $t->dropColumn('journal_batch_id');
        });
        Schema::table('freight_clearing_records', function (Blueprint $t) {
            $t->dropColumn('journal_batch_id');
        });
        Schema::table('freight_loads', function (Blueprint $t) {
            $t->dropColumn(['client_name', 'client_billing_rate_usd', 'is_own_fleet', 'revenue_journal_id']);
        });
    }
};
