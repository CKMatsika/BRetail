import React, { useState } from "react";
import { AlertTriangle, Briefcase, CalendarClock, CheckCircle2, Clock, Landmark, Pencil, Printer, Receipt, RefreshCw, Search, ShieldCheck, Trash2 } from "lucide-react";

export type LegalPracticeData = {
    currency: string;
    practice_areas: Record<string, string>;
    active_matter_id: number | null;
    matters: Array<{
        id: number;
        matter_number: string;
        title: string;
        practice_area: string;
        client_name: string;
        opposing_party: string | null;
        court_forum: string | null;
        lead_attorney: string | null;
        hourly_rate: string | number;
        currency: string;
        status: string;
        opened_on: string;
        trust_balance: number;
        unbilled_wip: number;
    }>;
    court_dates: Array<{
        id: number;
        matter_id: number;
        matter_number: string | null;
        matter_title: string | null;
        event_type: string;
        title: string;
        court_or_forum: string | null;
        event_date: string;
        event_time: string | null;
        assigned_to: string | null;
        status: string;
        days_remaining: number;
        urgency: string;
    }>;
    time_entries: Array<{ id: number; entry_type: string; entry_date: string; attorney_name: string; description: string; hours: string | number; rate: string | number; amount: string | number; billed: boolean; reference: string | null }>;
    trust_transactions: Array<{ id: number; transaction_type: string; transaction_date: string; reference: string | null; payee_or_payer: string; description: string; amount: string | number; running_balance: string | number }>;
    trust_reconciliation?: {
        live_accounting_enabled: boolean;
        sub_ledger_total: number;
        gl_trust_bank_1090: number;
        gl_trust_creditors_2090: number;
        is_reconciled: boolean;
    };
    summary: { active_matters: number; total_trust_held: number; total_unbilled_wip: number; urgent_court_dates: number };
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

export default function LegalPracticeHub({ initialData, canManage }: { initialData?: LegalPracticeData | null; canManage: boolean }) {
    const [data, setData] = useState<LegalPracticeData | null>(initialData ?? null);
    const [tab, setTab] = useState<"matters" | "diary" | "billing" | "trust">("matters");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const today = new Date().toISOString().slice(0, 10);

    const [conflictQuery, setConflictQuery] = useState("");
    const [conflictRes, setConflictRes] = useState<{ has_conflict: boolean; matches: any[] } | null>(null);

    const blankMatter = { title: "", practice_area: "litigation", client_name: "", opposing_party: "", court_forum: "High Court of Zimbabwe", hourly_rate: "150", status: "active" };
    const [editingMatterId, setEditingMatterId] = useState<number | null>(null);
    const [matterForm, setMatterForm] = useState(blankMatter);

    const blankDiary = { event_type: "court_hearing", title: "", court_or_forum: "", event_date: today, event_time: "09:00" };
    const [editingDiaryId, setEditingDiaryId] = useState<number | null>(null);
    const [diaryForm, setDiaryForm] = useState(blankDiary);

    const blankTime = { entry_type: "time", entry_date: today, description: "", hours: "1.5", rate: "", amount: "" };
    const [editingTimeId, setEditingTimeId] = useState<number | null>(null);
    const [timeForm, setTimeForm] = useState(blankTime);

    const [trustForm, setTrustForm] = useState({ transaction_type: "deposit", transaction_date: today, reference: "", payee_or_payer: "", description: "", amount: "" });

    const reload = async (matterId?: number | null) => {
        const mid = matterId ?? data?.active_matter_id;
        setBusy(true);
        setError(null);
        try {
            const fresh = await apiJson(`/legal/practice/data${mid ? `?matter_id=${mid}` : ""}`);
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
            await reload(res?.matter?.id);
        } catch (e: any) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <div className="panel"><button className="primary" onClick={() => reload()}>Load Legal Practice</button></div>;
    const mid = data.active_matter_id;
    const cur = data.currency;
    const activeMatter = data.matters.find((m) => m.id === mid) ?? null;
    const rec = data.trust_reconciliation;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
            <div className="panel" style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "center", gap: 12 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#145e4b" }}>
                        LAW FIRM PRACTICE MANAGEMENT · LSZ &amp; ZIMRA INTEGRATED ACCOUNTING
                    </div>
                    <h2 style={{ margin: "4px 0 2px" }}>Matters, Court Diary, Time Billing &amp; LSZ Trust Accounting</h2>
                    <p className="muted" style={{ margin: 0 }}>
                        Full double-entry General Ledger integration (Trust Bank 1090, Trust Creditors 2090, Legal Debtors 1150, Fee Income 4110 &amp; ZIMRA 15.5% Output VAT).
                    </p>
                </div>
                <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
                    {data.matters.length > 0 && (
                        <select value={mid ?? ""} onChange={(e) => reload(Number(e.target.value))}>
                            {data.matters.map((m) => <option key={m.id} value={m.id}>{m.matter_number} · {m.client_name}</option>)}
                        </select>
                    )}
                    {mid && (
                        <a href={`/legal/matters/${mid}/statement`} target="_blank" rel="noreferrer" className="secondary button-link" style={{ display: "inline-flex", alignItems: "center", gap: 5 }}>
                            <Printer size={14} /> Fee Note &amp; Trust Statement
                        </a>
                    )}
                    <button className="secondary" disabled={busy} onClick={() => reload()}><RefreshCw size={14} /> Refresh</button>
                </div>
            </div>

            {/* 5-Step Guided Legal Workflow Strip */}
            <div className="panel" style={{ background: "#f0fdf4", borderColor: "#86efac", padding: "10px 14px", fontSize: 12 }}>
                <strong style={{ color: "#145e4b" }}>Law Firm Workflow:</strong>{" "}
                <span style={{ cursor: "pointer", textDecoration: "underline" }} onClick={() => setTab("matters")}>1. Run Conflict Check &amp; Open Matter</span>{" → "}
                <span style={{ cursor: "pointer", textDecoration: "underline" }} onClick={() => setTab("trust")}>2. Deposit Client Trust Funds (LSZ GL 1090/2090)</span>{" → "}
                <span style={{ cursor: "pointer", textDecoration: "underline" }} onClick={() => setTab("diary")}>3. Diarise Court / Filing Dates</span>{" → "}
                <span style={{ cursor: "pointer", textDecoration: "underline" }} onClick={() => setTab("billing")}>4. Capture Time/Disbursements &amp; Bill Fee Note (+15.5% ZIMRA VAT to GL)</span>{" → "}
                <span style={{ cursor: "pointer", textDecoration: "underline" }} onClick={() => setTab("trust")}>5. Transfer Fees from Trust to Business Bank</span>
            </div>

            {notice && <div className="panel" style={{ background: "#ecfdf5", borderColor: "#6ee7b7", color: "#065f46" }}>{notice}</div>}
            {error && <div className="panel" style={{ background: "#fef2f2", borderColor: "#fca5a5", color: "#991b1b" }}>{error}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(190px, 1fr))", gap: 12 }}>
                <div className="panel"><small className="muted">ACTIVE MATTERS</small><div style={{ fontSize: 22, fontWeight: 700 }}>{data.summary.active_matters}</div></div>
                <div className="panel"><small className="muted">LSZ CLIENT TRUST FUNDS HELD</small><div style={{ fontSize: 22, fontWeight: 700, color: "#145e4b" }}>{cur} {fmt(data.summary.total_trust_held)}</div></div>
                <div className="panel"><small className="muted">UNBILLED WIP &amp; DISBURSEMENTS</small><div style={{ fontSize: 22, fontWeight: 700 }}>{cur} {fmt(data.summary.total_unbilled_wip)}</div></div>
                <div className="panel"><small className="muted">URGENT COURT / FILING DATES</small><div style={{ fontSize: 22, fontWeight: 700, color: data.summary.urgent_court_dates > 0 ? "#b91c1c" : "#145e4b" }}>{data.summary.urgent_court_dates}</div></div>
            </div>

            {/* Automated Conflict-of-Interest Bar */}
            <div className="panel" style={{ background: "#f8fafc" }}>
                <div style={{ display: "flex", flexWrap: "wrap", gap: 8, alignItems: "center" }}>
                    <strong style={{ fontSize: 13, display: "inline-flex", alignItems: "center", gap: 6 }}><ShieldCheck size={16} color="#145e4b" /> Step 1 · Conflict-of-Interest Check:</strong>
                    <input
                        style={{ flex: 1, minWidth: 220 }}
                        placeholder="Search prospective client or opposing party name before opening a matter..."
                        value={conflictQuery}
                        onChange={(e) => setConflictQuery(e.target.value)}
                    />
                    <button
                        type="button"
                        className="secondary"
                        disabled={busy || !conflictQuery.trim()}
                        onClick={async () => {
                            setBusy(true);
                            try {
                                const r = await apiJson(`/legal/conflict-check?q=${encodeURIComponent(conflictQuery.trim())}`);
                                setConflictRes(r);
                            } catch (e: any) { setError(e.message); } finally { setBusy(false); }
                        }}
                    >
                        <Search size={14} /> Run Conflict Check
                    </button>
                </div>
                {conflictRes && (
                    <div style={{ marginTop: 10, padding: 10, borderRadius: 8, background: conflictRes.has_conflict ? "#fef2f2" : "#ecfdf5", color: conflictRes.has_conflict ? "#991b1b" : "#065f46", fontSize: 13 }}>
                        {conflictRes.has_conflict ? (
                            <>
                                <strong><AlertTriangle size={14} /> {conflictRes.matches.length} Potential Conflict(s) Found:</strong>
                                <ul style={{ margin: "6px 0 0", paddingLeft: 18 }}>
                                    {conflictRes.matches.map((m, i) => <li key={i}><strong>{m.matter_number}</strong> ({m.matched_role}) — {m.title} [Client: {m.client_name}{m.opposing_party ? ` vs ${m.opposing_party}` : ""}]</li>)}
                                </ul>
                            </>
                        ) : (
                            <strong>No conflicts detected for "{conflictQuery}". Clear to open matter.</strong>
                        )}
                    </div>
                )}
            </div>

            <div style={{ display: "flex", flexWrap: "wrap", gap: 8 }}>
                {[
                    { k: "matters", label: `Matters (${data.matters.length})`, icon: Briefcase },
                    { k: "diary", label: `Court & Filing Diary (${data.court_dates.length})`, icon: CalendarClock },
                    { k: "billing", label: `Time, Billing & ZIMRA VAT (${data.time_entries.length})`, icon: Clock },
                    { k: "trust", label: `LSZ Trust Accounting (${data.trust_transactions.length})`, icon: Landmark },
                ].map((t) => {
                    const Icon = t.icon;
                    return <button key={t.k} type="button" className={tab === t.k ? "primary" : "secondary"} onClick={() => setTab(t.k as any)} style={{ display: "inline-flex", alignItems: "center", gap: 6 }}><Icon size={15} /> {t.label}</button>;
                })}
            </div>

            {/* TAB 1: MATTERS FULL CRUD */}
            {tab === "matters" && (
                <>
                    {canManage && (
                        <form className="panel" onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const payload = { ...matterForm, hourly_rate: Number(matterForm.hourly_rate || 150) };
                                const r = editingMatterId
                                    ? await apiJson(`/legal/matters/${editingMatterId}`, "PATCH", payload)
                                    : await apiJson("/legal/matters", "POST", payload);
                                setMatterForm(blankMatter);
                                setEditingMatterId(null);
                                return r;
                            });
                        }}>
                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 8 }}>
                                <h3 style={{ margin: 0 }}>{editingMatterId ? "Edit Legal Matter" : "Open New Legal Matter / Case"}</h3>
                                {editingMatterId && (
                                    <button type="button" className="secondary" onClick={() => { setEditingMatterId(null); setMatterForm(blankMatter); }}>Cancel Edit</button>
                                )}
                            </div>
                            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 8, alignItems: "end" }}>
                                <label className="field">Matter Title<input required value={matterForm.title} onChange={(e) => setMatterForm({ ...matterForm, title: e.target.value })} placeholder="e.g. Stand 402 Conveyancing Transfer" /></label>
                                <label className="field">Practice Area
                                    <select value={matterForm.practice_area} onChange={(e) => setMatterForm({ ...matterForm, practice_area: e.target.value })}>
                                        {Object.entries(data.practice_areas).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                                    </select>
                                </label>
                                <label className="field">Client Name<input required value={matterForm.client_name} onChange={(e) => setMatterForm({ ...matterForm, client_name: e.target.value })} /></label>
                                <label className="field">Opposing Party<input value={matterForm.opposing_party} onChange={(e) => setMatterForm({ ...matterForm, opposing_party: e.target.value })} /></label>
                                <label className="field">Court / Forum<input value={matterForm.court_forum} onChange={(e) => setMatterForm({ ...matterForm, court_forum: e.target.value })} /></label>
                                <label className="field">Hourly Rate ({cur})<input type="number" step="0.01" value={matterForm.hourly_rate} onChange={(e) => setMatterForm({ ...matterForm, hourly_rate: e.target.value })} /></label>
                                {editingMatterId && (
                                    <label className="field">Status
                                        <select value={matterForm.status} onChange={(e) => setMatterForm({ ...matterForm, status: e.target.value })}>
                                            <option value="open">Open</option><option value="active">Active</option><option value="stayed">Stayed</option><option value="closed">Closed</option>
                                        </select>
                                    </label>
                                )}
                                <button className="primary" type="submit" disabled={busy}>{editingMatterId ? "Save Changes" : "+ Open Matter"}</button>
                            </div>
                        </form>
                    )}
                    <div className="panel" style={{ overflowX: "auto" }}>
                        <table className="data-table">
                            <thead><tr><th>Matter #</th><th>Title &amp; Forum</th><th>Practice Area</th><th>Client / Opposing</th><th style={{ textAlign: "right" }}>Unbilled WIP</th><th style={{ textAlign: "right" }}>Trust Balance</th><th>Status</th>{canManage && <th>Actions</th>}</tr></thead>
                            <tbody>
                                {data.matters.map((m) => (
                                    <tr key={m.id} style={{ background: m.id === mid ? "#f0fdf4" : undefined }}>
                                        <td onClick={() => reload(m.id)} style={{ cursor: "pointer" }}><strong>{m.matter_number}</strong></td>
                                        <td onClick={() => reload(m.id)} style={{ cursor: "pointer" }}><strong>{m.title}</strong>{m.court_forum ? <small className="muted" style={{ display: "block" }}>{m.court_forum}</small> : null}</td>
                                        <td>{data.practice_areas[m.practice_area] ?? m.practice_area}</td>
                                        <td>{m.client_name}{m.opposing_party ? <small className="muted" style={{ display: "block" }}>vs {m.opposing_party}</small> : null}</td>
                                        <td style={{ textAlign: "right" }}>{m.currency} {fmt(m.unbilled_wip)}</td>
                                        <td style={{ textAlign: "right", color: "#145e4b", fontWeight: 700 }}>{m.currency} {fmt(m.trust_balance)}</td>
                                        <td><span className="soft-badge">{m.status.toUpperCase()}</span></td>
                                        {canManage && (
                                            <td style={{ whiteSpace: "nowrap" }}>
                                                <button type="button" className="secondary" style={{ padding: "3px 8px", marginRight: 4 }} onClick={() => {
                                                    setEditingMatterId(m.id);
                                                    setMatterForm({
                                                        title: m.title,
                                                        practice_area: m.practice_area,
                                                        client_name: m.client_name,
                                                        opposing_party: m.opposing_party ?? "",
                                                        court_forum: m.court_forum ?? "",
                                                        hourly_rate: String(m.hourly_rate),
                                                        status: m.status,
                                                    });
                                                }}><Pencil size={12} /> Edit</button>
                                                <button type="button" className="secondary" style={{ padding: "3px 8px", color: "#b91c1c" }} onClick={() => {
                                                    if (confirm(`Delete matter ${m.matter_number}?`)) runAction(() => apiJson(`/legal/matters/${m.id}`, "DELETE"));
                                                }}><Trash2 size={12} /></button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                                {data.matters.length === 0 && <tr><td colSpan={8} className="muted" style={{ textAlign: "center" }}>No legal matters opened yet. Use the form above to open your first case.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {/* TAB 2: COURT DIARY FULL CRUD */}
            {tab === "diary" && (
                <>
                    {canManage && mid && (
                        <form className="panel" onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const r = editingDiaryId
                                    ? await apiJson(`/legal/court-dates/${editingDiaryId}`, "PATCH", diaryForm)
                                    : await apiJson("/legal/court-dates", "POST", { ...diaryForm, matter_id: mid });
                                setDiaryForm(blankDiary);
                                setEditingDiaryId(null);
                                return r;
                            });
                        }}>
                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 8 }}>
                                <h3 style={{ margin: 0 }}>{editingDiaryId ? "Edit Court / Filing Date" : `Add Court / Filing Date (${activeMatter?.matter_number})`}</h3>
                                {editingDiaryId && <button type="button" className="secondary" onClick={() => { setEditingDiaryId(null); setDiaryForm(blankDiary); }}>Cancel Edit</button>}
                            </div>
                            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 8, alignItems: "end" }}>
                                <label className="field">Event Type
                                    <select value={diaryForm.event_type} onChange={(e) => setDiaryForm({ ...diaryForm, event_type: e.target.value })}>
                                        <option value="court_hearing">Court Hearing</option>
                                        <option value="filing_deadline">Filing Deadline</option>
                                        <option value="prescription_date">Prescription Warning</option>
                                        <option value="deeds_lodgement">Deeds Office Lodgement</option>
                                        <option value="arbitration">Arbitration / Mediation</option>
                                    </select>
                                </label>
                                <label className="field">Description<input required value={diaryForm.title} onChange={(e) => setDiaryForm({ ...diaryForm, title: e.target.value })} placeholder="e.g. Filing of Heads of Argument" /></label>
                                <label className="field">Court / Office<input value={diaryForm.court_or_forum} onChange={(e) => setDiaryForm({ ...diaryForm, court_or_forum: e.target.value })} placeholder="High Court Harare" /></label>
                                <label className="field">Date<input type="date" required value={diaryForm.event_date} onChange={(e) => setDiaryForm({ ...diaryForm, event_date: e.target.value })} /></label>
                                <label className="field">Time<input value={diaryForm.event_time} onChange={(e) => setDiaryForm({ ...diaryForm, event_time: e.target.value })} placeholder="09:00" /></label>
                                <button className="primary" type="submit" disabled={busy}>{editingDiaryId ? "Save Date" : "+ Add to Diary"}</button>
                            </div>
                        </form>
                    )}
                    <div className="panel">
                        <table className="data-table">
                            <thead><tr><th>Date</th><th>Matter</th><th>Event</th><th>Court / Office</th><th>Urgency</th><th>Status</th>{canManage && <th>Actions</th>}</tr></thead>
                            <tbody>
                                {data.court_dates.map((d) => (
                                    <tr key={d.id}>
                                        <td><strong>{d.event_date}</strong> {d.event_time || ""}</td>
                                        <td>{d.matter_number}</td>
                                        <td><strong>{d.title}</strong> <small className="muted">({d.event_type.replaceAll("_", " ")})</small></td>
                                        <td>{d.court_or_forum || "—"}</td>
                                        <td>
                                            <span style={{ background: d.urgency === "overdue" ? "#fee2e2" : d.urgency === "due_soon" ? "#fef3c7" : "#e0f2fe", color: d.urgency === "overdue" ? "#b91c1c" : d.urgency === "due_soon" ? "#b45309" : "#0369a1", padding: "2px 8px", borderRadius: 999, fontSize: 11, fontWeight: 700 }}>
                                                {d.urgency.toUpperCase()}
                                            </span>
                                        </td>
                                        <td>
                                            {canManage ? (
                                                <select value={d.status} onChange={(e) => runAction(() => apiJson(`/legal/court-dates/${d.id}`, "PATCH", { status: e.target.value }))}>
                                                    <option value="scheduled">Scheduled</option><option value="completed">Completed</option><option value="adjourned">Adjourned</option><option value="missed">Missed</option>
                                                </select>
                                            ) : d.status}
                                        </td>
                                        {canManage && (
                                            <td style={{ whiteSpace: "nowrap" }}>
                                                <button type="button" className="secondary" style={{ padding: "3px 8px", marginRight: 4 }} onClick={() => {
                                                    setEditingDiaryId(d.id);
                                                    setDiaryForm({ event_type: d.event_type, title: d.title, court_or_forum: d.court_or_forum ?? "", event_date: d.event_date, event_time: d.event_time ?? "" });
                                                }}><Pencil size={12} /></button>
                                                <button type="button" className="secondary" style={{ padding: "3px 8px", color: "#b91c1c" }} onClick={() => runAction(() => apiJson(`/legal/court-dates/${d.id}`, "DELETE"))}><Trash2 size={12} /></button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                                {data.court_dates.length === 0 && <tr><td colSpan={7} className="muted" style={{ textAlign: "center" }}>No court or filing dates scheduled.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {/* TAB 3: TIME, DISBURSEMENTS & ZIMRA VAT BILLING */}
            {tab === "billing" && (
                <>
                    {canManage && mid && (
                        <form className="panel" onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const payload = {
                                    ...timeForm,
                                    matter_id: mid,
                                    hours: Number(timeForm.hours || 0),
                                    rate: timeForm.rate ? Number(timeForm.rate) : undefined,
                                    amount: timeForm.amount ? Number(timeForm.amount) : undefined,
                                };
                                const r = editingTimeId
                                    ? await apiJson(`/legal/time-entries/${editingTimeId}`, "PATCH", payload)
                                    : await apiJson("/legal/time-entries", "POST", payload);
                                setTimeForm(blankTime);
                                setEditingTimeId(null);
                                return r;
                            });
                        }}>
                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8, marginBottom: 8 }}>
                                <h3 style={{ margin: 0 }}>{editingTimeId ? "Edit Time / Disbursement" : `Capture Billable Time or Disbursement (${activeMatter?.matter_number})`}</h3>
                                <div style={{ display: "flex", gap: 8 }}>
                                    {editingTimeId && <button type="button" className="secondary" onClick={() => { setEditingTimeId(null); setTimeForm(blankTime); }}>Cancel Edit</button>}
                                    {(activeMatter?.unbilled_wip ?? 0) > 0 && (
                                        <button
                                            type="button"
                                            className="primary"
                                            disabled={busy}
                                            onClick={() => runAction(() => apiJson(`/legal/matters/${mid}/bill-wip`, "POST", { vat_rate: 15.5 }))}
                                            style={{ display: "inline-flex", alignItems: "center", gap: 6 }}
                                        >
                                            <Receipt size={14} /> Bill Unbilled WIP ({cur} {fmt(activeMatter?.unbilled_wip)}) → Post to GL (+15.5% VAT)
                                        </button>
                                    )}
                                </div>
                            </div>
                            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: 8, alignItems: "end" }}>
                                <label className="field">Entry Type<select value={timeForm.entry_type} onChange={(e) => setTimeForm({ ...timeForm, entry_type: e.target.value })}><option value="time">Billable Time (15.5% VAT)</option><option value="disbursement">Disbursement (0% VAT Recovery)</option><option value="fixed_tariff">LSZ Fixed Tariff Fee (15.5% VAT)</option></select></label>
                                <label className="field">Date<input type="date" required value={timeForm.entry_date} onChange={(e) => setTimeForm({ ...timeForm, entry_date: e.target.value })} /></label>
                                <label className="field">Description<input required value={timeForm.description} onChange={(e) => setTimeForm({ ...timeForm, description: e.target.value })} placeholder="e.g. Drafting summons & attendance" /></label>
                                {timeForm.entry_type === "time" ? (
                                    <label className="field">Hours<input type="number" step="0.25" required value={timeForm.hours} onChange={(e) => setTimeForm({ ...timeForm, hours: e.target.value })} /></label>
                                ) : (
                                    <label className="field">Amount ({cur})<input type="number" step="0.01" required value={timeForm.amount} onChange={(e) => setTimeForm({ ...timeForm, amount: e.target.value })} /></label>
                                )}
                                <button className="primary" type="submit" disabled={busy}>{editingTimeId ? "Save Entry" : "+ Log Entry"}</button>
                            </div>
                        </form>
                    )}
                    <div className="panel">
                        <h3 style={{ marginTop: 0 }}>Time &amp; Disbursements — {activeMatter?.matter_number ?? "Select a Matter"}</h3>
                        <table className="data-table">
                            <thead><tr><th>Date</th><th>Type</th><th>Description</th><th style={{ textAlign: "right" }}>Hours</th><th style={{ textAlign: "right" }}>Amount ({cur})</th><th>Status</th>{canManage && <th>Actions</th>}</tr></thead>
                            <tbody>
                                {data.time_entries.map((e) => (
                                    <tr key={e.id}>
                                        <td>{e.entry_date}</td>
                                        <td>{e.entry_type.toUpperCase()}</td>
                                        <td>{e.description}{e.reference ? <small className="muted" style={{ display: "block" }}>Fee Note: {e.reference}</small> : null}</td>
                                        <td style={{ textAlign: "right" }}>{e.entry_type === "time" ? fmt(e.hours) : "—"}</td>
                                        <td style={{ textAlign: "right" }}><strong>{fmt(e.amount)}</strong></td>
                                        <td><span className="soft-badge">{e.billed ? "BILLED TO GL" : "UNBILLED WIP"}</span></td>
                                        {canManage && (
                                            <td style={{ whiteSpace: "nowrap" }}>
                                                {!e.billed ? (
                                                    <>
                                                        <button type="button" className="secondary" style={{ padding: "3px 8px", marginRight: 4 }} onClick={() => {
                                                            setEditingTimeId(e.id);
                                                            setTimeForm({ entry_type: e.entry_type, entry_date: e.entry_date, description: e.description, hours: String(e.hours), rate: String(e.rate), amount: String(e.amount) });
                                                        }}><Pencil size={12} /></button>
                                                        <button type="button" className="secondary" style={{ padding: "3px 8px", color: "#b91c1c" }} onClick={() => runAction(() => apiJson(`/legal/time-entries/${e.id}`, "DELETE"))}><Trash2 size={12} /></button>
                                                    </>
                                                ) : <small className="muted">Locked</small>}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                                {data.time_entries.length === 0 && <tr><td colSpan={7} className="muted" style={{ textAlign: "center" }}>No time or disbursement entries for this matter yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {/* TAB 4: LSZ TRUST ACCOUNTING + LIVE GL RECONCILIATION */}
            {tab === "trust" && (
                <>
                    {rec && (
                        <div className="panel" style={{ background: rec.is_reconciled ? "#ecfdf5" : "#fef2f2", borderColor: rec.is_reconciled ? "#6ee7b7" : "#fca5a5", color: rec.is_reconciled ? "#065f46" : "#991b1b" }}>
                            <div style={{ display: "flex", justifyContent: "space-between", flexWrap: "wrap", gap: 8, alignItems: "center" }}>
                                <strong style={{ display: "inline-flex", alignItems: "center", gap: 6 }}>
                                    <CheckCircle2 size={16} /> LSZ Section 13 Trust Reconciliation: {rec.is_reconciled ? "BALANCED ✓" : "VARIANCE DETECTED"}
                                </strong>
                                <span style={{ fontSize: 12 }}>
                                    Matter Trust Sub-Ledger: <strong>{cur} {fmt(rec.sub_ledger_total)}</strong>
                                    {rec.live_accounting_enabled
                                        ? ` · GL 1090 Trust Bank: ${cur} ${fmt(rec.gl_trust_bank_1090)} · GL 2090 Trust Creditors: ${cur} ${fmt(rec.gl_trust_creditors_2090)}`
                                        : " · Activate Live Accounting to auto-post GL 1090/2090 journals"}
                                </span>
                            </div>
                        </div>
                    )}

                    {canManage && mid && (
                        <form className="panel" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(155px, 1fr))", gap: 8, alignItems: "end" }} onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const r = await apiJson("/legal/trust-transactions", "POST", { ...trustForm, matter_id: mid, amount: Number(trustForm.amount) });
                                setTrustForm({ ...trustForm, reference: "", payee_or_payer: "", description: "", amount: "" });
                                return r;
                            });
                        }}>
                            <label className="field">Transaction Type
                                <select value={trustForm.transaction_type} onChange={(e) => setTrustForm({ ...trustForm, transaction_type: e.target.value })}>
                                    <option value="deposit">Client Trust Deposit (+ Dr 1090 / Cr 2090)</option>
                                    <option value="disbursement">Trust Disbursement (- Dr 2090 / Cr 1090)</option>
                                    <option value="fee_transfer">LSZ Trust-to-Business Fee Transfer (4-line GL)</option>
                                    <option value="refund">Client Trust Refund (- Dr 2090 / Cr 1090)</option>
                                </select>
                            </label>
                            <label className="field">Date<input type="date" required value={trustForm.transaction_date} onChange={(e) => setTrustForm({ ...trustForm, transaction_date: e.target.value })} /></label>
                            <label className="field">Payee / Payer<input required value={trustForm.payee_or_payer} onChange={(e) => setTrustForm({ ...trustForm, payee_or_payer: e.target.value })} placeholder="Client / Deeds Office" /></label>
                            <label className="field">Description<input required value={trustForm.description} onChange={(e) => setTrustForm({ ...trustForm, description: e.target.value })} placeholder="e.g. Conveyancing escrow / Fee transfer" /></label>
                            <label className="field">Amount ({cur})<input type="number" step="0.01" required value={trustForm.amount} onChange={(e) => setTrustForm({ ...trustForm, amount: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}>Post LSZ Trust Entry</button>
                        </form>
                    )}
                    <div className="panel">
                        <h3 style={{ marginTop: 0 }}>LSZ Client Trust Ledger — {activeMatter?.matter_number ?? ""} (Balance: {cur} {fmt(activeMatter?.trust_balance ?? 0)})</h3>
                        <table className="data-table">
                            <thead><tr><th>Date</th><th>Type</th><th>Journal / Ref</th><th>Payee / Payer</th><th>Description</th><th style={{ textAlign: "right" }}>Amount</th><th style={{ textAlign: "right" }}>Running Balance</th></tr></thead>
                            <tbody>
                                {data.trust_transactions.map((t) => (
                                    <tr key={t.id}>
                                        <td>{t.transaction_date}</td>
                                        <td><span className="soft-badge">{t.transaction_type.toUpperCase()}</span></td>
                                        <td><small className="muted">{t.reference || "—"}</small></td>
                                        <td>{t.payee_or_payer}</td>
                                        <td>{t.description}</td>
                                        <td style={{ textAlign: "right", color: t.transaction_type === "deposit" ? "#15803d" : "#b91c1c", fontWeight: 700 }}>{t.transaction_type === "deposit" ? "+" : "-"}{fmt(t.amount)}</td>
                                        <td style={{ textAlign: "right" }}><strong>{cur} {fmt(t.running_balance)}</strong></td>
                                    </tr>
                                ))}
                                {data.trust_transactions.length === 0 && <tr><td colSpan={7} className="muted" style={{ textAlign: "center" }}>No client trust transactions recorded yet. Zero-overdraft LSZ guard is active.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}
        </div>
    );
}
