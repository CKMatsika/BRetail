<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mfi_borrowers', function (Blueprint $t) {
            $t->string('portal_pin_hash', 255)->nullable()->after('address');
            $t->string('portal_token', 80)->nullable()->index()->after('portal_pin_hash');
        });

        Schema::table('companies', function (Blueprint $t) {
            $t->string('mfi_portal_slug', 100)->nullable()->unique()->after('name');
        });

        foreach (DB::table('companies')->get(['id', 'tenant_id', 'name']) as $c) {
            $slug = Str::slug((string) $c->name ?: 'mfi').'-'.$c->tenant_id;
            DB::table('companies')->where('id', $c->id)->update(['mfi_portal_slug' => $slug]);
        }
    }

    public function down(): void
    {
        Schema::table('mfi_borrowers', function (Blueprint $t) {
            $t->dropColumn(['portal_pin_hash', 'portal_token']);
        });
        Schema::table('companies', function (Blueprint $t) {
            $t->dropColumn('mfi_portal_slug');
        });
    }
};
