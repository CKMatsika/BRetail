<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('division_allocations')) {
            Schema::create('division_allocations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('entity_type', 32); // trade_document | journal_batch | purchase_order | pos_sale
                $table->unsignedBigInteger('entity_id');
                $table->unsignedBigInteger('division_id')->nullable()->index();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('reason', 255)->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'entity_type', 'entity_id'], 'division_alloc_unique');
                $table->index(['tenant_id', 'entity_type', 'division_id'], 'division_alloc_lookup');
            });
        }

        // Migrate any existing division_id tags from mutable columns into division_allocations
        // without touching immutable financial tables or triggering DB guards.
        foreach ([
            'trade_documents' => 'trade_document',
            'purchase_orders' => 'purchase_order',
            'pos_sales' => 'pos_sale',
        ] as $table => $entityType) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'division_id')) {
                $existing = DB::table($table)
                    ->whereNotNull('division_id')
                    ->select('tenant_id', 'id', 'division_id')
                    ->get();

                foreach ($existing as $row) {
                    DB::table('division_allocations')->updateOrInsert(
                        [
                            'tenant_id' => $row->tenant_id,
                            'entity_type' => $entityType,
                            'entity_id' => $row->id,
                        ],
                        [
                            'division_id' => $row->division_id,
                            'reason' => 'Migrated from historical division column',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ],
                    );
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('division_allocations');
    }
};
