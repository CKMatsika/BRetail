<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('divisions')) {
            Schema::create('divisions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('code', 24);
                $table->string('name', 120);
                $table->string('trading_name', 160)->nullable();
                $table->string('industry_focus', 60)->nullable();
                $table->string('head_name', 120)->nullable();
                $table->string('invoice_prefix', 20)->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->unique(['tenant_id', 'code']);
            });
        }

        if (Schema::hasTable('branches') && ! Schema::hasColumn('branches', 'division_id')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->unsignedBigInteger('division_id')->nullable()->after('tenant_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('branches') && Schema::hasColumn('branches', 'division_id')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->dropColumn('division_id');
            });
        }
        Schema::dropIfExists('divisions');
    }
};
