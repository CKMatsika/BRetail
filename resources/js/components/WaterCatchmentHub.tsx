import React, { useState } from "react";
import axios from "axios";
import { AlertTriangle, CheckCircle2, Droplets, ExternalLink, FileCheck2, Gauge, Smartphone } from "lucide-react";

export type WaterCatchmentData = {
    kpis: {
        water_bodies_count: number;
        avg_dam_level_pct: number;
        boreholes_count: number;
        drillers_count: number;
        active_permits: number;
        pending_permits: number;
        unbilled_revenue_usd: number;
        open_compliance_cases: number;
        water_balance_ml: number;
        inflows_ml: number;
        abstractions_ml: number;
        over_abstraction_alerts: number;
    };
    field_app_url: string;
    divisions: { id: number; code: string; name: string }[];
    water_bodies: any[];
    gauging: any[];
    drillers: any[];
    boreholes: any[];
    permits: any[];
    meter_readings: any[];
    compliance_cases: any[];
};

const usd = (n: number) => `$${Number(n || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export default function WaterCatchmentHub({ initial }: { initial: WaterCatchmentData }) {
    const [d, setD] = useState<WaterCatchmentData>(initial);
    const [tab, setTab] = useState<"registry" | "boreholes" | "permits" | "billing" | "compliance">("permits");
    const [notice, setNotice] = useState("");
    const [busy, setBusy] = useState(false);

    const [bodyForm, setBodyForm] = useState({ code: "", name: "", body_type: "dam", division_id: "", sub_catchment: "", capacity_ml: "", live_level_pct: "72", safe_yield_ml_yr: "" });
    const [drillerForm, setDrillerForm] = useState({ license_number: "", company_name: "", phone: "", license_expiry: "" });
    const [bhForm, setBhForm] = useState({ borehole_code: "", owner_name: "", water_body_id: "", driller_id: "", depth_m: "60", yield_l_per_sec: "2.5", min_latrine_dist_m: "35", min_fuel_dist_m: "60" });
    const [permitForm, setPermitForm] = useState({ applicant_name: "", applicant_phone: "", water_body_id: "", division_id: "", permit_type: "abstraction", user_class: "commercial_farmer", requested_ml_yr: "120", tariff_per_ml_usd: "12" });
    const [meterForm, setMeterForm] = useState({ permit_id: "", previous_reading_ml: "0", current_reading_ml: "10", levy_usd: "0" });
    const [caseForm, setCaseForm] = useState({ respondent_name: "", case_type: "wetland_encroachment", severity: "high", findings: "" });

    const reload = async () => {
        const res = await axios.get("/water-catchment/overview");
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
            setNotice(e?.response?.data?.message || "Unable to save.");
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="suite-page">
            <section className="panel" style={{ marginBottom: 16, borderLeft: "4px solid #0d5c46", display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 12 }}>
                <div>
                    <div style={{ display: "inline-flex", alignItems: "center", gap: 6, fontWeight: 700, color: "#0d5c46", fontSize: 14 }}>
                        <Smartphone size={16} /> ICWRMS Field Officer Mobile App (PWA)
                    </div>
                    <p className="muted" style={{ margin: "4px 0 0", fontSize: 13 }}>
                        Offline-capable meter readings &amp; GPS inspection app for catchment field officers: <code>{d.field_app_url}</code>
                    </p>
                </div>
                <div style={{ display: "flex", gap: 8 }}>
                    <button type="button" onClick={() => { navigator.clipboard?.writeText(d.field_app_url); setNotice("Field App link copied!"); }}>Copy Link</button>
                    <a className="primary" href={d.field_app_url} target="_blank" rel="noreferrer" style={{ display: "inline-flex", alignItems: "center", gap: 6, textDecoration: "none", padding: "8px 14px", borderRadius: 8 }}>
                        Open Field App <ExternalLink size={14} />
                    </a>
                </div>
            </section>

            <div className="stat-grid" style={{ marginBottom: 16 }}>
                <section className="stat-card">
                    <div><span>Dam Level &amp; Balance</span><Droplets size={17} /></div>
                    <strong>{d.kpis.avg_dam_level_pct}%</strong>
                    <small>{d.kpis.water_bodies_count} bodies · Net Balance: {d.kpis.water_balance_ml} ML</small>
                </section>
                <section className="stat-card">
                    <div><span>Active / Pending Permits</span><FileCheck2 size={17} /></div>
                    <strong>{d.kpis.active_permits} / {d.kpis.pending_permits}</strong>
                    <small>3-tier approval &amp; QR certificates</small>
                </section>
                <section className="stat-card">
                    <div><span>Unbilled Meter Revenue</span><Gauge size={17} /></div>
                    <strong>{usd(d.kpis.unbilled_revenue_usd)}</strong>
                    <small>{d.kpis.over_abstraction_alerts} over-abstraction alert(s)</small>
                </section>
                <section className="stat-card">
                    <div><span>Boreholes &amp; Compliance</span><AlertTriangle size={17} /></div>
                    <strong>{d.kpis.boreholes_count} BH · {d.kpis.open_compliance_cases} Open</strong>
                    <small>{d.kpis.drillers_count} active licensed driller(s)</small>
                </section>
            </div>

            {notice && <div className="banner-info" style={{ marginBottom: 12 }}>{notice}</div>}

            <div className="erp-tabs" style={{ marginBottom: 16 }}>
                <button type="button" className={`erp-tab${tab === "permits" ? " is-active" : ""}`} onClick={() => setTab("permits")}>3-Tier Permits &amp; QR Certs</button>
                <button type="button" className={`erp-tab${tab === "registry" ? " is-active" : ""}`} onClick={() => setTab("registry")}>Water Bodies &amp; Balance</button>
                <button type="button" className={`erp-tab${tab === "boreholes" ? " is-active" : ""}`} onClick={() => setTab("boreholes")}>Boreholes &amp; Drillers</button>
                <button type="button" className={`erp-tab${tab === "billing" ? " is-active" : ""}`} onClick={() => setTab("billing")}>Meter Readings &amp; Tariffs</button>
                <button type="button" className={`erp-tab${tab === "compliance" ? " is-active" : ""}`} onClick={() => setTab("compliance")}>Compliance &amp; Enforcement</button>
            </div>

            {tab === "permits" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Submit Water Use / Drilling Permit Application (Starts at Tier 1)</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 10 }}>
                            <input placeholder="Applicant / Farm / Board *" value={permitForm.applicant_name} onChange={(e) => setPermitForm({ ...permitForm, applicant_name: e.target.value })} />
                            <select value={permitForm.permit_type} onChange={(e) => setPermitForm({ ...permitForm, permit_type: e.target.value })}>
                                <option value="abstraction">Water Abstraction</option>
                                <option value="drilling">Borehole Drilling</option>
                                <option value="effluent">Effluent Discharge</option>
                                <option value="construction">Watercourse Construction</option>
                            </select>
                            <select value={permitForm.user_class} onChange={(e) => setPermitForm({ ...permitForm, user_class: e.target.value })}>
                                <option value="commercial_farmer">Commercial Farmer</option>
                                <option value="communal">Communal / Smallholder</option>
                                <option value="water_board">Water Board / Utility</option>
                                <option value="mine">Mining</option>
                                <option value="industry">Industrial</option>
                                <option value="domestic">Domestic</option>
                            </select>
                            <select value={permitForm.water_body_id} onChange={(e) => setPermitForm({ ...permitForm, water_body_id: e.target.value })}>
                                <option value="">Water Source…</option>
                                {d.water_bodies.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
                            </select>
                            <input type="number" step="0.1" placeholder="Requested ML / yr" value={permitForm.requested_ml_yr} onChange={(e) => setPermitForm({ ...permitForm, requested_ml_yr: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Tariff USD / ML" value={permitForm.tariff_per_ml_usd} onChange={(e) => setPermitForm({ ...permitForm, tariff_per_ml_usd: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !permitForm.applicant_name} onClick={() => void submit("/water-catchment/permits", permitForm, () => setPermitForm({ ...permitForm, applicant_name: "" }))}>
                                Submit Permit
                            </button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Permits Queue (Tier 1 Technical → Tier 2 Manager → Tier 3 Board / DG)</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Permit #</th><th>Applicant / Source</th><th>Type / Class</th><th>Requested / Approved</th><th>Stage / Status</th><th>Actions</th></tr></thead>
                                <tbody>
                                    {d.permits.map((p) => (
                                        <tr key={p.id}>
                                            <td><strong>{p.permit_number}</strong></td>
                                            <td><strong>{p.applicant_name}</strong><br /><small className="muted">{p.water_body_name || "—"}</small></td>
                                            <td>{p.permit_type} · {p.user_class}</td>
                                            <td>{p.requested_ml_yr} / <strong>{p.approved_ml_yr}</strong> ML/yr</td>
                                            <td><span className="pill">{p.approval_stage.replace("_", " ").toUpperCase()} · {p.status}</span></td>
                                            <td style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                                                {p.status === "pending" && (
                                                    <>
                                                        <button type="button" className="primary" disabled={busy} onClick={() => void submit(`/water-catchment/permits/${p.id}/decide`, { decision: "approved" })}>
                                                            <CheckCircle2 size={13} /> Approve {p.approval_stage.replace("_", " ").toUpperCase()}
                                                        </button>
                                                        <button type="button" disabled={busy} onClick={() => void submit(`/water-catchment/permits/${p.id}/decide`, { decision: "rejected" })}>Reject</button>
                                                    </>
                                                )}
                                                <a href={`/water-catchment/permits/${p.id}/certificate`} target="_blank" rel="noreferrer" style={{ alignSelf: "center", color: "#0d5c46", fontWeight: 600 }}>QR Certificate</a>
                                            </td>
                                        </tr>
                                    ))}
                                    {!d.permits.length && <tr><td colSpan={6} className="muted">No permit applications yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "registry" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Register Water Body (Dam, River, Weir, Wetland, Aquifer)</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(155px, 1fr))", gap: 10 }}>
                            <input placeholder="Code (e.g. DAM-CHV)" value={bodyForm.code} onChange={(e) => setBodyForm({ ...bodyForm, code: e.target.value })} />
                            <input placeholder="Name (e.g. Lake Chivero)" value={bodyForm.name} onChange={(e) => setBodyForm({ ...bodyForm, name: e.target.value })} />
                            <select value={bodyForm.body_type} onChange={(e) => setBodyForm({ ...bodyForm, body_type: e.target.value })}>
                                <option value="dam">Dam / Reservoir</option>
                                <option value="river">River / Tributary</option>
                                <option value="weir">Weir</option>
                                <option value="wetland">Protected Wetland</option>
                                <option value="aquifer">Groundwater Aquifer</option>
                            </select>
                            {d.divisions.length > 0 && (
                                <select value={bodyForm.division_id} onChange={(e) => setBodyForm({ ...bodyForm, division_id: e.target.value })}>
                                    <option value="">Sub-Catchment Division…</option>
                                    {d.divisions.map((dv) => <option key={dv.id} value={dv.id}>{dv.code} · {dv.name}</option>)}
                                </select>
                            )}
                            <input type="number" placeholder="Capacity (ML)" value={bodyForm.capacity_ml} onChange={(e) => setBodyForm({ ...bodyForm, capacity_ml: e.target.value })} />
                            <input type="number" placeholder="Live Level (%)" value={bodyForm.live_level_pct} onChange={(e) => setBodyForm({ ...bodyForm, live_level_pct: e.target.value })} />
                            <input type="number" placeholder="Safe Yield (ML/yr)" value={bodyForm.safe_yield_ml_yr} onChange={(e) => setBodyForm({ ...bodyForm, safe_yield_ml_yr: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !bodyForm.code || !bodyForm.name} onClick={() => void submit("/water-catchment/bodies", bodyForm, () => setBodyForm({ code: "", name: "", body_type: "dam", division_id: "", sub_catchment: "", capacity_ml: "", live_level_pct: "72", safe_yield_ml_yr: "" }))}>
                                Save Water Body
                            </button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Water Bodies Registry</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Sub-Catchment</th><th>Capacity</th><th>Live Level</th><th>Allocated / Yield</th><th>Status</th></tr></thead>
                                <tbody>
                                    {d.water_bodies.map((b) => (
                                        <tr key={b.id}>
                                            <td><strong>{b.code}</strong></td>
                                            <td>{b.name}</td>
                                            <td>{b.body_type}</td>
                                            <td>{b.division_label}</td>
                                            <td>{b.capacity_ml} ML</td>
                                            <td><strong>{b.live_level_pct}%</strong></td>
                                            <td>{b.allocated_ml_yr} / {b.safe_yield_ml_yr} ML</td>
                                            <td><span className="pill">{b.status}</span></td>
                                        </tr>
                                    ))}
                                    {!d.water_bodies.length && <tr><td colSpan={8} className="muted">No water bodies registered yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "boreholes" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Register Licensed Driller</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 10 }}>
                            <input placeholder="License # *" value={drillerForm.license_number} onChange={(e) => setDrillerForm({ ...drillerForm, license_number: e.target.value })} />
                            <input placeholder="Drilling Company *" value={drillerForm.company_name} onChange={(e) => setDrillerForm({ ...drillerForm, company_name: e.target.value })} />
                            <input placeholder="Phone" value={drillerForm.phone} onChange={(e) => setDrillerForm({ ...drillerForm, phone: e.target.value })} />
                            <input type="date" value={drillerForm.license_expiry} onChange={(e) => setDrillerForm({ ...drillerForm, license_expiry: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !drillerForm.license_number || !drillerForm.company_name} onClick={() => void submit("/water-catchment/drillers", drillerForm)}>Save Driller</button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Register Borehole (Auto-checks 30m Latrine &amp; 50m Fuel Separation Buffers)</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: 10 }}>
                            <input placeholder="BH Code *" value={bhForm.borehole_code} onChange={(e) => setBhForm({ ...bhForm, borehole_code: e.target.value })} />
                            <input placeholder="Owner *" value={bhForm.owner_name} onChange={(e) => setBhForm({ ...bhForm, owner_name: e.target.value })} />
                            <input type="number" placeholder="Depth (m)" value={bhForm.depth_m} onChange={(e) => setBhForm({ ...bhForm, depth_m: e.target.value })} />
                            <input type="number" step="0.1" placeholder="Yield (L/s)" value={bhForm.yield_l_per_sec} onChange={(e) => setBhForm({ ...bhForm, yield_l_per_sec: e.target.value })} />
                            <input type="number" placeholder="Latrine Dist (m)" value={bhForm.min_latrine_dist_m} onChange={(e) => setBhForm({ ...bhForm, min_latrine_dist_m: e.target.value })} />
                            <input type="number" placeholder="Fuel Stn Dist (m)" value={bhForm.min_fuel_dist_m} onChange={(e) => setBhForm({ ...bhForm, min_fuel_dist_m: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !bhForm.borehole_code || !bhForm.owner_name} onClick={() => void submit("/water-catchment/boreholes", bhForm)}>Register Borehole</button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>National Borehole Register</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code</th><th>Owner</th><th>Depth / Yield</th><th>Buffers (Latrine / Fuel)</th><th>Siting Clearance</th><th>Quality</th></tr></thead>
                                <tbody>
                                    {d.boreholes.map((b) => (
                                        <tr key={b.id}>
                                            <td><strong>{b.borehole_code}</strong></td>
                                            <td>{b.owner_name}</td>
                                            <td>{b.depth_m} m · {b.yield_l_per_sec} L/s</td>
                                            <td>{b.min_latrine_dist_m ?? "—"} m / {b.min_fuel_dist_m ?? "—"} m</td>
                                            <td><span className="pill">{b.siting_clearance}</span></td>
                                            <td>{b.water_quality_status}</td>
                                        </tr>
                                    ))}
                                    {!d.boreholes.length && <tr><td colSpan={6} className="muted">No boreholes recorded yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "billing" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Record Meter Reading (Auto-Flags Over-Abstraction &amp; Calculates Bill)</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 10 }}>
                            <select value={meterForm.permit_id} onChange={(e) => setMeterForm({ ...meterForm, permit_id: e.target.value })}>
                                <option value="">Select Permit…</option>
                                {d.permits.map((p) => <option key={p.id} value={p.id}>{p.permit_number} · {p.applicant_name}</option>)}
                            </select>
                            <input type="number" step="0.01" placeholder="Prev Reading (ML)" value={meterForm.previous_reading_ml} onChange={(e) => setMeterForm({ ...meterForm, previous_reading_ml: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Current Reading (ML)" value={meterForm.current_reading_ml} onChange={(e) => setMeterForm({ ...meterForm, current_reading_ml: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Abstraction Levy USD" value={meterForm.levy_usd} onChange={(e) => setMeterForm({ ...meterForm, levy_usd: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !meterForm.permit_id} onClick={() => void submit("/water-catchment/meters", meterForm)}>Record Reading</button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Meter Readings &amp; Billable Abstraction</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Date</th><th>Permit</th><th>Holder</th><th>Consumed (ML)</th><th>Amount (USD)</th><th>Over-Use</th><th>Source</th></tr></thead>
                                <tbody>
                                    {d.meter_readings.map((m) => (
                                        <tr key={m.id}>
                                            <td>{m.reading_date}</td>
                                            <td><strong>{m.permit_number}</strong></td>
                                            <td>{m.applicant_name}</td>
                                            <td>{m.consumed_ml} ML</td>
                                            <td><strong>{usd(m.amount_usd)}</strong></td>
                                            <td>{m.over_abstraction ? <span className="pill" style={{ background: "#fee2e2", color: "#991b1b" }}>OVER LIMIT</span> : "OK"}</td>
                                            <td>{m.source}</td>
                                        </tr>
                                    ))}
                                    {!d.meter_readings.length && <tr><td colSpan={7} className="muted">No meter readings recorded yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "compliance" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Open Enforcement / Wetland Protection Case</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 10 }}>
                            <input placeholder="Respondent / Site *" value={caseForm.respondent_name} onChange={(e) => setCaseForm({ ...caseForm, respondent_name: e.target.value })} />
                            <select value={caseForm.case_type} onChange={(e) => setCaseForm({ ...caseForm, case_type: e.target.value })}>
                                <option value="over_abstraction">Over-Abstraction</option>
                                <option value="wetland_encroachment">Wetland Encroachment</option>
                                <option value="pollution">Effluent / Pollution Incident</option>
                                <option value="illegal_drilling">Illegal Borehole Drilling</option>
                                <option value="water_quality">Water Quality Breach</option>
                            </select>
                            <select value={caseForm.severity} onChange={(e) => setCaseForm({ ...caseForm, severity: e.target.value })}>
                                <option value="low">Low</option>
                                <option value="medium">Medium</option>
                                <option value="high">High</option>
                                <option value="critical">Critical</option>
                            </select>
                            <input placeholder="Inspection Findings" value={caseForm.findings} onChange={(e) => setCaseForm({ ...caseForm, findings: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !caseForm.respondent_name} onClick={() => void submit("/water-catchment/compliance", caseForm, () => setCaseForm({ respondent_name: "", case_type: "wetland_encroachment", severity: "high", findings: "" }))}>Open Case</button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Compliance &amp; Enforcement Register</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Case #</th><th>Type</th><th>Respondent</th><th>Severity</th><th>Opened</th><th>Findings</th><th>Status</th></tr></thead>
                                <tbody>
                                    {d.compliance_cases.map((c) => (
                                        <tr key={c.id}>
                                            <td><strong>{c.case_number}</strong></td>
                                            <td>{c.case_type.replace("_", " ")}</td>
                                            <td>{c.respondent_name}</td>
                                            <td><span className="pill">{c.severity}</span></td>
                                            <td>{c.opened_on}</td>
                                            <td>{c.findings || "—"}</td>
                                            <td><span className="pill">{c.status}</span></td>
                                        </tr>
                                    ))}
                                    {!d.compliance_cases.length && <tr><td colSpan={7} className="muted">No compliance cases open.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}
        </div>
    );
}
