<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Projects & Job Costing
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->string('code', 40);
            $t->string('name', 200);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('tender_id')->nullable();
            $t->unsignedBigInteger('quote_id')->nullable();
            $t->string('status', 30)->default('planning'); // planning, in_progress, on_hold, completed, cancelled
            $t->date('start_date')->nullable();
            $t->date('due_date')->nullable();
            $t->char('currency', 3)->default('USD');
            $t->decimal('budget_revenue', 18, 2)->default(0);
            $t->decimal('budget_cost', 18, 2)->default(0);
            $t->string('manager_name', 120)->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'code']);
            $t->index(['tenant_id', 'status']);
        });

        Schema::create('project_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $t->string('title', 200);
            $t->string('status', 24)->default('todo'); // todo, in_progress, done
            $t->date('due_date')->nullable();
            $t->string('assigned_to', 120)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'project_id']);
        });

        Schema::create('project_costs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $t->date('cost_date');
            $t->string('category', 40)->default('materials'); // materials, labor, subcontractor, equipment, transport, other
            $t->string('description', 255);
            $t->string('reference', 100)->nullable();
            $t->decimal('amount', 18, 2);
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tenant_id', 'project_id']);
        });

        // 2. CRM & Sales Pipeline
        Schema::create('crm_leads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('quote_id')->nullable();
            $t->string('company_name', 180);
            $t->string('contact_name', 140)->nullable();
            $t->string('email', 180)->nullable();
            $t->string('phone', 60)->nullable();
            $t->string('source', 60)->default('inbound');
            $t->string('stage', 30)->default('new'); // new, contacted, qualified, proposal, won, lost
            $t->decimal('expected_value', 18, 2)->default(0);
            $t->char('currency', 3)->default('USD');
            $t->date('expected_close_date')->nullable();
            $t->date('next_follow_up')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'stage']);
        });

        Schema::create('crm_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->foreignId('lead_id')->constrained('crm_leads')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('type', 30)->default('note'); // call, email, meeting, whatsapp, note
            $t->string('subject', 200);
            $t->text('notes')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'lead_id']);
        });

        // 3. Digital Signatures (Sign)
        Schema::create('document_signatures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('document_id')->nullable(); // optional trade_documents.id
            $t->string('title', 200);
            $t->string('signer_name', 160);
            $t->string('signer_email', 180)->nullable();
            $t->string('signer_title', 120)->nullable();
            $t->string('signature_type', 20)->nullable(); // typed, drawn
            $t->longText('signature_data')->nullable();
            $t->string('status', 24)->default('pending'); // pending, signed, declined
            $t->string('token', 64)->unique();
            $t->timestamp('signed_at')->nullable();
            $t->string('signer_ip', 64)->nullable();
            $t->string('signer_user_agent', 255)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tenant_id', 'status']);
            $t->index(['tenant_id', 'document_id']);
        });

        // 4. Recurring Billing & Retainers
        Schema::create('recurring_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->string('name', 180);
            $t->string('frequency', 24)->default('monthly'); // weekly, monthly, quarterly, annually
            $t->unsignedSmallInteger('interval_count')->default(1);
            $t->date('next_run_date');
            $t->date('end_date')->nullable();
            $t->timestamp('last_run_at')->nullable();
            $t->unsignedBigInteger('last_document_id')->nullable();
            $t->char('currency', 3)->default('USD');
            $t->boolean('auto_email')->default(false);
            $t->string('status', 24)->default('active'); // active, paused, completed
            $t->json('items'); // [{variant_id, description, quantity, unit_price, discount_percent}]
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tenant_id', 'status', 'next_run_date']);
        });

        // Provision all 4 optional modules for existing tenants
        $tenantIds = DB::table('tenants')->pluck('id');
        foreach ($tenantIds as $tenantId) {
            foreach (['projects', 'crm', 'signatures', 'recurring'] as $key) {
                DB::table('tenant_modules')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'key' => $key],
                    ['enabled' => false, 'settings' => json_encode(['preferred' => false]), 'created_at' => now(), 'updated_at' => now()],
                );
            }
        }

        // Grant default permissions to existing roles
        $roleMap = config('suite.role_permissions', []);
        foreach ($roleMap as $roleName => $perms) {
            $roles = DB::table('roles')->where('name', $roleName)->get();
            foreach ($roles as $role) {
                $existing = json_decode($role->permissions ?? '[]', true) ?: [];
                $merged = array_values(array_unique([...$existing, ...$perms]));
                DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($merged)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_schedules');
        Schema::dropIfExists('document_signatures');
        Schema::dropIfExists('crm_activities');
        Schema::dropIfExists('crm_leads');
        Schema::dropIfExists('project_costs');
        Schema::dropIfExists('project_tasks');
        Schema::dropIfExists('projects');
        DB::table('tenant_modules')->whereIn('key', ['projects', 'crm', 'signatures', 'recurring'])->delete();
    }
};
