<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $isXReport ? 'X-REPORT (LIVE)' : 'FISCAL DAY Z-REPORT' }} — Day #{{ $fiscalDay->fiscal_day_no }}</title>
<style>
  @page { size: A4; margin: 14mm; }
  body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9pt; color: #0f172a; margin: 0; line-height: 1.4; }
  .head { border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
  .title { font-size: 16pt; font-weight: 700; margin: 0; }
  .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
  .meta td { border: 1px solid #cbd5e1; padding: 7px 9px; background: #f8fafc; font-size: 8.5pt; width: 50%; vertical-align: top; }
  table.counters { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
  table.counters th { background: #0f172a; color: #fff; text-align: left; padding: 7px 8px; font-size: 8pt; text-transform: uppercase; }
  table.counters td { border-bottom: 1px solid #e2e8f0; padding: 6px 8px; font-size: 8.5pt; }
  table.counters th.r, table.counters td.r { text-align: right; }
  .sig-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 10px; font-size: 8pt; }
  .mono { font-family: DejaVu Sans Mono, Courier New, monospace; font-size: 7.5pt; word-break: break-all; }
</style>
</head>
<body>
  <div class="head">
    <div class="title">{{ $isXReport ? 'FISCAL DAY X-REPORT (INTERIM)' : 'ZIMRA FISCAL DAY Z-REPORT' }}</div>
    <div style="color:#475569; margin-top: 3px;">
      {{ $device->taxpayer_name }} &nbsp;|&nbsp; TIN: {{ $device->taxpayer_tin }} &nbsp;|&nbsp; VAT: {{ $device->vat_number ?: 'N/A' }}
    </div>
  </div>

  <table class="meta">
    <tr>
      <td>
        <strong>Device ID:</strong> {{ sprintf('%010d', $device->device_id) }}<br>
        <strong>Serial No:</strong> {{ $device->serial_no }}<br>
        <strong>Branch:</strong> {{ $device->branch_name ?: 'Head Office' }}<br>
        <strong>Environment:</strong> {{ strtoupper($device->environment) }}
      </td>
      <td>
        <strong>Fiscal Day No:</strong> {{ $fiscalDay->fiscal_day_no }}<br>
        <strong>Status:</strong> {{ $fiscalDay->status }}<br>
        <strong>Opened At:</strong> {{ $fiscalDay->opened_at?->format('d M Y H:i:s') }}<br>
        <strong>Closed At:</strong> {{ $fiscalDay->closed_at?->format('d M Y H:i:s') ?: 'Still Open (X-Report)' }}<br>
        <strong>Receipts Fiscalised:</strong> {{ $fiscalDay->receipt_count }}
      </td>
    </tr>
  </table>

  <table class="counters">
    <thead>
      <tr>
        <th>Counter Type</th>
        <th>Currency</th>
        <th>Tax / Payment Qualifier</th>
        <th class="r">Amount</th>
      </tr>
    </thead>
    <tbody>
      @forelse($counters as $c)
      <tr>
        <td><strong>{{ $c['fiscalCounterType'] }}</strong></td>
        <td>{{ $c['fiscalCounterCurrency'] }}</td>
        <td>
          @if(($c['fiscalCounterType'] ?? '') === 'BalanceByMoneyType')
            {{ $c['fiscalCounterMoneyType'] ?? 'Other' }}
          @else
            Tax ID #{{ $c['fiscalCounterTaxID'] ?? '-' }}
            ({{ isset($c['fiscalCounterTaxPercent']) && $c['fiscalCounterTaxPercent'] !== null ? number_format((float)$c['fiscalCounterTaxPercent'], 2).'%' : 'Exempt' }})
          @endif
        </td>
        <td class="r">{{ number_format((float)($c['fiscalCounterValue'] ?? 0), 2) }}</td>
      </tr>
      @empty
      <tr>
        <td colspan="4" style="text-align:center; color:#64748b; padding:14px;">No fiscalised transactions recorded for this fiscal day.</td>
      </tr>
      @endforelse
    </tbody>
  </table>

  <div class="sig-box">
    <strong>Cryptographic Signatures (ZIMRA FDMS v7.2 Section 13.3.1)</strong><br>
    <div class="mono" style="margin-top:4px;">
      <strong>Device Hash:</strong> {{ $fiscalDay->device_signature['hash'] ?? 'Pending CloseDay' }}<br>
      <strong>Server Hash:</strong> {{ $fiscalDay->server_signature['hash'] ?? 'Pending CloseDay' }}
    </div>
  </div>
</body>
</html>
