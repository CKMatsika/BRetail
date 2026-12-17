<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $company?->name ?? 'Betterlink One' }} — Read-Only External Auditor Portal</title>
    <style>
        * { box-sizing: border-box; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { margin: 0; background: #f3f6f4; color: #0f172a; }
        header { background: linear-gradient(135deg, #072720, #0d5c46); color: #fff; padding: 20px 28px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
        header h1 { margin: 0; font-size: 20px; }
        header p { margin: 4px 0 0; font-size: 12.5px; color: #bfe6d5; }
        .badge { display: inline-block; padding: 4px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .badge.ro { background: #fef3c7; color: #92400e; }
        .badge.high { background: #fee2e2; color: #991b1b; }
        .badge.med { background: #fef3c7; color: #92400e; }
        .badge.ok { background: #d1fae5; color: #065f46; }
        main { max-width: 1200px; margin: 20px auto; padding: 0 18px 40px; }
        .grid4 { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin-bottom: 18px; }
        .card { background: #fff; border: 1px solid #dce5e0; border-radius: 10px; padding: 16px; margin-bottom: 16px; }
        .card h2 { margin: 0 0 10px; font-size: 16px; color: #082921; }
        .stat strong { display: block; font-size: 24px; margin-top: 6px; color: #0d5c46; }
        .stat span { font-size: 12px; color: #64748b; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid #e5ece8; }
        th { background: #f8faf9; font-size: 11.5px; text-transform: uppercase; color: #475569; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .print-btn { background: #e2b857; color: #082921; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 700; cursor: pointer; }
        @media print { .print-btn { display: none; } }
    </style>
</head>
<body>
<header>
    <div>
        <h1>{{ $company?->name ?? 'Client Entity' }} &middot; External Auditor Portal</h1>
        <p>Issued to <strong>{{ $pass->auditor_name }}</strong> ({{ $pass->auditor_firm_name }}) &middot; {{ $pass->fiscal_year }} &middot; Valid until {{ $pass->expires_at->format('Y-m-d H:i') }}</p>
    </div>
    <div style="display:flex;gap:10px;align-items:center;">
        <span class="badge ro">Read-Only Zero-Edit Access</span>
        <button class="print-btn" onclick="window.print()">Print / Save Audit Pack PDF</button>
    </div>
</header>
<main>
    <div class="grid4">
        <div class="card stat"><span>Total Assets</span><strong>${{ number_format($trial_balance['assets'], 2) }}</strong></div>
        <div class="card stat"><span>Total Liabilities</span><strong>${{ number_format($trial_balance['liabilities'], 2) }}</strong></div>
        <div class="card stat"><span>Total Revenue</span><strong>${{ number_format($trial_balance['income'], 2) }}</strong></div>
        <div class="card stat"><span>Net Profit / (Loss)</span><strong>${{ number_format($trial_balance['net_profit'], 2) }}</strong></div>
    </div>

    <div class="card">
        <h2>1. ISA 240 — 100% Population GL Forensic Scanner ({{ $forensic_scan['summary']['batches_scanned'] }} Journals / {{ $forensic_scan['summary']['lines_scanned'] }} Lines)</h2>
        @if(count($forensic_scan['flags']) === 0)
            <p><span class="badge ok">Clean</span> Zero ISA 240 high/medium anomalies detected across 100% of posted journals.</p>
        @else
            <table>
                <thead><tr><th>ISA</th><th>Severity</th><th>Journal #</th><th>Date</th><th class="num">Amount (USD)</th><th>Forensic Detail</th></tr></thead>
                <tbody>
                @foreach($forensic_scan['flags'] as $f)
                    <tr>
                        <td><strong>{{ $f['isa'] }}</strong></td>
                        <td><span class="badge {{ $f['severity'] === 'high' ? 'high' : 'med' }}">{{ $f['severity'] }}</span></td>
                        <td>{{ $f['journal'] }}</td>
                        <td>{{ $f['date'] }}</td>
                        <td class="num">${{ number_format($f['amount_usd'], 2) }}</td>
                        <td>{{ $f['detail'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card">
        <h2>2. Live Trial Balance (Posted &amp; Immutable GL)</h2>
        <table>
            <thead><tr><th>Code</th><th>Account Name</th><th>Type</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Closing Balance</th></tr></thead>
            <tbody>
            @foreach($trial_balance['rows'] as $row)
                @if($row['debit'] != 0 || $row['credit'] != 0)
                <tr>
                    <td><strong>{{ $row['code'] }}</strong></td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ strtoupper($row['type']) }}</td>
                    <td class="num">${{ number_format($row['debit'], 2) }}</td>
                    <td class="num">${{ number_format($row['credit'], 2) }}</td>
                    <td class="num"><strong>${{ number_format($row['closing'], 2) }}</strong></td>
                </tr>
                @endif
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>3. General Ledger Drill-Down (Latest 100 Posted Journal Batches)</h2>
        <table>
            <thead><tr><th>Journal #</th><th>Date</th><th>Source</th><th>Description</th><th class="num">Total Debit</th></tr></thead>
            <tbody>
            @foreach($gl_entries as $b)
                <tr>
                    <td><strong>{{ $b->number }}</strong></td>
                    <td>{{ $b->date }}</td>
                    <td>{{ strtoupper($b->source_type ?? 'MANUAL') }}</td>
                    <td>{{ $b->description }}</td>
                    <td class="num">${{ number_format($b->lines->sum('debit'), 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>4. Immutable System Audit Trail (Latest 60 Events)</h2>
        <table>
            <thead><tr><th>Timestamp</th><th>Action</th><th>Subject</th></tr></thead>
            <tbody>
            @foreach($audit_logs as $log)
                <tr>
                    <td>{{ $log->created_at }}</td>
                    <td><strong>{{ $log->action }}</strong></td>
                    <td>{{ $log->subject }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
