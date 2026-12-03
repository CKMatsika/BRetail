<?php

namespace App\Http\Middleware;

use App\Models\FiscalApiKey;
use App\Models\TenantModule;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateFiscalApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $apiKeyHeader = $request->header('X-Api-Key')
            ?: ($request->bearerToken() ?: null);

        if (! $apiKeyHeader) {
            return response()->json([
                'error' => 'Missing API credentials. Provide X-Api-Key header.',
            ], 401);
        }

        $record = FiscalApiKey::withoutGlobalScopes()
            ->where('api_key', $apiKeyHeader)
            ->where('active', true)
            ->first();

        $device = $record
            ? \App\Models\FiscalDevice::withoutGlobalScopes()->find($record->fiscal_device_id)
            : null;

        if (! $record || ! $device) {
            return response()->json([
                'error' => 'Invalid or revoked API key.',
            ], 401);
        }

        $moduleEnabled = TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $record->tenant_id)
            ->where('key', 'fiscalisation')
            ->where('enabled', true)
            ->exists();

        if (! $moduleEnabled) {
            return response()->json([
                'error' => 'Virtual Fiscalisation module is not enabled for this tenant.',
            ], 403);
        }

        // Optional HMAC-SHA256 signature verification or direct X-Api-Secret verification
        $secret = Crypt::decryptString($record->api_secret_encrypted);
        $signatureHeader = $request->header('X-Signature');
        $secretHeader = $request->header('X-Api-Secret');

        if ($signatureHeader) {
            $expected = hash_hmac('sha256', $request->getContent(), $secret);
            if (! hash_equals($expected, $signatureHeader)) {
                return response()->json([
                    'error' => 'Invalid X-Signature HMAC.',
                ], 401);
            }
        } elseif ($secretHeader !== null && ! hash_equals($secret, $secretHeader)) {
            return response()->json([
                'error' => 'Invalid X-Api-Secret.',
            ], 401);
        }

        $record->forceFill(['last_used_at' => now()])->save();

        app(TenantContext::class)->id = $record->tenant_id;
        $request->attributes->set('fiscal_device', $device);
        $request->attributes->set('fiscal_api_key', $record);

        try {
            return $next($request);
        } finally {
            app(TenantContext::class)->id = null;
        }
    }
}
