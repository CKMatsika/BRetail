import React, { useState } from "react";
import {
    Briefcase,
    ShieldCheck,
    FileSpreadsheet,
    AlertTriangle,
    Sparkles,
    Plus,
    KeyRound,
    CheckCircle2,
    Scale,
} from "lucide-react";

export type AuditPracticeData = {
    summary: {
        practice_clients: number;
        statutory_alerts: number;
        active_engagements: number;
        open_pbc_items: number;
        forensic_flags: number;
        unadjusted_sum_usd: number;
        active_auditor_passes: number;
    };
    clients: Array<any>;
    engagements: Array<any>;
    auditor_passes: Array<any>;
    forensic_scan: any;
    permissions: { can_manage: boolean };
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function AuditPracticeHub({ initialData }: { initialData?: AuditPracticeData }) {
    const [data, setData] = useState<AuditPracticeData | null>(initialData ?? null);
    const [tab, setTab] = useState<"clients" | "engagements" | "pbc_aaje" | "ai_forensics" | "auditor_pass">("clients");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [aiScan, setAiScan] = useState<any>(initialData?.forensic_scan ?? null);
    const [aiLetter, setAiLetter] = useState<any>(null);

    const [clientForm, setClientForm] = useState({
        client_name: "",
        bp_number: "",
        vat_number: "",
        service_scope: "statutory_audit",
        financial_year_end: "31 Dec",
        vat_filing_status: "up_to_date",
        qpd_status: "up_to_date",
        monthly_close_status: "open",
        annual_retainer_usd: "3600",
    });

    const [engForm, setEngForm] = useState({
        client_or_unit_name: "",
        audit_type: "external_isa",
        fiscal_year: `FY${new Date().getFullYear()}`,
        materiality_basis: "revenue_1pct",
        benchmark_amount_usd: "500000",
        lead_partner: "",
    });

    const [wpForm, setWpForm] = useState({
        engagement_id: "",
        section: "Revenue & Debtors",
        title: "",
        isa_reference: "ISA 330",
        test_result: "pass",
        sample_size: "25",
        sample_value_usd: "120000",
        procedures_and_conclusion: "",
    });

    const [pbcForm, setPbcForm] = useState({
        engagement_id: "",
        item_title: "",
        requested_from: "Finance Manager",
        due_date: new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10),
    });

    const [adjForm, setAdjForm] = useState({
        engagement_id: "",
        adjustment_type: "aaje",
        debit_account: "",
        credit_account: "",
        amount_usd: "",
        rationale: "",
    });

    const [passForm, setPassForm] = useState({
        auditor_firm_name: "",
        auditor_name: "",
        auditor_email: "",
        fiscal_year: `FY${new Date().getFullYear()}`,
        valid_days: "14",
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
            if (!res.ok) {
                setError(json.message || "Request failed.");
            } else {
                if (json.dashboard) setData(json.dashboard);
                else {
                    const ref = await fetch("/audit-practice/data", { headers: { Accept: "application/json" } });
                    if (ref.ok) setData(await ref.json());
                }
                setNotice(successMsg);
                return json;
            }
        } finally {
            setBusy(false);
        }
        return null;
    };

    const runAiScan = async () => {
        setBusy(true);
        setError(null);
        try {
            const res = await fetch("/accounting/ai-audit-scan", { headers: { Accept: "application/json" } });
            const json = await res.json();
            if (res.ok) {
                setAiScan(json);
                setNotice("100% Population GL Forensic Scan & AI Audit Commentary completed.");
            }
        } finally {
            setBusy(false);
        }
    };

    const generateManagementLetter = async (engId: number) => {
        const res = await post(`/audit-practice/engagements/${engId}/ai-management-letter`, {}, "ISA 265 Management Letter & Opinion drafted!");
        if (res?.letter) setAiLetter(res.letter);
    };

    if (!data) return <section className="panel">Loading Accounting &amp; External Audit Practice…</section>;

    const defaultEngId = data.engagements[0]?.id ? String(data.engagements[0].id) : "";

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            <section className="panel" style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: "0.75rem", borderLeft: "4px solid #0d5c46" }}>
                <div>
                    <strong style={{ display: "flex", alignItems: "center", gap: 8 }}>
                        <Briefcase size={19} /> Accounting &amp; External Audit Practice (PAAB / ICAZ ISA Suite)
                    </strong>
                    <div className="muted" style={{ fontSize: "0.85rem" }}>
                        Multi-client ZIMRA statutory radar, ISA 320 materiality, working papers, PBCs, AAJEs/SUM, 100% AI GL forensics &amp; read-only auditor passes.
                    </div>
                </div>
                <button className="primary" onClick={() => { setTab("ai_forensics"); runAiScan(); }} disabled={busy}>
                    <Sparkles size={15} /> Run AI 100% GL Forensic Scan
                </button>
            </section>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            <div className="stat-grid">
                <section className="stat-card"><div><span>Practice Clients</span><Briefcase size={18} /></div><strong>{data.summary.practice_clients}</strong><small>{data.summary.statutory_alerts} ZIMRA statutory alerts</small></section>
                <section className="stat-card"><div><span>Active ISA Engagements</span><Scale size={18} /></div><strong>{data.summary.active_engagements}</strong><small>{data.summary.open_pbc_items} open PBC requests</small></section>
                <section className="stat-card"><div><span>ISA 240 Forensic Flags</span><AlertTriangle size={18} /></div><strong>{data.summary.forensic_flags}</strong><small>100% GL population scanned</small></section>
                <section className="stat-card"><div><span>Unadjusted SUM / Passes</span><KeyRound size={18} /></div><strong>${data.summary.unadjusted_sum_usd.toLocaleString()}</strong><small>{data.summary.active_auditor_passes} active auditor portals</small></section>
            </div>

            <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap" }}>
                {([
                    ["clients", "1. Client Portfolio & Statutory Radar"],
                    ["engagements", "2. ISA Engagements, Materiality & WPs"],
                    ["pbc_aaje", "3. PBC Tracker & AAJEs / SUM"],
                    ["ai_forensics", "4. AI 100% GL Forensics & Mgmt Letter"],
                    ["auditor_pass", "5. Read-Only External Auditor Portal"],
                ] as const).map(([k, l]) => (
                    <button key={k} className={tab === k ? "primary" : "secondary"} onClick={() => setTab(k)}>{l}</button>
                ))}
            </div>

            {tab === "clients" && (
                <section className="panel">
                    <h2>Client Portfolio &amp; ZIMRA Statutory Deadline Radar</h2>
                    {data.permissions.can_manage && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/audit-practice/clients", { ...clientForm, annual_retainer_usd: Number(clientForm.annual_retainer_usd || 0) }, "Practice client added."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Client Entity<input required value={clientForm.client_name} onChange={(e) => setClientForm({ ...clientForm, client_name: e.target.value })} placeholder="e.g. Msasa Steel Pvt Ltd" /></label>
                            <label className="field">ZIMRA BP #<input value={clientForm.bp_number} onChange={(e) => setClientForm({ ...clientForm, bp_number: e.target.value })} /></label>
                            <label className="field">Scope<select value={clientForm.service_scope} onChange={(e) => setClientForm({ ...clientForm, service_scope: e.target.value })}><option value="bookkeeping_tax">Bookkeeping &amp; Tax</option><option value="statutory_audit">Statutory Audit (ISA)</option><option value="internal_audit">Internal Audit</option><option value="advisory">Advisory / IFRS</option></select></label>
                            <label className="field">VAT Status<select value={clientForm.vat_filing_status} onChange={(e) => setClientForm({ ...clientForm, vat_filing_status: e.target.value })}><option value="up_to_date">Up to Date</option><option value="pending">Due 25th</option><option value="overdue">Overdue</option></select></label>
                            <label className="field">QPD Status<select value={clientForm.qpd_status} onChange={(e) => setClientForm({ ...clientForm, qpd_status: e.target.value })}><option value="up_to_date">Up to Date</option><option value="pending">Due Soon</option><option value="overdue">Overdue</option></select></label>
                            <label className="field">Monthly Close<select value={clientForm.monthly_close_status} onChange={(e) => setClientForm({ ...clientForm, monthly_close_status: e.target.value })}><option value="open">Open</option><option value="in_review">Partner Review</option><option value="locked">Period Locked</option></select></label>
                            <label className="field">Retainer ($/yr)<input type="number" value={clientForm.annual_retainer_usd} onChange={(e) => setClientForm({ ...clientForm, annual_retainer_usd: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Add Client</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Code &amp; Client</th><th>BP / Scope</th><th>VAT (25th)</th><th>QPDs</th><th>Month-End Close</th><th>Annual Retainer</th></tr></thead>
                            <tbody>
                                {data.clients.map((c) => (
                                    <tr key={c.id}>
                                        <td><strong>{c.client_code}</strong> · {c.client_name}</td>
                                        <td>{c.bp_number || "—"}<small style={{ display: "block" }}>{c.service_scope.replace("_", " ").toUpperCase()}</small></td>
                                        <td><span className="soft-badge" style={c.vat_filing_status === "overdue" ? { background: "#fee2e2", color: "#991b1b" } : undefined}>{c.vat_filing_status.toUpperCase()}</span></td>
                                        <td><span className="soft-badge" style={c.qpd_status === "overdue" ? { background: "#fee2e2", color: "#991b1b" } : undefined}>{c.qpd_status.toUpperCase()}</span></td>
                                        <td><span className="soft-badge">{c.monthly_close_status.toUpperCase()}</span></td>
                                        <td><strong>${Number(c.annual_retainer_usd).toLocaleString()}</strong></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "engagements" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    <section className="panel">
                        <h2>Create ISA Audit Engagement &amp; Auto-Compute ISA 320 Materiality</h2>
                        {data.permissions.can_manage && (
                            <form onSubmit={(e) => { e.preventDefault(); post("/audit-practice/engagements", { ...engForm, benchmark_amount_usd: Number(engForm.benchmark_amount_usd || 0) }, "ISA Engagement created with Materiality thresholds."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                                <label className="field">Client / Auditee<input required value={engForm.client_or_unit_name} onChange={(e) => setEngForm({ ...engForm, client_or_unit_name: e.target.value })} placeholder="Client Name" /></label>
                                <label className="field">Fiscal Year<input value={engForm.fiscal_year} onChange={(e) => setEngForm({ ...engForm, fiscal_year: e.target.value })} /></label>
                                <label className="field">ISA 320 Basis<select value={engForm.materiality_basis} onChange={(e) => setEngForm({ ...engForm, materiality_basis: e.target.value })}><option value="revenue_1pct">1% of Revenue</option><option value="pbt_5pct">5% of Profit Before Tax</option><option value="assets_1pct">1% of Total Assets</option></select></label>
                                <label className="field">Benchmark USD (0 = Live GL)<input type="number" value={engForm.benchmark_amount_usd} onChange={(e) => setEngForm({ ...engForm, benchmark_amount_usd: e.target.value })} /></label>
                                <label className="field">Lead Partner<input value={engForm.lead_partner} onChange={(e) => setEngForm({ ...engForm, lead_partner: e.target.value })} placeholder="CA(Z) Partner" /></label>
                                <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Create Engagement</button>
                            </form>
                        )}
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code &amp; Client</th><th>Overall Materiality</th><th>Performance (75%)</th><th>Trivial (5%)</th><th>Opinion</th><th>Action</th></tr></thead>
                                <tbody>
                                    {data.engagements.map((e) => (
                                        <tr key={e.id}>
                                            <td><strong>{e.engagement_code}</strong> · {e.client_or_unit_name}<small style={{ display: "block" }}>{e.fiscal_year} · {e.stage.toUpperCase()}</small></td>
                                            <td><strong>${Number(e.overall_materiality_usd).toLocaleString()}</strong></td>
                                            <td>${Number(e.performance_materiality_usd).toLocaleString()}</td>
                                            <td>${Number(e.trivial_threshold_usd).toLocaleString()}</td>
                                            <td><span className="soft-badge">{e.opinion_type.toUpperCase()}</span></td>
                                            <td>
                                                <button className="secondary" onClick={() => { setTab("ai_forensics"); generateManagementLetter(e.id); }} disabled={busy}>
                                                    <Sparkles size={13} /> Draft AI Mgmt Letter
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    {data.engagements.length > 0 && (
                        <section className="panel">
                            <h2>ISA Working Papers &amp; Sampling Log</h2>
                            {data.permissions.can_manage && (
                                <form onSubmit={(e) => { e.preventDefault(); post("/audit-practice/working-papers", { ...wpForm, engagement_id: Number(wpForm.engagement_id || defaultEngId), sample_size: Number(wpForm.sample_size || 0), sample_value_usd: Number(wpForm.sample_value_usd || 0) }, "Working paper logged."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                                    <label className="field">Engagement<select value={wpForm.engagement_id || defaultEngId} onChange={(e) => setWpForm({ ...wpForm, engagement_id: e.target.value })}>{data.engagements.map((e) => <option key={e.id} value={e.id}>{e.engagement_code} — {e.client_or_unit_name}</option>)}</select></label>
                                    <label className="field">Section<input value={wpForm.section} onChange={(e) => setWpForm({ ...wpForm, section: e.target.value })} /></label>
                                    <label className="field">Working Paper Title<input required value={wpForm.title} onChange={(e) => setWpForm({ ...wpForm, title: e.target.value })} placeholder="e.g. Revenue Cut-Off MUS Test" /></label>
                                    <label className="field">ISA Ref<input value={wpForm.isa_reference} onChange={(e) => setWpForm({ ...wpForm, isa_reference: e.target.value })} /></label>
                                    <label className="field">Sample Size<input type="number" value={wpForm.sample_size} onChange={(e) => setWpForm({ ...wpForm, sample_size: e.target.value })} /></label>
                                    <label className="field">Result<select value={wpForm.test_result} onChange={(e) => setWpForm({ ...wpForm, test_result: e.target.value })}><option value="pass">Pass</option><option value="exception">Exception Noted</option><option value="reviewed">Partner Reviewed</option><option value="in_progress">In Progress</option></select></label>
                                    <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Log WP</button>
                                </form>
                            )}
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Ref &amp; ISA</th><th>Section &amp; Title</th><th>Sample Tested</th><th>Result</th></tr></thead>
                                    <tbody>
                                        {data.engagements.flatMap((e) => (e.working_papers || []).map((w: any) => (
                                            <tr key={w.id}>
                                                <td><strong>{w.wp_ref}</strong> · {w.isa_reference}</td>
                                                <td>{w.section}: {w.title}</td>
                                                <td>{w.sample_size} items (${Number(w.sample_value_usd).toLocaleString()})</td>
                                                <td><span className="soft-badge">{w.test_result.toUpperCase()}</span></td>
                                            </tr>
                                        )))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}
                </div>
            )}

            {tab === "pbc_aaje" && (
                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(340px, 1fr))", gap: "1rem" }}>
                    <section className="panel">
                        <h2>Prepared-By-Client (PBC) Request Tracker</h2>
                        {data.permissions.can_manage && data.engagements.length > 0 && (
                            <form onSubmit={(e) => { e.preventDefault(); post("/audit-practice/pbc", { ...pbcForm, engagement_id: Number(pbcForm.engagement_id || defaultEngId) }, "PBC request logged."); }} style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: "0.6rem", margin: "0.75rem 0 1rem" }}>
                                <label className="field">Engagement<select value={pbcForm.engagement_id || defaultEngId} onChange={(e) => setPbcForm({ ...pbcForm, engagement_id: e.target.value })}>{data.engagements.map((e) => <option key={e.id} value={e.id}>{e.engagement_code}</option>)}</select></label>
                                <label className="field">Due Date<input type="date" value={pbcForm.due_date} onChange={(e) => setPbcForm({ ...pbcForm, due_date: e.target.value })} /></label>
                                <label className="field" style={{ gridColumn: "span 2" }}>Document Requested<input required value={pbcForm.item_title} onChange={(e) => setPbcForm({ ...pbcForm, item_title: e.target.value })} placeholder="e.g. Bank Confirmation Letter & ZIMRA Tax Clearance" /></label>
                                <button className="primary" type="submit" disabled={busy} style={{ gridColumn: "span 2" }}><Plus size={15} /> Add PBC Item</button>
                            </form>
                        )}
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code &amp; Item</th><th>Due</th><th>Status</th><th></th></tr></thead>
                                <tbody>
                                    {data.engagements.flatMap((e) => (e.pbc_requests || []).map((p: any) => (
                                        <tr key={p.id}>
                                            <td><strong>{p.pbc_code}</strong> · {p.item_title}</td>
                                            <td>{p.due_date}</td>
                                            <td><span className="soft-badge">{p.status.toUpperCase()}</span></td>
                                            <td>{p.status !== "accepted" && <button className="secondary" style={{ fontSize: 11, padding: "3px 7px" }} onClick={() => post(`/audit-practice/pbc/${p.id}`, { status: "accepted" }, "PBC marked accepted.")}><CheckCircle2 size={12} /> Accept</button>}</td>
                                        </tr>
                                    )))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section className="panel">
                        <h2>Audit Adjustments (AAJEs) &amp; Unadjusted SUM</h2>
                        {data.permissions.can_manage && data.engagements.length > 0 && (
                            <form onSubmit={(e) => { e.preventDefault(); post("/audit-practice/adjustments", { ...adjForm, engagement_id: Number(adjForm.engagement_id || defaultEngId), amount_usd: Number(adjForm.amount_usd || 0) }, "Audit adjustment recorded."); }} style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: "0.6rem", margin: "0.75rem 0 1rem" }}>
                                <label className="field">Engagement<select value={adjForm.engagement_id || defaultEngId} onChange={(e) => setAdjForm({ ...adjForm, engagement_id: e.target.value })}>{data.engagements.map((e) => <option key={e.id} value={e.id}>{e.engagement_code}</option>)}</select></label>
                                <label className="field">Type<select value={adjForm.adjustment_type} onChange={(e) => setAdjForm({ ...adjForm, adjustment_type: e.target.value })}><option value="aaje">AAJE (Adjusting Entry)</option><option value="sum">SUM (Unadjusted)</option></select></label>
                                <label className="field">Debit Account<input required value={adjForm.debit_account} onChange={(e) => setAdjForm({ ...adjForm, debit_account: e.target.value })} placeholder="e.g. Bad Debt Expense" /></label>
                                <label className="field">Credit Account<input required value={adjForm.credit_account} onChange={(e) => setAdjForm({ ...adjForm, credit_account: e.target.value })} placeholder="e.g. ECL Allowance" /></label>
                                <label className="field">Amount (USD)<input required type="number" step="0.01" value={adjForm.amount_usd} onChange={(e) => setAdjForm({ ...adjForm, amount_usd: e.target.value })} /></label>
                                <label className="field">Rationale<input value={adjForm.rationale} onChange={(e) => setAdjForm({ ...adjForm, rationale: e.target.value })} /></label>
                                <button className="primary" type="submit" disabled={busy} style={{ gridColumn: "span 2" }}><Plus size={15} /> Log Adjustment</button>
                            </form>
                        )}
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code</th><th>Dr / Cr</th><th>Amount</th><th>Status</th></tr></thead>
                                <tbody>
                                    {data.engagements.flatMap((e) => (e.adjustments || []).map((a: any) => (
                                        <tr key={a.id}>
                                            <td><strong>{a.aaje_code}</strong></td>
                                            <td>Dr {a.debit_account} / Cr {a.credit_account}</td>
                                            <td><strong>${Number(a.amount_usd).toLocaleString()}</strong></td>
                                            <td><span className="soft-badge">{a.status.toUpperCase()}</span></td>
                                        </tr>
                                    )))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "ai_forensics" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    <section className="panel">
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8 }}>
                            <h2>AI 100% Population GL Forensic Scanner (ISA 240 &amp; Benford&apos;s Law)</h2>
                            <button className="primary" onClick={runAiScan} disabled={busy}><Sparkles size={14} /> Re-Run AI Forensic Scan</button>
                        </div>
                        {aiScan?.ai_commentary && (
                            <div style={{ padding: "0.9rem", background: "#f0fdf4", border: "1px solid #bbf7d0", borderRadius: 8, margin: "0.75rem 0" }}>
                                <strong>AI Audit Partner Commentary ({aiScan.ai_commentary.going_concern_status}):</strong>
                                <p style={{ margin: "0.4rem 0" }}>{aiScan.ai_commentary.executive_narrative}</p>
                            </div>
                        )}
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>ISA</th><th>Severity</th><th>Journal #</th><th>Date</th><th>Amount</th><th>Forensic Flag Detail</th></tr></thead>
                                <tbody>
                                    {(aiScan?.flags ?? []).length === 0 ? (
                                        <tr><td colSpan={6} className="muted">Zero ISA 240 forensic anomalies detected across {aiScan?.summary?.batches_scanned ?? 0} posted journals.</td></tr>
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

                    {aiLetter && (
                        <section className="panel" style={{ borderLeft: "4px solid #0d5c46" }}>
                            <h2>AI-Drafted ISA 265 Management Letter &amp; Opinion ({aiLetter.opinion_recommendation})</h2>
                            <p>{aiLetter.executive_summary}</p>
                            <ul>
                                {(aiLetter.key_audit_matters ?? []).map((k: string, i: number) => <li key={i}>{k}</li>)}
                            </ul>
                        </section>
                    )}
                </div>
            )}

            {tab === "auditor_pass" && (
                <section className="panel">
                    <h2>Read-Only External Auditor Portal Passes (Zero-Edit Live GL Access)</h2>
                    <p className="muted">Issue a time-limited, read-only link for PAAB/ICAZ external auditors to inspect Trial Balance, GL drill-down, ISA 240 flags, and Audit Logs without editing live books.</p>
                    {data.permissions.can_manage && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/accounting/auditor-pass", { ...passForm, valid_days: Number(passForm.valid_days || 14) }, "Read-Only External Auditor Pass issued!"); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Audit Firm<input required value={passForm.auditor_firm_name} onChange={(e) => setPassForm({ ...passForm, auditor_firm_name: e.target.value })} placeholder="e.g. BDO Zimbabwe / Grant Thornton" /></label>
                            <label className="field">Auditor Name<input required value={passForm.auditor_name} onChange={(e) => setPassForm({ ...passForm, auditor_name: e.target.value })} /></label>
                            <label className="field">Email<input type="email" value={passForm.auditor_email} onChange={(e) => setPassForm({ ...passForm, auditor_email: e.target.value })} /></label>
                            <label className="field">Valid Days<input type="number" min="1" max="90" value={passForm.valid_days} onChange={(e) => setPassForm({ ...passForm, valid_days: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><KeyRound size={15} /> Issue Read-Only Pass</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Audit Firm &amp; Auditor</th><th>FY</th><th>Expires</th><th>Status</th><th>Portal Link</th></tr></thead>
                            <tbody>
                                {data.auditor_passes.map((p) => (
                                    <tr key={p.id}>
                                        <td><strong>{p.auditor_firm_name}</strong> · {p.auditor_name}</td>
                                        <td>{p.fiscal_year}</td>
                                        <td>{String(p.expires_at).slice(0, 10)}</td>
                                        <td><span className="soft-badge" style={!p.is_active ? { background: "#fee2e2", color: "#991b1b" } : undefined}>{p.is_active ? "ACTIVE" : "REVOKED/EXPIRED"}</span></td>
                                        <td style={{ display: "flex", gap: 6 }}>
                                            {p.is_active && (
                                                <>
                                                    <a className="secondary" href={p.portal_url} target="_blank" rel="noreferrer" style={{ textDecoration: "none", padding: "4px 8px", fontSize: 12 }}>Open Portal</a>
                                                    <button className="secondary" style={{ fontSize: 12, padding: "4px 8px" }} onClick={() => post(`/accounting/auditor-pass/${p.id}/revoke`, {}, "Auditor Pass revoked.")}>Revoke</button>
                                                </>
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
