<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class MistralClient
{
    public function isConfigured(): bool
    {
        return trim((string) config('services.mistral.key', '')) !== '';
    }

    public function shouldUseAsPrimary(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $provider = strtolower((string) config('services.ai.provider', 'auto'));

        return in_array($provider, ['auto', 'mistral'], true);
    }

    private function httpClient(string $apiKey, int $timeout): \Illuminate\Http\Client\PendingRequest
    {
        $client = Http::withToken($apiKey)
            ->acceptJson()
            ->connectTimeout(min(4, max(2, $timeout)))
            ->timeout($timeout);

        $caBundle = $this->resolveCaBundle();
        if ($caBundle !== null) {
            $client = $client->withOptions(['verify' => $caBundle]);
        }

        return $client;
    }

    private function resolveCaBundle(): ?string
    {
        $configured = trim((string) config('services.mistral.ca_bundle', ''));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }

        if (trim((string) ini_get('curl.cainfo')) !== '' || trim((string) ini_get('openssl.cafile')) !== '') {
            return null;
        }

        foreach ([
            'C:\\Program Files\\Git\\mingw64\\etc\\ssl\\certs\\ca-bundle.crt',
            'C:\\Program Files\\Git\\usr\\ssl\\certs\\ca-bundle.crt',
            'C:\\php84\\extras\\ssl\\cacert.pem',
        ] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Send a prompt (and optional base64 data-URL images) to Mistral Chat Completions
     * and return the decoded JSON array, or null if all candidate models fail.
     *
     * @param  array<int, string>  $imageDataUrls
     */
    public function chatJson(
        string $prompt,
        ?string $systemPrompt = null,
        array $imageDataUrls = [],
        int $timeout = 60
    ): ?array {
        $apiKey = trim((string) config('services.mistral.key', ''));
        if ($apiKey === '') {
            return null;
        }

        $baseUrl = rtrim((string) config('services.mistral.base_url', 'https://api.mistral.ai/v1'), '/');
        $hasImages = ! empty($imageDataUrls);

        $models = $hasImages
            ? array_values(array_unique(array_filter([
                (string) config('services.mistral.vision_model', 'pixtral-large-latest'),
                'pixtral-large-latest',
                'pixtral-12b-2409',
            ])))
            : array_values(array_unique(array_filter([
                (string) config('services.mistral.model', 'mistral-large-latest'),
                'mistral-large-latest',
                'mistral-small-latest',
            ])));

        $messages = [];
        if ($systemPrompt !== null && trim($systemPrompt) !== '') {
            $messages[] = ['role' => 'system', 'content' => $systemPrompt];
        }

        if ($hasImages) {
            $content = [['type' => 'text', 'text' => $prompt]];
            foreach ($imageDataUrls as $dataUrl) {
                $content[] = [
                    'type' => 'image_url',
                    'image_url' => $dataUrl,
                ];
            }
            $messages[] = ['role' => 'user', 'content' => $content];
        } else {
            $messages[] = ['role' => 'user', 'content' => $prompt];
        }

        $effectiveBudget = app()->runningInConsole() ? $timeout : min($timeout, 12);
        $deadline = microtime(true) + $effectiveBudget;

        foreach ($models as $idx => $model) {
            $remaining = (int) floor($deadline - microtime(true));
            if ($remaining < 3) {
                break;
            }
            $attemptTimeout = ($idx === 0 && count($models) > 1)
                ? min(7, $remaining)
                : $remaining;

            try {
                $response = $this->httpClient($apiKey, $attemptTimeout)
                    ->post("{$baseUrl}/chat/completions", [
                        'model' => $model,
                        'messages' => $messages,
                        'temperature' => 0.1,
                        'response_format' => ['type' => 'json_object'],
                    ]);

                if (! $response->successful()) {
                    Log::warning("Mistral chat ({$model}) returned HTTP {$response->status()}: ".mb_substr($response->body(), 0, 500));
                    continue;
                }

                $raw = trim((string) ($response->json('choices.0.message.content') ?? ''));
                if ($raw === '') {
                    continue;
                }

                if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/', $raw, $m)) {
                    $raw = trim($m[1]);
                }

                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            } catch (\Throwable $e) {
                Log::warning("Mistral chat ({$model}) failed: ".$e->getMessage());
            }
        }

        return null;
    }

    /**
     * Extract text/markdown from a PDF (including scanned PDFs) using Mistral OCR.
     */
    public function extractDocumentOcr(string $base64Data, string $mimeType = 'application/pdf', int $timeout = 60): ?string
    {
        $apiKey = trim((string) config('services.mistral.key', ''));
        if ($apiKey === '') {
            return null;
        }

        $baseUrl = rtrim((string) config('services.mistral.base_url', 'https://api.mistral.ai/v1'), '/');
        $model = (string) config('services.mistral.ocr_model', 'mistral-ocr-latest');
        $isImage = str_starts_with(strtolower($mimeType), 'image/');

        $document = $isImage
            ? [
                'type' => 'image_url',
                'image_url' => "data:{$mimeType};base64,{$base64Data}",
            ]
            : [
                'type' => 'document_url',
                'document_url' => "data:{$mimeType};base64,{$base64Data}",
            ];

        $ocrTimeout = app()->runningInConsole() ? $timeout : min($timeout, 8);
        try {
            $response = $this->httpClient($apiKey, $ocrTimeout)
                ->post("{$baseUrl}/ocr", [
                    'model' => $model,
                    'document' => $document,
                ]);

            if (! $response->successful()) {
                Log::warning("Mistral OCR ({$model}) returned HTTP {$response->status()}: ".mb_substr($response->body(), 0, 500));

                return null;
            }

            $pages = $response->json('pages');
            if (! is_array($pages) || empty($pages)) {
                return null;
            }

            $chunks = [];
            foreach ($pages as $idx => $page) {
                $md = trim((string) ($page['markdown'] ?? ''));
                if ($md !== '') {
                    $pageNum = isset($page['index']) ? ((int) $page['index'] + 1) : ($idx + 1);
                    $chunks[] = "--- Page {$pageNum} ---\n{$md}";
                }
            }

            return empty($chunks) ? null : implode("\n\n", $chunks);
        } catch (\Throwable $e) {
            Log::warning('Mistral OCR failed: '.$e->getMessage());

            return null;
        }
    }
}
