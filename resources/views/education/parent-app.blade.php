<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="theme-color" content="#0d5c46">
    <title>{{ $schoolName }} — Parent &amp; Student Portal</title>
    <style>
        :root { --primary: #0d5c46; --bg: #f4f7f6; --card: #ffffff; --text: #102a24; --muted: #5b716b; --border: #dbe5e1; }
        * { box-sizing: border-box; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { margin: 0; background: var(--bg); color: var(--text); padding-bottom: 40px; }
        header { background: var(--primary); color: #fff; padding: 18px 20px; position: sticky; top: 0; z-index: 10; }
        header h1 { margin: 0; font-size: 18px; }
        header p { margin: 4px 0 0; font-size: 12px; opacity: 0.85; }
        main { max-width: 560px; margin: 16px auto; padding: 0 14px; display: grid; gap: 14px; }
        .card { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 16px; }
        .kpi-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
        .kpi { background: #f2f8f5; border-radius: 10px; padding: 10px; text-align: center; }
        .kpi strong { display: block; font-size: 17px; color: var(--primary); }
        .kpi span { font-size: 11px; color: var(--muted); }
        input { width: 100%; padding: 11px 12px; border: 1px solid var(--border); border-radius: 10px; font-size: 15px; margin-bottom: 10px; }
        button { width: 100%; padding: 12px; background: var(--primary); color: #fff; border: 0; border-radius: 10px; font-weight: 700; font-size: 15px; cursor: pointer; }
        .row { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid #eef2f0; font-size: 13px; }
        .row:last-child { border-bottom: 0; }
        .badge { background: #e6f4ef; color: #0d5c46; padding: 2px 8px; border-radius: 99px; font-size: 11px; font-weight: 700; }
        .err { background: #fee2e2; color: #991b1b; padding: 10px; border-radius: 10px; font-size: 13px; margin-top: 8px; }
    </style>
</head>
<body>
<header>
    <h1>{{ $schoolName }}</h1>
    <p>Parent &amp; Student Mobile Portal · Powered by Betterlink One</p>
</header>
<main>
    <div class="card">
        <h3 style="margin:0 0 10px;font-size:15px;">Check Student Account &amp; Results</h3>
        <input id="adm" placeholder="Admission Number (e.g. STU-2026-0001)" autocomplete="off">
        <input id="phone" placeholder="Last 4 digits of Guardian Phone" maxlength="10" inputmode="numeric">
        <button id="goBtn" onclick="lookup()">View Student Portal</button>
        <div id="err"></div>
    </div>

    <div id="result" style="display:none;gap:14px;"></div>
</main>

<script>
const SLUG = @json($slug);
const usd = n => "$" + Number(n || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

async function lookup() {
    const adm = document.getElementById("adm").value.trim();
    const phone = document.getElementById("phone").value.trim();
    const errEl = document.getElementById("err");
    const resEl = document.getElementById("result");
    errEl.innerHTML = "";
    resEl.style.display = "none";
    if (!adm) { errEl.innerHTML = '<div class="err">Enter your child’s admission number.</div>'; return; }

    try {
        const resp = await fetch(`/school-app/${encodeURIComponent(SLUG)}/lookup`, {
            method: "POST",
            headers: { "Content-Type": "application/json", "Accept": "application/json" },
            body: JSON.stringify({ admission_number: adm, phone_tail: phone })
        });
        const json = await resp.json();
        if (!resp.ok) {
            errEl.innerHTML = `<div class="err">${json.message || "Unable to verify student."}</div>`;
            return;
        }
        const d = json.data;
        resEl.style.display = "grid";
        resEl.innerHTML = `
            <div class="card">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;">
                    <div>
                        <strong style="font-size:17px;">${d.student.full_name}</strong>
                        <div style="font-size:12px;color:#5b716b;margin-top:2px;">${d.student.admission_number} · ${d.student.class_name || "Unassigned"} · ${d.student.student_type.toUpperCase()}</div>
                    </div>
                    <span class="badge">${d.student.funding_type.toUpperCase()}</span>
                </div>
                <div class="kpi-row" style="margin-top:14px;">
                    <div class="kpi"><strong>${usd(d.fees_summary.balance_usd)}</strong><span>Fee Balance</span></div>
                    <div class="kpi"><strong>${usd(d.fees_summary.paid_usd)}</strong><span>Total Paid</span></div>
                    <div class="kpi"><strong>${d.attendance.rate_pct}%</strong><span>Attendance</span></div>
                </div>
            </div>
            <div class="card">
                <h3 style="margin:0 0 8px;font-size:15px;">Term Invoices</h3>
                ${(d.invoices || []).length === 0 ? '<div style="font-size:13px;color:#5b716b;">No fee invoices issued yet.</div>' : d.invoices.map(i => `
                    <div class="row">
                        <div><strong>${i.invoice_number}</strong><div style="font-size:11px;color:#5b716b;">${i.term} ${i.academic_year}</div></div>
                        <div style="text-align:right;"><strong>${usd(i.net_due_usd - i.paid_usd)} due</strong><div style="font-size:11px;color:#5b716b;">${i.status.toUpperCase()}</div></div>
                    </div>
                `).join("")}
            </div>
            <div class="card">
                <h3 style="margin:0 0 8px;font-size:15px;">Recent Exam Results</h3>
                ${(d.results || []).length === 0 ? '<div style="font-size:13px;color:#5b716b;">No results published yet.</div>' : d.results.map(r => `
                    <div class="row">
                        <div><strong>${r.subject_name}</strong><div style="font-size:11px;color:#5b716b;">${r.exam_name}</div></div>
                        <div><span class="badge">${r.score}% · Grade ${r.grade}</span></div>
                    </div>
                `).join("")}
            </div>
            <div class="card">
                <h3 style="margin:0 0 8px;font-size:15px;">Payment Receipts</h3>
                ${(d.payments || []).length === 0 ? '<div style="font-size:13px;color:#5b716b;">No payments recorded yet.</div>' : d.payments.map(p => `
                    <div class="row">
                        <div><strong>${p.receipt_number}</strong><div style="font-size:11px;color:#5b716b;">${p.payment_date} · ${p.method}</div></div>
                        <strong>${usd(p.amount_usd)}</strong>
                    </div>
                `).join("")}
            </div>
        `;
    } catch (e) {
        errEl.innerHTML = '<div class="err">Connection error. Please try again.</div>';
    }
}
</script>
</body>
</html>
