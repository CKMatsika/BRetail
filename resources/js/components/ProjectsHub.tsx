import React, { useState } from "react";
import axios from "axios";
import {
    CheckCircle2,
    FileText,
    FolderKanban,
    Link2,
    Plus,
    Trash2,
    TrendingUp,
    X,
} from "lucide-react";

export interface ProjectsData {
    projects: {
        id: number;
        code: string;
        name: string;
        status: string;
        start_date: string | null;
        due_date: string | null;
        currency: string;
        budget_revenue: string;
        budget_cost: string;
        actual_cost: number;
        invoiced_revenue?: number;
        uninvoiced_revenue?: number;
        contract_value?: number;
        billing_status?: string;
        direct_gross_profit?: number;
        projected_profit: number;
        margin_percent: number;
        manager_name: string | null;
        description: string | null;
        customer?: { id: number; name: string } | null;
        task_progress: { done: number; total: number };
        tasks: { id: number; title: string; status: string; due_date: string | null; assigned_to: string | null }[];
        costs: {
            id: number;
            cost_date: string;
            category: string;
            description: string;
            reference: string | null;
            amount: string;
            journal_entry_id?: number | null;
        }[];
        pnl?: {
            contract_value: number;
            invoiced_revenue: number;
            uninvoiced_revenue: number;
            billing_status: string;
            linked_invoices: {
                link_id: number;
                document_id: number;
                number: string;
                kind: string;
                party_name: string;
                date: string;
                total: number;
                status: string;
            }[];
            linked_bills: {
                link_id: number;
                document_id: number;
                number: string;
                party_name: string;
                date: string;
                total: number;
            }[];
            direct_costs_by_category: Record<string, number>;
            total_direct_cost: number;
            direct_gross_profit: number;
            projected_gross_profit: number;
            gross_margin_percent: number;
        };
    }[];
    stats: {
        active: number;
        completed: number;
        total_budget_revenue: number;
        total_invoiced_revenue?: number;
        total_actual_cost: number;
        total_gross_profit?: number;
    };
    currency: string;
    lookups: {
        customers: { id: number; name: string }[];
        tenders: { id: number; reference_number: string; title: string }[];
        quotes: { id: number; number: string; party_name: string; total: string }[];
        invoices?: { id: number; number: string; kind: string; party_name: string; total: string; date: string }[];
        bills?: { id: number; number: string; kind: string; party_name: string; total: string; date: string }[];
        expense_accounts?: { id: number; code: string; name: string }[];
        payment_accounts?: { id: number; code: string; name: string; is_cash?: boolean }[];
    };
}

const fmt = (v: number | string) =>
    Number(v || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function ProjectsHub({ initialData, canManage }: { initialData?: ProjectsData; canManage: boolean }) {
    const [data, setData] = useState<ProjectsData>(
        initialData ?? {
            projects: [],
            stats: { active: 0, completed: 0, total_budget_revenue: 0, total_actual_cost: 0 },
            currency: "USD",
            lookups: { customers: [], tenders: [], quotes: [] },
        },
    );
    const [activeId, setActiveId] = useState<number | null>(null);
    const [detailTab, setDetailTab] = useState<"pnl" | "costs" | "tasks">("pnl");
    const [showCreate, setShowCreate] = useState(false);
    const [notice, setNotice] = useState("");
    const [form, setForm] = useState({
        name: "",
        customer_id: "",
        tender_id: "",
        quote_id: "",
        budget_revenue: "",
        budget_cost: "",
        start_date: new Date().toISOString().slice(0, 10),
        due_date: "",
        manager_name: "",
        description: "",
    });
    const [taskTitle, setTaskTitle] = useState("");
    const [linkDocId, setLinkDocId] = useState("");
    const [linkRole, setLinkRole] = useState<"invoice" | "bill">("invoice");
    const [costForm, setCostForm] = useState({
        cost_date: new Date().toISOString().slice(0, 10),
        category: "materials",
        description: "",
        reference: "",
        amount: "",
        post_to_accounting: false,
        expense_account_id: "",
        payment_account_id: "",
    });

    const active = data.projects.find((p) => p.id === activeId) ?? null;

    const createProject = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await axios.post("/projects", {
            ...form,
            customer_id: form.customer_id ? Number(form.customer_id) : null,
            tender_id: form.tender_id ? Number(form.tender_id) : null,
            quote_id: form.quote_id ? Number(form.quote_id) : null,
        });
        setData(res.data.data);
        setShowCreate(false);
        setForm({ ...form, name: "", budget_revenue: "", budget_cost: "", description: "" });
        setNotice(res.data.message);
    };

    const updateStatus = async (id: number, status: string) => {
        const res = await axios.patch(`/projects/${id}`, { status });
        setData(res.data.data);
    };

    const addTask = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!active || !taskTitle.trim()) return;
        const res = await axios.post(`/projects/${active.id}/tasks`, { title: taskTitle });
        setData(res.data.data);
        setTaskTitle("");
    };

    const toggleTask = async (taskId: number, currentStatus: string) => {
        const next = currentStatus === "done" ? "todo" : "done";
        const res = await axios.patch(`/projects/tasks/${taskId}`, { status: next });
        setData(res.data.data);
    };

    const addCost = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!active) return;
        const res = await axios.post(`/projects/${active.id}/costs`, {
            ...costForm,
            expense_account_id: costForm.expense_account_id ? Number(costForm.expense_account_id) : null,
            payment_account_id: costForm.payment_account_id ? Number(costForm.payment_account_id) : null,
        });
        setData(res.data.data);
        setCostForm({ ...costForm, description: "", reference: "", amount: "" });
        setNotice(res.data.message);
    };

    const deleteCost = async (costId: number) => {
        const res = await axios.delete(`/projects/costs/${costId}`);
        setData(res.data.data);
    };

    const linkDocument = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!active || !linkDocId) return;
        const res = await axios.post(`/projects/${active.id}/documents`, {
            trade_document_id: Number(linkDocId),
            role: linkRole,
        });
        setData(res.data.data);
        setLinkDocId("");
        setNotice(res.data.message);
    };

    const unlinkDocument = async (linkId: number) => {
        const res = await axios.delete(`/projects/documents/${linkId}`);
        setData(res.data.data);
        setNotice(res.data.message);
    };

    const billingBadge = (status?: string) => {
        if (status === "fully_invoiced") return { label: "Invoiced", bg: "#dcfce7", color: "#166534" };
        if (status === "partially_invoiced") return { label: "Part-Invoiced", bg: "#fef3c7", color: "#92400e" };
        return { label: "Uninvoiced", bg: "#f1f5f9", color: "#475569" };
    };

    return (
        <div style={{ maxWidth: 1360 }}>
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", flexWrap: "wrap", gap: 12, marginBottom: 18 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#0f766e" }}>Projects &amp; Job Costing</div>
                    <h2 style={{ margin: "4px 0 4px", fontSize: 24, fontWeight: 700, color: "#0f172a" }}>Projects, Invoices &amp; Direct P&amp;L</h2>
                    <p style={{ margin: 0, fontSize: 13, color: "#64748b" }}>Link sales invoices &amp; supplier bills to jobs, capture direct costs once, and generate per-project Direct Profit &amp; Loss statements.</p>
                </div>
                {canManage && (
                    <button type="button" onClick={() => setShowCreate(!showCreate)} style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "9px 16px", borderRadius: 8, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, fontSize: 13, cursor: "pointer" }}>
                        <Plus size={15} /> New Project / Job
                    </button>
                )}
            </div>

            {notice && <div style={{ marginBottom: 14, padding: "10px 14px", borderRadius: 8, background: "#ecfdf5", border: "1px solid #a7f3d0", color: "#065f46", fontSize: 13 }}>{notice}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 190px), 1fr))", gap: 12, marginBottom: 18 }}>
                {[
                    { label: "Active Jobs", val: String(data.stats.active), color: "#0f766e" },
                    { label: "Invoiced Revenue", val: `${data.currency} ${fmt(data.stats.total_invoiced_revenue ?? 0)}`, color: "#15803d" },
                    { label: "Direct Costs", val: `${data.currency} ${fmt(data.stats.total_actual_cost)}`, color: "#b45309" },
                    { label: "Direct Gross Profit", val: `${data.currency} ${fmt(data.stats.total_gross_profit ?? 0)}`, color: "#0f172a" },
                ].map((c) => (
                    <div key={c.label} style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, padding: "14px 16px" }}>
                        <div style={{ fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{c.label}</div>
                        <div style={{ fontSize: 20, fontWeight: 700, color: c.color, marginTop: 4 }}>{c.val}</div>
                    </div>
                ))}
            </div>

            {showCreate && (
                <form onSubmit={createProject} className="panel" style={{ marginBottom: 18 }}>
                    <h3 style={{ marginTop: 0 }}>Create Project / Job</h3>
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 180px), 1fr))", gap: 10 }}>
                        <input required placeholder="Project / Job Name *" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
                        <select value={form.customer_id} onChange={(e) => setForm({ ...form, customer_id: e.target.value })}>
                            <option value="">Customer (optional)</option>
                            {data.lookups.customers.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                        </select>
                        <select value={form.quote_id} onChange={(e) => setForm({ ...form, quote_id: e.target.value })}>
                            <option value="">Link Quotation (optional)</option>
                            {data.lookups.quotes.map((q) => <option key={q.id} value={q.id}>{q.number} — {q.party_name} ({fmt(q.total)})</option>)}
                        </select>
                        <input type="number" step="0.01" placeholder="Contract / Budget Revenue" value={form.budget_revenue} onChange={(e) => setForm({ ...form, budget_revenue: e.target.value })} />
                        <input type="number" step="0.01" placeholder="Budget Direct Cost" value={form.budget_cost} onChange={(e) => setForm({ ...form, budget_cost: e.target.value })} />
                        <input type="date" value={form.start_date} onChange={(e) => setForm({ ...form, start_date: e.target.value })} />
                        <input type="date" value={form.due_date} onChange={(e) => setForm({ ...form, due_date: e.target.value })} />
                        <input placeholder="Project Manager" value={form.manager_name} onChange={(e) => setForm({ ...form, manager_name: e.target.value })} />
                    </div>
                    <div style={{ marginTop: 12, display: "flex", gap: 8 }}>
                        <button type="submit" className="btn primary">Create Project</button>
                        <button type="button" className="btn ghost" onClick={() => setShowCreate(false)}>Cancel</button>
                    </div>
                </form>
            )}

            <section className="panel">
                <div className="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Code &amp; Job</th>
                                <th>Customer</th>
                                <th>Billing</th>
                                <th style={{ textAlign: "right" }}>Invoiced</th>
                                <th style={{ textAlign: "right" }}>Direct Cost</th>
                                <th style={{ textAlign: "right" }}>Direct Profit</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {data.projects.length ? data.projects.map((p) => {
                                const b = billingBadge(p.billing_status);
                                return (
                                    <tr key={p.id}>
                                        <td>
                                            <strong>{p.code}</strong> — {p.name}
                                            <div className="muted" style={{ fontSize: 12 }}>Tasks: {p.task_progress.done}/{p.task_progress.total}</div>
                                        </td>
                                        <td>{p.customer?.name || "—"}</td>
                                        <td>
                                            <span style={{ padding: "2px 8px", borderRadius: 10, fontSize: 11, fontWeight: 600, background: b.bg, color: b.color }}>{b.label}</span>
                                        </td>
                                        <td style={{ textAlign: "right" }}>{p.currency} {fmt(p.invoiced_revenue ?? 0)}</td>
                                        <td style={{ textAlign: "right" }}>{p.currency} {fmt(p.actual_cost)}</td>
                                        <td style={{ textAlign: "right", fontWeight: 700, color: (p.direct_gross_profit ?? 0) >= 0 ? "#15803d" : "#dc2626" }}>
                                            {p.currency} {fmt(p.direct_gross_profit ?? 0)} ({p.margin_percent}%)
                                        </td>
                                        <td>
                                            {canManage ? (
                                                <select value={p.status} onChange={(e) => updateStatus(p.id, e.target.value)}>
                                                    <option value="planning">Planning</option>
                                                    <option value="in_progress">In Progress</option>
                                                    <option value="on_hold">On Hold</option>
                                                    <option value="completed">Completed</option>
                                                </select>
                                            ) : p.status}
                                        </td>
                                        <td style={{ display: "flex", gap: 6 }}>
                                            <button className="btn primary" onClick={() => { setActiveId(p.id); setDetailTab("pnl"); }}>
                                                <TrendingUp size={14} /> Open P&amp;L
                                            </button>
                                            <a className="btn ghost" href={`/projects/${p.id}/pnl-pdf`} target="_blank" rel="noreferrer">
                                                <FileText size={14} /> PDF
                                            </a>
                                        </td>
                                    </tr>
                                );
                            }) : (
                                <tr><td colSpan={8} className="muted">No projects or jobs created yet.</td></tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </section>

            {/* Selected Project Detail Panel */}
            {active && (
                <section className="panel" style={{ marginTop: 18, border: "2px solid #0f766e" }}>
                    <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 10, marginBottom: 12 }}>
                        <div>
                            <h3 style={{ margin: 0, display: "flex", alignItems: "center", gap: 8 }}>
                                <FolderKanban size={18} /> {active.code} — {active.name}
                            </h3>
                            <div className="muted" style={{ fontSize: 12 }}>Customer: {active.customer?.name || "General"} · Manager: {active.manager_name || "—"}</div>
                        </div>
                        <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
                            <a className="btn primary" href={`/projects/${active.id}/pnl-pdf`} target="_blank" rel="noreferrer">
                                <FileText size={14} /> Print Direct P&amp;L PDF
                            </a>
                            <button className="btn ghost" onClick={() => setActiveId(null)}><X size={15} /> Close</button>
                        </div>
                    </div>

                    <div style={{ display: "flex", gap: 8, flexWrap: "wrap", borderBottom: "1px solid #e2e8f0", paddingBottom: 10, marginBottom: 14 }}>
                        <button className={`btn ${detailTab === "pnl" ? "primary" : "ghost"}`} onClick={() => setDetailTab("pnl")}>Direct P&amp;L &amp; Invoices</button>
                        <button className={`btn ${detailTab === "costs" ? "primary" : "ghost"}`} onClick={() => setDetailTab("costs")}>Direct Costs ({active.costs.length})</button>
                        <button className={`btn ${detailTab === "tasks" ? "primary" : "ghost"}`} onClick={() => setDetailTab("tasks")}>Tasks ({active.tasks.length})</button>
                    </div>

                    {/* TAB 1: DIRECT P&L & LINKED INVOICES / BILLS */}
                    {detailTab === "pnl" && active.pnl && (
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 300px), 1fr))", gap: 16 }}>
                            <div>
                                <h4 style={{ marginTop: 0 }}>Direct Profit &amp; Loss Summary (Excl. Admin Overheads)</h4>
                                <div className="table-wrap">
                                    <table>
                                        <tbody>
                                            <tr><td>Contract / Quoted Value</td><td style={{ textAlign: "right", fontWeight: 600 }}>{active.currency} {fmt(active.pnl.contract_value)}</td></tr>
                                            <tr><td>Invoiced Revenue (Net of Credit Notes)</td><td style={{ textAlign: "right", fontWeight: 700, color: "#15803d" }}>{active.currency} {fmt(active.pnl.invoiced_revenue)}</td></tr>
                                            <tr><td>Yet to be Invoiced (Uninvoiced)</td><td style={{ textAlign: "right", color: "#b45309" }}>{active.currency} {fmt(active.pnl.uninvoiced_revenue)}</td></tr>
                                            {Object.entries(active.pnl.direct_costs_by_category).map(([cat, amt]) => (
                                                <tr key={cat}>
                                                    <td className="muted" style={{ paddingLeft: 18 }}>Less: {cat.replace("_", " ")}</td>
                                                    <td style={{ textAlign: "right" }}>({fmt(amt)})</td>
                                                </tr>
                                            ))}
                                            <tr style={{ background: "#f8fafc", fontWeight: 700 }}>
                                                <td>Total Direct Costs</td>
                                                <td style={{ textAlign: "right" }}>{active.currency} {fmt(active.pnl.total_direct_cost)}</td>
                                            </tr>
                                            <tr style={{ background: "#0f172a", color: "#fff", fontWeight: 700 }}>
                                                <td>Direct Gross Profit (Invoiced &minus; Direct Costs)</td>
                                                <td style={{ textAlign: "right" }}>{active.currency} {fmt(active.pnl.direct_gross_profit)}</td>
                                            </tr>
                                            <tr style={{ background: "#ecfdf5", fontWeight: 700 }}>
                                                <td>Projected Profit (Full Contract &minus; Direct Costs)</td>
                                                <td style={{ textAlign: "right" }}>{active.currency} {fmt(active.pnl.projected_gross_profit)} ({active.pnl.gross_margin_percent}%)</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div>
                                <h4 style={{ marginTop: 0 }}>Linked Sales Invoices &amp; Supplier Bills</h4>
                                {canManage && (
                                    <form onSubmit={linkDocument} style={{ display: "flex", gap: 8, flexWrap: "wrap", marginBottom: 12 }}>
                                        <select value={linkRole} onChange={(e) => { setLinkRole(e.target.value as any); setLinkDocId(""); }}>
                                            <option value="invoice">Sales Invoice / Credit Note</option>
                                            <option value="bill">Supplier Bill (Direct Cost)</option>
                                        </select>
                                        <select required style={{ flex: "1 1 180px" }} value={linkDocId} onChange={(e) => setLinkDocId(e.target.value)}>
                                            <option value="">Select document...</option>
                                            {(linkRole === "invoice" ? (data.lookups.invoices || []) : (data.lookups.bills || [])).map((doc) => (
                                                <option key={doc.id} value={doc.id}>{doc.number} — {doc.party_name} ({fmt(doc.total)})</option>
                                            ))}
                                        </select>
                                        <button type="submit" className="btn primary"><Link2 size={14} /> Link</button>
                                    </form>
                                )}
                                <div className="table-wrap">
                                    <table>
                                        <thead><tr><th>Doc #</th><th>Type</th><th style={{ textAlign: "right" }}>Total</th><th></th></tr></thead>
                                        <tbody>
                                            {[...active.pnl.linked_invoices.map((d) => ({ ...d, tag: d.kind })), ...active.pnl.linked_bills.map((d) => ({ ...d, tag: "supplier bill" }))].map((d) => (
                                                <tr key={d.link_id}>
                                                    <td><strong>{d.number}</strong> <span className="muted">({d.party_name})</span></td>
                                                    <td>{d.tag}</td>
                                                    <td style={{ textAlign: "right" }}>{fmt(d.total)}</td>
                                                    <td>
                                                        {canManage && <button className="btn ghost" onClick={() => unlinkDocument(d.link_id)}><Trash2 size={13} /></button>}
                                                    </td>
                                                </tr>
                                            ))}
                                            {active.pnl.linked_invoices.length === 0 && active.pnl.linked_bills.length === 0 && (
                                                <tr><td colSpan={4} className="muted">No invoices or supplier bills linked yet.</td></tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* TAB 2: DIRECT COSTS (SINGLE-ENTRY ACCOUNTING OPTION) */}
                    {detailTab === "costs" && (
                        <>
                            {canManage && (
                                <form onSubmit={addCost} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 155px), 1fr))", gap: 8, marginBottom: 14 }}>
                                    <input type="date" required value={costForm.cost_date} onChange={(e) => setCostForm({ ...costForm, cost_date: e.target.value })} />
                                    <select value={costForm.category} onChange={(e) => setCostForm({ ...costForm, category: e.target.value })}>
                                        <option value="materials">Materials</option>
                                        <option value="labor">Direct Labor</option>
                                        <option value="subcontractor">Subcontractor</option>
                                        <option value="equipment">Equipment Hire</option>
                                        <option value="transport">Transport / Fuel</option>
                                        <option value="other">Other Direct</option>
                                    </select>
                                    <input required placeholder="Description *" value={costForm.description} onChange={(e) => setCostForm({ ...costForm, description: e.target.value })} />
                                    <input placeholder="Ref / Voucher #" value={costForm.reference} onChange={(e) => setCostForm({ ...costForm, reference: e.target.value })} />
                                    <input required type="number" step="0.01" placeholder="Amount *" value={costForm.amount} onChange={(e) => setCostForm({ ...costForm, amount: e.target.value })} />
                                    <label style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 12 }}>
                                        <input type="checkbox" checked={costForm.post_to_accounting} onChange={(e) => setCostForm({ ...costForm, post_to_accounting: e.target.checked })} />
                                        Post to Accounting GL
                                    </label>
                                    {costForm.post_to_accounting && (
                                        <>
                                            <select required value={costForm.expense_account_id} onChange={(e) => setCostForm({ ...costForm, expense_account_id: e.target.value })}>
                                                <option value="">Expense / COGS Account *</option>
                                                {(data.lookups.expense_accounts || []).map((a) => <option key={a.id} value={a.id}>{a.code} — {a.name}</option>)}
                                            </select>
                                            <select required value={costForm.payment_account_id} onChange={(e) => setCostForm({ ...costForm, payment_account_id: e.target.value })}>
                                                <option value="">Paid From (Cash/Bank) *</option>
                                                {(data.lookups.payment_accounts || []).map((a) => <option key={a.id} value={a.id}>{a.code} — {a.name}</option>)}
                                            </select>
                                        </>
                                    )}
                                    <button type="submit" className="btn primary"><Plus size={14} /> Add Cost</button>
                                </form>
                            )}
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Ref / GL</th><th style={{ textAlign: "right" }}>Amount</th><th></th></tr></thead>
                                    <tbody>
                                        {active.costs.map((c) => (
                                            <tr key={c.id}>
                                                <td>{c.cost_date}</td>
                                                <td>{c.category}</td>
                                                <td>{c.description}</td>
                                                <td>{c.reference || "—"} {c.journal_entry_id ? <span style={{ color: "#15803d", fontSize: 11 }}>· GL #{c.journal_entry_id}</span> : ""}</td>
                                                <td style={{ textAlign: "right" }}>{fmt(c.amount)}</td>
                                                <td>{canManage && <button className="btn ghost" onClick={() => deleteCost(c.id)}><Trash2 size={13} /></button>}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}

                    {/* TAB 3: TASKS */}
                    {detailTab === "tasks" && (
                        <>
                            {canManage && (
                                <form onSubmit={addTask} style={{ display: "flex", gap: 8, marginBottom: 12, flexWrap: "wrap" }}>
                                    <input style={{ flex: "1 1 200px" }} placeholder="New job task..." value={taskTitle} onChange={(e) => setTaskTitle(e.target.value)} />
                                    <button type="submit" className="btn primary">Add Task</button>
                                </form>
                            )}
                            <div style={{ display: "grid", gap: 8 }}>
                                {active.tasks.map((t) => (
                                    <div key={t.id} style={{ display: "flex", alignItems: "center", justifyContent: "space-between", padding: "8px 12px", border: "1px solid #e2e8f0", borderRadius: 8 }}>
                                        <span style={{ textDecoration: t.status === "done" ? "line-through" : "none" }}>{t.title}</span>
                                        {canManage && (
                                            <button className="btn ghost" onClick={() => toggleTask(t.id, t.status)}>
                                                <CheckCircle2 size={15} color={t.status === "done" ? "#15803d" : "#94a3b8"} /> {t.status === "done" ? "Done" : "Mark Done"}
                                            </button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </>
                    )}
                </section>
            )}
        </div>
    );
}
