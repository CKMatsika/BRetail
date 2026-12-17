<?php

namespace App\Http\Controllers;

use App\Services\Suite\AuditPracticeService;
use Illuminate\Http\Request;

class ExternalAuditorPortalController
{
    public function __construct(private readonly AuditPracticeService $service) {}

    public function show(Request $r, string $token)
    {
        $payload = $this->service->externalPortalPayload($token);

        if ($r->wantsJson()) {
            return response()->json($payload);
        }

        return view('audit.external-portal', $payload);
    }
}
