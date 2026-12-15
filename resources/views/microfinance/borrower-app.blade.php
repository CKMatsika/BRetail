<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#0d5c46">
    <link rel="manifest" href="/mfi-app/{{ $slug }}/manifest.json">
    <title>{{ $company->name }} — Client Loan App</title>
    <style>
        * { box-sizing: border-box; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { margin: 0; background: #eef3f1; color: #16241e; display: flex; justify-content: center; min-height: 100vh; }
        .phone-shell { width: 100%; max-width: 460px; background: #f8faf9; min-height: 100vh; display: flex; flex-direction: column; box-shadow: 0 10px 30px rgba(0,0,0,0.08); }
        header { background: linear-gradient(135deg, #0a2e25, #0d5c46); color: #fff; padding: 20px 18px 16px; }
        header h1 { margin: 0; font-size: 18px; font-weight: 700; }
        header p { margin: 4px 0 0; font-size: 12px; color: #bfe6d5; }
        main { flex: 1; padding: 16px; padding-bottom: 84px; }
        .card { background: #fff; border: 1px solid #e2eae6; border-radius: 12px; padding: 14px; margin-bottom: 12px; }
        .card h2 { margin: 0 0 8px; font-size: 15px; color: #0a2e25; }
        label { display: block; font-size: 12px; font-weight: 600; color: #3d5249; margin-top: 10px; }
        input, select { width: 100%; padding: 10px 11px; margin-top: 4px; border: 1px solid #cbd7d1; border-radius: 8px; font-size: 14px; background: #fff; }
        button.btn { width: 100%; margin-top: 14px; padding: 12px; border: none; border-radius: 8px; background: #0d5c46; color: #fff; font-size: 14px; font-weight: 700; cursor: pointer; }
        button.btn.secondary { background: #e8f1ed; color: #0d5c46; }
        .calc-box { background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 10px; padding: 12px; margin-top: 10px; display: flex; justify-content: space-between; align-items: center; }
        .notice { padding: 10px 12px; border-radius: 8px; font-size: 12.5px; margin-bottom: 10px; }
        .notice.ok { background: #d1fae5; color: #065f46; }
        .notice.err { background: #fee2e2; color: #991b1b; }
        .loan-item { border: 1px solid #e2eae6; border-radius: 10px; padding: 12px; margin-bottom: 10px; background: #fff; }
        .badge { display: inline-block; font-size: 10px; font-weight: 700; padding: 3px 7px; border-radius: 999px; background: #e6f4ef; color: #0d5c46; text-transform: uppercase; }
        nav.bottom { position: fixed; bottom: 0; width: 100%; max-width: 460px; background: #fff; border-top: 1px solid #e2eae6; display: grid; grid-template-columns: repeat(3, 1fr); }
        nav.bottom button { border: none; background: transparent; padding: 12px 6px; font-size: 12px; font-weight: 600; color: #64748b; cursor: pointer; }
        nav.bottom button.active { color: #0d5c46; border-top: 3px solid #0d5c46; }
        .hidden { display: none; }
    </style>
</head>
<body>
<div class="phone-shell">
    <header>
        <h1>{{ $company->name }}</h1>
        <p>Client Loan App &middot; Apply, Track Balance &amp; Repay</p>
    </header>

    <main>
        <div id="msg"></div>

        <!-- TAB 1: APPLY & CALCULATOR -->
        <section id="tab-apply">
            <div class="card">
                <h2>Loan Calculator &amp; Application</h2>
                <label>Loan Product
                    <select id="app-product" onchange="updateCalc()">
                        @foreach($products as $p)
                            <option value="{{ $p->id }}" data-rate="{{ $p->interest_rate_monthly }}" data-method="{{ $p->interest_method }}" data-fee="{{ $p->establishment_fee_percent + $p->insurance_fee_percent }}" data-currency="{{ $p->currency }}">
                                {{ $p->name }} ({{ $p->interest_rate_monthly }}%/mo)
                            </option>
                        @endforeach
                    </select>
                </label>
                @if($branches->count() > 1)
                <label>Preferred Branch
                    <select id="app-branch">
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>
                </label>
                @endif
                <label>Loan Amount
                    <input id="app-amount" type="number" value="500" oninput="updateCalc()">
                </label>
                <label>Tenure (Months)
                    <input id="app-tenure" type="number" value="6" min="1" max="36" oninput="updateCalc()">
                </label>
                <div class="calc-box">
                    <div>
                        <div style="font-size:11px;color:#065f46;">Estimated Monthly Instalment</div>
                        <strong id="calc-monthly" style="font-size:20px;color:#0a2e25;">USD 0.00</strong>
                    </div>
                    <div style="text-align:right;font-size:11px;color:#475569;">
                        Total Repayable<br><strong id="calc-total">USD 0.00</strong>
                    </div>
                </div>
            </div>

            <div class="card">
                <h2>Your Details (Self-Onboarding)</h2>
                <label>Full Name <input id="app-name" placeholder="e.g. Tendai Moyo"></label>
                <label>National ID <input id="app-nid" placeholder="e.g. 63-123456A42"></label>
                <label>Phone Number (EcoCash / InnBucks) <input id="app-phone" placeholder="+26377..."></label>
                <label>Create 4–6 Digit App PIN <input id="app-pin" type="password" maxlength="6" placeholder="e.g. 1234"></label>
                <label>SSB EC Number (if Civil Servant) <input id="app-ec" placeholder="Optional"></label>
                <label>Employer / Business <input id="app-employer" placeholder="Employer or SME name"></label>
                <label>Monthly Net Income <input id="app-income" type="number" placeholder="e.g. 600"></label>
                <label>Loan Purpose <input id="app-purpose" placeholder="e.g. Working capital / School fees"></label>
                <button class="btn" onclick="submitApplication()">Submit Loan Application</button>
            </div>
        </section>

        <!-- TAB 2: MY LOANS -->
        <section id="tab-loans" class="hidden">
            <div id="login-card" class="card">
                <h2>Sign In to Your Loan Account</h2>
                <label>Phone Number or National ID <input id="login-id" placeholder="+26377... or ID"></label>
                <label>Your App PIN <input id="login-pin" type="password" maxlength="6"></label>
                <button class="btn" onclick="loginBorrower()">Sign In</button>
            </div>
            <div id="loans-view" class="hidden">
                <div class="card" style="display:flex;justify-content:space-between;align-items:center;">
                    <div>
                        <strong id="me-name">—</strong>
                        <div id="me-code" style="font-size:11px;color:#64748b;">—</div>
                    </div>
                    <button class="btn secondary" style="width:auto;margin:0;padding:7px 12px;" onclick="logoutBorrower()">Sign Out</button>
                </div>
                <div id="loans-list"></div>
                <div class="card">
                    <h2>Recent Receipts</h2>
                    <div id="receipts-list" style="font-size:12px;color:#475569;">No payments yet.</div>
                </div>
            </div>
        </section>

        <!-- TAB 3: REPAY -->
        <section id="tab-repay" class="hidden">
            <div class="card">
                <h2>Make a Loan Repayment</h2>
                <p style="font-size:12px;color:#64748b;margin-top:0;">Pay via EcoCash, InnBucks, or Bank Transfer and enter your transaction reference for instant receipting.</p>
                <label>Select Active Loan
                    <select id="repay-loan"></select>
                </label>
                <label>Payment Channel
                    <select id="repay-channel">
                        <option value="ecocash">EcoCash Mobile Money</option>
                        <option value="innbucks">InnBucks</option>
                        <option value="bank_transfer">Bank Transfer / ZIPIT</option>
                    </select>
                </label>
                <label>Amount Paid <input id="repay-amount" type="number" step="0.01" placeholder="e.g. 150.00"></label>
                <label>Transaction Reference <input id="repay-ref" placeholder="e.g. MP261215.1422.A12345"></label>
                <button class="btn" onclick="submitRepayment()">Submit Repayment</button>
            </div>
        </section>
    </main>

    <nav class="bottom">
        <button id="nav-apply" class="active" onclick="showTab('apply')">Apply</button>
        <button id="nav-loans" onclick="showTab('loans')">My Loans</button>
        <button id="nav-repay" onclick="showTab('repay')">Repay</button>
    </nav>
</div>

<script>
const SLUG = @json($slug);
let TOKEN = localStorage.getItem('mfi_token_' + SLUG) || '';
let ME_DATA = null;

function setMsg(text, ok = true) {
    document.getElementById('msg').innerHTML = text ? `<div class="notice ${ok ? 'ok' : 'err'}">${text}</div>` : '';
}

function showTab(name) {
    ['apply', 'loans', 'repay'].forEach(t => {
        document.getElementById('tab-' + t).classList.toggle('hidden', t !== name);
        document.getElementById('nav-' + t).classList.toggle('active', t === name);
    });
    if ((name === 'loans' || name === 'repay') && TOKEN) loadMe();
}

function updateCalc() {
    const sel = document.getElementById('app-product');
    if (!sel || !sel.options.length) return;
    const opt = sel.options[sel.selectedIndex];
    const rate = parseFloat(opt.dataset.rate || '10') / 100;
    const method = opt.dataset.method || 'reducing_balance';
    const feePct = parseFloat(opt.dataset.fee || '0') / 100;
    const curr = opt.dataset.currency || 'USD';
    const P = parseFloat(document.getElementById('app-amount').value || '0');
    const n = Math.max(1, parseInt(document.getElementById('app-tenure').value || '1', 10));
    let monthly = 0, totalInt = 0;
    if (method === 'flat' || rate <= 0) {
        monthly = (P / n) + (P * rate);
        totalInt = P * rate * n;
    } else {
        const f = Math.pow(1 + rate, n);
        monthly = P * ((rate * f) / (f - 1));
        totalInt = (monthly * n) - P;
    }
    const total = P + totalInt + (P * feePct);
    document.getElementById('calc-monthly').textContent = `${curr} ${monthly.toFixed(2)}`;
    document.getElementById('calc-total').textContent = `${curr} ${total.toFixed(2)}`;
}

async function submitApplication() {
    setMsg('');
    const body = {
        product_id: Number(document.getElementById('app-product').value),
        branch_id: document.getElementById('app-branch') ? Number(document.getElementById('app-branch').value) : null,
        principal_amount: Number(document.getElementById('app-amount').value),
        tenure_months: Number(document.getElementById('app-tenure').value),
        full_name: document.getElementById('app-name').value,
        national_id: document.getElementById('app-nid').value,
        phone: document.getElementById('app-phone').value,
        pin: document.getElementById('app-pin').value,
        ec_number: document.getElementById('app-ec').value,
        employer_name: document.getElementById('app-employer').value,
        monthly_net_income: Number(document.getElementById('app-income').value || 0),
        purpose: document.getElementById('app-purpose').value,
    };
    const res = await fetch(`/mfi-app/${SLUG}/apply`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(body),
    });
    const json = await res.json();
    if (!res.ok) {
        setMsg(json.message || 'Could not submit application.', false);
        return;
    }
    TOKEN = json.token;
    localStorage.setItem('mfi_token_' + SLUG, TOKEN);
    setMsg(json.message, true);
    showTab('loans');
}

async function loginBorrower() {
    setMsg('');
    const res = await fetch(`/mfi-app/${SLUG}/login`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({
            identifier: document.getElementById('login-id').value,
            pin: document.getElementById('login-pin').value,
        }),
    });
    const json = await res.json();
    if (!res.ok) {
        setMsg(json.message || 'Sign in failed.', false);
        return;
    }
    TOKEN = json.token;
    localStorage.setItem('mfi_token_' + SLUG, TOKEN);
    loadMe();
}

function logoutBorrower() {
    TOKEN = '';
    localStorage.removeItem('mfi_token_' + SLUG);
    document.getElementById('login-card').classList.remove('hidden');
    document.getElementById('loans-view').classList.add('hidden');
}

async function loadMe() {
    if (!TOKEN) return;
    const res = await fetch(`/mfi-app/${SLUG}/me`, {
        headers: { 'Accept': 'application/json', 'X-Borrower-Token': TOKEN },
    });
    if (!res.ok) { logoutBorrower(); return; }
    ME_DATA = await res.json();
    document.getElementById('login-card').classList.add('hidden');
    document.getElementById('loans-view').classList.remove('hidden');
    document.getElementById('me-name').textContent = ME_DATA.borrower.full_name;
    document.getElementById('me-code').textContent = `${ME_DATA.borrower.borrower_code} · KYC: ${ME_DATA.borrower.kyc_status.toUpperCase()}`;

    const listEl = document.getElementById('loans-list');
    listEl.innerHTML = ME_DATA.loans.length === 0 ? '<div class="card">No loans found.</div>' : ME_DATA.loans.map(l => `
        <div class="loan-item">
            <div style="display:flex;justify-content:space-between;align-items:center;">
                <strong>${l.loan_number}</strong>
                <span class="badge">${l.status.replace('_', ' ')}</span>
            </div>
            <div style="margin-top:8px;display:flex;justify-content:space-between;font-size:13px;">
                <span>Balance: <strong>${l.currency} ${Number(l.outstanding_balance).toFixed(2)}</strong></span>
                <span>Next Due: ${l.next_due_date || '—'}</span>
            </div>
        </div>
    `).join('');

    const recEl = document.getElementById('receipts-list');
    recEl.innerHTML = ME_DATA.repayments.length === 0 ? 'No payments recorded yet.' : ME_DATA.repayments.map(r => `
        <div style="padding:6px 0;border-bottom:1px solid #eef2f0;">
            <strong>${r.receipt_number}</strong> · ${r.currency} ${Number(r.amount).toFixed(2)} (${r.channel}) · ${r.payment_date}
        </div>
    `).join('');

    const repaySel = document.getElementById('repay-loan');
    const active = ME_DATA.loans.filter(l => ['active', 'defaulted'].includes(l.status));
    repaySel.innerHTML = active.length === 0
        ? '<option value="">No active loans to repay</option>'
        : active.map(l => `<option value="${l.id}">${l.loan_number} (Bal: ${l.currency} ${Number(l.outstanding_balance).toFixed(2)})</option>`).join('');
}

async function submitRepayment() {
    if (!TOKEN) { setMsg('Please sign in under My Loans first.', false); return; }
    const loanId = Number(document.getElementById('repay-loan').value);
    if (!loanId) { setMsg('Select an active loan.', false); return; }
    const res = await fetch(`/mfi-app/${SLUG}/repay`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Borrower-Token': TOKEN },
        body: JSON.stringify({
            loan_id: loanId,
            channel: document.getElementById('repay-channel').value,
            amount: Number(document.getElementById('repay-amount').value),
            reference: document.getElementById('repay-ref').value,
        }),
    });
    const json = await res.json();
    if (!res.ok) { setMsg(json.message || 'Repayment failed.', false); return; }
    setMsg(json.message, true);
    document.getElementById('repay-amount').value = '';
    document.getElementById('repay-ref').value = '';
    loadMe();
    showTab('loans');
}

updateCalc();
if (TOKEN) loadMe();
</script>
</body>
</html>
