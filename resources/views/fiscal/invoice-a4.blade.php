<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $receipt->receipt_type === 'CreditNote' ? 'FISCAL CREDIT NOTE' : ($receipt->receipt_type === 'DebitNote' ? 'FISCAL DEBIT NOTE' : 'FISCAL TAX INVOICE') }} — {{ $receipt->invoice_no }}</title>
<style>
  @page { size: A4; margin: 14mm 14mm 16mm 14mm; }
  * { box-sizing: border-box; }
  body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 9.5pt; color: #1e293b; margin: 0; line-height: 1.4; }
  .header-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; border-bottom: 2px solid #0f172a; padding-bottom: 10px; }
  .header-table td { vertical-align: top; padding-bottom: 10px; }
  .doc-title { font-size: 16pt; font-weight: 700; color: #0f172a; letter-spacing: 0.4px; margin: 0 0 4px 0; }
  .badge { display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 8pt; font-weight: 700; text-transform: uppercase; background: #dcfce7; color: #166534; }
  .badge-warn { background: #fef3c7; color: #92400e; }
  .meta-box { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
  .meta-box td { width: 50%; vertical-align: top; padding: 8px 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-size: 8.5pt; }
  .meta-title { font-weight: 700; font-size: 8pt; text-transform: uppercase; color: #475569; letter-spacing: 0.5px; margin-bottom: 4px; }
  .items-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
  .items-table th { background: #0f172a; color: #ffffff; font-size: 8pt; text-transform: uppercase; letter-spacing: 0.4px; padding: 7px 6px; text-align: left; }
  .items-table th.num, .items-table td.num { text-align: right; }
  .items-table td { padding: 6px; border-bottom: 1px solid #e2e8f0; font-size: 8.5pt; }
  .items-table tr:nth-child(even) td { background: #f8fafc; }
  .summary-grid { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
  .summary-grid td { vertical-align: top; }
  .tax-table { width: 100%; border-collapse: collapse; font-size: 8.2pt; }
  .tax-table th { background: #f1f5f9; color: #334155; padding: 5px 6px; border: 1px solid #cbd5e1; text-align: left; }
  .tax-table td { padding: 5px 6px; border: 1px solid #cbd5e1; }
  .totals-table { width: 100%; border-collapse: collapse; font-size: 9pt; }
  .totals-table td { padding: 5px 8px; border-bottom: 1px solid #e2e8f0; }
  .totals-table tr.grand td { font-size: 11pt; font-weight: 700; background: #0f172a; color: #ffffff; border: none; }
  .zimra-box { border: 1.5px solid #0f172a; border-radius: 4px; padding: 10px 12px; background: #f8fafc; margin-top: 10px; }
  .zimra-table { width: 100%; border-collapse: collapse; }
  .zimra-table td { vertical-align: middle; }
  .verify-code { font-family: DejaVu Sans Mono, Courier New, monospace; font-size: 12pt; font-weight: 700; letter-spacing: 1px; color: #0f172a; background: #e2e8f0; padding: 4px 8px; border-radius: 3px; display: inline-block; margin: 4px 0; }
  .muted { color: #64748b; font-size: 8pt; }
  .mono { font-family: DejaVu Sans Mono, Courier New, monospace; font-size: 7.8pt; }
</style>
</head>
<body>
@php
    $docTitle = match($receipt->receipt_type) {
        'CreditNote' => 'FISCAL CREDIT NOTE',
        'DebitNote' => 'FISCAL DEBIT NOTE',
        default => 'FISCAL TAX INVOICE',
    };
    $addr = is_array($device->branch_address) ? $device->branch_address : [];
    $contacts = is_array($device->branch_contacts) ? $device->branch_contacts : [];
    $buyer = is_array($receipt->buyer_data) ? $receipt->buyer_data : [];
    $totalTax = collect($receipt->taxes ?? [])->sum('taxAmount');
    $netTotal = round((float) $receipt->receipt_total - (float) $totalTax, 2);
@endphp

<table class="header-table">
  <tr>
    <td style="width: 58%;">
      <div style="font-size: 13pt; font-weight: 700; color: #0f172a;">{{ $device->taxpayer_name ?: 'Taxpayer' }}</div>
      @if($device->branch_name)<div style="font-weight: 600;">{{ $device->branch_name }}</div>@endif
      <div class="muted">
        TIN: <strong>{{ $device->taxpayer_tin ?: '—' }}</strong>
        @if($device->vat_number) &nbsp;|&nbsp; VAT No: <strong>{{ $device->vat_number }}</strong>@endif
      </div>
      @if(!empty($addr))
        <div class="muted">{{ trim(($addr['houseNo'] ?? '').' '.($addr['street'] ?? '').', '.($addr['city'] ?? '').' '.($addr['province'] ?? '')) }}</div>
      @endif
      @if(!empty($contacts))
        <div class="muted">{{ implode(' · ', array_filter([$contacts['phoneNo'] ?? null, $contacts['email'] ?? null])) }}</div>
      @endif
    </td>
    <td style="width: 42%; text-align: right;">
      <div class="doc-title">{{ $docTitle }}</div>
      <div>
        <span class="badge {{ $receipt->status === 'fiscalised' ? '' : 'badge-warn' }}">
          {{ $receipt->status === 'fiscalised' ? 'ZIMRA FISCALISED' : strtoupper($receipt->status) }}
        </span>
      </div>
      <div style="margin-top: 6px; font-size: 8.5pt;">
        <strong>Invoice No:</strong> {{ $receipt->invoice_no }}<br>
        <strong>Date:</strong> {{ $receipt->receipt_date?->format('d M Y H:i:s') }}<br>
        <strong>Currency:</strong> {{ $receipt->currency }} ({{ $receipt->tax_inclusive ? 'Tax Inclusive' : 'Tax Exclusive' }})
      </div>
    </td>
  </tr>
</table>

<table class="meta-box">
  <tr>
    <td>
      <div class="meta-title">Buyer / Customer Details</div>
      <strong>{{ $buyer['buyerRegisterName'] ?? $buyer['buyerTradeName'] ?? 'Walk-in / Cash Customer' }}</strong><br>
      @if(!empty($buyer['buyerTIN'])) TIN: {{ $buyer['buyerTIN'] }}<br>@endif
      @if(!empty($buyer['VATNumber'])) VAT No: {{ $buyer['VATNumber'] }}<br>@endif
      @if(!empty($buyer['buyerContacts']['phoneNo'])) Tel: {{ $buyer['buyerContacts']['phoneNo'] }}<br>@endif
      @if(!empty($buyer['buyerContacts']['email'])) Email: {{ $buyer['buyerContacts']['email'] }}@endif
    </td>
    <td>
      <div class="meta-title">ZIMRA Virtual Fiscal Device Metadata</div>
      <strong>Device ID:</strong> {{ sprintf('%010d', $device->device_id) }} &nbsp;|&nbsp; <strong>Serial:</strong> {{ $device->serial_no }}<br>
      <strong>Fiscal Day No:</strong> {{ $receipt->fiscal_day_no }}<br>
      <strong>Receipt Counter / Global No:</strong> {{ $receipt->receipt_counter }} / {{ $receipt->receipt_global_no }}<br>
      @if($receipt->fdms_receipt_id)<strong>FDMS Receipt ID:</strong> {{ $receipt->fdms_receipt_id }}<br>@endif
      <strong>Environment:</strong> {{ strtoupper($device->environment) }}
    </td>
  </tr>
</table>

<table class="items-table">
  <thead>
    <tr>
      <th style="width: 5%;">#</th>
      <th style="width: 13%;">HS Code</th>
      <th style="width: 38%;">Description</th>
      <th class="num" style="width: 10%;">Qty</th>
      <th class="num" style="width: 13%;">Unit Price</th>
      <th class="num" style="width: 8%;">Tax</th>
      <th class="num" style="width: 13%;">Total ({{ $receipt->currency }})</th>
    </tr>
  </thead>
  <tbody>
    @foreach($receipt->lines ?? [] as $line)
    <tr>
      <td>{{ $line['receiptLineNo'] ?? $loop->iteration }}</td>
      <td class="mono">{{ $line['receiptLineHSCode'] ?? '—' }}</td>
      <td>{{ $line['receiptLineName'] ?? 'Item' }}</td>
      <td class="num">{{ number_format((float) ($line['receiptLineQuantity'] ?? 0), 2) }}</td>
      <td class="num">{{ number_format((float) ($line['receiptLinePrice'] ?? 0), 2) }}</td>
      <td class="num">{{ $line['taxCode'] ?? '' }} {{ isset($line['taxPercent']) && $line['taxPercent'] !== null ? number_format((float)$line['taxPercent'], 0).'%' : 'Ex' }}</td>
      <td class="num">{{ number_format((float) ($line['receiptLineTotal'] ?? 0), 2) }}</td>
    </tr>
    @endforeach
  </tbody>
</table>

<table class="summary-grid">
  <tr>
    <td style="width: 56%; padding-right: 12px;">
      <div class="meta-title">Tax Breakdown (ZIMRA FDMS)</div>
      <table class="tax-table">
        <thead>
          <tr>
            <th>Code</th>
            <th>Rate</th>
            <th style="text-align:right;">Tax Amount</th>
            <th style="text-align:right;">Sales Incl. Tax</th>
          </tr>
        </thead>
        <tbody>
          @foreach($receipt->taxes ?? [] as $tax)
          <tr>
            <td>{{ $tax['taxCode'] ?? '' }} (ID {{ $tax['taxID'] ?? '' }})</td>
            <td>{{ isset($tax['taxPercent']) && $tax['taxPercent'] !== null ? number_format((float)$tax['taxPercent'], 2).'%' : 'Exempt' }}</td>
            <td style="text-align:right;">{{ number_format((float) ($tax['taxAmount'] ?? 0), 2) }}</td>
            <td style="text-align:right;">{{ number_format((float) ($tax['salesAmountWithTax'] ?? 0), 2) }}</td>
          </tr>
          @endforeach
        </tbody>
      </table>
      @if($receipt->receipt_notes)
        <div class="muted" style="margin-top: 8px;"><strong>Notes:</strong> {{ $receipt->receipt_notes }}</div>
      @endif
    </td>
    <td style="width: 44%;">
      <table class="totals-table">
        <tr>
          <td>Net Amount (Excl. Tax)</td>
          <td style="text-align:right;">{{ $receipt->currency }} {{ number_format($netTotal, 2) }}</td>
        </tr>
        <tr>
          <td>Total Tax (VAT)</td>
          <td style="text-align:right;">{{ $receipt->currency }} {{ number_format($totalTax, 2) }}</td>
        </tr>
        <tr class="grand">
          <td>TOTAL ({{ $receipt->currency }})</td>
          <td style="text-align:right;">{{ number_format((float) $receipt->receipt_total, 2) }}</td>
        </tr>
      </table>
      <div class="muted" style="margin-top: 6px;">
        <strong>Payments:</strong>
        @foreach($receipt->payments ?? [] as $p)
          {{ $p['moneyTypeCode'] ?? 'Cash' }}: {{ $receipt->currency }} {{ number_format((float) ($p['paymentAmount'] ?? 0), 2) }}@if(!$loop->last), @endif
        @endforeach
      </div>
    </td>
  </tr>
</table>

<div class="zimra-box">
  <table class="zimra-table">
    <tr>
      <td style="width: 74%;">
        <div class="meta-title">ZIMRA Fiscal Receipt Verification</div>
        <div>You can verify this receipt manually at <strong>https://receipt.zimra.org/</strong></div>
        <div class="verify-code">{{ $receipt->verification_code }}</div>
        <div class="muted">
          Device ID: <strong>{{ $device->device_id }}</strong> &nbsp;|&nbsp;
          Receipt Date: <strong>{{ $receipt->receipt_date?->format('d/m/Y') }}</strong> &nbsp;|&nbsp;
          Global No: <strong>{{ $receipt->receipt_global_no }}</strong>
        </div>
        <div class="mono" style="margin-top: 4px; word-break: break-all; color: #475569;">
          QR URL: {{ $receipt->qr_url }}
        </div>
        <div class="mono" style="margin-top: 2px; word-break: break-all; color: #64748b;">
          Device Hash: {{ $receipt->device_hash }}
        </div>
      </td>
      <td style="width: 26%; text-align: right;">
        <div style="display:inline-block; border:1px solid #cbd5e1; padding:6px; background:#ffffff; text-align:center;">
          <div style="font-size:7pt; font-weight:700; color:#0f172a; margin-bottom:3px;">SCAN TO VERIFY</div>
          @if(!empty($qrImage))
            <img src="{{ $qrImage }}" alt="ZIMRA QR Code" style="width:112px; height:112px; display:block; margin:0 auto;" />
          @else
            <div class="mono" style="font-size:6.5pt; width:110px; word-break:break-all; line-height:1.15; color:#0f172a; background:#f1f5f9; padding:6px;">
              {{ $receipt->qr_data }}
            </div>
          @endif
          <div style="font-size:6.5pt; color:#64748b; margin-top:3px;">ZIMRA FDMS v7.2</div>
        </div>
      </td>
    </tr>
  </table>
</div>
</body>
</html>
