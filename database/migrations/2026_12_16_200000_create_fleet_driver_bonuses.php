<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_driver_bonuses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('period_label', 20); // e.g. 2026-12
            $t->string('driver_name', 120);
            $t->unsignedBigInteger('employee_id')->nullable(); // Optional link to HR Employee
            $t->unsignedInteger('trips_completed')->default(0);
            $t->decimal('revenue_generated_usd', 18, 2)->default(0);
            $t->decimal('fuel_efficiency_l100km', 8, 2)->default(0);
            $t->unsignedSmallInteger('theft_alerts_count')->default(0);
            $t->decimal('performance_score', 5, 1)->default(100);
            $t->decimal('base_trip_bonus_usd', 18, 2)->default(0);
            $t->decimal('fuel_saving_bonus_usd', 18, 2)->default(0);
            $t->decimal('penalty_deduction_usd', 18, 2)->default(0);
            $t->decimal('net_bonus_usd', 18, 2)->default(0);
            $t->string('status', 28)->default('draft'); // draft, approved, synced_to_payroll
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('payroll_synced_at')->nullable();
            $t->unsignedBigInteger('journal_batch_id')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'period_label', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_driver_bonuses');
    }
};
