<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Division;
use App\Models\DivisionAllocation;
use App\Models\JournalBatch;
use App\Models\TradeAllocation;
use App\Models\TradeDocument;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trigger-proof, audit-safe analytical division allocator.
 *
 * Stores division assignments in `division_allocations` so immutable financial
 * tables (`trade_documents`, `journal_batches`, `pos_sales`, `purchase_orders`)
 * and received payment allocations are NEVER rewritten or invalidated.
 */
final class DivisionAllocationService
{
    public function hasTable(): bool
    {
        return Schema::hasTable('division_allocations');
    }

    /**
     * @return \Illuminate\Support\Collection<int, Division>
     */
    public function divisions(int $tenantId)
    {
        if (! Schema::hasTable('divisions')) {
            return collect();
        }

        return Division::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'active']);
    }

    /**
     * Resolve effective division IDs for a collection/iterable of TradeDocument models/rows.
     * Priority: explicit division_allocations override > warehouse branch division_id > null.
     *
     * @param  iterable<object>  $documents
     * @return array<int, array{division_id: ?int, division_code: ?string, division_label: string}>
     */
    public function resolveForDocuments(int $tenantId, iterable $documents): array
    {
        $docs = is_array($documents) ? $documents : iterator_to_array($documents);
        if (empty($docs)) {
            return [];
        }

        $divisions = $this->divisions($tenantId)->keyBy('id');
        $docIds = array_map(fn ($d) => (int) $d->id, $docs);
        $warehouseIds = array_values(array_unique(array_filter(array_map(fn ($d) => isset($d->warehouse_id) ? (int) $d->warehouse_id : null, $docs))));

        $explicit = $this->hasTable()
            ? DB::table('division_allocations')
                ->where('tenant_id', $tenantId)
                ->where('entity_type', 'trade_document')
                ->whereIn('entity_id', $docIds)
                ->pluck('division_id', 'entity_id')
                ->all()
            : [];

        $branchDivByWarehouse = [];
        if (! empty($warehouseIds) && Schema::hasColumn('branches', 'division_id')) {
            $rows = DB::table('warehouses')
                ->join('branches', function ($j) {
                    $j->on('branches.id', '=', 'warehouses.branch_id')
                        ->on('branches.tenant_id', '=', 'warehouses.tenant_id');
                })
                ->where('warehouses.tenant_id', $tenantId)
                ->whereIn('warehouses.id', $warehouseIds)
                ->pluck('branches.division_id', 'warehouses.id')
                ->all();
            $branchDivByWarehouse = $rows;
        }

        $map = [];
        foreach ($docs as $d) {
            $id = (int) $d->id;
            if (array_key_exists($id, $explicit)) {
                $divId = $explicit[$id] !== null ? (int) $explicit[$id] : null;
            } elseif (isset($d->warehouse_id) && isset($branchDivByWarehouse[(int) $d->warehouse_id])) {
                $divId = $branchDivByWarehouse[(int) $d->warehouse_id] !== null ? (int) $branchDivByWarehouse[(int) $d->warehouse_id] : null;
            } else {
                $divId = null;
            }

            $div = $divId !== null ? $divisions->get($divId) : null;
            $map[$id] = [
                'division_id' => $div?->id,
                'division_code' => $div?->code,
                'division_label' => $div ? $div->code.' · '.$div->name : 'Unallocated',
            ];
        }

        return $map;
    }

    /**
     * Resolve effective division IDs for a collection/iterable of PurchaseOrder models/rows.
     *
     * @param  iterable<object>  $orders
     * @return array<int, array{division_id: ?int, division_code: ?string, division_label: string}>
     */
    public function resolveForOrders(int $tenantId, iterable $orders): array
    {
        $list = is_array($orders) ? $orders : iterator_to_array($orders);
        if (empty($list)) {
            return [];
        }

        $divisions = $this->divisions($tenantId)->keyBy('id');
        $ids = array_map(fn ($o) => (int) $o->id, $list);
        $warehouseIds = array_values(array_unique(array_filter(array_map(fn ($o) => isset($o->warehouse_id) ? (int) $o->warehouse_id : null, $list))));

        $explicit = $this->hasTable()
            ? DB::table('division_allocations')
                ->where('tenant_id', $tenantId)
                ->where('entity_type', 'purchase_order')
                ->whereIn('entity_id', $ids)
                ->pluck('division_id', 'entity_id')
                ->all()
            : [];

        $branchDivByWarehouse = [];
        if (! empty($warehouseIds) && Schema::hasColumn('branches', 'division_id')) {
            $branchDivByWarehouse = DB::table('warehouses')
                ->join('branches', function ($j) {
                    $j->on('branches.id', '=', 'warehouses.branch_id')
                        ->on('branches.tenant_id', '=', 'warehouses.tenant_id');
                })
                ->where('warehouses.tenant_id', $tenantId)
                ->whereIn('warehouses.id', $warehouseIds)
                ->pluck('branches.division_id', 'warehouses.id')
                ->all();
        }

        $map = [];
        foreach ($list as $o) {
            $id = (int) $o->id;
            if (array_key_exists($id, $explicit)) {
                $divId = $explicit[$id] !== null ? (int) $explicit[$id] : null;
            } elseif (isset($o->warehouse_id) && isset($branchDivByWarehouse[(int) $o->warehouse_id])) {
                $divId = $branchDivByWarehouse[(int) $o->warehouse_id] !== null ? (int) $branchDivByWarehouse[(int) $o->warehouse_id] : null;
            } else {
                $divId = null;
            }

            $div = $divId !== null ? $divisions->get($divId) : null;
            $map[$id] = [
                'division_id' => $div?->id,
                'division_code' => $div?->code,
                'division_label' => $div ? $div->code.' · '.$div->name : 'Unallocated',
            ];
        }

        return $map;
    }

    /**
     * Resolve effective division IDs for a collection/iterable of PosSale rows.
     *
     * @param  iterable<object>  $sales
     * @return array<int, array{division_id: ?int, division_code: ?string, division_label: string}>
     */
    public function resolveForPosSales(int $tenantId, iterable $sales): array
    {
        $list = is_array($sales) ? $sales : iterator_to_array($sales);
        if (empty($list)) {
            return [];
        }

        $divisions = $this->divisions($tenantId)->keyBy('id');
        $ids = array_map(fn ($s) => (int) $s->id, $list);
        $warehouseIds = array_values(array_unique(array_filter(array_map(fn ($s) => isset($s->warehouse_id) ? (int) $s->warehouse_id : null, $list))));

        $explicit = $this->hasTable()
            ? DB::table('division_allocations')
                ->where('tenant_id', $tenantId)
                ->where('entity_type', 'pos_sale')
                ->whereIn('entity_id', $ids)
                ->pluck('division_id', 'entity_id')
                ->all()
            : [];

        $branchDivByWarehouse = [];
        if (! empty($warehouseIds) && Schema::hasColumn('branches', 'division_id')) {
            $branchDivByWarehouse = DB::table('warehouses')
                ->join('branches', function ($j) {
                    $j->on('branches.id', '=', 'warehouses.branch_id')
                        ->on('branches.tenant_id', '=', 'warehouses.tenant_id');
                })
                ->where('warehouses.tenant_id', $tenantId)
                ->whereIn('warehouses.id', $warehouseIds)
                ->pluck('branches.division_id', 'warehouses.id')
                ->all();
        }

        $map = [];
        foreach ($list as $s) {
            $id = (int) $s->id;
            if (array_key_exists($id, $explicit)) {
                $divId = $explicit[$id] !== null ? (int) $explicit[$id] : null;
            } elseif (isset($s->warehouse_id) && isset($branchDivByWarehouse[(int) $s->warehouse_id])) {
                $divId = $branchDivByWarehouse[(int) $s->warehouse_id] !== null ? (int) $branchDivByWarehouse[(int) $s->warehouse_id] : null;
            } else {
                $divId = null;
            }

            $div = $divId !== null ? $divisions->get($divId) : null;
            $map[$id] = [
                'division_id' => $div?->id,
                'division_code' => $div?->code,
                'division_label' => $div ? $div->code.' · '.$div->name : 'Unallocated',
            ];
        }

        return $map;
    }

    /**
     * Resolve effective division_id for all posted journal batches of a tenant.
     * Priority:
     *   1. Explicit override on `journal_batch` in `division_allocations`
     *   2. Explicit allocation on source document (`trade_document` / `pos_sale`)
     *   3. Branch's assigned `division_id`
     *   4. null (Unallocated / Corporate HQ)
     *
     * @param  iterable<object>  $batches
     * @return array<int, ?int> Map of journal_batch.id => division_id|null
     */
    public function resolveForJournalBatches(int $tenantId, iterable $batches): array
    {
        $list = is_array($batches) ? $batches : iterator_to_array($batches);
        if (empty($list)) {
            return [];
        }

        $batchIds = array_map(fn ($b) => (int) $b->id, $list);
        $validDivisionIds = $this->divisions($tenantId)->pluck('id')->flip()->all();

        $explicitBatch = $this->hasTable()
            ? DB::table('division_allocations')
                ->where('tenant_id', $tenantId)
                ->where('entity_type', 'journal_batch')
                ->whereIn('entity_id', $batchIds)
                ->pluck('division_id', 'entity_id')
                ->all()
            : [];

        $tradeSourceIds = [];
        $posSourceIds = [];
        foreach ($list as $b) {
            $src = (string) ($b->source_type ?? '');
            $sid = (string) ($b->source_id ?? '');
            if ($sid !== '' && ctype_digit($sid)) {
                if (str_starts_with($src, 'trade_')) {
                    $tradeSourceIds[] = (int) $sid;
                } elseif (in_array($src, ['pos_sale', 'pos_return'], true)) {
                    $posSourceIds[] = (int) $sid;
                }
            }
        }

        $explicitTrade = ($this->hasTable() && ! empty($tradeSourceIds))
            ? DB::table('division_allocations')
                ->where('tenant_id', $tenantId)
                ->where('entity_type', 'trade_document')
                ->whereIn('entity_id', array_values(array_unique($tradeSourceIds)))
                ->pluck('division_id', 'entity_id')
                ->all()
            : [];

        $explicitPos = ($this->hasTable() && ! empty($posSourceIds))
            ? DB::table('division_allocations')
                ->where('tenant_id', $tenantId)
                ->where('entity_type', 'pos_sale')
                ->whereIn('entity_id', array_values(array_unique($posSourceIds)))
                ->pluck('division_id', 'entity_id')
                ->all()
            : [];

        $branchDivs = Schema::hasColumn('branches', 'division_id')
            ? DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->pluck('division_id', 'id')
                ->all()
            : [];

        $result = [];
        foreach ($list as $b) {
            $bid = (int) $b->id;
            $src = (string) ($b->source_type ?? '');
            $sid = (string) ($b->source_id ?? '');
            $divId = null;

            if (array_key_exists($bid, $explicitBatch)) {
                $divId = $explicitBatch[$bid] !== null ? (int) $explicitBatch[$bid] : null;
            } elseif (str_starts_with($src, 'trade_') && ctype_digit($sid) && array_key_exists((int) $sid, $explicitTrade)) {
                $divId = $explicitTrade[(int) $sid] !== null ? (int) $explicitTrade[(int) $sid] : null;
            } elseif ($src === 'pos_sale' && ctype_digit($sid) && array_key_exists((int) $sid, $explicitPos)) {
                $divId = $explicitPos[(int) $sid] !== null ? (int) $explicitPos[(int) $sid] : null;
            } elseif (isset($b->branch_id) && isset($branchDivs[(int) $b->branch_id])) {
                $divId = $branchDivs[(int) $b->branch_id] !== null ? (int) $branchDivs[(int) $b->branch_id] : null;
            }

            $result[$bid] = ($divId !== null && isset($validDivisionIds[$divId])) ? $divId : null;
        }

        return $result;
    }

    /**
     * Reallocate one or more records to a Division (or null for Unallocated / HQ).
     * Never alters posted financial amounts, payment allocations, VAT, stock, or dates.
     * Automatically cascades linked GL `journal_batches`, version history, and (optionally)
     * exclusively-linked payments/receipts/credit returns.
     *
     * @param  array<int, int>  $ids
     * @return array{updated: int, synced_journals: int, cascaded_payments: int, skipped_shared_payments: array<int, string>}
     */
    public function reallocate(
        User $user,
        string $source,
        array $ids,
        ?int $divisionId,
        ?string $reason = null,
        bool $cascadePayments = true,
    ): array {
        $tid = app(TenantContext::class)->requireId();
        if ($divisionId !== null) {
            abort_unless(
                Division::withoutGlobalScopes()->where('tenant_id', $tid)->whereKey($divisionId)->exists(),
                422,
                'Selected division does not exist.',
            );
        }

        $cleanIds = array_values(array_unique(array_map('intval', $ids)));
        if (empty($cleanIds)) {
            return ['updated' => 0, 'synced_journals' => 0, 'cascaded_payments' => 0, 'skipped_shared_payments' => []];
        }

        $entityType = match ($source) {
            'trade_documents', 'trade_document' => 'trade_document',
            'purchase_orders', 'purchase_order' => 'purchase_order',
            'pos_sales', 'pos_sale' => 'pos_sale',
            'journal_batches', 'journal_entries', 'journal_batch' => 'journal_batch',
            default => abort(422, 'Unsupported reallocation source.'),
        };

        $reasonClean = $reason ? mb_substr(trim($reason), 0, 255) : null;
        $updated = 0;
        $syncedJournals = 0;
        $cascadedPayments = 0;
        $skippedShared = [];

        DB::transaction(function () use (
            $tid,
            $user,
            $entityType,
            $cleanIds,
            $divisionId,
            $reasonClean,
            $cascadePayments,
            &$updated,
            &$syncedJournals,
            &$cascadedPayments,
            &$skippedShared,
        ) {
            if ($entityType === 'trade_document') {
                $targetDocs = TradeDocument::withoutGlobalScopes()
                    ->where('tenant_id', $tid)
                    ->whereIn('id', $cleanIds)
                    ->get();

                $allDocIds = [];
                $docIdsForJournalSync = [];

                foreach ($targetDocs as $doc) {
                    $allDocIds[] = (int) $doc->id;
                    $docIdsForJournalSync[] = (int) $doc->id;

                    // Include all earlier versions if this invoice/quote was amended
                    foreach ($doc->versions() as $ver) {
                        $allDocIds[] = (int) $ver->id;
                        $docIdsForJournalSync[] = (int) $ver->id;
                    }

                    // Include any invoice_reversal docs referencing this invoice chain
                    if (in_array($doc->kind, ['invoice', 'opening_receivable', 'bill', 'opening_payable'], true)) {
                        $versionIds = array_map(fn ($v) => (int) $v->id, $doc->versions());
                        $reversals = DB::table('trade_documents')
                            ->where('tenant_id', $tid)
                            ->where('kind', 'invoice_reversal')
                            ->whereIn('parent_id', $versionIds)
                            ->pluck('id')
                            ->map(fn ($x) => (int) $x)
                            ->all();
                        foreach ($reversals as $rid) {
                            $allDocIds[] = $rid;
                            $docIdsForJournalSync[] = $rid;
                        }
                    }
                }

                $targetIdSet = array_fill_keys(array_unique($allDocIds), true);

                // Cascade exclusively-linked payments / receipts / credit returns
                if ($cascadePayments && ! empty($allDocIds)) {
                    $linkedPaymentIds = DB::table('trade_allocations')
                        ->where('tenant_id', $tid)
                        ->whereIn('target_id', array_keys($targetIdSet))
                        ->pluck('document_id')
                        ->map(fn ($x) => (int) $x)
                        ->unique()
                        ->values()
                        ->all();

                    if (! empty($linkedPaymentIds)) {
                        $linkedDocs = DB::table('trade_documents')
                            ->where('tenant_id', $tid)
                            ->whereIn('id', $linkedPaymentIds)
                            ->where('kind', '!=', 'invoice_reversal')
                            ->get(['id', 'number', 'kind']);

                        foreach ($linkedDocs as $ld) {
                            $allTargetsForPayment = DB::table('trade_allocations')
                                ->where('tenant_id', $tid)
                                ->where('document_id', $ld->id)
                                ->pluck('target_id')
                                ->map(fn ($x) => (int) $x)
                                ->all();

                            $hasOtherTarget = false;
                            foreach ($allTargetsForPayment as $tidCheck) {
                                if (! isset($targetIdSet[$tidCheck])) {
                                    $hasOtherTarget = true;
                                    break;
                                }
                            }

                            if ($hasOtherTarget) {
                                $skippedShared[] = (string) $ld->number;
                            } else {
                                $allDocIds[] = (int) $ld->id;
                                $docIdsForJournalSync[] = (int) $ld->id;
                                $cascadedPayments++;
                            }
                        }
                    }
                }

                $allDocIds = array_values(array_unique($allDocIds));
                $docIdsForJournalSync = array_values(array_unique($docIdsForJournalSync));

                foreach ($allDocIds as $docId) {
                    $this->upsert($tid, 'trade_document', $docId, $divisionId, $user->id, $reasonClean);
                }
                $updated = count($targetDocs);

                // Sync every linked GL journal_batch (revenue, VAT, receivable, COGS, inventory, receipt, return)
                if (! empty($docIdsForJournalSync) && Schema::hasTable('journal_batches')) {
                    $sourceIds = array_map('strval', $docIdsForJournalSync);
                    $batchIds = DB::table('journal_batches')
                        ->where('tenant_id', $tid)
                        ->where('source_type', 'like', 'trade_%')
                        ->whereIn('source_id', $sourceIds)
                        ->pluck('id')
                        ->map(fn ($x) => (int) $x)
                        ->all();

                    foreach ($batchIds as $bid) {
                        $this->upsert($tid, 'journal_batch', $bid, $divisionId, $user->id, $reasonClean);
                    }
                    $syncedJournals = count($batchIds);
                }
            } elseif ($entityType === 'pos_sale') {
                $validIds = DB::table('pos_sales')
                    ->where('tenant_id', $tid)
                    ->whereIn('id', $cleanIds)
                    ->pluck('id')
                    ->map(fn ($x) => (int) $x)
                    ->all();

                foreach ($validIds as $sid) {
                    $this->upsert($tid, 'pos_sale', $sid, $divisionId, $user->id, $reasonClean);
                }
                $updated = count($validIds);

                if (! empty($validIds) && Schema::hasTable('journal_batches')) {
                    $batchIds = DB::table('journal_batches')
                        ->where('tenant_id', $tid)
                        ->where('source_type', 'pos_sale')
                        ->whereIn('source_id', array_map('strval', $validIds))
                        ->pluck('id')
                        ->map(fn ($x) => (int) $x)
                        ->all();

                    foreach ($batchIds as $bid) {
                        $this->upsert($tid, 'journal_batch', $bid, $divisionId, $user->id, $reasonClean);
                    }
                    $syncedJournals = count($batchIds);
                }
            } elseif ($entityType === 'purchase_order') {
                $validIds = DB::table('purchase_orders')
                    ->where('tenant_id', $tid)
                    ->whereIn('id', $cleanIds)
                    ->pluck('id')
                    ->map(fn ($x) => (int) $x)
                    ->all();

                foreach ($validIds as $oid) {
                    $this->upsert($tid, 'purchase_order', $oid, $divisionId, $user->id, $reasonClean);
                }
                $updated = count($validIds);
            } elseif ($entityType === 'journal_batch') {
                $validIds = DB::table('journal_batches')
                    ->where('tenant_id', $tid)
                    ->whereIn('id', $cleanIds)
                    ->pluck('id')
                    ->map(fn ($x) => (int) $x)
                    ->all();

                foreach ($validIds as $bid) {
                    $this->upsert($tid, 'journal_batch', $bid, $divisionId, $user->id, $reasonClean);
                }
                $updated = count($validIds);
                $syncedJournals = $updated;
            }

            Audit::record('divisions.transactions_reallocated', $entityType, [
                'division_id' => $divisionId,
                'count' => $updated,
                'synced_journals' => $syncedJournals,
                'cascaded_payments' => $cascadedPayments,
                'skipped_shared_payments' => $skippedShared,
                'reason' => $reasonClean,
                'sample_ids' => array_slice($cleanIds, 0, 20),
            ]);
        });

        return [
            'updated' => $updated,
            'synced_journals' => $syncedJournals,
            'cascaded_payments' => $cascadedPayments,
            'skipped_shared_payments' => $skippedShared,
        ];
    }

    private function upsert(int $tenantId, string $entityType, int $entityId, ?int $divisionId, int $actorId, ?string $reason): void
    {
        $now = now();
        DB::table('division_allocations')->updateOrInsert(
            [
                'tenant_id' => $tenantId,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
            ],
            [
                'division_id' => $divisionId,
                'actor_id' => $actorId,
                'reason' => $reason,
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );
    }
}
