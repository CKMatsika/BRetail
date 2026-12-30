<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ─── EDUCATION SUITE PHASE 2: Fees, BEAM Grants, AI Matcher, Timetable ────
        if (! Schema::hasTable('school_fee_structures')) {
            Schema::create('school_fee_structures', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('division_id')->nullable()->index();
                $t->string('code', 32);
                $t->string('name', 140);
                $t->string('level', 40)->default('all'); // all | primary | o_level | a_level | college
                $t->string('academic_year', 16)->default('2026');
                $t->string('term', 24)->default('Term 1');
                $t->string('student_type', 24)->default('all'); // all | day | boarder
                $t->decimal('tuition_usd', 12, 2)->default(0);
                $t->decimal('boarding_usd', 12, 2)->default(0);
                $t->decimal('levy_usd', 12, 2)->default(0);
                $t->decimal('exam_fee_usd', 12, 2)->default(0);
                $t->decimal('total_usd', 12, 2)->default(0);
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_fee_invoices')) {
            Schema::create('school_fee_invoices', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('division_id')->nullable()->index();
                $t->unsignedBigInteger('student_id')->index();
                $t->unsignedBigInteger('fee_structure_id')->nullable()->index();
                $t->string('invoice_number', 40);
                $t->string('academic_year', 16)->default('2026');
                $t->string('term', 24)->default('Term 1');
                $t->decimal('total_billed_usd', 12, 2)->default(0);
                $t->decimal('funding_grant_usd', 12, 2)->default(0); // BEAM / Scholarship offset
                $t->decimal('net_due_usd', 12, 2)->default(0);
                $t->decimal('paid_usd', 12, 2)->default(0);
                $t->string('funding_source', 24)->default('none'); // none | beam | scholarship | sponsor
                $t->string('status', 24)->default('unpaid'); // unpaid | partial | paid | waived
                $t->unsignedBigInteger('journal_batch_id')->nullable()->index();
                $t->date('issued_on')->nullable();
                $t->date('due_on')->nullable();
                $t->text('notes')->nullable();
                $t->timestamps();
                $t->unique(['tenant_id', 'invoice_number'], 'school_fee_inv_unique');
            });
        }

        if (! Schema::hasTable('school_fee_payments')) {
            Schema::create('school_fee_payments', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('fee_invoice_id')->index();
                $t->unsignedBigInteger('student_id')->index();
                $t->string('receipt_number', 40);
                $t->date('payment_date');
                $t->decimal('amount_usd', 12, 2)->default(0);
                $t->string('method', 32)->default('bank'); // cash | bank | ecocash | zipit | beam_grant | scholarship
                $t->string('reference', 120)->nullable();
                $t->string('bank_narrative', 255)->nullable();
                $t->string('matched_by', 24)->default('manual'); // manual | ai_fuzzy
                $t->decimal('confidence_score', 5, 2)->nullable();
                $t->unsignedBigInteger('journal_batch_id')->nullable()->index();
                $t->string('recorded_by', 120)->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_timetable_slots')) {
            Schema::create('school_timetable_slots', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('class_id')->index();
                $t->unsignedBigInteger('subject_id')->index();
                $t->unsignedTinyInteger('day_of_week'); // 1=Mon .. 5=Fri
                $t->unsignedTinyInteger('period_number'); // 1..8
                $t->string('teacher_name', 120)->nullable();
                $t->string('room', 60)->nullable();
                $t->string('academic_year', 16)->default('2026');
                $t->string('term', 24)->default('Term 1');
                $t->timestamps();
                $t->unique(['tenant_id', 'class_id', 'day_of_week', 'period_number', 'academic_year', 'term'], 'school_tt_slot_unique');
            });
        }

        // ─── WATER CATCHMENT / ICWRMS PHASE 2: GL Billing Link & IoT Telemetry ────
        if (Schema::hasTable('water_meter_readings')) {
            Schema::table('water_meter_readings', function (Blueprint $t) {
                if (! Schema::hasColumn('water_meter_readings', 'invoice_ref')) {
                    $t->string('invoice_ref', 40)->nullable()->after('billing_status');
                }
                if (! Schema::hasColumn('water_meter_readings', 'journal_batch_id')) {
                    $t->unsignedBigInteger('journal_batch_id')->nullable()->index()->after('invoice_ref');
                }
                if (! Schema::hasColumn('water_meter_readings', 'invoiced_at')) {
                    $t->timestamp('invoiced_at')->nullable()->after('journal_batch_id');
                }
            });
        }

        if (! Schema::hasTable('water_telemetry_logs')) {
            Schema::create('water_telemetry_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('water_body_id')->nullable()->index();
                $t->unsignedBigInteger('permit_id')->nullable()->index();
                $t->string('station_code', 40)->index();
                $t->timestamp('recorded_at')->useCurrent();
                $t->decimal('level_pct', 6, 2)->nullable();
                $t->decimal('flow_m3_s', 10, 3)->nullable();
                $t->decimal('cumulative_ml', 14, 3)->nullable();
                $t->decimal('battery_pct', 5, 2)->nullable();
                $t->integer('signal_dbm')->nullable();
                $t->boolean('alert_flag')->default(false);
                $t->string('alert_reason', 255)->nullable();
                $t->text('payload_json')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('water_telemetry_logs');

        if (Schema::hasTable('water_meter_readings')) {
            Schema::table('water_meter_readings', function (Blueprint $t) {
                foreach (['invoice_ref', 'journal_batch_id', 'invoiced_at'] as $col) {
                    if (Schema::hasColumn('water_meter_readings', $col)) {
                        $t->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('school_timetable_slots');
        Schema::dropIfExists('school_fee_payments');
        Schema::dropIfExists('school_fee_invoices');
        Schema::dropIfExists('school_fee_structures');
    }
};
