<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('practice_clients')) {
            Schema::create('practice_clients', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('client_code', 40);
                $table->string('client_name', 160);
                $table->string('bp_number', 60)->nullable();
                $table->string('vat_number', 60)->nullable();
                $table->string('service_scope', 40)->default('bookkeeping_tax'); // bookkeeping_tax, statutory_audit, internal_audit, advisory
                $table->string('financial_year_end', 20)->default('31 Dec');
                $table->string('partner_in_charge', 120)->nullable();
                $table->string('vat_filing_status', 30)->default('up_to_date');
                $table->string('qpd_status', 30)->default('up_to_date');
                $table->string('monthly_close_status', 30)->default('open'); // open, in_review, locked
                $table->string('auditor_portal_url', 255)->nullable();
                $table->decimal('annual_retainer_usd', 14, 2)->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('audit_engagements')) {
            Schema::create('audit_engagements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('practice_client_id')->nullable()->index();
                $table->string('engagement_code', 40);
                $table->string('audit_type', 30)->default('external_isa'); // external_isa, internal_risk, forensic, tax_health
                $table->string('client_or_unit_name', 160);
                $table->string('fiscal_year', 20)->default('FY2026');
                $table->string('lead_partner', 120)->nullable();
                $table->string('audit_manager', 120)->nullable();
                $table->boolean('independence_confirmed')->default(true);
                $table->string('materiality_basis', 40)->default('revenue_1pct'); // pbt_5pct, revenue_1pct, assets_1pct
                $table->decimal('benchmark_amount_usd', 16, 2)->default(0);
                $table->decimal('overall_materiality_usd', 16, 2)->default(0);
                $table->decimal('performance_materiality_usd', 16, 2)->default(0);
                $table->decimal('trivial_threshold_usd', 16, 2)->default(0);
                $table->string('stage', 30)->default('planning'); // planning, fieldwork, review, reporting, signed_off
                $table->string('opinion_type', 30)->default('pending'); // pending, unmodified, qualified, adverse, disclaimer
                $table->text('executive_summary')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('audit_working_papers')) {
            Schema::create('audit_working_papers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('engagement_id')->index();
                $table->string('wp_ref', 30); // e.g. A-100, C-200, REV-01
                $table->string('section', 60); // Planning, Cash & Bank, Receivables, Inventory, Revenue, Payroll, Controls
                $table->string('title', 180);
                $table->string('isa_reference', 40)->nullable(); // ISA 315, ISA 330, ISA 530
                $table->string('prepared_by', 120)->nullable();
                $table->string('reviewed_by', 120)->nullable();
                $table->string('test_result', 30)->default('in_progress'); // in_progress, pass, exception, reviewed
                $table->integer('sample_size')->default(0);
                $table->decimal('sample_value_usd', 16, 2)->default(0);
                $table->text('procedures_and_conclusion')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('audit_pbc_requests')) {
            Schema::create('audit_pbc_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('engagement_id')->index();
                $table->string('pbc_code', 30);
                $table->string('item_title', 180);
                $table->string('requested_from', 120)->nullable();
                $table->date('due_date')->nullable();
                $table->string('status', 30)->default('requested'); // requested, provided, accepted, overdue
                $table->text('client_notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('audit_adjustments')) {
            Schema::create('audit_adjustments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('engagement_id')->index();
                $table->string('aaje_code', 30);
                $table->string('adjustment_type', 20)->default('aaje'); // aaje (posted), sum (unadjusted)
                $table->string('debit_account', 120);
                $table->string('credit_account', 120);
                $table->decimal('amount_usd', 16, 2);
                $table->string('status', 20)->default('proposed'); // proposed, accepted, waived_immaterial
                $table->text('rationale')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('audit_findings')) {
            Schema::create('audit_findings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('engagement_id')->nullable()->index();
                $table->string('finding_code', 30);
                $table->string('audit_stream', 20)->default('internal'); // internal, external
                $table->string('department_or_area', 100);
                $table->string('title', 180);
                $table->string('severity', 20)->default('high'); // critical, high, medium, low
                $table->text('criteria')->nullable();
                $table->text('condition_detail')->nullable();
                $table->text('root_cause')->nullable();
                $table->text('impact_effect')->nullable();
                $table->text('recommendation')->nullable();
                $table->text('management_response')->nullable();
                $table->string('action_owner', 120)->nullable();
                $table->date('remediation_due_date')->nullable();
                $table->string('status', 30)->default('open'); // open, in_progress, remediated, overdue
                $table->boolean('is_repeat_finding')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('auditor_access_passes')) {
            Schema::create('auditor_access_passes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('auditor_firm_name', 160);
                $table->string('auditor_name', 120);
                $table->string('auditor_email', 160)->nullable();
                $table->string('fiscal_year', 20)->default('FY2026');
                $table->string('access_token', 80)->unique();
                $table->timestamp('expires_at');
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('issued_by_user_id')->nullable();
                $table->timestamps();
            });
        }

        // Seed module rows for existing tenants (disabled by default to avoid cluttering non-accounting orgs)
        if (Schema::hasTable('tenants') && Schema::hasTable('tenant_modules')) {
            $tenantIds = DB::table('tenants')->pluck('id');
            foreach ($tenantIds as $tid) {
                foreach (['accounting_audit_practice', 'internal_audit'] as $key) {
                    $exists = DB::table('tenant_modules')->where('tenant_id', $tid)->where('key', $key)->exists();
                    if (! $exists) {
                        DB::table('tenant_modules')->insert([
                            'tenant_id' => $tid,
                            'key' => $key,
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
        Schema::dropIfExists('auditor_access_passes');
        Schema::dropIfExists('audit_findings');
        Schema::dropIfExists('audit_adjustments');
        Schema::dropIfExists('audit_pbc_requests');
        Schema::dropIfExists('audit_working_papers');
        Schema::dropIfExists('audit_engagements');
        Schema::dropIfExists('practice_clients');
    }
};
