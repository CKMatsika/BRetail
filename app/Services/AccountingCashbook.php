<?php

namespace App\Services;

use App\Models\AccountMapping;
use App\Models\ChartAccount;
use App\Models\JournalBatch;
use App\Models\PostingLink;
use App\Models\Supplier;
use App\Models\TradeDocument;
use App\Models\User;
use App\Models\Warehouse;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AccountingCashbook
{
    public function post(User $u, array $input): JournalBatch
    {
        AccountingAccess::permit($u, 'accounting.post');
        $d = Validator::make($input, [
            'request_id' => 'required|uuid',
            'book' => ['required', Rule::in(['live', 'training'])],
            'branch_id' => 'required|integer',
            'date' => 'required|date_format:Y-m-d',
            'kind' => ['required', Rule::in(['receipt', 'payment', 'transfer'])],
            'cash_account_id' => 'required|integer',
            'offset_account_id' => 'required|integer|different:cash_account_id',
            'amount' => ['required', 'string', PosMath::MONEY],
            'reference' => 'required|string|max:160',
            'description' => 'required|string|max:2000',
            'cashflow' => ['required', Rule::in(['operating', 'investing', 'financing', 'none'])],
            'tax_rate' => ['sometimes', 'nullable', 'numeric', 'between:0,100', 'decimal:0,4'],
            'tax_mode' => ['sometimes', 'nullable', Rule::in(['inclusive', 'exclusive'])],
            'supplier_id' => ['sometimes', 'nullable', 'integer'],
            'allow_overdraft' => ['sometimes', 'boolean'],
            'division_id' => ['sometimes', 'nullable', 'integer'],
        ])->validate();

        // When a Supplier is chosen on a Payment, post atomically as COD Supplier Bill + Auto-Payment
        // so Creditor Statements, Creditors Ageing, Duplicate Checks & ZIMRA Tax Management stay 100% synced.
        if (! empty($d['supplier_id']) && $d['kind'] === 'payment') {
            return $this->postSupplierCod($u, $d);
        }

        return DB::transaction(function () use ($u, $d) {
            AccountingAccess::lock($u, 'accounting.post');
            $l = app(AccountingLedger::class);
            $cash = ChartAccount::findOrFail($d['cash_account_id']);
            $offset = ChartAccount::findOrFail($d['offset_account_id']);
            $controlled = AccountMapping::whereIn('role', ['cash', 'inventory'])->pluck('account_id');
            if (! $cash->is_cash || ($d['kind'] === 'transfer' && ! $offset->is_cash) || ($d['kind'] !== 'transfer' && $offset->is_cash) || $controlled->contains($cash->id) || $controlled->contains($offset->id) || ! BigDecimal::of($d['amount'])->isPositive()) {
                throw ValidationException::withMessages(['amount' => 'Choose positive cash amounts and valid accounts. Drawer and inventory controls require business workflows.']);
            }
            $taxMode = ($d['tax_mode'] ?? 'inclusive') === 'exclusive' ? 'exclusive' : 'inclusive';
            $taxRate = isset($d['tax_rate']) && BigDecimal::of((string) $d['tax_rate'])->isPositive() ? BigDecimal::of((string) $d['tax_rate']) : null;
            [$net, $tax, $gross] = $this->computeTaxSplit(BigDecimal::of($d['amount']), $taxRate, $d['kind'] === 'transfer' ? 'inclusive' : $taxMode);

            // Let the ledger resolve retries before applying a balance check again.
            $existing = PostingLink::where(['book' => $d['book'], 'source_type' => 'cashbook', 'source_id' => $d['request_id']])->exists();
            if (! $existing && empty($d['allow_overdraft']) && $d['kind'] !== 'receipt') {
                $balOnDate = BigDecimal::of($l->balance($cash->id, $d['book'], $d['branch_id'], $d['date']));
                if ($balOnDate->isLessThan($gross)) {
                    $balToday = BigDecimal::of($l->balance($cash->id, $d['book'], $d['branch_id']));
                    throw ValidationException::withMessages([
                        'amount' => 'Insufficient recorded cash on '.$d['date'].' (Balance on that date: '.$balOnDate->toScale(2).'; Cumulative GL balance rolled over today: '.$balToday->toScale(2).'). If capturing a backdated entry out of chronological order, tick "Bypass balance check".',
                    ]);
                }
            }
            $receipt = $d['kind'] === 'receipt';

            if ($taxRate !== null && $d['kind'] !== 'transfer') {
                if ($receipt) {
                    $lines = [
                        $l->line($cash->id, (string) $gross),
                        $l->line($offset->id, '0', (string) $net),
                        $l->line('tax_payable', '0', (string) $tax),
                    ];
                } else {
                    $lines = [
                        $l->line($offset->id, (string) $net),
                        $l->line('tax_receivable', (string) $tax),
                        $l->line($cash->id, '0', (string) $gross),
                    ];
                }
            } else {
                $lines = [
                    $l->line($cash->id, $receipt ? (string) $gross : '0', $receipt ? '0' : (string) $gross),
                    $l->line($offset->id, $receipt ? '0' : (string) $gross, $receipt ? (string) $gross : '0'),
                ];
            }

            $batch = $l->system($u, [
                'book' => $d['book'],
                'branch_id' => $d['branch_id'],
                'date' => $d['date'],
                'reference' => $d['reference'],
                'description' => $d['description'],
                'cashflow' => $d['kind'] === 'transfer' ? 'none' : $d['cashflow'],
                'source_type' => 'cashbook',
                'source_id' => $d['request_id'],
                'lines' => $lines,
            ]);

            if (array_key_exists('division_id', $d) && $batch) {
                $targetDiv = $d['division_id'] !== null && $d['division_id'] !== '' ? (int) $d['division_id'] : null;
                app(DivisionAllocationService::class)->reallocate(
                    $u,
                    'journal_batches',
                    [$batch->id],
                    $targetDiv,
                    'Allocated at cashbook capture',
                    false,
                );
            }

            return $batch;
        }, 3);
    }

    /**
     * Atomically record a Cashbook Payment against a Supplier:
     * 1) Direct Supplier Bill (DR Expense / DR Input VAT / CR Accounts Payable)
     * 2) Immediate COD Settlement (DR Accounts Payable / CR Cash or Bank)
     * Links both inside `cashbook_trade_links` so statements, VAT working files & reversals stay synced.
     */
    private function postSupplierCod(User $u, array $d): JournalBatch
    {
        return DB::transaction(function () use ($u, $d) {
            if ($d['book'] !== AccountingAccess::book()) {
                throw ValidationException::withMessages(['book' => 'Switch to the active operating book before capturing supplier COD bills.']);
            }
            $tid = app(TenantContext::class)->requireId();

            if (Schema::hasTable('cashbook_trade_links')) {
                $existingLink = DB::table('cashbook_trade_links')
                    ->where('tenant_id', $tid)
                    ->where('request_id', $d['request_id'])
                    ->first();
                if ($existingLink && $existingLink->payment_journal_id) {
                    return JournalBatch::with('lines.account')->findOrFail($existingLink->payment_journal_id);
                }
            }

            $supplier = Supplier::findOrFail((int) $d['supplier_id']);
            $warehouse = Warehouse::where('branch_id', (int) $d['branch_id'])->first() ?? Warehouse::first();
            if (! $warehouse) {
                throw ValidationException::withMessages(['branch_id' => 'Create at least one warehouse for this branch before capturing supplier bills.']);
            }

            $taxMode = ($d['tax_mode'] ?? 'inclusive') === 'exclusive' ? 'exclusive' : 'inclusive';
            $taxRateStr = isset($d['tax_rate']) && $d['tax_rate'] !== '' && $d['tax_rate'] !== null
                ? (string) BigDecimal::of((string) $d['tax_rate'])->toScale(4, RoundingMode::HalfUp)
                : '0';
            $taxRate = BigDecimal::of($taxRateStr)->isPositive() ? BigDecimal::of($taxRateStr) : null;
            [$net, $tax, $gross] = $this->computeTaxSplit(BigDecimal::of($d['amount']), $taxRate, $taxMode);

            $hasDiv = array_key_exists('division_id', $d);
            $divId = $hasDiv && $d['division_id'] !== null && $d['division_id'] !== '' ? (int) $d['division_id'] : null;

            // Step 1: Create Supplier Bill (skipping PO & GRV)
            $bill = app(TradePurchasing::class)->directBill($u, [
                'request_id' => $d['request_id'],
                'warehouse_id' => $warehouse->id,
                'supplier_id' => $supplier->id,
                ...($hasDiv ? ['division_id' => $divId] : []),
                'date' => $d['date'],
                'due_on' => $d['date'],
                'reference' => $d['reference'],
                'tax_rate' => $taxRate ? $taxRateStr : '0',
                'items' => [[
                    'account_id' => (int) $d['offset_account_id'],
                    'description' => $d['description'],
                    'quantity' => '1',
                    'unit_cost' => (string) $net,
                ]],
            ]);

            // Step 2: Immediately settle the bill as COD using the exact bill total (prevents 1-cent drift)
            $payReqId = (string) Str::uuid();
            $payDoc = app(TradeLedger::class)->settle($u, $bill->id, [
                'request_id' => $payReqId,
                'date' => $d['date'],
                'amount' => (string) BigDecimal::of($bill->total)->toScale(2, RoundingMode::HalfUp),
                'account_id' => (int) $d['cash_account_id'],
                'reference' => 'COD-'.$d['reference'],
                ...(! empty($d['allow_overdraft']) ? ['allow_overdraft' => true] : []),
            ]);

            // Ensure payment document + its journal share the same division
            if ($hasDiv) {
                app(DivisionAllocationService::class)->reallocate(
                    $u,
                    'trade_documents',
                    [$payDoc->id],
                    $divId,
                    'COD settlement follows cashbook bill division',
                    false,
                );
            }

            $billJournalId = PostingLink::where(['book' => $d['book'], 'source_type' => 'trade_bill', 'source_id' => (string) $bill->id])->value('journal_id');
            $payJournalId = PostingLink::where(['book' => $d['book'], 'source_type' => 'trade_supplier_payment', 'source_id' => (string) $payDoc->id])->value('journal_id');

            if (Schema::hasTable('cashbook_trade_links')) {
                DB::table('cashbook_trade_links')->insert([
                    'tenant_id' => $tid,
                    'book' => $d['book'],
                    'branch_id' => (int) $d['branch_id'],
                    'division_id' => $divId,
                    'request_id' => $d['request_id'],
                    'supplier_id' => $supplier->id,
                    'bill_document_id' => $bill->id,
                    'payment_document_id' => $payDoc->id,
                    'bill_journal_id' => $billJournalId,
                    'payment_journal_id' => $payJournalId,
                    'cash_account_id' => (int) $d['cash_account_id'],
                    'offset_account_id' => (int) $d['offset_account_id'],
                    'tax_mode' => $taxMode,
                    'tax_rate' => $taxRate ? (string) $taxRate->toScale(4, RoundingMode::HalfUp) : '0.0000',
                    'net_amount' => (string) BigDecimal::of($bill->net)->toScale(4, RoundingMode::HalfUp),
                    'tax_amount' => (string) BigDecimal::of($bill->tax)->toScale(4, RoundingMode::HalfUp),
                    'gross_amount' => (string) BigDecimal::of($bill->total)->toScale(4, RoundingMode::HalfUp),
                    'reference' => $d['reference'],
                    'description' => $d['description'],
                    'cashflow' => $d['cashflow'] ?? 'operating',
                    'date' => $d['date'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return JournalBatch::with('lines.account')->findOrFail($payJournalId);
        }, 3);
    }

    /**
     * Split an entered amount into [net, tax, gross] supporting both Tax Inclusive and Tax Exclusive modes.
     *
     * @return array{0: BigDecimal, 1: BigDecimal, 2: BigDecimal}
     */
    private function computeTaxSplit(BigDecimal $entered, ?BigDecimal $taxRate, string $taxMode): array
    {
        if ($taxRate === null || ! $taxRate->isPositive()) {
            $rounded = $entered->toScale(2, RoundingMode::HalfUp);

            return [$rounded, BigDecimal::zero()->toScale(2), $rounded];
        }

        if ($taxMode === 'exclusive') {
            $net = $entered->toScale(2, RoundingMode::HalfUp);
            $tax = $net->multipliedBy($taxRate)->dividedBy('100', 2, RoundingMode::HalfUp);
            $gross = $net->plus($tax)->toScale(2, RoundingMode::HalfUp);

            return [$net, $tax, $gross];
        }

        // Inclusive (default): user enters the total paid off the bank slip
        $gross = $entered->toScale(2, RoundingMode::HalfUp);
        $multiplier = BigDecimal::of('1')->plus($taxRate->dividedBy('100', 6, RoundingMode::HalfUp));
        $net = $gross->dividedBy($multiplier, 2, RoundingMode::HalfUp);
        $tax = $gross->minus($net)->toScale(2, RoundingMode::HalfUp);

        return [$net, $tax, $gross];
    }

    public function correct(User $u, int $batchId, array $input): JournalBatch
    {
        AccountingAccess::permit($u, 'accounting.post');
        AccountingAccess::permit($u, 'accounting.reverse');

        return DB::transaction(function () use ($u, $batchId, $input) {
            $this->reverse($u, $batchId, [
                'date' => $input['date'] ?? AccountingLedger::today(),
                'reason' => 'Correction: '.($input['description'] ?? 'Corrected cashbook entry'),
            ]);

            $correctedInput = [
                ...$input,
                'request_id' => $input['request_id'] ?? (string) Str::uuid(),
                'book' => AccountingAccess::book(),
                'allow_overdraft' => true,
            ];

            return $this->post($u, $correctedInput);
        }, 3);
    }

    public function reverse(User $u, int $batchId, array $input): JournalBatch
    {
        AccountingAccess::permit($u, 'accounting.reverse');

        $d = Validator::make($input, [
            'date' => 'required|date_format:Y-m-d',
            'reason' => 'required|string|max:2000',
        ])->validate();

        $tid = app(TenantContext::class)->requireId();

        // Check if this batch belongs to a linked COD Supplier Cashbook entry
        if (Schema::hasTable('cashbook_trade_links')) {
            $link = DB::table('cashbook_trade_links')
                ->where('tenant_id', $tid)
                ->where('payment_journal_id', $batchId)
                ->first();
            if ($link) {
                AccountingAccess::branch($u, (int) $link->branch_id);
                if ($link->reversed_at !== null) {
                    throw ValidationException::withMessages(['cashbook' => 'This COD cashbook transaction was already reversed.']);
                }

                return DB::transaction(function () use ($u, $link, $d) {
                    $l = app(AccountingLedger::class);
                    $gross = (string) BigDecimal::of($link->gross_amount)->toScale(2, RoundingMode::HalfUp);
                    $net = (string) BigDecimal::of($link->net_amount)->toScale(2, RoundingMode::HalfUp);
                    $tax = (string) BigDecimal::of($link->tax_amount)->toScale(2, RoundingMode::HalfUp);

                    // Reverse the net economic effect (DR Cash / CR Expense / CR Input VAT) so GL & VAT stay exact
                    $lines = [
                        $l->line((int) $link->cash_account_id, $gross),
                        $l->line((int) $link->offset_account_id, '0', $net),
                    ];
                    if (BigDecimal::of($tax)->isPositive()) {
                        $lines[] = $l->line('tax_receivable', '0', $tax);
                    }

                    $revBatch = $l->system($u, [
                        'book' => $link->book,
                        'branch_id' => (int) $link->branch_id,
                        'date' => $d['date'],
                        'reference' => 'REV-CB-'.$link->id,
                        'description' => $d['reason'],
                        'cashflow' => $link->cashflow ?: 'operating',
                        'source_type' => 'reversal',
                        'source_id' => 'cb_cod_'.$link->id,
                        'lines' => $lines,
                    ]);

                    DB::table('cashbook_trade_links')
                        ->where('id', $link->id)
                        ->update([
                            'reversal_batch_id' => $revBatch->id,
                            'reversed_at' => now(),
                            'updated_at' => now(),
                        ]);

                    return $revBatch;
                }, 3);
            }
        }

        $old = JournalBatch::where('source_type', 'cashbook')->findOrFail($batchId);
        AccountingAccess::branch($u, $old->branch_id);

        $alreadyReversed = JournalBatch::where('source_type', 'reversal')
            ->where('source_id', (string) $old->id)
            ->exists();
        if ($alreadyReversed) {
            throw ValidationException::withMessages(['cashbook' => 'This transaction was already reversed.']);
        }

        return app(AccountingLedger::class)->reverse($u, $old, $d);
    }

    public function transactions(User $u, array $filters = []): array
    {
        AccountingAccess::permit($u, 'accounting.view');
        $book = $filters['book'] ?? AccountingAccess::book();
        $branches = AccountingAccess::branches($u)->get()->keyBy('id');
        $branchIds = $branches->keys()->all();

        $batches = JournalBatch::where('book', $book)
            ->where('source_type', 'cashbook')
            ->whereIn('branch_id', $branchIds)
            ->with(['lines.account'])
            ->latest('id')
            ->limit(200)
            ->get();

        $reversals = JournalBatch::where('book', $book)
            ->where('source_type', 'reversal')
            ->whereIn('source_id', $batches->pluck('id')->map(fn ($id) => (string) $id))
            ->get()
            ->keyBy('source_id');

        $taxMapping = AccountMapping::whereIn('role', ['tax_receivable', 'tax_payable'])->pluck('account_id')->all();
        $tid = app(TenantContext::class)->requireId();
        $allocator = app(DivisionAllocationService::class);
        $divisions = $allocator->divisions($tid)->keyBy('id');
        $batchDivMap = $allocator->resolveForJournalBatches($tid, $batches);

        $rows = $batches->map(function ($batch) use ($branches, $reversals, $taxMapping, $divisions, $batchDivMap) {
            $cashLines = [];
            $offsetLines = [];
            $taxLines = [];

            foreach ($batch->lines as $line) {
                if ($line->account?->is_cash) {
                    $cashLines[] = $line;
                } elseif (in_array($line->account_id, $taxMapping, true)) {
                    $taxLines[] = $line;
                } else {
                    $offsetLines[] = $line;
                }
            }

            $kind = 'payment';
            $cashAccount = null;
            $offsetAccount = null;
            $amount = '0.00';
            $tax = '0.00';

            if (count($cashLines) >= 2) {
                $kind = 'transfer';
                $sender = collect($cashLines)->first(fn ($l) => BigDecimal::of($l->credit)->isPositive());
                $receiver = collect($cashLines)->first(fn ($l) => BigDecimal::of($l->debit)->isPositive());
                $cashAccount = $sender?->account;
                $offsetAccount = $receiver?->account;
                $amount = $sender?->credit ?? '0.00';
            } elseif (count($cashLines) === 1) {
                $cashLine = $cashLines[0];
                $cashAccount = $cashLine->account;
                $offsetAccount = $offsetLines[0]->account ?? null;
                if (BigDecimal::of($cashLine->debit)->isPositive()) {
                    $kind = 'receipt';
                    $amount = $cashLine->debit;
                } else {
                    $kind = 'payment';
                    $amount = $cashLine->credit;
                }
            }

            if (count($taxLines) > 0) {
                $taxLine = $taxLines[0];
                $tax = BigDecimal::of($taxLine->debit)->isPositive() ? $taxLine->debit : $taxLine->credit;
            }

            $reversal = $reversals->get((string) $batch->id);
            $divId = $batchDivMap[(int) $batch->id] ?? null;
            $divObj = $divId !== null ? $divisions->get($divId) : null;

            return [
                'id' => $batch->id,
                'number' => $batch->number,
                'date' => $batch->date,
                'branch_id' => $batch->branch_id,
                'branch_name' => $branches[$batch->branch_id]->name ?? 'Branch',
                'division_id' => $divId,
                'division_code' => $divObj?->code,
                'division_label' => $divObj ? $divObj->code.' · '.$divObj->name : 'Unallocated',
                'kind' => $kind,
                'cash_account_id' => $cashAccount?->id,
                'cash_account_code' => $cashAccount?->code,
                'cash_account_name' => $cashAccount?->name,
                'offset_account_id' => $offsetAccount?->id,
                'offset_account_code' => $offsetAccount?->code,
                'offset_account_name' => $offsetAccount?->name,
                'supplier_id' => null,
                'supplier_name' => null,
                'is_cod_bill' => false,
                'bill_document_id' => null,
                'bill_number' => null,
                'payment_document_id' => null,
                'payment_number' => null,
                'tax_mode' => 'inclusive',
                'amount' => (string) BigDecimal::of($amount)->toScale(2),
                'tax' => (string) BigDecimal::of($tax)->toScale(2),
                'reference' => $batch->reference,
                'description' => $batch->description,
                'cashflow' => $batch->cashflow,
                'is_reversed' => $reversal !== null,
                'reversal_number' => $reversal?->number,
                'reversal_id' => $reversal?->id,
            ];
        })->values()->all();

        // Merge COD Supplier Cashbook Entries from `cashbook_trade_links`
        if (Schema::hasTable('cashbook_trade_links')) {
            $links = DB::table('cashbook_trade_links')
                ->where('tenant_id', $tid)
                ->where('book', $book)
                ->whereIn('branch_id', $branchIds)
                ->orderByDesc('id')
                ->limit(200)
                ->get();

            if ($links->isNotEmpty()) {
                $suppliers = Supplier::whereIn('id', $links->pluck('supplier_id')->unique())->get()->keyBy('id');
                $accounts = ChartAccount::whereIn('id', $links->pluck('cash_account_id')->merge($links->pluck('offset_account_id'))->unique())->get()->keyBy('id');
                $docs = TradeDocument::whereIn('id', $links->pluck('bill_document_id')->merge($links->pluck('payment_document_id'))->unique())->get(['id', 'number'])->keyBy('id');
                $revBatches = JournalBatch::whereIn('id', $links->pluck('reversal_batch_id')->filter()->unique())->get(['id', 'number'])->keyBy('id');

                foreach ($links as $lk) {
                    $cashAcc = $accounts->get($lk->cash_account_id);
                    $offAcc = $accounts->get($lk->offset_account_id);
                    $sup = $suppliers->get($lk->supplier_id);
                    $billDoc = $docs->get($lk->bill_document_id);
                    $payDoc = $docs->get($lk->payment_document_id);
                    $rev = $lk->reversal_batch_id ? $revBatches->get($lk->reversal_batch_id) : null;
                    $divObj = $lk->division_id !== null ? $divisions->get($lk->division_id) : null;

                    $rows[] = [
                        'id' => (int) ($lk->payment_journal_id ?: $lk->id),
                        'number' => $payDoc?->number ?? ('COD-'.$lk->id),
                        'date' => (string) $lk->date,
                        'branch_id' => (int) $lk->branch_id,
                        'branch_name' => $branches[$lk->branch_id]->name ?? 'Branch',
                        'division_id' => $lk->division_id ? (int) $lk->division_id : null,
                        'division_code' => $divObj?->code,
                        'division_label' => $divObj ? $divObj->code.' · '.$divObj->name : 'Unallocated',
                        'kind' => 'payment',
                        'cash_account_id' => $cashAcc?->id,
                        'cash_account_code' => $cashAcc?->code,
                        'cash_account_name' => $cashAcc?->name,
                        'offset_account_id' => $offAcc?->id,
                        'offset_account_code' => $offAcc?->code,
                        'offset_account_name' => $offAcc?->name,
                        'supplier_id' => (int) $lk->supplier_id,
                        'supplier_name' => $sup?->name,
                        'is_cod_bill' => true,
                        'bill_document_id' => (int) $lk->bill_document_id,
                        'bill_number' => $billDoc?->number,
                        'payment_document_id' => (int) $lk->payment_document_id,
                        'payment_number' => $payDoc?->number,
                        'tax_mode' => $lk->tax_mode ?: 'inclusive',
                        'amount' => (string) BigDecimal::of($lk->gross_amount)->toScale(2, RoundingMode::HalfUp),
                        'tax' => (string) BigDecimal::of($lk->tax_amount)->toScale(2, RoundingMode::HalfUp),
                        'reference' => (string) ($lk->reference ?? ''),
                        'description' => (string) ($lk->description ?? ''),
                        'cashflow' => (string) ($lk->cashflow ?? 'operating'),
                        'is_reversed' => $lk->reversed_at !== null,
                        'reversal_number' => $rev?->number,
                        'reversal_id' => $rev?->id,
                    ];
                }
            }
        }

        usort($rows, fn ($a, $b) => strcmp($b['date'], $a['date']) ?: ($b['id'] <=> $a['id']));

        return array_slice($rows, 0, 200);
    }
}
