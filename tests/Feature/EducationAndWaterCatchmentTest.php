<?php

namespace Tests\Feature;

use App\Models\TenantModule;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EducationAndWaterCatchmentTest extends TestCase
{
    use RefreshDatabase;

    private function onboard(string $email, string $companyName, string $industry): object
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Suite Admin',
            'email' => $email,
            'password' => 'SecretPassword123!',
            'company_name' => $companyName,
            'industry' => $industry,
            'base_currency' => 'USD',
            'branch_name' => 'HQ Branch',
            'branch_code' => 'HQ',
            'warehouse_name' => 'Main Store',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        return $owner;
    }

    public function test_education_suite_sis_boarding_academics_and_report_card_end_to_end(): void
    {
        $owner = $this->onboard('head@betterlinkhigh.ac.zw', 'Betterlink High School', 'education');

        // Confirm industry isolation: school modules enabled, water_catchment disabled
        app(TenantContext::class)->id = $owner->tenant_id;
        $this->assertTrue((bool) TenantModule::where('tenant_id', $owner->tenant_id)->where('key', 'school_sis')->value('enabled'));
        $this->assertTrue((bool) TenantModule::where('tenant_id', $owner->tenant_id)->where('key', 'school_academics')->value('enabled'));
        $this->assertFalse((bool) TenantModule::where('tenant_id', $owner->tenant_id)->where('key', 'water_catchment')->value('enabled'));

        // Cross-suite route blocked for Education tenant
        $this->actingAs($owner)->getJson('/water-catchment/overview')->assertForbidden();

        // 1. Create Class, Subject, Hostel
        $class = $this->actingAs($owner)->postJson('/education/classes', [
            'code' => 'F4A',
            'name' => 'Form 4A Science',
            'level' => 'o_level',
            'stream' => 'Science',
            'academic_year' => '2026',
            'capacity' => 40,
            'class_teacher' => 'Mr Moyo',
        ])->assertOk()->json('data');

        $math = $this->actingAs($owner)->postJson('/education/subjects', [
            'code' => '4004',
            'name' => 'Mathematics',
            'level' => 'o_level',
            'board' => 'ZIMSEC',
            'department' => 'Sciences',
            'is_compulsory' => true,
        ])->assertOk()->json('data');

        $eng = $this->actingAs($owner)->postJson('/education/subjects', [
            'code' => '1122',
            'name' => 'English Language',
            'level' => 'o_level',
            'board' => 'ZIMSEC',
            'department' => 'Languages',
            'is_compulsory' => true,
        ])->assertOk()->json('data');

        $hostel = $this->actingAs($owner)->postJson('/education/hostels', [
            'code' => 'HST-B1',
            'name' => 'Nehanda Boys Hostel',
            'gender' => 'boys',
            'matron_name' => 'Mr Chikwanda',
            'total_beds' => 60,
        ])->assertOk()->json('data');

        // 2. Admission application -> 1-click Enroll
        $adm = $this->actingAs($owner)->postJson('/education/admissions', [
            'applicant_name' => 'Tadiwa Gumbo',
            'gender' => 'male',
            'applying_level' => 'o_level',
            'target_class_id' => $class['id'],
            'student_type' => 'day',
            'guardian_name' => 'Mrs Gumbo',
            'guardian_phone' => '+263771234567',
            'previous_school' => 'Chishawasha Primary',
        ])->assertOk()->json('data');

        $enrolled = $this->actingAs($owner)->postJson('/education/admissions/'.$adm['id'].'/enroll')
            ->assertOk()
            ->json('data');
        $this->assertEquals('Tadiwa Gumbo', $enrolled['full_name']);
        $this->assertStringStartsWith('STU-', $enrolled['admission_number']);

        // 3. Direct Boarder enrolment increments hostel occupancy
        $boarder = $this->actingAs($owner)->postJson('/education/students', [
            'full_name' => 'Farai Ndlovu',
            'gender' => 'male',
            'student_type' => 'boarder',
            'class_id' => $class['id'],
            'hostel_id' => $hostel['id'],
            'bed_label' => 'B-12',
            'funding_type' => 'beam',
            'guardian_name' => 'Mr Ndlovu',
            'guardian_phone' => '+263772345678',
        ])->assertOk()->json('data');
        $this->assertEquals('boarder', $boarder['student_type']);

        // 4. Daily Attendance
        $this->actingAs($owner)->postJson('/education/attendance', [
            'student_id' => $enrolled['id'],
            'class_id' => $class['id'],
            'status' => 'present',
        ])->assertOk();

        $this->actingAs($owner)->postJson('/education/attendance', [
            'student_id' => $boarder['id'],
            'class_id' => $class['id'],
            'status' => 'absent',
            'reason' => 'Medical leave',
        ])->assertOk();

        // 5. Verify SIS overview KPIs
        $sis = $this->actingAs($owner)->getJson('/education/sis/overview')->assertOk()->json('data');
        $this->assertEquals(2, $sis['kpis']['total_students']);
        $this->assertEquals(1, $sis['kpis']['boarders_count']);
        $this->assertEquals(0, $sis['kpis']['pending_admissions']);
        $this->assertEquals(1, $sis['kpis']['beam_scholarship_count']);
        $this->assertEquals(60, $sis['kpis']['total_beds']);
        $this->assertEquals(1, $sis['kpis']['occupied_beds']);
        $this->assertEquals(50.0, (float) $sis['kpis']['attendance_today_rate']);

        // 6. Create Exam & Record Results (verify ZIMSEC grading)
        $exam = $this->actingAs($owner)->postJson('/education/exams', [
            'code' => 'T1-2026',
            'name' => 'Term 1 End of Term',
            'academic_year' => '2026',
            'term' => 'Term 1',
            'exam_type' => 'end_of_term',
        ])->assertOk()->json('data');

        $rMath = $this->actingAs($owner)->postJson('/education/results', [
            'exam_id' => $exam['id'],
            'student_id' => $enrolled['id'],
            'subject_id' => $math['id'],
            'score' => 82,
            'max_score' => 100,
            'teacher_comment' => 'Excellent analytical work.',
        ])->assertOk()->json('data');
        $this->assertEquals('A', $rMath['grade']);
        $this->assertEquals(5, (int) $rMath['points']);

        $rEng = $this->actingAs($owner)->postJson('/education/results', [
            'exam_id' => $exam['id'],
            'student_id' => $enrolled['id'],
            'subject_id' => $eng['id'],
            'score' => 55,
            'max_score' => 100,
        ])->assertOk()->json('data');
        $this->assertEquals('C', $rEng['grade']);
        $this->assertEquals(3, (int) $rEng['points']);

        $rFail = $this->actingAs($owner)->postJson('/education/results', [
            'exam_id' => $exam['id'],
            'student_id' => $boarder['id'],
            'subject_id' => $math['id'],
            'score' => 25,
            'max_score' => 100,
        ])->assertOk()->json('data');
        $this->assertEquals('U', $rFail['grade']);
        $this->assertEquals(0, (int) $rFail['points']);

        // 7. Academics Overview KPIs
        $acad = $this->actingAs($owner)->getJson('/education/academics/overview')->assertOk()->json('data');
        $this->assertEquals(1, $acad['kpis']['classes_count']);
        $this->assertEquals(2, $acad['kpis']['subjects_count']);
        $this->assertEquals(1, $acad['kpis']['exams_count']);
        $this->assertEquals(3, $acad['kpis']['results_count']);
        $this->assertEquals(66.7, (float) $acad['kpis']['pass_rate_pct']);

        // 8. Printable Student Performance Report Card PDF/HTML view
        $this->actingAs($owner)->get('/education/report-card/'.$exam['id'].'/'.$enrolled['id'])
            ->assertOk()
            ->assertSee('Betterlink High School')
            ->assertSee('Tadiwa Gumbo')
            ->assertSee('Mathematics')
            ->assertSee('English Language')
            ->assertSee('Term 1 End of Term');
    }

    public function test_water_catchment_icwrms_workflow_qr_verification_and_field_pwa_end_to_end(): void
    {
        $owner = $this->onboard('director@uppermanyame.org.zw', 'Upper Manyame Catchment Council', 'water_catchment');

        // Confirm industry isolation
        app(TenantContext::class)->id = $owner->tenant_id;
        $this->assertTrue((bool) TenantModule::where('tenant_id', $owner->tenant_id)->where('key', 'water_catchment')->value('enabled'));
        $this->assertFalse((bool) TenantModule::where('tenant_id', $owner->tenant_id)->where('key', 'school_sis')->value('enabled'));

        // Cross-suite route blocked for Water Catchment tenant
        $this->actingAs($owner)->getJson('/education/sis/overview')->assertForbidden();

        // 1. Create Water Body (Dam)
        $dam = $this->actingAs($owner)->postJson('/water-catchment/bodies', [
            'code' => 'DAM-CHV',
            'name' => 'Lake Chivero',
            'body_type' => 'dam',
            'sub_catchment' => 'Middle Manyame',
            'capacity_ml' => 247000,
            'live_level_pct' => 78.5,
            'safe_yield_ml_yr' => 120000,
            'gps_lat' => '-17.8995',
            'gps_lng' => '30.7950',
        ])->assertOk()->json('data');

        // 2. Record River Gauging & Water Balance (Inflows 500 - Abstractions 120 + Returns 30 - Env Reserve 40 = 370 ML)
        $this->actingAs($owner)->postJson('/water-catchment/gauging', [
            'water_body_id' => $dam['id'],
            'inflow_ml' => 500,
            'abstraction_ml' => 120,
            'return_flow_ml' => 30,
            'env_reserve_ml' => 40,
            'level_pct' => 81.0,
            'flow_m3_s' => 14.2,
            'rainfall_mm' => 18.5,
            'recorded_by' => 'Hydrologist M. Sibanda',
        ])->assertOk();

        // 3. Register Licensed Driller
        $driller = $this->actingAs($owner)->postJson('/water-catchment/drillers', [
            'license_number' => 'ZINWA-DRL-0042',
            'company_name' => 'AquaDrill Zimbabwe',
            'contact_name' => 'T. Mutasa',
            'phone' => '+263773000111',
            'license_expiry' => now()->addYear()->toDateString(),
        ])->assertOk()->json('data');

        // 4. Register Borehole with statutory siting violation (<30m latrine) -> auto flagged
        $bhFlagged = $this->actingAs($owner)->postJson('/water-catchment/boreholes', [
            'water_body_id' => $dam['id'],
            'driller_id' => $driller['id'],
            'borehole_code' => 'BH-001',
            'owner_name' => 'Demo Plot 4',
            'depth_m' => 65,
            'yield_l_per_sec' => 1.8,
            'min_latrine_dist_m' => 18,
            'min_fuel_dist_m' => 80,
        ])->assertOk()->json('data');
        $this->assertEquals('flagged', $bhFlagged['siting_clearance']);

        // Borehole meeting statutory distances -> approved
        $bhOk = $this->actingAs($owner)->postJson('/water-catchment/boreholes', [
            'water_body_id' => $dam['id'],
            'driller_id' => $driller['id'],
            'borehole_code' => 'BH-002',
            'owner_name' => 'Harare South Estate',
            'depth_m' => 70,
            'yield_l_per_sec' => 2.5,
            'min_latrine_dist_m' => 45,
            'min_fuel_dist_m' => 120,
        ])->assertOk()->json('data');
        $this->assertEquals('approved', $bhOk['siting_clearance']);

        // 5. Permit Application & 3-Tier Approval Workflow (tier_1 -> tier_2 -> tier_3 -> active)
        $permit = $this->actingAs($owner)->postJson('/water-catchment/permits', [
            'water_body_id' => $dam['id'],
            'applicant_name' => 'Mazowe Citrus Estates',
            'permit_type' => 'abstraction',
            'user_class' => 'commercial_farmer',
            'requested_ml_yr' => 120,
            'tariff_per_ml_usd' => 15.0,
        ])->assertOk()->json('data');
        $this->assertEquals('tier_1', $permit['approval_stage']);
        $this->assertEquals('pending', $permit['status']);

        $t1 = $this->actingAs($owner)->postJson('/water-catchment/permits/'.$permit['id'].'/decide', [
            'decision' => 'approved',
            'remarks' => 'Hydrogeology verified.',
        ])->assertOk()->json('data');
        $this->assertEquals('tier_2', $t1['approval_stage']);

        $t2 = $this->actingAs($owner)->postJson('/water-catchment/permits/'.$permit['id'].'/decide', [
            'decision' => 'approved',
            'approved_ml_yr' => 120,
            'remarks' => 'Catchment allocation within safe yield.',
        ])->assertOk()->json('data');
        $this->assertEquals('tier_3', $t2['approval_stage']);

        $t3 = $this->actingAs($owner)->postJson('/water-catchment/permits/'.$permit['id'].'/decide', [
            'decision' => 'approved',
            'remarks' => 'Board final sign-off.',
        ])->assertOk()->json('data');
        $this->assertEquals('active', $t3['status']);
        $this->assertEquals('approved', $t3['approval_stage']);
        $this->assertEquals(120.0, (float) $t3['approved_ml_yr']);
        $this->assertNotEmpty($t3['verification_token']);

        // 6. Printable Digital Permit Certificate with QR Code SVG
        $this->actingAs($owner)->get('/water-catchment/permits/'.$permit['id'].'/certificate')
            ->assertOk()
            ->assertSee($permit['permit_number'])
            ->assertSee('Mazowe Citrus Estates')
            ->assertSee('Upper Manyame Catchment Council');

        // 7. Public QR Verification endpoint (no auth required)
        $this->getJson('/water/verify/'.$t3['verification_token'])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'permit_number' => $permit['permit_number'],
                'holder' => 'Mazowe Citrus Estates',
                'status' => 'active',
            ]);

        // 8. Field Officer Mobile PWA (/water-app/{slug}) & Over-Abstraction Auto-Compliance Case
        $slug = Str::slug('Upper Manyame Catchment Council').'-'.$owner->tenant_id;

        $this->get('/water-app/'.$slug)
            ->assertOk()
            ->assertSee('Upper Manyame Catchment Council');

        $this->getJson('/water-app/'.$slug.'/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.kpis.active_permits', 1);

        // Monthly allowance = 120 / 12 = 10 ML. Submit 18 ML reading -> triggers over-abstraction & compliance case!
        $meter = $this->postJson('/water-app/'.$slug.'/meter', [
            'permit_id' => $permit['id'],
            'previous_reading_ml' => 100,
            'current_reading_ml' => 118,
            'gps_coords' => '-17.8995, 30.7950',
            'notes' => 'Pump station flow meter audit.',
        ])->assertOk()->json('data');

        $this->assertEquals(18.0, (float) $meter['consumed_ml']);
        $this->assertEquals(270.0, (float) $meter['amount_usd']); // 18 * $15
        $this->assertTrue((bool) $meter['over_abstraction']);

        // 9. Verify Water Catchment Overview KPIs & auto-opened Compliance Case
        $ov = $this->actingAs($owner)->getJson('/water-catchment/overview')->assertOk()->json('data');
        $this->assertEquals(1, $ov['kpis']['water_bodies_count']);
        $this->assertEquals(81.0, (float) $ov['kpis']['avg_dam_level_pct']);
        $this->assertEquals(370.0, (float) $ov['kpis']['water_balance_ml']);
        $this->assertEquals(2, $ov['kpis']['boreholes_count']);
        $this->assertEquals(1, $ov['kpis']['drillers_count']);
        $this->assertEquals(1, $ov['kpis']['active_permits']);
        $this->assertEquals(270.0, (float) $ov['kpis']['unbilled_revenue_usd']);
        $this->assertEquals(1, $ov['kpis']['over_abstraction_alerts']);
        $this->assertEquals(1, $ov['kpis']['open_compliance_cases']);
    }
}
