import React, { useState } from "react";
import { ShieldCheck, AlertTriangle, Sparkles, Plus, CheckCircle2, ClipboardCheck } from "lucide-react";

export type InternalAuditData = {
    summary: {
        planned_audits: number;
        high_critical_open: number;
        repeat_findings: number;
        control_pass_rate: number;
        forensic_flags: number;
        remediated_count: number;
    };
    engagements: Array<any>;
    working_papers: Array<any>;
    findings: Array<any>;
    auditor_passes: Array<any>;
    forensic_scan: any;
    permissions: { can_manage: boolean };
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function InternalAuditHub({ initialData }: { initialData?: InternalAuditData }) {
    const [data, setData] = useState<InternalAuditData | null>(initialData ?? null);
    const [tab, setTab] = useState<"findings" | "plan_controls" | "ai_forensics">("findings");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [aiScan, setAiScan] = useState<any>(initialData?.forensic_scan ?? null);

    const [findForm, setFindForm] = useState({
        department_or_area: "Procurement & Payables",
        title: "",
        severity: "high",
        criteria: "",
        condition_detail: "",
        root_cause: "",
        recommendation: "",
        action_owner: "",
        remediation_due_date: new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10),
        is_repeat_finding: false,
    });

    const [planForm, setPlanForm] = useState({
        client_or_unit_name: "",
        audit_type: "internal_risk",
        fiscal_year: `FY${new Date().getFullYear()}`,
        lead_partner: "Head of Internal Audit",
    });

    const post = async (url: string, payload: Record<string, any>, successMsg: string) => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fetch(url, {
                method: "POST",
                headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
                body: JSON.stringify(payload),
            });
            const json = await res.json();
            if (!res.ok) setError(json.message || "Request failed.");
            else {
                if (json.dashboard) setData(json.dashboard);
                else {
                    const ref = await fetch("/internal-audit/data", { headers: { Accept: "application/json" } });
                    if (ref.ok) setData(await ref.json());
                }
                setNotice(successMsg);
            }
        } finally {
            setBusy(false);
        }
    };

    const runAiScan = async () => {
        setBusy(true);
        try {
            const res = await fetch("/accounting/ai-audit-scan", { headers: { Accept: "application/json" } });
            if (res.ok) {
                setAiScan(await res.json());
                setNotice("Continuous 100% GL & SoD Forensic Scan refreshed.");
            }
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <section className="panel">Loading Internal Audit &amp; Controls Hub…</section>;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            <section className="panel" style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: "0.75rem", borderLeft: "4px solid #0d5c46" }}>
                <div>
                    <strong style={{ display: "flex", alignItems: "center", gap: 8 }}>
                        <ShieldCheck size={19} /> Internal Audit, Controls Testing &amp; Continuous AI Forensics
                    </strong>
                    <div className="muted" style={{ fontSize: "0.85rem" }}>
                        Risk-based annual audit plan, Segregation-of-Duties (SoD) monitoring, findings &amp; remediation tracker for the Audit Committee.
                    </div>
                </div>
                <button className="primary" onClick={() => { setTab("ai_forensics"); runAiScan(); }} disabled={busy}>
                    <Sparkles size={15} /> Run Continuous AI Controls Scan
                </button>
            </section>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            <div className="stat-grid">
                <section className="stat-card"><div><span>High / Critical Open</span><AlertTriangle size={18} /></div><strong>{data.summary.high_critical_open}</strong><small>{data.summary.repeat_findings} repeat findings flagged</small></section>
                <section className="stat-card"><div><span>Control Pass Rate</span><ClipboardCheck size={18} /></div><strong>{data.summary.control_pass_rate}%</strong><small>{data.summary.planned_audits} audit reviews in plan</small></section>
                <section className="stat-card"><div><span>Continuous GL Flags</span><Sparkles size={18} /></div><strong>{data.summary.forensic_flags}</strong><small>SoD, Weekend &amp; Override checks</small></section>
                <section className="stat-card"><div><span>Remediated Findings</span><CheckCircle2 size={18} /></div><strong>{data.summary.remediated_count}</strong><small>Verified closed for Audit Committee</small></section>
            </div>

            <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap" }}>
                {([
                    ["findings", "1. Audit Findings & Remediation Tracker"],
                    ["plan_controls", "2. Risk-Based Annual Audit Plan"],
                    ["ai_forensics", "3. Continuous AI GL & SoD Monitoring"],
                ] as const).map(([k, l]) => (
                    <button key={k} className={tab === k ? "primary" : "secondary"} onClick={() => setTab(k)}>{l}</button>
                ))}
            </div>

            {tab === "findings" && (
                <section className="panel">
                    <h2>Internal Audit Findings Register (Criteria → Condition → Cause → Remediation)</h2>
                    {data.permissions.can_manage && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/audit-practice/findings", { ...findForm, audit_stream: "internal" }, "Internal audit finding logged."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Department / Area<input required value={findForm.department_or_area} onChange={(e) => setFindForm({ ...findForm, department_or_area: e.target.value })} /></label>
                            <label className="field">Finding Title<input required value={findForm.title} onChange={(e) => setFindForm({ ...findForm, title: e.target.value })} placeholder="e.g. Split POs bypassing tender limit" /></label>
                            <label className="field">Severity<select value={findForm.severity} onChange={(e) => setFindForm({ ...findForm, severity: e.target.value })}><option value="critical">Critical</option><option value="high">High</option><option value="medium">Medium</option><option value="low">Low</option></select></label>
                            <label className="field">Action Owner<input value={findForm.action_owner} onChange={(e) => setFindForm({ ...findForm, action_owner: e.target.value })} placeholder="Procurement Manager" /></label>
                            <label className="field">Due Date<input type="date" value={findForm.remediation_due_date} onChange={(e) => setFindForm({ ...findForm, remediation_due_date: e.target.value })} /></label>
                            <label className="field">Recommendation<input value={findForm.recommendation} onChange={(e) => setFindForm({ ...findForm, recommendation: e.target.value })} placeholder="Enforce 3-way PO approval" /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Log Finding</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Code &amp; Area</th><th>Finding &amp; Recommendation</th><th>Severity</th><th>Owner &amp; Due</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                                {data.findings.map((f) => (
                                    <tr key={f.id}>
                                        <td><strong>{f.finding_code}</strong> · {f.department_or_area}</td>
                                        <td><strong>{f.title}</strong><small style={{ display: "block" }}>{f.recommendation || f.condition_detail}</small></td>
                                        <td><span className="soft-badge" style={["critical", "high"].includes(f.severity) ? { background: "#fee2e2", color: "#991b1b" } : undefined}>{f.severity.toUpperCase()}</span></td>
                                        <td>{f.action_owner || "—"}<small style={{ display: "block" }}>{f.remediation_due_date}</small></td>
                                        <td><span className="soft-badge">{f.status.toUpperCase()}</span></td>
                                        <td>
                                            {f.status !== "remediated" && data.permissions.can_manage && (
                                                <button className="secondary" style={{ fontSize: 11, padding: "3px 7px" }} onClick={() => post(`/audit-practice/findings/${f.id}`, { status: "remediated" }, "Finding verified remediated.")}>
                                                    <CheckCircle2 size={12} /> Close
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

            {tab === "plan_controls" && (
                <section className="panel">
                    <h2>Annual Risk-Based Internal Audit Plan</h2>
                    {data.permissions.can_manage && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/audit-practice/engagements", { ...planForm, internal_view: true }, "Internal audit review added to annual plan."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Audit Unit / Branch / Process<input required value={planForm.client_or_unit_name} onChange={(e) => setPlanForm({ ...planForm, client_or_unit_name: e.target.value })} placeholder="e.g. Fuel Forecourt & Cash-Up Controls" /></label>
                            <label className="field">Type<select value={planForm.audit_type} onChange={(e) => setPlanForm({ ...planForm, audit_type: e.target.value })}><option value="internal_risk">Risk-Based Operational Audit</option><option value="forensic">Special Forensic Investigation</option></select></label>
                            <label className="field">Fiscal Year<input value={planForm.fiscal_year} onChange={(e) => setPlanForm({ ...planForm, fiscal_year: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Add to Audit Plan</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Code</th><th>Audit Area / Process</th><th>Type</th><th>FY</th><th>Stage</th></tr></thead>
                            <tbody>
                                {data.engagements.map((e) => (
                                    <tr key={e.id}>
                                        <td><strong>{e.engagement_code}</strong></td>
                                        <td>{e.client_or_unit_name}</td>
                                        <td>{e.audit_type.replace("_", " ").toUpperCase()}</td>
                                        <td>{e.fiscal_year}</td>
                                        <td><span className="soft-badge">{e.stage.toUpperCase()}</span></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "ai_forensics" && (
                <section className="panel">
                    <h2>Continuous 100% GL Anomaly, SoD &amp; Fraud Monitoring</h2>
                    {aiScan?.ai_commentary && (
                        <div style={{ padding: "0.9rem", background: "#f0fdf4", border: "1px solid #bbf7d0", borderRadius: 8, margin: "0.75rem 0" }}>
                            <strong>AI Risk Commentary ({aiScan.ai_commentary.going_concern_status}):</strong>
                            <p style={{ margin: "0.4rem 0" }}>{aiScan.ai_commentary.executive_narrative}</p>
                        </div>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>ISA</th><th>Severity</th><th>Journal #</th><th>Date</th><th>Amount</th><th>Control Exception Detail</th></tr></thead>
                            <tbody>
                                {(aiScan?.flags ?? []).length === 0 ? (
                                    <tr><td colSpan={6} className="muted">No automated control or ISA 240 exceptions detected across {aiScan?.summary?.batches_scanned ?? 0} journals.</td></tr>
                                ) : (
                                    aiScan.flags.map((f: any, idx: number) => (
                                        <tr key={idx}>
                                            <td><strong>{f.isa}</strong></td>
                                            <td><span className="soft-badge" style={f.severity === "high" ? { background: "#fee2e2", color: "#991b1b" } : undefined}>{f.severity.toUpperCase()}</span></td>
                                            <td>{f.journal}</td>
                                            <td>{f.date}</td>
                                            <td><strong>${Number(f.amount_usd).toLocaleString()}</strong></td>
                                            <td>{f.detail}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </div>
    );
}
