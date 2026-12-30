<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\JournalLine;
use App\Models\TenantModule;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EducationAndWaterPhase2Test extends TestCase
{
    use RefreshDatabase;

    private function onboardWithLiveGl(string $email, string $companyName, string $industry): object
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Suite Director',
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

        TenantModule::updateOrCreate(
            ['tenant_id' => $owner->tenant_id, 'key' => 'accounting'],
            ['enabled' => true, 'settings' => ['preferred' => true]],
        );

        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);

        DB::table('accounting_settings')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['live_enabled' => true]);

        return $owner;
    }

    public function test_education_phase2_fees_gl_beam_ai_matcher_timetable_and_parent_pwa(): void
    {
        $owner = $this->onboardWithLiveGl('bursar@betterlinkhigh.ac.zw', 'Betterlink High School', 'education');

        // 1. Setup Classes & Subjects
        $c1 = $this->actingAs($owner)->postJson('/education/classes', [
            'code' => 'F4A',
            'name' => 'Form 4A',
            'level' => 'o_level',
            'class_teacher' => 'Mr Moyo',
        ])->assertOk()->json('data');

        $c2 = $this->actingAs($owner)->postJson('/education/classes', [
            'code' => 'F4B',
            'name' => 'Form 4B',
            'level' => 'o_level',
            'class_teacher' => 'Mrs Sithole',
        ])->assertOk()->json('data');

        $subMath = $this->actingAs($owner)->postJson('/education/subjects', [
            'code' => '4004', 'name' => 'Mathematics', 'level' => 'o_level', 'is_compulsory' => true,
        ])->assertOk()->json('data');
        $this->actingAs($owner)->postJson('/education/subjects', [
            'code' => '1122', 'name' => 'English Language', 'level' => 'o_level', 'is_compulsory' => true,
        ])->assertOk();
        $this->actingAs($owner)->postJson('/education/subjects', [
            'code' => '4024', 'name' => 'Combined Science', 'level' => 'o_level', 'is_compulsory' => true,
        ])->assertOk();

        // 2. Enrol 1 self-funded student + 1 BEAM student
        $sSelf = $this->actingAs($owner)->postJson('/education/students', [
            'full_name' => 'Tadiwa Mupfumi',
            'student_type' => 'day',
            'class_id' => $c1['id'],
            'funding_type' => 'self',
            'guardian_name' => 'Mrs Mupfumi',
            'guardian_phone' => '+263771234567',
        ])->assertOk()->json('data');

        $sBeam = $this->actingAs($owner)->postJson('/education/students', [
            'full_name' => 'Tendai Dhliwayo',
            'student_type' => 'day',
            'class_id' => $c1['id'],
            'funding_type' => 'beam',
            'guardian_name' => 'Mr Dhliwayo',
            'guardian_phone' => '+263772998877',
        ])->assertOk()->json('data');

        // 3. Create Term Fee Structure ($250 + $45 = $295) & Bulk Generate Term Invoices (GL synced!)
        $fs = $this->actingAs($owner)->postJson('/education/fees/structures', [
            'code' => 'OLV-DAY-T1',
            'name' => 'O-Level Day Term 1',
            'level' => 'o_level',
            'student_type' => 'day',
            'tuition_usd' => 250,
            'levy_usd' => 45,
        ])->assertOk()->json('data');
        $this->assertEquals(295.0, (float) $fs['total_usd']);

        $gen = $this->actingAs($owner)->postJson('/education/fees/generate-invoices', [
            'fee_structure_id' => $fs['id'],
            'beam_coverage_pct' => 100,
        ])->assertOk()->json('data');
        $this->assertEquals(2, $gen['created']);
        $this->assertEquals(2, $gen['gl_posted']);

        $fees = $this->actingAs($owner)->getJson('/education/fees/overview')->assertOk()->json('data');
        $invSelf = collect($fees['invoices'])->firstWhere('student_id', $sSelf['id']);
        $invBeam = collect($fees['invoices'])->firstWhere('student_id', $sBeam['id']);

        $this->assertEquals(295.0, (float) $invSelf['net_due_usd']);
        $this->assertEquals('unpaid', $invSelf['status']);
        $this->assertNotNull($invSelf['journal_batch_id']);

        $this->assertEquals(295.0, (float) $invBeam['funding_grant_usd']);
        $this->assertEquals(0.0, (float) $invBeam['net_due_usd']);
        $this->assertEquals('waived', $invBeam['status']);
        $this->assertNotNull($invBeam['journal_batch_id']);

        // 4. Shona / Fuzzy AI Bank-Statement Matcher (inverted surname + typo!)
        $matches = $this->actingAs($owner)->postJson('/education/fees/match-statement', [
            'statement' => 'ZIPIT MUPFUMI TADIVA FEES 295.00',
        ])->assertOk()->json('data');

        $this->assertCount(1, $matches);
        $this->assertNotNull($matches[0]['best_match']);
        $this->assertEquals($invSelf['id'], $matches[0]['best_match']['fee_invoice_id']);
        $this->assertGreaterThanOrEqual(60.0, (float) $matches[0]['best_match']['confidence']);

        // 5. Post AI-matched Payment -> Invoice Paid & GL Balanced!
        $pay = $this->actingAs($owner)->postJson('/education/fees/payments', [
            'fee_invoice_id' => $invSelf['id'],
            'amount_usd' => 295.00,
            'method' => 'bank',
            'bank_narrative' => 'ZIPIT MUPFUMI TADIVA FEES 295.00',
            'matched_by' => 'ai_fuzzy',
            'confidence_score' => $matches[0]['best_match']['confidence'],
        ])->assertOk()->json('data');
        $this->assertNotNull($pay['journal_batch_id']);

        $feesAfter = $this->actingAs($owner)->getJson('/education/fees/overview')->assertOk()->json('data');
        $this->assertEquals(295.0, (float) $feesAfter['kpis']['collected_usd']);
        $this->assertEquals(0.0, (float) $feesAfter['kpis']['outstanding_usd']);
        $this->assertEquals(1, $feesAfter['kpis']['ai_matched_count']);

        // Check GL Debits === Credits across tenant
        app(TenantContext::class)->id = $owner->tenant_id;
        $debits = (float) JournalLine::sum('debit');
        $credits = (float) JournalLine::sum('credit');
        $this->assertEquals(round($debits, 2), round($credits, 2));

        // 6. Timetable Auto-Generator & Teacher Clash Guard
        $tt = $this->actingAs($owner)->postJson('/education/timetable/generate', [
            'class_id' => $c1['id'],
            'academic_year' => '2026',
            'term' => 'Term 1',
            'periods_per_day' => 6,
        ])->assertOk()->json('data');
        $this->assertEquals(30, $tt['slots_created']);

        // Attempt assigning Mr Moyo to Class 2 at Day 1 Period 1 -> must reject with 422 clash!
        $this->actingAs($owner)->postJson('/education/timetable/slots', [
            'class_id' => $c2['id'],
            'subject_id' => $subMath['id'],
            'day_of_week' => 1,
            'period_number' => 1,
            'teacher_name' => 'Mr Moyo',
            'academic_year' => '2026',
            'term' => 'Term 1',
        ])->assertStatus(422);

        // 7. Parent / Student Mobile PWA (/school-app/{slug})
        $slug = Str::slug('Betterlink High School').'-'.$owner->tenant_id;
        $this->get('/school-app/'.$slug)->assertOk()->assertSee('Betterlink High School');

        // Wrong guardian phone tail -> 403
        $this->postJson('/school-app/'.$slug.'/lookup', [
            'admission_number' => $sSelf['admission_number'],
            'phone_tail' => '0000',
        ])->assertForbidden();

        // Correct admission # + last 4 digits -> 200 with zero balance & 1 payment receipt
        $this->postJson('/school-app/'.$slug.'/lookup', [
            'admission_number' => $sSelf['admission_number'],
            'phone_tail' => '4567',
        ])->assertOk()
            ->assertJsonPath('data.student.full_name', 'Tadiwa Mupfumi')
            ->assertJsonPath('data.fees_summary.balance_usd', 0)
            ->assertJsonPath('data.fees_summary.paid_usd', 295);
    }

    public function test_water_catchment_phase2_gl_billing_iot_telemetry_and_public_portal(): void
    {
        $owner = $this->onboardWithLiveGl('director@uppermanyame.org.zw', 'Upper Manyame Catchment Council', 'water_catchment');

        app(TenantContext::class)->id = $owner->tenant_id;
        $div = Division::create([
            'tenant_id' => $owner->tenant_id,
            'code' => 'UMC',
            'name' => 'Upper Manyame Sub-Catchment',
            'active' => true,
        ]);

        // 1. Create dam linked to UMC division
        $dam = $this->actingAs($owner)->postJson('/water-catchment/bodies', [
            'code' => 'DAM-CHV',
            'name' => 'Lake Chivero',
            'body_type' => 'dam',
            'division_id' => $div->id,
            'sub_catchment' => 'Upper Manyame',
            'capacity_ml' => 247000,
            'live_level_pct' => 75.0,
            'gps_lat' => '-17.8995',
            'gps_lng' => '30.7950',
        ])->assertOk()->json('data');

        // 2. Apply & 3-tier approve permit
        $permit = $this->actingAs($owner)->postJson('/water-catchment/permits', [
            'division_id' => $div->id,
            'water_body_id' => $dam['id'],
            'applicant_name' => 'Mazowe Citrus Estates',
            'applicant_phone' => '+263779111222',
            'applicant_email' => 'secret@mazowe.co.zw',
            'requested_ml_yr' => 120,
            'tariff_per_ml_usd' => 15,
        ])->assertOk()->json('data');

        foreach (['tier_1', 'tier_2', 'tier_3'] as $_) {
            $this->actingAs($owner)->postJson('/water-catchment/permits/'.$permit['id'].'/decide', [
                'decision' => 'approved',
            ])->assertOk();
        }

        // 3. Record 10 ML meter reading ($150) & Auto-Invoice straight into Betterlink One GL
        $reading = $this->actingAs($owner)->postJson('/water-catchment/meters', [
            'permit_id' => $permit['id'],
            'previous_reading_ml' => 50,
            'current_reading_ml' => 60,
        ])->assertOk()->json('data');
        $this->assertEquals(150.0, (float) $reading['amount_usd']);

        $billed = $this->actingAs($owner)->postJson('/water-catchment/meters/bill-to-gl', [])
            ->assertOk()
            ->json('data');
        $this->assertEquals(1, $billed['invoiced_count']);
        $this->assertEquals(1, $billed['gl_posted_count']);
        $this->assertEquals(150.0, (float) $billed['total_usd']);

        $updatedReading = DB::table('water_meter_readings')->where('id', $reading['id'])->first();
        $this->assertEquals('billed', $updatedReading->billing_status);
        $this->assertStringStartsWith('WTR-', (string) $updatedReading->invoice_ref);
        $this->assertNotNull($updatedReading->journal_batch_id);

        // Verify Division allocation tagged the GL journal batch to UMC
        $allocDiv = DB::table('division_allocations')
            ->where('entity_type', 'journal_batch')
            ->where('entity_id', $updatedReading->journal_batch_id)
            ->value('division_id');
        $this->assertEquals($div->id, (int) $allocDiv);

        // 4. IoT / SCADA Telemetry Packet -> Critical low level + low battery alert + live dam update!
        $slug = Str::slug('Upper Manyame Catchment Council').'-'.$owner->tenant_id;
        $tel = $this->postJson('/water-app/'.$slug.'/telemetry', [
            'station_code' => 'DAM-CHV',
            'level_pct' => 22.5,
            'flow_m3_s' => 1.8,
            'battery_pct' => 12,
            'signal_dbm' => -88,
        ])->assertOk()->json('data');
        $this->assertTrue((bool) $tel['alert_flag']);
        $this->assertStringContainsString('Critical low water level', (string) $tel['alert_reason']);
        $this->assertStringContainsString('Low sensor battery', (string) $tel['alert_reason']);

        $damAfter = DB::table('water_bodies')->where('id', $dam['id'])->first();
        $this->assertEquals(22.5, (float) $damAfter->live_level_pct);
        $this->assertEquals('critical', $damAfter->status);

        // 5. Public Stakeholder Transparency Portal (no private applicant contact leaked!)
        $this->get('/water-portal/'.$slug)
            ->assertOk()
            ->assertSee('Upper Manyame Catchment Council')
            ->assertSee('Lake Chivero')
            ->assertSee('22.5%')
            ->assertDontSee('secret@mazowe.co.zw')
            ->assertDontSee('+263779111222');
    }
}
