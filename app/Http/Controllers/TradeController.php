<?php

namespace App\Http\Controllers;

use App\Models\AccountingSetting;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\Currency;
use App\Models\CustomerCredit;
use App\Models\ForeignAccount;
use App\Models\PosCustomer;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\TenantModule;
use App\Models\TradeDocument;
use App\Models\Warehouse;
use App\Services\AccountingAccess;
use App\Services\AccountingLedger;
use App\Services\InventoryAccess;
use App\Services\PurchaseOrders;
use App\Services\Suppliers;
use App\Services\TradeCurrency;
use App\Services\TradeLedger;
use App\Services\TradePurchasing;
use App\Services\TradeSales;
use App\Mail\TradeDocumentMail;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;

final class TradeController
{
    private function allowed(Request $r, string $module): bool
    {
        return TenantModule::where('key', $module)->where('enabled', true)->exists() && $r->user()->canDo($module.'.view');
    }

    public function data(Request $r): array
    {
        $purchase = $this->allowed($r, 'purchasing');
        $sales = $this->allowed($r, 'sales');
        abort_unless($purchase || $sales, 403);
        $w = InventoryAccess::warehouses($r->user())->get();
        $book = AccountingAccess::book();
        $kinds = [];
        if ($purchase) {
            $kinds = [...$kinds, 'receipt', 'bill', 'supplier_payment', 'opening_payable'];
        }if ($sales) {
            $kinds = [...$kinds, 'quote', 'invoice', 'customer_receipt', 'credit_return', 'opening_receivable'];
        }$t = app(TradeLedger::class);
        $documents = TradeDocument::current()->whereIn('warehouse_id', $w->pluck('id'))->where('book', $book)->whereIn('kind', $kinds)->latest('id')->limit(200)->get();
        $closedQuotes = TradeDocument::whereIn('parent_id', $documents->where('kind', 'quote')->pluck('id'))->whereIn('kind', ['quote', 'invoice'])->pluck('parent_id')->flip();
        $archivedQuotes = \Illuminate\Support\Facades\Schema::hasTable('trade_document_archives')
            ? \App\Models\TradeDocumentArchive::whereIn('document_id', $documents->where('kind', 'quote')->pluck('id'))->pluck('document_id')->flip()
            : collect();
        $allocator = app(\App\Services\DivisionAllocationService::class);
        $tid = app(\App\Services\TenantContext::class)->requireId();
        $divisions = $allocator->divisions($tid);
        $docDivMap = $allocator->resolveForDocuments($tid, $documents);
        $orders = $purchase ? PurchaseOrder::whereIn('warehouse_id', $w->pluck('id'))->where('book', $book)->latest('id')->limit(200)->get() : collect();
        $orderDivMap = $purchase ? $allocator->resolveForOrders($tid, $orders) : [];
        $orders = $orders->map(function ($o) use ($orderDivMap) {
            $meta = $orderDivMap[(int) $o->id] ?? ['division_id' => null, 'division_code' => null, 'division_label' => 'Unallocated'];

            return [...$o->toArray(), ...$meta];
        });
        $documents = $documents->map(function ($d) use ($closedQuotes, $archivedQuotes, $t, $docDivMap) {
            $divMeta = $docDivMap[(int) $d->id] ?? ['division_id' => null, 'division_code' => null, 'division_label' => 'Unallocated'];

            return [...app(\App\Services\TradeDocuments::class)->present($d), ...$divMeta, 'quote_closed' => $d->kind === 'quote' && $closedQuotes->has($d->id), 'quote_archived' => $d->kind === 'quote' && $archivedQuotes->has($d->id), 'original_outstanding' => $d->currency_snapshot && in_array($d->kind, ['invoice', 'bill']) ? app(TradeCurrency::class)->outstandingOriginal($d) : null, 'outstanding' => in_array($d->kind, ['bill', 'invoice', 'opening_payable', 'opening_receivable']) ? $t->outstanding($d) : null, 'unallocated_credit' => $d->kind === 'customer_receipt' ? $t->unallocatedCredit($d) : null];
        });

        $company = Company::firstOrFail();

        return ['company_logo_url' => $company->logo_url, 'divisions' => $divisions, 'allow_direct_invoice_without_quote' => (bool) ($company->settings['allow_direct_invoice_without_quote'] ?? true), 'allow_direct_grv_without_po' => (bool) ($company->settings['allow_direct_grv_without_po'] ?? true), 'book' => $book, 'today' => AccountingLedger::today(), 'currencies' => TenantModule::where('key', 'currencies')->where('enabled', true)->exists() ? Currency::where('active', true)->get(['code', 'name']) : [], 'currency' => AccountingAccess::setting()->currency, 'purchasing' => $purchase, 'sales' => $sales, 'warehouses' => $w, 'suppliers' => $purchase ? Supplier::orderBy('name')->get() : [], 'customers' => $sales ? PosCustomer::orderBy('name')->get(['id', 'name', 'email', 'phone', 'address']) : [], 'credits' => $sales && $r->user()->canDo('sales.configure') ? CustomerCredit::get() : [], 'orders' => $orders, 'documents' => $documents, 'variants' => ProductVariant::with('product:id,name,item_type')->where('active', true)->get(['id', 'product_id', 'name', 'sku', 'selling_price']), 'foreign_accounts' => TenantModule::where('key', 'currencies')->where('enabled', true)->exists() && $r->user()->canDo('currencies.post') ? ForeignAccount::whereIn('branch_id', $w->pluck('branch_id'))->whereIn('kind', ['bank', 'safe', 'mobile'])->get()->map(fn ($a) => [...$a->only('id', 'branch_id', 'name'), 'currency' => Currency::findOrFail($a->currency_id)->code]) : [], 'cash_accounts' => ChartAccount::whereNotIn('id', ForeignAccount::select('account_id'))->where('active', true)->where('is_cash', true)->get(['id', 'code', 'name']), 'accounts' => ChartAccount::where('active', true)->where('is_cash', false)->orderBy('code')->get(['id', 'code', 'name', 'type', 'report_group']), 'report' => $t->report($r->user())];
    }

    public function page(Request $r)
    {
        if (! AccountingSetting::query()->exists()) {
            return redirect('/accounting')->with('success', 'Initialize the accounting chart and period before using sales, purchasing or back office.');
        }

        $c = Company::firstOrFail();

        return Inertia::render('Workspace', ['section' => $r->route('section'), 'trade' => $this->data($r), 'user' => $r->user()->only('id', 'name', 'email'), 'role' => $r->user()->role->name, 'permissions' => $r->user()->role->permissions, 'company' => [...$c->only('name', 'industry', 'base_currency', 'accepted_currencies', 'logo_url'), 'settings' => []], 'branches' => AccountingAccess::branches($r->user())->with('warehouses')->get(), 'modules' => TenantModule::get()->map(fn ($m) => [...$m->toArray(), ...config('modules.'.$m->key)])]);
    }

    public function index(Request $r)
    {
        return ['data' => $this->data($r)];
    }

    public function action(Request $r, string $action, ?string $id = null)
    {
        $u = $r->user();
        $d = $r->all();
        $result = match ($action) {
            'suppliers' => app(Suppliers::class)->save($u, $d, $id ? (int) $id : null),'orders' => app(PurchaseOrders::class)->create($u, $d),'approve','cancel' => app(PurchaseOrders::class)->transition($u, (int) $id, $action),'receipts' => app(TradePurchasing::class)->receive($u, (int) $id, $d),'direct-receipts' => app(TradePurchasing::class)->directReceipt($u, $d),'bills' => app(TradePurchasing::class)->bill($u, (int) $id, $d),'direct-bills' => app(TradePurchasing::class)->directBill($u, $d),'customers' => app(\App\Services\Customers::class)->save($u, $d, $id ? (int) $id : null),'credits' => app(TradeLedger::class)->credit($u, $d),'quote-preview' => app(TradeSales::class)->quote($u, $d, $id ? (int) $id : null, true),'quotes' => app(TradeSales::class)->quote($u, $d, $id ? (int) $id : null),'invoice-preview' => app(\App\Services\TradeInvoiceEdits::class)->amend($u, (int) $id, $d, true),'invoice-edits' => app(\App\Services\TradeInvoiceEdits::class)->amend($u, (int) $id, $d),'invoice-details' => app(\App\Services\TradeInvoiceEdits::class)->details($u, (int) $id, $d),'invoice-division' => app(\App\Services\TradeInvoiceEdits::class)->reallocateDivision($u, (int) $id, $d),'invoices' => app(TradeSales::class)->invoice($u, (int) $id, $d),'direct-invoices' => app(TradeSales::class)->directInvoice($u, $d),'settlements' => app(TradeLedger::class)->settle($u, (int) $id, $d),'advance-receipts' => app(TradeLedger::class)->advanceReceipt($u, $d),'allocate-receipt' => app(TradeLedger::class)->allocateReceipt($u, (int) $id, $d),'returns' => app(TradeSales::class)->creditReturn($u, (int) $id, $d),'openings' => app(TradeLedger::class)->opening($u, $d),default => abort(404)
        };

        $message = match (true) {
            $action === 'quote-preview' => 'Preview calculated.',
            $action === 'invoice-division' && is_array($result) => "Division updated ({$result['synced_journals']} GL journal(s) synced"
                .($result['cascaded_payments'] > 0 ? ", {$result['cascaded_payments']} exclusive payment(s)/credit(s) moved" : '')
                .') — all payments and financial amounts remain intact.'
                .(! empty($result['skipped_shared_payments']) ? ' Shared payment(s) '.implode(', ', $result['skipped_shared_payments']).' left unchanged.' : ''),
            default => 'Saved successfully.',
        };

        return ['data' => $result instanceof TradeDocument ? app(\App\Services\TradeDocuments::class)->present($result) : $result, 'message' => $message];
    }

    public function customer(Request $r, string $id)
    {
        abort_unless($this->allowed($r, 'sales'), 403);

        return ['data' => PosCustomer::findOrFail($id)->only('id', 'name', 'email', 'phone', 'address')];
    }

    public function updateCustomer(Request $r, string $id)
    {
        return ['data' => app(\App\Services\Customers::class)->save($r->user(), $r->all(), (int) $id), 'message' => 'Customer updated.'];
    }

    public function deleteCustomer(Request $r, string $id)
    {
        app(\App\Services\Customers::class)->delete($r->user(), (int) $id);

        return response()->json(['message' => 'Customer deleted.']);
    }

    public function deleteQuote(Request $r, string $id)
    {
        abort_unless($this->allowed($r, 'sales'), 403);
        app(TradeSales::class)->deleteQuote($r->user(), (int) $id, $r->input('reason'));

        return response()->json(['message' => 'Quotation deleted successfully.']);
    }

    public function archiveQuote(Request $r, string $id)
    {
        abort_unless($this->allowed($r, 'sales'), 403);
        app(TradeSales::class)->archiveQuote($r->user(), (int) $id, $r->input('reason'));

        return response()->json(['message' => 'Quotation archived.']);
    }

    public function unarchiveQuote(Request $r, string $id)
    {
        abort_unless($this->allowed($r, 'sales'), 403);
        app(TradeSales::class)->unarchiveQuote($r->user(), (int) $id);

        return response()->json(['message' => 'Quotation restored to active quotations.']);
    }

    public function history(Request $r, string $id)
    {
        abort_unless($this->allowed($r, 'sales'), 403);
        $doc = TradeDocument::whereIn('kind', ['quote', 'invoice'])->findOrFail($id);
        $versions = $doc->versions();
        foreach ($versions as $version) {
            InventoryAccess::warehouse($r->user(), $version->warehouse_id);
        }

        return ['data' => array_map(fn ($version) => app(\App\Services\TradeDocuments::class)->present($version), $versions), 'details' => \App\Models\TradeDocumentDetail::where('document_id', $doc->id)->latest('id')->get(['reference', 'notes', 'created_at'])];
    }

    public function print(Request $r, string $kind, string $id)
    {
        $doc = $kind === 'order' ? PurchaseOrder::findOrFail($id) : TradeDocument::findOrFail($id);
        abort_if($doc instanceof TradeDocument && $doc->isDeleted(), 404);
        $purchase = $kind === 'order' || in_array($doc->kind, ['receipt', 'bill', 'supplier_payment', 'opening_payable']);
        abort_unless($this->allowed($r, $purchase ? 'purchasing' : 'sales'), 403);
        AccountingAccess::branch($r->user(), Warehouse::findOrFail($doc->warehouse_id)->branch_id);

        $outstanding = '0.00';
        $isPaid = false;
        $canPayOnline = false;

        if ($doc instanceof TradeDocument) {
            $ledger = app(\App\Services\TradeLedger::class);
            $outstanding = in_array($doc->kind, ['invoice', 'opening_receivable'], true)
                ? (string) \Brick\Math\BigDecimal::of($ledger->outstanding($doc))
                : (string) \Brick\Math\BigDecimal::of($doc->total);

            $isPaid = in_array($doc->kind, ['invoice', 'opening_receivable'], true) && \Brick\Math\BigDecimal::of($outstanding)->isLessThanOrEqualTo(0);
            $canPayOnline = ! $isPaid && in_array($doc->kind, ['invoice', 'quote'], true) && \Brick\Math\BigDecimal::of($outstanding)->isPositive();
        }

        return view('trade.document', [
            'document' => $doc instanceof TradeDocument ? app(\App\Services\TradeDocuments::class)->present($doc) : $doc->toArray(),
            'company' => Company::firstOrFail(),
            'kind' => $kind === 'order' ? 'Purchase order' : str_replace('_', ' ', $doc->kind),
            'outstanding' => $outstanding,
            'is_paid' => $isPaid,
            'can_pay_online' => $canPayOnline,
        ]);
    }

    public function download(Request $r, string $kind, string $id)
    {
        $doc = $kind === 'order' ? PurchaseOrder::findOrFail($id) : TradeDocument::findOrFail($id);
        abort_if($doc instanceof TradeDocument && $doc->isDeleted(), 404);
        $purchase = $kind === 'order' || in_array($doc->kind, ['receipt', 'bill', 'supplier_payment', 'opening_payable']);
        abort_unless($this->allowed($r, $purchase ? 'purchasing' : 'sales'), 403);
        AccountingAccess::branch($r->user(), Warehouse::findOrFail($doc->warehouse_id)->branch_id);

        $outstanding = '0.00';
        $isPaid = false;
        $canPayOnline = false;
        if ($doc instanceof TradeDocument) {
            $outstanding = in_array($doc->kind, ['invoice', 'opening_receivable'], true)
                ? (string) \Brick\Math\BigDecimal::of(app(\App\Services\TradeLedger::class)->outstanding($doc))
                : (string) \Brick\Math\BigDecimal::of($doc->total);
            $isPaid = in_array($doc->kind, ['invoice', 'opening_receivable'], true) && \Brick\Math\BigDecimal::of($outstanding)->isLessThanOrEqualTo(0);
            $canPayOnline = ! $isPaid && in_array($doc->kind, ['invoice', 'quote'], true) && \Brick\Math\BigDecimal::of($outstanding)->isPositive();
        }

        return $this->pdfResponse($doc, $kind, Company::firstOrFail(), $outstanding, $isPaid, $canPayOnline);
    }

    public function downloadPublicDocument(Request $r, string $id)
    {
        abort_unless($r->hasValidSignature() || auth()->check(), 403, 'This secure link is invalid or has expired.');

        $doc = TradeDocument::withoutGlobalScopes()->findOrFail($id);
        abort_if($doc->isDeleted(), 404);
        app(\App\Services\TenantContext::class)->id = $doc->tenant_id;
        $company = Company::withoutGlobalScopes()->where('tenant_id', $doc->tenant_id)->firstOrFail();
        $outstanding = in_array($doc->kind, ['invoice', 'opening_receivable'], true)
            ? (string) \Brick\Math\BigDecimal::of(app(\App\Services\TradeLedger::class)->outstanding($doc))
            : (string) \Brick\Math\BigDecimal::of($doc->total);
        $isPaid = in_array($doc->kind, ['invoice', 'opening_receivable'], true) && \Brick\Math\BigDecimal::of($outstanding)->isLessThanOrEqualTo(0);
        $canPayOnline = ! $isPaid && in_array($doc->kind, ['invoice', 'quote'], true) && \Brick\Math\BigDecimal::of($outstanding)->isPositive();

        return $this->pdfResponse($doc, 'document', $company, $outstanding, $isPaid, $canPayOnline, true);
    }

    private function pdfResponse(TradeDocument|PurchaseOrder $doc, string $kind, Company $company, string $outstanding, bool $isPaid, bool $canPayOnline, bool $public = false)
    {
        $document = $doc instanceof TradeDocument ? app(\App\Services\TradeDocuments::class)->present($doc) : $doc->toArray();
        $label = $kind === 'order' ? 'Purchase order' : str_replace('_', ' ', $doc->kind);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('trade.document', [
            'document' => $document,
            'company' => $company,
            'kind' => $label,
            'outstanding' => $outstanding,
            'is_paid' => $isPaid,
            'can_pay_online' => $canPayOnline,
            'pdf_mode' => true,
            'is_public' => $public,
            'download_url' => $public ? URL::temporarySignedRoute('portal.document.download', now()->addDays(60), ['id' => $doc->id]) : null,
        ])->setPaper('a4');

        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($document['number'] ?? $doc->id));

        return $pdf->download($filename.'.pdf');
    }

    public function publicDocument(Request $r, string $id)
    {
        if (! $r->hasValidSignatureWhileIgnoring(['payment', 'ref', 'status']) && ! auth()->check()) {
            abort(403, 'This secure link is invalid or has expired.');
        }

        $doc = TradeDocument::withoutGlobalScopes()->findOrFail($id);
        abort_if($doc->isDeleted(), 404);
        $company = Company::withoutGlobalScopes()->where('tenant_id', $doc->tenant_id)->first() ?? Company::firstOrFail();
        $kind = str_replace('_', ' ', $doc->kind);

        app(\App\Services\TenantContext::class)->id = $doc->tenant_id;
        $ledger = app(\App\Services\TradeLedger::class);
        $outstanding = in_array($doc->kind, ['invoice', 'opening_receivable'], true)
            ? (string) \Brick\Math\BigDecimal::of($ledger->outstanding($doc))
            : (string) \Brick\Math\BigDecimal::of($doc->total);

        $isPaid = in_array($doc->kind, ['invoice', 'opening_receivable'], true) && \Brick\Math\BigDecimal::of($outstanding)->isLessThanOrEqualTo(0);
        $canPayOnline = ! $isPaid && in_array($doc->kind, ['invoice', 'quote'], true) && \Brick\Math\BigDecimal::of($outstanding)->isPositive();

        $paymentNotice = null;
        if ($r->query('payment') === 'return') {
            $ref = $r->query('ref');
            $tx = $ref ? \App\Models\PaynowTransaction::withoutGlobalScopes()->where('reference', $ref)->first() : null;
            if ($tx) {
                if ($tx->status === 'paid' || $isPaid) {
                    $paymentNotice = [
                        'type' => 'success',
                        'message' => "Thank you! Your payment of {$company->base_currency} " . number_format((float) $tx->amount, 2) . ' via Paynow was received.',
                    ];
                } else {
                    $paymentNotice = [
                        'type' => 'info',
                        'message' => 'Payment return detected. Payment verification is processing in the background.',
                    ];
                }
            }
        }

        return view('trade.document', [
            'document' => app(\App\Services\TradeDocuments::class)->present($doc),
            'company' => $company,
            'kind' => $kind,
            'is_public' => true,
            'outstanding' => $outstanding,
            'is_paid' => $isPaid,
            'can_pay_online' => $canPayOnline,
            'payment_notice' => $paymentNotice,
            'download_url' => URL::temporarySignedRoute('portal.document.download', now()->addDays(60), ['id' => $doc->id]),
        ]);
    }

    public function shareInfo(Request $r, string $id)
    {
        $doc = TradeDocument::findOrFail($id);
        abort_if($doc->isDeleted(), 404);
        $purchase = in_array($doc->kind, ['receipt', 'bill', 'supplier_payment', 'opening_payable']);
        abort_unless($this->allowed($r, $purchase ? 'purchasing' : 'sales'), 403);

        $company = Company::firstOrFail();
        $presented = app(\App\Services\TradeDocuments::class)->present($doc);
        $kind = ucwords(str_replace('_', ' ', $doc->kind));
        $signedUrl = URL::temporarySignedRoute('portal.document.public', now()->addDays(60), ['id' => $doc->id]);

        $recipientEmail = $presented['customer_email'] ?? '';
        $recipientPhone = $presented['customer_phone'] ?? '';
        $cleanPhone = preg_replace('/[^0-9]/', '', $recipientPhone);

        $defaultSubject = "{$kind} #{$presented['number']} from {$company->name}";
        $payOnlineText = in_array($doc->kind, ['invoice', 'quote']) ? "\n\nYou can also pay securely online using EcoCash, OneMoney, InnBucks, or Card (Paynow)." : '';
        $defaultMessage = "Dear {$presented['party_name']},\n\nPlease find your {$kind} #{$presented['number']} from {$company->name} totaling {$company->base_currency} " . number_format((float) ($doc->total ?? 0), 2) . ".{$payOnlineText}\n\nView, download, or pay your document here:\n{$signedUrl}\n\nThank you for your business!";

        $whatsappUrl = "https://wa.me/{$cleanPhone}?text=" . rawurlencode($defaultMessage);

        return response()->json([
            'document_id' => $doc->id,
            'number' => $presented['number'],
            'kind' => $kind,
            'party_name' => $presented['party_name'],
            'total' => number_format((float) ($doc->total ?? 0), 2),
            'currency' => $company->base_currency,
            'recipient_email' => $recipientEmail,
            'recipient_phone' => $recipientPhone,
            'signed_url' => $signedUrl,
            'whatsapp_url' => $whatsappUrl,
            'default_subject' => $defaultSubject,
            'default_message' => $defaultMessage,
        ]);
    }

    public function sendEmail(Request $r, string $id)
    {
        $validated = $r->validate([
            'email' => 'required|email|max:190',
            'subject' => 'nullable|string|max:200',
            'message' => 'nullable|string|max:5000',
        ]);

        $doc = TradeDocument::findOrFail($id);
        $purchase = in_array($doc->kind, ['receipt', 'bill', 'supplier_payment', 'opening_payable']);
        abort_unless($this->allowed($r, $purchase ? 'purchasing' : 'sales'), 403);

        $company = Company::firstOrFail();
        $presented = app(\App\Services\TradeDocuments::class)->present($doc);
        $kind = ucwords(str_replace('_', ' ', $doc->kind));
        $signedUrl = URL::temporarySignedRoute('portal.document.public', now()->addDays(60), ['id' => $doc->id]);

        $subject = $validated['subject'] ?: "{$kind} #{$presented['number']} from {$company->name}";
        $message = $validated['message'] ?? null;

        Mail::to($validated['email'])->send(
            new TradeDocumentMail($doc, $company, $subject, $message, $signedUrl, $presented)
        );

        Audit::record('trade.document_emailed', (string) $doc->id, [
            'email' => $validated['email'],
            'kind' => $doc->kind,
            'number' => $presented['number'],
        ]);

        return response()->json([
            'success' => true,
            'message' => "{$kind} successfully emailed to {$validated['email']}.",
        ]);
    }

    private function buildPartyStatement(Request $r, string $role, int $partyId): array
    {
        $isCustomer = $role === 'customer';
        abort_unless($this->allowed($r, $isCustomer ? 'sales' : 'purchasing'), 403);

        $party = $isCustomer ? PosCustomer::findOrFail($partyId) : Supplier::findOrFail($partyId);
        $book = AccountingAccess::book();
        $t = app(TradeLedger::class);
        $kinds = $isCustomer
            ? ['invoice', 'opening_receivable', 'customer_receipt', 'credit_return']
            : ['bill', 'opening_payable', 'supplier_payment'];

        $docs = TradeDocument::current()
            ->where('book', $book)
            ->where($isCustomer ? 'customer_id' : 'supplier_id', $party->id)
            ->whereIn('kind', $kinds)
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $running = 0.0;
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $entries = [];

        foreach ($docs as $doc) {
            $amt = (float) $doc->total;
            $isDebit = $isCustomer
                ? in_array($doc->kind, ['invoice', 'opening_receivable'], true)
                : ($doc->kind === 'supplier_payment');

            $dr = $isDebit ? $amt : 0.0;
            $cr = $isDebit ? 0.0 : $amt;
            $running = round($running + ($isCustomer ? ($dr - $cr) : ($cr - $dr)), 2);
            $totalDebit += $dr;
            $totalCredit += $cr;

            $entries[] = [
                'id' => $doc->id,
                'date' => $doc->date,
                'due_on' => $doc->due_on,
                'number' => $doc->display_number,
                'kind' => $doc->kind,
                'reference' => $doc->reference,
                'debit' => round($dr, 2),
                'credit' => round($cr, 2),
                'running_balance' => $running,
                'outstanding' => in_array($doc->kind, ['invoice', 'opening_receivable', 'bill', 'opening_payable'], true)
                    ? (float) $t->outstanding($doc)
                    : 0.0,
                'unallocated_credit' => $doc->kind === 'customer_receipt'
                    ? (float) $t->unallocatedCredit($doc)
                    : 0.0,
            ];
        }

        return [
            'role' => $role,
            'party' => $party->only('id', 'name', 'email', 'phone', 'address'),
            'company' => Company::firstOrFail(),
            'currency' => AccountingAccess::setting()->currency,
            'book' => $book,
            'as_at' => AccountingLedger::today(),
            'entries' => $entries,
            'totals' => [
                'debit' => round($totalDebit, 2),
                'credit' => round($totalCredit, 2),
                'closing_balance' => round($running, 2),
                'unallocated_credit' => round(array_sum(array_column($entries, 'unallocated_credit')), 2),
            ],
        ];
    }

    public function partyStatement(Request $r, string $role, int $partyId)
    {
        return response()->json($this->buildPartyStatement($r, $role, $partyId));
    }

    public function partyStatementPrint(Request $r, string $role, int $partyId)
    {
        return view('trade.party-statement', $this->buildPartyStatement($r, $role, $partyId));
    }
}
