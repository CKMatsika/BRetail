<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ─── EDUCATION SUITE (school_sis & school_academics) ──────────────────────
        if (! Schema::hasTable('school_classes')) {
            Schema::create('school_classes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('division_id')->nullable()->index();
                $t->string('code', 32);
                $t->string('name', 120);
                $t->string('level', 40)->default('secondary'); // primary | o_level | a_level | college
                $t->string('stream', 40)->nullable();
                $t->string('academic_year', 16)->default('2026');
                $t->integer('capacity')->default(40);
                $t->string('class_teacher', 120)->nullable();
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_subjects')) {
            Schema::create('school_subjects', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('code', 32);
                $t->string('name', 120);
                $t->string('level', 40)->default('o_level'); // primary | o_level | a_level | college
                $t->string('board', 40)->default('ZIMSEC'); // ZIMSEC | Cambridge | HEXCO | Internal
                $t->string('department', 80)->nullable();
                $t->boolean('is_compulsory')->default(false);
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_hostels')) {
            Schema::create('school_hostels', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('code', 32);
                $t->string('name', 120);
                $t->string('gender', 20)->default('mixed'); // boys | girls | mixed
                $t->string('matron_name', 120)->nullable();
                $t->integer('total_beds')->default(0);
                $t->integer('occupied_beds')->default(0);
                $t->string('status', 30)->default('active');
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_guardians')) {
            Schema::create('school_guardians', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('full_name', 140);
                $t->string('relationship', 40)->default('parent');
                $t->string('phone', 40)->nullable();
                $t->string('email', 140)->nullable();
                $t->text('address')->nullable();
                $t->string('national_id', 40)->nullable();
                $t->string('employer', 120)->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_students')) {
            Schema::create('school_students', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('admission_number', 40);
                $t->string('full_name', 140);
                $t->date('date_of_birth')->nullable();
                $t->string('gender', 20)->nullable();
                $t->string('national_id', 40)->nullable();
                $t->string('student_type', 24)->default('day'); // day | boarder
                $t->unsignedBigInteger('class_id')->nullable()->index();
                $t->unsignedBigInteger('guardian_id')->nullable()->index();
                $t->unsignedBigInteger('hostel_id')->nullable()->index();
                $t->string('bed_label', 40)->nullable();
                $t->string('house', 60)->nullable();
                $t->string('funding_type', 40)->default('self'); // self | beam | scholarship | sponsor
                $t->string('status', 30)->default('active'); // active | graduated | transferred | suspended
                $t->text('medical_notes')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_admissions')) {
            Schema::create('school_admissions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('application_ref', 40);
                $t->string('applicant_name', 140);
                $t->date('date_of_birth')->nullable();
                $t->string('gender', 20)->nullable();
                $t->string('applying_level', 40)->default('o_level');
                $t->unsignedBigInteger('target_class_id')->nullable();
                $t->string('student_type', 24)->default('day');
                $t->string('guardian_name', 140);
                $t->string('guardian_phone', 40)->nullable();
                $t->string('guardian_email', 140)->nullable();
                $t->string('previous_school', 140)->nullable();
                $t->string('entry_results', 120)->nullable();
                $t->string('status', 30)->default('pending'); // pending | approved | waitlisted | rejected | enrolled
                $t->unsignedBigInteger('enrolled_student_id')->nullable();
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_attendance')) {
            Schema::create('school_attendance', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('student_id')->index();
                $t->unsignedBigInteger('class_id')->nullable()->index();
                $t->date('attendance_date');
                $t->string('status', 20)->default('present'); // present | absent | late | excused
                $t->string('reason', 255)->nullable();
                $t->timestamps();
                $t->unique(['tenant_id', 'student_id', 'attendance_date'], 'school_att_unique');
            });
        }

        if (! Schema::hasTable('school_exams')) {
            Schema::create('school_exams', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('code', 32);
                $t->string('name', 140);
                $t->string('academic_year', 16)->default('2026');
                $t->string('term', 24)->default('Term 1'); // Term 1 | Term 2 | Term 3
                $t->string('exam_type', 40)->default('end_of_term'); // coursework | mid_term | end_of_term | mock | zimsec
                $t->date('starts_on')->nullable();
                $t->date('ends_on')->nullable();
                $t->string('status', 24)->default('open'); // open | published | locked
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('school_results')) {
            Schema::create('school_results', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('exam_id')->index();
                $t->unsignedBigInteger('student_id')->index();
                $t->unsignedBigInteger('subject_id')->index();
                $t->decimal('score', 6, 2)->default(0);
                $t->decimal('max_score', 6, 2)->default(100);
                $t->string('grade', 12)->nullable();
                $t->integer('points')->default(0);
                $t->string('teacher_comment', 255)->nullable();
                $t->timestamps();
                $t->unique(['tenant_id', 'exam_id', 'student_id', 'subject_id'], 'school_result_unique');
            });
        }

        // ─── WATER CATCHMENT / ICWRMS SUITE (water_catchment) ─────────────────────
        if (! Schema::hasTable('water_bodies')) {
            Schema::create('water_bodies', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('division_id')->nullable()->index(); // Sub-catchment mapped to Division!
                $t->string('code', 32);
                $t->string('name', 140);
                $t->string('body_type', 40)->default('dam'); // river | tributary | dam | weir | wetland | aquifer
                $t->string('sub_catchment', 120)->nullable();
                $t->decimal('capacity_ml', 14, 2)->default(0); // megalitres
                $t->decimal('live_level_pct', 6, 2)->default(0);
                $t->decimal('dead_storage_ml', 14, 2)->default(0);
                $t->decimal('safe_yield_ml_yr', 14, 2)->default(0);
                $t->decimal('allocated_ml_yr', 14, 2)->default(0);
                $t->decimal('evaporation_loss_ml', 12, 2)->default(0);
                $t->string('gps_lat', 32)->nullable();
                $t->string('gps_lng', 32)->nullable();
                $t->string('status', 30)->default('normal'); // normal | low | critical | spilling | protected
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('water_gauging_readings')) {
            Schema::create('water_gauging_readings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('water_body_id')->index();
                $t->date('reading_date');
                $t->decimal('inflow_ml', 14, 2)->default(0);
                $t->decimal('abstraction_ml', 14, 2)->default(0);
                $t->decimal('return_flow_ml', 14, 2)->default(0);
                $t->decimal('env_reserve_ml', 14, 2)->default(0);
                $t->decimal('level_pct', 6, 2)->nullable();
                $t->decimal('flow_m3_s', 10, 3)->nullable();
                $t->decimal('rainfall_mm', 8, 2)->nullable();
                $t->string('recorded_by', 120)->nullable();
                $t->string('gps_coords', 80)->nullable();
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('water_drillers')) {
            Schema::create('water_drillers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->string('license_number', 40);
                $t->string('company_name', 140);
                $t->string('contact_name', 120)->nullable();
                $t->string('phone', 40)->nullable();
                $t->string('email', 140)->nullable();
                $t->date('license_expiry')->nullable();
                $t->decimal('rating', 3, 1)->default(5.0);
                $t->string('status', 24)->default('active'); // active | suspended | expired
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('water_boreholes')) {
            Schema::create('water_boreholes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('water_body_id')->nullable()->index(); // Aquifer link
                $t->unsignedBigInteger('driller_id')->nullable()->index();
                $t->string('borehole_code', 40);
                $t->string('owner_name', 140);
                $t->string('sub_catchment', 120)->nullable();
                $t->decimal('depth_m', 8, 2)->default(0);
                $t->decimal('static_water_level_m', 8, 2)->default(0);
                $t->decimal('yield_l_per_sec', 8, 2)->default(0);
                $t->decimal('min_latrine_dist_m', 8, 2)->nullable();
                $t->decimal('min_fuel_dist_m', 8, 2)->nullable();
                $t->string('siting_clearance', 24)->default('approved'); // approved | flagged | rejected
                $t->string('water_quality_status', 24)->default('potable'); // potable | treatable | unsafe
                $t->string('gps_lat', 32)->nullable();
                $t->string('gps_lng', 32)->nullable();
                $t->string('status', 24)->default('functional'); // functional | dry | broken | capped
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('water_permits')) {
            Schema::create('water_permits', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('division_id')->nullable()->index(); // Sub-catchment
                $t->unsignedBigInteger('water_body_id')->nullable()->index();
                $t->string('permit_number', 40);
                $t->string('applicant_name', 140);
                $t->string('applicant_phone', 40)->nullable();
                $t->string('applicant_email', 140)->nullable();
                $t->string('permit_type', 40)->default('abstraction'); // abstraction | drilling | effluent | construction
                $t->string('user_class', 40)->default('commercial_farmer'); // domestic | communal | commercial_farmer | water_board | mine | industry
                $t->decimal('requested_ml_yr', 14, 2)->default(0);
                $t->decimal('approved_ml_yr', 14, 2)->default(0);
                $t->decimal('tariff_per_ml_usd', 12, 2)->default(12.00);
                $t->string('approval_stage', 24)->default('tier_1'); // tier_1 | tier_2 | tier_3 | approved | rejected
                $t->string('status', 24)->default('pending'); // pending | active | expired | suspended | rejected
                $t->date('issued_on')->nullable();
                $t->date('expires_on')->nullable();
                $t->string('verification_token', 64)->nullable()->index();
                $t->text('conditions')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('water_permit_approvals')) {
            Schema::create('water_permit_approvals', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('permit_id')->index();
                $t->string('tier', 16); // tier_1 | tier_2 | tier_3
                $t->string('decision', 24); // approved | rejected | returned
                $t->string('decided_by', 120);
                $t->text('remarks')->nullable();
                $t->timestamp('decided_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('water_meter_readings')) {
            Schema::create('water_meter_readings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('permit_id')->index();
                $t->date('reading_date');
                $t->string('billing_period', 20); // e.g. 2026-12
                $t->decimal('previous_reading_ml', 14, 3)->default(0);
                $t->decimal('current_reading_ml', 14, 3)->default(0);
                $t->decimal('consumed_ml', 14, 3)->default(0);
                $t->decimal('tariff_per_ml_usd', 12, 2)->default(12.00);
                $t->decimal('levy_usd', 12, 2)->default(0);
                $t->decimal('amount_usd', 14, 2)->default(0);
                $t->boolean('over_abstraction')->default(false);
                $t->string('source', 24)->default('manual'); // manual | field_app | iot | assessed
                $t->string('billing_status', 24)->default('unbilled'); // unbilled | billed | paid
                $t->string('gps_coords', 80)->nullable();
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('water_compliance_cases')) {
            Schema::create('water_compliance_cases', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->index();
                $t->unsignedBigInteger('permit_id')->nullable()->index();
                $t->unsignedBigInteger('water_body_id')->nullable()->index();
                $t->string('case_number', 40);
                $t->string('case_type', 40)->default('over_abstraction'); // over_abstraction | wetland_encroachment | pollution | illegal_drilling | water_quality
                $t->string('severity', 20)->default('medium'); // low | medium | high | critical
                $t->string('respondent_name', 140);
                $t->date('opened_on');
                $t->string('status', 24)->default('open'); // open | notice_issued | enforcement_order | prosecuted | resolved
                $t->text('findings')->nullable();
                $t->text('action_taken')->nullable();
                $t->timestamps();
            });
        }

        // Register module rows (disabled by default) for existing tenants so unrelated orgs stay clean
        if (Schema::hasTable('tenants') && Schema::hasTable('tenant_modules')) {
            $tenantIds = DB::table('tenants')->pluck('id');
            foreach ($tenantIds as $tid) {
                foreach (['school_sis', 'school_academics', 'water_catchment'] as $modKey) {
                    $exists = DB::table('tenant_modules')
                        ->where('tenant_id', $tid)
                        ->where('key', $modKey)
                        ->exists();
                    if (! $exists) {
                        DB::table('tenant_modules')->insert([
                            'tenant_id' => $tid,
                            'key' => $modKey,
                            'enabled' => false,
                            'settings' => json_encode([]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        foreach ([
            'water_compliance_cases',
            'water_meter_readings',
            'water_permit_approvals',
            'water_permits',
            'water_boreholes',
            'water_drillers',
            'water_gauging_readings',
            'water_bodies',
            'school_results',
            'school_exams',
            'school_attendance',
            'school_admissions',
            'school_students',
            'school_guardians',
            'school_hostels',
            'school_subjects',
            'school_classes',
        ] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
