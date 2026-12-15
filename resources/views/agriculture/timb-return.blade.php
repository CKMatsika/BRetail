<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>TIMB Seasonal Contractor Return — {{ $company->name ?? 'Betterlink One' }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 28px; font-size: 12px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #065f46; padding-bottom: 12px; margin-bottom: 16px; }
        .brand { font-size: 18px; font-weight: 700; color: #065f46; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 16px; }
        .card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; background: #f8fafc; }
        .card .label { font-size: 10px; text-transform: uppercase; color: #64748b; }
        .card .val { font-size: 16px; font-weight: 700; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #f1f5f9; font-weight: 600; font-size: 11px; }
        .num { text-align: right; }
        @media print { .no-print { display: none; } body { margin: 10px; } }
    </style>
</head>
<body>
    <div class="no-print" style="text-align:right;margin-bottom:12px;">
        <button onclick="window.print()" style="background:#065f46;color:#fff;border:none;padding:8px 14px;border-radius:6px;cursor:pointer;font-weight:600;">Print / Save TIMB Return PDF</button>
    </div>
    <div class="header">
        <div>
            <div class="brand">{{ $company->name ?? 'Tobacco Contracting Merchant' }}</div>
            <div style="font-size:14px;font-weight:600;margin-top:4px;">TIMB Zimbabwe — Licensed Contractor Seasonal Return</div>
            <div style="color:#475569;margin-top:2px;">Growers, Hectarage, Minimum Input Package Compliance, Stop-Order Recoveries &amp; RBZ Split</div>
        </div>
        <div style="text-align:right;color:#475569;font-size:11px;">
            <div>Generated: {{ $generatedAt }}</div>
            <div>Betterlink One Enterprise ERP</div>
        </div>
    </div>

    <div class="grid">
        <div class="card"><div class="label">Contracted Growers / Ha</div><div class="val">{{ $board['summary']['grower_count'] }} / {{ $board['summary']['total_hectares'] }} ha</div></div>
        <div class="card"><div class="label">Inputs Disbursed (USD)</div><div class="val">${{ number_format($board['summary']['total_inputs_disbursed_usd'], 2) }}</div></div>
        <div class="card"><div class="label">Leaf Bought / Avg Price</div><div class="val">{{ number_format($board['summary']['total_kg_bought'], 1) }} kg (${{ $board['summary']['avg_price_per_kg'] }}/kg)</div></div>
        <div class="card"><div class="label">Stop-Order Recovered</div><div class="val" style="color:#065f46;">${{ number_format($board['summary']['total_recovered_usd'], 2) }}</div></div>
    </div>

    <table>
        <thead>
            <tr>
                <th>TIMB Grower #</th>
                <th>Grower Name &amp; District</th>
                <th class="num">Ha</th>
                <th class="num">TIMB Min (USD)</th>
                <th class="num">Inputs Issued</th>
                <th class="num">Kg Bought</th>
                <th class="num">Recovered</th>
                <th class="num">Balance</th>
                <th>ALP / Woodlot</th>
            </tr>
        </thead>
        <tbody>
            @foreach($board['growers'] as $g)
                <tr>
                    <td><strong>{{ $g['timb_grower_number'] }}</strong></td>
                    <td>{{ $g['full_name'] }} ({{ $g['district'] ?? '—' }})</td>
                    <td class="num">{{ $g['contracted_hectares'] }}</td>
                    <td class="num">${{ number_format($g['timb_min_total_usd'], 2) }}</td>
                    <td class="num">${{ number_format($g['inputs_disbursed_usd'], 2) }}</td>
                    <td class="num">{{ number_format($g['total_kg_delivered'], 1) }}</td>
                    <td class="num">${{ number_format($g['stop_order_recovered_usd'], 2) }}</td>
                    <td class="num">${{ number_format($g['loan_balance_usd'], 2) }}</td>
                    <td>{{ $g['alp_compliant'] ? 'ALP OK' : 'ALP Flag' }} / {{ $g['woodlot_compliant'] ? 'Woodlot OK' : 'Flag' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
