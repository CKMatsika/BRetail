<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="theme-color" content="#0d5c46">
    <title>{{ $companyName }} · Mobile House-Call Clinician App</title>
    <style>
        * { box-sizing: border-box; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; padding-bottom: 80px; }
        header { background: linear-gradient(135deg, #0d5c46, #0f766e); color: #fff; padding: 16px; position: sticky; top: 0; z-index: 10; }
        header h1 { margin: 0; font-size: 17px; }
        header p { margin: 3px 0 0; font-size: 12px; opacity: 0.9; }
        .wrap { max-width: 640px; margin: 0 auto; padding: 14px; display: grid; gap: 12px; }
        .card { background: #fff; border-radius: 12px; padding: 14px; border: 1px solid #e2e8f0; box-shadow: 0 2px 6px rgba(15,23,42,.04); }
        .card h2 { margin: 0 0 10px; font-size: 14.5px; color: #0d5c46; }
        label { display: block; font-size: 12px; font-weight: 600; color: #475569; margin: 8px 0 4px; }
        input, select, textarea { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; background: #fff; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .btn { width: 100%; padding: 12px; border: 0; border-radius: 10px; font-weight: 700; font-size: 14px; cursor: pointer; background: #0d5c46; color: #fff; margin-top: 10px; }
        .btn-sec { background: #f8fafc; color: #0f172a; border: 1px solid #cbd5e1; }
        .btn-wa { background: #16a34a; color: #fff; text-decoration: none; display: block; text-align: center; }
        .pill { display: inline-block; padding: 3px 8px; border-radius: 999px; background: #ecfdf5; color: #065f46; font-size: 11px; font-weight: 700; }
        .totals { background: #f0fdf4; border: 1px solid #86efac; border-radius: 10px; padding: 10px 12px; margin-top: 10px; font-size: 13px; }
        .notice { background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46; padding: 10px 12px; border-radius: 10px; font-size: 13px; display: none; }
    </style>
</head>
<body>
<header>
    <h1>{{ $companyName }} · House-Call App</h1>
    <p>Wound Care, Mobile Kit Bag, Split Invoicing & Instant Receipts</p>
</header>

<div class="wrap">
    <div id="notice" class="notice"></div>

    <div class="card">
        <h2>1. Patient & Visit Details</h2>
        <label>Select Patient</label>
        <select id="patient_id"></select>
        <div class="row">
            <div>
                <label>Clinician Name</label>
                <input id="clinician_name" value="Wound Care Specialist">
            </div>
            <div>
                <label>Specialty</label>
                <select id="specialty">
                    <option value="wound_care">Wound Care</option>
                    <option value="dental">Dental</option>
                    <option value="general_surgery">Surgery</option>
                    <option value="gp">GP House Call</option>
                </select>
            </div>
        </div>
        <label>Procedure Performed</label>
        <input id="procedure_name" value="Wound Assessment, Debridement & Sterile Dressing">
    </div>

    <div class="card">
        <h2>2. Wound Assessment & Camera Progress Photo</h2>
        <div class="row">
            <div><label>Wound Site</label><input id="wound_site" placeholder="e.g. Right Lower Leg"></div>
            <div><label>Wound Type</label><input id="wound_type" placeholder="e.g. Diabetic / Surgical"></div>
        </div>
        <div class="row">
            <div><label>Length (cm)</label><input id="wound_length_cm" type="number" step="0.1"></div>
            <div><label>Width (cm)</label><input id="wound_width_cm" type="number" step="0.1"></div>
        </div>
        <label>Snap Wound Progress Photo (Phone Camera)</label>
        <input id="photo" type="file" accept="image/*" capture="environment">
        <label>Dressing Protocol & Care Notes</label>
        <textarea id="clinical_notes" rows="2" placeholder="Cleansed with saline, applied silver dressing, keep dry 48h…"></textarea>
    </div>

    <div class="card">
        <h2>3. Mobile Kit-Bag Consumables Used</h2>
        <div id="consumables_list"></div>
        <button type="button" class="btn btn-sec" onclick="addConsumable()">+ Add Dressing / Consumable Used</button>
    </div>

    <div class="card">
        <h2>4. Instant Split Invoice & Payment Collection ({{ $currency }})</h2>
        <div class="row">
            <div><label>Procedure Fee</label><input id="procedure_fee_usd" type="number" step="0.01" value="45" oninput="recalc()"></div>
            <div><label>House-Call Fee</label><input id="callout_fee_usd" type="number" step="0.01" value="25" oninput="recalc()"></div>
        </div>
        <div class="row">
            <div><label>Medical Aid Claim</label><input id="medical_aid_claim_usd" type="number" step="0.01" value="0" oninput="recalc()"></div>
            <div><label>Payment Method</label>
                <select id="payment_method">
                    <option value="cash">Cash (USD/ZiG)</option>
                    <option value="ecocash">EcoCash</option>
                    <option value="paynow">Paynow / Card</option>
                    <option value="bank_transfer">Bank Transfer</option>
                </select>
            </div>
        </div>
        <div class="totals" id="totals_box">Total Bill: $70.00 · Patient Co-Pay: $70.00</div>
        <button type="button" class="btn" onclick="saveVisit()">Save House Call, Generate Invoice & Sync</button>
        <a id="wa_btn" class="btn btn-wa" style="display:none" target="_blank" rel="noreferrer">Send Receipt & Care Notes on WhatsApp</a>
    </div>
</div>

<script>
const SLUG = @json($slug);
let patients = [];
let consumables = [{ name: "Sterile Dressing Pack", quantity: 1, unit_price: 10 }];
let photoDataUrl = "";

document.getElementById("photo").addEventListener("change", (e) => {
    const f = e.target.files[0];
    if (!f) return;
    const r = new FileReader();
    r.onload = () => { photoDataUrl = r.result; };
    r.readAsDataURL(f);
});

function renderConsumables() {
    const el = document.getElementById("consumables_list");
    el.innerHTML = consumables.map((c, i) => `
        <div style="display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:6px;margin-bottom:6px">
            <input value="${c.name}" onchange="consumables[${i}].name=this.value" placeholder="Item">
            <input type="number" value="${c.quantity}" onchange="consumables[${i}].quantity=Number(this.value);recalc()">
            <input type="number" step="0.01" value="${c.unit_price}" onchange="consumables[${i}].unit_price=Number(this.value);recalc()">
            <button type="button" onclick="consumables.splice(${i},1);renderConsumables();recalc()" style="border:1px solid #cbd5e1;border-radius:8px;background:#fff;padding:0 8px">×</button>
        </div>
    `).join("");
    recalc();
}

function addConsumable() {
    consumables.push({ name: "Saline / Gauze", quantity: 1, unit_price: 5 });
    renderConsumables();
}

function recalc() {
    const proc = Number(document.getElementById("procedure_fee_usd").value || 0);
    const call = Number(document.getElementById("callout_fee_usd").value || 0);
    const cons = consumables.reduce((s, c) => s + (Number(c.quantity || 0) * Number(c.unit_price || 0)), 0);
    const total = proc + call + cons;
    const aid = Math.min(total, Math.max(0, Number(document.getElementById("medical_aid_claim_usd").value || 0)));
    const copay = Math.max(0, total - aid);
    document.getElementById("totals_box").innerHTML =
        `<strong>Total Bill: $${total.toFixed(2)}</strong> (Consumables: $${cons.toFixed(2)})<br>Medical Aid Claim: $${aid.toFixed(2)} · <strong>Patient Co-Pay Due: $${copay.toFixed(2)}</strong>`;
    return { total, aid, copay };
}

async function load() {
    const res = await fetch(`/clinic-app/${SLUG}/bootstrap`);
    const json = await res.json();
    patients = json.data?.patients || [];
    const sel = document.getElementById("patient_id");
    sel.innerHTML = patients.length
        ? patients.map(p => `<option value="${p.id}">${p.patient_code} · ${p.full_name} ${p.medical_aid_society ? '('+p.medical_aid_society+')' : ''}</option>`).join("")
        : `<option value="">No patients yet — register in main clinic app</option>`;
    renderConsumables();
}

async function saveVisit() {
    const { total, aid, copay } = recalc();
    const pid = Number(document.getElementById("patient_id").value);
    if (!pid) return alert("Please select a patient.");
    const payload = {
        patient_id: pid,
        clinician_name: document.getElementById("clinician_name").value,
        specialty: document.getElementById("specialty").value,
        procedure_name: document.getElementById("procedure_name").value,
        procedure_fee_usd: Number(document.getElementById("procedure_fee_usd").value || 0),
        callout_fee_usd: Number(document.getElementById("callout_fee_usd").value || 0),
        medical_aid_claim_usd: aid,
        amount_paid_usd: copay,
        payment_method: document.getElementById("payment_method").value,
        wound_site: document.getElementById("wound_site").value,
        wound_type: document.getElementById("wound_type").value,
        wound_length_cm: document.getElementById("wound_length_cm").value || null,
        wound_width_cm: document.getElementById("wound_width_cm").value || null,
        clinical_notes: document.getElementById("clinical_notes").value,
        photo_data_url: photoDataUrl || null,
        consumables,
    };
    const res = await fetch(`/clinic-app/${SLUG}/house-call`, {
        method: "POST",
        headers: { "Content-Type": "application/json", "Accept": "application/json" },
        body: JSON.stringify(payload),
    });
    const json = await res.json();
    const n = document.getElementById("notice");
    n.style.display = "block";
    n.textContent = json.message || "House call saved!";
    const pt = patients.find(p => p.id === pid);
    if (pt && pt.phone) {
        const cleanPhone = String(pt.phone).replace(/[^\d]/g, "");
        const msg = encodeURIComponent(`Receipt from {{ $companyName }}\nPatient: ${pt.full_name}\nProcedure: ${payload.procedure_name}\nTotal: $${total.toFixed(2)}\nMedical Aid Claim: $${aid.toFixed(2)}\nPaid: $${copay.toFixed(2)} (${payload.payment_method})\nCare Notes: ${payload.clinical_notes || 'Follow dressing protocol.'}`);
        const wa = document.getElementById("wa_btn");
        wa.href = `https://wa.me/${cleanPhone}?text=${msg}`;
        wa.style.display = "block";
    }
}

load();
</script>
</body>
</html>
