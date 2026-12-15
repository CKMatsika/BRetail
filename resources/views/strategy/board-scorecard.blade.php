<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Board Strategy Scorecard — {{ $board['active_plan']['title'] }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 28px; font-size: 12px; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #065f46; padding-bottom: 12px; margin-bottom: 18px; }
        .brand { font-size: 18px; font-weight: 700; color: #065f46; }
        .meta { text-align: right; color: #475569; font-size: 11px; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 18px; }
        .card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; background: #f8fafc; }
        .card .label { font-size: 10px; text-transform: uppercase; color: #64748b; }
        .card .val { font-size: 18px; font-weight: 700; margin-top: 2px; }
        h2 { font-size: 14px; color: #065f46; margin: 18px 0 8px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #f1f5f9; font-weight: 600; font-size: 11px; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 4px; font-weight: 600; font-size: 10px; text-transform: uppercase; }
        .on_track { background: #d1fae5; color: #065f46; }
        .at_risk { background: #fef3c7; color: #92400e; }
        .off_track { background: #fee2e2; color: #991b1b; }
        .pending { background: #e2e8f0; color: #475569; }
        .vision-box { background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px; padding: 10px 12px; margin-bottom: 16px; }
        @media print { .no-print { display: none; } body { margin: 10px; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:14px; text-align:right;">
        <button onclick="window.print()" style="background:#065f46;color:#fff;border:none;padding:8px 14px;border-radius:6px;cursor:pointer;font-weight:600;">Print / Save PDF</button>
    </div>

    <div class="header">
        <div>
            <div class="brand">{{ $company->name ?? 'Betterlink One Enterprise' }}</div>
            <div style="font-size:14px;font-weight:600;margin-top:4px;">Board Strategy Scorecard: {{ $board['active_plan']['title'] }}</div>
            <div style="color:#475569;margin-top:2px;">
                Period: {{ $board['active_plan']['period_start'] }} to {{ $board['active_plan']['period_end'] }}
                &middot; Cadence: {{ ucfirst(str_replace('_', '-', $board['active_plan']['review_cadence'])) }}
                &middot; Status: <strong>{{ strtoupper(str_replace('_', ' ', $board['active_plan']['status'])) }}</strong>
            </div>
        </div>
        <div class="meta">
            <div>Generated: {{ $generatedAt }}</div>
            @if($board['active_plan']['approved_by_name'])
                <div>Board Approved By: {{ $board['active_plan']['approved_by_name'] }} ({{ $board['active_plan']['approved_at'] }})</div>
            @endif
            <div>Betterlink One ERP — Live Reconciled</div>
        </div>
    </div>

    @if($board['active_plan']['vision'] || $board['active_plan']['mission'])
        <div class="vision-box">
            @if($board['active_plan']['vision'])<div><strong>Vision:</strong> {{ $board['active_plan']['vision'] }}</div>@endif
            @if($board['active_plan']['mission'])<div style="margin-top:4px;"><strong>Mission:</strong> {{ $board['active_plan']['mission'] }}</div>@endif
        </div>
    @endif

    <div class="grid">
        <div class="card">
            <div class="label">Overall Execution Score</div>
            <div class="val">{{ $board['summary']['overall_score'] }}%</div>
        </div>
        <div class="card">
            <div class="label">KPIs On Track (&ge;80%)</div>
            <div class="val" style="color:#065f46;">{{ $board['summary']['on_track'] }} / {{ $board['summary']['kpi_count'] }}</div>
        </div>
        <div class="card">
            <div class="label">At Risk / Off Track</div>
            <div class="val" style="color:#b45309;">{{ $board['summary']['at_risk'] }} / {{ $board['summary']['off_track'] }}</div>
        </div>
        <div class="card">
            <div class="label">Live ERP Auto-Reconciled</div>
            <div class="val">{{ $board['summary']['live_erp_kpis'] }} KPIs</div>
        </div>
    </div>

    <h2>1. Balanced Scorecard Pillars</h2>
    <table>
        <thead>
            <tr>
                <th>Strategic Pillar</th>
                <th>Perspective</th>
                <th>Owner</th>
                <th>Weight</th>
                <th>KPIs</th>
                <th>Score</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($board['pillars'] as $p)
                <tr>
                    <td><strong>{{ $p['name'] }}</strong></td>
                    <td>{{ $p['perspective_label'] }}</td>
                    <td>{{ $p['owner_name'] ?? '—' }}</td>
                    <td>{{ $p['weight_percent'] }}%</td>
                    <td>{{ $p['kpi_count'] }}</td>
                    <td><strong>{{ $p['score_percent'] }}%</strong></td>
                    <td><span class="badge {{ $p['rag_status'] }}">{{ str_replace('_', ' ', $p['rag_status']) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7">No pillars defined yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>2. Departmental Performance Summary</h2>
    <table>
        <thead>
            <tr>
                <th>Department</th>
                <th>Total KPIs</th>
                <th>On Track</th>
                <th>At Risk</th>
                <th>Off Track</th>
                <th>Department Score</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($board['department_scores'] as $d)
                <tr>
                    <td><strong>{{ $d['department_label'] }}</strong></td>
                    <td>{{ $d['kpi_count'] }}</td>
                    <td>{{ $d['on_track'] }}</td>
                    <td>{{ $d['at_risk'] }}</td>
                    <td>{{ $d['off_track'] }}</td>
                    <td><strong>{{ $d['score_percent'] }}%</strong></td>
                    <td><span class="badge {{ $d['rag_status'] }}">{{ str_replace('_', ' ', $d['rag_status']) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7">No departmental KPIs assigned.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>3. KPI Target vs. Live Actuals Register</h2>
    <table>
        <thead>
            <tr>
                <th>KPI / Objective</th>
                <th>Department</th>
                <th>Source</th>
                <th>Target</th>
                <th>Actual</th>
                <th>Achieved</th>
                <th>Status</th>
                <th>Latest Corrective Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse($board['kpis'] as $k)
                <tr>
                    <td><strong>{{ $k['title'] }}</strong><div style="color:#64748b;font-size:10px;">{{ $k['pillar_name'] }}</div></td>
                    <td>{{ $k['department_label'] }}</td>
                    <td>{{ $k['is_live_erp'] ? 'Live ERP' : 'Manual' }}</td>
                    <td>{{ number_format($k['target_value'], 2) }} {{ $k['unit'] }}</td>
                    <td>{{ number_format($k['effective_current_value'], 2) }} {{ $k['unit'] }}</td>
                    <td><strong>{{ $k['achievement_percent'] }}%</strong></td>
                    <td><span class="badge {{ $k['rag_status'] }}">{{ str_replace('_', ' ', $k['rag_status']) }}</span></td>
                    <td>{{ $k['last_corrective_action'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8">No KPIs configured.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
