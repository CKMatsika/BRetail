<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Per-Load &amp; Per-Truck Income Statement (P&amp;L) — {{ $company->name ?? 'Betterlink One' }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 28px; font-size: 12px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #065f46; padding-bottom: 12px; margin-bottom: 16px; }
        .brand { font-size: 18px; font-weight: 700; color: #065f46; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 16px; }
        .card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; background: #f8fafc; }
        .card .label { font-size: 10px; text-transform: uppercase; color: #64748b; }
        .card .val { font-size: 16px; font-weight: 700; margin-top: 2px; }
        h2 { font-size: 14px; color: #065f46; margin: 18px 0 8px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #f1f5f9; font-weight: 600; font-size: 11px; }
        .num { text-align: right; }
        @media print { .no-print { display: none; } body { margin: 10px; } }
    </style>
</head>
<body>
    <div class="no-print" style="text-align:right;margin-bottom:12px;">
        <button onclick="window.print()" style="background:#065f46;color:#fff;border:none;padding:8px 14px;border-radius:6px;cursor:pointer;font-weight:600;">Print / Save P&amp;L PDF</button>
    </div>
    <div class="header">
        <div>
            <div class="brand">{{ $company->name ?? 'Betterlink Logistics' }}</div>
            <div style="font-size:14px;font-weight:600;margin-top:4px;">Periodic Income Statement (P&amp;L) — Per Truck &amp; Per Load</div>
            <div style="color:#475569;margin-top:2px;">Period: {{ $pnl['period']['from'] }} to {{ $pnl['period']['to'] }}</div>
        </div>
        <div style="text-align:right;color:#475569;font-size:11px;">
            <div>Generated: {{ $generatedAt }}</div>
            <div>Betterlink One ERP — Live GL Synced</div>
        </div>
    </div>

    <div class="grid">
        <div class="card"><div class="label">Total Freight Revenue</div><div class="val">${{ number_format($pnl['totals']['revenue_usd'], 2) }}</div></div>
        <div class="card"><div class="label">Total Direct &amp; Fleet Costs</div><div class="val">${{ number_format($pnl['totals']['total_cost_usd'], 2) }}</div></div>
        <div class="card"><div class="label">Net Logistics Profit</div><div class="val" style="color:{{ $pnl['totals']['net_profit_usd'] >= 0 ? '#065f46' : '#991b1b' }};">${{ number_format($pnl['totals']['net_profit_usd'], 2) }}</div></div>
        <div class="card"><div class="label">Net Profit Margin</div><div class="val">{{ $pnl['totals']['margin_percent'] }}%</div></div>
    </div>

    <h2>1. Income Statement Per Truck</h2>
    <table>
        <thead><tr><th>Truck Reg</th><th class="num">Trips</th><th class="num">Revenue USD</th><th class="num">Direct Trip Costs</th><th class="num">Fleet Fuel &amp; Maint</th><th class="num">Total Cost</th><th class="num">Net Profit</th><th class="num">Margin %</th></tr></thead>
        <tbody>
            @foreach($pnl['per_truck'] as $tr)
                <tr>
                    <td><strong>{{ $tr['truck_reg'] }}</strong></td>
                    <td class="num">{{ $tr['trips_count'] }}</td>
                    <td class="num">${{ number_format($tr['revenue_usd'], 2) }}</td>
                    <td class="num">${{ number_format($tr['direct_trip_costs_usd'], 2) }}</td>
                    <td class="num">${{ number_format($tr['fleet_fuel_maint_usd'], 2) }}</td>
                    <td class="num">${{ number_format($tr['total_cost_usd'], 2) }}</td>
                    <td class="num"><strong>${{ number_format($tr['net_profit_usd'], 2) }}</strong></td>
                    <td class="num">{{ $tr['margin_percent'] }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>2. Income Statement Per Load</h2>
    <table>
        <thead><tr><th>Load # &amp; Date</th><th>Client &amp; Route</th><th>Truck</th><th class="num">Revenue</th><th class="num">Subcontract</th><th class="num">Clearing/Demurrage</th><th class="num">Trip Exp</th><th class="num">Net Profit</th><th class="num">Margin %</th></tr></thead>
        <tbody>
            @foreach($pnl['per_load'] as $l)
                <tr>
                    <td><strong>{{ $l['load_number'] }}</strong> ({{ $l['loading_date'] }})</td>
                    <td>{{ $l['client_name'] }} · {{ $l['route'] }}</td>
                    <td>{{ $l['truck_reg'] }}</td>
                    <td class="num">${{ number_format($l['revenue_usd'], 2) }}</td>
                    <td class="num">${{ number_format($l['subcontractor_cost_usd'], 2) }}</td>
                    <td class="num">${{ number_format($l['clearing_demurrage_usd'], 2) }}</td>
                    <td class="num">${{ number_format($l['trip_expenses_usd'], 2) }}</td>
                    <td class="num"><strong>${{ number_format($l['net_profit_usd'], 2) }}</strong></td>
                    <td class="num">{{ $l['margin_percent'] }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
