<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Handover Certificate — {{ $handover->certificate_number }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 28px; font-size: 13px; }
        .header { display: flex; justify-content: space-between; border-bottom: 3px solid #145e4b; padding-bottom: 12px; margin-bottom: 18px; }
        h1 { margin: 0 0 4px; font-size: 20px; color: #145e4b; }
        .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; margin-bottom: 18px; }
        .grid small { display: block; font-size: 11px; color: #64748b; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { border: 1px solid #e2e8f0; padding: 7px 10px; text-align: left; }
        th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; }
        .sigs { display: grid; grid-template-columns: repeat(2, 1fr); gap: 24px; margin-top: 36px; }
        .sig-box { border-top: 1px solid #64748b; padding-top: 6px; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1>{{ strtoupper(str_replace('_', ' ', $handover->handover_type)) }} CERTIFICATE</h1>
            <div><strong>{{ $company->name ?? 'Contractor' }}</strong> · Betterlink One Construction PM</div>
        </div>
        <div style="text-align:right;">
            <div><strong>{{ $handover->certificate_number }}</strong></div>
            <button class="no-print" onclick="window.print()" style="margin-top:6px;background:#145e4b;color:#fff;border:0;padding:6px 14px;border-radius:6px;cursor:pointer;">Print / Save PDF</button>
        </div>
    </div>

    <div class="grid">
        <div><small>Project</small><strong>{{ $project->name ?? '—' }}</strong></div>
        <div><small>Handover Date</small><strong>{{ $handover->handover_date?->toDateString() }}</strong></div>
        <div><small>Defects Liability Period (DLP)</small><strong>{{ $handover->dlp_months }} months (Ends {{ $handover->dlp_end_date?->toDateString() }})</strong></div>
        <div><small>Retention Release</small><strong>{{ number_format((float)$handover->retention_release_amount, 2) }}</strong></div>
        <div><small>Status</small><strong>{{ strtoupper(str_replace('_', ' ', $handover->status)) }}</strong></div>
    </div>

    <h3>Snag / Punch List</h3>
    <table>
        <thead><tr><th>#</th><th>Snag / Defect Item</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($handover->snag_items ?? [] as $idx => $snag)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>{{ is_array($snag) ? ($snag['description'] ?? '') : $snag }}</td>
                    <td>{{ is_array($snag) ? strtoupper($snag['status'] ?? 'open') : 'OPEN' }}</td>
                </tr>
            @empty
                <tr><td colspan="3" style="color:#15803d;">No outstanding snags recorded at handover.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if($handover->notes)
        <p><strong>Notes:</strong> {{ $handover->notes }}</p>
    @endif

    <div class="sigs">
        <div class="sig-box"><strong>Contractor Representative:</strong> {{ $handover->contractor_representative ?: '______________________' }}</div>
        <div class="sig-box"><strong>Client / Employer Representative:</strong> {{ $handover->client_representative ?: '______________________' }}</div>
    </div>
</body>
</html>
