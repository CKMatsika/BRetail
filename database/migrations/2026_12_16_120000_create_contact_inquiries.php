<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_inquiries', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('company', 160)->nullable();
            $t->string('email', 160);
            $t->string('phone', 40)->nullable();
            $t->string('industry', 60)->nullable();
            $t->string('topic', 40)->default('sales');
            $t->text('message');
            $t->string('ip_address', 64)->nullable();
            $t->json('recipients')->nullable();
            $t->timestamp('emailed_at')->nullable();
            $t->timestamps();
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_inquiries');
    }
};
