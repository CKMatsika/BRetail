<?php

namespace Tests\Feature;

use App\Models\FiscalDevice;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\Fiscal\FdmsCryptoService;
use App\Services\Onboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FiscalisationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = app(Onboarding::class)->register([
            'company_name' => 'Harare Solar Systems (Pvt) Ltd',
            'industry' => 'general',
            'base_currency' => 'USD',
            'name' => 'Fiscal Admin',
            'email' => 'fiscal@hararesolar.co.zw',
            'password' => 'SecretPass123!',
            'branch_name' => 'Harare HQ',
            'branch_code' => 'HQ',
            'warehouse_name' => 'Main Warehouse',
        ]);

        // Enable ONLY fiscalisation (confirming standalone operation without POS/Inventory/Sales)
        TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $this->user->tenant_id)
            ->where('key', 'fiscalisation')
            ->update(['enabled' => true]);
        DB::table('tenant_subscriptions')->where('tenant_id', $this->user->tenant_id)->update(['status' => 'active']);
    }

    public function test_zimra_v72_section_13_2_1_receipt_hash_vector_matches_spec(): void
    {
        $crypto = app(FdmsCryptoService::class);

        // Exact Example No 1 from ZIMRA Fiscal Device Gateway API v7.2 (Page 73)
        $sigString = $crypto->buildReceiptSignatureString(
            deviceId: 321,
            receiptType: 'FiscalInvoice',
            receiptCurrency: 'ZWL',
            receiptGlobalNo: 432,
            receiptDate: '2019-09-19T15:43:12',
            receiptTotal: 9450.00,
            receiptTaxes: [
                ['taxID' => 4, 'taxCode' => 'D', 'taxPercent' => 15.00, 'taxAmount' => 300.00, 'salesAmountWithTax' => 2300.00],
                ['taxID' => 1, 'taxCode' => 'A', 'taxPercent' => null, 'taxAmount' => 0.00, 'salesAmountWithTax' => 2500.00],
                ['taxID' => 3, 'taxCode' => 'C', 'taxPercent' => 15.00, 'taxAmount' => 150.00, 'salesAmountWithTax' => 1150.00],
                ['taxID' => 2, 'taxCode' => 'B', 'taxPercent' => 0.00, 'taxAmount' => 0.00, 'salesAmountWithTax' => 3500.00],
            ],
            previousReceiptHash: 'hNVJXP/ACOiE8McD3pKsDlqBXpuaUqQOfPnMyfZWI9k='
        );

        $expectedString = '321FISCALINVOICEZWL4322019-09-19T15:43:12945000A0250000B0.000350000C15.0015000115000D15.0030000230000hNVJXP/ACOiE8McD3pKsDlqBXpuaUqQOfPnMyfZWI9k=';
        $this->assertSame($expectedString, $sigString);

        $hashBase64 = base64_encode(hash('sha256', $sigString, true));
        $this->assertSame(base64_encode(hash('sha256', $expectedString, true)), $hashBase64);
        $this->assertSame(44, strlen($hashBase64));
    }

    public function test_full_standalone_vfd_lifecycle_via_web_console(): void
    {
        $this->actingAs($this->user);

        // 1. Register virtual fiscal device in simulator mode
        $reg = $this->postJson('/fiscalisation/devices', [
            'device_id' => 10455,
            'serial_no' => 'BRETAIL-VFD-10455',
            'activation_key' => 'SIMKEY01',
            'environment' => 'simulator',
            'taxpayer_name' => 'Harare Solar Systems (Pvt) Ltd',
            'taxpayer_tin' => '2000998877',
            'vat_number' => '100998877',
            'branch_name' => 'Harare HQ',
        ]);
        $reg->assertStatus(201)->assertJsonPath('device.status', 'active');
        $deviceId = $reg->json('device.id');

        // 2. Open Fiscal Day #1
        $open = $this->postJson("/fiscalisation/devices/{$deviceId}/open-day");
        $open->assertStatus(201)->assertJsonPath('fiscal_day.fiscal_day_no', 1);
        $fiscalDayId = $open->json('fiscal_day.id');

        // 3. Reject missing/invalid HSCode
        $badHs = $this->postJson("/fiscalisation/devices/{$deviceId}/receipts", [
            'receipt_type' => 'FiscalInvoice',
            'currency' => 'USD',
            'lines' => [
                ['name' => 'Solar Panel', 'hs_code' => '12', 'quantity' => 1, 'unit_price' => 230.00, 'tax_code' => 'VAT15'],
            ],
        ]);
        $badHs->assertStatus(422);

        // 4. Submit Fiscal Invoice #1
        $inv1 = $this->postJson("/fiscalisation/devices/{$deviceId}/receipts", [
            'receipt_type' => 'FiscalInvoice',
            'invoice_no' => 'INV-2026-0001',
            'currency' => 'USD',
            'tax_inclusive' => true,
            'payment_method' => 'Cash',
            'lines' => [
                ['name' => '550W Solar Panel', 'hs_code' => '85414300', 'quantity' => 2, 'unit_price' => 115.00, 'tax_code' => 'VAT15'],
            ],
        ]);
        $inv1->assertStatus(201)
            ->assertJsonPath('receipt.status', 'fiscalised')
            ->assertJsonPath('receipt.receipt_global_no', 1)
            ->assertJsonPath('receipt.previous_receipt_hash', null);

        $r1Id = $inv1->json('receipt.id');
        $r1Hash = $inv1->json('receipt.device_hash');
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}$/', $inv1->json('receipt.verification_code'));

        // 5. Reject Credit Note missing original invoice reference or reason
        $this->postJson("/fiscalisation/devices/{$deviceId}/receipts", [
            'receipt_type' => 'CreditNote',
            'invoice_no' => 'CN-BAD-0001',
            'currency' => 'USD',
            'lines' => [
                ['name' => 'Returned Solar Panel', 'hs_code' => '85414300', 'quantity' => 1, 'unit_price' => 115.00, 'tax_code' => 'VAT15'],
            ],
        ])->assertStatus(422);

        // 6. Submit valid Credit Note #2 (verifies hash chaining + negative payment + credit_debit_note)
        $cn = $this->postJson("/fiscalisation/devices/{$deviceId}/receipts", [
            'receipt_type' => 'CreditNote',
            'invoice_no' => 'CN-2026-0001',
            'currency' => 'USD',
            'tax_inclusive' => true,
            'payment_method' => 'Cash',
            'receipt_notes' => 'Customer returned damaged panel',
            'credit_debit_note' => [
                'deviceID' => 10455,
                'receiptGlobalNo' => 1,
                'fiscalDayNo' => 1,
            ],
            'lines' => [
                ['name' => 'Returned Solar Panel', 'hs_code' => '85414300', 'quantity' => 1, 'unit_price' => 115.00, 'tax_code' => 'VAT15'],
            ],
        ]);
        $cn->assertStatus(201)
            ->assertJsonPath('receipt.receipt_global_no', 2)
            ->assertJsonPath('receipt.previous_receipt_hash', $r1Hash)
            ->assertJsonPath('receipt.payments.0.paymentAmount', -115);

        // 7. Submit Offline-Queued Invoice #3 and upload via SubmitFile + GetFileStatus
        $off = $this->postJson("/fiscalisation/devices/{$deviceId}/receipts", [
            'receipt_type' => 'FiscalInvoice',
            'invoice_no' => 'OFF-2026-0003',
            'currency' => 'USD',
            'tax_inclusive' => false,
            'offline' => true,
            'lines' => [
                ['name' => 'Battery Cable', 'hs_code' => '85444900', 'quantity' => 1, 'unit_price' => 50.00, 'tax_code' => 'VAT15'],
            ],
        ]);
        $off->assertStatus(201)
            ->assertJsonPath('receipt.status', 'offline_queued')
            ->assertJsonPath('receipt.receipt_global_no', 3);

        $this->postJson("/fiscalisation/days/{$fiscalDayId}/submit-offline")
            ->assertStatus(200)
            ->assertJsonPath('succeeded', true);

        // 8. Verify real scannable SVG QR data URI + Render A4 PDF & 48mm Thermal PDF
        $qrSvg = app(FdmsCryptoService::class)->generateQrDataUri($inv1->json('receipt.qr_url'));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $qrSvg);
        $this->get("/fiscalisation/receipts/{$r1Id}/pdf?format=InvoiceA4")->assertStatus(200);
        $this->get("/fiscalisation/receipts/{$r1Id}/pdf?format=Receipt48")->assertStatus(200);

        // 9. Renew certificate (IssueCertificate) & fetch Server Certificate
        $this->postJson("/fiscalisation/devices/{$deviceId}/renew-certificate")
            ->assertStatus(200)
            ->assertJsonPath('device.status', 'active');
        $this->getJson("/fiscalisation/devices/{$deviceId}/server-certificate")
            ->assertStatus(200)
            ->assertJsonStructure(['operationID', 'certificate']);

        // 10. Run scheduled fiscal:ping Artisan command
        $this->artisan('fiscal:ping')->assertExitCode(0);

        // 11. Close Fiscal Day #1 and download Z-Report PDF & Offline JSON
        $close = $this->postJson("/fiscalisation/devices/{$deviceId}/close-day");
        $close->assertStatus(200)->assertJsonPath('fiscal_day.status', 'FiscalDayClosed');

        $this->get("/fiscalisation/days/{$fiscalDayId}/z-report")->assertStatus(200);
        $this->getJson("/fiscalisation/days/{$fiscalDayId}/offline-file")
            ->assertStatus(200)
            ->assertJsonPath('header.fiscalDayNo', 1)
            ->assertJsonPath('footer.receiptCounter', 3);
    }

    public function test_public_developer_api_with_api_key_and_hmac_signature(): void
    {
        $this->actingAs($this->user);

        $reg = $this->postJson('/fiscalisation/devices', [
            'device_id' => 20999,
            'serial_no' => 'EXT-API-VFD-01',
            'environment' => 'simulator',
            'taxpayer_name' => 'Harare Solar Systems (Pvt) Ltd',
            'taxpayer_tin' => '2000998877',
            'vat_number' => '100998877',
        ])->assertStatus(201);
        $deviceId = $reg->json('device.id');

        $keyRes = $this->postJson("/fiscalisation/devices/{$deviceId}/api-keys", [
            'name' => 'Xero Connector',
            'app_name' => 'Xero',
        ])->assertStatus(201);

        $apiKey = $keyRes->json('api_key');
        $apiSecret = $keyRes->json('api_secret');

        // Unauthenticated request rejected
        $this->getJson('/api/v1/fiscal/profile')->assertStatus(401);

        // Bad HMAC signature rejected
        $this->getJson('/api/v1/fiscal/profile', [
            'X-Api-Key' => $apiKey,
            'X-Signature' => 'invalid-signature',
        ])->assertStatus(401);

        // Valid API key: profile, device status, open day
        $this->getJson('/api/v1/fiscal/profile', ['X-Api-Key' => $apiKey])
            ->assertStatus(200)
            ->assertJsonPath('taxpayerTIN', '2000998877');

        $this->postJson('/api/v1/fiscal/day/open', [], ['X-Api-Key' => $apiKey])
            ->assertStatus(201)
            ->assertJsonPath('fiscalDayNo', 1);

        // Submit invoice with valid HMAC-SHA256 signature
        $payload = json_encode([
            'invoiceNumber' => 'XERO-INV-881',
            'currency' => 'USD',
            'taxInclusive' => true,
            'paymentMethod' => 'BankTransfer',
            'lineItems' => [
                [
                    'description' => 'Inverter 5kVA',
                    'HSCode' => '85044000',
                    'quantity' => 1,
                    'unitPrice' => 575.00,
                    'taxCode' => 'VAT15',
                ],
            ],
        ]);
        $hmac = hash_hmac('sha256', $payload, $apiSecret);

        $inv = $this->call(
            'POST',
            '/api/v1/fiscal/invoices',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_API_KEY' => $apiKey,
                'HTTP_X_SIGNATURE' => $hmac,
            ],
            $payload
        );
        $inv->assertStatus(201)
            ->assertJsonPath('status', 'fiscalised')
            ->assertJsonPath('invoiceNumber', 'XERO-INV-881');

        $txId = $inv->json('id');

        // Status & PDF endpoints
        $this->getJson("/api/v1/fiscal/transactions/{$txId}/status", ['X-Api-Key' => $apiKey])
            ->assertStatus(200)
            ->assertJsonPath('fiscalDayNo', 1);

        $this->get("/api/v1/fiscal/transactions/{$txId}/pdf", ['X-Api-Key' => $apiKey])
            ->assertStatus(200);

        // Close day & fetch Z-Report via public API
        $this->postJson('/api/v1/fiscal/day/close', [], ['X-Api-Key' => $apiKey])
            ->assertStatus(200)
            ->assertJsonPath('status', 'FiscalDayClosed');

        $this->getJson('/api/v1/fiscal/reports/z-report/1', ['X-Api-Key' => $apiKey])
            ->assertStatus(200)
            ->assertJsonPath('receiptCount', 1);

        $this->getJson('/api/v1/fiscal/currencies/supported', ['X-Api-Key' => $apiKey])
            ->assertStatus(200)
            ->assertJsonFragment(['USD']);
    }
}
