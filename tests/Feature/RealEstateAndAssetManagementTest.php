<?php

namespace Tests\Feature;

use App\Models\JournalBatch;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RealEstateAndAssetManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(string $industry, array $modules): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Managing Director',
            'email' => 'md-'.$industry.'@betterlink.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink '.$industry.' Pvt Ltd',
            'industry' => $industry,
            'base_currency' => 'USD',
            'branch_name' => 'Harare HQ',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Main Office',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        foreach (['accounting', ...$modules] as $k) {
            TenantModule::updateOrCreate(
                ['tenant_id' => $owner->tenant_id, 'key' => $k],
                ['enabled' => true, 'settings' => ['preferred' => true]]
            );
        }

        app(AccountingSetup::class)->initialize($owner, [
            'name' => 'FY2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);

        return $owner;
    }

    public function test_real_estate_eacz_trust_stand_sales_and_qr_tenant_mobile_pwa(): void
    {
        $owner = $this->createOwner('real_estate_property', ['real_estate_property']);

        // 1. Add Property & Unit
        $prop = $this->actingAs($owner)->postJson('/real-estate/properties', [
            'name' => 'Borrowdale Office Park',
            'property_type' => 'commercial',
            'landlord_name' => 'Zimre Properties Trust',
            'commission_percent' => 10,
            'market_valuation_usd' => 850000,
        ])->assertStatus(201)->json('property');

        $unit = $this->actingAs($owner)->postJson('/real-estate/units', [
            'property_id' => $prop['id'],
            'unit_code' => 'Suite 104',
            'monthly_rent_usd' => 1000,
            'monthly_levy_usd' => 150,
            'zesa_meter' => 'ZESA-44019',
        ])->assertStatus(201)->json('unit');

        // 2. Create Lease with Tenant App PIN
        $this->actingAs($owner)->postJson('/real-estate/leases', [
            'unit_id' => $unit['id'],
            'tenant_name' => 'Kudakwashe Chikomo',
            'tenant_phone' => '+263771234567',
            'portal_pin' => '4321',
            'deposit_held_usd' => 1000,
        ])->assertStatus(201);

        // 3. Run Monthly Rent Roll -> auto-posts to GL
        $roll = $this->actingAs($owner)->postJson('/real-estate/rent-roll', [
            'billing_month' => '2026-12',
        ])->assertStatus(201);
        $this->assertEquals(1, $roll->json('generated_count'));
        $invId = $roll->json('invoices.0.id');
        $slug = $roll->json('dashboard.portal_slug');

        // 4. Tenant scans QR code, opens PWA, logs in with Phone + PIN, views invoice, pays rent & logs maintenance ticket!
        $this->get("/tenant-app/{$slug}")->assertOk()->assertSee('Tenant Rental Portal');
        $this->getJson("/tenant-app/{$slug}/manifest.json")->assertOk();

        $login = $this->postJson("/tenant-app/{$slug}/login", [
            'phone' => '+263771234567',
            'pin' => '4321',
        ])->assertOk();
        $token = $login->json('token');

        $this->getJson("/tenant-app/{$slug}/me", ['X-Tenant-Token' => $token])
            ->assertOk()
            ->assertJsonPath('balance_due_usd', 1150);

        $this->postJson("/tenant-app/{$slug}/pay", [
            'invoice_id' => $invId,
            'amount_usd' => 1150,
            'payment_ref' => 'ECOCASH-99881',
        ], ['X-Tenant-Token' => $token])->assertOk();

        $this->postJson("/tenant-app/{$slug}/tickets", [
            'category' => 'plumbing',
            'description' => 'Leaking tap in Suite 104 kitchenette',
        ], ['X-Tenant-Token' => $token])->assertStatus(201);

        // 5. Generate EACZ Landlord Trust Disbursement Statement (Gross $1,150 -> 10% comm $115 + 15% VAT $17.25 -> Net $1,017.75)
        $disb = $this->actingAs($owner)->postJson('/real-estate/disbursements', [
            'property_id' => $prop['id'],
            'period_month' => '2026-12',
        ])->assertStatus(201)->json('disbursement');
        $this->assertEquals(1150.0, (float) $disb['gross_rent_collected_usd']);
        $this->assertEquals(115.0, (float) $disb['agency_commission_usd']);
        $this->assertEquals(1017.75, (float) $disb['net_landlord_payout_usd']);

        // 6. Property Development Stand Sale
        $this->actingAs($owner)->postJson('/real-estate/stand-sales', [
            'property_id' => $prop['id'],
            'stand_or_unit_ref' => 'Stand 412',
            'buyer_name' => 'Rumbidzai Moyo',
            'sale_price_usd' => 45000,
            'deposit_paid_usd' => 9000,
        ])->assertStatus(201);
    }

    public function test_asset_management_nav_ipec_prescribed_assets_fee_billing_and_ai_commentary(): void
    {
        config(['services.mistral.key' => '']);
        $owner = $this->createOwner('asset_management', ['asset_management']);

        // 1. Create Pension Fund Mandate (20% IPEC Prescribed Asset minimum, 2.0% p.a. mgmt fee)
        $m = $this->actingAs($owner)->postJson('/asset-management/mandates', [
            'client_or_fund_name' => 'National Pension Balanced Mandate',
            'mandate_type' => 'pension_fund',
            'custodian_bank' => 'Stanbic Nominees',
            'units_in_issue' => 100000,
            'management_fee_pct' => 2.0,
            'prescribed_asset_min_pct' => 20.0,
            'cash_balance_usd' => 50000,
        ])->assertStatus(201)->json('mandate');

        // 2. Add ZSE Equity ($150k) + IPEC Prescribed Asset Bond ($50k -> 20% of $250k NAV = COMPLIANT!)
        $this->actingAs($owner)->postJson('/asset-management/holdings', [
            'mandate_id' => $m['id'],
            'asset_class' => 'zse_equity',
            'instrument_name' => 'Delta Corporation Ltd',
            'cost_basis_usd' => 120000,
            'market_value_usd' => 150000,
        ])->assertStatus(201);

        $h2 = $this->actingAs($owner)->postJson('/asset-management/holdings', [
            'mandate_id' => $m['id'],
            'asset_class' => 'prescribed_asset',
            'instrument_name' => 'IDBZ Solar Infrastructure Bond',
            'cost_basis_usd' => 50000,
            'market_value_usd' => 50000,
            'is_prescribed_asset' => true,
        ])->assertStatus(201);

        $this->assertEquals(250000.0, (float) $h2->json('dashboard.mandates.0.nav_usd'));
        $this->assertEquals(2.5, (float) $h2->json('dashboard.mandates.0.unit_price_usd'));
        $this->assertEquals(20.0, (float) $h2->json('dashboard.mandates.0.prescribed_asset_pct'));
        $this->assertTrue((bool) $h2->json('dashboard.mandates.0.ipec_compliant'));

        // 3. Bill Quarterly AUM Management Fee ($250k * 2% / 4 = $1,250) -> Auto-posts to Live GL!
        $bill = $this->actingAs($owner)->postJson('/asset-management/bill-fee', [
            'mandate_id' => $m['id'],
            'period_label' => 'Q4 2026',
            'performance_fee_usd' => 500,
        ])->assertStatus(201)->json('billing');
        $this->assertEquals(1250.0, (float) $bill['management_fee_usd']);
        $this->assertEquals(1750.0, (float) $bill['total_fee_usd']);

        app(TenantContext::class)->id = $owner->tenant_id;
        $this->assertTrue(JournalBatch::where('tenant_id', $owner->tenant_id)->where('number', $bill['journal_number'])->exists());

        // 4. AI CIO Quarterly Commentary
        $this->actingAs($owner)->getJson('/asset-management/ai-commentary')
            ->assertOk()
            ->assertJsonStructure(['headline', 'market_view', 'ipec_compliance_note', 'recommendations']);
    }
}
