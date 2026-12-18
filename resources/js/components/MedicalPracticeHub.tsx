import React, { useState } from "react";
import axios from "axios";
import { Activity, Calendar, CreditCard, ExternalLink, Smartphone, Stethoscope, Users } from "lucide-react";

export type MedicalPracticeData = {
    kpis: {
        patients_count: number;
        upcoming_house_calls: number;
        encounters_count: number;
        total_billed_usd: number;
        total_collected_usd: number;
        pending_medical_aid_usd: number;
    };
    mobile_app_url: string;
    patients: any[];
    appointments: any[];
    encounters: any[];
    consumables_catalog: { id: number; name: string; sku: string; selling_price: string; product?: { name: string } }[];
};

const fmt = (n: number) => `$${Number(n || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export default function MedicalPracticeHub({ initial }: { initial: MedicalPracticeData }) {
    const [d, setD] = useState<MedicalPracticeData>(initial);
    const [tab, setTab] = useState<"patients" | "schedule" | "encounters" | "claims">("patients");
    const [notice, setNotice] = useState("");
    const [busy, setBusy] = useState(false);

    const [patientForm, setPatientForm] = useState({
        full_name: "", phone: "", address: "", medical_aid_society: "CIMAS", medical_aid_number: "", medical_aid_suffix: "00", allergies: "", chronic_conditions: "",
    });
    const [apptForm, setApptForm] = useState({
        patient_id: "", clinician_name: "Lead Wound Care Specialist", visit_type: "house_call", scheduled_at: "", address: "", callout_fee_usd: "25", notes: "",
    });
    const [encForm, setEncForm] = useState({
        patient_id: "", clinician_name: "Lead Wound Care Specialist", specialty: "wound_care", procedure_code: "WC-01", procedure_name: "Wound Debridement & Sterile Dressing",
        procedure_fee_usd: "45", callout_fee_usd: "25", medical_aid_claim_usd: "40", amount_paid_usd: "30", payment_method: "ecocash",
        wound_site: "", wound_type: "diabetic_ulcer", wound_length_cm: "", wound_width_cm: "", wound_depth_cm: "", wound_exudate: "moderate",
        dressing_protocol: "", next_visit_date: "", clinical_notes: "", photo_data_url: "",
    });
    const [usedItems, setUsedItems] = useState<{ variant_id?: number; name: string; quantity: string; unit_price: string }[]>([]);

    const reload = async () => {
        const res = await axios.get("/medical-practice/overview");
        if (res.data?.data) setD(res.data.data);
    };

    const submit = async (url: string, payload: Record<string, any>, onDone?: () => void) => {
        setBusy(true);
        setNotice("");
        try {
            const res = await axios.post(url, payload);
            await reload();
            setNotice(res.data?.message || "Saved successfully.");
            onDone?.();
        } catch (e: any) {
            setNotice(e?.response?.data?.message || "Failed to save.");
        } finally {
            setBusy(false);
        }
    };

    const handlePhoto = (file?: File | null) => {
        if (!file) return;
        const reader = new FileReader();
        reader.onload = () => setEncForm((f) => ({ ...f, photo_data_url: String(reader.result || "") }));
        reader.readAsDataURL(file);
    };

    return (
        <div className="suite-page">
            {/* Mobile Clinician House-Call App Card */}
            <section className="panel" style={{ marginBottom: 16, borderLeft: "4px solid #0d5c46", display: "flex", alignItems: "center", justifyContent: "space-between", flexWrap: "wrap", gap: 12 }}>
                <div>
                    <div style={{ display: "inline-flex", alignItems: "center", gap: 6, fontWeight: 700, color: "#0d5c46", fontSize: 14 }}>
                        <Smartphone size={16} /> Mobile Clinician House-Call App (Installable PWA)
                    </div>
                    <p className="muted" style={{ margin: "4px 0 0", fontSize: 13 }}>
                        Open on a smartphone or tablet during house calls to snap wound progress photos, log consumables from your Kit Bag, split-bill Medical Aid + Cash, and WhatsApp receipts: <code>{d.mobile_app_url}</code>
                    </p>
                </div>
                <div style={{ display: "flex", gap: 8 }}>
                    <button type="button" onClick={() => { navigator.clipboard?.writeText(d.mobile_app_url); setNotice("Mobile House-Call App link copied!"); }}>
                        Copy App Link
                    </button>
                    <a className="primary" href={d.mobile_app_url} target="_blank" rel="noreferrer" style={{ display: "inline-flex", alignItems: "center", gap: 6, textDecoration: "none", padding: "8px 14px", borderRadius: 8 }}>
                        Open House-Call App <ExternalLink size={14} />
                    </a>
                </div>
            </section>

            <div className="stat-grid" style={{ marginBottom: 16 }}>
                <section className="stat-card">
                    <div><span>Registered Patients</span><Users size={17} /></div>
                    <strong>{d.kpis.patients_count}</strong>
                    <small>EMR & Medical Aid profiles</small>
                </section>
                <section className="stat-card">
                    <div><span>Upcoming House Calls</span><Calendar size={17} /></div>
                    <strong>{d.kpis.upcoming_house_calls}</strong>
                    <small>Active mobile & clinic queue</small>
                </section>
                <section className="stat-card">
                    <div><span>Total Billed / Collected</span><Stethoscope size={17} /></div>
                    <strong>{fmt(d.kpis.total_collected_usd)}</strong>
                    <small>Out of {fmt(d.kpis.total_billed_usd)} billed</small>
                </section>
                <section className="stat-card">
                    <div><span>Pending Medical Aid Claims</span><CreditCard size={17} /></div>
                    <strong style={{ color: "#b45309" }}>{fmt(d.kpis.pending_medical_aid_usd)}</strong>
                    <small>{d.kpis.encounters_count} clinical encounter(s)</small>
                </section>
            </div>

            {notice && <div className="banner-info" style={{ marginBottom: 12 }}>{notice}</div>}

            <div className="erp-tabs" style={{ marginBottom: 16 }}>
                <button type="button" className={`erp-tab${tab === "patients" ? " is-active" : ""}`} onClick={() => setTab("patients")}>Patients & EMR</button>
                <button type="button" className={`erp-tab${tab === "schedule" ? " is-active" : ""}`} onClick={() => setTab("schedule")}>House Calls & Appointments</button>
                <button type="button" className={`erp-tab${tab === "encounters" ? " is-active" : ""}`} onClick={() => setTab("encounters")}>Wound Care, Procedures & Consumables</button>
                <button type="button" className={`erp-tab${tab === "claims" ? " is-active" : ""}`} onClick={() => setTab("claims")}>Medical Aid Claims & Billing</button>
            </div>

            {tab === "patients" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Register New Patient (EMR & Medical Aid)</h3>
                        <div className="form-grid" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 10 }}>
                            <input placeholder="Patient Full Name" value={patientForm.full_name} onChange={(e) => setPatientForm({ ...patientForm, full_name: e.target.value })} />
                            <input placeholder="Phone / WhatsApp (+263…)" value={patientForm.phone} onChange={(e) => setPatientForm({ ...patientForm, phone: e.target.value })} />
                            <input placeholder="Home Address (for House Calls)" value={patientForm.address} onChange={(e) => setPatientForm({ ...patientForm, address: e.target.value })} />
                            <select value={patientForm.medical_aid_society} onChange={(e) => setPatientForm({ ...patientForm, medical_aid_society: e.target.value })}>
                                <option value="">Cash / Self-Pay</option>
                                <option value="CIMAS">CIMAS</option>
                                <option value="PSMAS">PSMAS</option>
                                <option value="First Mutual">First Mutual Health</option>
                                <option value="Generation Health">Generation Health</option>
                                <option value="BonVie">BonVie Medical Aid</option>
                                <option value="Alliance Health">Alliance Health</option>
                            </select>
                            <input placeholder="Medical Aid Member #" value={patientForm.medical_aid_number} onChange={(e) => setPatientForm({ ...patientForm, medical_aid_number: e.target.value })} />
                            <input placeholder="Allergies / Chronic Conditions" value={patientForm.chronic_conditions} onChange={(e) => setPatientForm({ ...patientForm, chronic_conditions: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !patientForm.full_name} onClick={() => void submit("/medical-practice/patients", patientForm, () => setPatientForm({ full_name: "", phone: "", address: "", medical_aid_society: "CIMAS", medical_aid_number: "", medical_aid_suffix: "00", allergies: "", chronic_conditions: "" }))}>
                                Register Patient
                            </button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Patient Registry</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code</th><th>Patient</th><th>Phone & Address</th><th>Medical Aid</th><th>Clinical Flags</th></tr></thead>
                                <tbody>
                                    {d.patients.map((p) => (
                                        <tr key={p.id}>
                                            <td><strong>{p.patient_code}</strong></td>
                                            <td><strong>{p.full_name}</strong></td>
                                            <td>{p.phone || "—"}<br /><small className="muted">{p.address || ""}</small></td>
                                            <td>{p.medical_aid_society ? `${p.medical_aid_society} · ${p.medical_aid_number || ""}` : "Cash / Self-Pay"}</td>
                                            <td>{p.chronic_conditions || p.allergies || "None recorded"}</td>
                                        </tr>
                                    ))}
                                    {!d.patients.length && <tr><td colSpan={5} className="muted">No patients registered yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "schedule" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Schedule House Call or Clinic Appointment</h3>
                        <div className="form-grid" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 10 }}>
                            <select value={apptForm.patient_id} onChange={(e) => setApptForm({ ...apptForm, patient_id: e.target.value })}>
                                <option value="">Select Patient…</option>
                                {d.patients.map((p) => <option key={p.id} value={p.id}>{p.patient_code} · {p.full_name}</option>)}
                            </select>
                            <select value={apptForm.visit_type} onChange={(e) => setApptForm({ ...apptForm, visit_type: e.target.value })}>
                                <option value="house_call">Mobile House Call (Wound Care / Nursing)</option>
                                <option value="dental">Dental Clinic Procedure</option>
                                <option value="surgery">Surgical Consultation</option>
                                <option value="clinic">General Practice Clinic</option>
                                <option value="follow_up">Dressing Follow-up</option>
                            </select>
                            <input placeholder="Clinician Name" value={apptForm.clinician_name} onChange={(e) => setApptForm({ ...apptForm, clinician_name: e.target.value })} />
                            <input type="datetime-local" value={apptForm.scheduled_at} onChange={(e) => setApptForm({ ...apptForm, scheduled_at: e.target.value })} />
                            <input placeholder="House-Call Address" value={apptForm.address} onChange={(e) => setApptForm({ ...apptForm, address: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Call-Out Fee USD" value={apptForm.callout_fee_usd} onChange={(e) => setApptForm({ ...apptForm, callout_fee_usd: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !apptForm.patient_id || !apptForm.scheduled_at} onClick={() => void submit("/medical-practice/appointments", apptForm)}>
                                Book Visit
                            </button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Scheduled House Calls & Clinic Appointments</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Date & Time</th><th>Patient</th><th>Visit Type</th><th>Clinician</th><th>Call-Out Fee</th><th>Status</th></tr></thead>
                                <tbody>
                                    {d.appointments.map((a) => (
                                        <tr key={a.id}>
                                            <td>{a.scheduled_at}</td>
                                            <td><strong>{a.patient_name}</strong><br /><small className="muted">{a.address || a.patient_phone || ""}</small></td>
                                            <td><span className="pill">{a.visit_type}</span></td>
                                            <td>{a.clinician_name}</td>
                                            <td>{fmt(a.callout_fee_usd)}</td>
                                            <td><span className="pill">{a.status}</span></td>
                                        </tr>
                                    ))}
                                    {!d.appointments.length && <tr><td colSpan={6} className="muted">No visits scheduled yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "encounters" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3><Activity size={15} /> Record Clinical Procedure, Wound Care & Consumables Used</h3>
                        <div className="form-grid" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 10 }}>
                            <select value={encForm.patient_id} onChange={(e) => setEncForm({ ...encForm, patient_id: e.target.value })}>
                                <option value="">Select Patient…</option>
                                {d.patients.map((p) => <option key={p.id} value={p.id}>{p.patient_code} · {p.full_name}</option>)}
                            </select>
                            <select value={encForm.specialty} onChange={(e) => setEncForm({ ...encForm, specialty: e.target.value })}>
                                <option value="wound_care">Wound Care & Management</option>
                                <option value="dental">Dental Clinic</option>
                                <option value="general_surgery">General Surgery</option>
                                <option value="gp">General Practice</option>
                            </select>
                            <input placeholder="Procedure Name" value={encForm.procedure_name} onChange={(e) => setEncForm({ ...encForm, procedure_name: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Procedure Fee USD" value={encForm.procedure_fee_usd} onChange={(e) => setEncForm({ ...encForm, procedure_fee_usd: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Call-Out Fee USD" value={encForm.callout_fee_usd} onChange={(e) => setEncForm({ ...encForm, callout_fee_usd: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Medical Aid Claim USD" value={encForm.medical_aid_claim_usd} onChange={(e) => setEncForm({ ...encForm, medical_aid_claim_usd: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Cash/Co-Pay Collected USD" value={encForm.amount_paid_usd} onChange={(e) => setEncForm({ ...encForm, amount_paid_usd: e.target.value })} />
                            <select value={encForm.payment_method} onChange={(e) => setEncForm({ ...encForm, payment_method: e.target.value })}>
                                <option value="cash">Cash (USD/ZiG)</option>
                                <option value="ecocash">EcoCash</option>
                                <option value="paynow">Paynow / Swipe</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="medical_aid_only">Medical Aid Only</option>
                            </select>
                            <input placeholder="Wound Site (e.g. Left Heel)" value={encForm.wound_site} onChange={(e) => setEncForm({ ...encForm, wound_site: e.target.value })} />
                            <input placeholder="L × W × D (cm) — Length" value={encForm.wound_length_cm} onChange={(e) => setEncForm({ ...encForm, wound_length_cm: e.target.value })} />
                            <input placeholder="Width (cm)" value={encForm.wound_width_cm} onChange={(e) => setEncForm({ ...encForm, wound_width_cm: e.target.value })} />
                            <input type="date" title="Next Dressing / Follow-Up" value={encForm.next_visit_date} onChange={(e) => setEncForm({ ...encForm, next_visit_date: e.target.value })} />
                        </div>

                        <div style={{ marginTop: 12, display: "flex", gap: 10, flexWrap: "wrap", alignItems: "center" }}>
                            <label style={{ fontSize: 12.5 }}>
                                Wound Progress Photo:
                                <input type="file" accept="image/*" capture="environment" onChange={(e) => handlePhoto(e.target.files?.[0])} style={{ marginLeft: 8 }} />
                            </label>
                            <button type="button" onClick={() => setUsedItems([...usedItems, { name: "Silver Alginate Dressing", quantity: "1", unit_price: "12" }])}>
                                + Add Consumable Used
                            </button>
                            <button
                                type="button"
                                className="primary"
                                disabled={busy || !encForm.patient_id || !encForm.procedure_name}
                                onClick={() => void submit("/medical-practice/encounters", { ...encForm, consumables: usedItems }, () => setUsedItems([]))}
                            >
                                Save Encounter & Split Invoice
                            </button>
                        </div>

                        {usedItems.length > 0 && (
                            <div style={{ marginTop: 10, display: "grid", gap: 6 }}>
                                {usedItems.map((it, idx) => (
                                    <div key={idx} style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
                                        <input placeholder="Consumable / Dressing" value={it.name} onChange={(e) => setUsedItems(usedItems.map((x, j) => j === idx ? { ...x, name: e.target.value } : x))} />
                                        <input type="number" style={{ width: 80 }} value={it.quantity} onChange={(e) => setUsedItems(usedItems.map((x, j) => j === idx ? { ...x, quantity: e.target.value } : x))} />
                                        <input type="number" style={{ width: 100 }} value={it.unit_price} onChange={(e) => setUsedItems(usedItems.map((x, j) => j === idx ? { ...x, unit_price: e.target.value } : x))} />
                                        <button type="button" onClick={() => setUsedItems(usedItems.filter((_, j) => j !== idx))}>Remove</button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="panel">
                        <h3>Clinical Encounters & Wound Healing History</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Date</th><th>Patient</th><th>Procedure / Wound</th><th>Consumables</th><th>Total Bill</th><th>Med Aid / Co-Pay</th><th>Photo</th></tr></thead>
                                <tbody>
                                    {d.encounters.map((e) => (
                                        <tr key={e.id}>
                                            <td>{e.encounter_date}</td>
                                            <td><strong>{e.patient_name}</strong><br /><small className="muted">{e.specialty}</small></td>
                                            <td><strong>{e.procedure_name}</strong>{e.wound_site ? <div className="muted" style={{ fontSize: 12 }}>Site: {e.wound_site} ({e.wound_length_cm || "-"}×{e.wound_width_cm || "-"}cm)</div> : null}</td>
                                            <td>{fmt(e.consumables_total_usd)} ({(e.consumables || []).length} items)</td>
                                            <td><strong>{fmt(e.total_bill_usd)}</strong></td>
                                            <td>Aid: {fmt(e.medical_aid_claim_usd)}<br /><small>Paid: {fmt(e.amount_paid_usd)} ({e.payment_method})</small></td>
                                            <td>{e.photo_data_url ? <img src={e.photo_data_url} alt="Wound progress" style={{ width: 42, height: 42, objectFit: "cover", borderRadius: 6 }} /> : "—"}</td>
                                        </tr>
                                    ))}
                                    {!d.encounters.length && <tr><td colSpan={7} className="muted">No clinical encounters recorded yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "claims" && (
                <section className="panel">
                    <h3>Medical Aid Claims Queue (CIMAS, PSMAS, First Mutual, BonVie)</h3>
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Date</th><th>Patient</th><th>Medical Aid</th><th>Claim Amount</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody>
                                {d.encounters.filter((e) => Number(e.medical_aid_claim_usd) > 0).map((e) => (
                                    <tr key={e.id}>
                                        <td>{e.encounter_date}</td>
                                        <td><strong>{e.patient_name}</strong></td>
                                        <td>{e.medical_aid_society || "Medical Aid"}</td>
                                        <td><strong>{fmt(e.medical_aid_claim_usd)}</strong></td>
                                        <td><span className="pill">{e.claim_status}</span></td>
                                        <td style={{ display: "flex", gap: 6 }}>
                                            {e.claim_status !== "paid" && (
                                                <button type="button" className="primary" onClick={async () => { await axios.patch(`/medical-practice/encounters/${e.id}/claim`, { claim_status: "paid" }); await reload(); setNotice("Medical Aid claim marked as paid."); }}>
                                                    Mark Paid
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </div>
    );
}
