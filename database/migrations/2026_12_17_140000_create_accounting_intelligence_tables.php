<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('account_budgets')) {
            Schema::create('account_budgets', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('account_id')->index();
                $table->string('fiscal_year', 16)->default('2026');
                $table->decimal('annual_budget_usd', 16, 2)->default(0);
                $table->decimal('monthly_budget_usd', 16, 2)->default(0);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'account_id', 'fiscal_year']);
            });
        }

        if (! Schema::hasTable('bank_rules')) {
            Schema::create('bank_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('rule_name', 120);
                $table->string('match_keyword', 120);
                $table->string('direction', 16)->default('any'); // any, money_in, money_out
                $table->unsignedBigInteger('account_id')->index();
                $table->decimal('vat_rate', 5, 2)->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('account_watchlist_items')) {
            Schema::create('account_watchlist_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('account_id')->index();
                $table->timestamps();
                $table->unique(['tenant_id', 'account_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_watchlist_items');
        Schema::dropIfExists('bank_rules');
        Schema::dropIfExists('account_budgets');
    }
};
