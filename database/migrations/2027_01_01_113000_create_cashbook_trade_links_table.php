<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cashbook_trade_links')) {
            Schema::create('cashbook_trade_links', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('book', 16)->default('live');
                $t->integer('branch_id')->index();
                $t->unsignedBigInteger('division_id')->nullable()->index();
                $t->string('request_id', 64)->unique();
                $t->unsignedBigInteger('supplier_id')->index();
                $t->unsignedBigInteger('bill_document_id')->index();
                $t->unsignedBigInteger('payment_document_id')->index();
                $t->unsignedBigInteger('bill_journal_id')->nullable()->index();
                $t->unsignedBigInteger('payment_journal_id')->nullable()->index();
                $t->unsignedBigInteger('cash_account_id');
                $t->unsignedBigInteger('offset_account_id');
                $t->string('tax_mode', 16)->default('inclusive'); // inclusive | exclusive
                $t->decimal('tax_rate', 6, 4)->default(0);
                $t->decimal('net_amount', 16, 4)->default(0);
                $t->decimal('tax_amount', 16, 4)->default(0);
                $t->decimal('gross_amount', 16, 4)->default(0);
                $t->string('reference', 160)->nullable();
                $t->text('description')->nullable();
                $t->string('cashflow', 24)->default('operating');
                $t->date('date');
                $t->unsignedBigInteger('reversal_batch_id')->nullable()->index();
                $t->timestamp('reversed_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cashbook_trade_links');
    }
};
