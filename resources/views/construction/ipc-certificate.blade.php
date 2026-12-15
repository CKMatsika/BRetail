<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Interim Payment Certificate — {{ $ipc->certificate_number }}</title>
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
        .total { background: #ecfdf5; font-weight: 700; font-size: 14px; }
        .sigs { display: grid; grid-template-columns: repeat(2, 1fr); gap: 24px; margin-top: 32px; }
        .sig-box { border-top: 1px solid #64748b; padding-top: 6px; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1>INTERIM PAYMENT CERTIFICATE (IPC)</h1>
            <div><strong>{{ $company->name ?? 'Contractor' }}</strong> · Betterlink One Construction QS</div>
        </div>
        <div style="text-align:right;">
            <div><strong>{{ $ipc->certificate_number }}</strong> ({{ strtoupper($ipc->status) }})</div>
            <button class="no-print" onclick="window.print()" style="margin-top:6px;background:#145e4b;color:#fff;border:0;padding:6px 14px;border-radius:6px;cursor:pointer;">Print / Save PDF</button>
        </div>
    </div>

    <div class="grid">
        <div><small>Project</small><strong>{{ $project->name ?? '—' }} ({{ $project->code ?? '' }})</strong></div>
        <div><small>Client / Rep</small><strong>{{ $ipc->client_rep ?: ($project->manager_name ?? '—') }}</strong></div>
        <div><small>Valuation Date</small><strong>{{ $ipc->valuation_date?->toDateString() }}</strong></div>
        <div><small>Currency</small><strong>{{ $ipc->currency }}</strong></div>
    </div>

    <h3>Financial Valuation Summary</h3>
    <table>
        <tbody>
            <tr><td>Cumulative Gross Value of Measured Work to Date</td><td class="num">{{ $ipc->currency }} {{ number_format((float)$ipc->gross_valuation, 2) }}</td></tr>
            <tr><td>Less: Previous Certified Gross Value</td><td class="num">({{ number_format((float)$ipc->previous_certified, 2) }})</td></tr>
            <tr><td><strong>Gross Value This Valuation Period</strong></td><td class="num"><strong>{{ number_format((float)$ipc->this_period_gross, 2) }}</strong></td></tr>
            <tr><td>Less: Retention ({{ number_format((float)$ipc->retention_percent, 2) }}%)</td><td class="num">({{ number_format((float)$ipc->retention_amount, 2) }})</td></tr>
            <tr><td>Less: Advance Payment Recovery</td><td class="num">({{ number_format((float)$ipc->advance_recovery, 2) }})</td></tr>
            <tr><td>Net Amount Before VAT</td><td class="num">{{ number_format((float)$ipc->net_before_vat, 2) }}</td></tr>
            <tr><td>Add: VAT ({{ number_format((float)$ipc->vat_rate, 2) }}%)</td><td class="num">{{ number_format((float)$ipc->vat_amount, 2) }}</td></tr>
            <tr class="total"><td>NET AMOUNT CERTIFIED FOR PAYMENT</td><td class="num">{{ $ipc->currency }} {{ number_format((float)$ipc->net_payable, 2) }}</td></tr>
        </tbody>
    </table>

    @if(!empty($ipc->line_measurements))
    <h3>Measured BOQ Work Schedule</h3>
    <table>
        <thead><tr><th>Code</th><th>Description</th><th>Unit</th><th class="num">BOQ Qty</th><th class="num">Measured Qty</th><th class="num">Rate</th><th class="num">Cumulative Value</th></tr></thead>
        <tbody>
            @foreach($ipc->line_measurements as $line)
                <tr>
                    <td>{{ $line['item_code'] ?? '—' }}</td>
                    <td>{{ $line['description'] ?? '' }}</td>
                    <td>{{ $line['unit_of_measure'] ?? '' }}</td>
                    <td class="num">{{ number_format((float)($line['budget_qty'] ?? 0), 2) }}</td>
                    <td class="num">{{ number_format((float)($line['cumulative_qty'] ?? 0), 2) }}</td>
                    <td class="num">{{ number_format((float)($line['unit_rate'] ?? 0), 2) }}</td>
                    <td class="num">{{ number_format((float)($line['cumulative_value'] ?? 0), 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    <div class="sigs">
        <div class="sig-box"><strong>Certified By (Quantity Surveyor / Engineer):</strong> {{ $ipc->certified_by ?: '______________________' }}</div>
        <div class="sig-box"><strong>Approved By (Client Representative):</strong> {{ $ipc->client_rep ?: '______________________' }}</div>
    </div>
</body>
</html>
