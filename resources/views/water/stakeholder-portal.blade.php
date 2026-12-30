<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $portal['authority_name'] }} — Public Water Stakeholder Portal</title>
    <style>
        :root { --primary: #0b4d63; --accent: #0d5c46; --bg: #f3f7f9; --card: #ffffff; --text: #112430; --muted: #58707d; --border: #d7e3ea; }
        * { box-sizing: border-box; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { margin: 0; background: var(--bg); color: var(--text); }
        header { background: linear-gradient(135deg, var(--primary), var(--accent)); color: #fff; padding: 28px 20px; }
        header .wrap { max-width: 1080px; margin: 0 auto; }
        header h1 { margin: 0; font-size: 24px; }
        header p { margin: 6px 0 0; opacity: 0.9; font-size: 14px; }
        main { max-width: 1080px; margin: 20px auto; padding: 0 16px 40px; display: grid; gap: 18px; }
        .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; }
        .kpi, .card { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 16px; }
        .kpi span { font-size: 12px; color: var(--muted); }
        .kpi strong { display: block; font-size: 24px; margin-top: 6px; color: var(--primary); }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { text-align: left; padding: 9px 10px; border-bottom: 1px solid #edf2f5; }
        th { color: var(--muted); font-weight: 600; font-size: 12px; text-transform: uppercase; }
        .bar { width: 110px; height: 8px; background: #e6eff4; border-radius: 99px; overflow: hidden; display: inline-block; vertical-align: middle; margin-right: 6px; }
        .bar > i { display: block; height: 100%; background: var(--accent); }
        .pill { padding: 3px 9px; border-radius: 99px; font-size: 11px; font-weight: 700; background: #e6f4ef; color: #0d5c46; }
        .pill.critical { background: #fee2e2; color: #991b1b; }
        .verify { display: flex; gap: 8px; flex-wrap: wrap; }
        .verify input { flex: 1; min-width: 240px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; }
        .verify button { padding: 10px 16px; background: var(--primary); color: #fff; border: 0; border-radius: 10px; font-weight: 700; cursor: pointer; }
    </style>
</head>
<body>
<header>
    <div class="wrap">
        <h1>{{ $portal['authority_name'] }}</h1>
        <p>Public Catchment Transparency Portal · Live Dam Levels, Permit Verification &amp; Licensed Drillers</p>
    </div>
</header>
<main>
    <div class="kpis">
        <div class="kpi"><span>Average Dam Storage Level</span><strong>{{ $portal['avg_dam_level_pct'] }}%</strong></div>
        <div class="kpi"><span>Net Catchment Water Balance</span><strong>{{ number_format($portal['water_balance_ml'], 2) }} ML</strong></div>
        <div class="kpi"><span>Active Issued Permits</span><strong>{{ $portal['active_permits_count'] }}</strong></div>
        <div class="kpi"><span>Verified Licensed Drillers</span><strong>{{ count($portal['drillers']) }}</strong></div>
    </div>

    <section class="card">
        <h3 style="margin:0 0 10px;">Apply Online for a Water Permit (Self-Service)</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px;">
            <input id="apName" placeholder="Applicant / Farm / Company *" style="padding:10px;border:1px solid var(--border);border-radius:10px;">
            <input id="apPhone" placeholder="Phone Number" style="padding:10px;border:1px solid var(--border);border-radius:10px;">
            <input id="apEmail" placeholder="Email Address" style="padding:10px;border:1px solid var(--border);border-radius:10px;">
            <select id="apType" style="padding:10px;border:1px solid var(--border);border-radius:10px;">
                <option value="abstraction">Abstraction Permit</option>
                <option value="drilling">Borehole Drilling</option>
                <option value="effluent">Effluent Discharge</option>
            </select>
            <input id="apMl" type="number" placeholder="Requested ML/yr *" style="padding:10px;border:1px solid var(--border);border-radius:10px;">
            <button onclick="applyPermit()" style="padding:10px 14px;background:var(--accent);color:#fff;border:0;border-radius:10px;font-weight:700;cursor:pointer;">Submit Application</button>
        </div>
        <div id="applyOut" style="margin-top:8px;font-size:13px;"></div>
    </section>

    <section class="card">
        <h3 style="margin:0 0 10px;">Verify Water Permit Certificate (QR Token)</h3>
        <div class="verify">
            <input id="tok" placeholder="Enter permit QR verification token…">
            <button onclick="checkPermit()">Verify Permit</button>
        </div>
        <div id="verifyOut" style="margin-top:10px;font-size:13px;"></div>
    </section>

    <section class="card">
        <h3 style="margin:0 0 10px;">Live Water Bodies &amp; Reservoir Status</h3>
        <table>
            <thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Sub-Catchment</th><th>Storage Level</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($portal['bodies'] as $b)
                <tr>
                    <td><strong>{{ $b->code }}</strong></td>
                    <td>{{ $b->name }}</td>
                    <td>{{ strtoupper($b->body_type) }}</td>
                    <td>{{ $b->sub_catchment ?? '—' }}</td>
                    <td><span class="bar"><i style="width:{{ min(100, max(0, (float) $b->live_level_pct)) }}%"></i></span>{{ number_format((float) $b->live_level_pct, 1) }}%</td>
                    <td><span class="pill {{ $b->status === 'critical' ? 'critical' : '' }}">{{ strtoupper($b->status) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" style="color:#58707d;">No water bodies published yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="card">
        <h3 style="margin:0 0 10px;">Verified Licensed Borehole Drillers</h3>
        <table>
            <thead><tr><th>Licence #</th><th>Company Name</th><th>Expiry</th><th>Rating</th></tr></thead>
            <tbody>
            @forelse ($portal['drillers'] as $dr)
                <tr>
                    <td><strong>{{ $dr->license_number }}</strong></td>
                    <td>{{ $dr->company_name }}</td>
                    <td>{{ $dr->license_expiry ?? '—' }}</td>
                    <td>{{ number_format((float) $dr->rating, 1) }} / 5.0</td>
                </tr>
            @empty
                <tr><td colspan="4" style="color:#58707d;">No licensed drillers listed yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</main>
<script>
const PORTAL_SLUG = @json($slug ?? '');
async function applyPermit() {
    const out = document.getElementById("applyOut");
    const name = document.getElementById("apName").value.trim();
    const ml = document.getElementById("apMl").value;
    if (!name || !ml) { out.innerHTML = `<span style="color:#991b1b;">Enter applicant name and requested ML/yr.</span>`; return; }
    try {
        const res = await fetch(`/water-portal/${encodeURIComponent(PORTAL_SLUG)}/apply`, {
            method: "POST",
            headers: { "Content-Type": "application/json", "Accept": "application/json" },
            body: JSON.stringify({
                applicant_name: name,
                applicant_phone: document.getElementById("apPhone").value.trim(),
                applicant_email: document.getElementById("apEmail").value.trim(),
                permit_type: document.getElementById("apType").value,
                requested_ml_yr: Number(ml),
            }),
        });
        const json = await res.json();
        if (!res.ok) { out.innerHTML = `<span style="color:#991b1b;">${json.message || "Unable to submit."}</span>`; return; }
        out.innerHTML = `<span style="color:#0d5c46;font-weight:700;">SUBMITTED:</span> Reference <strong>${json.data.permit_number}</strong> (Tracking Token: <code>${json.data.verification_token}</code>) — now in Tier 1 review.`;
    } catch { out.textContent = "Unable to submit application."; }
}
async function checkPermit() {
    const t = document.getElementById("tok").value.trim();
    const out = document.getElementById("verifyOut");
    if (!t) return;
    try {
        const res = await fetch(`/water/verify/${encodeURIComponent(t)}`);
        const json = await res.json();
        if (!res.ok) { out.innerHTML = `<span style="color:#991b1b;">Permit token not found.</span>`; return; }
        out.innerHTML = json.valid
            ? `<span style="color:#0d5c46;font-weight:700;">VALID PERMIT:</span> ${json.permit_number} — ${json.holder} (${json.approved_ml_yr} ML/yr · expires ${json.expires_on || "N/A"})`
            : `<span style="color:#b45309;font-weight:700;">STATUS ${String(json.status).toUpperCase()}:</span> ${json.permit_number} — ${json.holder}`;
    } catch { out.textContent = "Unable to reach verification service."; }
}
</script>
</body>
</html>
