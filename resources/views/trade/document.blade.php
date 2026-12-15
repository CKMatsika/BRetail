@php
    $money = fn ($value) => number_format((float) ($value ?? 0), 2, '.', ',');
    $quantity = fn ($value) => rtrim(rtrim(number_format((float) ($value ?? 0), 3, '.', ','), '0'), '.');
    $dateLabel = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d M Y') : '—';
    $companyDetails = $company->settings ?? [];
    $lowerKind = strtolower($kind);
    $showBanking = in_array($lowerKind, ['invoice', 'quote', 'quotation'], true) && trim($companyDetails['banking_details'] ?? '') !== '';
    $currency = $company->base_currency;
    $originalCurrency = $document['currency_snapshot']['currency'] ?? $currency;
    $title = $lowerKind === 'quote' ? 'Quotation' : ucwords($kind);
    $due = $document['due_on'] ?? $document['expected_on'] ?? null;
    $dueLabel = str_contains($lowerKind, 'quote') ? 'Valid until' : (str_contains($lowerKind, 'order') ? 'Expected on' : 'Due date');
    $isQuoteOrInvoice = in_array($lowerKind, ['invoice', 'quote', 'quotation'], true);
    $isPaymentReceipt = in_array($lowerKind, ['customer receipt', 'customer_receipt', 'supplier payment', 'supplier_payment'], true);
    $hasItems = ! empty($document['items']) && count($document['items']) > 0;
    $docTotal = (float) ($document['total'] ?? 0);
    $docOutstanding = isset($outstanding) ? (float) $outstanding : $docTotal;
    $documentPaid = ($isPaid ?? false) || ($lowerKind === 'invoice' && $docOutstanding <= 0);
    $canPayOnline = $isQuoteOrInvoice && ! $documentPaid && $docTotal > 0;
    $partyLabel = $lowerKind === 'customer receipt' || $lowerKind === 'customer_receipt'
        ? 'Received from'
        : ($lowerKind === 'supplier payment' || $lowerKind === 'supplier_payment'
            ? 'Paid to'
            : (isset($document['supplier_name']) ? 'Supplier' : 'Bill to'));
    $grandLabel = $lowerKind === 'customer receipt' || $lowerKind === 'customer_receipt'
        ? "Amount Received ({$currency})"
        : ($lowerKind === 'supplier payment' || $lowerKind === 'supplier_payment'
            ? "Amount Paid ({$currency})"
            : "Total ({$currency})");
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $title }} · {{ $document['number'] }}</title>
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    background: #f1f5f9;
    color: #1e293b;
    font: 12.5px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    -webkit-font-smoothing: antialiased;
}
.toolbar {
    max-width: 820px;
    margin: 20px auto 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    padding: 0 6px;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
}
.toolbar-actions {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}
.toolbar button,
.toolbar a {
    border: 0;
    border-radius: 6px;
    padding: 8px 15px;
    font: 600 12.5px -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.btn-print { background: #193e35; color: #ffffff; }
.btn-pdf { background: #2563eb; color: #ffffff; }
.btn-wa { background: #25D366; color: #ffffff; }
.btn-paynow { background: #008751; color: #ffffff; }

.sheet {
    max-width: 820px;
    margin: 0 auto 36px;
    background: #ffffff;
    padding: 38px 42px;
    box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
    border: 1px solid #e2e8f0;
    border-radius: 4px;
}

/* Unified table primitives (consistent in Browser, Print, and DomPDF) */
table.layout-table {
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
}
table.layout-table td {
    vertical-align: top;
    padding: 0;
}

/* Header */
.header {
    padding-bottom: 18px;
    border-bottom: 2.5px solid #193e35;
}
.header-brand {
    width: 60%;
    padding-right: 16px;
}
.header-document {
    width: 40%;
    text-align: right;
}
.brand-logo {
    width: 78px;
    padding-right: 14px;
}
.brand-logo img {
    display: block;
    max-width: 72px !important;
    max-height: 72px !important;
    width: auto;
    height: auto;
    margin: 0 !important;
}
.company-details h1 {
    font-size: 16px;
    line-height: 1.25;
    margin: 0;
    font-weight: 700;
    color: #193e35;
}
.company-contact {
    font-size: 11px;
    line-height: 1.5;
    color: #475569;
    margin-top: 5px;
    overflow-wrap: anywhere;
}
.company-address {
    white-space: pre-line;
}
.company-identifiers {
    margin-top: 5px;
    font-size: 10.5px;
    line-height: 1.45;
    color: #64748b;
}
.company-identifiers span {
    display: block;
}
.document-heading h2 {
    font-size: 20px;
    letter-spacing: 0.9px;
    text-transform: uppercase;
    margin: 0;
    color: #193e35;
    line-height: 1.15;
    font-weight: 800;
    white-space: nowrap;
}
.document-heading .number {
    font-size: 12.5px;
    font-weight: 700;
    margin-top: 6px;
    color: #334155;
    white-space: nowrap;
}
.document-heading .currency {
    font-size: 11px;
    color: #64748b;
    margin-top: 3px;
}
.stamp {
    display: inline-block;
    border: 1.5px solid #059669;
    color: #059669;
    background: #ecfdf5;
    font-weight: 800;
    letter-spacing: 1px;
    padding: 3px 10px;
    border-radius: 4px;
    text-transform: uppercase;
    font-size: 10px;
    margin-top: 8px;
}

/* Notices */
.notice {
    background: #fffbeb;
    border-left: 3px solid #d97706;
    color: #92400e;
    padding: 9px 14px;
    margin: 16px 0 0;
    font-size: 11.5px;
    font-weight: 600;
}

/* Details & Metadata */
.details {
    margin: 22px 0 24px;
}
.party-cell {
    width: 54%;
    padding-right: 20px;
}
.metadata-cell {
    width: 46%;
}
.label {
    font-size: 9.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1.1px;
    color: #64748b;
}
.party {
    font-size: 15px;
    font-weight: 700;
    color: #0f172a;
    margin-top: 4px;
    line-height: 1.3;
}
.party-address {
    font-size: 11.5px;
    line-height: 1.5;
    color: #475569;
    margin-top: 4px;
    white-space: pre-line;
}
table.metadata-table {
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
    font-size: 12px;
}
table.metadata-table td {
    padding: 3.5px 0;
    vertical-align: top;
}
table.metadata-table .meta-label {
    color: #64748b;
    text-align: right;
    padding-right: 14px;
    white-space: nowrap;
    width: 48%;
}
table.metadata-table .meta-value {
    text-align: right;
    font-weight: 600;
    color: #0f172a;
    white-space: nowrap;
}

/* Items & Payment Summary Table */
table.items {
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
    font-size: 12px;
}
table.items th {
    background: #193e35;
    color: #ffffff;
    font-size: 9.5px;
    font-weight: 700;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    padding: 9px 10px;
    text-align: left;
    white-space: nowrap;
}
table.items td {
    padding: 11px 10px;
    border-bottom: 1px solid #e2e8f0;
    vertical-align: top;
    color: #1e293b;
}
table.items .numeric {
    text-align: right;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.description {
    font-weight: 600;
    color: #0f172a;
}
.sku,
.basis {
    display: block;
    font-size: 10.5px;
    color: #64748b;
    font-weight: 400;
    margin-top: 2px;
}

/* Totals Summary */
table.summary {
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
    margin-top: 18px;
}
.summary-spacer {
    width: 54%;
}
.summary-totals-cell {
    width: 46%;
}
table.totals {
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
    font-size: 12px;
}
table.totals td {
    padding: 6px 12px;
    border: 0;
}
table.totals .total-label {
    text-align: left;
    color: #475569;
}
table.totals .total-value {
    text-align: right;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    font-weight: 600;
    color: #0f172a;
}
table.totals tr.grand td {
    background: #193e35;
    color: #ffffff;
    padding: 11px 12px;
    font-size: 14px;
    font-weight: 700;
    border: 0;
}
table.totals tr.grand .total-label,
table.totals tr.grand .total-value {
    color: #ffffff;
}

.conversion {
    margin-top: 12px;
    text-align: right;
    color: #64748b;
    font-size: 11px;
}
.notes {
    margin-top: 24px;
    border-top: 1px solid #e2e8f0;
    padding-top: 14px;
    break-inside: avoid;
}
.notes p {
    white-space: pre-line;
    margin: 5px 0 0;
    color: #475569;
    font-size: 12px;
}
.banking {
    margin-top: 20px;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    padding: 13px 16px;
    background: #f8fafc;
    break-inside: avoid;
}
.banking p {
    margin: 6px 0 0;
    white-space: pre-line;
    font-size: 11.5px;
    line-height: 1.6;
    color: #334155;
    overflow-wrap: anywhere;
}
.receipt-thanks {
    margin-top: 28px;
    padding: 12px 16px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    font-size: 11.5px;
    color: #475569;
    break-inside: avoid;
}
.footer {
    border-top: 1px solid #e2e8f0;
    margin-top: 34px;
    padding-top: 12px;
    font-size: 10.5px;
    color: #64748b;
}
table.footer-table {
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
}
table.footer-table td:last-child {
    text-align: right;
}

@page {
    size: A4;
    margin: 14mm;
}
@media print {
    body { background: #ffffff; font-size: 11.5px; }
    .toolbar, .paynow-panel { display: none !important; }
    .sheet {
        border: 0;
        border-radius: 0;
        box-shadow: none;
        margin: 0;
        padding: 0;
        max-width: none;
    }
    .header, .details, .summary, .notes, .banking, .footer { break-inside: avoid; }
    table.items thead { display: table-header-group; }
    table.items tr { break-inside: avoid; }
    * { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
}
.pdf-mode { background: #ffffff; font-size: 10pt; }
.pdf-mode .toolbar, .pdf-mode .paynow-panel { display: none !important; }
.pdf-mode .sheet { border: 0; border-radius: 0; box-shadow: none; margin: 0; padding: 0; max-width: none; }
</style>
</head>
<body class="{{ !empty($pdf_mode) ? 'pdf-mode' : '' }}">
@if(empty($pdf_mode))
<div class="toolbar">
    <span>{{ $title }} · {{ $document['number'] }}</span>
    <div class="toolbar-actions">
        @if($canPayOnline)
            <form method="POST" action="{{ route('portal.paynow.initiate', $document['id']) }}" style="margin:0;display:inline;">
                @csrf
                <button type="submit" class="btn-paynow">⚡ Pay Online (Paynow)</button>
            </form>
        @endif
        @php
            $waPhone = preg_replace('/[^0-9]/', '', $document['customer_phone'] ?? '');
            $shareText = rawurlencode("Hello, please find your {$title} #{$document['number']} totaling {$currency} " . number_format((float) ($document['total'] ?? 0), 2) . ". View here: " . url()->current());
        @endphp
        <a href="https://wa.me/{{ $waPhone }}?text={{ $shareText }}" target="_blank" class="btn-wa">Share on WhatsApp</a>
        <button type="button" class="btn-print" onclick="window.print()">Print / Save PDF</button>
        @if(!empty($is_public) && !empty($download_url))
            <a href="{{ $download_url }}" class="btn-pdf">Download PDF</a>
        @endif
    </div>
</div>
@endif

<main class="sheet">
@if(empty($pdf_mode) && !empty($paymentNotice))
    <div style="background:{{ $paymentNotice['type'] === 'success' ? '#ecfdf5' : '#eff6ff' }};border:1px solid {{ $paymentNotice['type'] === 'success' ? '#a7f3d0' : '#bfdbfe' }};color:{{ $paymentNotice['type'] === 'success' ? '#065f46' : '#1e40af' }};padding:12px 16px;border-radius:6px;margin-bottom:20px;font-weight:600;font-size:12.5px;">
        {{ $paymentNotice['message'] }}
    </div>
@endif

<header class="header">
    <table class="layout-table">
        <tr>
            <td class="header-brand">
                <table class="layout-table">
                    <tr>
                        @if($company->document_logo)
                            <td class="brand-logo">@include('partials.company-logo')</td>
                        @endif
                        <td class="company-details">
                            <h1>{{ $company->name }}</h1>
                            <div class="company-contact">
                                @if(!empty($companyDetails['address']))<div class="company-address">{{ $companyDetails['address'] }}</div>@endif
                                @if(!empty($companyDetails['phone']) || !empty($companyDetails['alternative_phone']))<div>Tel: {{ implode(' / ', array_filter([$companyDetails['phone'] ?? '', $companyDetails['alternative_phone'] ?? ''])) }}</div>@endif
                                @if(!empty($companyDetails['contact_email']))<div>{{ $companyDetails['contact_email'] }}</div>@endif
                            </div>
                            <div class="company-identifiers">
                                @if(!empty($companyDetails['registration']))<span>Registration No: {{ $companyDetails['registration'] }}</span>@endif
                                @if(!empty($companyDetails['tax_id']))<span>Tax ID: {{ $companyDetails['tax_id'] }}</span>@endif
                                @if(!empty($companyDetails['vat_number']))<span>VAT Number: {{ $companyDetails['vat_number'] }}</span>@endif
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
            <td class="header-document">
                <div class="document-heading">
                    <h2>{{ $title }}</h2>
                    <div class="number">{{ $document['number'] }}</div>
                    <div class="currency">Currency · {{ $currency }}</div>
                    @if($isPaymentReceipt)
                        <div class="stamp">Payment Confirmed</div>
                    @elseif($documentPaid)
                        <div class="stamp">Paid in Full</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>
</header>

@if($canPayOnline && empty($pdf_mode))
<div class="paynow-panel" style="margin:18px 0;padding:14px 18px;background:#f0fdf4;border:1.5px solid #008751;border-radius:8px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
    <div>
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:#166534;">Online Payment Available</div>
        <div style="font-size:14px;font-weight:700;color:#0f172a;margin-top:2px;">Pay with Paynow (EcoCash, OneMoney, InnBucks, Card)</div>
        <div style="font-size:12px;color:#334155;margin-top:2px;">Amount due: <strong style="color:#008751;">{{ $currency }} {{ $money($docOutstanding) }}</strong></div>
    </div>
    <form method="POST" action="{{ route('portal.paynow.initiate', $document['id']) }}" style="margin:0;">
        @csrf
        <button type="submit" style="background:#008751;color:#fff;border:0;border-radius:6px;padding:10px 20px;font:700 13px Arial;cursor:pointer;">
            ⚡ Pay {{ $currency }} {{ $money($docOutstanding) }} Now →
        </button>
    </form>
</div>
@endif

@if($document['superseded'] ?? false)
    <p class="notice">Previous version · This document has been edited. Use the latest version for current amounts.</p>
@endif
@if(($document['book'] ?? '') !== 'live')
    <p class="notice">{{ strtoupper($document['book'] ?? 'training') }} · Training document</p>
@endif

<section class="details">
    <table class="layout-table">
        <tr>
            <td class="party-cell">
                <div class="label">{{ $partyLabel }}</div>
                <div class="party">{{ $document['party_name'] ?? $document['supplier_name'] ?? '—' }}</div>
                @if(!empty($document['customer_address']))
                    <div class="party-address">{{ $document['customer_address'] }}</div>
                @endif
            </td>
            <td class="metadata-cell">
                <table class="metadata-table">
                    <tr>
                        <td class="meta-label">{{ $isPaymentReceipt ? 'Payment date' : 'Issue date' }}</td>
                        <td class="meta-value">{{ $dateLabel($document['date']) }}</td>
                    </tr>
                    @if($due)
                        <tr>
                            <td class="meta-label">{{ $dueLabel }}</td>
                            <td class="meta-value">{{ $dateLabel($due) }}</td>
                        </tr>
                    @endif
                    @if($isPaymentReceipt && !empty($document['paid_document_number']))
                        <tr>
                            <td class="meta-label">{{ $document['paid_document_type'] ?? 'Document' }} paid</td>
                            <td class="meta-value">{{ $document['paid_document_number'] }}</td>
                        </tr>
                    @endif
                    @if($isPaymentReceipt && !empty($document['paid_quote_number']) && $document['paid_quote_number'] !== ($document['paid_document_number'] ?? null))
                        <tr>
                            <td class="meta-label">Quotation ref</td>
                            <td class="meta-value">{{ $document['paid_quote_number'] }}</td>
                        </tr>
                    @endif
                    @if(!empty($document['reference']))
                        <tr>
                            <td class="meta-label">{{ $isPaymentReceipt ? 'Payment reference' : 'Reference' }}</td>
                            <td class="meta-value">{{ $document['reference'] }}</td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>
</section>

@if($hasItems)
    <table class="items">
        <thead>
            <tr>
                <th style="width:44%;">Description</th>
                <th class="numeric" style="width:10%;">Qty</th>
                <th class="numeric" style="width:16%;">Unit price @if($originalCurrency !== $currency)<br>({{ $originalCurrency }})@endif</th>
                <th class="numeric" style="width:16%;">Net ({{ $currency }})</th>
                <th class="numeric" style="width:14%;">VAT ({{ $currency }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach($document['items'] as $item)
                <tr>
                    <td class="description">
                        {{ $item['description'] ?? $item['sku'] ?? 'Item' }}
                        @if(!empty($item['sku']))<span class="sku">{{ $item['sku'] }}</span>@endif
                    </td>
                    <td class="numeric">{{ $quantity($item['quantity'] ?? 0) }}</td>
                    <td class="numeric">
                        {{ $money($item['original']['unit_price'] ?? $item['original_unit_cost'] ?? $item['unit_price'] ?? $item['unit_cost'] ?? 0) }}
                        @if(isset($item['unit_price']))
                            <span class="basis">{{ !empty($item['prices_include_vat']) ? 'VAT included' : 'VAT excluded' }}</span>
                        @endif
                    </td>
                    <td class="numeric">{{ $money($item['net'] ?? $item['value'] ?? 0) }}</td>
                    <td class="numeric">{{ $money($item['tax'] ?? 0) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@else
    <table class="items">
        <thead>
            <tr>
                <th style="width:52%;">Payment Description</th>
                <th style="width:24%;">Reference</th>
                <th class="numeric" style="width:24%;">Amount ({{ $currency }})</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="description">
                    @if($lowerKind === 'supplier payment' || $lowerKind === 'supplier_payment')
                        Supplier Account Settlement
                        @if(!empty($document['paid_document_number'])) — {{ $document['paid_document_type'] }} {{ $document['paid_document_number'] }}@endif
                    @elseif(!empty($document['paid_document_number']))
                        {{ !empty($document['is_advance_payment']) ? 'Advance Payment Received' : 'Payment Received' }} — {{ $document['paid_document_type'] }} {{ $document['paid_document_number'] }}
                    @else
                        Advance Payment Received (On Account)
                    @endif
                    <span class="sku">Receipt {{ $document['number'] }} · Recorded on {{ $dateLabel($document['date']) }}</span>
                </td>
                <td>{{ $document['reference'] ?? '—' }}</td>
                <td class="numeric" style="font-weight:700;">{{ $money($document['total'] ?? $document['net'] ?? 0) }}</td>
            </tr>
        </tbody>
    </table>
@endif

<table class="summary">
    <tr>
        <td class="summary-spacer"></td>
        <td class="summary-totals-cell">
            <table class="totals">
                @if(!$isPaymentReceipt && isset($document['net']))
                    <tr>
                        <td class="total-label">Subtotal (excl. VAT)</td>
                        <td class="total-value">{{ $money($document['net']) }}</td>
                    </tr>
                    <tr>
                        <td class="total-label">VAT</td>
                        <td class="total-value">{{ $money($document['tax']) }}</td>
                    </tr>
                @endif
                @if(isset($document['total']))
                    <tr class="grand">
                        <td class="total-label">{{ $grandLabel }}</td>
                        <td class="total-value">{{ $money($document['total']) }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>
</table>

@if(!empty($document['currency_snapshot']))
    <div class="conversion">
        Original total: {{ $originalCurrency }} {{ $money($document['currency_snapshot']['original_amount']) }} ·
        Exchange rate: {{ $document['currency_snapshot']['exchange_rate'] }} {{ $currency }} per {{ $originalCurrency }}
    </div>
@endif

@if(!empty($document['notes']))
    <section class="notes">
        <div class="label">Notes</div>
        <p>{{ $document['notes'] }}</p>
    </section>
@endif

@if($isPaymentReceipt)
    <div class="receipt-thanks">
        <strong>Thank you for your payment.</strong> This official receipt confirms that the above amount has been recorded by {{ $company->name }}.
    </div>
@endif

@if(!empty($document['signature']))
    <section class="banking" style="border-color:#a7f3d0;background:#f0fdf4;" aria-label="Electronic Signature">
        <div class="label" style="color:#065f46;">Electronically Signed & Accepted</div>
        <div style="margin-top:8px;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
            <div>
                <div style="font-weight:700;font-size:13px;color:#0f172a;">{{ $document['signature']['signer_name'] }}@if(!empty($document['signature']['signer_title'])) · {{ $document['signature']['signer_title'] }}@endif</div>
                <div style="font-size:11px;color:#475569;margin-top:2px;">Signed on {{ $dateLabel($document['signature']['signed_at'] ?? null) }} via Betterlink One Sign</div>
            </div>
            <div>
                @if(($document['signature']['signature_type'] ?? '') === 'drawn' && !empty($document['signature']['signature_data']))
                    <img src="{{ $document['signature']['signature_data'] }}" alt="Electronic signature" style="max-height:54px;">
                @else
                    <span style="font-family:Georgia,serif;font-style:italic;font-size:22px;color:#193e35;">{{ $document['signature']['signature_data'] ?? $document['signature']['signer_name'] }}</span>
                @endif
            </div>
        </div>
    </section>
@endif

@if($showBanking)
    <section class="banking" aria-label="Banking details">
        <div class="label">Banking details</div>
        <p>{{ $companyDetails['banking_details'] }}</p>
    </section>
@endif

<footer class="footer">
    <table class="footer-table">
        <tr>
            <td>{{ $company->name }}</td>
            <td>{{ $document['number'] }} · {{ $currency }}</td>
        </tr>
    </table>
</footer>
</main>
</body>
</html>
