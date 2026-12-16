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
        nav.bottom { position: fixed; bottom: 0; width: 100%; max-width: 480px; background: #fff; border-top: 1px solid #e2eae6; display: grid; grid-template-columns: repeat(4, 1fr); }
        nav.bottom button { border: none; background: transparent; padding: 12px 4px; font-size: 11.5px; font-weight: 600; color: #64748b; cursor: pointer; }
        nav.bottom button.active { color: #0d5c46; border-top: 3px solid #0d5c46; }
        .chat-pill { padding: 8px 10px; border-radius: 8px; border: 1px solid #d9e4df; background: #fff; margin-bottom: 6px; cursor: pointer; display: flex; justify-content: space-between; align-items: center; }
        .chat-pill.active { background: #e9f6f0; border-color: #0d5c46; }
        .bubble { padding: 8px 10px; border-radius: 10px; margin-bottom: 8px; font-size: 13px; max-width: 88%; }
        .bubble.me { background: #dcfce7; margin-left: auto; border: 1px solid #bbf7d0; }
        .bubble.other { background: #f1f5f9; border: 1px solid #e2e8f0; }
        select { width: 100%; padding: 9px 10px; margin-top: 4px; border: 1px solid #cbd7d1; border-radius: 8px; font-size: 14px; background: #fff; }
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

        <section id="tab-chat" class="hidden">
            <div class="card">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <h2 style="margin:0;">In-House Driver &amp; Dispatch Chat</h2>
                    <button class="btn sec" style="width:auto;margin:0;padding:5px 9px;font-size:11px;" onclick="loadChat()">Refresh</button>
                </div>
                <div style="display:flex;gap:6px;margin-top:8px;">
                    <select id="peer-select" style="margin-top:0;flex:1;"></select>
                    <button class="btn" style="width:auto;margin:0;padding:8px 10px;font-size:12px;" onclick="startPeerChat()">Chat Driver</button>
                </div>
                <div id="chat-channels" style="margin-top:10px;max-height:130px;overflow-y:auto;"></div>
            </div>

            <div class="card" id="chat-thread-card" style="display:none;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:8px;">
                    <strong id="chat-active-title" style="font-size:14px;">—</strong>
                    <button class="btn gold" style="width:auto;margin:0;padding:6px 10px;font-size:11.5px;" onclick="startDriverCall()">Video / Conf Call</button>
                </div>
                <div id="chat-messages" style="max-height:280px;overflow-y:auto;padding:4px 0;"></div>
                <div style="margin-top:8px;border-top:1px solid #e2eae6;padding-top:8px;">
                    <input id="chat-body" placeholder="Message dispatch or driver...">
                    <input id="chat-file" type="file" accept="image/*,video/*,audio/*,.pdf,.doc,.docx" style="margin-top:6px;font-size:12px;">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:6px;">
                        <button class="btn sec" style="margin:0;padding:9px;" onclick="pinDriverLocation()">Pin GPS Location</button>
                        <button class="btn" style="margin:0;padding:9px;" onclick="sendDriverMessage()">Send Message</button>
                    </div>
                </div>
            </div>
        </section>
    </main>
    <nav class="bottom">
        <button id="nav-board" class="active" onclick="showTab('board')">Open Loads</button>
        <button id="nav-trips" onclick="showTab('trips')">My Trips</button>
        <button id="nav-chat" onclick="showTab('chat')">Chat</button>
        <button id="nav-auth" onclick="showTab('auth')">Account</button>
    </nav>
</div>
<script>
const SLUG = @json($slug);
let TOKEN = localStorage.getItem('freight_token_' + SLUG) || '';

let CURRENT_TAB = 'auth';
let ACTIVE_CHAT_ID = null;
let CHAT_POLL = null;

function setMsg(t, ok = true) { document.getElementById('msg').innerHTML = t ? `<div class="notice ${ok ? 'ok' : 'err'}">${t}</div>` : ''; }
function showTab(name) {
    CURRENT_TAB = name;
    ['auth', 'board', 'trips', 'chat'].forEach(t => {
        document.getElementById('tab-' + t).classList.toggle('hidden', t !== name);
        document.getElementById('nav-' + t).classList.toggle('active', t === name);
    });
    if (CHAT_POLL) { clearInterval(CHAT_POLL); CHAT_POLL = null; }
    if ((name === 'board' || name === 'trips') && TOKEN) loadBoard();
    if (name === 'chat' && TOKEN) {
        loadChat();
        CHAT_POLL = setInterval(() => loadChat(true), 5000);
    }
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

async function loadChat(silent = false) {
    if (!TOKEN) return showTab('auth');
    const q = ACTIVE_CHAT_ID ? `?channel_id=${ACTIVE_CHAT_ID}` : '';
    const res = await fetch(`/freight-app/${SLUG}/chat${q}`, { headers: { Accept: 'application/json', 'X-Transporter-Token': TOKEN } });
    if (!res.ok) { if (!silent) setMsg('Could not load chat.', false); return; }
    const d = await res.json();

    const peerSel = document.getElementById('peer-select');
    if (peerSel && peerSel.options.length === 0) {
        peerSel.innerHTML = '<option value="">-- Message Another Driver --</option>' + (d.peer_drivers || []).map(p => `<option value="${p.id}">${p.contact_name} (${p.company_name})</option>`).join('');
    }

    if (!ACTIVE_CHAT_ID && d.active_channel) ACTIVE_CHAT_ID = d.active_channel.id;

    document.getElementById('chat-channels').innerHTML = (d.channels || []).length === 0
        ? '<div style="font-size:12px;color:#64748b;">No chats yet. Start a driver chat above or wait for dispatch to add you to a Trip Group.</div>'
        : d.channels.map(c => `
            <div class="chat-pill ${ACTIVE_CHAT_ID === c.id ? 'active' : ''}" onclick="selectChat(${c.id})">
                <div><strong>${c.name}</strong><div style="font-size:10.5px;color:#64748b;">${c.channel_type.replace('_',' ').toUpperCase()}</div></div>
                ${c.call_active ? '<span class="badge" style="background:#dcfce7;color:#166534;">LIVE CALL</span>' : ''}
            </div>
        `).join('');

    const card = document.getElementById('chat-thread-card');
    if (!d.active_channel) { card.style.display = 'none'; return; }
    card.style.display = 'block';
    document.getElementById('chat-active-title').textContent = d.active_channel.name;

    const box = document.getElementById('chat-messages');
    box.innerHTML = (d.messages || []).length === 0
        ? '<div style="font-size:12px;color:#64748b;text-align:center;padding:12px;">No messages yet.</div>'
        : d.messages.map(m => {
            const mine = m.sender_type === 'transporter';
            const attUrl = m.has_attachment ? `/freight-app/${SLUG}/chat/messages/${m.id}/attachment?token=${encodeURIComponent(TOKEN)}` : null;
            let media = '';
            if (m.message_type === 'image' && attUrl) media = `<a href="${attUrl}" target="_blank"><img src="${attUrl}" style="max-width:100%;border-radius:6px;margin-top:5px;"></a>`;
            else if (m.message_type === 'video' && attUrl) media = `<video controls src="${attUrl}" style="max-width:100%;border-radius:6px;margin-top:5px;"></video>`;
            else if (m.message_type === 'audio' && attUrl) media = `<audio controls src="${attUrl}" style="width:100%;margin-top:5px;"></audio>`;
            else if (m.message_type === 'file' && attUrl) media = `<a href="${attUrl}" target="_blank" style="display:inline-block;margin-top:5px;color:#0d5c46;font-weight:700;">Download: ${m.attachment_name || 'File'}</a>`;

            const loc = m.message_type === 'location' && m.maps_url
                ? `<a href="${m.maps_url}" target="_blank" style="display:inline-block;margin-top:5px;padding:5px 8px;background:#fff;border:1px solid #0d5c46;border-radius:6px;color:#0d5c46;font-weight:700;text-decoration:none;font-size:12px;">Open GPS Pin (${Number(m.latitude).toFixed(4)}, ${Number(m.longitude).toFixed(4)})</a>`
                : '';
            const call = m.message_type === 'call_broadcast' && m.call_url
                ? `<a href="${m.call_url}" target="_blank" style="display:inline-block;margin-top:6px;padding:6px 10px;background:#0d5c46;color:#fff;border-radius:6px;font-weight:700;text-decoration:none;font-size:12px;">Join Video / Conference Call</a>`
                : '';

            return `<div class="bubble ${mine ? 'me' : 'other'}">
                <div style="font-size:10.5px;font-weight:700;color:#475569;margin-bottom:3px;">${m.sender_name} &middot; ${m.created_at || ''}</div>
                ${m.body ? `<div>${m.body}</div>` : ''}
                ${media}${loc}${call}
            </div>`;
        }).join('');
    box.scrollTop = box.scrollHeight;
}

function selectChat(id) { ACTIVE_CHAT_ID = id; loadChat(); }

async function startPeerChat() {
    const peerId = document.getElementById('peer-select').value;
    if (!peerId) return setMsg('Select a driver first.', false);
    const res = await fetch(`/freight-app/${SLUG}/chat/direct`, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Transporter-Token': TOKEN },
        body: JSON.stringify({ peer_transporter_id: Number(peerId) }),
    });
    const j = await res.json();
    if (!res.ok) return setMsg(j.message || 'Could not start chat.', false);
    ACTIVE_CHAT_ID = j.channel.id;
    setMsg('Driver chat opened.', true);
    loadChat();
}

async function sendDriverMessage() {
    if (!ACTIVE_CHAT_ID) return;
    const bodyEl = document.getElementById('chat-body');
    const fileEl = document.getElementById('chat-file');
    if (!bodyEl.value.trim() && (!fileEl.files || !fileEl.files.length)) return;
    const fd = new FormData();
    if (bodyEl.value.trim()) fd.append('body', bodyEl.value.trim());
    if (fileEl.files && fileEl.files[0]) fd.append('attachment', fileEl.files[0]);
    const res = await fetch(`/freight-app/${SLUG}/chat/${ACTIVE_CHAT_ID}/messages`, {
        method: 'POST', headers: { Accept: 'application/json', 'X-Transporter-Token': TOKEN },
        body: fd,
    });
    if (res.ok) { bodyEl.value = ''; fileEl.value = ''; loadChat(); }
    else setMsg('Message failed to send.', false);
}

function pinDriverLocation() {
    if (!ACTIVE_CHAT_ID) return;
    if (!navigator.geolocation) return setMsg('GPS not available on this device.', false);
    navigator.geolocation.getCurrentPosition(async pos => {
        const res = await fetch(`/freight-app/${SLUG}/chat/${ACTIVE_CHAT_ID}/messages`, {
            method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Transporter-Token': TOKEN },
            body: JSON.stringify({
                message_type: 'location',
                latitude: pos.coords.latitude,
                longitude: pos.coords.longitude,
                body: `Driver GPS Pin (${pos.coords.latitude.toFixed(5)}, ${pos.coords.longitude.toFixed(5)})`,
            }),
        });
        if (res.ok) { setMsg('GPS location pinned!', true); loadChat(); }
    }, () => setMsg('Please allow Location/GPS permission on your phone.', false), { enableHighAccuracy: true, timeout: 8000 });
}

async function startDriverCall() {
    if (!ACTIVE_CHAT_ID) return;
    const res = await fetch(`/freight-app/${SLUG}/chat/${ACTIVE_CHAT_ID}/messages`, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Transporter-Token': TOKEN },
        body: JSON.stringify({ message_type: 'call_broadcast', body: 'Started a live Video / Conference Call. Tap below to join!' }),
    });
    const j = await res.json();
    if (res.ok) {
        loadChat();
        if (j.message && j.message.call_url) window.open(j.message.call_url, '_blank');
    }
}

if (TOKEN) showTab('board'); else showTab('auth');
</script>
</body>
</html>
