<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>LSZ Section 81 &amp; By-Law 71C Trust Audit Pack — {{ $company->name ?? 'Law Firm' }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 28px; font-size: 13px; }
        .header { display: flex; justify-content: space-between; border-bottom: 3px solid #145e4b; padding-bottom: 12px; margin-bottom: 18px; }
        h1 { margin: 0 0 4px; font-size: 20px; color: #145e4b; }
        h2 { font-size: 14px; margin: 20px 0 8px; border-bottom: 1px solid #cbd5e1; padding-bottom: 4px; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; margin-bottom: 18px; }
        .grid small { display: block; font-size: 11px; color: #64748b; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { border: 1px solid #e2e8f0; padding: 7px 10px; text-align: left; }
        th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; color: #475569; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .ok { background: #ecfdf5; color: #065f46; padding: 8px 12px; border: 1px solid #6ee7b7; border-radius: 8px; margin-bottom: 14px; font-weight: 700; }
        .sigs { display: grid; grid-template-columns: repeat(2, 1fr); gap: 24px; margin-top: 32px; }
        .sig-box { border-top: 1px solid #64748b; padding-top: 6px; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1>LAW SOCIETY OF ZIMBABWE (LSZ) — TRUST AUDIT PACK</h1>
            <div><strong>{{ $company->name ?? 'Law Firm' }}</strong> · Legal Practitioners Act [Chapter 27:07] s.13 &amp; s.81 · By-Laws 70E &amp; 71C</div>
        </div>
        <div style="text-align:right;">
            <div>Generated: <strong>{{ now()->toDateString() }}</strong></div>
            <button class="no-print" onclick="window.print()" style="margin-top:6px;background:#145e4b;color:#fff;border:0;padding:6px 14px;border-radius:6px;cursor:pointer;">Print / Save PDF for Auditor</button>
        </div>
    </div>

    @php($rec = $dash['trust_reconciliation'])
    <div class="ok">
        LSZ Trust Status: {{ $rec['is_reconciled'] ? 'BALANCED & ZERO OVERDRAWN CLIENT LEDGERS ✓' : 'REQUIRES RECONCILIATION REVIEW' }}
    </div>

    <div class="grid">
        <div><small>Client Sub-Ledger Total</small><strong>{{ $dash['currency'] }} {{ number_format((float)$rec['sub_ledger_total'], 2) }}</strong></div>
        <div><small>GL 1090 Trust Bank</small><strong>{{ $dash['currency'] }} {{ number_format((float)$rec['gl_trust_bank_1090'], 2) }}</strong></div>
        <div><small>GL 2090 Trust Creditors</small><strong>{{ $dash['currency'] }} {{ number_format((float)$rec['gl_trust_creditors_2090'], 2) }}</strong></div>
        <div><small>Active Matters</small><strong>{{ $dash['summary']['active_matters'] }}</strong></div>
    </div>

    <h2>Part 1 — Certified Monthly 3-Way Trust Reconciliations (By-Law 71C)</h2>
    <table>
        <thead><tr><th>Month</th><th>Statement Date</th><th class="num">Bank Statement</th><th class="num">Adjusted Bank</th><th class="num">Cashbook (1090)</th><th class="num">Client Ledgers</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($dash['trust_reconciliations'] as $r)
                <tr>
                    <td><strong>{{ $r['reconciliation_month'] }}</strong></td>
                    <td>{{ $r['statement_date'] }}</td>
                    <td class="num">{{ number_format((float)$r['bank_statement_balance'], 2) }}</td>
                    <td class="num">{{ number_format((float)$r['adjusted_bank_balance'], 2) }}</td>
                    <td class="num">{{ number_format((float)$r['trust_cashbook_balance'], 2) }}</td>
                    <td class="num">{{ number_format((float)$r['client_subledger_total'], 2) }}</td>
                    <td><strong>{{ $r['is_balanced'] ? 'CERTIFIED ✓' : 'VARIANCE' }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:#64748b;">No monthly 3-way trust reconciliations saved yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Part 2 — Individual Client Trust Balances Schedule (Proof of Zero Overdrawn Accounts)</h2>
    <table>
        <thead><tr><th>Matter #</th><th>Client Name</th><th>Matter Title</th><th>By-Law 70E Last Statement</th><th class="num">Trust Balance ({{ $dash['currency'] }})</th></tr></thead>
        <tbody>
            @foreach($dash['matters'] as $m)
                <tr>
                    <td><strong>{{ $m['matter_number'] }}</strong></td>
                    <td>{{ $m['client_name'] }}</td>
                    <td>{{ $m['title'] }}</td>
                    <td>{{ $m['last_statement_sent_at'] ? substr($m['last_statement_sent_at'], 0, 10) : 'Pending' }}</td>
                    <td class="num"><strong>{{ number_format((float)$m['trust_balance'], 2) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="sigs">
        <div class="sig-box"><strong>Managing Partner Certification:</strong> ________________________</div>
        <div class="sig-box"><strong>LSZ-Registered External Auditor:</strong> ________________________</div>
    </div>
</body>
</html>
