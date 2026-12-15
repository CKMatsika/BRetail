<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\ManagedDocument;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\Documents\DocumentManagementService;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DocumentManagementController
{
    public function data(Request $request, DocumentManagementService $service)
    {
        return response()->json([
            'data' => $service->list($request->user(), $request->only(['status', 'detected_type', 'search'])),
        ]);
    }

    public function upload(Request $request, DocumentManagementService $service)
    {
        $request->validate([
            'file' => 'required_without:files|file|mimes:pdf,jpg,jpeg,png,webp,doc,docx,txt|max:25600',
            'files' => 'required_without:file|array|min:1|max:20',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png,webp,doc,docx,txt|max:25600',
            'source' => 'nullable|in:upload,camera,mobile_qr',
        ]);

        $source = (string) $request->input('source', 'upload');
        $incoming = $request->file('files') ?? ($request->file('file') ? [$request->file('file')] : []);
        $created = [];

        foreach ($incoming as $file) {
            $created[] = $service->ingest($request->user(), $file, $source);
        }

        return response()->json([
            'message' => count($created) === 1
                ? 'Document scanned and classified automatically.'
                : count($created).' documents scanned and classified automatically.',
            'document' => $created[0] ?? null,
            'documents' => $created,
            'data' => $service->list($request->user()),
        ]);
    }

    private function resolveFileBytes(ManagedDocument $doc): ?string
    {
        $disk = config('filesystems.default', 'local');
        if ($doc->storage_path && Storage::disk($disk)->exists($doc->storage_path)) {
            return Storage::disk($disk)->get($doc->storage_path);
        }
        if ($doc->storage_path && Storage::disk('local')->exists($doc->storage_path)) {
            return Storage::disk('local')->get($doc->storage_path);
        }
        if (! empty($doc->file_contents)) {
            $decoded = base64_decode($doc->file_contents, true);

            return $decoded !== false ? $decoded : null;
        }

        return null;
    }

    public function preview(Request $request, string $id)
    {
        abort_unless($request->user()->canDo('documents.view'), 403);
        $doc = ManagedDocument::findOrFail((int) $id);
        $bytes = $this->resolveFileBytes($doc);
        abort_if($bytes === null, 404, 'Document file is no longer available on disk. Please re-upload it.');

        return response($bytes, 200, [
            'Content-Type' => $doc->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.addslashes($doc->original_filename).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(Request $request, string $id)
    {
        abort_unless($request->user()->canDo('documents.view'), 403);
        $doc = ManagedDocument::findOrFail((int) $id);
        $bytes = $this->resolveFileBytes($doc);
        abort_if($bytes === null, 404, 'Document file is no longer available on disk. Please re-upload it.');

        return response($bytes, 200, [
            'Content-Type' => $doc->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.addslashes($doc->original_filename).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(Request $request, string $id, DocumentManagementService $service)
    {
        $doc = $service->updateMetadata($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => 'Document details updated.',
            'document' => $doc,
            'data' => $service->list($request->user()),
        ]);
    }

    public function process(Request $request, string $id, DocumentManagementService $service)
    {
        $result = $service->process($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => $result['message'],
            'document' => $result['document'],
            'data' => $service->list($request->user()),
        ]);
    }

    public function reject(Request $request, string $id, DocumentManagementService $service)
    {
        $doc = $service->reject($request->user(), (int) $id, $request->input('reason'));

        return response()->json([
            'message' => 'Document marked as rejected.',
            'document' => $doc,
            'data' => $service->list($request->user()),
        ]);
    }

    public function destroy(Request $request, string $id, DocumentManagementService $service)
    {
        $service->delete($request->user(), (int) $id);

        return response()->json([
            'message' => 'Document deleted.',
            'data' => $service->list($request->user()),
        ]);
    }

    public function mobileCaptureForm(Request $request)
    {
        abort_unless($request->hasValidSignature(), 403, 'This mobile scan link has expired. Please generate a new QR code from Betterlink One.');

        $tenantId = (int) $request->query('tenant');
        $userId = (int) $request->query('user');
        app(TenantContext::class)->id = $tenantId;

        $moduleEnabled = TenantModule::where('key', 'documents')->where('enabled', true)->exists();
        abort_unless($moduleEnabled, 403, 'Document Management module is disabled.');

        $company = Company::firstOrFail();
        $user = User::where('tenant_id', $tenantId)->where('active', true)->findOrFail($userId);

        return view('documents.mobile-capture', [
            'company' => $company,
            'user' => $user,
            'postUrl' => $request->fullUrl(),
        ]);
    }

    public function mobileCaptureStore(Request $request, DocumentManagementService $service)
    {
        abort_unless($request->hasValidSignature(), 403, 'This mobile scan link has expired.');

        $tenantId = (int) $request->query('tenant');
        $userId = (int) $request->query('user');
        app(TenantContext::class)->id = $tenantId;

        $moduleEnabled = TenantModule::where('key', 'documents')->where('enabled', true)->exists();
        abort_unless($moduleEnabled, 403, 'Document Management module is disabled.');

        $user = User::where('tenant_id', $tenantId)->where('active', true)->findOrFail($userId);

        $request->validate([
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:25600',
        ]);

        $doc = $service->ingest($user, $request->file('file'), 'mobile_qr');

        return back()->with('captured', [
            'title' => $doc->title,
            'detected_type' => config("documents.types.{$doc->detected_type}.label", $doc->detected_type),
            'confidence' => $doc->confidence_score,
        ]);
    }
}
