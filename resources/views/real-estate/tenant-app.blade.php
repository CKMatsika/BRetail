<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#0d5c46">
    <link rel="manifest" href="/tenant-app/{{ $slug }}/manifest.json">
    <title>{{ $company->name }} — Tenant Rental App</title>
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
        input, select, textarea { width: 100%; padding: 9px 10px; margin-top: 4px; border: 1px solid #cbd7d1; border-radius: 8px; font-size: 14px; background: #fff; }
        .btn { width: 100%; margin-top: 10px; padding: 11px; border: none; border-radius: 8px; background: #0d5c46; color: #fff; font-size: 13.5px; font-weight: 700; cursor: pointer; }
        .btn.gold { background: #e2b857; color: #0b261f; }
        .btn.sec { background: #e8f1ed; color: #0d5c46; }
        .notice { padding: 10px; border-radius: 8px; font-size: 12.5px; margin-bottom: 10px; }
        .notice.ok { background: #d1fae5; color: #065f46; }
        .notice.err { background: #fee2e2; color: #991b1b; }
        .badge { display: inline-block; font-size: 10px; font-weight: 700; padding: 3px 7px; border-radius: 999px; background: #e6f4ef; color: #0d5c46; text-transform: uppercase; }
        .badge.due { background: #fee2e2; color: #991b1b; }
        nav.bottom { position: fixed; bottom: 0; width: 100%; max-width: 480px; background: #fff; border-top: 1px solid #e2eae6; display: grid; grid-template-columns: repeat(4, 1fr); }
        nav.bottom button { border: none; background: transparent; padding: 12px 4px; font-size: 11.5px; font-weight: 600; color: #64748b; cursor: pointer; }
        nav.bottom button.active { color: #0d5c46; border-top: 3px solid #0d5c46; }
        .hidden { display: none; }
    </style>
</head>
<body>
<div class="shell">
    <header>
        <h1>{{ $company->name }}</h1>
        <p>Tenant Rental Portal &middot; Invoices, Statements &amp; Receipts</p>
    </header>
    <main>
        <div id="msg"></div>

        <section id="tab-auth">
            <div class="card">
                <h2>Tenant Sign In</h2>
                <p style="font-size:12.5px;color:#475569;margin-top:0;">Sign in using the phone number and 4–6 digit PIN issued on your Lease Agreement.</p>
                <label>Phone Number <input id="l-phone" placeholder="+26377..."></label>
                <label>PIN <input id="l-pin" type="password" maxlength="6" placeholder="••••"></label>
                <button class="btn" onclick="doLogin()">Sign In to My Rental Account</button>
            </div>
        </section>

        <section id="tab-invoices" class="hidden">
            <div class="card" style="background:linear-gradient(135deg,#082921,#0d5c46);color:#fff;">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <div>
                        <div style="font-size:11px;opacity:0.85;" id="t-unit">Unit —</div>
                        <strong style="font-size:17px;" id="t-name">—</strong>
                    </div>
                    <button class="btn sec" style="width:auto;margin:0;padding:5px 9px;font-size:11px;" onclick="logout()">Sign Out</button>
                </div>
                <div style="margin-top:12px;display:flex;justify-content:space-between;align-items:baseline;">
                    <div>
                        <div style="font-size:11px;opacity:0.8;">Current Balance Due</div>
                        <strong style="font-size:26px;" id="t-bal">$0.00</strong>
                    </div>
                    <div style="text-align:right;font-size:11.5px;opacity:0.9;">
                        <div>Lease: <span id="t-lease">—</span></div>
                        <div>Deposit Held: <span id="t-dep">$0</span></div>
                    </div>
                </div>
            </div>
            <div id="invoice-list"></div>
        </section>

        <section id="tab-receipts" class="hidden">
            <div class="card" style="display:flex;justify-content:space-between;align-items:center;">
                <h2 style="margin:0;">Statement &amp; Payment Receipts</h2>
                <button class="btn sec" style="width:auto;margin:0;padding:6px 10px;font-size:11.5px;" onclick="window.print()">Print Statement</button>
            </div>
            <div id="receipt-list"></div>
        </section>

        <section id="tab-tickets" class="hidden">
            <div class="card">
                <h2>Report Maintenance Issue</h2>
                <label>Category
                    <select id="tk-cat">
                        <option value="plumbing">Plumbing / Water</option>
                        <option value="electrical">Electrical / ZESA</option>
                        <option value="structural">Roof / Doors / Structural</option>
                        <option value="security">Security / Gate</option>
                        <option value="general">General</option>
                    </select>
                </label>
                <label>Description <textarea id="tk-desc" rows="3" placeholder="Describe the issue in your unit..."></textarea></label>
                <button class="btn" onclick="submitTicket()">Submit Maintenance Request</button>
            </div>
            <div id="ticket-list"></div>
        </section>
    </main>

    <nav class="bottom">
        <button id="nav-invoices" class="active" onclick="showTab('invoices')">Invoices</button>
        <button id="nav-receipts" onclick="showTab('receipts')">Receipts</button>
        <button id="nav-tickets" onclick="showTab('tickets')">Maintenance</button>
        <button id="nav-auth" onclick="showTab('auth')">Account</button>
    </nav>
</div>

<script>
const SLUG = @json($slug);
let TOKEN = localStorage.getItem('tenant_token_' + SLUG) || '';

function setMsg(t, ok = true) { document.getElementById('msg').innerHTML = t ? `<div class="notice ${ok ? 'ok' : 'err'}">${t}</div>` : ''; }
function showTab(name) {
    ['auth', 'invoices', 'receipts', 'tickets'].forEach(t => {
        document.getElementById('tab-' + t).classList.toggle('hidden', t !== name);
        document.getElementById('nav-' + t).classList.toggle('active', t === name);
    });
    if (name !== 'auth' && TOKEN) loadAccount();
}

async function doLogin() {
    setMsg('');
    const res = await fetch(`/tenant-app/${SLUG}/login`, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ phone: document.getElementById('l-phone').value, pin: document.getElementById('l-pin').value }),
    });
    const j = await res.json();
    if (!res.ok) return setMsg(j.message || 'Sign in failed.', false);
    TOKEN = j.token; localStorage.setItem('tenant_token_' + SLUG, TOKEN);
    showTab('invoices');
}

function logout() { TOKEN = ''; localStorage.removeItem('tenant_token_' + SLUG); showTab('auth'); }

async function loadAccount() {
    if (!TOKEN) return showTab('auth');
    const res = await fetch(`/tenant-app/${SLUG}/me`, { headers: { Accept: 'application/json', 'X-Tenant-Token': TOKEN } });
    if (!res.ok) return logout();
    const d = await res.json();

    document.getElementById('t-name').textContent = d.lease.tenant_name;
    document.getElementById('t-unit').textContent = `${d.lease.property?.name || 'Property'} · Unit ${d.lease.unit?.unit_code || ''}`;
    document.getElementById('t-bal').textContent = `$${Number(d.balance_due_usd).toFixed(2)}`;
    document.getElementById('t-lease').textContent = d.lease.lease_number;
    document.getElementById('t-dep').textContent = `$${Number(d.lease.deposit_held_usd || 0).toFixed(2)}`;

    document.getElementById('invoice-list').innerHTML = (d.invoices || []).length === 0
        ? '<div class="card">No rent invoices issued yet.</div>'
        : d.invoices.map(i => {
            const due = Math.max(0, Number(i.total_usd) - Number(i.paid_usd));
            return `<div class="card">
                <div style="display:flex;justify-content:space-between;"><strong>${i.invoice_number} (${i.billing_month})</strong><span class="badge ${due > 0 ? 'due' : ''}">${i.status}</span></div>
                <div style="font-size:12.5px;color:#475569;margin:5px 0;">Rent: $${Number(i.rent_amount_usd).toFixed(2)} · Levy: $${Number(i.levy_amount_usd).toFixed(2)} · Due ${i.due_date}</div>
                <div style="font-size:15px;font-weight:700;">Total: $${Number(i.total_usd).toFixed(2)} &middot; Balance: $${due.toFixed(2)}</div>
                ${due > 0 ? `
                    <input id="ref-${i.id}" placeholder="EcoCash / Bank EFT Reference" style="margin-top:8px;">
                    <button class="btn gold" onclick="payInvoice(${i.id}, ${due})">Record / Pay $${due.toFixed(2)}</button>
                ` : `<div style="font-size:12px;color:#065f46;margin-top:6px;">Paid in full · Ref: ${i.payment_ref || 'Receipted'}</div>`}
            </div>`;
        }).join('');

    document.getElementById('receipt-list').innerHTML = (d.receipts || []).length === 0
        ? '<div class="card">No payment receipts yet.</div>'
        : d.receipts.map(r => `
            <div class="card">
                <div style="display:flex;justify-content:space-between;"><strong>Receipt · ${r.invoice_number}</strong><span class="badge">PAID</span></div>
                <div style="font-size:13px;margin-top:6px;">Amount Paid: <strong>$${Number(r.paid_usd).toFixed(2)}</strong></div>
                <div style="font-size:12px;color:#475569;">Period: ${r.billing_month} &middot; Ref: ${r.payment_ref || 'Confirmed'}</div>
            </div>
        `).join('');

    document.getElementById('ticket-list').innerHTML = (d.tickets || []).length === 0
        ? '<div class="card">No maintenance tickets logged.</div>'
        : d.tickets.map(t => `
            <div class="card">
                <div style="display:flex;justify-content:space-between;"><strong>${t.ticket_number} · ${t.category.toUpperCase()}</strong><span class="badge">${t.status}</span></div>
                <div style="font-size:13px;margin-top:5px;">${t.description}</div>
            </div>
        `).join('');
}

async function payInvoice(invoiceId, amount) {
    const ref = document.getElementById('ref-' + invoiceId)?.value || 'ECOCASH-TENANT-APP';
    const res = await fetch(`/tenant-app/${SLUG}/pay`, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Tenant-Token': TOKEN },
        body: JSON.stringify({ invoice_id: invoiceId, amount_usd: amount, payment_ref: ref }),
    });
    const j = await res.json();
    setMsg(j.message || 'Payment error.', res.ok);
    if (res.ok) loadAccount();
}

async function submitTicket() {
    const desc = document.getElementById('tk-desc').value.trim();
    if (!desc) return setMsg('Please describe the maintenance issue.', false);
    const res = await fetch(`/tenant-app/${SLUG}/tickets`, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Tenant-Token': TOKEN },
        body: JSON.stringify({ category: document.getElementById('tk-cat').value, description: desc }),
    });
    const j = await res.json();
    setMsg(j.message || 'Error submitting ticket.', res.ok);
    if (res.ok) { document.getElementById('tk-desc').value = ''; loadAccount(); }
}

if (TOKEN) showTab('invoices'); else showTab('auth');
</script>
</body>
</html>
