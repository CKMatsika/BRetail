<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Fiscal Receipt #{{ $receipt->receipt_global_no }}</title>
<style>
  @page { size: 80mm 220mm; margin: 4mm; }
  body { font-family: DejaVu Sans Mono, Courier New, monospace; font-size: 8pt; color: #000; margin: 0; width: 72mm; line-height: 1.3; }
  .center { text-align: center; }
  .bold { font-weight: 700; }
  .hr { border-top: 1px dashed #000; margin: 5px 0; }
  table { width: 100%; border-collapse: collapse; }
  td.r { text-align: right; }
</style>
</head>
<body>
  <div class="center bold">{{ strtoupper($device->taxpayer_name ?: 'TAXPAYER') }}</div>
  @if($device->branch_name)<div class="center">{{ $device->branch_name }}</div>@endif
  <div class="center">TIN: {{ $device->taxpayer_tin }} | VAT: {{ $device->vat_number ?: 'N/A' }}</div>
  <div class="hr"></div>
  <div class="center bold">
    {{ $receipt->receipt_type === 'CreditNote' ? 'FISCAL CREDIT NOTE' : 'FISCAL TAX INVOICE' }}
  </div>
  <div class="hr"></div>
  <div>Invoice : {{ $receipt->invoice_no }}</div>
  <div>Date    : {{ $receipt->receipt_date?->format('Y-m-d H:i:s') }}</div>
  <div>Device  : {{ $device->device_id }} ({{ $device->serial_no }})</div>
  <div>Day/No  : Day {{ $receipt->fiscal_day_no }} | #{{ $receipt->receipt_counter }}/{{ $receipt->receipt_global_no }}</div>
  <div class="hr"></div>
  <table>
    @foreach($receipt->lines ?? [] as $line)
    <tr>
      <td colspan="2">{{ $line['receiptLineName'] ?? 'Item' }} [{{ $line['receiptLineHSCode'] ?? '' }}]</td>
    </tr>
    <tr>
      <td>{{ number_format((float)($line['receiptLineQuantity'] ?? 0), 2) }} x {{ number_format((float)($line['receiptLinePrice'] ?? 0), 2) }} ({{ $line['taxCode'] ?? '' }})</td>
      <td class="r">{{ number_format((float)($line['receiptLineTotal'] ?? 0), 2) }}</td>
    </tr>
    @endforeach
  </table>
  <div class="hr"></div>
  <table>
    @foreach($receipt->taxes ?? [] as $tax)
    <tr>
      <td>Tax {{ $tax['taxCode'] ?? '' }} ({{ isset($tax['taxPercent']) && $tax['taxPercent'] !== null ? number_format((float)$tax['taxPercent'], 2).'%' : 'Ex' }})</td>
      <td class="r">{{ number_format((float)($tax['taxAmount'] ?? 0), 2) }}</td>
    </tr>
    @endforeach
    <tr class="bold">
      <td>TOTAL ({{ $receipt->currency }})</td>
      <td class="r">{{ number_format((float)$receipt->receipt_total, 2) }}</td>
    </tr>
  </table>
  <div class="hr"></div>
  <div class="center bold">VERIFY AT https://receipt.zimra.org/</div>
  <div class="center bold" style="font-size: 9pt; margin: 4px 0;">{{ $receipt->verification_code }}</div>
  @if(!empty($qrImage))
    <div class="center" style="margin: 6px 0;">
      <img src="{{ $qrImage }}" alt="ZIMRA QR Code" style="width: 38mm; height: 38mm;" />
    </div>
  @endif
  <div class="center" style="font-size: 6.5pt; word-break: break-all;">{{ $receipt->qr_url }}</div>
  <div class="hr"></div>
  <div class="center">Thank you for your business</div>
</body>
</html>
