<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\DocumentSignature;
use App\Models\TradeDocument;
use App\Services\Suite\SignatureService;
use App\Services\TenantContext;
use Illuminate\Http\Request;

class SignatureController
{
    public function data(Request $request, SignatureService $service)
    {
        return response()->json(['data' => $service->list($request->user())]);
    }

    public function store(Request $request, SignatureService $service)
    {
        $sig = $service->createRequest($request->user(), $request->all());

        return response()->json([
            'message' => 'Signature request created.',
            'signature' => [
                ...$sig->toArray(),
                'signing_url' => route('portal.sign.show', ['token' => $sig->token]),
            ],
            'data' => $service->list($request->user()),
        ]);
    }

    public function publicShow(string $token)
    {
        $sig = DocumentSignature::withoutGlobalScopes()->where('token', $token)->firstOrFail();
        app(TenantContext::class)->id = $sig->tenant_id;
        $company = Company::withoutGlobalScopes()->where('tenant_id', $sig->tenant_id)->firstOrFail();
        $doc = $sig->document_id ? TradeDocument::withoutGlobalScopes()->find($sig->document_id) : null;

        return view('signatures.sign', [
            'signature' => $sig,
            'company' => $company,
            'document' => $doc,
        ]);
    }

    public function publicSubmit(Request $request, string $token, SignatureService $service)
    {
        $sig = $service->submitPublicSignature($token, $request->all(), $request->ip(), $request->userAgent());

        return back()->with('signed_status', $sig->status === 'signed'
            ? 'Thank you! Your electronic signature has been recorded.'
            : 'This signature request has been marked as declined.');
    }
}
