<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. COBE Act [Chapter 24:31] Statutory Registers (Directors, Shareholders, Beneficial Owners, Officers)
        Schema::create('governance_registers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('register_type', 32)->default('director'); // director, shareholder, beneficial_owner, company_officer, subsidiary
            $t->string('full_name', 180);
            $t->string('id_or_reg_number', 80)->nullable();
            $t->string('role_or_class', 120)->nullable(); // e.g. Executive Director, Ordinary Shares
            $t->decimal('shareholding_count', 18, 2)->default(0);
            $t->decimal('shareholding_percent', 6, 2)->default(0);
            $t->date('appointed_on')->nullable();
            $t->date('resigned_on')->nullable();
            $t->string('status', 24)->default('active'); // active, resigned, transferred
            $t->unsignedBigInteger('managed_document_id')->nullable(); // Links to DocumentHub
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'register_type', 'status']);
        });

        // 2. Board, Committee & AGM Meetings + Resolutions
        Schema::create('governance_meetings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('meeting_type', 32)->default('board'); // board, agm, egm, audit_risk, remco
            $t->string('title', 200);
            $t->date('meeting_date');
            $t->string('location_or_link', 180)->nullable();
            $t->string('chairperson', 120)->nullable();
            $t->boolean('quorum_met')->default(true);
            $t->string('attendees_summary', 255)->nullable();
            $t->text('minutes_summary')->nullable();
            $t->json('resolutions')->nullable();
            $t->string('status', 24)->default('scheduled'); // scheduled, held, minutes_approved
            $t->unsignedBigInteger('managed_document_id')->nullable(); // Links to Board Pack / Signed Minutes in DocumentHub
            $t->timestamps();
            $t->index(['tenant_id', 'meeting_date']);
        });

        // 3. Contract Lifecycle Management (CLM) & Renewal Radar
        Schema::create('corporate_contracts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('contract_number', 60);
            $t->string('title', 200);
            $t->string('counterparty', 180);
            $t->string('contract_type', 32)->default('supplier'); // supplier, client_sla, lease, loan_facility, joint_venture, employment, nda, insurance
            $t->string('currency', 8)->default('USD');
            $t->decimal('contract_value', 18, 2)->default(0);
            $t->date('start_date');
            $t->date('expiry_date')->nullable();
            $t->unsignedSmallInteger('notice_days')->default(60);
            $t->boolean('auto_renews')->default(false);
            $t->string('owner_name', 120)->nullable();
            $t->string('approval_stage', 32)->default('draft'); // draft, legal_review, finance_review, ceo_approved, signed, expired, terminated
            $t->unsignedBigInteger('managed_document_id')->nullable(); // Links to Signed Contract in DocumentHub
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'approval_stage', 'expiry_date']);
        });

        // 4. External Counsel Briefs, Legal Spend & Contingent Liability Provisions
        Schema::create('external_counsel_briefs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('brief_number', 60);
            $t->string('law_firm_name', 180);
            $t->string('lead_counsel', 120)->nullable();
            $t->string('matter_title', 200);
            $t->string('category', 32)->default('litigation'); // litigation, corporate, labour, regulatory, conveyancing
            $t->string('currency', 8)->default('USD');
            $t->decimal('fee_budget', 18, 2)->default(0);
            $t->decimal('actual_billed', 18, 2)->default(0);
            $t->decimal('contingent_liability_provision', 18, 2)->default(0);
            $t->string('risk_rating', 24)->default('medium'); // low, medium, high
            $t->string('status', 24)->default('active'); // active, settled, closed
            $t->unsignedBigInteger('managed_document_id')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'status']);
        });

        // Grant permissions to existing roles
        $roleMap = [
            'General Manager' => ['governance.view', 'governance.manage'],
            'Branch Manager' => ['governance.view', 'governance.manage'],
            'Accountant' => ['governance.view', 'governance.manage'],
            'Auditor' => ['governance.view'],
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

        // Register module for existing tenants (enabled as optional)
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $exists = DB::table('tenant_modules')
                ->where('tenant_id', $tenantId)
                ->where('key', 'corporate_governance')
                ->exists();
            if (! $exists) {
                DB::table('tenant_modules')->insert([
                    'tenant_id' => $tenantId,
                    'key' => 'corporate_governance',
                    'enabled' => true,
                    'settings' => json_encode(['preferred' => false]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('external_counsel_briefs');
        Schema::dropIfExists('corporate_contracts');
        Schema::dropIfExists('governance_meetings');
        Schema::dropIfExists('governance_registers');
    }
};
