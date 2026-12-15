<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mfi_loan_products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('code', 32);
            $t->string('name', 160);
            $t->string('category', 32)->default('salary_ssb'); // salary_ssb, private_payroll, sme_working_capital, asset_backed, group_solidarity, order_finance
            $t->string('currency', 10)->default('USD');
            $t->string('interest_method', 24)->default('reducing_balance'); // flat, reducing_balance
            $t->decimal('interest_rate_monthly', 8, 3)->default(10.000); // % per month
            $t->decimal('establishment_fee_percent', 6, 2)->default(5.00);
            $t->decimal('insurance_fee_percent', 6, 2)->default(1.00);
            $t->decimal('penalty_rate_monthly', 6, 2)->default(5.00);
            $t->decimal('min_amount', 18, 2)->default(50);
            $t->decimal('max_amount', 18, 2)->default(25000);
            $t->unsignedSmallInteger('min_tenure_months')->default(1);
            $t->unsignedSmallInteger('max_tenure_months')->default(24);
            $t->decimal('max_dti_percent', 5, 2)->default(40.00); // Max instalment-to-net-salary ratio
            $t->boolean('requires_collateral')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['tenant_id', 'active']);
        });

        Schema::create('mfi_borrowers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('borrower_code', 32);
            $t->string('full_name', 160);
            $t->string('gender', 16)->default('unspecified'); // male, female, corporate, unspecified (for RBZ gender stats)
            $t->string('national_id', 64);
            $t->string('phone', 40);
            $t->string('email', 160)->nullable();
            $t->string('borrower_type', 32)->default('civil_servant'); // civil_servant, private_employee, sme_business, group_member
            $t->string('ec_number', 40)->nullable(); // Zimbabwe SSB Civil Service EC Number
            $t->string('employer_name', 160)->nullable();
            $t->string('sector', 40)->default('consumption'); // consumption, agriculture, retail_trade, manufacturing, services, housing, transport
            $t->decimal('monthly_net_income', 18, 2)->default(0);
            $t->string('payout_channel', 32)->default('ecocash'); // ecocash, innbucks, bank_transfer, cash_vault
            $t->string('payout_account', 120)->nullable();
            $t->string('next_of_kin_name', 120)->nullable();
            $t->string('next_of_kin_phone', 40)->nullable();
            $t->string('kyc_status', 24)->default('pending'); // pending, verified, flagged_pep, rejected
            $t->boolean('is_pep')->default(false); // FIU Politically Exposed Person flag
            $t->unsignedBigInteger('managed_document_id')->nullable(); // Link to Document Hub KYC pack
            $t->text('address')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'branch_id', 'kyc_status']);
            $t->index(['tenant_id', 'ec_number']);
        });

        Schema::create('mfi_loans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('borrower_id');
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('loan_officer_id')->nullable();
            $t->string('loan_number', 40);
            $t->string('currency', 10)->default('USD');
            $t->decimal('principal_amount', 18, 2);
            $t->unsignedSmallInteger('tenure_months');
            $t->string('interest_method', 24)->default('reducing_balance');
            $t->decimal('interest_rate_monthly', 8, 3);
            $t->decimal('establishment_fee', 18, 2)->default(0);
            $t->decimal('insurance_fee', 18, 2)->default(0);
            $t->decimal('total_interest', 18, 2)->default(0);
            $t->decimal('total_repayable', 18, 2)->default(0);
            $t->decimal('monthly_instalment', 18, 2)->default(0);
            $t->decimal('principal_paid', 18, 2)->default(0);
            $t->decimal('interest_paid', 18, 2)->default(0);
            $t->decimal('fees_paid', 18, 2)->default(0);
            $t->decimal('penalties_charged', 18, 2)->default(0);
            $t->decimal('penalties_paid', 18, 2)->default(0);
            $t->decimal('outstanding_balance', 18, 2)->default(0);
            $t->decimal('dti_ratio_percent', 6, 2)->default(0);
            $t->string('status', 28)->default('pending_approval'); // pending_approval, approved, active, settled, defaulted, written_off, rejected
            $t->date('application_date');
            $t->date('disbursement_date')->nullable();
            $t->date('first_repayment_date')->nullable();
            $t->date('maturity_date')->nullable();
            $t->string('disbursement_channel', 32)->nullable(); // ecocash, innbucks, bank_transfer, cash_vault
            $t->string('disbursement_reference', 80)->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->unsignedBigInteger('disbursed_by')->nullable();
            $t->unsignedBigInteger('disbursement_journal_id')->nullable();
            $t->unsignedBigInteger('managed_document_id')->nullable();
            $t->text('purpose')->nullable();
            $t->text('approval_notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'branch_id', 'status']);
            $t->index(['tenant_id', 'borrower_id']);
        });

        Schema::create('mfi_loan_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('loan_id');
            $t->unsignedSmallInteger('instalment_no');
            $t->date('due_date');
            $t->decimal('principal_due', 18, 2)->default(0);
            $t->decimal('interest_due', 18, 2)->default(0);
            $t->decimal('fees_due', 18, 2)->default(0);
            $t->decimal('total_due', 18, 2)->default(0);
            $t->decimal('principal_paid', 18, 2)->default(0);
            $t->decimal('interest_paid', 18, 2)->default(0);
            $t->decimal('fees_paid', 18, 2)->default(0);
            $t->decimal('penalty_paid', 18, 2)->default(0);
            $t->string('status', 20)->default('pending'); // pending, partial, paid, overdue
            $t->date('paid_date')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'loan_id', 'due_date']);
        });

        Schema::create('mfi_repayments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('loan_id');
            $t->string('receipt_number', 40);
            $t->date('payment_date');
            $t->string('currency', 10)->default('USD');
            $t->decimal('amount', 18, 2);
            $t->decimal('allocated_penalty', 18, 2)->default(0);
            $t->decimal('allocated_interest', 18, 2)->default(0);
            $t->decimal('allocated_fees', 18, 2)->default(0);
            $t->decimal('allocated_principal', 18, 2)->default(0);
            $t->string('channel', 32)->default('cash_vault'); // ssb_deduction, payroll_deduction, ecocash, innbucks, bank_transfer, cash_vault
            $t->string('reference', 80)->nullable();
            $t->string('batch_code', 40)->nullable(); // For SSB / corporate payroll bulk runs
            $t->unsignedBigInteger('recorded_by')->nullable();
            $t->unsignedBigInteger('journal_batch_id')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'loan_id', 'payment_date']);
        });

        Schema::create('mfi_collaterals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('loan_id');
            $t->string('collateral_type', 40)->default('motor_vehicle'); // motor_vehicle, title_deed, household_chattel, business_equipment, guarantor_surety
            $t->string('description', 255);
            $t->string('identifier', 120)->nullable(); // Reg No / Deed No / Serial / Guarantor ID
            $t->decimal('forced_sale_value', 18, 2)->default(0);
            $t->decimal('market_value', 18, 2)->default(0);
            $t->string('custody_status', 28)->default('pledged'); // pledged, held_in_vault, released, repossessed
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'loan_id']);
        });

        // Grant permissions to existing roles
        $roleMap = [
            'General Manager' => ['mfi.view', 'mfi.originate', 'mfi.approve', 'mfi.manage'],
            'Branch Manager' => ['mfi.view', 'mfi.originate', 'mfi.approve'],
            'Accountant' => ['mfi.view', 'mfi.originate', 'mfi.approve', 'mfi.manage'],
            'Sales Assistant' => ['mfi.view', 'mfi.originate'],
            'Auditor' => ['mfi.view'],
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

        // Register microfinance modules for existing tenants (disabled by default until opted-in or preset applied)
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            foreach (['microfinance_lending', 'microfinance_portfolio'] as $modKey) {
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
        Schema::dropIfExists('mfi_collaterals');
        Schema::dropIfExists('mfi_repayments');
        Schema::dropIfExists('mfi_loan_schedules');
        Schema::dropIfExists('mfi_loans');
        Schema::dropIfExists('mfi_borrowers');
        Schema::dropIfExists('mfi_loan_products');
    }
};
