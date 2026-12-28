<?php

namespace App\Services;

use App\Models\AccountMapping;
use App\Models\ChartAccount;
use App\Models\JournalBatch;
use App\Models\JournalLine;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class AccountingReports
{
    public function run(User $u, array $input): array
    {
        return DB::transaction(function () use ($u, $input) {
            AccountingAccess::lock($u, 'accounting.view');

            return $this->snapshot($u, $input);
        });
    }

    private function snapshot(User $u, array $input): array
    {
        AccountingAccess::permit($u, 'accounting.view');
        $d = Validator::make($input, [
            'book' => ['required', Rule::in(['training', 'live'])],
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'branch_id' => 'nullable|integer',
            'division_id' => 'nullable|string|max:32',
        ])->validate();

        $branches = AccountingAccess::branches($u)->pluck('id');
        if ($d['branch_id'] ?? null) {
            AccountingAccess::branch($u, (int) $d['branch_id']);
            $branches = collect([(int) $d['branch_id']]);
        }

        $tid = app(TenantContext::class)->requireId();
        $allocator = app(DivisionAllocationService::class);
        $divisions = $allocator->divisions($tid);

        $rawDiv = trim((string) ($d['division_id'] ?? ''));
        $filterDiv = null; // null = consolidated, 'unallocated' = null-division only, int = specific division
        if ($rawDiv === 'unallocated') {
            $filterDiv = 'unallocated';
        } elseif ($rawDiv !== '' && ctype_digit($rawDiv)) {
            $divId = (int) $rawDiv;
            abort_unless($divisions->contains('id', $divId), 422, 'Selected division does not exist.');
            $filterDiv = $divId;
        }
        $d['division_id'] = $filterDiv === null ? null : (string) $filterDiv;

        // Pre-resolve effective division for every posted batch in scope
        $batches = JournalBatch::where('status', 'posted')
            ->where('book', $d['book'])
            ->whereIn('branch_id', $branches)
            ->where('date', '<=', $d['to'])
            ->get(['id', 'number', 'date', 'branch_id', 'reference', 'description', 'source_type', 'source_id', 'cashflow']);

        $batchDivMap = $allocator->resolveForJournalBatches($tid, $batches);
        $batchesById = $batches->keyBy('id');

        // Initialize divisional breakdown buckets (always computed consolidated across authorised branches)
        $divBuckets = [];
        foreach ($divisions as $div) {
            $divBuckets[$div->id] = [
                'division_id' => $div->id,
                'code' => $div->code,
                'name' => $div->name,
                'income' => BigDecimal::zero(),
                'expense' => BigDecimal::zero(),
                'cash_movement' => BigDecimal::zero(),
            ];
        }
        $unallocBucket = [
            'division_id' => null,
            'code' => 'HQ',
            'name' => 'Unallocated / Corporate HQ',
            'income' => BigDecimal::zero(),
            'expense' => BigDecimal::zero(),
            'cash_movement' => BigDecimal::zero(),
        ];

        $rows = [];
        foreach (ChartAccount::orderBy('code')->get() as $a) {
            $rows[$a->id] = [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'type' => $a->type,
                'group' => $a->report_group,
                'is_cash' => $a->is_cash,
                'opening' => '0.0000',
                'debit' => '0.0000',
                'credit' => '0.0000',
                'closing' => '0.0000',
            ];
        }

        $gl = [];
        $fxEffect = BigDecimal::zero();
        $flows = ['operating' => '0.0000', 'investing' => '0.0000', 'financing' => '0.0000', 'none' => '0.0000'];

        if ($batches->isNotEmpty()) {
            $batchIds = $batches->pluck('id')->all();
            $q = JournalLine::whereIn('batch_id', $batchIds);
            foreach ($q->lazyById(500) as $l) {
                $batch = $batchesById->get($l->batch_id);
                if (! $batch) {
                    continue;
                }
                $r = &$rows[$l->account_id];
                $delta = BigDecimal::of($l->debit)->minus($l->credit);
                $lineDivId = $batchDivMap[(int) $batch->id] ?? null;

                // Always accumulate period divisional summary so Consolidated === Sum(Divisions + Unallocated)
                if ($batch->date >= $d['from']) {
                    $bucket = $lineDivId !== null && isset($divBuckets[$lineDivId])
                        ? $divBuckets[$lineDivId]
                        : $unallocBucket;

                    if ($r['type'] === 'income') {
                        $bucket['income'] = $bucket['income']->minus($delta);
                    }
                    if ($r['type'] === 'expense') {
                        $bucket['expense'] = $bucket['expense']->plus($delta);
                    }
                    if ($r['is_cash'] && $batch->source_type !== 'fx_revalue') {
                        $bucket['cash_movement'] = $bucket['cash_movement']->plus($delta);
                    }

                    if ($lineDivId !== null && isset($divBuckets[$lineDivId])) {
                        $divBuckets[$lineDivId] = $bucket;
                    } else {
                        $unallocBucket = $bucket;
                    }
                }

                // Apply division filter to main financial statement views when a single division is requested
                $matchesDiv = match (true) {
                    $filterDiv === null => true,
                    $filterDiv === 'unallocated' => $lineDivId === null,
                    default => $lineDivId === $filterDiv,
                };

                if ($matchesDiv) {
                    $r['closing'] = (string) BigDecimal::of($r['closing'])->plus($delta)->toScale(4);
                    if ($batch->date < $d['from']) {
                        $r['opening'] = (string) BigDecimal::of($r['opening'])->plus($delta)->toScale(4);
                    } else {
                        $r['debit'] = (string) BigDecimal::of($r['debit'])->plus($l->debit)->toScale(4);
                        $r['credit'] = (string) BigDecimal::of($r['credit'])->plus($l->credit)->toScale(4);
                        $divObj = $lineDivId !== null && isset($divBuckets[$lineDivId]) ? $divBuckets[$lineDivId] : null;
                        $gl[] = [
                            'id' => $l->id,
                            'journal' => $batch->number,
                            'date' => $batch->date,
                            'branch_id' => $batch->branch_id,
                            'division_id' => $lineDivId,
                            'division' => $divObj ? $divObj['code'] : 'HQ',
                            'account' => $r['code'].' '.$r['name'],
                            'reference' => $batch->reference,
                            'description' => $l->description ?? $batch->description,
                            'debit' => $l->debit,
                            'credit' => $l->credit,
                        ];
                        if ($r['is_cash'] && $batch->source_type === 'fx_revalue') {
                            $fxEffect = $fxEffect->plus($delta);
                        }
                        if ($r['is_cash'] && $batch->source_type !== 'fx_revalue') {
                            $flows[$batch->cashflow] = (string) BigDecimal::of($flows[$batch->cashflow])->plus($delta)->toScale(4);
                        }
                    }
                }
                unset($r);
            }
        }

        $totals = ['asset' => BigDecimal::zero(), 'liability' => BigDecimal::zero(), 'equity' => BigDecimal::zero(), 'income' => BigDecimal::zero(), 'expense' => BigDecimal::zero()];
        $income = BigDecimal::zero();
        $expense = BigDecimal::zero();
        $openingCash = BigDecimal::zero();
        $closingCash = BigDecimal::zero();
        foreach ($rows as $r) {
            $totals[$r['type']] = $totals[$r['type']]->plus($r['closing']);
            $movement = BigDecimal::of($r['debit'])->minus($r['credit']);
            if ($r['type'] === 'income') {
                $income = $income->minus($movement);
            }
            if ($r['type'] === 'expense') {
                $expense = $expense->plus($movement);
            }
            if ($r['is_cash']) {
                $openingCash = $openingCash->plus($r['opening']);
                $closingCash = $closingCash->plus($r['closing']);
            }
        }

        $divisionSummary = [];
        $consIncome = BigDecimal::zero();
        $consExpense = BigDecimal::zero();
        $consCash = BigDecimal::zero();
        $allBuckets = [...array_values($divBuckets), $unallocBucket];
        foreach ($allBuckets as $b) {
            // Always show configured divisions; only show Unallocated when it has activity or no divisions exist
            $hasActivity = ! $b['income']->isZero() || ! $b['expense']->isZero() || ! $b['cash_movement']->isZero();
            if ($b['division_id'] === null && ! $hasActivity && ! empty($divBuckets)) {
                continue;
            }
            $consIncome = $consIncome->plus($b['income']);
            $consExpense = $consExpense->plus($b['expense']);
            $consCash = $consCash->plus($b['cash_movement']);
            $divisionSummary[] = [
                'division_id' => $b['division_id'],
                'code' => $b['code'],
                'name' => $b['name'],
                'income' => (string) $b['income']->toScale(4),
                'expense' => (string) $b['expense']->toScale(4),
                'profit' => (string) $b['income']->minus($b['expense'])->toScale(4),
                'cash_movement' => (string) $b['cash_movement']->toScale(4),
            ];
        }

        $earnings = $totals['income']->negated()->minus($totals['expense']);
        $liabilities = $totals['liability']->negated();
        $equity = $totals['equity']->negated()->plus($earnings);
        $inventory = AccountMapping::where('role', 'inventory')->first();
        $stock = app(AccountingSetup::class)->inventoryValues();
        $s = AccountingAccess::setting();
        $snapshot = $d['book'] === 'training' && $s->live_enabled ? ($s->cutover_stock ?? []) : $stock;
        $physical = BigDecimal::zero();
        foreach ($snapshot as $branch => $value) {
            if ($branches->contains((int) $branch)) {
                $physical = $physical->plus($value);
            }
        }
        $invLedger = $inventory ? ($rows[$inventory->account_id]['closing'] ?? '0.0000') : '0.0000';
        $inventoryCurrent = $d['to'] === AccountingLedger::today();
        usort($gl, fn ($a, $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);

        return [
            'filters' => $d,
            'divisions' => $divisions->map(fn ($dv) => ['id' => $dv->id, 'code' => $dv->code, 'name' => $dv->name])->values()->all(),
            'division_summary' => $divisionSummary,
            'consolidated_totals' => [
                'income' => (string) $consIncome->toScale(4),
                'expense' => (string) $consExpense->toScale(4),
                'profit' => (string) $consIncome->minus($consExpense)->toScale(4),
                'cash_movement' => (string) $consCash->toScale(4),
            ],
            'trial_balance' => array_values($rows),
            'general_ledger' => $gl,
            'profit_loss' => [
                'income' => (string) $income->toScale(4),
                'expense' => (string) $expense->toScale(4),
                'profit' => (string) $income->minus($expense)->toScale(4),
            ],
            'balance_sheet' => [
                'assets' => (string) $totals['asset']->toScale(4),
                'liabilities' => (string) $liabilities->toScale(4),
                'equity_including_earnings' => (string) $equity->toScale(4),
                'unclosed_earnings' => (string) $earnings->toScale(4),
                'difference' => (string) $totals['asset']->minus($liabilities)->minus($equity)->toScale(4),
            ],
            'cash_flow' => [
                'opening' => (string) $openingCash->toScale(4),
                'closing' => (string) $closingCash->toScale(4),
                'movement' => (string) $closingCash->minus($openingCash)->toScale(4),
                'exchange_effect' => (string) $fxEffect->toScale(4),
                'categories' => $flows,
            ],
            'inventory_reconciliation' => [
                'ledger' => $invLedger,
                'stock' => $inventoryCurrent ? (string) $physical->toScale(4) : null,
                'difference' => $inventoryCurrent ? (string) BigDecimal::of($invLedger)->minus($physical)->toScale(4) : null,
                'basis' => $d['book'] === 'training' && $s->live_enabled ? 'Frozen inventory at live cutover' : 'Current stock; compare only at today’s date',
            ],
        ];
    }
}
