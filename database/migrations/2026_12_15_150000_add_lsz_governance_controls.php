<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('legal_matters') && ! Schema::hasColumn('legal_matters', 'last_statement_sent_at')) {
            Schema::table('legal_matters', function (Blueprint $t) {
                $t->timestamp('last_statement_sent_at')->nullable()->after('conflict_checked_at');
                $t->boolean('is_confidential')->default(false)->after('last_statement_sent_at');
                $t->json('ethical_wall_user_ids')->nullable()->after('is_confidential');
            });
        }

        if (Schema::hasTable('legal_trust_transactions') && ! Schema::hasColumn('legal_trust_transactions', 'approval_status')) {
            Schema::table('legal_trust_transactions', function (Blueprint $t) {
                $t->string('approval_status', 24)->default('approved')->after('running_balance'); // pending_approval, approved, rejected
                $t->unsignedBigInteger('approved_by')->nullable()->after('approval_status');
                $t->timestamp('approved_at')->nullable()->after('approved_by');
                $t->string('rejection_reason', 255)->nullable()->after('approved_at');
            });
        }

        Schema::create('legal_trust_reconciliations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('reconciliation_month', 7); // YYYY-MM
            $t->date('statement_date');
            $t->string('currency', 8)->default('USD');
            $t->decimal('bank_statement_balance', 18, 2)->default(0);
            $t->decimal('deposits_in_transit', 18, 2)->default(0);
            $t->decimal('unpresented_payments', 18, 2)->default(0);
            $t->decimal('adjusted_bank_balance', 18, 2)->default(0);
            $t->decimal('trust_cashbook_balance', 18, 2)->default(0);
            $t->decimal('client_subledger_total', 18, 2)->default(0);
            $t->decimal('variance_bank_vs_cashbook', 18, 2)->default(0);
            $t->decimal('variance_cashbook_vs_clients', 18, 2)->default(0);
            $t->boolean('is_balanced')->default(false);
            $t->boolean('zero_negative_ledgers')->default(true);
            $t->string('status', 24)->default('draft'); // draft, certified
            $t->unsignedBigInteger('prepared_by')->nullable();
            $t->unsignedBigInteger('certified_by')->nullable();
            $t->timestamp('certified_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'reconciliation_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_trust_reconciliations');

        if (Schema::hasTable('legal_trust_transactions') && Schema::hasColumn('legal_trust_transactions', 'approval_status')) {
            Schema::table('legal_trust_transactions', function (Blueprint $t) {
                $t->dropColumn(['approval_status', 'approved_by', 'approved_at', 'rejection_reason']);
            });
        }

        if (Schema::hasTable('legal_matters') && Schema::hasColumn('legal_matters', 'last_statement_sent_at')) {
            Schema::table('legal_matters', function (Blueprint $t) {
                $t->dropColumn(['last_statement_sent_at', 'is_confidential', 'ethical_wall_user_ids']);
            });
        }
    }
};
