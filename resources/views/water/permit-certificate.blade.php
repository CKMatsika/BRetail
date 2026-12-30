<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Water Permit Certificate · {{ $permit->permit_number }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #0f172a; margin: 28px; font-size: 13px; }
        .cert { border: 3px double #0d5c46; padding: 28px; border-radius: 12px; max-width: 820px; margin: 0 auto; }
        .hdr { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0d5c46; padding-bottom: 14px; margin-bottom: 20px; }
        h1 { margin: 0; color: #0d5c46; font-size: 20px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; background: #f8fafc; padding: 14px; border-radius: 8px; border: 1px solid #e2e8f0; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 10px; text-align: left; font-size: 12px; }
        th { background: #ecfdf5; color: #065f46; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-weight: 700; font-size: 12px; background: #dcfce7; color: #166534; }
        .qr-box { text-align: center; font-size: 10px; color: #475569; }
        @media print { .no-print { display: none; } body { margin: 8px; } }
    </style>
</head>
<body>
    <div class="no-print" style="max-width:820px;margin:0 auto 12px;">
        <button onclick="window.print()" style="background:#0d5c46;color:#fff;border:0;padding:8px 14px;border-radius:6px;cursor:pointer;">Print / Save PDF Certificate</button>
    </div>
    <div class="cert">
        <div class="hdr">
            <div>
                <h1>{{ $company->name }}</h1>
                <div>Digital Water Use / Drilling Permit Certificate</div>
                <div style="margin-top:6px;"><span class="badge">{{ strtoupper($permit->status) }} · {{ $permit->permit_number }}</span></div>
            </div>
            <div class="qr-box">
                @php
                    try {
                        $qrImg = (new \chillerlan\QRCode\QRCode())->render($verifyUrl);
                    } catch (\Throwable $e) {
                        $qrImg = null;
                    }
                @endphp
                @if($qrImg)
                    <img src="{{ $qrImg }}" alt="QR Verification" style="width:92px;height:92px;">
                @endif
                <div>Scan to verify</div>
            </div>
        </div>

        <div class="grid">
            <div><strong>Permit Holder:</strong> {{ $permit->applicant_name }}</div>
            <div><strong>Permit Type:</strong> {{ ucfirst(str_replace('_', ' ', $permit->permit_type)) }}</div>
            <div><strong>User Class:</strong> {{ ucfirst(str_replace('_', ' ', $permit->user_class)) }}</div>
            <div><strong>Water Source:</strong> {{ $permit->water_body_name ?? '—' }}</div>
            <div><strong>Approved Allocation:</strong> {{ number_format((float)$permit->approved_ml_yr, 2) }} ML / year</div>
            <div><strong>Tariff Rate:</strong> USD ${{ number_format((float)$permit->tariff_per_ml_usd, 2) }} / ML</div>
            <div><strong>Issued On:</strong> {{ $permit->issued_on ?? 'Pending' }}</div>
            <div><strong>Expires On:</strong> {{ $permit->expires_on ?? 'Pending' }}</div>
        </div>

        @if($permit->conditions)
            <p><strong>Conditions:</strong> {{ $permit->conditions }}</p>
        @endif

        <h3 style="margin:18px 0 6px;color:#0d5c46;font-size:14px;">3-Tier Approval Audit Trail</h3>
        <table>
            <thead><tr><th>Tier</th><th>Decision</th><th>Decided By</th><th>Date</th><th>Remarks</th></tr></thead>
            <tbody>
                @forelse($approvals as $a)
                    <tr>
                        <td><strong>{{ strtoupper(str_replace('_', ' ', $a->tier)) }}</strong></td>
                        <td>{{ ucfirst($a->decision) }}</td>
                        <td>{{ $a->decided_by }}</td>
                        <td>{{ $a->decided_at }}</td>
                        <td>{{ $a->remarks ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="color:#64748b;">Awaiting Tier 1 technical review.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p style="margin-top:16px;font-size:11px;color:#64748b;">Verification URL: {{ $verifyUrl }}</p>
    </div>
</body>
</html>
