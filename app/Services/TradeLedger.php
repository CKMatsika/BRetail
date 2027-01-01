<?php

namespace App\Services;

use App\Models\AccountMapping;
use App\Models\ChartAccount;
use App\Models\CustomerCredit;
use App\Models\PosCustomer;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\TenantModule;
use App\Models\TradeAllocation;
use App\Models\TradeDocument;
use App\Models\User;
use App\Models\Warehouse;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class TradeLedger
{
    public function assertBranchClosable(int $branch): void
    {
        app(PhaseSixAccess::class)->branchClosable($branch);
        $warehouses = Warehouse::where('branch_id', $branch)->pluck('id');
        if (PurchaseOrder::whereIn('warehouse_id', $warehouses)->whereIn('status', ['draft', 'approved', 'partially_received'])->exists()) {
            self::fail('Finish or cancel purchase orders before deactivating this branch.');
        }
        foreach (TradeDocument::whereIn('warehouse_id', $warehouses)->whereIn('kind', ['bill', 'invoice', 'opening_payable', 'opening_receivable'])->get() as $doc) {
            if (BigDecimal::of($this->outstanding($doc))->isPositive()) {
                self::fail('Settle supplier and customer balances before deactivating this branch.');
            }
        }
        foreach (TradeDocument::whereIn('warehouse_id', $warehouses)->where('kind', 'receipt')->get() as $receipt) {
            $lineKey = fn ($item) => ! empty($item['variant_id']) ? 'v_'.$item['variant_id'] : (! empty($item['account_id']) ? 'a_'.$item['account_id'] : '');
            $billed = [];
            foreach (TradeDocument::where('kind', 'bill')->where('parent_id', $receipt->id)->get() as $bill) {
                foreach ($bill->items as $item) {
                    $k = $lineKey($item);
                    $billed[$k] = (string) BigDecimal::of($billed[$k] ?? '0')->plus($item['quantity']);
                }
            }
            foreach ($receipt->items as $item) {
                $k = $lineKey($item);
                if (BigDecimal::of($item['quantity'])->isGreaterThan($billed[$k] ?? '0')) {
                    self::fail('Match outstanding goods receipts to supplier bills before deactivating this branch.');
                }
            }
        }
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['document' => $message]);
    }

    public function lock(User $u, string $permission): void
    {
        AccountingAccess::lock($u, $permission);
        $module = str_starts_with($permission, 'purchasing.') ? 'purchasing' : 'sales';
        abort_unless(TenantModule::where('key', $module)->where('enabled', true)->exists(), 403);
        AccountingAccess::setting();
    }

    public function existing(string $request, array $payload): ?TradeDocument
    {
        $old = TradeDocument::where('request_id', $request)->first();
        if ($old && ! hash_equals($old->payload_hash, PosMath::hash($payload))) {
            self::fail('Request ID was already used with different data.');
        }

        return $old;
    }

    public function date(string $date): void
    {
        if ($date > AccountingLedger::today()) {
            self::fail('Business documents cannot be future dated.');
        }
    }

    public function document(User $u, string $kind, array $d, array $items, string $net, string $tax, string $total, array $payload): TradeDocument
    {
        $this->date($d['date']);
        $w = InventoryAccess::warehouse($u, $d['warehouse_id']);
        $n = (TradeDocument::max('id') ?? 0) + 1;

        return TradeDocument::create([...$d, 'kind' => $kind, 'number' => strtoupper($kind).'-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT), 'book' => $d['book'] ?? AccountingAccess::book(), 'actor_id' => $u->id, 'items' => $items, 'net' => $net, 'tax' => $tax, 'total' => $total, 'payload_hash' => PosMath::hash($payload), 'created_at' => now()]);
    }

    public function post(User $u, TradeDocument $d, array $lines, string $cashflow = 'none'): void
    {
        app(AccountingLedger::class)->system($u, ['book' => $d->book, 'branch_id' => Warehouse::findOrFail($d->warehouse_id)->branch_id, 'date' => $d->date, 'reference' => $d->kind === 'invoice_reversal' ? $d->reference : $d->display_number, 'description' => $d->kind.' '.$d->party_name, 'source_type' => 'trade_'.$d->kind, 'source_id' => (string) $d->id, 'cashflow' => $cashflow, 'lines' => $lines]);
        Audit::record('trade.'.$d->kind.'_posted', (string) $d->id);
    }

    public function outstanding(TradeDocument $d): string
    {
        return (string) BigDecimal::of($d->total)->minus(PosMath::sum(TradeAllocation::where('target_id', $d->id)->pluck('amount'), 4))->toScale(4);
    }

    public function unallocatedCredit(TradeDocument $receipt): string
    {
        return (string) BigDecimal::of($receipt->total)->minus(PosMath::sum(TradeAllocation::where('document_id', $receipt->id)->pluck('amount'), 4))->toScale(4);
    }

    public function accrual(): ChartAccount
    {
        if (AccountMapping::where('role', 'receipt_accrual')->exists()) {
            return app(AccountingLedger::class)->account('receipt_accrual');
        }
        $code = '2050';
        while (ChartAccount::where('code', $code)->exists()) {
            $code .= 'R';
        }
        $a = ChartAccount::create(['code' => $code, 'name' => 'Goods received not invoiced', 'type' => 'liability', 'report_group' => 'Current liabilities', 'is_cash' => false, 'active' => true]);
        AccountMapping::create(['role' => 'receipt_accrual', 'account_id' => $a->id]);

        return $a;
    }

    public function advanceAccount(): ChartAccount
    {
        if (AccountMapping::where('role', 'customer_advances')->exists()) {
            return app(AccountingLedger::class)->account('customer_advances');
        }
        $code = '2060';
        while (ChartAccount::where('code', $code)->exists()) {
            $code .= 'A';
        }
        $a = ChartAccount::create([
            'code' => $code,
            'name' => 'Customer advance payments',
            'type' => 'liability',
            'report_group' => 'Current liabilities',
            'is_cash' => false,
            'active' => true,
        ]);
        AccountMapping::create(['role' => 'customer_advances', 'account_id' => $a->id]);

        return $a;
    }

    public function advanceReceipt(User $u, array $input): TradeDocument
    {
        return DB::transaction(function () use ($u, $input) {
            $this->lock($u, 'sales.receive');
            $d = Validator::make($input, [
                'request_id' => 'required|uuid',
                'warehouse_id' => 'required|integer',
                'customer_id' => 'required|integer',
                'account_id' => 'required|integer',
                'date' => 'required|date_format:Y-m-d',
                'amount' => ['required', 'string', PosMath::MONEY],
                'reference' => 'required|string|max:100',
                'quote_id' => 'nullable|integer',
                'notes' => 'nullable|string|max:1000',
            ])->validate();

            if ($old = $this->existing($d['request_id'], $d)) {
                return $old;
            }

            InventoryAccess::warehouse($u, (int) $d['warehouse_id']);
            $this->date($d['date']);
            $customer = PosCustomer::findOrFail((int) $d['customer_id']);

            $parentId = null;
            if (! empty($d['quote_id'])) {
                $quote = TradeDocument::where('kind', 'quote')->findOrFail((int) $d['quote_id']);
                if ($quote->customer_id !== $customer->id || $quote->book !== AccountingAccess::book() || $quote->isDeleted()) {
                    self::fail('Selected quotation does not match this customer or operating book.');
                }
                $parentId = $quote->id;
            }

            $amount = BigDecimal::of($d['amount']);
            if (! $amount->isPositive()) {
                self::fail('Receipt amount must be greater than zero.');
            }

            $a = ChartAccount::findOrFail((int) $d['account_id']);
            $l = app(AccountingLedger::class);
            if (! $a->active || ! $a->is_cash || $a->id === $l->account('cash')->id) {
                self::fail('Choose an active bank, mobile or safe account.');
            }

            $advance = $this->advanceAccount();
            $doc = $this->document(
                $u,
                'customer_receipt',
                [
                    'request_id' => $d['request_id'],
                    'date' => $d['date'],
                    'reference' => trim($d['reference']),
                    'notes' => ! empty($d['notes']) ? trim($d['notes']) : null,
                    'warehouse_id' => (int) $d['warehouse_id'],
                    'customer_id' => $customer->id,
                    'parent_id' => $parentId,
                    'party_name' => $customer->name,
                ],
                [],
                (string) $amount,
                '0',
                (string) $amount,
                $d
            );

            $this->post(
                $u,
                $doc,
                [$l->line($a->id, (string) $amount), $l->line($advance->id, '0', (string) $amount)],
                'operating'
            );

            Audit::record('sales.advance_receipt_posted', (string) $doc->id, [
                'customer_id' => $customer->id,
                'quote_id' => $parentId,
                'amount' => (string) $amount,
            ]);

            return $doc;
        }, 3);
    }

    public function credit(User $u, array $input): CustomerCredit
    {
        return DB::transaction(function () use ($u, $input) {
            $this->lock($u, 'sales.configure');
            $d = Validator::make($input, ['customer_id' => 'required|integer', 'credit_limit' => ['required', 'string', PosMath::MONEY], 'terms_days' => 'required|integer|min:0|max:365', 'active' => 'required|boolean'])->validate();
            PosCustomer::findOrFail($d['customer_id']);
            abort_unless($u->role->company_wide, 403, 'Credit limits require company-wide authority.');
            $c = CustomerCredit::updateOrCreate(['customer_id' => $d['customer_id']], $d);
            Audit::record('sales.credit_configured', (string) $c->id);

            return $c;
        });
    }

    public function settle(User $u, int $id, array $input): TradeDocument
    {
        return DB::transaction(function () use ($u, $id, $input) {
            $target = TradeDocument::findOrFail($id);
            $purchase = in_array($target->kind, ['bill', 'opening_payable'], true);
            $this->lock($u, $purchase ? 'purchasing.pay' : 'sales.receive');
            $target->refresh();
            if (isset($input['foreign_account_id'])) {
                return app(ForeignTradeSettlement::class)->settle($u, $target, $input);
            }
            if (! in_array($target->kind, ['bill', 'invoice', 'opening_payable', 'opening_receivable'], true)) {
                self::fail('Choose a supplier bill or customer invoice.');
            }InventoryAccess::warehouse($u, $target->warehouse_id);
            $d = Validator::make($input, ['request_id' => 'required|uuid', 'date' => 'required|date_format:Y-m-d', 'amount' => ['required', 'string', PosMath::MONEY], 'account_id' => 'required|integer', 'reference' => 'required|string|max:100', 'allow_overdraft' => 'sometimes|boolean'])->validate();
            $payload = [...$d, 'target_id' => $id];
            if ($old = $this->existing($d['request_id'], $payload)) {
                return $old;
            }
            if ($d['date'] < $target->date || $target->book !== AccountingAccess::book()) {
                self::fail('Settlement must follow the original document in its operating book.');
            }if ($target->currency_snapshot) {
                self::fail('Settle foreign-denominated documents in their original currency.');
            }
            $amount = BigDecimal::of($d['amount']);
            $outstanding = BigDecimal::of($this->outstanding($target));
            if (! $amount->isPositive() || ! $outstanding->isPositive()) {
                self::fail('Settlement exceeds the outstanding amount.');
            }
            if ($purchase && $amount->isGreaterThan($outstanding)) {
                self::fail('Settlement exceeds the outstanding amount.');
            }
            $applied = $amount->isGreaterThan($outstanding) ? $outstanding : $amount;
            $excess = $amount->minus($applied);

            $a = ChartAccount::findOrFail($d['account_id']);
            $l = app(AccountingLedger::class);
            if (! $a->active || ! $a->is_cash || $a->id === $l->account('cash')->id) {
                self::fail('Choose an active bank, mobile or safe account.');
            }$w = Warehouse::findOrFail($target->warehouse_id);
            if ($purchase && empty($d['allow_overdraft']) && BigDecimal::of($l->balance($a->id, $target->book, $w->branch_id, $d['date']))->isLessThan($amount)) {
                $balOnDate = BigDecimal::of($l->balance($a->id, $target->book, $w->branch_id, $d['date']))->toScale(2);
                self::fail('Insufficient recorded funds on '.$d['date'].' (Balance on that date: '.$balOnDate.'). Tick "Bypass balance check" when backfilling historical entries out of order.');
            }
            $doc = $this->document($u, $purchase ? 'supplier_payment' : 'customer_receipt', [...collect($d)->except('amount', 'account_id')->all(), 'warehouse_id' => $target->warehouse_id, 'supplier_id' => $target->supplier_id, 'customer_id' => $target->customer_id, 'parent_id' => $target->id, 'party_name' => $target->party_name], [], (string) $amount, '0', (string) $amount, $payload);
            TradeAllocation::create(['document_id' => $doc->id, 'target_id' => $target->id, 'amount' => (string) $applied]);

            if ($purchase) {
                $lines = [$l->line('payable', (string) $amount), $l->line($a->id, '0', (string) $amount)];
            } elseif ($excess->isPositive()) {
                $advance = $this->advanceAccount();
                $lines = [
                    $l->line($a->id, (string) $amount),
                    $l->line('receivable', '0', (string) $applied),
                    $l->line($advance->id, '0', (string) $excess),
                ];
            } else {
                $lines = [$l->line($a->id, (string) $amount), $l->line('receivable', '0', (string) $amount)];
            }
            $this->post($u, $doc, $lines, 'operating');

            return $doc;
        }, 3);
    }

    /**
     * Allocate remaining unallocated credit from a customer overpayment or advance receipt
     * to another outstanding invoice for that same customer.
     */
    public function allocateReceipt(User $u, int $receiptId, array $input): array
    {
        return DB::transaction(function () use ($u, $receiptId, $input) {
            $this->lock($u, 'sales.receive');
            $receipt = TradeDocument::where('kind', 'customer_receipt')->findOrFail($receiptId);
            $d = Validator::make($input, [
                'target_id' => 'required|integer',
                'amount' => ['required', 'string', PosMath::MONEY],
                'date' => 'nullable|date_format:Y-m-d',
            ])->validate();

            $target = TradeDocument::whereIn('kind', ['invoice', 'opening_receivable'])->findOrFail((int) $d['target_id']);
            if ($target->customer_id !== $receipt->customer_id || $target->book !== $receipt->book) {
                self::fail('Selected invoice does not belong to this customer or operating book.');
            }
            InventoryAccess::warehouse($u, $target->warehouse_id);

            $available = BigDecimal::of($this->unallocatedCredit($receipt));
            $outstanding = BigDecimal::of($this->outstanding($target));
            $alloc = BigDecimal::of($d['amount']);

            if (! $alloc->isPositive()) {
                self::fail('Allocation amount must be greater than zero.');
            }
            if ($alloc->isGreaterThan($available)) {
                self::fail('Allocation exceeds the remaining unallocated credit on this receipt.');
            }
            if ($alloc->isGreaterThan($outstanding)) {
                self::fail('Allocation exceeds the outstanding balance of the selected invoice.');
            }

            $allocation = TradeAllocation::create([
                'document_id' => $receipt->id,
                'target_id' => $target->id,
                'amount' => (string) $alloc->toScale(4),
            ]);

            $l = app(AccountingLedger::class);
            $advance = $this->advanceAccount();
            $allocDate = $d['date'] ?? AccountingLedger::today();
            $this->date($allocDate);

            $l->system($u, [
                'book' => $receipt->book,
                'branch_id' => Warehouse::findOrFail($target->warehouse_id)->branch_id,
                'date' => $allocDate,
                'reference' => $receipt->display_number,
                'description' => "Credit allocation {$receipt->display_number} -> {$target->display_number} ({$receipt->party_name})",
                'source_type' => 'trade_credit_allocation',
                'source_id' => (string) $allocation->id,
                'cashflow' => 'none',
                'lines' => [
                    $l->line($advance->id, (string) $alloc),
                    $l->line('receivable', '0', (string) $alloc),
                ],
            ]);

            Audit::record('sales.credit_allocated', (string) $allocation->id, [
                'receipt_id' => $receipt->id,
                'target_id' => $target->id,
                'amount' => (string) $alloc,
            ]);

            return [
                'allocation_id' => $allocation->id,
                'receipt_unallocated' => $this->unallocatedCredit($receipt),
                'invoice_outstanding' => $this->outstanding($target),
            ];
        }, 3);
    }

    public function opening(User $u, array $input): TradeDocument
    {
        return DB::transaction(function () use ($u, $input) {
            $d = Validator::make($input, ['request_id' => 'required|uuid', 'kind' => 'required|in:opening_payable,opening_receivable', 'warehouse_id' => 'required|integer', 'party_id' => 'required|integer', 'date' => 'required|date_format:Y-m-d', 'due_on' => 'required|date_format:Y-m-d|after_or_equal:date', 'reference' => 'required|string|max:100', 'amount' => ['required', 'string', PosMath::MONEY]])->validate();
            $purchase = $d['kind'] === 'opening_payable';
            $this->lock($u, $purchase ? 'purchasing.bill' : 'sales.configure');
            abort_unless($u->role->company_wide, 403);
            if ($old = $this->existing($d['request_id'], $d)) {
                return $old;
            }$w = InventoryAccess::warehouse($u, $d['warehouse_id']);
            $role = $purchase ? 'payable' : 'receivable';
            $l = app(AccountingLedger::class);
            $book = AccountingAccess::book();
            $balance = BigDecimal::of($l->balance($l->account($role)->id, $book, $w->branch_id));
            if ($purchase) {
                $balance = $balance->negated();
            }$sub = BigDecimal::zero();
            foreach (TradeDocument::where('book', $book)->whereIn('kind', $purchase ? ['bill', 'opening_payable'] : ['invoice', 'opening_receivable'])->whereIn('warehouse_id', Warehouse::where('branch_id', $w->branch_id)->select('id'))->get() as $doc) {
                $sub = $sub->plus($this->outstanding($doc));
            }$amount = BigDecimal::of($d['amount']);
            if (! $amount->isPositive() || $amount->isGreaterThan($balance->minus($sub))) {
                self::fail('Opening allocation exceeds unallocated control-account balance.');
            }$party = $purchase ? Supplier::findOrFail($d['party_id']) : PosCustomer::findOrFail($d['party_id']);
            $doc = $this->document($u, $d['kind'], [...collect($d)->except('kind', 'party_id', 'amount')->all(), $purchase ? 'supplier_id' : 'customer_id' => $party->id, 'party_name' => $party->name], [], (string) $amount, '0', (string) $amount, $d);
            Audit::record('trade.opening_allocated', (string) $doc->id);

            return $doc;
        });
    }

    public function report(User $u): array
    {
        return app(TradeAging::class)->run($u);
    }
}
