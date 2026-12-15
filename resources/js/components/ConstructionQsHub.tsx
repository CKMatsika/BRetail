import React, { useState } from "react";
import { Building2, Calculator, Compass, FileSpreadsheet, Printer, RefreshCw } from "lucide-react";

export type ConstructionQsData = {
    currency: string;
    projects: Array<{ id: number; code: string; name: string; client_name: string | null; budget: number; status: string }>;
    active_project_id: number | null;
    units: Array<{ id: number; code: string; name: string; unit_type: string; status: string; handover_status: string }>;
    surveys: Array<{ id: number; survey_type: string; reference: string | null; title: string; surveyor_name: string | null; survey_date: string; findings: string | null; status: string }>;
    boq_items: Array<{ id: number; unit_id: number | null; boq_type: string; section_code: string | null; item_code: string | null; description: string; unit_of_measure: string; budget_qty: string | number; unit_rate: string | number; budget_amount: string | number; status: string }>;
    boq_summary: { approved: number; provisional: number; variation: number; total: number };
    ipcs: Array<{ id: number; certificate_number: string; valuation_date: string; currency: string; status: string; gross_valuation: string | number; previous_certified: string | number; this_period_gross: string | number; retention_amount: string | number; vat_amount: string | number; net_payable: string | number }>;
    total_certified: number;
};

function csrf(): string {
    return (
        document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") ??
        decodeURIComponent(document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="))?.split("=")[1] ?? "")
    );
}

async function apiJson(url: string, method = "GET", body?: any) {
    const headers: Record<string, string> = { Accept: "application/json", "X-XSRF-TOKEN": csrf() };
    if (body !== undefined) headers["Content-Type"] = "application/json";
    const res = await fetch(url, { method, headers, credentials: "same-origin", body: body !== undefined ? JSON.stringify(body) : undefined });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(json.message || Object.values(json.errors || {}).flat().join(" ") || `Request failed (${res.status})`);
    return json;
}

const fmt = (n: number | string | null | undefined) => Number(n ?? 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function ConstructionQsHub({ initialData, canManage }: { initialData?: ConstructionQsData | null; canManage: boolean }) {
    const [data, setData] = useState<ConstructionQsData | null>(initialData ?? null);
    const [tab, setTab] = useState<"boq" | "ipcs" | "units" | "surveys">("boq");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const today = new Date().toISOString().slice(0, 10);

    const [unitForm, setUnitForm] = useState({ code: "", name: "", unit_type: "house" });
    const [surveyForm, setSurveyForm] = useState({ title: "", survey_type: "topographical", reference: "", surveyor_name: "", survey_date: today, findings: "" });
    const [boqForm, setBoqForm] = useState({ boq_type: "approved", unit_id: "", section_code: "A", item_code: "", description: "", unit_of_measure: "m3", budget_qty: "", unit_rate: "" });
    const [ipcForm, setIpcForm] = useState({ valuation_date: today, retention_percent: "5", advance_recovery: "0", vat_rate: "15.5", client_rep: "" });
    const [measuredQtys, setMeasuredQtys] = useState<Record<number, string>>({});

    const reload = async (projectId?: number | null) => {
        const pid = projectId ?? data?.active_project_id;
        setBusy(true);
        setError(null);
        try {
            const fresh = await apiJson(`/construction/qs/data${pid ? `?project_id=${pid}` : ""}`);
            setData(fresh);
        } catch (e: any) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    };

    const runAction = async (fn: () => Promise<any>) => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fn();
            if (res?.message) setNotice(res.message);
            await reload();
        } catch (e: any) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <div className="panel"><button className="primary" onClick={() => reload()}>Load Construction QS</button></div>;
    const pid = data.active_project_id;
    const cur = data.currency;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
            <div className="panel" style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "center", gap: 12 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#145e4b" }}>CONSTRUCTION QUANTITY SURVEYING</div>
                    <h2 style={{ margin: "4px 0 2px" }}>Surveys, Master BOQ &amp; Payment Certificates (IPCs)</h2>
                    <p className="muted" style={{ margin: 0 }}>Manage Approved &amp; Provisional BOQs, Variation Orders, Units/Houses, Site Surveys, and Interim Payment Certificates.</p>
                </div>
                <div style={{ display: "flex", gap: 8, alignItems: "center" }}>
                    <select value={pid ?? ""} onChange={(e) => reload(Number(e.target.value))}>
                        {data.projects.map((pr) => <option key={pr.id} value={pr.id}>{pr.code} · {pr.name}</option>)}
                    </select>
                    <button className="secondary" disabled={busy} onClick={() => reload()}><RefreshCw size={14} /> Refresh</button>
                </div>
            </div>

            {notice && <div className="panel" style={{ background: "#ecfdf5", borderColor: "#6ee7b7", color: "#065f46" }}>{notice}</div>}
            {error && <div className="panel" style={{ background: "#fef2f2", borderColor: "#fca5a5", color: "#991b1b" }}>{error}</div>}

            {!pid ? (
                <div className="panel"><p className="muted">Create a project first in <strong>Projects &amp; jobs</strong> to start managing BOQs, Surveys, and IPCs.</p></div>
            ) : (
                <>
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(190px, 1fr))", gap: 12 }}>
                        <div className="panel"><small className="muted">APPROVED CONTRACT BOQ</small><div style={{ fontSize: 22, fontWeight: 700 }}>{cur} {fmt(data.boq_summary.approved)}</div></div>
                        <div className="panel"><small className="muted">PROVISIONAL SUMS</small><div style={{ fontSize: 22, fontWeight: 700, color: "#b45309" }}>{cur} {fmt(data.boq_summary.provisional)}</div></div>
                        <div className="panel"><small className="muted">VARIATION ORDERS</small><div style={{ fontSize: 22, fontWeight: 700, color: "#0369a1" }}>{cur} {fmt(data.boq_summary.variation)}</div></div>
                        <div className="panel"><small className="muted">CERTIFIED TO DATE (IPCs)</small><div style={{ fontSize: 22, fontWeight: 700, color: "#145e4b" }}>{cur} {fmt(data.total_certified)}</div></div>
                    </div>

                    <div style={{ display: "flex", flexWrap: "wrap", gap: 8 }}>
                        {[
                            { k: "boq", label: `Master BOQ (${data.boq_items.length})`, icon: FileSpreadsheet },
                            { k: "ipcs", label: `Measured Work & IPCs (${data.ipcs.length})`, icon: Calculator },
                            { k: "units", label: `Units / Houses / Blocks (${data.units.length})`, icon: Building2 },
                            { k: "surveys", label: `Site Surveys (${data.surveys.length})`, icon: Compass },
                        ].map((t) => {
                            const Icon = t.icon;
                            return <button key={t.k} type="button" className={tab === t.k ? "primary" : "secondary"} onClick={() => setTab(t.k as any)} style={{ display: "inline-flex", alignItems: "center", gap: 6 }}><Icon size={15} /> {t.label}</button>;
                        })}
                    </div>

                    {tab === "boq" && (
                        <>
                            {canManage && (
                                <form className="panel" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: 8, alignItems: "end" }} onSubmit={(e) => {
                                    e.preventDefault();
                                    runAction(async () => {
                                        const r = await apiJson("/construction/boq-items", "POST", { ...boqForm, project_id: pid, unit_id: boqForm.unit_id ? Number(boqForm.unit_id) : null, budget_qty: Number(boqForm.budget_qty), unit_rate: Number(boqForm.unit_rate) });
                                        setBoqForm({ ...boqForm, item_code: "", description: "", budget_qty: "", unit_rate: "" });
                                        return r;
                                    });
                                }}>
                                    <label className="field">BOQ Type<select value={boqForm.boq_type} onChange={(e) => setBoqForm({ ...boqForm, boq_type: e.target.value })}><option value="approved">Approved Contract BOQ</option><option value="provisional">Provisional Sum</option><option value="variation">Variation Order (VO)</option></select></label>
                                    <label className="field">Unit / House<select value={boqForm.unit_id} onChange={(e) => setBoqForm({ ...boqForm, unit_id: e.target.value })}><option value="">Project-Wide</option>{data.units.map((u) => <option key={u.id} value={u.id}>{u.code} · {u.name}</option>)}</select></label>
                                    <label className="field">Item Code<input value={boqForm.item_code} onChange={(e) => setBoqForm({ ...boqForm, item_code: e.target.value })} placeholder="e.g. A1.01" /></label>
                                    <label className="field">Description<input required value={boqForm.description} onChange={(e) => setBoqForm({ ...boqForm, description: e.target.value })} placeholder="e.g. 32.5N Cement Bags / Concrete" /></label>
                                    <label className="field">Unit<input required value={boqForm.unit_of_measure} onChange={(e) => setBoqForm({ ...boqForm, unit_of_measure: e.target.value })} placeholder="bags / m3 / m2" /></label>
                                    <label className="field">Budget Qty<input type="number" step="0.01" required value={boqForm.budget_qty} onChange={(e) => setBoqForm({ ...boqForm, budget_qty: e.target.value })} /></label>
                                    <label className="field">Rate ({cur})<input type="number" step="0.01" required value={boqForm.unit_rate} onChange={(e) => setBoqForm({ ...boqForm, unit_rate: e.target.value })} /></label>
                                    <button className="primary" type="submit" disabled={busy}>+ Add BOQ Line</button>
                                </form>
                            )}
                            <div className="panel" style={{ overflowX: "auto" }}>
                                <table className="data-table">
                                    <thead><tr><th>Code</th><th>Type</th><th>Description</th><th>Unit</th><th style={{ textAlign: "right" }}>Budget Qty</th><th style={{ textAlign: "right" }}>Rate</th><th style={{ textAlign: "right" }}>Budget Amount</th></tr></thead>
                                    <tbody>
                                        {data.boq_items.map((b) => (
                                            <tr key={b.id}>
                                                <td><strong>{b.item_code || b.section_code || "—"}</strong></td>
                                                <td><span className="soft-badge">{b.boq_type.toUpperCase()}</span></td>
                                                <td>{b.description}</td>
                                                <td>{b.unit_of_measure}</td>
                                                <td style={{ textAlign: "right" }}>{fmt(b.budget_qty)}</td>
                                                <td style={{ textAlign: "right" }}>{fmt(b.unit_rate)}</td>
                                                <td style={{ textAlign: "right" }}><strong>{cur} {fmt(b.budget_amount)}</strong></td>
                                            </tr>
                                        ))}
                                        {data.boq_items.length === 0 && <tr><td colSpan={7} className="muted" style={{ textAlign: "center" }}>No BOQ lines added yet.</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}

                    {tab === "ipcs" && (
                        <>
                            {canManage && (
                                <form className="panel" onSubmit={(e) => {
                                    e.preventDefault();
                                    const lines = Object.entries(measuredQtys)
                                        .filter(([, q]) => Number(q) > 0)
                                        .map(([id, q]) => ({ boq_item_id: Number(id), cumulative_qty: Number(q) }));
                                    runAction(() => apiJson("/construction/ipcs", "POST", {
                                        project_id: pid,
                                        valuation_date: ipcForm.valuation_date,
                                        retention_percent: Number(ipcForm.retention_percent || 0),
                                        advance_recovery: Number(ipcForm.advance_recovery || 0),
                                        vat_rate: Number(ipcForm.vat_rate || 15.5),
                                        client_rep: ipcForm.client_rep,
                                        line_measurements: lines,
                                    }));
                                }}>
                                    <h3 style={{ marginTop: 0 }}>Create Interim Payment Certificate (Measured Work)</h3>
                                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: 8, marginBottom: 12 }}>
                                        <label className="field">Valuation Date<input type="date" value={ipcForm.valuation_date} onChange={(e) => setIpcForm({ ...ipcForm, valuation_date: e.target.value })} required /></label>
                                        <label className="field">Retention %<input type="number" step="0.1" value={ipcForm.retention_percent} onChange={(e) => setIpcForm({ ...ipcForm, retention_percent: e.target.value })} /></label>
                                        <label className="field">Advance Recovery<input type="number" step="0.01" value={ipcForm.advance_recovery} onChange={(e) => setIpcForm({ ...ipcForm, advance_recovery: e.target.value })} /></label>
                                        <label className="field">VAT %<input type="number" step="0.1" value={ipcForm.vat_rate} onChange={(e) => setIpcForm({ ...ipcForm, vat_rate: e.target.value })} /></label>
                                        <label className="field">Client Rep<input value={ipcForm.client_rep} onChange={(e) => setIpcForm({ ...ipcForm, client_rep: e.target.value })} placeholder="Engineer / Client" /></label>
                                    </div>
                                    {data.boq_items.length > 0 && (
                                        <div style={{ maxHeight: 220, overflowY: "auto", marginBottom: 10 }}>
                                            <table className="data-table">
                                                <thead><tr><th>BOQ Item</th><th>Unit</th><th style={{ textAlign: "right" }}>Budget Qty</th><th style={{ textAlign: "right" }}>Rate</th><th style={{ textAlign: "right" }}>Cumulative Measured Qty</th></tr></thead>
                                                <tbody>
                                                    {data.boq_items.map((b) => (
                                                        <tr key={b.id}>
                                                            <td>{b.item_code ? `${b.item_code} · ` : ""}{b.description}</td>
                                                            <td>{b.unit_of_measure}</td>
                                                            <td style={{ textAlign: "right" }}>{fmt(b.budget_qty)}</td>
                                                            <td style={{ textAlign: "right" }}>{fmt(b.unit_rate)}</td>
                                                            <td style={{ textAlign: "right" }}>
                                                                <input type="number" step="0.01" style={{ width: 100 }} placeholder="0" value={measuredQtys[b.id] ?? ""} onChange={(e) => setMeasuredQtys({ ...measuredQtys, [b.id]: e.target.value })} />
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                    <button className="primary" type="submit" disabled={busy}>Generate Interim Payment Certificate (IPC)</button>
                                </form>
                            )}
                            <div className="panel" style={{ overflowX: "auto" }}>
                                <h3 style={{ marginTop: 0 }}>Issued Payment Certificates</h3>
                                <table className="data-table">
                                    <thead><tr><th>Certificate #</th><th>Date</th><th style={{ textAlign: "right" }}>Gross Valuation</th><th style={{ textAlign: "right" }}>This Period</th><th style={{ textAlign: "right" }}>Retention</th><th style={{ textAlign: "right" }}>VAT</th><th style={{ textAlign: "right" }}>Net Payable</th><th>Status</th><th>Certificate</th></tr></thead>
                                    <tbody>
                                        {data.ipcs.map((ipc) => (
                                            <tr key={ipc.id}>
                                                <td><strong>{ipc.certificate_number}</strong></td>
                                                <td>{ipc.valuation_date}</td>
                                                <td style={{ textAlign: "right" }}>{fmt(ipc.gross_valuation)}</td>
                                                <td style={{ textAlign: "right" }}>{fmt(ipc.this_period_gross)}</td>
                                                <td style={{ textAlign: "right" }}>{fmt(ipc.retention_amount)}</td>
                                                <td style={{ textAlign: "right" }}>{fmt(ipc.vat_amount)}</td>
                                                <td style={{ textAlign: "right" }}><strong>{ipc.currency} {fmt(ipc.net_payable)}</strong></td>
                                                <td>
                                                    {canManage ? (
                                                        <select value={ipc.status} onChange={(e) => runAction(() => apiJson(`/construction/ipcs/${ipc.id}/status`, "PATCH", { status: e.target.value }))}>
                                                            <option value="draft">Draft</option><option value="certified">Certified</option><option value="invoiced">Invoiced</option><option value="paid">Paid</option>
                                                        </select>
                                                    ) : ipc.status.toUpperCase()}
                                                </td>
                                                <td><a href={`/construction/ipcs/${ipc.id}/certificate`} target="_blank" rel="noreferrer" className="secondary button-link" style={{ display: "inline-flex", alignItems: "center", gap: 4, fontSize: 12 }}><Printer size={13} /> Print IPC</a></td>
                                            </tr>
                                        ))}
                                        {data.ipcs.length === 0 && <tr><td colSpan={9} className="muted" style={{ textAlign: "center" }}>No IPCs issued yet.</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}

                    {tab === "units" && (
                        <>
                            {canManage && (
                                <form className="panel" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 8, alignItems: "end" }} onSubmit={(e) => {
                                    e.preventDefault();
                                    runAction(async () => {
                                        const r = await apiJson("/construction/units", "POST", { ...unitForm, project_id: pid });
                                        setUnitForm({ code: "", name: "", unit_type: "house" });
                                        return r;
                                    });
                                }}>
                                    <label className="field">Unit / Stand Code<input required value={unitForm.code} onChange={(e) => setUnitForm({ ...unitForm, code: e.target.value })} placeholder="e.g. HSE-14" /></label>
                                    <label className="field">Name<input required value={unitForm.name} onChange={(e) => setUnitForm({ ...unitForm, name: e.target.value })} placeholder="e.g. House 14 · Stand 402" /></label>
                                    <label className="field">Type<select value={unitForm.unit_type} onChange={(e) => setUnitForm({ ...unitForm, unit_type: e.target.value })}><option value="house">House</option><option value="block">Block / Building</option><option value="stand">Stand / Plot</option><option value="zone">Site Zone</option><option value="road_section">Road / Civil Section</option></select></label>
                                    <button className="primary" type="submit" disabled={busy}>+ Add Unit / House</button>
                                </form>
                            )}
                            <div className="panel">
                                <table className="data-table">
                                    <thead><tr><th>Code</th><th>Unit / House</th><th>Type</th><th>Status</th><th>Handover</th></tr></thead>
                                    <tbody>
                                        {data.units.map((u) => <tr key={u.id}><td><strong>{u.code}</strong></td><td>{u.name}</td><td>{u.unit_type}</td><td>{u.status}</td><td>{u.handover_status}</td></tr>)}
                                        {data.units.length === 0 && <tr><td colSpan={5} className="muted" style={{ textAlign: "center" }}>No houses, blocks, or units defined yet.</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}

                    {tab === "surveys" && (
                        <>
                            {canManage && (
                                <form className="panel" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 8, alignItems: "end" }} onSubmit={(e) => {
                                    e.preventDefault();
                                    runAction(async () => {
                                        const r = await apiJson("/construction/surveys", "POST", { ...surveyForm, project_id: pid });
                                        setSurveyForm({ ...surveyForm, title: "", reference: "", findings: "" });
                                        return r;
                                    });
                                }}>
                                    <label className="field">Survey Title<input required value={surveyForm.title} onChange={(e) => setSurveyForm({ ...surveyForm, title: e.target.value })} placeholder="e.g. Setting-Out & Benchmark Survey" /></label>
                                    <label className="field">Type<select value={surveyForm.survey_type} onChange={(e) => setSurveyForm({ ...surveyForm, survey_type: e.target.value })}><option value="topographical">Topographical</option><option value="geotechnical">Geotechnical / Soil</option><option value="setting_out">Setting Out</option><option value="quantity_survey">Quantity Survey</option><option value="as_built">As-Built Survey</option></select></label>
                                    <label className="field">Surveyor<input value={surveyForm.surveyor_name} onChange={(e) => setSurveyForm({ ...surveyForm, surveyor_name: e.target.value })} /></label>
                                    <label className="field">Date<input type="date" required value={surveyForm.survey_date} onChange={(e) => setSurveyForm({ ...surveyForm, survey_date: e.target.value })} /></label>
                                    <label className="field">Key Findings<input value={surveyForm.findings} onChange={(e) => setSurveyForm({ ...surveyForm, findings: e.target.value })} placeholder="Benchmarks, soil bearing..." /></label>
                                    <button className="primary" type="submit" disabled={busy}>+ Save Survey</button>
                                </form>
                            )}
                            <div className="panel">
                                <table className="data-table">
                                    <thead><tr><th>Date</th><th>Type</th><th>Title</th><th>Surveyor</th><th>Findings</th></tr></thead>
                                    <tbody>
                                        {data.surveys.map((s) => <tr key={s.id}><td>{s.survey_date}</td><td>{s.survey_type}</td><td><strong>{s.title}</strong></td><td>{s.surveyor_name || "—"}</td><td>{s.findings || "—"}</td></tr>)}
                                        {data.surveys.length === 0 && <tr><td colSpan={5} className="muted" style={{ textAlign: "center" }}>No site surveys recorded yet.</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </>
            )}
        </div>
    );
}
