<?php

namespace Tests\Feature;

use App\Models\ChartAccount;
use App\Models\ComplianceDocument;
use App\Models\ManagedDocument;
use App\Models\TenantModule;
use App\Models\Tender;
use App\Models\TradeDocument;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingLedger;
use App\Services\AccountingSetup;
use App\Services\Onboarding;
use App\Services\Suppliers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private Warehouse $w;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        config(['services.gemini.key' => '']); // Force deterministic offline classifier in tests

        $this->u = app(Onboarding::class)->register([
            'name' => 'Owner',
            'email' => 'docs@example.test',
            'password' => 'SecurePassword123',
            'company_name' => 'BRetail Corp',
            'industry' => 'general',
            'base_currency' => 'USD',
            'branch_name' => 'Main',
            'branch_code' => 'MAIN',
            'warehouse_name' => 'Main',
        ]);

        TenantModule::whereIn('key', ['inventory', 'accounting', 'purchasing', 'sales', 'tenders', 'compliance', 'documents'])->update(['enabled' => true]);
        DB::table('tenant_subscriptions')->where('tenant_id', $this->u->tenant_id)->update(['status' => 'active']);
        $this->w = Warehouse::first();

        $today = AccountingLedger::today();
        app(AccountingSetup::class)->initialize($this->u, [
            'name' => 'FY',
            'starts_on' => substr($today, 0, 4).'-01-01',
            'ends_on' => substr($today, 0, 4).'-12-31',
        ]);
    }

    public function test_supplier_invoice_upload_identification_and_routing_to_purchasing(): void
    {
        $supplier = app(Suppliers::class)->save($this->u, [
            'code' => 'ACME',
            'name' => 'Acme Hardware',
            'terms_days' => 30,
            'active' => true,
        ]);
        $expenseAccount = ChartAccount::where('is_cash', false)->where('active', true)->where('type', 'expense')->firstOrFail();

        $this->actingAs($this->u);

        $file = UploadedFile::fake()->createWithContent(
            'TAX_INVOICE_INV-2026-88.txt',
            "TAX INVOICE\nInvoice Number: INV-2026-88\nBill To: BRetail Corp\nTotal: USD 450.00\nDate: ".AccountingLedger::today()
        );

        $uploadRes = $this->post('/documents/upload', [
            'file' => $file,
            'source' => 'camera',
        ])->assertOk();

        $docId = $uploadRes->json('document.id');
        $this->assertSame('supplier_invoice', $uploadRes->json('document.detected_type'));
        $this->assertSame('pending_review', $uploadRes->json('document.status'));

        $today = AccountingLedger::today();
        $processRes = $this->postJson("/documents/{$docId}/process", [
            'detected_type' => 'supplier_invoice',
            'title' => 'Acme Hardware Supplies',
            'document_number' => 'INV-2026-88',
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->w->id,
            'expense_account_id' => $expenseAccount->id,
            'document_date' => $today,
            'due_date' => $today,
            'total_amount' => '450.00',
            'tax_rate' => '0',
        ])->assertOk();

        $this->assertSame('processed', $processRes->json('document.status'));
        $this->assertSame('trade_document', $processRes->json('document.linked_type'));
        $this->assertTrue(TradeDocument::withoutGlobalScopes()->where('kind', 'bill')->where('reference', 'INV-2026-88')->exists());
    }

    public function test_tender_document_auto_identification_and_routing_to_tenders(): void
    {
        $this->actingAs($this->u);

        $file = UploadedFile::fake()->createWithContent(
            'PRAZ_RFP_ICT_2026_09.txt',
            "INVITATION TO BID / REQUEST FOR PROPOSAL\nProcuring Entity: City of Harare\nTender Reference: RFP-ICT-2026-09\nSupply of Network Servers\nClosing Date: 2026-12-28"
        );

        $uploadRes = $this->post('/documents/upload', [
            'file' => $file,
            'source' => 'upload',
        ])->assertOk();

        $docId = $uploadRes->json('document.id');
        $this->assertSame('tender_rfp', $uploadRes->json('document.detected_type'));

        $processRes = $this->postJson("/documents/{$docId}/process", [
            'detected_type' => 'tender_rfp',
            'document_number' => 'RFP-ICT-2026-09',
            'title' => 'Supply of Network Servers',
            'counterparty_name' => 'City of Harare',
            'procurement_category' => 'ict',
            'due_date' => '2026-12-28',
            'currency' => 'USD',
        ])->assertOk();

        $this->assertSame('processed', $processRes->json('document.status'));
        $this->assertSame('tender', $processRes->json('document.linked_type'));

        app(\App\Services\TenantContext::class)->id = $this->u->tenant_id;
        $tender = Tender::where('reference_number', 'RFP-ICT-2026-09')->first();
        $this->assertNotNull($tender);
        $this->assertGreaterThanOrEqual(1, $tender->documents()->count());

        $tenderDoc = $tender->documents()->first();
        $this->actingAs($this->u)
            ->get("/tenders/documents/{$tenderDoc->id}/preview")
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="PRAZ_RFP_ICT_2026_09.txt"');

        $this->actingAs($this->u)
            ->get("/documents/{$docId}/preview")
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="PRAZ_RFP_ICT_2026_09.txt"');

        // Simulate ephemeral container disk wipe (e.g. Laravel Cloud redeploy)
        $storedPath = ManagedDocument::withoutGlobalScopes()->findOrFail($docId)->storage_path;
        Storage::disk('local')->delete($storedPath);
        $this->actingAs($this->u)->get("/documents/{$docId}/preview")->assertOk();
        $this->actingAs($this->u)->get("/documents/{$docId}/download")->assertOk();
    }

    public function test_compliance_certificate_identification_and_mobile_qr_upload(): void
    {
        $this->actingAs($this->u);

        $dataRes = $this->getJson('/documents/data')->assertOk();
        $mobileUrl = $dataRes->json('data.mobile_upload_url');
        $this->assertNotEmpty($mobileUrl);

        // Smartphone guest opens signed mobile capture page & uploads ZIMRA certificate
        $this->get($mobileUrl)->assertOk()->assertSee('Betterlink One Mobile Document Scanner');

        $certFile = UploadedFile::fake()->createWithContent(
            'ZIMRA_ITF263_Tax_Clearance.pdf',
            'ZIMRA Tax Clearance Certificate ITF263'
        );

        $this->post($mobileUrl, ['file' => $certFile])->assertRedirect();

        app(\App\Services\TenantContext::class)->id = $this->u->tenant_id;
        $doc = ManagedDocument::latest('id')->firstOrFail();
        $this->assertSame('mobile_qr', $doc->source);
        $this->assertSame('compliance_certificate', $doc->detected_type);

        $this->actingAs($this->u)->postJson("/documents/{$doc->id}/process", [
            'detected_type' => 'compliance_certificate',
            'title' => 'ZIMRA Tax Clearance 2026',
            'compliance_category' => 'tax',
            'compliance_type_key' => 'zimra_tax_clearance',
            'counterparty_name' => 'ZIMRA',
            'document_number' => 'ITF263-2026-001',
            'document_date' => '2026-01-01',
            'due_date' => '2026-12-31',
        ])->assertOk()->assertJsonPath('document.status', 'processed');

        $compDoc = ComplianceDocument::withoutGlobalScopes()->where('reference_number', 'ITF263-2026-001')->first();
        $this->assertNotNull($compDoc);
        $this->actingAs($this->u)
            ->get("/compliance/preview/{$compDoc->id}")
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="ZIMRA_ITF263_Tax_Clearance.pdf"');
    }
}
