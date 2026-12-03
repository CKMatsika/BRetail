import React, { useState } from "react";
import axios from "axios";
import { CheckCircle2, FolderKanban, Plus, Trash2, X } from "lucide-react";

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
        projected_profit: number;
        margin_percent: number;
        manager_name: string | null;
        description: string | null;
        customer?: { id: number; name: string } | null;
        task_progress: { done: number; total: number };
        tasks: { id: number; title: string; status: string; due_date: string | null; assigned_to: string | null }[];
        costs: { id: number; cost_date: string; category: string; description: string; reference: string | null; amount: string }[];
    }[];
    stats: { active: number; completed: number; total_budget_revenue: number; total_actual_cost: number };
    currency: string;
    lookups: {
        customers: { id: number; name: string }[];
        tenders: { id: number; reference_number: string; title: string }[];
        quotes: { id: number; number: string; party_name: string; total: string }[];
    };
}

const fmt = (v: number | string) => Number(v || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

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
    const [costForm, setCostForm] = useState({
        cost_date: new Date().toISOString().slice(0, 10),
        category: "materials",
        description: "",
        reference: "",
        amount: "",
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
        const res = await axios.post(`/projects/${active.id}/costs`, costForm);
        setData(res.data.data);
        setCostForm({ ...costForm, description: "", reference: "", amount: "" });
        setNotice(res.data.message);
    };

    const deleteCost = async (costId: number) => {
        const res = await axios.delete(`/projects/costs/${costId}`);
        setData(res.data.data);
    };

    return (
        <div style={{ maxWidth: 1360 }}>
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", flexWrap: "wrap", gap: 12, marginBottom: 18 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#0f766e" }}>Projects & Job Costing</div>
                    <h2 style={{ margin: "4px 0 4px", fontSize: 25, fontWeight: 700, color: "#0f172a" }}>Projects & Jobs</h2>
                    <p style={{ margin: 0, fontSize: 13, color: "#64748b" }}>Track installations, tender executions, tasks, actual job costs, and live margin against budget.</p>
                </div>
                {canManage && (
                    <button type="button" onClick={() => setShowCreate(!showCreate)} style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "9px 16px", borderRadius: 8, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, fontSize: 13, cursor: "pointer" }}>
                        <Plus size={15} /> New Project
                    </button>
                )}
            </div>

            {notice && <div style={{ marginBottom: 14, padding: "10px 14px", borderRadius: 8, background: "#ecfdf5", border: "1px solid #a7f3d0", color: "#065f46", fontSize: 13 }}>{notice}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(190px, 1fr))", gap: 12, marginBottom: 18 }}>
                {[
                    { label: "Active Jobs", val: String(data.stats.active), color: "#0f766e" },
                    { label: "Completed", val: String(data.stats.completed), color: "#15803d" },
                    { label: "Budgeted Revenue", val: `${data.currency} ${fmt(data.stats.total_budget_revenue)}`, color: "#0f172a" },
                    { label: "Actual Job Costs", val: `${data.currency} ${fmt(data.stats.total_actual_cost)}`, color: "#b45309" },
                ].map((c) => (
                    <div key={c.label} style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, padding: "14px 16px" }}>
                        <div style={{ fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{c.label}</div>
                        <div style={{ fontSize: 21, fontWeight: 700, color: c.color, marginTop: 4 }}>{c.val}</div>
                    </div>
                ))}
            </div>

            {showCreate && (
                <form onSubmit={createProject} style={{ background: "#fff", border: "1px solid #cbd5e1", borderRadius: 10, padding: 18, marginBottom: 18, display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(210px, 1fr))", gap: 12 }}>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Project / Job Name *<input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Customer<select value={form.customer_id} onChange={(e) => setForm({ ...form, customer_id: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}><option value="">None</option>{data.lookups.customers.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Linked Tender<select value={form.tender_id} onChange={(e) => setForm({ ...form, tender_id: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}><option value="">None</option>{data.lookups.tenders.map((t) => <option key={t.id} value={t.id}>{t.reference_number} · {t.title}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Budget Revenue ({data.currency})<input type="number" step="0.01" value={form.budget_revenue} onChange={(e) => setForm({ ...form, budget_revenue: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Budget Cost ({data.currency})<input type="number" step="0.01" value={form.budget_cost} onChange={(e) => setForm({ ...form, budget_cost: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Due Date<input type="date" value={form.due_date} onChange={(e) => setForm({ ...form, due_date: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <div style={{ gridColumn: "1 / -1", display: "flex", gap: 8 }}>
                        <button type="submit" style={{ padding: "8px 16px", borderRadius: 7, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Save Project</button>
                        <button type="button" onClick={() => setShowCreate(false)} style={{ padding: "8px 14px", borderRadius: 7, border: "1px solid #cbd5e1", background: "#fff", cursor: "pointer" }}>Cancel</button>
                    </div>
                </form>
            )}

            <div style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, overflow: "hidden" }}>
                <table style={{ width: "100%", borderCollapse: "collapse", fontSize: 13 }}>
                    <thead>
                        <tr style={{ background: "#f8fafc", borderBottom: "1px solid #e2e8f0" }}>
                            {["Job", "Customer", "Status", "Tasks", "Budget", "Actual Cost", "Projected Profit", ""].map((h, i) => (
                                <th key={h} style={{ padding: "11px 14px", textAlign: i >= 4 && i <= 6 ? "right" : "left", fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {data.projects.map((p) => (
                            <tr key={p.id} style={{ borderBottom: "1px solid #f1f5f9" }}>
                                <td style={{ padding: "13px 14px" }}>
                                    <button type="button" onClick={() => setActiveId(p.id)} style={{ background: "none", border: 0, padding: 0, color: "#0f766e", fontWeight: 700, cursor: "pointer", textAlign: "left" }}>{p.code} · {p.name}</button>
                                    {p.due_date && <div style={{ fontSize: 11, color: "#64748b" }}>Due {p.due_date}</div>}
                                </td>
                                <td style={{ padding: "13px 14px" }}>{p.customer?.name || "Internal"}</td>
                                <td style={{ padding: "13px 14px" }}>
                                    {canManage ? (
                                        <select value={p.status} onChange={(e) => void updateStatus(p.id, e.target.value)} style={{ padding: "4px 8px", borderRadius: 6, border: "1px solid #cbd5e1", fontSize: 12 }}>
                                            {["planning", "in_progress", "on_hold", "completed", "cancelled"].map((s) => <option key={s} value={s}>{s.replace("_", " ")}</option>)}
                                        </select>
                                    ) : p.status}
                                </td>
                                <td style={{ padding: "13px 14px" }}>{p.task_progress.done}/{p.task_progress.total}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", fontVariantNumeric: "tabular-nums" }}>{p.currency} {fmt(p.budget_revenue)}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", fontVariantNumeric: "tabular-nums" }}>{p.currency} {fmt(p.actual_cost)}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", fontVariantNumeric: "tabular-nums", fontWeight: 700, color: p.projected_profit >= 0 ? "#15803d" : "#dc2626" }}>
                                    {p.currency} {fmt(p.projected_profit)} ({p.margin_percent}%)
                                </td>
                                <td style={{ padding: "13px 14px", textAlign: "right" }}>
                                    <button type="button" onClick={() => setActiveId(p.id)} style={{ padding: "5px 11px", borderRadius: 6, border: "1px solid #cbd5e1", background: "#fff", fontSize: 12, fontWeight: 600, cursor: "pointer" }}>Open Job</button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {data.projects.length === 0 && (
                    <div style={{ textAlign: "center", padding: 36, color: "#64748b" }}>
                        <FolderKanban size={28} style={{ margin: "0 auto 8px", opacity: 0.4 }} />
                        <div>No projects yet. Create your first job to track tasks and profitability.</div>
                    </div>
                )}
            </div>

            {active && (
                <div style={{ position: "fixed", inset: 0, zIndex: 9990, background: "rgba(15,23,42,0.55)", display: "flex", alignItems: "center", justifyContent: "center", padding: 16 }}>
                    <div style={{ width: "100%", maxWidth: 960, maxHeight: "90vh", background: "#fff", borderRadius: 12, overflow: "hidden", display: "flex", flexDirection: "column" }}>
                        <div style={{ padding: "14px 20px", borderBottom: "1px solid #e2e8f0", display: "flex", justifyContent: "space-between", alignItems: "center", background: "#f8fafc" }}>
                            <div><strong>{active.code} · {active.name}</strong><div style={{ fontSize: 12, color: "#64748b" }}>Budget: {active.currency} {fmt(active.budget_revenue)} · Actual Cost: {active.currency} {fmt(active.actual_cost)} · Margin: {active.margin_percent}%</div></div>
                            <button type="button" onClick={() => setActiveId(null)} style={{ border: "1px solid #cbd5e1", background: "#fff", borderRadius: 6, width: 32, height: 32, display: "grid", placeItems: "center", cursor: "pointer" }}><X size={16} /></button>
                        </div>
                        <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 18, padding: 20, overflowY: "auto" }}>
                            <div>
                                <h4 style={{ margin: "0 0 10px" }}>Tasks & Milestones</h4>
                                {canManage && (
                                    <form onSubmit={addTask} style={{ display: "flex", gap: 6, marginBottom: 12 }}>
                                        <input placeholder="Add task..." value={taskTitle} onChange={(e) => setTaskTitle(e.target.value)} style={{ flex: 1, padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, fontSize: 13 }} />
                                        <button type="submit" style={{ padding: "8px 12px", borderRadius: 6, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Add</button>
                                    </form>
                                )}
                                {active.tasks.map((t) => (
                                    <div key={t.id} style={{ display: "flex", alignItems: "center", gap: 8, padding: "8px 10px", borderBottom: "1px solid #f1f5f9", fontSize: 13 }}>
                                        <button type="button" onClick={() => void toggleTask(t.id, t.status)} style={{ background: "none", border: 0, cursor: "pointer", color: t.status === "done" ? "#15803d" : "#94a3b8" }}><CheckCircle2 size={16} /></button>
                                        <span style={{ textDecoration: t.status === "done" ? "line-through" : "none", color: t.status === "done" ? "#64748b" : "#0f172a" }}>{t.title}</span>
                                    </div>
                                ))}
                            </div>
                            <div>
                                <h4 style={{ margin: "0 0 10px" }}>Job Costs ({active.currency} {fmt(active.actual_cost)})</h4>
                                {canManage && (
                                    <form onSubmit={addCost} style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 8, marginBottom: 12, padding: 12, background: "#f8fafc", borderRadius: 8 }}>
                                        <select value={costForm.category} onChange={(e) => setCostForm({ ...costForm, category: e.target.value })} style={{ padding: 7, border: "1px solid #cbd5e1", borderRadius: 6, fontSize: 12.5 }}>
                                            {["materials", "labor", "subcontractor", "equipment", "transport", "other"].map((c) => <option key={c} value={c}>{c}</option>)}
                                        </select>
                                        <input type="number" step="0.01" required placeholder="Amount" value={costForm.amount} onChange={(e) => setCostForm({ ...costForm, amount: e.target.value })} style={{ padding: 7, border: "1px solid #cbd5e1", borderRadius: 6, fontSize: 12.5 }} />
                                        <input required placeholder="Cost description" value={costForm.description} onChange={(e) => setCostForm({ ...costForm, description: e.target.value })} style={{ gridColumn: "1 / -1", padding: 7, border: "1px solid #cbd5e1", borderRadius: 6, fontSize: 12.5 }} />
                                        <button type="submit" style={{ gridColumn: "1 / -1", padding: 8, borderRadius: 6, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Record Cost</button>
                                    </form>
                                )}
                                {active.costs.map((c) => (
                                    <div key={c.id} style={{ display: "flex", justifyContent: "space-between", alignItems: "center", padding: "8px 0", borderBottom: "1px solid #f1f5f9", fontSize: 12.5 }}>
                                        <div><strong>{c.description}</strong><div style={{ fontSize: 11, color: "#64748b" }}>{c.cost_date} · {c.category}</div></div>
                                        <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
                                            <strong>{active.currency} {fmt(c.amount)}</strong>
                                            {canManage && <button type="button" onClick={() => void deleteCost(c.id)} style={{ background: "none", border: 0, color: "#dc2626", cursor: "pointer" }}><Trash2 size={14} /></button>}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
