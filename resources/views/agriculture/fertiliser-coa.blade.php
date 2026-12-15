<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Certificate of Analysis (CoA) — {{ $coa->batch_number }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 28px; font-size: 12px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #065f46; padding-bottom: 12px; margin-bottom: 16px; }
        .brand { font-size: 18px; font-weight: 700; color: #065f46; }
        table { width: 100%; border-collapse: collapse; margin: 14px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 8px; text-align: left; }
        th { background: #f1f5f9; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="no-print" style="text-align:right;margin-bottom:12px;">
        <button onclick="window.print()" style="background:#065f46;color:#fff;border:none;padding:8px 14px;border-radius:6px;cursor:pointer;font-weight:600;">Print Certificate of Analysis</button>
    </div>
    <div class="header">
        <div>
            <div class="brand">{{ $company->name ?? 'Fertiliser Plant' }}</div>
            <div style="font-size:14px;font-weight:600;margin-top:4px;">Certificate of Analysis (CoA) — Fertilizers, Farm Feeds &amp; Remedies Act [Cap 18:12]</div>
        </div>
        <div style="text-align:right;font-size:11px;color:#475569;">
            <div>Batch #: <strong>{{ $coa->batch_number }}</strong></div>
            <div>Issued: {{ $generatedAt }}</div>
        </div>
    </div>
    <p><strong>Product Blend:</strong> {{ $coa->product_blend }} &middot; <strong>Production Date:</strong> {{ $coa->production_date?->format('Y-m-d') }} &middot; <strong>Quantity:</strong> {{ $coa->quantity_mt }} MT ({{ $coa->bags_50kg }} &times; 50kg bags) &middot; <strong>QC Status:</strong> {{ strtoupper($coa->qc_status) }}</p>
    <table>
        <thead><tr><th>Nutrient / Parameter</th><th>Target Specification (%)</th><th>Lab Assay Actual (%)</th></tr></thead>
        <tbody>
            <tr><td>Nitrogen (N)</td><td>{{ $coa->target_n }}%</td><td><strong>{{ $coa->actual_n }}%</strong></td></tr>
            <tr><td>Phosphorus (P&#8322;O&#8325;)</td><td>{{ $coa->target_p }}%</td><td><strong>{{ $coa->actual_p }}%</strong></td></tr>
            <tr><td>Potassium (K&#8322;O)</td><td>{{ $coa->target_k }}%</td><td><strong>{{ $coa->actual_k }}%</strong></td></tr>
            <tr><td>Sulphur (S)</td><td>{{ $coa->target_s }}%</td><td><strong>{{ $coa->actual_s }}%</strong></td></tr>
            <tr><td>Moisture Content</td><td>&le; 1.50%</td><td><strong>{{ $coa->moisture_percent }}%</strong></td></tr>
        </tbody>
    </table>
    <p><strong>Quality Assurance Analyst:</strong> {{ $coa->analyst_name ?? 'Plant Chemist' }}</p>
    @if($coa->lab_notes)<p><strong>Lab Notes:</strong> {{ $coa->lab_notes }}</p>@endif
</body>
</html>
