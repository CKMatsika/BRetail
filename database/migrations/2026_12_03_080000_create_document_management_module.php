<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 30)->default('upload'); // upload, camera, mobile_qr
            $table->string('original_filename', 255);
            $table->string('storage_path', 500);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->default(0);

            // Classification & extracted structured metadata
            $table->string('detected_type', 40)->default('general');
            $table->decimal('confidence_score', 5, 2)->default(0);
            $table->string('title', 255);
            $table->string('document_number', 120)->nullable();
            $table->string('counterparty_name', 180)->nullable();
            $table->date('document_date')->nullable();
            $table->date('due_date')->nullable();
            $table->char('currency', 3)->default('USD');
            $table->decimal('subtotal', 24, 4)->nullable();
            $table->decimal('tax_amount', 24, 4)->nullable();
            $table->decimal('total_amount', 24, 4)->nullable();
            $table->json('extracted_data')->nullable();
            $table->longText('extracted_text')->nullable();

            // Workflow & routing link
            $table->string('status', 30)->default('pending_review'); // pending_review, processed, archived, rejected
            $table->string('target_module', 40)->nullable();
            $table->string('linked_type', 60)->nullable();
            $table->unsignedBigInteger('linked_id')->nullable();
            $table->string('linked_reference', 120)->nullable();
            $table->text('processing_notes')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'detected_type']);
            $table->index(['tenant_id', 'created_at']);
        });

        // Provision the documents module for all existing tenants
        $tenantIds = DB::table('tenants')->pluck('id');
        foreach ($tenantIds as $tenantId) {
            DB::table('tenant_modules')->updateOrInsert(
                ['tenant_id' => $tenantId, 'key' => 'documents'],
                ['enabled' => false, 'settings' => json_encode(['preferred' => false]), 'created_at' => now(), 'updated_at' => now()],
            );
        }

        // Grant default documents permissions to existing tenant roles
        $roleMap = config('documents.role_permissions', []);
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
        Schema::dropIfExists('managed_documents');
        DB::table('tenant_modules')->where('key', 'documents')->delete();
    }
};
