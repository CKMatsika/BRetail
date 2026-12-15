<?php

namespace App\Services\Documents;

use App\Services\Ai\MistralClient;
use App\Services\Tender\DocumentTextExtractor;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

final class DocumentClassifierService
{
    public function classify(string $storagePath, string $originalFilename, ?string $mimeType = null): array
    {
        $rawText = '';
        try {
            $extracted = app(DocumentTextExtractor::class)->extract($storagePath, $mimeType);
            $rawText = is_array($extracted) ? (string) ($extracted['text'] ?? '') : (string) $extracted;
        } catch (\Throwable $e) {
            Log::info('Document text extraction skipped: '.$e->getMessage());
        }

        if (trim($rawText) === '' && Storage::disk('local')->exists($storagePath) && str_starts_with(strtolower((string) $mimeType), 'text/')) {
            $rawText = (string) Storage::disk('local')->get($storagePath);
        }

        $mistral = app(MistralClient::class);
        if ($mistral->shouldUseAsPrimary()) {
            $mistralResult = $this->classifyWithMistral($mistral, $storagePath, $originalFilename, $mimeType, $rawText);
            if ($mistralResult) {
                return [
                    ...$mistralResult['data'],
                    'extracted_text' => mb_substr($mistralResult['extracted_text'], 0, 50000),
                    'classifier' => 'mistral_multimodal',
                ];
            }
        }

        $geminiResult = $this->classifyWithGemini($storagePath, $originalFilename, $mimeType, $rawText);
        if ($geminiResult) {
            return [
                ...$geminiResult,
                'extracted_text' => mb_substr($rawText, 0, 50000),
                'classifier' => 'gemini_multimodal',
            ];
        }

        if ($mistral->isConfigured() && ! $mistral->shouldUseAsPrimary()) {
            $mistralResult = $this->classifyWithMistral($mistral, $storagePath, $originalFilename, $mimeType, $rawText);
            if ($mistralResult) {
                return [
                    ...$mistralResult['data'],
                    'extracted_text' => mb_substr($mistralResult['extracted_text'], 0, 50000),
                    'classifier' => 'mistral_multimodal',
                ];
            }
        }

        $heuristic = $this->classifyHeuristic($originalFilename, $rawText);

        return [
            ...$heuristic,
            'extracted_text' => mb_substr($rawText, 0, 50000),
            'classifier' => 'heuristic',
        ];
    }

    private function classifyWithMistral(MistralClient $mistral, string $storagePath, string $originalFilename, ?string $mimeType, string $rawText): ?array
    {
        $resolvedMime = strtolower((string) $mimeType);
        $imageDataUrls = [];
        $workingText = $rawText;

        if (Storage::disk('local')->exists($storagePath)) {
            $size = Storage::disk('local')->size($storagePath);
            if ($size > 0 && $size <= 10 * 1024 * 1024) {
                if ($resolvedMime === 'application/pdf' && strlen(trim($workingText)) < 200) {
                    $ocrText = $mistral->extractDocumentOcr(base64_encode(Storage::disk('local')->get($storagePath)), 'application/pdf', 35);
                    if ($ocrText) {
                        $workingText = trim($workingText."\n\n".$ocrText);
                    }
                } elseif (in_array($resolvedMime, ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'], true)) {
                    $normalizedMime = $resolvedMime === 'image/jpg' ? 'image/jpeg' : $resolvedMime;
                    $imageDataUrls[] = "data:{$normalizedMime};base64,".base64_encode(Storage::disk('local')->get($storagePath));
                }
            }
        }

        $prompt = <<<PROMPT
You are a document classification and data extraction engine for Betterlink One ERP (a Zimbabwean enterprise ERP).
Inspect the attached document (image or extracted PDF text) and return ONLY valid JSON with these keys:
{
  "detected_type": "supplier_invoice | expense_receipt | tender_rfp | compliance_certificate | general",
  "confidence_score": 0 to 100,
  "title": "concise human-readable title",
  "document_number": "invoice #, receipt #, tender ref, or certificate # (or null)",
  "counterparty_name": "supplier name, vendor name, procuring entity, or issuing authority (or null)",
  "document_date": "YYYY-MM-DD or null",
  "due_date": "YYYY-MM-DD (invoice due date, tender closing date, or certificate expiry date) or null",
  "currency": "3-letter ISO code like USD, ZWG, ZAR (default USD)",
  "subtotal": numeric or null,
  "tax_amount": numeric or null,
  "total_amount": numeric or null,
  "summary": "1-2 sentence summary of the document",
  "procurement_category": "goods | services | works | consultancy | ict (for tender_rfp only)",
  "compliance_category": "statutory | tax | company | praz | industry (for compliance_certificate only)",
  "compliance_type_key": "e.g. zimra_tax_clearance, praz_registration, nssa_clearance, cr14, cr6, certificate_of_incorporation (for compliance_certificate only)",
  "line_items": [{"description": "item", "quantity": 1, "unit_cost": 0}]
}

Filename: {$originalFilename}
PROMPT;

        if (trim($workingText) !== '') {
            $prompt .= "\n\nExtracted text snippet:\n".mb_substr($workingText, 0, 16000);
        }

        $decoded = $mistral->chatJson($prompt, null, $imageDataUrls, 30);
        if (! is_array($decoded) || empty($decoded['detected_type'])) {
            return null;
        }

        return [
            'data' => $this->normalizeResult($decoded, $originalFilename),
            'extracted_text' => $workingText,
        ];
    }

    private function classifyWithGemini(string $storagePath, string $originalFilename, ?string $mimeType, string $rawText): ?array
    {
        $apiKey = (string) config('services.gemini.key');
        if ($apiKey === '') {
            return null;
        }

        $prompt = <<<PROMPT
You are a document classification and data extraction engine for Betterlink One ERP (a Zimbabwean enterprise ERP).
Inspect the attached document (image or PDF) and/or extracted text, and return ONLY valid JSON with these keys:
{
  "detected_type": "supplier_invoice | expense_receipt | tender_rfp | compliance_certificate | general",
  "confidence_score": 0 to 100,
  "title": "concise human-readable title",
  "document_number": "invoice #, receipt #, tender ref, or certificate # (or null)",
  "counterparty_name": "supplier name, vendor name, procuring entity, or issuing authority (or null)",
  "document_date": "YYYY-MM-DD or null",
  "due_date": "YYYY-MM-DD (invoice due date, tender closing date, or certificate expiry date) or null",
  "currency": "3-letter ISO code like USD, ZWG, ZAR (default USD)",
  "subtotal": numeric or null,
  "tax_amount": numeric or null,
  "total_amount": numeric or null,
  "summary": "1-2 sentence summary of the document",
  "procurement_category": "goods | services | works | consultancy | ict (for tender_rfp only)",
  "compliance_category": "statutory | tax | company | praz | industry (for compliance_certificate only)",
  "compliance_type_key": "e.g. zimra_tax_clearance, praz_registration, nssa_clearance, cr14, cr6, certificate_of_incorporation (for compliance_certificate only)",
  "line_items": [{"description": "item", "quantity": 1, "unit_cost": 0}]
}

Filename: {$originalFilename}
PROMPT;

        if (trim($rawText) !== '') {
            $prompt .= "\n\nExtracted text snippet:\n".mb_substr($rawText, 0, 12000);
        }

        $parts = [['text' => $prompt]];

        // Attach binary file inline for Gemini multimodal vision/PDF reading (under 10MB)
        $supportedMimes = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
        $resolvedMime = strtolower((string) $mimeType);
        if (in_array($resolvedMime, $supportedMimes, true) && Storage::disk('local')->exists($storagePath)) {
            $size = Storage::disk('local')->size($storagePath);
            if ($size > 0 && $size <= 10 * 1024 * 1024) {
                $parts[] = [
                    'inlineData' => [
                        'mimeType' => $resolvedMime === 'image/jpg' ? 'image/jpeg' : $resolvedMime,
                        'data' => base64_encode(Storage::disk('local')->get($storagePath)),
                    ],
                ];
            }
        }

        $models = array_values(array_unique(array_filter([
            (string) config('services.gemini.model', 'gemini-1.5-flash'),
            'gemini-2.0-flash',
            'gemini-1.5-flash',
        ])));

        foreach ($models as $model) {
            try {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $res = Http::timeout(25)->post($url, [
                    'contents' => [['parts' => $parts]],
                    'generationConfig' => [
                        'temperature' => 0.1,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

                if (! $res->successful()) {
                    continue;
                }

                $text = (string) ($res->json('candidates.0.content.parts.0.text') ?? '');
                $decoded = json_decode(trim($text), true);
                if (! is_array($decoded) || empty($decoded['detected_type'])) {
                    continue;
                }

                return $this->normalizeResult($decoded, $originalFilename);
            } catch (\Throwable $e) {
                Log::warning("DocumentClassifier Gemini ({$model}) failed: ".$e->getMessage());
            }
        }

        return null;
    }

    private function classifyHeuristic(string $originalFilename, string $rawText): array
    {
        $normalizedName = preg_replace('/[_\-.]+/', ' ', $originalFilename);
        $haystack = strtolower($normalizedName."\n".$rawText);
        $cleanName = pathinfo($originalFilename, PATHINFO_FILENAME);
        $cleanTitle = trim(preg_replace('/[_-]+/', ' ', $cleanName)) ?: 'Scanned Document';

        $detectedType = 'general';
        $confidence = 55.0;
        $complianceCategory = 'statutory';
        $complianceTypeKey = 'other_compliance';
        $procurementCategory = 'goods';

        if (preg_match('/\b(tender|rfq|rfp|request for quotation|request for proposal|praz|bidding document|invitation to bid|procuring entity|closing date)\b/i', $haystack)) {
            $detectedType = 'tender_rfp';
            $confidence = 86.0;
            if (preg_match('/\b(software|ict|koha|server|network|system|laptop|computer)\b/i', $haystack)) {
                $procurementCategory = 'ict';
            } elseif (preg_match('/\b(construction|civil|building|road|solar installation|works)\b/i', $haystack)) {
                $procurementCategory = 'works';
            } elseif (preg_match('/\b(consult|audit|advisory|training|services)\b/i', $haystack)) {
                $procurementCategory = 'services';
            }
        } elseif (preg_match('/\b(tax clearance|itf\s*263|zimra|nssa|certificate of incorporation|cr14|cr6|praz certificate|praz registration|vendor number|nec clearance)\b/i', $haystack)) {
            $detectedType = 'compliance_certificate';
            $confidence = 88.0;
            if (str_contains($haystack, 'tax clearance') || str_contains($haystack, 'itf') || str_contains($haystack, 'zimra')) {
                $complianceCategory = 'tax';
                $complianceTypeKey = 'zimra_tax_clearance';
            } elseif (str_contains($haystack, 'praz')) {
                $complianceCategory = 'praz';
                $complianceTypeKey = 'praz_registration';
            } elseif (str_contains($haystack, 'nssa')) {
                $complianceCategory = 'statutory';
                $complianceTypeKey = 'nssa_clearance';
            } elseif (str_contains($haystack, 'cr14') || str_contains($haystack, 'cr6') || str_contains($haystack, 'incorporation')) {
                $complianceCategory = 'company';
                $complianceTypeKey = 'company_registration';
            }
        } elseif (preg_match('/\b(tax invoice|supplier invoice|invoice\s*(no|number|#)|bill to|amount due|vat\s*no|balance due|inv[-\s]?\d+)\b/i', $haystack)) {
            $detectedType = 'supplier_invoice';
            $confidence = 84.0;
        } elseif (preg_match('/\b(receipt|cash sale|till slip|fuel|petrol|diesel|parking|toll|petty cash|paid\s+in\s+cash|pos receipt)\b/i', $haystack)) {
            $detectedType = 'expense_receipt';
            $confidence = 80.0;
        }

        // Extract reference number
        $docNumber = null;
        if (preg_match('/\b(?:INV|BILL|REF|RFQ|RFP|TENDER|CERT|ITF)[-\/\s#]*([A-Z0-9\-\/]{3,30})/i', $rawText.' '.$originalFilename, $m)) {
            $docNumber = strtoupper(trim($m[0]));
        }

        // Extract total amount
        $totalAmount = null;
        if (preg_match('/(?:total|amount\s+due|grand\s+total|balance\s+due|usd|zwg|\$)[:\s]*([0-9]{1,3}(?:,[0-9]{3})*(?:\.[0-9]{2})|[0-9]+(?:\.[0-9]{2}))/i', $rawText, $m)) {
            $totalAmount = (float) str_replace(',', '', $m[1]);
        }

        // Extract ISO date
        $docDate = null;
        if (preg_match('/\b(20\d{2}-\d{2}-\d{2})\b/', $rawText, $m)) {
            $docDate = $m[1];
        }

        $currency = 'USD';
        if (preg_match('/\b(ZWG|ZiG)\b/i', $rawText)) {
            $currency = 'ZWG';
        } elseif (preg_match('/\bZAR\b/', $rawText)) {
            $currency = 'ZAR';
        }

        return $this->normalizeResult([
            'detected_type' => $detectedType,
            'confidence_score' => $confidence,
            'title' => ucfirst($cleanTitle),
            'document_number' => $docNumber,
            'counterparty_name' => null,
            'document_date' => $docDate,
            'due_date' => null,
            'currency' => $currency,
            'subtotal' => $totalAmount,
            'tax_amount' => 0,
            'total_amount' => $totalAmount,
            'summary' => 'Classified automatically from document content and filename. Review and confirm fields before posting.',
            'procurement_category' => $procurementCategory,
            'compliance_category' => $complianceCategory,
            'compliance_type_key' => $complianceTypeKey,
            'line_items' => $totalAmount ? [['description' => ucfirst($cleanTitle), 'quantity' => 1, 'unit_cost' => $totalAmount]] : [],
        ], $originalFilename);
    }

    private function normalizeResult(array $data, string $originalFilename): array
    {
        $allowed = ['supplier_invoice', 'expense_receipt', 'tender_rfp', 'compliance_certificate', 'general'];
        $type = in_array($data['detected_type'] ?? '', $allowed, true) ? $data['detected_type'] : 'general';
        $targetModule = config("documents.types.{$type}.target_module", 'documents');

        $cleanDate = function ($val): ?string {
            if (! is_string($val) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($val))) {
                return null;
            }

            return trim($val);
        };

        $cleanNumber = function ($val): ?float {
            if ($val === null || $val === '') {
                return null;
            }
            $n = is_numeric($val) ? (float) $val : (float) preg_replace('/[^0-9.-]/', '', (string) $val);

            return $n >= 0 ? round($n, 4) : null;
        };

        $currency = strtoupper(substr((string) ($data['currency'] ?? 'USD'), 0, 3));
        if (strlen($currency) !== 3) {
            $currency = 'USD';
        }

        return [
            'detected_type' => $type,
            'target_module' => $targetModule,
            'confidence_score' => min(100, max(0, (float) ($data['confidence_score'] ?? 60))),
            'title' => mb_substr(trim((string) ($data['title'] ?? '')) ?: pathinfo($originalFilename, PATHINFO_FILENAME), 0, 255),
            'document_number' => ! empty($data['document_number']) ? mb_substr(trim((string) $data['document_number']), 0, 120) : null,
            'counterparty_name' => ! empty($data['counterparty_name']) ? mb_substr(trim((string) $data['counterparty_name']), 0, 180) : null,
            'document_date' => $cleanDate($data['document_date'] ?? null),
            'due_date' => $cleanDate($data['due_date'] ?? null),
            'currency' => $currency,
            'subtotal' => $cleanNumber($data['subtotal'] ?? null),
            'tax_amount' => $cleanNumber($data['tax_amount'] ?? null),
            'total_amount' => $cleanNumber($data['total_amount'] ?? null),
            'extracted_data' => [
                'summary' => (string) ($data['summary'] ?? ''),
                'procurement_category' => (string) ($data['procurement_category'] ?? 'goods'),
                'compliance_category' => (string) ($data['compliance_category'] ?? 'statutory'),
                'compliance_type_key' => (string) ($data['compliance_type_key'] ?? 'other_compliance'),
                'line_items' => is_array($data['line_items'] ?? null) ? array_slice($data['line_items'], 0, 50) : [],
            ],
        ];
    }
}
