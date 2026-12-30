<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ─── EDUCATION SUITE PHASE 3 ──────────────────────────────────────────────
        if (! Schema::hasTable('school_exam_candidates')) {
            Schema::create('school_exam_candidates', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('exam_id')->index();
                $t->unsignedBigInteger('student_id')->index();
                $t->string('board', 32)->default('ZIMSEC'); // ZIMSEC | HEXCO | Cambridge
                $t->string('centre_number', 32)->nullable();
                $t->string('candidate_number', 32)->nullable();
                $t->text('subjects_csv')->nullable();
                $t->string('exam_fee_status', 24)->default('pending'); // pending | paid | exempt
                $t->string('status', 24)->default('registered'); // registered | confirmed | withdrawn
                $t->timestamps();
                $t->unique(['tenant_id', 'exam_id', 'student_id'], 'school_exam_cand_unique');
            });
        }

        if (! Schema::hasTable('school_welfare_logs')) {
            Schema::create('school_welfare_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('student_id')->index();
                $t->string('log_type', 24); // exeat | discipline | sickbay
                $t->string('category', 40)->nullable(); // merit | demerit | medical | weekend_exeat
                $t->integer('points')->default(0); // + merit / - demerit
                $t->string('summary', 200);
                $t->text('details')->nullable();
                $t->string('destination', 140)->nullable(); // exeat destination
                $t->timestamp('due_back_at')->nullable();
                $t->timestamp('returned_at')->nullable();
                $t->boolean('parent_notified')->default(false);
                $t->string('status', 24)->default('open'); // open | closed | returned
                $t->string('recorded_by', 120)->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_library_books')) {
            Schema::create('school_library_books', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('isbn', 40)->nullable();
                $t->string('title', 160);
                $t->string('author', 120)->nullable();
                $t->string('subject', 80)->nullable();
                $t->integer('total_copies')->default(1);
                $t->integer('available_copies')->default(1);
                $t->decimal('replacement_usd', 10, 2)->default(10.00);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_library_loans')) {
            Schema::create('school_library_loans', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('book_id')->index();
                $t->unsignedBigInteger('student_id')->index();
                $t->date('issued_on');
                $t->date('due_on');
                $t->date('returned_on')->nullable();
                $t->decimal('fine_usd', 10, 2)->default(0);
                $t->string('status', 24)->default('issued'); // issued | returned | lost
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_transport_routes')) {
            Schema::create('school_transport_routes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('code', 32);
                $t->string('name', 140);
                $t->string('driver_name', 120)->nullable();
                $t->string('vehicle_reg', 40)->nullable();
                $t->integer('capacity')->default(30);
                $t->decimal('term_fee_usd', 10, 2)->default(0);
                $t->text('stops_csv')->nullable();
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_transport_assignments')) {
            Schema::create('school_transport_assignments', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('route_id')->index();
                $t->unsignedBigInteger('student_id')->index();
                $t->string('pickup_stop', 120)->nullable();
                $t->timestamps();
                $t->unique(['tenant_id', 'student_id'], 'school_transport_stu_unique');
            });
        }

        // ─── ICWRMS WATER CATCHMENT SUITE PHASE 3 ─────────────────────────────────
        if (! Schema::hasTable('water_quality_samples')) {
            Schema::create('water_quality_samples', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('water_body_id')->nullable()->index();
                $t->unsignedBigInteger('borehole_id')->nullable()->index();
                $t->string('sample_code', 40);
                $t->date('sampled_on');
                $t->string('lab_name', 120)->nullable();
                $t->decimal('ph', 4, 2)->nullable();
                $t->decimal('turbidity_ntu', 8, 2)->nullable();
                $t->decimal('tds_mg_l', 10, 2)->nullable();
                $t->decimal('bod_mg_l', 8, 2)->nullable();
                $t->decimal('ecoli_cfu', 10, 2)->nullable();
                $t->decimal('nitrate_mg_l', 8, 2)->nullable();
                $t->string('compliance_status', 24)->default('compliant'); // compliant | breach
                $t->text('breach_notes')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('water_wetlands')) {
            Schema::create('water_wetlands', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('code', 32);
                $t->string('name', 140);
                $t->string('sub_catchment', 120)->nullable();
                $t->decimal('area_ha', 12, 2)->default(0);
                $t->integer('buffer_zone_m')->default(30);
                $t->string('protection_status', 24)->default('intact'); // intact | threatened | degraded | restored
                $t->string('gps_lat', 32)->nullable();
                $t->string('gps_lng', 32)->nullable();
                $t->text('restoration_plan')->nullable();
                $t->timestamps();
            });
        }

        if (Schema::hasTable('water_permits')) {
            Schema::table('water_permits', function (Blueprint $t) {
                if (! Schema::hasColumn('water_permits', 'renewal_count')) {
                    $t->integer('renewal_count')->default(0)->after('verification_token');
                }
                if (! Schema::hasColumn('water_permits', 'source_channel')) {
                    $t->string('source_channel', 24)->default('internal')->after('renewal_count'); // internal | public_portal
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('water_permits')) {
            Schema::table('water_permits', function (Blueprint $t) {
                foreach (['renewal_count', 'source_channel'] as $col) {
                    if (Schema::hasColumn('water_permits', $col)) {
                        $t->dropColumn($col);
                    }
                }
            });
        }

        foreach ([
            'water_wetlands',
            'water_quality_samples',
            'school_transport_assignments',
            'school_transport_routes',
            'school_library_loans',
            'school_library_books',
            'school_welfare_logs',
            'school_exam_candidates',
        ] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
