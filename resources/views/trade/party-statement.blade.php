<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $role === 'customer' ? 'Customer' : 'Supplier' }} Statement — {{ $party['name'] }}</title>
    <style>
        * { box-sizing: border-box; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { margin: 0; padding: 28px; color: #0f172a; background: #fff; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0d5c46; padding-bottom: 16px; margin-bottom: 18px; }
        .top h1 { margin: 0; font-size: 22px; color: #0d5c46; }
        .meta { font-size: 12.5px; color: #475569; margin-top: 4px; }
        .party-box { background: #f8faf9; border: 1px solid #dce5e0; border-radius: 8px; padding: 14px; margin-bottom: 18px; display: flex; justify-content: space-between; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { padding: 9px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f1f5f9; text-transform: uppercase; font-size: 11px; color: #475569; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .totals { margin-top: 18px; display: flex; justify-content: flex-end; }
        .totals table { width: 320px; }
        .print-bar { margin-bottom: 16px; display: flex; justify-content: flex-end; gap: 8px; }
        .btn { background: #0d5c46; color: #fff; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 700; cursor: pointer; }
        @media print { .print-bar { display: none; } body { padding: 10px; } }
    </style>
</head>
<body>
<div class="print-bar">
    <button class="btn" onclick="window.print()">Print / Save PDF Statement</button>
</div>
<div class="top">
    <div>
        @if($company->logo_url)
            <img src="{{ $company->logo_url }}" alt="Logo" style="height:48px;margin-bottom:6px;display:block;">
        @endif
        <h1>{{ $company->name }}</h1>
        <div class="meta">{{ $company->settings['address'] ?? '' }} &middot; {{ $company->settings['phone'] ?? '' }} &middot; {{ $company->settings['contact_email'] ?? '' }}</div>
        @if(!empty($company->settings['vat_number']))
            <div class="meta">VAT #: {{ $company->settings['vat_number'] }} &middot; TIN: {{ $company->settings['tax_id'] ?? '' }}</div>
        @endif
    </div>
    <div style="text-align:right;">
        <strong style="font-size:18px;color:#0f172a;">{{ $role === 'customer' ? 'CUSTOMER STATEMENT OF ACCOUNT' : 'SUPPLIER STATEMENT & LEDGER' }}</strong>
        <div class="meta">As at: <strong>{{ $as_at }}</strong> &middot; Currency: <strong>{{ $currency }}</strong></div>
    </div>
</div>

<div class="party-box">
    <div>
        <div style="font-size:11px;text-transform:uppercase;color:#64748b;font-weight:700;">{{ $role === 'customer' ? 'Account Holder (Debtor)' : 'Supplier (Creditor)' }}</div>
        <strong style="font-size:16px;">{{ $party['name'] }}</strong>
        <div class="meta">{{ $party['email'] ?? '' }} {{ $party['phone'] ? '· '.$party['phone'] : '' }}</div>
        <div class="meta">{{ $party['address'] ?? '' }}</div>
    </div>
    <div style="text-align:right;">
        <div style="font-size:11px;text-transform:uppercase;color:#64748b;font-weight:700;">Closing Balance Due</div>
        <strong style="font-size:22px;color:#0d5c46;">{{ $currency }} {{ number_format($totals['closing_balance'], 2) }}</strong>
        @if($totals['unallocated_credit'] > 0)
            <div class="meta" style="color:#065f46;">Unallocated Credit Available: {{ $currency }} {{ number_format($totals['unallocated_credit'], 2) }}</div>
        @endif
    </div>
</div>

<table>
    <thead>
        <tr>
            <th>Date</th>
            <th>Document #</th>
            <th>Type</th>
            <th>Reference</th>
            <th class="num">Debit ({{ $currency }})</th>
            <th class="num">Credit ({{ $currency }})</th>
            <th class="num">Running Balance</th>
        </tr>
    </thead>
    <tbody>
    @forelse($entries as $e)
        <tr>
            <td>{{ $e['date'] }}</td>
            <td><strong>{{ $e['number'] }}</strong></td>
            <td>{{ strtoupper(str_replace('_', ' ', $e['kind'])) }}</td>
            <td>{{ $e['reference'] ?: '—' }}</td>
            <td class="num">{{ $e['debit'] > 0 ? number_format($e['debit'], 2) : '—' }}</td>
            <td class="num">{{ $e['credit'] > 0 ? number_format($e['credit'], 2) : '—' }}</td>
            <td class="num"><strong>{{ number_format($e['running_balance'], 2) }}</strong></td>
        </tr>
    @empty
        <tr><td colspan="7" style="text-align:center;color:#64748b;padding:20px;">No posted transactions for this account yet.</td></tr>
    @endforelse
    </tbody>
</table>

<div class="totals">
    <table>
        <tr><td>Total Debits</td><td class="num">{{ $currency }} {{ number_format($totals['debit'], 2) }}</td></tr>
        <tr><td>Total Credits</td><td class="num">{{ $currency }} {{ number_format($totals['credit'], 2) }}</td></tr>
        <tr style="background:#f0fdf4;font-weight:700;"><td>Closing Balance</td><td class="num">{{ $currency }} {{ number_format($totals['closing_balance'], 2) }}</td></tr>
    </table>
</div>

@if(!empty($company->settings['banking_details']))
<div style="margin-top:24px;padding:12px;background:#f8faf9;border:1px solid #dce5e0;border-radius:8px;font-size:12px;">
    <strong>Banking &amp; Remittance Details:</strong>
    <pre style="margin:6px 0 0;font-family:inherit;white-space:pre-line;">{{ $company->settings['banking_details'] }}</pre>
</div>
@endif
</body>
</html>
