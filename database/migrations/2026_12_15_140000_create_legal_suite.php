<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_matters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('matter_number', 40);
            $t->string('title', 200);
            $t->string('practice_area', 40)->default('corporate'); // litigation, conveyancing, corporate, labour, estates, family, ip, debt_collection
            $t->string('client_name', 160);
            $t->string('opposing_party', 160)->nullable();
            $t->string('opposing_counsel', 160)->nullable();
            $t->string('court_forum', 120)->nullable();
            $t->string('case_reference', 80)->nullable();
            $t->string('lead_attorney', 120)->nullable();
            $t->string('billing_type', 24)->default('hourly'); // hourly, tariff_fixed, retainer, contingency
            $t->decimal('hourly_rate', 18, 2)->default(150.00);
            $t->string('currency', 8)->default('USD');
            $t->string('status', 24)->default('active'); // open, active, stayed, closed
            $t->date('opened_on');
            $t->timestamp('conflict_checked_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'matter_number']);
            $t->index(['tenant_id', 'status', 'practice_area']);
        });

        Schema::create('legal_court_dates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('matter_id');
            $t->string('event_type', 32)->default('court_hearing'); // court_hearing, filing_deadline, prescription_date, deeds_lodgement, client_consultation, arbitration
            $t->string('title', 180);
            $t->string('court_or_forum', 120)->nullable();
            $t->date('event_date');
            $t->string('event_time', 20)->nullable();
            $t->string('assigned_to', 120)->nullable();
            $t->string('status', 24)->default('scheduled'); // scheduled, completed, adjourned, missed
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'matter_id', 'event_date']);
        });

        Schema::create('legal_time_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('matter_id');
            $t->string('entry_type', 24)->default('time'); // time, disbursement, fixed_tariff
            $t->date('entry_date');
            $t->string('attorney_name', 120);
            $t->string('description', 255);
            $t->decimal('hours', 8, 2)->default(0);
            $t->decimal('rate', 18, 2)->default(0);
            $t->decimal('amount', 18, 2)->default(0);
            $t->boolean('billable')->default(true);
            $t->boolean('billed')->default(false);
            $t->string('reference', 80)->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'matter_id', 'billed']);
        });

        Schema::create('legal_trust_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('matter_id');
            $t->string('transaction_type', 24); // deposit, disbursement, fee_transfer, refund
            $t->date('transaction_date');
            $t->string('reference', 80)->nullable();
            $t->string('payee_or_payer', 160);
            $t->string('description', 255);
            $t->decimal('amount', 18, 2);
            $t->string('currency', 8)->default('USD');
            $t->decimal('running_balance', 18, 2)->default(0);
            $t->unsignedBigInteger('recorded_by')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'matter_id', 'transaction_date']);
        });

        Schema::create('legal_vault_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('matter_id');
            $t->string('title', 200);
            $t->string('document_type', 32)->default('contract'); // contract, pleading, deed, affidavit, correspondence, legislation, opinion
            $t->string('file_name', 200)->nullable();
            $t->string('file_path', 255)->nullable();
            $t->string('mime_type', 80)->nullable();
            $t->longText('extracted_text')->nullable();
            $t->json('ai_review')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->unsignedBigInteger('uploaded_by')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'matter_id']);
        });

        Schema::create('legal_ai_drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('matter_id')->nullable();
            $t->string('workflow_type', 40)->default('legal_opinion'); // letter_of_demand, contract_draft, legal_opinion, case_chronology, pleading_outline, board_resolution, custom_research
            $t->string('title', 200);
            $t->text('prompt');
            $t->longText('content');
            $t->string('model_used', 60)->default('mistral');
            $t->string('status', 24)->default('draft'); // draft, partner_reviewed, approved
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'matter_id']);
        });

        // Grant legal permissions to existing roles
        $roleMap = [
            'General Manager' => ['legal.view', 'legal.manage'],
            'Branch Manager' => ['legal.view', 'legal.manage'],
            'Accountant' => ['legal.view', 'legal.manage'],
            'Auditor' => ['legal.view'],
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

        // Register legal modules for existing tenants (enabled only for law_firm industry, optional for others)
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $industry = DB::table('companies')->where('tenant_id', $tenantId)->value('industry');
            $isLawFirm = $industry === 'law_firm';
            foreach (['legal_practice', 'legal_ai'] as $mKey) {
                $exists = DB::table('tenant_modules')
                    ->where('tenant_id', $tenantId)
                    ->where('key', $mKey)
                    ->exists();
                if (! $exists) {
                    DB::table('tenant_modules')->insert([
                        'tenant_id' => $tenantId,
                        'key' => $mKey,
                        'enabled' => $isLawFirm,
                        'settings' => json_encode(['preferred' => $isLawFirm]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_ai_drafts');
        Schema::dropIfExists('legal_vault_documents');
        Schema::dropIfExists('legal_trust_transactions');
        Schema::dropIfExists('legal_time_entries');
        Schema::dropIfExists('legal_court_dates');
        Schema::dropIfExists('legal_matters');
    }
};
