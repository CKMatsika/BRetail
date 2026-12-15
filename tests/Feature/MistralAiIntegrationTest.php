<?php

namespace Tests\Feature;

use App\Services\Ai\MistralClient;
use App\Services\Documents\DocumentClassifierService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MistralAiIntegrationTest extends TestCase
{
    public function test_mistral_client_chat_json_and_ocr(): void
    {
        config()->set('services.ai.provider', 'mistral');
        config()->set('services.mistral.key', 'test-mistral-key');
        config()->set('services.mistral.base_url', 'https://api.mistral.ai/v1');
        config()->set('services.mistral.model', 'mistral-large-latest');
        config()->set('services.mistral.ocr_model', 'mistral-ocr-latest');

        Http::fake([
            'https://api.mistral.ai/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => '{"status":"ok","provider":"mistral"}',
                    ],
                ]],
            ], 200),
            'https://api.mistral.ai/v1/ocr' => Http::response([
                'pages' => [
                    ['index' => 0, 'markdown' => 'TAX INVOICE #INV-9901 Total USD 1250.00'],
                ],
            ], 200),
        ]);

        $client = app(MistralClient::class);
        $this->assertTrue($client->isConfigured());
        $this->assertTrue($client->shouldUseAsPrimary());

        $json = $client->chatJson('Test prompt');
        $this->assertSame('ok', $json['status'] ?? null);
        $this->assertSame('mistral', $json['provider'] ?? null);

        $ocr = $client->extractDocumentOcr(base64_encode('%PDF-1.4 dummy'), 'application/pdf');
        $this->assertNotNull($ocr);
        $this->assertStringContainsString('INV-9901', $ocr);
    }

    public function test_document_classifier_uses_mistral_when_configured(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('docs/sample-invoice.txt', "TAX INVOICE\nSupplier: Acme Supplies\nTotal: USD 500.00");

        config()->set('services.ai.provider', 'auto');
        config()->set('services.mistral.key', 'test-mistral-key');
        config()->set('services.mistral.base_url', 'https://api.mistral.ai/v1');
        config()->set('services.gemini.key', null);

        Http::fake([
            'https://api.mistral.ai/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'detected_type' => 'supplier_invoice',
                            'confidence_score' => 96,
                            'title' => 'Acme Supplies Tax Invoice',
                            'document_number' => 'INV-500',
                            'counterparty_name' => 'Acme Supplies',
                            'document_date' => '2026-12-15',
                            'due_date' => '2027-01-15',
                            'currency' => 'USD',
                            'subtotal' => 432.90,
                            'tax_amount' => 67.10,
                            'total_amount' => 500.00,
                            'summary' => 'Supplier tax invoice from Acme Supplies.',
                            'line_items' => [],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $result = app(DocumentClassifierService::class)->classify('docs/sample-invoice.txt', 'sample-invoice.txt', 'text/plain');

        $this->assertSame('mistral_multimodal', $result['classifier']);
        $this->assertSame('supplier_invoice', $result['detected_type']);
        $this->assertSame('INV-500', $result['document_number']);
        $this->assertSame(500.0, (float) $result['total_amount']);
    }
}
