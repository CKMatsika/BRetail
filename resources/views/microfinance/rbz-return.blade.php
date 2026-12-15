<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>RBZ Microfinance Portfolio &amp; Provisioning Return — {{ $company->name ?? 'Betterlink One' }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 28px; font-size: 12px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #065f46; padding-bottom: 12px; margin-bottom: 18px; }
        .brand { font-size: 18px; font-weight: 700; color: #065f46; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 18px; }
        .card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; background: #f8fafc; }
        .card .label { font-size: 10px; text-transform: uppercase; color: #64748b; }
        .card .val { font-size: 17px; font-weight: 700; margin-top: 2px; }
        h2 { font-size: 14px; color: #065f46; margin: 18px 0 8px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #f1f5f9; font-weight: 600; font-size: 11px; }
        .num { text-align: right; }
        @media print { .no-print { display: none; } body { margin: 10px; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:14px; text-align:right;">
        <button onclick="window.print()" style="background:#065f46;color:#fff;border:none;padding:8px 14px;border-radius:6px;cursor:pointer;font-weight:600;">Print / Save RBZ Return PDF</button>
    </div>

    <div class="header">
        <div>
            <div class="brand">{{ $company->name ?? 'Microfinance Institution' }}</div>
            <div style="font-size:14px;font-weight:600;margin-top:4px;">RBZ Prudential Loan Book, PAR Aging &amp; Provisioning Pack</div>
            <div style="color:#475569;margin-top:2px;">Microfinance Act [Chapter 24:29] · Zimbabwe Credit-Only MFI Return</div>
        </div>
        <div style="text-align:right;color:#475569;font-size:11px;">
            <div>Generated: {{ $generatedAt }}</div>
            <div>Betterlink One Enterprise ERP</div>
        </div>
    </div>

    <div class="grid">
        <div class="card">
            <div class="label">Gross Loan Portfolio</div>
            <div class="val">{{ number_format($portfolio['summary']['gross_loan_portfolio'], 2) }}</div>
        </div>
        <div class="card">
            <div class="label">PAR &gt; 30 Days</div>
            <div class="val" style="color:#b45309;">{{ $portfolio['summary']['par_30_ratio'] }}%</div>
        </div>
        <div class="card">
            <div class="label">NPL (PAR &gt; 90 Days)</div>
            <div class="val" style="color:#991b1b;">{{ $portfolio['summary']['par_90_ratio'] }}%</div>
        </div>
        <div class="card">
            <div class="label">RBZ Required Provision</div>
            <div class="val" style="color:#065f46;">{{ number_format($portfolio['summary']['required_provision'], 2) }}</div>
        </div>
    </div>

    <h2>1. IFRS 9 3-Stage ECL &amp; RBZ Regulatory Reserve Reconciliation</h2>
    <table>
        <thead>
            <tr>
                <th>IFRS 9 Stage</th>
                <th class="num">Loans</th>
                <th class="num">EAD</th>
                <th class="num">PD %</th>
                <th class="num">IFRS 9 ECL</th>
            </tr>
        </thead>
        <tbody>
            @foreach($portfolio['ifrs9_stages'] ?? [] as $st)
                <tr>
                    <td><strong>{{ $st['label'] }}</strong></td>
                    <td class="num">{{ $st['count'] }}</td>
                    <td class="num">{{ number_format($st['ead'], 2) }}</td>
                    <td class="num">{{ $st['pd_percent'] }}%</td>
                    <td class="num"><strong>{{ number_format($st['ecl'], 2) }}</strong></td>
                </tr>
            @endforeach
            <tr>
                <td colspan="4"><strong>Total IFRS 9 ECL (P&amp;L Expense — 5910)</strong></td>
                <td class="num"><strong>{{ number_format($portfolio['summary']['ifrs9_total_ecl'] ?? 0, 2) }}</strong></td>
            </tr>
            <tr>
                <td colspan="4"><strong>RBZ Prudential Provision Required</strong></td>
                <td class="num"><strong>{{ number_format($portfolio['summary']['required_provision'], 2) }}</strong></td>
            </tr>
            <tr>
                <td colspan="4"><strong>Regulatory Credit Risk Reserve Transfer (Equity — 3250)</strong></td>
                <td class="num"><strong>{{ number_format($portfolio['summary']['rbz_regulatory_reserve_transfer'] ?? 0, 2) }}</strong></td>
            </tr>
        </tbody>
    </table>

    <h2>2. RBZ Prudential Classification &amp; Loan Loss Provisioning</h2>
    <table>
        <thead>
            <tr>
                <th>RBZ Classification</th>
                <th class="num">Loans</th>
                <th class="num">Outstanding Balance</th>
                <th class="num">RBZ Rate</th>
                <th class="num">Required Provision</th>
            </tr>
        </thead>
        <tbody>
            @foreach($portfolio['rbz_buckets'] as $b)
                <tr>
                    <td><strong>{{ $b['label'] }}</strong></td>
                    <td class="num">{{ $b['count'] }}</td>
                    <td class="num">{{ number_format($b['balance'], 2) }}</td>
                    <td class="num">{{ $b['rate'] }}%</td>
                    <td class="num"><strong>{{ number_format($b['provision'], 2) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>2. Multi-Branch Portfolio Performance</h2>
    <table>
        <thead>
            <tr>
                <th>Branch</th>
                <th class="num">Active Loans</th>
                <th class="num">Gross Book</th>
                <th class="num">PAR &gt; 30 Balance</th>
                <th class="num">PAR 30 (%)</th>
                <th class="num">Provision</th>
            </tr>
        </thead>
        <tbody>
            @forelse($portfolio['branch_scorecard'] as $br)
                <tr>
                    <td><strong>{{ $br['branch_name'] }}</strong></td>
                    <td class="num">{{ $br['loan_count'] }}</td>
                    <td class="num">{{ number_format($br['outstanding_balance'], 2) }}</td>
                    <td class="num">{{ number_format($br['par_30_balance'], 2) }}</td>
                    <td class="num">{{ $br['par_30_ratio'] }}%</td>
                    <td class="num">{{ number_format($br['required_provision'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6">No active loans across branches.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>3. Sector &amp; Gender Outreach (RBZ Return Annex)</h2>
    <table>
        <thead>
            <tr>
                <th>Economic Sector</th>
                <th class="num">Loans</th>
                <th class="num">Outstanding Balance</th>
            </tr>
        </thead>
        <tbody>
            @forelse($portfolio['sector_breakdown'] as $sec)
                <tr>
                    <td>{{ $sec['sector_label'] }}</td>
                    <td class="num">{{ $sec['loan_count'] }}</td>
                    <td class="num">{{ number_format($sec['outstanding_balance'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No sector exposure recorded.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table>
        <thead>
            <tr>
                <th>Borrower Gender</th>
                <th class="num">Loans</th>
                <th class="num">Outstanding Balance</th>
            </tr>
        </thead>
        <tbody>
            @forelse($portfolio['gender_breakdown'] as $g)
                <tr>
                    <td>{{ $g['gender'] }}</td>
                    <td class="num">{{ $g['loan_count'] }}</td>
                    <td class="num">{{ number_format($g['outstanding_balance'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No gender outreach recorded.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
