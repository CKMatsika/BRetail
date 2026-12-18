<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('trade_document_archives')) {
            Schema::create('trade_document_archives', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('document_id');
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('reason', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->unique(['tenant_id', 'document_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_document_archives');
    }
};
