<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="theme-color" content="#0d5c46">
    <title>{{ $authorityName }} · Field Officer App</title>
    <style>
        * { box-sizing: border-box; font-family: system-ui, -apple-system, sans-serif; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; padding-bottom: 40px; }
        header { background: linear-gradient(135deg, #0d5c46, #0f766e); color: #fff; padding: 16px; }
        header h1 { margin: 0; font-size: 17px; }
        header p { margin: 3px 0 0; font-size: 12px; opacity: .9; }
        .wrap { max-width: 560px; margin: 0 auto; padding: 14px; display: grid; gap: 12px; }
        .card { background: #fff; border-radius: 12px; padding: 14px; border: 1px solid #e2e8f0; }
        label { display: block; font-size: 12px; font-weight: 600; color: #475569; margin: 8px 0 4px; }
        input, select, textarea { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; }
        .btn { width: 100%; padding: 12px; border: 0; border-radius: 10px; background: #0d5c46; color: #fff; font-weight: 700; font-size: 14px; margin-top: 10px; cursor: pointer; }
        .notice { background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46; padding: 10px; border-radius: 8px; display: none; font-size: 13px; }
    </style>
</head>
<body>
<header>
    <h1>{{ $authorityName }} · ICWRMS Field App</h1>
    <p>Offline-Ready Meter Readings, GPS Stamps &amp; Borehole Verification</p>
</header>
<div class="wrap">
    <div id="notice" class="notice"></div>
    <div class="card">
        <h2 style="margin:0 0 8px;font-size:15px;color:#0d5c46;">Submit Meter Reading</h2>
        <label>Water Permit</label>
        <select id="permit_id"></select>
        <label>Previous Reading (ML)</label>
        <input id="previous_reading_ml" type="number" step="0.001" value="0">
        <label>Current Reading (ML)</label>
        <input id="current_reading_ml" type="number" step="0.001" value="0">
        <label>GPS Coordinates</label>
        <input id="gps_coords" placeholder="Auto-filled when available">
        <label>Inspection Notes</label>
        <textarea id="notes" rows="2" placeholder="Meter seal intact, flow normal…"></textarea>
        <button type="button" class="btn" onclick="submitReading()">Submit &amp; Sync Reading</button>
    </div>
</div>
<script>
const SLUG = @json($slug);
if (navigator.geolocation) {
    navigator.geolocation.getCurrentPosition(p => {
        document.getElementById('gps_coords').value = `${p.coords.latitude.toFixed(6)}, ${p.coords.longitude.toFixed(6)}`;
    }, () => {});
}
async function load() {
    const res = await fetch(`/water-app/${SLUG}/bootstrap`);
    const j = await res.json();
    const permits = j.data?.permits || [];
    document.getElementById('permit_id').innerHTML = permits.length
        ? permits.map(p => `<option value="${p.id}">${p.permit_number} · ${p.applicant_name}</option>`).join('')
        : `<option value="">No permits available yet</option>`;
}
async function submitReading() {
    const payload = {
        permit_id: Number(document.getElementById('permit_id').value),
        previous_reading_ml: Number(document.getElementById('previous_reading_ml').value || 0),
        current_reading_ml: Number(document.getElementById('current_reading_ml').value || 0),
        gps_coords: document.getElementById('gps_coords').value,
        notes: document.getElementById('notes').value,
    };
    const res = await fetch(`/water-app/${SLUG}/meter`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(payload),
    });
    const j = await res.json();
    const n = document.getElementById('notice');
    n.style.display = 'block';
    n.textContent = j.message || 'Meter reading synced!';
}
load();
</script>
</body>
</html>
