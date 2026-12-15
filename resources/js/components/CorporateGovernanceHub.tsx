import React, { useState } from "react";
import { AlertTriangle, Building2, Calendar, FileCheck, FileText, Gavel, Landmark, Link2, Pencil, RefreshCw, Trash2, Users } from "lucide-react";

export type GovernanceData = {
    currency: string;
    registers: Array<{ id: number; register_type: string; full_name: string; id_or_reg_number: string | null; role_or_class: string | null; shareholding_count: string | number; shareholding_percent: string | number; appointed_on: string | null; status: string; managed_document_id: number | null; linked_document_title: string | null }>;
    meetings: Array<{ id: number; meeting_type: string; title: string; meeting_date: string; chairperson: string | null; quorum_met: boolean; minutes_summary: string | null; resolutions: Array<{ title: string; status: string }> | null; status: string; managed_document_id: number | null; linked_document_title: string | null }>;
    contracts: Array<{ id: number; contract_number: string; title: string; counterparty: string; contract_type: string; currency: string; contract_value: string | number; start_date: string; expiry_date: string | null; notice_days: number; auto_renews: boolean; approval_stage: string; days_to_expiry: number | null; renewal_alert: string; managed_document_id: number | null; linked_document_title: string | null }>;
    briefs: Array<{ id: number; brief_number: string; law_firm_name: string; lead_counsel: string | null; matter_title: string; category: string; currency: string; fee_budget: string | number; actual_billed: string | number; contingent_liability_provision: string | number; risk_rating: string; status: string; over_budget: boolean; managed_document_id: number | null; linked_document_title: string | null }>;
    managed_documents: Array<{ id: number; title: string | null; original_filename: string; detected_type: string | null }>;
    summary: {
        active_directors: number;
        shareholders_count: number;
        ubo_count: number;
        contracts_expiring_soon: number;
        contracts_expired: number;
        compliance_certs_active: number;
        compliance_certs_attention: number;
        external_legal_budget: number;
        external_legal_actual: number;
        contingent_provisions: number;
    };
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

export default function CorporateGovernanceHub({ initialData, canManage }: { initialData?: GovernanceData | null; canManage: boolean }) {
    const [data, setData] = useState<GovernanceData | null>(initialData ?? null);
    const [tab, setTab] = useState<"contracts" | "meetings" | "registers" | "briefs">("contracts");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const today = new Date().toISOString().slice(0, 10);

    const blankContract = { title: "", counterparty: "", contract_type: "supplier", contract_value: "0", start_date: today, expiry_date: "", notice_days: "60", auto_renews: false, approval_stage: "legal_review", managed_document_id: "" };
    const [editContractId, setEditContractId] = useState<number | null>(null);
    const [contractForm, setContractForm] = useState(blankContract);

    const blankMeeting = { meeting_type: "board", title: "", meeting_date: today, chairperson: "", quorum_met: true, minutes_summary: "", resolution_text: "", status: "scheduled", managed_document_id: "" };
    const [editMeetingId, setEditMeetingId] = useState<number | null>(null);
    const [meetingForm, setMeetingForm] = useState(blankMeeting);

    const blankReg = { register_type: "director", full_name: "", id_or_reg_number: "", role_or_class: "Executive Director", shareholding_count: "0", shareholding_percent: "0", appointed_on: today, status: "active", managed_document_id: "" };
    const [editRegId, setEditRegId] = useState<number | null>(null);
    const [regForm, setRegForm] = useState(blankReg);

    const blankBrief = { law_firm_name: "", lead_counsel: "", matter_title: "", category: "litigation", fee_budget: "0", actual_billed: "0", contingent_liability_provision: "0", risk_rating: "medium", status: "active", managed_document_id: "" };
    const [editBriefId, setEditBriefId] = useState<number | null>(null);
    const [briefForm, setBriefForm] = useState(blankBrief);

    const reload = async () => {
        setBusy(true);
        setError(null);
        try {
            setData(await apiJson("/governance/data"));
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

    if (!data) return <div className="panel"><button className="primary" onClick={reload}>Load Company Secretary &amp; Legal Governance</button></div>;
    const cur = data.currency;

    const docPicker = (value: string, onChange: (v: string) => void) => (
        <label className="field">
            Link from Document Hub
            <select value={value} onChange={(e) => onChange(e.target.value)}>
                <option value="">None (Optional)</option>
                {data.managed_documents.map((d) => (
                    <option key={d.id} value={d.id}>
                        #{d.id} · {d.title || d.original_filename}
                    </option>
                ))}
            </select>
        </label>
    );

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
            <div className="panel" style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "center", gap: 12 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#145e4b" }}>
                        IN-HOUSE LEGAL &amp; COMPANY SECRETARY · COBE ACT [CHAPTER 24:31] &amp; ZIMCODE
                    </div>
                    <h2 style={{ margin: "4px 0 2px" }}>Corporate Governance, Contract Lifecycle &amp; External Counsel</h2>
                    <p className="muted" style={{ margin: 0 }}>
                        Integrated directly with <strong>Document Management</strong> (attach scanned Board Packs, Contracts &amp; CR6/CR11 filings without re-uploading) and <strong>Compliance Vault</strong> ({data.summary.compliance_certs_active} active statutory certificates · {data.summary.compliance_certs_attention} needing attention).
                    </p>
                </div>
                <button className="secondary" disabled={busy} onClick={reload}><RefreshCw size={14} /> Refresh</button>
            </div>

            {notice && <div className="panel" style={{ background: "#ecfdf5", borderColor: "#6ee7b7", color: "#065f46" }}>{notice}</div>}
            {error && <div className="panel" style={{ background: "#fef2f2", borderColor: "#fca5a5", color: "#991b1b" }}>{error}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(190px, 1fr))", gap: 12 }}>
                <div className="panel"><small className="muted">CONTRACT RENEWAL RADAR</small><div style={{ fontSize: 22, fontWeight: 700, color: data.summary.contracts_expiring_soon + data.summary.contracts_expired > 0 ? "#b91c1c" : "#145e4b" }}>{data.summary.contracts_expiring_soon} Expiring · {data.summary.contracts_expired} Expired</div></div>
                <div className="panel"><small className="muted">COBE ACT REGISTERS</small><div style={{ fontSize: 22, fontWeight: 700 }}>{data.summary.active_directors} Dir · {data.summary.shareholders_count} Sh · {data.summary.ubo_count} UBO</div></div>
                <div className="panel"><small className="muted">EXTERNAL LEGAL SPEND</small><div style={{ fontSize: 22, fontWeight: 700 }}>{cur} {fmt(data.summary.external_legal_actual)}</div><small className="muted">Budget: {cur} {fmt(data.summary.external_legal_budget)}</small></div>
                <div className="panel"><small className="muted">LITIGATION PROVISIONS (CFO)</small><div style={{ fontSize: 22, fontWeight: 700, color: "#b45309" }}>{cur} {fmt(data.summary.contingent_provisions)}</div></div>
            </div>

            <div style={{ display: "flex", flexWrap: "wrap", gap: 8 }}>
                {[
                    { k: "contracts", label: `Contracts & Renewals (${data.contracts.length})`, icon: FileText },
                    { k: "meetings", label: `Board, AGM & Resolutions (${data.meetings.length})`, icon: Calendar },
                    { k: "registers", label: `COBE Registers (${data.registers.length})`, icon: Users },
                    { k: "briefs", label: `External Counsel & Provisions (${data.briefs.length})`, icon: Gavel },
                ].map((t) => {
                    const Icon = t.icon;
                    return <button key={t.k} type="button" className={tab === t.k ? "primary" : "secondary"} onClick={() => setTab(t.k as any)} style={{ display: "inline-flex", alignItems: "center", gap: 6 }}><Icon size={15} /> {t.label}</button>;
                })}
            </div>

            {/* TAB 1: CONTRACTS (CLM) */}
            {tab === "contracts" && (
                <>
                    {canManage && (
                        <form className="panel" onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const payload = {
                                    ...contractForm,
                                    contract_value: Number(contractForm.contract_value || 0),
                                    notice_days: Number(contractForm.notice_days || 60),
                                    expiry_date: contractForm.expiry_date || null,
                                    managed_document_id: contractForm.managed_document_id ? Number(contractForm.managed_document_id) : null,
                                };
                                const r = editContractId
                                    ? await apiJson(`/governance/contracts/${editContractId}`, "PATCH", payload)
                                    : await apiJson("/governance/contracts", "POST", payload);
                                setContractForm(blankContract);
                                setEditContractId(null);
                                return r;
                            });
                        }}>
                            <div style={{ display: "flex", justifyContent: "space-between", marginBottom: 8 }}>
                                <h3 style={{ margin: 0 }}>{editContractId ? "Edit Contract" : "Register Corporate Contract"}</h3>
                                {editContractId && <button type="button" className="secondary" onClick={() => { setEditContractId(null); setContractForm(blankContract); }}>Cancel</button>}
                            </div>
                            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(155px, 1fr))", gap: 8, alignItems: "end" }}>
                                <label className="field">Title<input required value={contractForm.title} onChange={(e) => setContractForm({ ...contractForm, title: e.target.value })} placeholder="e.g. HQ Office Lease" /></label>
                                <label className="field">Counterparty<input required value={contractForm.counterparty} onChange={(e) => setContractForm({ ...contractForm, counterparty: e.target.value })} /></label>
                                <label className="field">Type<select value={contractForm.contract_type} onChange={(e) => setContractForm({ ...contractForm, contract_type: e.target.value })}><option value="supplier">Supplier</option><option value="client_sla">Client SLA</option><option value="lease">Lease</option><option value="loan_facility">Loan / Banking</option><option value="joint_venture">Joint Venture</option><option value="insurance">Insurance</option><option value="nda">NDA</option></select></label>
                                <label className="field">Value ({cur})<input type="number" step="0.01" value={contractForm.contract_value} onChange={(e) => setContractForm({ ...contractForm, contract_value: e.target.value })} /></label>
                                <label className="field">Start<input type="date" required value={contractForm.start_date} onChange={(e) => setContractForm({ ...contractForm, start_date: e.target.value })} /></label>
                                <label className="field">Expiry<input type="date" value={contractForm.expiry_date} onChange={(e) => setContractForm({ ...contractForm, expiry_date: e.target.value })} /></label>
                                <label className="field">Stage<select value={contractForm.approval_stage} onChange={(e) => setContractForm({ ...contractForm, approval_stage: e.target.value })}><option value="draft">Draft</option><option value="legal_review">Legal Review</option><option value="finance_review">Finance Review</option><option value="ceo_approved">CEO Approved</option><option value="signed">Signed / Active</option><option value="terminated">Terminated</option></select></label>
                                {docPicker(contractForm.managed_document_id, (v) => setContractForm({ ...contractForm, managed_document_id: v }))}
                                <button className="primary" type="submit" disabled={busy}>{editContractId ? "Save Contract" : "+ Add Contract"}</button>
                            </div>
                        </form>
                    )}
                    <div className="panel" style={{ overflowX: "auto" }}>
                        <table className="data-table">
                            <thead><tr><th>Ref</th><th>Contract &amp; Counterparty</th><th style={{ textAlign: "right" }}>Value</th><th>Expiry / Alert</th><th>Stage</th><th>Document Hub</th>{canManage && <th>Actions</th>}</tr></thead>
                            <tbody>
                                {data.contracts.map((c) => (
                                    <tr key={c.id}>
                                        <td><strong>{c.contract_number}</strong></td>
                                        <td><strong>{c.title}</strong><small className="muted" style={{ display: "block" }}>{c.counterparty} · {c.contract_type}</small></td>
                                        <td style={{ textAlign: "right" }}>{c.currency} {fmt(c.contract_value)}</td>
                                        <td>
                                            {c.expiry_date || "Open-ended"}
                                            {c.renewal_alert === "expired" && <span style={{ marginLeft: 6, background: "#fee2e2", color: "#b91c1c", padding: "2px 6px", borderRadius: 999, fontSize: 10, fontWeight: 700 }}>EXPIRED</span>}
                                            {c.renewal_alert === "renewal_window" && <span style={{ marginLeft: 6, background: "#fef3c7", color: "#b45309", padding: "2px 6px", borderRadius: 999, fontSize: 10, fontWeight: 700 }}>NOTICE WINDOW ({c.days_to_expiry}d)</span>}
                                        </td>
                                        <td><span className="soft-badge">{c.approval_stage.replace("_", " ").toUpperCase()}</span></td>
                                        <td>{c.managed_document_id ? <a href={`/documents/${c.managed_document_id}/download`} target="_blank" rel="noreferrer" style={{ display: "inline-flex", alignItems: "center", gap: 4, fontSize: 12 }}><Link2 size={12} /> {c.linked_document_title}</a> : <span className="muted">—</span>}</td>
                                        {canManage && (
                                            <td style={{ whiteSpace: "nowrap" }}>
                                                <button type="button" className="secondary" style={{ padding: "3px 8px", marginRight: 4 }} onClick={() => {
                                                    setEditContractId(c.id);
                                                    setContractForm({ title: c.title, counterparty: c.counterparty, contract_type: c.contract_type, contract_value: String(c.contract_value), start_date: c.start_date, expiry_date: c.expiry_date ?? "", notice_days: String(c.notice_days), auto_renews: c.auto_renews, approval_stage: c.approval_stage, managed_document_id: c.managed_document_id ? String(c.managed_document_id) : "" });
                                                }}><Pencil size={12} /></button>
                                                <button type="button" className="secondary" style={{ padding: "3px 8px", color: "#b91c1c" }} onClick={() => runAction(() => apiJson(`/governance/contracts/${c.id}`, "DELETE"))}><Trash2 size={12} /></button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                                {data.contracts.length === 0 && <tr><td colSpan={7} className="muted" style={{ textAlign: "center" }}>No corporate contracts registered yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {/* TAB 2: BOARD, AGM & RESOLUTIONS */}
            {tab === "meetings" && (
                <>
                    {canManage && (
                        <form className="panel" onSubmit={(e) => {
                            e.preventDefault();
                            const resolutions = meetingForm.resolution_text.split(";").map((s) => s.trim()).filter(Boolean).map((title) => ({ title, status: "passed" }));
                            runAction(async () => {
                                const payload = {
                                    ...meetingForm,
                                    resolutions,
                                    managed_document_id: meetingForm.managed_document_id ? Number(meetingForm.managed_document_id) : null,
                                };
                                const r = editMeetingId
                                    ? await apiJson(`/governance/meetings/${editMeetingId}`, "PATCH", payload)
                                    : await apiJson("/governance/meetings", "POST", payload);
                                setMeetingForm(blankMeeting);
                                setEditMeetingId(null);
                                return r;
                            });
                        }}>
                            <h3 style={{ marginTop: 0 }}>{editMeetingId ? "Edit Board / AGM Meeting" : "Schedule Board, Committee or AGM Meeting"}</h3>
                            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 8, alignItems: "end" }}>
                                <label className="field">Type<select value={meetingForm.meeting_type} onChange={(e) => setMeetingForm({ ...meetingForm, meeting_type: e.target.value })}><option value="board">Board of Directors</option><option value="agm">Annual General Meeting (AGM)</option><option value="egm">Extraordinary GM (EGM)</option><option value="audit_risk">Audit &amp; Risk Committee</option><option value="remco">Remuneration Committee</option></select></label>
                                <label className="field">Title<input required value={meetingForm.title} onChange={(e) => setMeetingForm({ ...meetingForm, title: e.target.value })} placeholder="e.g. Q4 Board Meeting" /></label>
                                <label className="field">Date<input type="date" required value={meetingForm.meeting_date} onChange={(e) => setMeetingForm({ ...meetingForm, meeting_date: e.target.value })} /></label>
                                <label className="field">Chairperson<input value={meetingForm.chairperson} onChange={(e) => setMeetingForm({ ...meetingForm, chairperson: e.target.value })} /></label>
                                <label className="field">Resolutions (semicolon-separated)<input value={meetingForm.resolution_text} onChange={(e) => setMeetingForm({ ...meetingForm, resolution_text: e.target.value })} placeholder="Approve FY2026 Budget; Appoint Auditors" /></label>
                                {docPicker(meetingForm.managed_document_id, (v) => setMeetingForm({ ...meetingForm, managed_document_id: v }))}
                                <button className="primary" type="submit" disabled={busy}>{editMeetingId ? "Save Meeting" : "+ Save Meeting"}</button>
                            </div>
                        </form>
                    )}
                    <div className="panel">
                        <table className="data-table">
                            <thead><tr><th>Date</th><th>Type</th><th>Meeting &amp; Resolutions</th><th>Board Pack (Doc Hub)</th><th>Status</th>{canManage && <th>Actions</th>}</tr></thead>
                            <tbody>
                                {data.meetings.map((m) => (
                                    <tr key={m.id}>
                                        <td><strong>{m.meeting_date}</strong></td>
                                        <td><span className="soft-badge">{m.meeting_type.toUpperCase()}</span></td>
                                        <td><strong>{m.title}</strong><small className="muted" style={{ display: "block" }}>{(m.resolutions ?? []).length} resolution(s) · {m.quorum_met ? "Quorum Met" : "No Quorum"}</small></td>
                                        <td>{m.managed_document_id ? <a href={`/documents/${m.managed_document_id}/download`} target="_blank" rel="noreferrer"><Link2 size={12} /> {m.linked_document_title}</a> : "—"}</td>
                                        <td>{m.status.replace("_", " ").toUpperCase()}</td>
                                        {canManage && (
                                            <td>
                                                <button type="button" className="secondary" style={{ padding: "3px 8px", color: "#b91c1c" }} onClick={() => runAction(() => apiJson(`/governance/meetings/${m.id}`, "DELETE"))}><Trash2 size={12} /></button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                                {data.meetings.length === 0 && <tr><td colSpan={6} className="muted" style={{ textAlign: "center" }}>No Board or AGM meetings logged yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {/* TAB 3: COBE ACT STATUTORY REGISTERS */}
            {tab === "registers" && (
                <>
                    {canManage && (
                        <form className="panel" onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const payload = { ...regForm, shareholding_count: Number(regForm.shareholding_count || 0), shareholding_percent: Number(regForm.shareholding_percent || 0), managed_document_id: regForm.managed_document_id ? Number(regForm.managed_document_id) : null };
                                const r = editRegId ? await apiJson(`/governance/registers/${editRegId}`, "PATCH", payload) : await apiJson("/governance/registers", "POST", payload);
                                setRegForm(blankReg);
                                setEditRegId(null);
                                return r;
                            });
                        }}>
                            <h3 style={{ marginTop: 0 }}>{editRegId ? "Edit COBE Register Entry" : "Add Director, Shareholder or Beneficial Owner (COBE Act)"}</h3>
                            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: 8, alignItems: "end" }}>
                                <label className="field">Register<select value={regForm.register_type} onChange={(e) => setRegForm({ ...regForm, register_type: e.target.value })}><option value="director">Director (CR6)</option><option value="shareholder">Shareholder (CR11)</option><option value="beneficial_owner">Beneficial Owner (UBO)</option><option value="company_officer">Company Secretary / Officer</option><option value="subsidiary">Group Subsidiary</option></select></label>
                                <label className="field">Full Name / Entity<input required value={regForm.full_name} onChange={(e) => setRegForm({ ...regForm, full_name: e.target.value })} /></label>
                                <label className="field">National ID / Reg #<input value={regForm.id_or_reg_number} onChange={(e) => setRegForm({ ...regForm, id_or_reg_number: e.target.value })} /></label>
                                <label className="field">Role / Share Class<input value={regForm.role_or_class} onChange={(e) => setRegForm({ ...regForm, role_or_class: e.target.value })} /></label>
                                <label className="field">Shares %<input type="number" step="0.01" value={regForm.shareholding_percent} onChange={(e) => setRegForm({ ...regForm, shareholding_percent: e.target.value })} /></label>
                                <label className="field">Appointed On<input type="date" value={regForm.appointed_on} onChange={(e) => setRegForm({ ...regForm, appointed_on: e.target.value })} /></label>
                                {docPicker(regForm.managed_document_id, (v) => setRegForm({ ...regForm, managed_document_id: v }))}
                                <button className="primary" type="submit" disabled={busy}>+ Save Entry</button>
                            </div>
                        </form>
                    )}
                    <div className="panel">
                        <table className="data-table">
                            <thead><tr><th>Register</th><th>Name</th><th>ID / Reg #</th><th>Role / Class</th><th style={{ textAlign: "right" }}>Ownership %</th><th>Filing (Doc Hub)</th>{canManage && <th>Actions</th>}</tr></thead>
                            <tbody>
                                {data.registers.map((r) => (
                                    <tr key={r.id}>
                                        <td><span className="soft-badge">{r.register_type.replace("_", " ").toUpperCase()}</span></td>
                                        <td><strong>{r.full_name}</strong></td>
                                        <td>{r.id_or_reg_number || "—"}</td>
                                        <td>{r.role_or_class || "—"}</td>
                                        <td style={{ textAlign: "right" }}>{Number(r.shareholding_percent) > 0 ? `${r.shareholding_percent}%` : "—"}</td>
                                        <td>{r.managed_document_id ? <a href={`/documents/${r.managed_document_id}/download`} target="_blank" rel="noreferrer"><Link2 size={12} /> {r.linked_document_title}</a> : "—"}</td>
                                        {canManage && <td><button type="button" className="secondary" style={{ padding: "3px 8px", color: "#b91c1c" }} onClick={() => runAction(() => apiJson(`/governance/registers/${r.id}`, "DELETE"))}><Trash2 size={12} /></button></td>}
                                    </tr>
                                ))}
                                {data.registers.length === 0 && <tr><td colSpan={7} className="muted" style={{ textAlign: "center" }}>No COBE Act statutory register entries yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {/* TAB 4: EXTERNAL COUNSEL SPEND & LITIGATION PROVISIONS */}
            {tab === "briefs" && (
                <>
                    {canManage && (
                        <form className="panel" onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const payload = { ...briefForm, fee_budget: Number(briefForm.fee_budget || 0), actual_billed: Number(briefForm.actual_billed || 0), contingent_liability_provision: Number(briefForm.contingent_liability_provision || 0), managed_document_id: briefForm.managed_document_id ? Number(briefForm.managed_document_id) : null };
                                const r = editBriefId ? await apiJson(`/governance/briefs/${editBriefId}`, "PATCH", payload) : await apiJson("/governance/briefs", "POST", payload);
                                setBriefForm(blankBrief);
                                setEditBriefId(null);
                                return r;
                            });
                        }}>
                            <h3 style={{ marginTop: 0 }}>{editBriefId ? "Edit External Counsel Brief" : "Instruct External Law Firm & Track Legal Spend"}</h3>
                            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(155px, 1fr))", gap: 8, alignItems: "end" }}>
                                <label className="field">External Law Firm<input required value={briefForm.law_firm_name} onChange={(e) => setBriefForm({ ...briefForm, law_firm_name: e.target.value })} /></label>
                                <label className="field">Matter Title<input required value={briefForm.matter_title} onChange={(e) => setBriefForm({ ...briefForm, matter_title: e.target.value })} /></label>
                                <label className="field">Fee Budget ({cur})<input type="number" step="0.01" value={briefForm.fee_budget} onChange={(e) => setBriefForm({ ...briefForm, fee_budget: e.target.value })} /></label>
                                <label className="field">Actual Billed ({cur})<input type="number" step="0.01" value={briefForm.actual_billed} onChange={(e) => setBriefForm({ ...briefForm, actual_billed: e.target.value })} /></label>
                                <label className="field">Contingent Liability Provision ({cur})<input type="number" step="0.01" value={briefForm.contingent_liability_provision} onChange={(e) => setBriefForm({ ...briefForm, contingent_liability_provision: e.target.value })} /></label>
                                {docPicker(briefForm.managed_document_id, (v) => setBriefForm({ ...briefForm, managed_document_id: v }))}
                                <button className="primary" type="submit" disabled={busy}>+ Save Brief</button>
                            </div>
                        </form>
                    )}
                    <div className="panel">
                        <table className="data-table">
                            <thead><tr><th>Ref</th><th>Law Firm &amp; Matter</th><th style={{ textAlign: "right" }}>Budget</th><th style={{ textAlign: "right" }}>Actual Spend</th><th style={{ textAlign: "right" }}>CFO Provision</th><th>Status</th>{canManage && <th>Actions</th>}</tr></thead>
                            <tbody>
                                {data.briefs.map((b) => (
                                    <tr key={b.id} style={b.over_budget ? { background: "#fef2f2" } : undefined}>
                                        <td><strong>{b.brief_number}</strong></td>
                                        <td><strong>{b.matter_title}</strong><small className="muted" style={{ display: "block" }}>{b.law_firm_name}</small></td>
                                        <td style={{ textAlign: "right" }}>{b.currency} {fmt(b.fee_budget)}</td>
                                        <td style={{ textAlign: "right", color: b.over_budget ? "#b91c1c" : undefined, fontWeight: 700 }}>{fmt(b.actual_billed)}{b.over_budget ? " (OVER)" : ""}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(b.contingent_liability_provision)}</td>
                                        <td><span className="soft-badge">{b.status.toUpperCase()}</span></td>
                                        {canManage && <td><button type="button" className="secondary" style={{ padding: "3px 8px", color: "#b91c1c" }} onClick={() => runAction(() => apiJson(`/governance/briefs/${b.id}`, "DELETE"))}><Trash2 size={12} /></button></td>}
                                    </tr>
                                ))}
                                {data.briefs.length === 0 && <tr><td colSpan={7} className="muted" style={{ textAlign: "center" }}>No external counsel briefs logged yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}
        </div>
    );
}
