<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Service Desk & Warranty Tickets
        Schema::create('service_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->string('ticket_number', 40);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->string('product_name', 180)->nullable();
            $t->string('serial_number', 120)->nullable();
            $t->string('subject', 200);
            $t->text('description')->nullable();
            $t->string('category', 30)->default('repair'); // warranty, repair, maintenance, installation, support
            $t->string('priority', 20)->default('normal'); // low, normal, high, urgent
            $t->string('status', 30)->default('open'); // open, in_progress, awaiting_parts, resolved, closed
            $t->boolean('warranty_covered')->default(false);
            $t->date('warranty_expires_on')->nullable();
            $t->string('assigned_to', 120)->nullable();
            $t->date('sla_due_date')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->text('resolution_notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['tenant_id', 'ticket_number']);
            $t->index(['tenant_id', 'status']);
        });

        Schema::create('service_ticket_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->foreignId('ticket_id')->constrained('service_tickets')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('note');
            $t->decimal('hours_spent', 8, 2)->default(0);
            $t->decimal('parts_cost', 14, 2)->default(0);
            $t->timestamps();
            $t->index(['tenant_id', 'ticket_id']);
        });

        // 2. Fixed Assets & Fleet Management
        Schema::create('fixed_assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->string('asset_tag', 40);
            $t->string('name', 180);
            $t->string('category', 40)->default('vehicle'); // vehicle, machinery, equipment, it_hardware, furniture, building
            $t->string('registration_number', 80)->nullable();
            $t->string('serial_number', 120)->nullable();
            $t->unsignedBigInteger('branch_id');
            $t->date('purchase_date');
            $t->decimal('purchase_cost', 18, 2);
            $t->decimal('salvage_value', 18, 2)->default(0);
            $t->unsignedSmallInteger('useful_life_months')->default(60);
            $t->decimal('accumulated_depreciation', 18, 2)->default(0);
            $t->char('currency', 3)->default('USD');
            $t->string('status', 30)->default('active'); // active, in_maintenance, disposed
            $t->date('insurance_expiry')->nullable();
            $t->date('license_expiry')->nullable();
            $t->date('last_depreciated_on')->nullable();
            $t->string('assigned_to', 120)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'asset_tag']);
            $t->index(['tenant_id', 'status']);
        });

        Schema::create('asset_maintenance_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->foreignId('asset_id')->constrained('fixed_assets')->cascadeOnDelete();
            $t->date('service_date');
            $t->string('service_type', 40)->default('service'); // service, repair, inspection, insurance_renewal, license_renewal
            $t->string('vendor', 160)->nullable();
            $t->string('odometer_reading', 60)->nullable();
            $t->decimal('cost', 14, 2)->default(0);
            $t->date('next_service_date')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'asset_id']);
        });

        // 3. WhatsApp & Email Campaigns
        Schema::create('marketing_campaigns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->string('name', 180);
            $t->string('channel', 24)->default('both'); // email, whatsapp, both
            $t->string('audience', 40)->default('all_customers'); // all_customers, loyalty_enrolled, with_email, with_phone
            $t->string('subject', 200)->nullable();
            $t->text('message');
            $t->string('status', 24)->default('draft'); // draft, sent
            $t->unsignedInteger('recipients_count')->default(0);
            $t->unsignedInteger('sent_count')->default(0);
            $t->timestamp('sent_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tenant_id', 'status']);
        });

        // Provision all 3 Tier 2 modules for existing tenants
        $tenantIds = DB::table('tenants')->pluck('id');
        foreach ($tenantIds as $tenantId) {
            foreach (['servicedesk', 'assets', 'campaigns'] as $key) {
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
        Schema::dropIfExists('marketing_campaigns');
        Schema::dropIfExists('asset_maintenance_logs');
        Schema::dropIfExists('fixed_assets');
        Schema::dropIfExists('service_ticket_logs');
        Schema::dropIfExists('service_tickets');
        DB::table('tenant_modules')->whereIn('key', ['servicedesk', 'assets', 'campaigns'])->delete();
    }
};
