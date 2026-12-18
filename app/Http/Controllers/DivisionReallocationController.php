<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Services\Audit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DivisionReallocationController extends Controller
{
    public function transactions(Request $request)
    {
        abort_unless($request->user()->canDo('company.configure') || $request->user()->canDo('accounting.view'), 403);
        $tid = app(TenantContext::class)->requireId();
        $source = (string) $request->query('source', 'trade_documents');
        $filterDivision = $request->query('division_id', 'all');

        $divisions = Division::where('tenant_id', $tid)->orderBy('code')->get(['id', 'code', 'name']);
        $divMap = $divisions->keyBy('id');

        $rows = collect();

        if ($source === 'trade_documents' && Schema::hasTable('trade_documents')) {
            $q = DB::table('trade_documents')
                ->where('tenant_id', $tid)
                ->orderByDesc('id')
                ->limit(250);
            if ($filterDivision === 'unallocated') {
                $q->whereNull('division_id');
            } elseif (is_numeric($filterDivision)) {
                $q->where('division_id', (int) $filterDivision);
            }
            $rows = $q->get()->map(fn ($r) => [
                'id' => $r->id,
                'source' => 'trade_documents',
                'type' => str_replace('_', ' ', (string) $r->kind),
                'number' => $r->number,
                'date' => $r->date,
                'party' => $r->party_name ?? $r->reference ?? '—',
                'amount' => (float) ($r->total ?? 0),
                'division_id' => $r->division_id ? (int) $r->division_id : null,
                'division_label' => $r->division_id && isset($divMap[$r->division_id]) ? $divMap[$r->division_id]->code.' · '.$divMap[$r->division_id]->name : 'Unallocated',
            ]);
        } elseif ($source === 'purchase_orders' && Schema::hasTable('purchase_orders')) {
            $q = DB::table('purchase_orders')->where('tenant_id', $tid)->orderByDesc('id')->limit(250);
            if ($filterDivision === 'unallocated') {
                $q->whereNull('division_id');
            } elseif (is_numeric($filterDivision)) {
                $q->where('division_id', (int) $filterDivision);
            }
            $rows = $q->get()->map(fn ($r) => [
                'id' => $r->id,
                'source' => 'purchase_orders',
                'type' => 'purchase order',
                'number' => $r->number,
                'date' => $r->date,
                'party' => $r->supplier_name ?? '—',
                'amount' => (float) ($r->total ?? 0),
                'division_id' => $r->division_id ? (int) $r->division_id : null,
                'division_label' => $r->division_id && isset($divMap[$r->division_id]) ? $divMap[$r->division_id]->code.' · '.$divMap[$r->division_id]->name : 'Unallocated',
            ]);
        } elseif ($source === 'pos_sales' && Schema::hasTable('pos_sales')) {
            $q = DB::table('pos_sales')->where('tenant_id', $tid)->orderByDesc('id')->limit(250);
            if ($filterDivision === 'unallocated') {
                $q->whereNull('division_id');
            } elseif (is_numeric($filterDivision)) {
                $q->where('division_id', (int) $filterDivision);
            }
            $rows = $q->get()->map(fn ($r) => [
                'id' => $r->id,
                'source' => 'pos_sales',
                'type' => 'pos sale',
                'number' => $r->receipt_number ?? ('POS-'.$r->id),
                'date' => substr((string) ($r->sold_at ?? $r->created_at ?? ''), 0, 10),
                'party' => 'Walk-in / POS',
                'amount' => (float) ($r->total ?? 0),
                'division_id' => $r->division_id ? (int) $r->division_id : null,
                'division_label' => $r->division_id && isset($divMap[$r->division_id]) ? $divMap[$r->division_id]->code.' · '.$divMap[$r->division_id]->name : 'Unallocated',
            ]);
        } elseif ($source === 'journal_entries' && Schema::hasTable('journal_entries')) {
            $q = DB::table('journal_entries')->where('tenant_id', $tid)->orderByDesc('id')->limit(250);
            if ($filterDivision === 'unallocated') {
                $q->whereNull('division_id');
            } elseif (is_numeric($filterDivision)) {
                $q->where('division_id', (int) $filterDivision);
            }
            $rows = $q->get()->map(fn ($r) => [
                'id' => $r->id,
                'source' => 'journal_entries',
                'type' => $r->source_type ?? 'journal',
                'number' => $r->entry_number ?? ('JE-'.$r->id),
                'date' => $r->entry_date ?? substr((string) ($r->created_at ?? ''), 0, 10),
                'party' => $r->description ?? $r->reference ?? '—',
                'amount' => 0.0,
                'division_id' => $r->division_id ? (int) $r->division_id : null,
                'division_label' => $r->division_id && isset($divMap[$r->division_id]) ? $divMap[$r->division_id]->code.' · '.$divMap[$r->division_id]->name : 'Unallocated',
            ]);
        }

        return response()->json([
            'data' => [
                'divisions' => $divisions,
                'rows' => $rows->values(),
            ],
        ]);
    }

    public function reallocate(Request $request)
    {
        abort_unless($request->user()->canDo('company.configure') || $request->user()->canDo('accounting.post'), 403);
        $tid = app(TenantContext::class)->requireId();

        $data = $request->validate([
            'source' => 'required|in:trade_documents,purchase_orders,pos_sales,journal_entries',
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'division_id' => 'nullable|integer',
        ]);

        $divisionId = $data['division_id'] ? (int) $data['division_id'] : null;
        if ($divisionId !== null) {
            abort_unless(Division::where('tenant_id', $tid)->where('id', $divisionId)->exists(), 422, 'Selected division does not exist.');
        }

        $source = $data['source'];
        $ids = array_values(array_unique(array_map('intval', $data['ids'])));

        $updatedCount = 0;
        $syncedJournals = 0;

        DB::transaction(function () use ($tid, $source, $ids, $divisionId, &$updatedCount, &$syncedJournals) {
            $updatedCount = DB::table($source)
                ->where('tenant_id', $tid)
                ->whereIn('id', $ids)
                ->update(['division_id' => $divisionId]);

            // Sync linked journal entries automatically so Divisional P&L & GL reports match 100%
            if ($source === 'trade_documents' && Schema::hasTable('journal_entries')) {
                $numbers = DB::table('trade_documents')
                    ->where('tenant_id', $tid)
                    ->whereIn('id', $ids)
                    ->pluck('number')
                    ->filter()
                    ->all();

                $syncedJournals = DB::table('journal_entries')
                    ->where('tenant_id', $tid)
                    ->where(function ($q) use ($ids, $numbers) {
                        if (Schema::hasColumn('journal_entries', 'source_id')) {
                            $q->whereIn('source_id', $ids);
                        }
                        if (! empty($numbers) && Schema::hasColumn('journal_entries', 'reference')) {
                            $q->orWhereIn('reference', $numbers);
                        }
                    })
                    ->update(['division_id' => $divisionId]);
            } elseif ($source === 'pos_sales' && Schema::hasTable('journal_entries') && Schema::hasColumn('journal_entries', 'source_id')) {
                $syncedJournals = DB::table('journal_entries')
                    ->where('tenant_id', $tid)
                    ->where('source_type', 'pos_sale')
                    ->whereIn('source_id', $ids)
                    ->update(['division_id' => $divisionId]);
            }

            Audit::record('divisions.transactions_reallocated', $source, [
                'division_id' => $divisionId,
                'count' => $updatedCount,
                'synced_journals' => $syncedJournals,
                'sample_ids' => array_slice($ids, 0, 20),
            ]);
        });

        return response()->json([
            'message' => "Reallocated {$updatedCount} record(s) (and synced {$syncedJournals} linked GL journal(s)) without altering posted financial amounts.",
            'data' => [
                'updated' => $updatedCount,
                'synced_journals' => $syncedJournals,
            ],
        ]);
    }
}
