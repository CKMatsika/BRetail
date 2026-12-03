<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->unsignedInteger('device_id');
            $table->string('serial_no', 60);
            $table->string('activation_key', 20)->nullable();
            $table->string('model_name', 80)->default('BRetail-VFD');
            $table->string('model_version', 30)->default('1.0');
            $table->string('environment', 20)->default('simulator'); // simulator, test, production
            $table->string('operating_mode', 20)->default('Online'); // Online, Offline
            $table->string('key_algorithm', 20)->default('ECC'); // ECC (secp256r1), RSA
            $table->string('taxpayer_name', 250)->nullable();
            $table->string('taxpayer_tin', 20)->nullable();
            $table->string('vat_number', 20)->nullable();
            $table->string('branch_name', 250)->nullable();
            $table->json('branch_address')->nullable();
            $table->json('branch_contacts')->nullable();
            $table->string('qr_url', 255)->default('https://fdmstest.zimra.co.zw');
            $table->longText('private_key_encrypted')->nullable();
            $table->longText('csr_pem')->nullable();
            $table->longText('certificate_pem')->nullable();
            $table->timestamp('certificate_valid_till')->nullable();
            $table->json('applicable_taxes')->nullable();
            $table->string('status', 20)->default('pending'); // pending, active, suspended
            $table->unsignedInteger('current_fiscal_day_no')->default(0);
            $table->string('fiscal_day_status', 30)->default('FiscalDayClosed');
            $table->timestamp('fiscal_day_opened_at')->nullable();
            $table->unsignedBigInteger('last_receipt_global_no')->default(0);
            $table->unsignedInteger('last_receipt_counter')->default(0);
            $table->string('last_receipt_hash', 255)->nullable();
            $table->boolean('auto_fiscalise_sales')->default(false);
            $table->string('webhook_url', 500)->nullable();
            $table->string('webhook_secret', 120)->nullable();
            $table->timestamp('last_ping_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'device_id']);
        });

        Schema::create('fiscal_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('fiscal_device_id')->constrained('fiscal_devices')->cascadeOnDelete();
            $table->unsignedInteger('fiscal_day_no');
            $table->string('status', 30)->default('FiscalDayOpened');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->string('reconciliation_mode', 20)->nullable();
            $table->json('counters')->nullable();
            $table->json('device_signature')->nullable();
            $table->json('server_signature')->nullable();
            $table->unsignedInteger('receipt_count')->default(0);
            $table->string('closing_error_code', 60)->nullable();
            $table->timestamps();

            $table->unique(['fiscal_device_id', 'fiscal_day_no']);
        });

        Schema::create('fiscal_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('fiscal_device_id')->constrained('fiscal_devices')->cascadeOnDelete();
            $table->foreignId('fiscal_day_id')->nullable()->constrained('fiscal_days')->nullOnDelete();
            $table->unsignedInteger('fiscal_day_no');
            $table->unsignedBigInteger('trade_document_id')->nullable();
            $table->string('external_ref', 120)->nullable();
            $table->string('receipt_type', 20)->default('FiscalInvoice'); // FiscalInvoice, CreditNote, DebitNote
            $table->string('invoice_no', 60);
            $table->unsignedInteger('receipt_counter');
            $table->unsignedBigInteger('receipt_global_no');
            $table->timestamp('receipt_date');
            $table->string('currency', 10)->default('USD');
            $table->boolean('tax_inclusive')->default(true);
            $table->json('buyer_data')->nullable();
            $table->json('lines');
            $table->json('taxes');
            $table->json('payments');
            $table->decimal('receipt_total', 16, 2)->default(0);
            $table->text('receipt_notes')->nullable();
            $table->json('credit_debit_note')->nullable();
            $table->string('print_form', 20)->default('InvoiceA4'); // InvoiceA4, Receipt48
            $table->string('device_hash', 255);
            $table->text('device_signature');
            $table->string('previous_receipt_hash', 255)->nullable();
            $table->unsignedBigInteger('fdms_receipt_id')->nullable();
            $table->string('fdms_operation_id', 80)->nullable();
            $table->json('server_signature')->nullable();
            $table->string('qr_url', 500)->nullable();
            $table->string('qr_data', 255)->nullable();
            $table->string('verification_code', 30)->nullable();
            $table->string('status', 20)->default('pending'); // pending, fiscalised, failed
            $table->string('validation_color', 20)->nullable(); // Green, Yellow, Red, Grey
            $table->text('error_message')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamps();

            $table->unique(['fiscal_device_id', 'receipt_global_no']);
            $table->index(['tenant_id', 'invoice_no']);
            $table->index(['tenant_id', 'trade_document_id']);
        });

        Schema::create('fiscal_tax_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('fiscal_device_id')->constrained('fiscal_devices')->cascadeOnDelete();
            $table->string('source_code', 50); // e.g. VAT15, ZERO, EXEMPT, OUTPUT2
            $table->unsignedInteger('tax_id');
            $table->string('tax_code', 10); // e.g. A, B, C, D, 1, 2, 3
            $table->string('tax_name', 100);
            $table->decimal('tax_percent', 6, 2)->nullable();
            $table->boolean('is_exempt')->default(false);
            $table->timestamps();

            $table->unique(['fiscal_device_id', 'source_code']);
        });

        Schema::create('fiscal_currency_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('fiscal_device_id')->constrained('fiscal_devices')->cascadeOnDelete();
            $table->string('source_currency', 20);
            $table->string('zimra_currency', 10);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['fiscal_device_id', 'source_currency']);
        });

        Schema::create('fiscal_api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('fiscal_device_id')->constrained('fiscal_devices')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('app_name', 80)->default('CustomApp');
            $table->string('api_key', 80)->unique();
            $table->text('api_secret_encrypted');
            $table->boolean('active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Provision toggleable module for existing tenants (opt-in: disabled by default)
        $now = now();
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $exists = DB::table('tenant_modules')
                ->where('tenant_id', $tenantId)
                ->where('key', 'fiscalisation')
                ->exists();
            if (! $exists) {
                DB::table('tenant_modules')->insert([
                    'tenant_id' => $tenantId,
                    'key' => 'fiscalisation',
                    'enabled' => false,
                    'settings' => json_encode([]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Grant permissions to existing tenant roles
        $rolePerms = [
            'General Manager' => ['fiscalisation.view', 'fiscalisation.manage'],
            'Branch Manager' => ['fiscalisation.view', 'fiscalisation.manage'],
            'Accountant' => ['fiscalisation.view', 'fiscalisation.manage'],
            'Auditor' => ['fiscalisation.view'],
        ];
        foreach (DB::table('roles')->get() as $role) {
            $add = $rolePerms[$role->name] ?? null;
            if (! $add) {
                continue;
            }
            $current = json_decode($role->permissions ?? '[]', true) ?: [];
            $merged = array_values(array_unique(array_merge($current, $add)));
            DB::table('roles')->where('id', $role->id)->update([
                'permissions' => json_encode($merged),
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_api_keys');
        Schema::dropIfExists('fiscal_currency_mappings');
        Schema::dropIfExists('fiscal_tax_mappings');
        Schema::dropIfExists('fiscal_receipts');
        Schema::dropIfExists('fiscal_days');
        Schema::dropIfExists('fiscal_devices');
    }
};
