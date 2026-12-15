<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>ZIMRA VAT7 Return — {{ $file->period_label }} — {{ $company->name ?? 'Betterlink One' }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 28px; font-size: 13px; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #145e4b; padding-bottom: 14px; margin-bottom: 20px; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; background: #e6f4ef; color: #145e4b; }
        h1 { margin: 0 0 4px; font-size: 20px; color: #145e4b; }
        h2 { font-size: 14px; margin: 20px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #cbd5e1; color: #0f172a; }
        .meta-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; margin-bottom: 18px; }
        .meta-grid small { display: block; color: #64748b; font-size: 11px; text-transform: uppercase; }
        .meta-grid strong { font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { border: 1px solid #e2e8f0; padding: 7px 10px; text-align: left; }
        th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; color: #475569; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .total-row { background: #ecfdf5; font-weight: 700; font-size: 14px; }
        .box { border: 1px solid #cbd5e1; border-radius: 8px; padding: 12px; background: #fffbeb; margin-bottom: 14px; }
        .print-btn { background: #145e4b; color: #fff; border: 0; padding: 8px 16px; border-radius: 6px; cursor: pointer; font-weight: 600; }
        @media print { .no-print { display: none !important; } body { margin: 12px; } }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1>ZIMRA VAT7 — Final Submission Working Return</h1>
            <div><strong>{{ $company->name ?? 'Organization' }}</strong> · Betterlink One Tax &amp; Statutories</div>
        </div>
        <div style="text-align:right;">
            <span class="badge">{{ strtoupper($file->status) }}</span>
            <div style="margin-top:8px;" class="no-print">
                <button class="print-btn" onclick="window.print()">Print / Save PDF</button>
            </div>
        </div>
    </div>

    <div class="meta-grid">
        <div><small>Tax Period</small><strong>{{ $file->period_label }} ({{ $file->period_start?->toDateString() }} to {{ $file->period_end?->toDateString() }})</strong></div>
        <div><small>ZIMRA Due Date</small><strong>{{ $file->due_date?->toDateString() }}</strong></div>
        <div><small>TIN / VAT Number</small><strong>{{ $profile->tin_number ?: '—' }} / {{ $profile->vat_number ?: '—' }}</strong></div>
        <div><small>Currency &amp; VAT Rate</small><strong>{{ $file->currency }} · {{ number_format((float)$file->vat_rate, 2) }}%</strong></div>
    </div>

    <h2>Part A — VAT7 Summary Computation (For TaRMS Submission)</h2>
    <table>
        <thead>
            <tr>
                <th>Box / Description</th>
                <th class="num">Taxable Value ({{ $file->currency }})</th>
                <th class="num">VAT Amount ({{ $file->currency }})</th>
            </tr>
        </thead>
        <tbody>
            <tr><td>Standard-Rated Supplies (Output)</td><td class="num">{{ number_format((float)$file->standard_rated_sales, 2) }}</td><td class="num">{{ number_format((float)$file->output_vat, 2) }}</td></tr>
            <tr><td>Zero-Rated Supplies (0%)</td><td class="num">{{ number_format((float)$file->zero_rated_sales, 2) }}</td><td class="num">0.00</td></tr>
            <tr><td>Exempt Supplies</td><td class="num">{{ number_format((float)$file->exempt_sales, 2) }}</td><td class="num">0.00</td></tr>
            <tr><td>Output VAT Adjustments</td><td class="num">—</td><td class="num">{{ number_format((float)$file->output_adjustments, 2) }}</td></tr>
            <tr><td><strong>Total Output Tax</strong></td><td class="num"><strong>{{ number_format((float)$file->standard_rated_sales + (float)$file->zero_rated_sales + (float)$file->exempt_sales, 2) }}</strong></td><td class="num"><strong>{{ number_format((float)$file->output_vat + (float)$file->output_adjustments, 2) }}</strong></td></tr>
            <tr><td>Standard-Rated Local Purchases (Input)</td><td class="num">{{ number_format((float)$file->standard_rated_purchases, 2) }}</td><td class="num">{{ number_format((float)$file->input_vat, 2) }}</td></tr>
            <tr><td>Import VAT (Bills of Entry)</td><td class="num">—</td><td class="num">{{ number_format((float)$file->import_vat, 2) }}</td></tr>
            <tr><td>Input VAT Adjustments / Disallowances</td><td class="num">—</td><td class="num">{{ number_format((float)$file->input_adjustments, 2) }}</td></tr>
            <tr><td><strong>Total Input Tax Claimed</strong></td><td class="num"><strong>{{ number_format((float)$file->standard_rated_purchases, 2) }}</strong></td><td class="num"><strong>{{ number_format((float)$file->input_vat + (float)$file->import_vat + (float)$file->input_adjustments, 2) }}</strong></td></tr>
            <tr class="total-row">
                <td colspan="2">{{ (float)$file->net_vat_payable >= 0 ? 'NET VAT PAYABLE TO ZIMRA' : 'NET VAT REFUNDABLE / CREDIT' }}</td>
                <td class="num">{{ $file->currency }} {{ number_format((float)$file->net_vat_payable, 2) }}</td>
            </tr>
        </tbody>
    </table>

    @if(!empty($file->adjustments))
    <h2>Part B — Manual Working File Adjustments</h2>
    <table>
        <thead><tr><th>Side</th><th>Description / Reason</th><th class="num">Amount ({{ $file->currency }})</th></tr></thead>
        <tbody>
            @foreach($file->adjustments as $adj)
                <tr>
                    <td>{{ strtoupper($adj['side'] ?? 'input') }}</td>
                    <td>{{ $adj['description'] ?? 'Adjustment' }}</td>
                    <td class="num">{{ number_format((float)($adj['amount'] ?? 0), 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    @if(!empty($file->cashflow_snapshot))
    <div class="box">
        <strong>Cashflow &amp; Liquidity Opinion:</strong>
        {{ $file->cashflow_snapshot['opinion'] ?? '' }}
    </div>
    @endif

    @if($file->ai_opinion)
    <div class="box" style="background:#f0fdf4;border-color:#86efac;">
        <strong>Mistral AI Statutory &amp; Audit Advisory:</strong>
        <div style="white-space:pre-line;margin-top:6px;">{{ $file->ai_opinion }}</div>
    </div>
    @endif

    <h2>Part C — Included Source Transactions ({{ collect($file->transactions_snapshot ?? [])->where('included', true)->count() }})</h2>
    <table>
        <thead>
            <tr><th>Date</th><th>Side</th><th>Document #</th><th>Counterparty</th><th class="num">Net</th><th class="num">VAT</th><th class="num">Total</th></tr>
        </thead>
        <tbody>
            @forelse(collect($file->transactions_snapshot ?? [])->where('included', true) as $tx)
                <tr>
                    <td>{{ $tx['date'] ?? '' }}</td>
                    <td>{{ strtoupper($tx['side'] ?? '') }}</td>
                    <td>{{ $tx['number'] ?? '—' }}</td>
                    <td>{{ $tx['party_name'] ?? '—' }}</td>
                    <td class="num">{{ number_format((float)($tx['net'] ?? 0), 2) }}</td>
                    <td class="num">{{ number_format((float)($tx['tax'] ?? 0), 2) }}</td>
                    <td class="num">{{ number_format((float)($tx['total'] ?? 0), 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:#64748b;">No source transactions included.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p style="font-size:11px;color:#64748b;margin-top:24px;">
        Generated by Betterlink One · Tax &amp; Statutories · ZIMRA Receipt Ref: {{ $file->zimra_receipt_number ?: 'Pending Submission' }}
    </p>
</body>
</html>
