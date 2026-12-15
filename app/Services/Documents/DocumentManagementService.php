<?php

namespace App\Services\Documents;

use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\ManagedDocument;
use App\Models\Supplier;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\AccountingAccess;
use App\Services\AccountingCashbook;
use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\Compliance\ComplianceService;
use App\Services\InventoryAccess;
use App\Services\PosMath;
use App\Services\Tender\TenderService;
use App\Services\TradePurchasing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DocumentManagementService
{
    public function list(User $user, array $filters = []): array
    {
        abort_unless($user->canDo('documents.view'), 403);

        $query = ManagedDocument::with(['uploader:id,name', 'processor:id,name'])->latest('id');

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['detected_type']) && $filters['detected_type'] !== 'all') {
            $query->where('detected_type', $filters['detected_type']);
        }
        if (! empty($filters['search'])) {
            $q = '%'.strtolower(trim((string) $filters['search'])).'%';
            $query->where(function ($sub) use ($q) {
                $sub->whereRaw('LOWER(title) LIKE ?', [$q])
                    ->orWhereRaw('LOWER(original_filename) LIKE ?', [$q])
                    ->orWhereRaw('LOWER(COALESCE(document_number, \'\')) LIKE ?', [$q])
                    ->orWhereRaw('LOWER(COALESCE(counterparty_name, \'\')) LIKE ?', [$q]);
            });
        }

        $documents = $query->limit(200)->get();

        $allCounts = ManagedDocument::selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $enabledModules = TenantModule::where('enabled', true)->pluck('key')->all();

        $warehouses = InventoryAccess::warehouses($user)->get(['id', 'branch_id', 'name']);
        $branches = Branch::whereIn('id', $warehouses->pluck('branch_id')->unique())->get(['id', 'name']);

        $suppliers = in_array('purchasing', $enabledModules, true)
            ? Supplier::where('active', true)->orderBy('name')->get(['id', 'code', 'name', 'terms_days'])
            : collect();

        $cashAccounts = in_array('accounting', $enabledModules, true)
            ? ChartAccount::where('active', true)->where('is_cash', true)->orderBy('code')->get(['id', 'code', 'name'])
            : collect();

        $expenseAccounts = in_array('accounting', $enabledModules, true)
            ? ChartAccount::where('active', true)->where('is_cash', false)->orderBy('code')->get(['id', 'code', 'name', 'type', 'report_group'])
            : collect();

        $mobileUploadUrl = URL::temporarySignedRoute('portal.documents.mobile-capture', now()->addHours(4), [
            'tenant' => $user->tenant_id,
            'user' => $user->id,
        ]);

        return [
            'documents' => $documents,
            'stats' => [
                'pending_review' => (int) ($allCounts['pending_review'] ?? 0),
                'processed' => (int) ($allCounts['processed'] ?? 0),
                'archived' => (int) ($allCounts['archived'] ?? 0),
                'rejected' => (int) ($allCounts['rejected'] ?? 0),
                'total' => (int) $allCounts->sum(),
            ],
            'types' => config('documents.types'),
            'enabled_modules' => $enabledModules,
            'lookups' => [
                'suppliers' => $suppliers,
                'warehouses' => $warehouses,
                'branches' => $branches,
                'cash_accounts' => $cashAccounts,
                'expense_accounts' => $expenseAccounts,
                'today' => AccountingLedger::today(),
            ],
            'mobile_upload_url' => $mobileUploadUrl,
        ];
    }

    public function ingest(User $user, UploadedFile $file, string $source = 'upload'): ManagedDocument
    {
        abort_unless($user->canDo('documents.upload'), 403);

        $originalName = $file->getClientOriginalName() ?: ('scan-'.now()->format('Ymd-His').'.'.$file->extension());
        $mimeType = $file->getMimeType() ?: $file->getClientMimeType();
        $size = (int) $file->getSize();
        $bytes = $file->get();
        $disk = config('filesystems.default', 'local');
        $storagePath = $file->store('managed-documents/'.$user->tenant_id, $disk);

        // Keep local compatibility copy for classifier/extractor
        if ($disk !== 'local') {
            try {
                Storage::disk('local')->put($storagePath, $bytes);
            } catch (\Throwable) {
                // ignore
            }
        }

        $classified = app(DocumentClassifierService::class)->classify($storagePath, $originalName, $mimeType);

        $doc = ManagedDocument::create([
            'uploaded_by' => $user->id,
            'source' => in_array($source, ['upload', 'camera', 'mobile_qr'], true) ? $source : 'upload',
            'original_filename' => mb_substr($originalName, 0, 255),
            'storage_path' => $storagePath,
            'mime_type' => $mimeType,
            'file_size_bytes' => $size,
            'file_contents' => $size <= 15 * 1024 * 1024 ? base64_encode($bytes) : null,
            'detected_type' => $classified['detected_type'],
            'confidence_score' => $classified['confidence_score'],
            'title' => $classified['title'],
            'document_number' => $classified['document_number'],
            'counterparty_name' => $classified['counterparty_name'],
            'document_date' => $classified['document_date'],
            'due_date' => $classified['due_date'],
            'currency' => $classified['currency'],
            'subtotal' => $classified['subtotal'],
            'tax_amount' => $classified['tax_amount'],
            'total_amount' => $classified['total_amount'],
            'extracted_data' => [
                ...($classified['extracted_data'] ?? []),
                'classifier' => $classified['classifier'] ?? 'heuristic',
            ],
            'extracted_text' => $classified['extracted_text'] ?? null,
            'status' => 'pending_review',
            'target_module' => $classified['target_module'],
        ]);

        Audit::record('documents.ingested', (string) $doc->id, [
            'filename' => $doc->original_filename,
            'source' => $doc->source,
            'detected_type' => $doc->detected_type,
            'confidence' => $doc->confidence_score,
        ]);

        return $doc->fresh(['uploader:id,name', 'processor:id,name']);
    }

    public function updateMetadata(User $user, int $id, array $input): ManagedDocument
    {
        abort_unless($user->canDo('documents.process') || $user->canDo('documents.upload'), 403);

        $doc = ManagedDocument::findOrFail($id);
        if ($doc->status === 'processed') {
            throw ValidationException::withMessages(['document' => 'Processed documents cannot be modified.']);
        }

        $validated = Validator::make($input, [
            'detected_type' => 'sometimes|in:supplier_invoice,expense_receipt,tender_rfp,compliance_certificate,general',
            'title' => 'sometimes|required|string|max:255',
            'document_number' => 'nullable|string|max:120',
            'counterparty_name' => 'nullable|string|max:180',
            'document_date' => 'nullable|date_format:Y-m-d',
            'due_date' => 'nullable|date_format:Y-m-d',
            'currency' => 'nullable|string|size:3',
            'total_amount' => 'nullable|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'processing_notes' => 'nullable|string|max:2000',
        ])->validate();

        if (isset($validated['detected_type'])) {
            $validated['target_module'] = config("documents.types.{$validated['detected_type']}.target_module", 'documents');
        }

        $doc->fill($validated)->save();

        return $doc->fresh(['uploader:id,name', 'processor:id,name']);
    }

    public function process(User $user, int $id, array $input): array
    {
        abort_unless($user->canDo('documents.process'), 403);

        $doc = ManagedDocument::findOrFail($id);
        if ($doc->status === 'processed') {
            throw ValidationException::withMessages(['document' => 'This document has already been processed into '.$doc->target_module.'.']);
        }

        $type = (string) ($input['detected_type'] ?? $doc->detected_type);
        $allowed = ['supplier_invoice', 'expense_receipt', 'tender_rfp', 'compliance_certificate', 'general'];
        if (! in_array($type, $allowed, true)) {
            throw ValidationException::withMessages(['detected_type' => 'Invalid document type selected.']);
        }

        $doc->detected_type = $type;
        $doc->target_module = config("documents.types.{$type}.target_module", 'documents');

        $linked = match ($type) {
            'supplier_invoice' => $this->routeToSupplierBill($user, $doc, $input),
            'expense_receipt' => $this->routeToCashbookExpense($user, $doc, $input),
            'tender_rfp' => $this->routeToTender($user, $doc, $input),
            'compliance_certificate' => $this->routeToCompliance($user, $doc, $input),
            'general' => $this->archiveDocument($user, $doc, $input),
        };

        $doc->fill([
            'status' => $type === 'general' ? 'archived' : 'processed',
            'title' => trim((string) ($input['title'] ?? $doc->title)) ?: $doc->title,
            'document_number' => $input['document_number'] ?? $doc->document_number,
            'counterparty_name' => $input['counterparty_name'] ?? $doc->counterparty_name,
            'document_date' => ! empty($input['document_date']) ? $input['document_date'] : $doc->document_date,
            'due_date' => ! empty($input['due_date']) ? $input['due_date'] : $doc->due_date,
            'total_amount' => isset($input['total_amount']) && $input['total_amount'] !== '' ? $input['total_amount'] : $doc->total_amount,
            'linked_type' => $linked['linked_type'],
            'linked_id' => $linked['linked_id'],
            'linked_reference' => $linked['linked_reference'],
            'processing_notes' => $input['processing_notes'] ?? $doc->processing_notes,
            'processed_by' => $user->id,
            'processed_at' => now(),
        ])->save();

        Audit::record('documents.processed', (string) $doc->id, [
            'detected_type' => $type,
            'target_module' => $doc->target_module,
            'linked_type' => $linked['linked_type'],
            'linked_id' => $linked['linked_id'],
            'linked_reference' => $linked['linked_reference'],
        ]);

        return [
            'document' => $doc->fresh(['uploader:id,name', 'processor:id,name']),
            'message' => $linked['message'],
        ];
    }

    public function reject(User $user, int $id, ?string $reason = null): ManagedDocument
    {
        abort_unless($user->canDo('documents.process'), 403);

        $doc = ManagedDocument::findOrFail($id);
        if ($doc->status === 'processed') {
            throw ValidationException::withMessages(['document' => 'Processed documents cannot be rejected.']);
        }

        $doc->update([
            'status' => 'rejected',
            'processing_notes' => $reason ? trim($reason) : $doc->processing_notes,
            'processed_by' => $user->id,
            'processed_at' => now(),
        ]);

        Audit::record('documents.rejected', (string) $doc->id, ['reason' => $reason]);

        return $doc->fresh(['uploader:id,name', 'processor:id,name']);
    }

    public function delete(User $user, int $id): void
    {
        abort_unless($user->canDo('documents.process'), 403);

        $doc = ManagedDocument::findOrFail($id);
        if ($doc->status === 'processed') {
            throw ValidationException::withMessages(['document' => 'Processed documents are permanently linked to accounting/module records and cannot be deleted.']);
        }

        if ($doc->storage_path && Storage::disk('local')->exists($doc->storage_path)) {
            Storage::disk('local')->delete($doc->storage_path);
        }

        Audit::record('documents.deleted', (string) $doc->id, ['filename' => $doc->original_filename]);
        $doc->delete();
    }

    private function assertModuleEnabled(string $key, string $label): void
    {
        if (! TenantModule::where('key', $key)->where('enabled', true)->exists()) {
            throw ValidationException::withMessages([
                'module' => "The {$label} module is currently disabled. Enable it in Modules first, or archive this document in the Vault.",
            ]);
        }
    }

    private function routeToSupplierBill(User $user, ManagedDocument $doc, array $input): array
    {
        $this->assertModuleEnabled('purchasing', 'Purchasing');

        $d = Validator::make($input, [
            'supplier_id' => 'required|integer',
            'warehouse_id' => 'required|integer',
            'expense_account_id' => 'required|integer',
            'document_date' => 'required|date_format:Y-m-d',
            'due_date' => 'required|date_format:Y-m-d|after_or_equal:document_date',
            'document_number' => 'required|string|max:100',
            'total_amount' => 'required|numeric|gt:0',
            'tax_rate' => 'nullable|numeric|between:0,100',
            'title' => 'nullable|string|max:255',
        ])->validate();

        $bill = app(TradePurchasing::class)->directBill($user, [
            'request_id' => (string) Str::uuid(),
            'warehouse_id' => (int) $d['warehouse_id'],
            'supplier_id' => (int) $d['supplier_id'],
            'date' => $d['document_date'],
            'due_on' => $d['due_date'],
            'reference' => trim($d['document_number']),
            'tax_rate' => (string) ($d['tax_rate'] ?? '0'),
            'items' => [[
                'account_id' => (int) $d['expense_account_id'],
                'description' => trim((string) ($d['title'] ?? $doc->title)) ?: 'Scanned Supplier Invoice',
                'quantity' => '1',
                'unit_cost' => PosMath::money((string) $d['total_amount']),
            ]],
        ]);

        return [
            'linked_type' => 'trade_document',
            'linked_id' => $bill->id,
            'linked_reference' => $bill->number,
            'message' => "Posted to Purchasing as Supplier Bill {$bill->number}.",
        ];
    }

    private function routeToCashbookExpense(User $user, ManagedDocument $doc, array $input): array
    {
        $this->assertModuleEnabled('accounting', 'Accounting & Finance');

        $d = Validator::make($input, [
            'branch_id' => 'required|integer',
            'cash_account_id' => 'required|integer',
            'expense_account_id' => 'required|integer|different:cash_account_id',
            'document_date' => 'required|date_format:Y-m-d',
            'total_amount' => 'required|numeric|gt:0',
            'document_number' => 'nullable|string|max:120',
            'title' => 'nullable|string|max:255',
            'tax_rate' => 'nullable|numeric|between:0,100',
        ])->validate();

        $batch = app(AccountingCashbook::class)->post($user, [
            'request_id' => (string) Str::uuid(),
            'book' => AccountingAccess::book(),
            'branch_id' => (int) $d['branch_id'],
            'date' => $d['document_date'],
            'kind' => 'payment',
            'cash_account_id' => (int) $d['cash_account_id'],
            'offset_account_id' => (int) $d['expense_account_id'],
            'amount' => PosMath::money((string) $d['total_amount']),
            'reference' => trim((string) ($d['document_number'] ?: ('SCAN-'.$doc->id))),
            'description' => trim((string) ($d['title'] ?? $doc->title)) ?: 'Scanned Expense Receipt',
            'cashflow' => 'operating',
            'tax_rate' => $d['tax_rate'] ?? '0',
        ]);

        return [
            'linked_type' => 'journal_batch',
            'linked_id' => $batch->id,
            'linked_reference' => $batch->number,
            'message' => "Posted to Accounting Cashbook as Journal {$batch->number}.",
        ];
    }

    private function routeToTender(User $user, ManagedDocument $doc, array $input): array
    {
        $this->assertModuleEnabled('tenders', 'Tender Management');

        $d = Validator::make($input, [
            'document_number' => 'required|string|max:120',
            'title' => 'required|string|max:255',
            'counterparty_name' => 'required|string|max:180',
            'due_date' => 'required|date',
            'procurement_category' => 'nullable|string|max:80',
            'currency' => 'nullable|string|size:3',
            'total_amount' => 'nullable|numeric|min:0',
            'processing_notes' => 'nullable|string|max:5000',
        ])->validate();

        $uploadedCopy = $this->createUploadedFileFromStored($doc);

        $tender = app(TenderService::class)->store($user, [
            'reference_number' => trim($d['document_number']),
            'title' => trim($d['title']),
            'procuring_entity' => trim($d['counterparty_name']),
            'procurement_category' => $d['procurement_category'] ?? ($doc->extracted_data['procurement_category'] ?? 'goods'),
            'currency' => strtoupper($d['currency'] ?? $doc->currency ?? 'USD'),
            'estimated_value' => $d['total_amount'] ?? $doc->total_amount,
            'closing_at' => $d['due_date'],
            'status' => 'evaluating_go_no_go',
            'notes' => $d['processing_notes'] ?? ($doc->extracted_data['summary'] ?? 'Ingested from Document Management.'),
        ], $uploadedCopy ? [$uploadedCopy] : []);

        return [
            'linked_type' => 'tender',
            'linked_id' => $tender->id,
            'linked_reference' => $tender->reference_number,
            'message' => "Created Tender {$tender->reference_number} in Tender Management with RFP attached.",
        ];
    }

    private function routeToCompliance(User $user, ManagedDocument $doc, array $input): array
    {
        $this->assertModuleEnabled('compliance', 'Compliance Documents');

        $d = Validator::make($input, [
            'title' => 'required|string|max:160',
            'compliance_category' => 'required|string|max:60',
            'compliance_type_key' => 'required|string|max:80',
            'counterparty_name' => 'nullable|string|max:160',
            'document_number' => 'nullable|string|max:120',
            'document_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'processing_notes' => 'nullable|string|max:2000',
        ])->validate();

        $uploadedCopy = $this->createUploadedFileFromStored($doc);

        $compDoc = app(ComplianceService::class)->store($user, [
            'category' => $d['compliance_category'],
            'type_key' => $d['compliance_type_key'],
            'title' => trim($d['title']),
            'issuing_authority' => $d['counterparty_name'] ?? null,
            'reference_number' => $d['document_number'] ?? null,
            'issue_date' => $d['document_date'] ?? null,
            'expiry_date' => $d['due_date'] ?? null,
            'notes' => $d['processing_notes'] ?? 'Ingested from Document Management.',
        ], $uploadedCopy);

        return [
            'linked_type' => 'compliance_document',
            'linked_id' => $compDoc->id,
            'linked_reference' => $compDoc->reference_number ?: $compDoc->title,
            'message' => "Registered in Compliance Documents ({$compDoc->title}).",
        ];
    }

    private function archiveDocument(User $user, ManagedDocument $doc, array $input): array
    {
        return [
            'linked_type' => 'vault',
            'linked_id' => $doc->id,
            'linked_reference' => $doc->document_number ?: ('DOC-'.$doc->id),
            'message' => 'Document archived in the searchable Document Vault.',
        ];
    }

    private function createUploadedFileFromStored(ManagedDocument $doc): ?UploadedFile
    {
        $bytes = null;
        $disk = config('filesystems.default', 'local');

        if ($doc->storage_path && Storage::disk($disk)->exists($doc->storage_path)) {
            $bytes = Storage::disk($disk)->get($doc->storage_path);
        } elseif ($doc->storage_path && Storage::disk('local')->exists($doc->storage_path)) {
            $bytes = Storage::disk('local')->get($doc->storage_path);
        } elseif (! empty($doc->file_contents)) {
            $bytes = base64_decode($doc->file_contents, true) ?: null;
        }

        if ($bytes === null) {
            return null;
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'betterlink_one_doc_');
        if (! $tmpPath) {
            return null;
        }

        file_put_contents($tmpPath, $bytes);

        return new UploadedFile(
            $tmpPath,
            $doc->original_filename,
            $doc->mime_type ?: 'application/octet-stream',
            null,
            true
        );
    }
}
