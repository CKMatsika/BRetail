<?php

namespace App\Services\Suite;

use App\Models\DocumentSignature;
use App\Models\TradeDocument;
use App\Models\User;
use App\Services\Audit;
use App\Services\TenantContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class SignatureService
{
    public function list(User $user): array
    {
        abort_unless($user->canDo('signatures.view'), 403);

        $requests = DocumentSignature::with(['document:id,number,kind,party_name,total', 'creator:id,name'])
            ->latest('id')
            ->get()
            ->map(fn (DocumentSignature $s) => [
                ...$s->toArray(),
                'signing_url' => route('portal.sign.show', ['token' => $s->token]),
            ]);

        return [
            'signatures' => $requests,
            'stats' => [
                'pending' => $requests->where('status', 'pending')->count(),
                'signed' => $requests->where('status', 'signed')->count(),
                'declined' => $requests->where('status', 'declined')->count(),
                'total' => $requests->count(),
            ],
            'lookups' => [
                'documents' => TradeDocument::current()
                    ->whereIn('kind', ['quote', 'invoice'])
                    ->latest('id')
                    ->limit(80)
                    ->get(['id', 'number', 'kind', 'party_name', 'total']),
            ],
        ];
    }

    public function createRequest(User $user, array $input): DocumentSignature
    {
        abort_unless($user->canDo('signatures.manage'), 403);

        $d = Validator::make($input, [
            'document_id' => 'nullable|integer',
            'title' => 'required|string|max:200',
            'signer_name' => 'required|string|max:160',
            'signer_email' => 'nullable|email|max:180',
            'signer_title' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1500',
        ])->validate();

        if (! empty($d['document_id'])) {
            TradeDocument::findOrFail((int) $d['document_id']);
        }

        $sig = DocumentSignature::create([
            'document_id' => $d['document_id'] ?? null,
            'title' => trim($d['title']),
            'signer_name' => trim($d['signer_name']),
            'signer_email' => $d['signer_email'] ?? null,
            'signer_title' => $d['signer_title'] ?? null,
            'status' => 'pending',
            'token' => Str::random(48),
            'notes' => $d['notes'] ?? null,
            'created_by' => $user->id,
        ]);

        Audit::record('signatures.requested', (string) $sig->id, ['signer' => $sig->signer_name]);

        return $sig;
    }

    public function submitPublicSignature(string $token, array $input, ?string $ip, ?string $userAgent): DocumentSignature
    {
        $sig = DocumentSignature::withoutGlobalScopes()->where('token', $token)->firstOrFail();
        app(TenantContext::class)->id = $sig->tenant_id;

        if ($sig->status !== 'pending') {
            return $sig;
        }

        $d = Validator::make($input, [
            'action' => 'required|in:sign,decline',
            'signer_name' => 'required_if:action,sign|string|max:160',
            'signer_title' => 'nullable|string|max:120',
            'signature_type' => 'required_if:action,sign|in:typed,drawn',
            'signature_data' => 'required_if:action,sign|string|max:200000',
            'notes' => 'nullable|string|max:1000',
        ])->validate();

        if ($d['action'] === 'decline') {
            $sig->update([
                'status' => 'declined',
                'notes' => $d['notes'] ?? $sig->notes,
                'signer_ip' => $ip,
                'signer_user_agent' => mb_substr((string) $userAgent, 0, 255),
            ]);
        } else {
            $sig->update([
                'status' => 'signed',
                'signer_name' => trim($d['signer_name']),
                'signer_title' => $d['signer_title'] ?? $sig->signer_title,
                'signature_type' => $d['signature_type'],
                'signature_data' => $d['signature_data'],
                'signed_at' => now(),
                'signer_ip' => $ip,
                'signer_user_agent' => mb_substr((string) $userAgent, 0, 255),
            ]);
        }

        return $sig->fresh();
    }
}
