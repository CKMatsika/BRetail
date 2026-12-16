<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#0d5c46">
    <link rel="manifest" href="/freight-app/{{ $slug }}/manifest.json">
    <title>{{ $company->name }} — Transporter Load Exchange</title>
    <style>
        * { box-sizing: border-box; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { margin: 0; background: #eef3f1; color: #16241e; display: flex; justify-content: center; min-height: 100vh; }
        .shell { width: 100%; max-width: 480px; background: #f8faf9; min-height: 100vh; display: flex; flex-direction: column; box-shadow: 0 10px 30px rgba(0,0,0,0.08); }
        header { background: linear-gradient(135deg, #082921, #0d5c46); color: #fff; padding: 18px; }
        header h1 { margin: 0; font-size: 18px; }
        header p { margin: 4px 0 0; font-size: 12px; color: #bfe6d5; }
        main { flex: 1; padding: 14px; padding-bottom: 84px; }
        .card { background: #fff; border: 1px solid #e2eae6; border-radius: 12px; padding: 14px; margin-bottom: 12px; }
        .card h2 { margin: 0 0 8px; font-size: 15px; color: #0a2e25; }
        label { display: block; font-size: 12px; font-weight: 600; color: #3d5249; margin-top: 9px; }
        input { width: 100%; padding: 9px 10px; margin-top: 4px; border: 1px solid #cbd7d1; border-radius: 8px; font-size: 14px; }
        .btn { width: 100%; margin-top: 10px; padding: 11px; border: none; border-radius: 8px; background: #0d5c46; color: #fff; font-size: 13.5px; font-weight: 700; cursor: pointer; }
        .btn.gold { background: #e2b857; color: #0b261f; }
        .btn.sec { background: #e8f1ed; color: #0d5c46; }
        .notice { padding: 10px; border-radius: 8px; font-size: 12.5px; margin-bottom: 10px; }
        .notice.ok { background: #d1fae5; color: #065f46; }
        .notice.err { background: #fee2e2; color: #991b1b; }
        .badge { display: inline-block; font-size: 10px; font-weight: 700; padding: 3px 7px; border-radius: 999px; background: #e6f4ef; color: #0d5c46; text-transform: uppercase; }
        nav.bottom { position: fixed; bottom: 0; width: 100%; max-width: 480px; background: #fff; border-top: 1px solid #e2eae6; display: grid; grid-template-columns: repeat(3, 1fr); }
        nav.bottom button { border: none; background: transparent; padding: 12px 6px; font-size: 12px; font-weight: 600; color: #64748b; cursor: pointer; }
        nav.bottom button.active { color: #0d5c46; border-top: 3px solid #0d5c46; }
        .hidden { display: none; }
    </style>
</head>
<body>
<div class="shell">
    <header>
        <h1>{{ $company->name }}</h1>
        <p>Direct Transporter Load Exchange &middot; Zero Middlemen</p>
    </header>
    <main>
        <div id="msg"></div>
        <section id="tab-auth">
            <div class="card">
                <h2>Transporter Sign In</h2>
                <label>Phone <input id="l-phone" placeholder="+26377..."></label>
                <label>PIN <input id="l-pin" type="password" maxlength="6"></label>
                <button class="btn" onclick="doLogin()">Sign In</button>
            </div>
            <div class="card">
                <h2>Register Fleet / Transporter</h2>
                <label>Transport Company Name <input id="r-company" placeholder="e.g. Zambezi Haulage Pvt Ltd"></label>
                <label>Contact Name <input id="r-contact"></label>
                <label>Phone <input id="r-phone" placeholder="+26377..."></label>
                <label>Create 4–6 Digit PIN <input id="r-pin" type="password" maxlength="6"></label>
                <label>GIT Insurance Policy # <input id="r-git" placeholder="Goods-in-Transit Policy"></label>
                <label>ZERA Hazmat Permit (Fuel Movers) <input id="r-zera" placeholder="Optional"></label>
                <label>Fleet Types <input id="r-fleet" value="30MT Flatbed, Tri-Axle Link"></label>
                <button class="btn gold" onclick="doRegister()">Register &amp; Apply for Verification</button>
            </div>
        </section>

        <section id="tab-board" class="hidden">
            <div class="card" style="display:flex;justify-content:space-between;align-items:center;">
                <div><strong id="t-name">—</strong><div id="t-status" style="font-size:11px;color:#64748b;">—</div></div>
                <button class="btn sec" style="width:auto;margin:0;padding:6px 10px;" onclick="logout()">Sign Out</button>
            </div>
            <div id="open-loads"></div>
        </section>

        <section id="tab-trips" class="hidden">
            <div id="my-trips"></div>
        </section>
    </main>
    <nav class="bottom">
        <button id="nav-board" class="active" onclick="showTab('board')">Open Loads</button>
        <button id="nav-trips" onclick="showTab('trips')">My Trips &amp; POD</button>
        <button id="nav-auth" onclick="showTab('auth')">Account</button>
    </nav>
</div>
<script>
const SLUG = @json($slug);
let TOKEN = localStorage.getItem('freight_token_' + SLUG) || '';

function setMsg(t, ok = true) { document.getElementById('msg').innerHTML = t ? `<div class="notice ${ok ? 'ok' : 'err'}">${t}</div>` : ''; }
function showTab(name) {
    ['auth', 'board', 'trips'].forEach(t => {
        document.getElementById('tab-' + t).classList.toggle('hidden', t !== name);
        document.getElementById('nav-' + t).classList.toggle('active', t === name);
    });
    if ((name === 'board' || name === 'trips') && TOKEN) loadBoard();
}

async function doRegister() {
    setMsg('');
    const res = await fetch(`/freight-app/${SLUG}/register`, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
            company_name: document.getElementById('r-company').value,
            contact_name: document.getElementById('r-contact').value,
            phone: document.getElementById('r-phone').value,
            pin: document.getElementById('r-pin').value,
            git_policy_number: document.getElementById('r-git').value,
            zera_hazmat_permit: document.getElementById('r-zera').value,
            fleet_types: document.getElementById('r-fleet').value,
        }),
    });
    const j = await res.json();
    if (!res.ok) return setMsg(j.message || 'Registration failed.', false);
    TOKEN = j.token; localStorage.setItem('freight_token_' + SLUG, TOKEN);
    setMsg(j.message, true); showTab('board');
}

async function doLogin() {
    setMsg('');
    const res = await fetch(`/freight-app/${SLUG}/login`, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ phone: document.getElementById('l-phone').value, pin: document.getElementById('l-pin').value }),
    });
    const j = await res.json();
    if (!res.ok) return setMsg(j.message || 'Sign in failed.', false);
    TOKEN = j.token; localStorage.setItem('freight_token_' + SLUG, TOKEN);
    showTab('board');
}

function logout() { TOKEN = ''; localStorage.removeItem('freight_token_' + SLUG); showTab('auth'); }

async function loadBoard() {
    if (!TOKEN) return showTab('auth');
    const res = await fetch(`/freight-app/${SLUG}/board`, { headers: { Accept: 'application/json', 'X-Transporter-Token': TOKEN } });
    if (!res.ok) return logout();
    const d = await res.json();
    document.getElementById('t-name').textContent = d.transporter.company_name;
    document.getElementById('t-status').textContent = `${d.transporter.transporter_code} · Status: ${d.transporter.verification_status.toUpperCase()}`;

    document.getElementById('open-loads').innerHTML = d.open_loads.length === 0
        ? '<div class="card">No open loads right now. Check back soon.</div>'
        : d.open_loads.map(l => `
            <div class="card">
                <div style="display:flex;justify-content:space-between;"><strong>${l.load_number}</strong><span class="badge">${l.required_truck_type}</span></div>
                <div style="font-size:14px;font-weight:700;margin:6px 0;">${l.origin} &rarr; ${l.destination}</div>
                <div style="font-size:12px;color:#475569;">${l.cargo_description} (${l.quantity} ${l.unit}) · Load ${l.loading_date}</div>
                <div style="margin-top:8px;font-size:15px;color:#065f46;font-weight:700;">Target Offer: $${Number(l.target_rate_usd).toFixed(2)}</div>
                <input id="trk-${l.id}" placeholder="Truck Reg (e.g. AEZ-4410)" style="margin-top:8px;">
                <input id="drv-${l.id}" placeholder="Driver Name" style="margin-top:6px;">
                <input id="amt-${l.id}" type="number" placeholder="Or your counter-offer USD" style="margin-top:6px;">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;">
                    <button class="btn" onclick="sendBid(${l.id}, true)">Accept $${l.target_rate_usd}</button>
                    <button class="btn gold" onclick="sendBid(${l.id}, false)">Send Counter-Offer</button>
                </div>
            </div>
        `).join('');

    document.getElementById('my-trips').innerHTML = d.my_loads.length === 0
        ? '<div class="card">No awarded trips yet.</div>'
        : d.my_loads.map(l => `
            <div class="card">
                <div style="display:flex;justify-content:space-between;"><strong>${l.load_number}</strong><span class="badge">${l.status.replace('_',' ')}</span></div>
                <div style="font-weight:700;margin:6px 0;">${l.origin} &rarr; ${l.destination} ($${l.agreed_rate_usd})</div>
                ${l.status !== 'delivered' ? `
                    <input id="pod-${l.id}" placeholder="POD / Delivery Note Ref">
                    <button class="btn" onclick="markTrip(${l.id}, 'delivered')">Confirm Delivered (POD)</button>
                ` : `<small>POD: ${l.pod_reference || 'Signed'}</small>`}
            </div>
        `).join('');
}

async function sendBid(loadId, acceptTarget) {
    const res = await fetch(`/freight-app/${SLUG}/bid`, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Transporter-Token': TOKEN },
        body: JSON.stringify({
            load_id: loadId, accept_target_rate: acceptTarget,
            bid_amount_usd: Number(document.getElementById('amt-' + loadId).value || 0),
            truck_reg: document.getElementById('trk-' + loadId).value,
            driver_name: document.getElementById('drv-' + loadId).value,
        }),
    });
    const j = await res.json();
    setMsg(j.message || 'Bid error.', res.ok);
    if (res.ok) loadBoard();
}

async function markTrip(loadId, status) {
    const res = await fetch(`/freight-app/${SLUG}/trips/${loadId}`, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Transporter-Token': TOKEN },
        body: JSON.stringify({ status, pod_reference: document.getElementById('pod-' + loadId).value || ('POD-' + loadId) }),
    });
    const j = await res.json();
    setMsg(j.message || 'Update error.', res.ok);
    if (res.ok) loadBoard();
}

if (TOKEN) showTab('board'); else showTab('auth');
</script>
</body>
</html>
