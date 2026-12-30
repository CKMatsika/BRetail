<?php

namespace Tests\Feature;

use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EducationAndWaterPhase3Test extends TestCase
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

        app(TenantContext::class)->id = $owner->tenant_id;

        return $owner;
    }

    public function test_education_phase3_candidates_welfare_library_transport_reminders_and_mopse_csv(): void
    {
        $owner = $this->onboard('admin@betterlinkhigh.ac.zw', 'Betterlink High School', 'education');

        $class = $this->actingAs($owner)->postJson('/education/classes', [
            'code' => 'F4A', 'name' => 'Form 4A', 'level' => 'o_level',
        ])->assertOk()->json('data');

        $student = $this->actingAs($owner)->postJson('/education/students', [
            'full_name' => 'Rudo Moyo',
            'gender' => 'female',
            'student_type' => 'boarder',
            'class_id' => $class['id'],
            'guardian_name' => 'Mrs Moyo',
            'guardian_phone' => '+263771112233',
        ])->assertOk()->json('data');

        $exam = $this->actingAs($owner)->postJson('/education/exams', [
            'code' => 'ZIM-2026', 'name' => 'ZIMSEC O-Level Nov 2026', 'term' => 'Term 3',
        ])->assertOk()->json('data');

        // 1. Register Exam Candidate
        $cand = $this->actingAs($owner)->postJson('/education/candidates', [
            'exam_id' => $exam['id'],
            'student_id' => $student['id'],
            'board' => 'ZIMSEC',
            'centre_number' => '040123',
            'subjects_csv' => 'Maths, English, Combined Science, History',
        ])->assertOk()->json('data');
        $this->assertStringStartsWith('ZIMSEC-', $cand['candidate_number']);
        $this->assertEquals('confirmed', $cand['status']);

        // 2. Exeat Pass -> Mark Returned
        $log = $this->actingAs($owner)->postJson('/education/welfare', [
            'student_id' => $student['id'],
            'log_type' => 'exeat',
            'summary' => 'Weekend family visit',
            'destination' => 'Borrowdale, Harare',
            'parent_notified' => true,
        ])->assertOk()->json('data');
        $closed = $this->actingAs($owner)->postJson('/education/welfare/'.$log['id'].'/close')
            ->assertOk()->json('data');
        $this->assertEquals('returned', $closed['status']);
        $this->assertNotNull($closed['returned_at']);

        // 3. Library Book Catalog -> Issue -> Return (decrements then restores copies)
        $book = $this->actingAs($owner)->postJson('/education/library/books', [
            'isbn' => '978-1-23456',
            'title' => 'New General Mathematics 4',
            'author' => 'Channon et al.',
            'total_copies' => 5,
        ])->assertOk()->json('data');

        $loan = $this->actingAs($owner)->postJson('/education/library/issue', [
            'book_id' => $book['id'],
            'student_id' => $student['id'],
        ])->assertOk()->json('data');
        $this->assertEquals(4, (int) DB::table('school_library_books')->where('id', $book['id'])->value('available_copies'));

        $this->actingAs($owner)->postJson('/education/library/loans/'.$loan['id'].'/return', [])
            ->assertOk();
        $this->assertEquals(5, (int) DB::table('school_library_books')->where('id', $book['id'])->value('available_copies'));

        // 4. Transport Route & Student Assignment
        $route = $this->actingAs($owner)->postJson('/education/transport/routes', [
            'code' => 'RT-EAST',
            'name' => 'Eastlea / Msasa Bus',
            'driver_name' => 'Mr Ncube',
            'vehicle_reg' => 'AFK 4821',
            'term_fee_usd' => 45,
        ])->assertOk()->json('data');

        $this->actingAs($owner)->postJson('/education/transport/assign', [
            'route_id' => $route['id'],
            'student_id' => $student['id'],
            'pickup_stop' => 'Eastlea Shops',
        ])->assertOk();

        // 5. WhatsApp Fee Reminders & MoPSE CSV Return Export
        $fs = $this->actingAs($owner)->postJson('/education/fees/structures', [
            'code' => 'BRD-T1', 'name' => 'Boarder T1', 'tuition_usd' => 300, 'boarding_usd' => 400,
        ])->assertOk()->json('data');
        $this->actingAs($owner)->postJson('/education/fees/generate-invoices', [
            'fee_structure_id' => $fs['id'],
        ])->assertOk();

        $reminders = $this->actingAs($owner)->getJson('/education/fees/reminders')->assertOk()->json('data');
        $this->assertCount(1, $reminders);
        $this->assertStringContainsString('wa.me/263771112233', (string) $reminders[0]['whatsapp_url']);

        $csv = $this->actingAs($owner)->get('/education/reports/mopse-csv')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->getContent();
        $this->assertStringContainsString('Active Students Total', $csv);
        $this->assertStringContainsString('Total Fees Billed (USD)', $csv);
    }

    public function test_water_catchment_phase3_lab_wetlands_forecast_renew_transfer_portal_and_csv(): void
    {
        $owner = $this->onboard('director@uppermanyame.org.zw', 'Upper Manyame Catchment Council', 'water_catchment');

        $dam = $this->actingAs($owner)->postJson('/water-catchment/bodies', [
            'code' => 'DAM-MANY',
            'name' => 'Manyame Dam',
            'body_type' => 'dam',
            'capacity_ml' => 10000,
            'live_level_pct' => 48.0,
            'evaporation_loss_ml' => 1200,
        ])->assertOk()->json('data');

        // 1. Water Quality Lab Sample with E. coli + pH breach -> auto-opens compliance case!
        $sample = $this->actingAs($owner)->postJson('/water-catchment/quality-samples', [
            'water_body_id' => $dam['id'],
            'ph' => 5.4,
            'turbidity_ntu' => 9.5,
            'ecoli_cfu' => 25,
        ])->assertOk()->json('data');
        $this->assertEquals('breach', $sample['compliance_status']);
        $this->assertStringContainsString('E. coli', (string) $sample['breach_notes']);
        $this->assertEquals(1, DB::table('water_compliance_cases')->where('case_type', 'water_quality')->count());

        // 2. Protected Wetland Inventory
        $wet = $this->actingAs($owner)->postJson('/water-catchment/wetlands', [
            'code' => 'WL-MON',
            'name' => 'Monavale Vlei',
            'sub_catchment' => 'Upper Manyame',
            'area_ha' => 594,
            'buffer_zone_m' => 30,
            'protection_status' => 'threatened',
        ])->assertOk()->json('data');
        $this->assertEquals('threatened', $wet['protection_status']);

        // 3. Public Self-Service Permit Application on /water-portal/{slug}
        $slug = Str::slug('Upper Manyame Catchment Council').'-'.$owner->tenant_id;
        $applied = $this->postJson('/water-portal/'.$slug.'/apply', [
            'applicant_name' => 'Norton Agro Exports',
            'applicant_phone' => '+263774555666',
            'applicant_email' => 'ops@nortonagro.co.zw',
            'permit_type' => 'abstraction',
            'requested_ml_yr' => 3650,
            'purpose' => 'Pivot wheat irrigation',
        ])->assertOk()->json('data');
        $this->assertEquals('tier_1', $applied['approval_stage']);

        // Approve all 3 tiers -> active
        foreach (['tier_1', 'tier_2', 'tier_3'] as $_) {
            $this->actingAs($owner)->postJson('/water-catchment/permits/'.$applied['id'].'/decide', [
                'decision' => 'approved',
            ])->assertOk();
        }

        // 4. Permit Renewal (+1yr) & Transfer (audited!)
        $renewed = $this->actingAs($owner)->postJson('/water-catchment/permits/'.$applied['id'].'/renew')
            ->assertOk()->json('data');
        $this->assertEquals(1, (int) $renewed['renewal_count']);

        $transferred = $this->actingAs($owner)->postJson('/water-catchment/permits/'.$applied['id'].'/transfer', [
            'new_holder_name' => 'Mashonaland Farms Pvt Ltd',
            'reason' => 'Farm lease assignment',
        ])->assertOk()->json('data');
        $this->assertEquals('Mashonaland Farms Pvt Ltd', $transferred['applicant_name']);
        $this->assertEquals(1, DB::table('water_permit_approvals')->where('permit_id', $applied['id'])->where('tier', 'transfer')->count());

        // 5. Drought Trajectory Forecast present in overview (with allocated drawdown > 0!)
        $ov = $this->actingAs($owner)->getJson('/water-catchment/overview')->assertOk()->json('data');
        $this->assertNotEmpty($ov['p3']['forecasts']);
        $this->assertLessThan(48.0, (float) $ov['p3']['forecasts'][0]['projected_90d_pct']);

        // 6. ZINWA / Ministry Executive Pack CSV Export
        $csv = $this->actingAs($owner)->get('/water-catchment/reports/executive-csv')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->getContent();
        $this->assertStringContainsString('Lab Threshold Breaches', $csv);
        $this->assertStringContainsString('Active Permits', $csv);
    }
}
