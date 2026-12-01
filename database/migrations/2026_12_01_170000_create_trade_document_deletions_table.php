<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_document_deletions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained();
            $t->unsignedBigInteger('document_id');
            $t->foreign(['tenant_id', 'document_id'])->references(['tenant_id', 'id'])->on('trade_documents');
            $t->unsignedBigInteger('actor_id');
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users');
            $t->string('reason', 255)->nullable();
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'document_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_document_deletions');
    }
};
