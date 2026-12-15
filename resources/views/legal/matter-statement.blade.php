<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Fee Note &amp; Trust Statement — {{ $matter->matter_number }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 28px; font-size: 13px; }
        .header { display: flex; justify-content: space-between; border-bottom: 3px solid #145e4b; padding-bottom: 12px; margin-bottom: 18px; }
        h1 { margin: 0 0 4px; font-size: 20px; color: #145e4b; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; margin-bottom: 18px; }
        .grid small { display: block; font-size: 11px; color: #64748b; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { border: 1px solid #e2e8f0; padding: 7px 10px; text-align: left; }
        th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; color: #475569; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .total { background: #ecfdf5; font-weight: 700; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1>PRO-FORMA FEE NOTE &amp; CLIENT TRUST STATEMENT</h1>
            <div><strong>{{ $company->name ?? 'Law Firm' }}</strong> · Betterlink One Legal Practice</div>
        </div>
        <div style="text-align:right;">
            <div><strong>{{ $matter->matter_number }}</strong></div>
            <button class="no-print" onclick="window.print()" style="margin-top:6px;background:#145e4b;color:#fff;border:0;padding:6px 14px;border-radius:6px;cursor:pointer;">Print / Save PDF</button>
        </div>
    </div>

    <div class="grid">
        <div><small>Client</small><strong>{{ $matter->client_name }}</strong></div>
        <div><small>Matter</small><strong>{{ $matter->title }}</strong></div>
        <div><small>Lead Attorney</small><strong>{{ $matter->lead_attorney ?: '—' }}</strong></div>
        <div><small>Trust Balance Held</small><strong>{{ $matter->currency }} {{ number_format((float)$trustBalance, 2) }}</strong></div>
    </div>

    <h3>Part A — Fees &amp; Disbursements</h3>
    <table>
        <thead><tr><th>Date</th><th>Type</th><th>Attorney</th><th>Description</th><th class="num">Hours</th><th class="num">Amount ({{ $matter->currency }})</th></tr></thead>
        <tbody>
            @forelse($entries as $e)
                <tr>
                    <td>{{ $e->entry_date?->toDateString() }}</td>
                    <td>{{ strtoupper($e->entry_type) }}</td>
                    <td>{{ $e->attorney_name }}</td>
                    <td>{{ $e->description }}</td>
                    <td class="num">{{ $e->entry_type === 'time' ? number_format((float)$e->hours, 2) : '—' }}</td>
                    <td class="num">{{ number_format((float)$e->amount, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;color:#64748b;">No time or disbursement entries recorded.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="5">TOTAL FEES &amp; DISBURSEMENTS</td>
                <td class="num">{{ $matter->currency }} {{ number_format((float)$entries->sum('amount'), 2) }}</td>
            </tr>
        </tbody>
    </table>

    <h3>Part B — Client Trust Account Ledger (LSZ Compliant)</h3>
    <table>
        <thead><tr><th>Date</th><th>Type</th><th>Ref</th><th>Payee / Payer</th><th>Description</th><th class="num">Amount</th><th class="num">Balance</th></tr></thead>
        <tbody>
            @forelse($trusts as $t)
                <tr>
                    <td>{{ $t->transaction_date?->toDateString() }}</td>
                    <td>{{ strtoupper($t->transaction_type) }}</td>
                    <td>{{ $t->reference ?: '—' }}</td>
                    <td>{{ $t->payee_or_payer }}</td>
                    <td>{{ $t->description }}</td>
                    <td class="num">{{ $t->transaction_type === 'deposit' ? '+' : '-' }}{{ number_format((float)$t->amount, 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$t->running_balance, 2) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:#64748b;">No client trust transactions recorded for this matter.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
