<?php

namespace App\Http\Controllers;

use App\Services\DivisionAllocationService;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DivisionReallocationController extends Controller
{
    public function transactions(Request $request, DivisionAllocationService $allocator)
    {
        abort_unless($request->user()->canDo('company.configure') || $request->user()->canDo('accounting.view'), 403);
        $tid = app(TenantContext::class)->requireId();
        $source = (string) $request->query('source', 'trade_documents');
        if ($source === 'journal_entries') {
            $source = 'journal_batches';
        }
        $filterDivision = $request->query('division_id', 'all');

        $divisions = $allocator->divisions($tid);
        $divMap = $divisions->keyBy('id');

        $matchesFilter = function (?int $divId) use ($filterDivision): bool {
            if ($filterDivision === 'unallocated') {
                return $divId === null;
            }
            if (is_numeric($filterDivision)) {
                return $divId === (int) $filterDivision;
            }

            return true;
        };

        $rows = collect();

        if ($source === 'trade_documents' && Schema::hasTable('trade_documents')) {
            $docs = DB::table('trade_documents')
                ->where('tenant_id', $tid)
                ->where('kind', '!=', 'invoice_reversal')
                ->orderByDesc('id')
                ->limit(300)
                ->get();

            $divLookup = $allocator->resolveForDocuments($tid, $docs);

            $rows = $docs
                ->filter(fn ($r) => $matchesFilter($divLookup[(int) $r->id]['division_id'] ?? null))
                ->map(function ($r) use ($divLookup) {
                    $meta = $divLookup[(int) $r->id] ?? ['division_id' => null, 'division_label' => 'Unallocated'];

                    return [
                        'id' => $r->id,
                        'source' => 'trade_documents',
                        'type' => str_replace('_', ' ', (string) $r->kind),
                        'number' => $r->number,
                        'date' => $r->date,
                        'party' => $r->party_name ?? $r->reference ?? '—',
                        'amount' => (float) ($r->total ?? 0),
                        'division_id' => $meta['division_id'],
                        'division_label' => $meta['division_label'],
                    ];
                });
        } elseif ($source === 'purchase_orders' && Schema::hasTable('purchase_orders')) {
            $orders = DB::table('purchase_orders')
                ->where('tenant_id', $tid)
                ->orderByDesc('id')
                ->limit(300)
                ->get();

            $divLookup = $allocator->resolveForOrders($tid, $orders);

            $rows = $orders
                ->filter(fn ($r) => $matchesFilter($divLookup[(int) $r->id]['division_id'] ?? null))
                ->map(function ($r) use ($divLookup) {
                    $meta = $divLookup[(int) $r->id] ?? ['division_id' => null, 'division_label' => 'Unallocated'];

                    return [
                        'id' => $r->id,
                        'source' => 'purchase_orders',
                        'type' => 'purchase order',
                        'number' => $r->number,
                        'date' => $r->date,
                        'party' => $r->supplier_name ?? '—',
                        'amount' => (float) ($r->total ?? 0),
                        'division_id' => $meta['division_id'],
                        'division_label' => $meta['division_label'],
                    ];
                });
        } elseif ($source === 'pos_sales' && Schema::hasTable('pos_sales')) {
            $sales = DB::table('pos_sales')
                ->where('tenant_id', $tid)
                ->orderByDesc('id')
                ->limit(300)
                ->get();

            $divLookup = $allocator->resolveForPosSales($tid, $sales);

            $rows = $sales
                ->filter(fn ($r) => $matchesFilter($divLookup[(int) $r->id]['division_id'] ?? null))
                ->map(function ($r) use ($divLookup) {
                    $meta = $divLookup[(int) $r->id] ?? ['division_id' => null, 'division_label' => 'Unallocated'];

                    return [
                        'id' => $r->id,
                        'source' => 'pos_sales',
                        'type' => 'pos sale',
                        'number' => $r->receipt_number ?? ('POS-'.$r->id),
                        'date' => substr((string) ($r->sold_at ?? $r->created_at ?? ''), 0, 10),
                        'party' => 'Walk-in / POS',
                        'amount' => (float) ($r->total ?? 0),
                        'division_id' => $meta['division_id'],
                        'division_label' => $meta['division_label'],
                    ];
                });
        } elseif ($source === 'journal_batches' && Schema::hasTable('journal_batches')) {
            $batches = DB::table('journal_batches')
                ->where('tenant_id', $tid)
                ->where('status', 'posted')
                ->orderByDesc('id')
                ->limit(300)
                ->get();

            $divLookup = $allocator->resolveForJournalBatches($tid, $batches);
            $totals = DB::table('journal_lines')
                ->where('tenant_id', $tid)
                ->whereIn('batch_id', $batches->pluck('id')->all())
                ->selectRaw('batch_id, SUM(debit) AS total_debit')
                ->groupBy('batch_id')
                ->pluck('total_debit', 'batch_id')
                ->all();

            $rows = $batches
                ->filter(fn ($r) => $matchesFilter($divLookup[(int) $r->id] ?? null))
                ->map(function ($r) use ($divLookup, $divMap, $totals) {
                    $divId = $divLookup[(int) $r->id] ?? null;
                    $div = $divId !== null ? $divMap->get($divId) : null;

                    return [
                        'id' => $r->id,
                        'source' => 'journal_batches',
                        'type' => str_replace('_', ' ', (string) ($r->source_type ?? 'journal')),
                        'number' => $r->number ?? ('JE-'.$r->id),
                        'date' => (string) ($r->date ?? ''),
                        'party' => $r->description ?? $r->reference ?? '—',
                        'amount' => (float) ($totals[$r->id] ?? 0),
                        'division_id' => $divId,
                        'division_label' => $div ? $div->code.' · '.$div->name : 'Unallocated',
                    ];
                });
        }

        return response()->json([
            'data' => [
                'divisions' => $divisions,
                'rows' => $rows->values(),
            ],
        ]);
    }

    public function reallocate(Request $request, DivisionAllocationService $allocator)
    {
        abort_unless($request->user()->canDo('company.configure') || $request->user()->canDo('accounting.post') || $request->user()->canDo('sales.invoice'), 403);

        $data = $request->validate([
            'source' => 'required|in:trade_documents,purchase_orders,pos_sales,journal_batches,journal_entries',
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'division_id' => 'nullable|integer',
            'reason' => 'nullable|string|max:255',
            'cascade_payments' => 'sometimes|boolean',
        ]);

        $divisionId = ! empty($data['division_id']) ? (int) $data['division_id'] : null;
        $result = $allocator->reallocate(
            $request->user(),
            $data['source'],
            $data['ids'],
            $divisionId,
            $data['reason'] ?? null,
            (bool) ($data['cascade_payments'] ?? true),
        );

        $msg = "Reallocated {$result['updated']} record(s) and synced {$result['synced_journals']} posted GL journal(s) without removing any payments or altering financial amounts.";
        if ($result['cascaded_payments'] > 0) {
            $msg .= " {$result['cascaded_payments']} exclusively-linked payment/credit document(s) were also moved.";
        }
        if (! empty($result['skipped_shared_payments'])) {
            $msg .= ' Note: shared multi-invoice payment(s) '.implode(', ', $result['skipped_shared_payments']).' were left untouched to protect other invoices.';
        }

        return response()->json([
            'message' => $msg,
            'data' => $result,
        ]);
    }
}
