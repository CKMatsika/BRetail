import React, { useState } from "react";
import axios from "axios";
import { router } from "@inertiajs/react";
import {
    Plus,
    Trash2,
    FileText,
    LayoutGrid,
    List,
    Phone,
    Mail,
    MessageSquare,
    Sparkles,
    ArrowRight,
    TrendingUp,
    Target,
    Award,
    Briefcase,
    X,
} from "lucide-react";

type CrmLead = {
    id: number;
    company_name: string;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    source: string;
    stage: string;
    expected_value: string;
    currency: string;
    probability?: number;
    weighted_value?: number;
    next_follow_up: string | null;
    customer_id: number | null;
    notes: string | null;
    sales_metrics?: {
        quotes_count: number;
        invoices_count: number;
        invoiced_total: number;
        outstanding_total: number;
    } | null;
    activities: { id: number; type: string; subject: string; notes?: string; created_at: string }[];
};

export interface CrmData {
    leads: CrmLead[];
    stats: {
        open_deals: number;
        pipeline_value: number;
        weighted_pipeline?: number;
        won_deals: number;
        won_value: number;
    };
    currency: string;
}

const fmt = (v: number | string) =>
    Number(v || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const STAGES = [
    { key: "new", label: "New Lead", prob: "10%", accent: "#64748b" },
    { key: "contacted", label: "Contacted", prob: "20%", accent: "#0284c7" },
    { key: "qualified", label: "Qualified", prob: "40%", accent: "#7c3aed" },
    { key: "proposal", label: "Proposal / Quote", prob: "65%", accent: "#d97706" },
    { key: "won", label: "Closed Won", prob: "100%", accent: "#0d5c46" },
    { key: "lost", label: "Closed Lost", prob: "0%", accent: "#b91c1c" },
] as const;

export default function CrmHub({ initialData, canManage }: { initialData?: CrmData; canManage: boolean }) {
    const [data, setData] = useState<CrmData>(
        initialData ?? {
            leads: [],
            stats: { open_deals: 0, pipeline_value: 0, weighted_pipeline: 0, won_deals: 0, won_value: 0 },
            currency: "USD",
        }
    );
    const [viewMode, setViewMode] = useState<"kanban" | "list">("kanban");
    const [stageFilter, setStageFilter] = useState("all");
    const [search, setSearch] = useState("");
    const [showCreate, setShowCreate] = useState(false);
    const [activeLead, setActiveLead] = useState<CrmLead | null>(null);
    const [actForm, setActForm] = useState({ type: "call", subject: "", notes: "" });
    const [aiDraft, setAiDraft] = useState<any>(null);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState("");
    const [form, setForm] = useState({
        company_name: "",
        contact_name: "",
        email: "",
        phone: "",
        source: "inbound",
        expected_value: "",
        next_follow_up: "",
        notes: "",
    });

    const syncActive = (nextData: CrmData) => {
        setData(nextData);
        if (activeLead) {
            const updated = nextData.leads.find((x) => x.id === activeLead.id) || null;
            setActiveLead(updated);
        }
    };

    const createLead = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        try {
            const res = await axios.post("/crm/leads", form);
            syncActive(res.data.data);
            setShowCreate(false);
            setForm({ company_name: "", contact_name: "", email: "", phone: "", source: "inbound", expected_value: "", next_follow_up: "", notes: "" });
            setNotice(res.data.message);
        } finally {
            setBusy(false);
        }
    };

    const moveStage = async (id: number, stage: string) => {
        const res = await axios.patch(`/crm/leads/${id}`, { stage });
        syncActive(res.data.data);
    };

    const convertAndQuote = async (lead: CrmLead) => {
        setBusy(true);
        try {
            const res = await axios.post(`/crm/leads/${lead.id}/convert-customer`, { for_quote: true });
            syncActive(res.data.data);
            if (res.data?.quote_url) {
                router.visit(res.data.quote_url);
            } else {
                setNotice(res.data.message);
            }
        } catch (err: any) {
            setNotice(err.response?.data?.message || "Could not convert lead.");
        } finally {
            setBusy(false);
        }
    };

    const logActivity = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeLead || !actForm.subject.trim()) return;
        setBusy(true);
        try {
            const res = await axios.post(`/crm/leads/${activeLead.id}/activities`, actForm);
            syncActive(res.data.data);
            setActForm({ type: "call", subject: "", notes: "" });
            setNotice("Activity logged on deal timeline.");
        } finally {
            setBusy(false);
        }
    };

    const generateAiFollowUp = async (leadId: number) => {
        setBusy(true);
        setAiDraft(null);
        try {
            const res = await axios.post(`/crm/leads/${leadId}/ai-followup`);
            setAiDraft(res.data);
        } finally {
            setBusy(false);
        }
    };

    const remove = async (id: number) => {
        const res = await axios.delete(`/crm/leads/${id}`);
        if (activeLead?.id === id) setActiveLead(null);
        syncActive(res.data.data);
    };

    const filtered = data.leads.filter((l) => {
        const matchStage = stageFilter === "all" || l.stage === stageFilter;
        const q = search.trim().toLowerCase();
        const matchSearch =
            !q ||
            l.company_name.toLowerCase().includes(q) ||
            (l.contact_name || "").toLowerCase().includes(q) ||
            (l.email || "").toLowerCase().includes(q);
        return matchStage && matchSearch;
    });

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            {/* Header Bar */}
            <section className="panel" style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 12, borderLeft: "4px solid #0d5c46" }}>
                <div>
                    <strong style={{ fontSize: 17 }}>CRM &amp; Sales Pipeline (Synced Live with Customers &amp; Sales)</strong>
                    <div className="muted" style={{ fontSize: 12.5 }}>
                        Kanban deal stages, weighted forecast, activity timeline, AI follow-up coach &amp; 1-click <strong>Convert &amp; Quote</strong> directly into Customers &amp; Sales.
                    </div>
                </div>
                <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
                    <input
                        type="search"
                        placeholder="Search deals or contacts…"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        style={{ padding: "7px 10px", borderRadius: 8, border: "1px solid #cbd5e1", fontSize: 13 }}
                    />
                    <div style={{ display: "inline-flex", border: "1px solid #cbd5e1", borderRadius: 8, overflow: "hidden" }}>
                        <button type="button" onClick={() => setViewMode("kanban")} style={{ padding: "6px 10px", border: 0, background: viewMode === "kanban" ? "#0d5c46" : "#fff", color: viewMode === "kanban" ? "#fff" : "#334155", cursor: "pointer", display: "inline-flex", alignItems: "center", gap: 4, fontSize: 12.5 }}>
                            <LayoutGrid size={14} /> Board
                        </button>
                        <button type="button" onClick={() => setViewMode("list")} style={{ padding: "6px 10px", border: 0, background: viewMode === "list" ? "#0d5c46" : "#fff", color: viewMode === "list" ? "#fff" : "#334155", cursor: "pointer", display: "inline-flex", alignItems: "center", gap: 4, fontSize: 12.5 }}>
                            <List size={14} /> List
                        </button>
                    </div>
                    {canManage && (
                        <button type="button" className="primary" onClick={() => setShowCreate(!showCreate)}>
                            <Plus size={15} /> Add Deal / Lead
                        </button>
                    )}
                </div>
            </section>

            {notice && <div className="notice success">{notice}</div>}

            {/* 4 Side-by-Side KPI Cards */}
            <div className="stat-grid">
                <section className="stat-card"><div><span>Open Deals</span><Briefcase size={18} /></div><strong>{data.stats.open_deals}</strong><small>Active pipeline opportunities</small></section>
                <section className="stat-card"><div><span>Total Pipeline</span><Target size={18} /></div><strong>{data.currency} {fmt(data.stats.pipeline_value)}</strong><small>Unweighted open deals</small></section>
                <section className="stat-card"><div><span>Weighted Forecast</span><TrendingUp size={18} /></div><strong style={{ color: "#0284c7" }}>{data.currency} {fmt(data.stats.weighted_pipeline ?? 0)}</strong><small>Stage-probability adjusted</small></section>
                <section className="stat-card"><div><span>Closed Won</span><Award size={18} /></div><strong style={{ color: "#065f46" }}>{data.currency} {fmt(data.stats.won_value)}</strong><small>{data.stats.won_deals} won deal(s)</small></section>
            </div>

            {showCreate && (
                <section className="panel">
                    <h3 style={{ marginTop: 0 }}>Create New Deal / Lead</h3>
                    <form onSubmit={createLead} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(175px, 1fr))", gap: "0.75rem", alignItems: "end" }}>
                        <label className="field">Company / Prospect Name *<input required value={form.company_name} onChange={(e) => setForm({ ...form, company_name: e.target.value })} placeholder="e.g. Econet Wireless" /></label>
                        <label className="field">Contact Person<input value={form.contact_name} onChange={(e) => setForm({ ...form, contact_name: e.target.value })} /></label>
                        <label className="field">Email<input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></label>
                        <label className="field">Phone / WhatsApp<input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} placeholder="+26377..." /></label>
                        <label className="field">Lead Source<select value={form.source} onChange={(e) => setForm({ ...form, source: e.target.value })}><option value="inbound">Website / Inbound</option><option value="whatsapp">WhatsApp</option><option value="linkedin">LinkedIn</option><option value="referral">Referral</option><option value="cold_outreach">Outbound / Cold</option></select></label>
                        <label className="field">Deal Value ({data.currency})<input type="number" step="0.01" value={form.expected_value} onChange={(e) => setForm({ ...form, expected_value: e.target.value })} placeholder="5000" /></label>
                        <label className="field">Next Follow-Up<input type="date" value={form.next_follow_up} onChange={(e) => setForm({ ...form, next_follow_up: e.target.value })} /></label>
                        <button className="primary" type="submit" disabled={busy}>Save Deal</button>
                    </form>
                </section>
            )}

            {/* KANBAN BOARD VIEW */}
            {viewMode === "kanban" && (
                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(225px, 1fr))", gap: "0.75rem", alignItems: "start" }}>
                    {STAGES.map((st) => {
                        const colLeads = filtered.filter((l) => l.stage === st.key);
                        const colSum = colLeads.reduce((s, l) => s + Number(l.expected_value || 0), 0);
                        return (
                            <div key={st.key} style={{ background: "#f8faf9", border: "1px solid #e2eae6", borderRadius: 10, padding: "0.7rem", minHeight: 260 }}>
                                <div style={{ borderTop: `3px solid ${st.accent}`, paddingTop: 6, marginBottom: 10 }}>
                                    <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center" }}>
                                        <strong style={{ fontSize: 13 }}>{st.label}</strong>
                                        <span style={{ fontSize: 10.5, fontWeight: 700, padding: "2px 6px", borderRadius: 999, background: "#fff", border: "1px solid #dce5e0" }}>{colLeads.length} · {st.prob}</span>
                                    </div>
                                    <div style={{ fontSize: 12, color: "#475569", fontWeight: 600, marginTop: 2 }}>{data.currency} {fmt(colSum)}</div>
                                </div>

                                <div style={{ display: "flex", flexDirection: "column", gap: 8 }}>
                                    {colLeads.map((l) => (
                                        <div key={l.id} style={{ background: "#fff", border: activeLead?.id === l.id ? "1.5px solid #0d5c46" : "1px solid #dce5e0", borderRadius: 8, padding: "0.7rem", boxShadow: "0 1px 2px rgba(0,0,0,0.03)" }}>
                                            <div style={{ display: "flex", justifyContent: "space-between", gap: 6, alignItems: "flex-start" }}>
                                                <button type="button" onClick={() => { setActiveLead(l); setAiDraft(null); }} style={{ border: 0, background: "transparent", padding: 0, textAlign: "left", cursor: "pointer" }}>
                                                    <strong style={{ fontSize: 13.5, color: "#0f172a" }}>{l.company_name}</strong>
                                                    {l.contact_name && <div style={{ fontSize: 11.5, color: "#64748b" }}>{l.contact_name}</div>}
                                                </button>
                                                <span style={{ fontSize: 10, textTransform: "uppercase", color: "#64748b" }}>{l.source}</span>
                                            </div>
                                            <div style={{ fontSize: 14, fontWeight: 700, color: "#0d5c46", margin: "6px 0" }}>
                                                {l.currency} {fmt(l.expected_value)}
                                            </div>

                                            {l.sales_metrics && (
                                                <div style={{ fontSize: 11, background: "#f0fdf4", border: "1px solid #bbf7d0", borderRadius: 6, padding: "4px 6px", marginBottom: 6, color: "#065f46" }}>
                                                    Quotes: <strong>{l.sales_metrics.quotes_count}</strong> · Invoiced: <strong>${fmt(l.sales_metrics.invoiced_total)}</strong>
                                                    {l.sales_metrics.outstanding_total > 0 && <div>Due: <strong style={{ color: "#b91c1c" }}>${fmt(l.sales_metrics.outstanding_total)}</strong></div>}
                                                </div>
                                            )}

                                            <div style={{ display: "flex", gap: 4, flexWrap: "wrap", marginTop: 6 }}>
                                                {canManage && (
                                                    <button
                                                        type="button"
                                                        className="primary"
                                                        style={{ fontSize: 11, padding: "4px 7px", flex: 1 }}
                                                        onClick={() => convertAndQuote(l)}
                                                        disabled={busy}
                                                    >
                                                        <FileText size={11} /> {l.customer_id ? "New Quote" : "Convert & Quote"}
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    className="secondary"
                                                    style={{ fontSize: 11, padding: "4px 7px" }}
                                                    onClick={() => { setActiveLead(l); setAiDraft(null); }}
                                                >
                                                    Timeline ({l.activities?.length ?? 0})
                                                </button>
                                            </div>
                                            {canManage && (
                                                <select
                                                    value={l.stage}
                                                    onChange={(e) => moveStage(l.id, e.target.value)}
                                                    style={{ width: "100%", marginTop: 6, padding: "4px 6px", fontSize: 11, borderRadius: 6, border: "1px solid #cbd5e1", background: "#f8fafc" }}
                                                >
                                                    {STAGES.map((s) => <option key={s.key} value={s.key}>Move → {s.label}</option>)}
                                                </select>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}

            {/* LIST VIEW */}
            {viewMode === "list" && (
                <section className="panel">
                    <div style={{ display: "flex", gap: 6, flexWrap: "wrap", marginBottom: "0.75rem" }}>
                        <button type="button" className={stageFilter === "all" ? "primary" : "secondary"} style={{ fontSize: 12, padding: "5px 10px" }} onClick={() => setStageFilter("all")}>All ({data.leads.length})</button>
                        {STAGES.map((s) => (
                            <button key={s.key} type="button" className={stageFilter === s.key ? "primary" : "secondary"} style={{ fontSize: 12, padding: "5px 10px" }} onClick={() => setStageFilter(s.key)}>{s.label}</button>
                        ))}
                    </div>
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Company / Contact</th><th>Stage</th><th>Value / Weighted</th><th>Live Sales Sync</th><th>Actions</th></tr></thead>
                            <tbody>
                                {filtered.map((l) => (
                                    <tr key={l.id}>
                                        <td><strong>{l.company_name}</strong><small style={{ display: "block" }}>{l.contact_name || "—"} · {l.phone || l.email || ""}</small></td>
                                        <td><span className="soft-badge">{l.stage.toUpperCase()} ({l.probability ?? 0}%)</span></td>
                                        <td><strong>{l.currency} {fmt(l.expected_value)}</strong><small style={{ display: "block" }}>Weighted: {fmt(l.weighted_value ?? 0)}</small></td>
                                        <td>
                                            {l.customer_id ? (
                                                <div style={{ fontSize: 12 }}>
                                                    Quotes: <strong>{l.sales_metrics?.quotes_count ?? 0}</strong> · Invoiced: <strong>${fmt(l.sales_metrics?.invoiced_total ?? 0)}</strong>
                                                </div>
                                            ) : (
                                                <span className="muted">Not yet in Sales</span>
                                            )}
                                        </td>
                                        <td style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                                            {canManage && <button className="primary" style={{ fontSize: 11.5, padding: "4px 8px" }} onClick={() => convertAndQuote(l)}><FileText size={12} /> {l.customer_id ? "Quote" : "Convert & Quote"}</button>}
                                            {l.customer_id && <button className="secondary" style={{ fontSize: 11.5, padding: "4px 8px" }} onClick={() => router.visit(`/sales?tab=invoices&customer_id=${l.customer_id}`)}>Invoices <ArrowRight size={11} /></button>}
                                            <button className="secondary" style={{ fontSize: 11.5, padding: "4px 8px" }} onClick={() => { setActiveLead(l); setAiDraft(null); }}>Timeline</button>
                                            {canManage && <button className="secondary" style={{ padding: "4px 6px" }} onClick={() => remove(l.id)}><Trash2 size={12} /></button>}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {/* DEAL ACTIVITY TIMELINE + AI SALES COACH DRAWER */}
            {activeLead && (
                <section className="panel" style={{ borderLeft: "4px solid #0d5c46" }}>
                    <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8, marginBottom: "0.75rem" }}>
                        <div>
                            <strong style={{ fontSize: 16 }}>{activeLead.company_name} — Deal Timeline &amp; AI Sales Coach</strong>
                            <div className="muted" style={{ fontSize: 12.5 }}>
                                {activeLead.contact_name || "No contact"} · {activeLead.phone || ""} · {activeLead.email || ""} · Stage: <strong>{activeLead.stage.toUpperCase()}</strong>
                            </div>
                        </div>
                        <div style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                            {canManage && (
                                <button className="primary" style={{ fontSize: 12, padding: "6px 10px" }} onClick={() => convertAndQuote(activeLead)} disabled={busy}>
                                    <FileText size={13} /> {activeLead.customer_id ? "Create Quote in Sales" : "Convert & Create Quote"}
                                </button>
                            )}
                            {activeLead.customer_id && (
                                <button className="secondary" style={{ fontSize: 12, padding: "6px 10px" }} onClick={() => router.visit(`/sales?tab=invoices&customer_id=${activeLead.customer_id}`)}>
                                    Open Customer Invoices
                                </button>
                            )}
                            <button className="secondary" style={{ fontSize: 12, padding: "6px 10px" }} onClick={() => generateAiFollowUp(activeLead.id)} disabled={busy}>
                                <Sparkles size={13} /> AI Follow-Up Draft
                            </button>
                            <button className="secondary" style={{ padding: "6px 8px" }} onClick={() => setActiveLead(null)}><X size={14} /></button>
                        </div>
                    </div>

                    {aiDraft && (
                        <div style={{ padding: "0.85rem", background: "#f0fdf4", border: "1px solid #bbf7d0", borderRadius: 8, marginBottom: "0.85rem", fontSize: 13 }}>
                            <div><strong>Next Best Action:</strong> {aiDraft.next_best_action}</div>
                            <div style={{ marginTop: 6 }}><strong>WhatsApp Message:</strong> {aiDraft.whatsapp_message}</div>
                            <div style={{ marginTop: 6 }}><strong>Email Subject:</strong> {aiDraft.email_subject}</div>
                            <pre style={{ whiteSpace: "pre-wrap", fontFamily: "inherit", margin: "4px 0 0", background: "#fff", padding: 8, borderRadius: 6, border: "1px solid #d9e4df" }}>{aiDraft.email_body}</pre>
                        </div>
                    )}

                    {canManage && (
                        <form onSubmit={logActivity} style={{ display: "grid", gridTemplateColumns: "140px 1fr 1fr auto", gap: 8, marginBottom: "0.85rem", alignItems: "end" }}>
                            <label className="field">Activity<select value={actForm.type} onChange={(e) => setActForm({ ...actForm, type: e.target.value })}><option value="call">Phone Call</option><option value="whatsapp">WhatsApp</option><option value="email">Email</option><option value="meeting">Meeting</option><option value="note">Internal Note</option></select></label>
                            <label className="field">Subject<input required value={actForm.subject} onChange={(e) => setActForm({ ...actForm, subject: e.target.value })} placeholder="e.g. Discussed pricing & delivery" /></label>
                            <label className="field">Notes<input value={actForm.notes} onChange={(e) => setActForm({ ...actForm, notes: e.target.value })} placeholder="Next step / objections" /></label>
                            <button className="primary" type="submit" disabled={busy}>Log Activity</button>
                        </form>
                    )}

                    <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
                        {(activeLead.activities || []).length === 0 ? (
                            <p className="muted" style={{ fontSize: 13 }}>No activities logged yet. Record your first call, WhatsApp message, or meeting above.</p>
                        ) : (
                            activeLead.activities.map((a) => (
                                <div key={a.id} style={{ padding: "8px 10px", background: "#f8faf9", borderRadius: 8, border: "1px solid #e2eae6", display: "flex", justifyContent: "space-between", alignItems: "center", gap: 8 }}>
                                    <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
                                        {a.type === "call" ? <Phone size={14} color="#0d5c46" /> : a.type === "email" ? <Mail size={14} color="#0284c7" /> : <MessageSquare size={14} color="#7c3aed" />}
                                        <div>
                                            <strong style={{ fontSize: 13 }}>{a.subject}</strong>
                                            {a.notes && <div style={{ fontSize: 12, color: "#475569" }}>{a.notes}</div>}
                                        </div>
                                    </div>
                                    <span style={{ fontSize: 11, color: "#64748b" }}>{a.type.toUpperCase()}</span>
                                </div>
                            ))
                        )}
                    </div>
                </section>
            )}
        </div>
    );
}
