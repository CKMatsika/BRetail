import React, { useState } from "react";
import axios from "axios";
import { Plus, ShieldCheck, Wrench, X } from "lucide-react";

export interface ServiceDeskData {
    tickets: {
        id: number;
        ticket_number: string;
        product_name: string | null;
        serial_number: string | null;
        subject: string;
        description: string | null;
        category: string;
        priority: string;
        status: string;
        warranty_covered: boolean;
        warranty_expires_on: string | null;
        assigned_to: string | null;
        sla_due_date: string | null;
        customer?: { id: number; name: string; phone: string | null } | null;
        invoice?: { id: number; number: string } | null;
        logs: { id: number; note: string; hours_spent: string; parts_cost: string; created_at: string }[];
    }[];
    stats: { open: number; warranty_claims: number; overdue_sla: number; resolved: number };
    lookups: {
        customers: { id: number; name: string }[];
        invoices: { id: number; number: string; party_name: string }[];
    };
}

export default function ServiceDeskHub({ initialData, canManage }: { initialData?: ServiceDeskData; canManage: boolean }) {
    const [data, setData] = useState<ServiceDeskData>(
        initialData ?? { tickets: [], stats: { open: 0, warranty_claims: 0, overdue_sla: 0, resolved: 0 }, lookups: { customers: [], invoices: [] } },
    );
    const [showCreate, setShowCreate] = useState(false);
    const [activeId, setActiveId] = useState<number | null>(null);
    const [notice, setNotice] = useState("");
    const [form, setForm] = useState({
        customer_id: "",
        invoice_id: "",
        product_name: "",
        serial_number: "",
        subject: "",
        category: "repair",
        priority: "normal",
        warranty_covered: false,
        sla_due_date: "",
        description: "",
    });
    const [logForm, setLogForm] = useState({ note: "", hours_spent: "0", parts_cost: "0" });

    const active = data.tickets.find((t) => t.id === activeId) ?? null;

    const createTicket = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await axios.post("/servicedesk/tickets", {
            ...form,
            customer_id: form.customer_id ? Number(form.customer_id) : null,
            invoice_id: form.invoice_id ? Number(form.invoice_id) : null,
        });
        setData(res.data.data);
        setShowCreate(false);
        setForm({ ...form, subject: "", product_name: "", serial_number: "", description: "" });
        setNotice(res.data.message);
    };

    const updateStatus = async (id: number, status: string) => {
        const res = await axios.patch(`/servicedesk/tickets/${id}/status`, { status });
        setData(res.data.data);
    };

    const addLog = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!active || !logForm.note.trim()) return;
        const res = await axios.post(`/servicedesk/tickets/${active.id}/logs`, logForm);
        setData(res.data.data);
        setLogForm({ note: "", hours_spent: "0", parts_cost: "0" });
    };

    return (
        <div style={{ maxWidth: 1360 }}>
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", flexWrap: "wrap", gap: 12, marginBottom: 18 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#0f766e" }}>Service Desk & Warranty</div>
                    <h2 style={{ margin: "4px 0 4px", fontSize: 25, fontWeight: 700, color: "#0f172a" }}>Repair & Warranty Tickets</h2>
                    <p style={{ margin: 0, fontSize: 13, color: "#64748b" }}>Manage after-sales repairs, equipment serial numbers, SLAs, and warranty claims linked to customer invoices.</p>
                </div>
                {canManage && (
                    <button type="button" onClick={() => setShowCreate(!showCreate)} style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "9px 16px", borderRadius: 8, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, fontSize: 13, cursor: "pointer" }}>
                        <Plus size={15} /> Log Ticket
                    </button>
                )}
            </div>

            {notice && <div style={{ marginBottom: 14, padding: "10px 14px", borderRadius: 8, background: "#ecfdf5", border: "1px solid #a7f3d0", color: "#065f46", fontSize: 13 }}>{notice}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(175px, 1fr))", gap: 12, marginBottom: 18 }}>
                {[
                    { label: "Open Tickets", val: data.stats.open, color: "#0369a1" },
                    { label: "Warranty Claims", val: data.stats.warranty_claims, color: "#0f766e" },
                    { label: "Overdue SLA", val: data.stats.overdue_sla, color: "#dc2626" },
                    { label: "Resolved / Closed", val: data.stats.resolved, color: "#15803d" },
                ].map((c) => (
                    <div key={c.label} style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, padding: "14px 16px" }}>
                        <div style={{ fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{c.label}</div>
                        <div style={{ fontSize: 22, fontWeight: 700, color: c.color, marginTop: 4 }}>{c.val}</div>
                    </div>
                ))}
            </div>

            {showCreate && (
                <form onSubmit={createTicket} style={{ background: "#fff", border: "1px solid #cbd5e1", borderRadius: 10, padding: 18, marginBottom: 18, display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(200px, 1fr))", gap: 12 }}>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Issue / Subject *<input required value={form.subject} onChange={(e) => setForm({ ...form, subject: e.target.value })} placeholder="e.g. Boiler pressure valve replacement" style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Customer<select value={form.customer_id} onChange={(e) => setForm({ ...form, customer_id: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}><option value="">Walk-in / Unassigned</option>{data.lookups.customers.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Linked Invoice<select value={form.invoice_id} onChange={(e) => setForm({ ...form, invoice_id: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}><option value="">None</option>{data.lookups.invoices.map((i) => <option key={i.id} value={i.id}>{i.number} · {i.party_name}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Equipment / Product<input value={form.product_name} onChange={(e) => setForm({ ...form, product_name: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Serial Number<input value={form.serial_number} onChange={(e) => setForm({ ...form, serial_number: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Category<select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}>{["warranty", "repair", "maintenance", "installation", "support"].map((c) => <option key={c} value={c}>{c}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Priority<select value={form.priority} onChange={(e) => setForm({ ...form, priority: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}>{["low", "normal", "high", "urgent"].map((p) => <option key={p} value={p}>{p}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>SLA Due Date<input type="date" value={form.sla_due_date} onChange={(e) => setForm({ ...form, sla_due_date: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600, display: "flex", alignItems: "center", gap: 8, marginTop: 16 }}>
                        <input type="checkbox" checked={form.warranty_covered} onChange={(e) => setForm({ ...form, warranty_covered: e.target.checked })} /> Covered under Warranty
                    </label>
                    <div style={{ gridColumn: "1 / -1", display: "flex", gap: 8 }}>
                        <button type="submit" style={{ padding: "8px 16px", borderRadius: 7, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Create Ticket</button>
                        <button type="button" onClick={() => setShowCreate(false)} style={{ padding: "8px 14px", borderRadius: 7, border: "1px solid #cbd5e1", background: "#fff", cursor: "pointer" }}>Cancel</button>
                    </div>
                </form>
            )}

            <div style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, overflow: "hidden" }}>
                <table style={{ width: "100%", borderCollapse: "collapse", fontSize: 13 }}>
                    <thead>
                        <tr style={{ background: "#f8fafc", borderBottom: "1px solid #e2e8f0" }}>
                            {["Ticket", "Customer & Equipment", "Category / Priority", "SLA Due", "Status", ""].map((h) => (
                                <th key={h} style={{ padding: "11px 14px", textAlign: "left", fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {data.tickets.map((t) => (
                            <tr key={t.id} style={{ borderBottom: "1px solid #f1f5f9" }}>
                                <td style={{ padding: "13px 14px" }}>
                                    <button type="button" onClick={() => setActiveId(t.id)} style={{ background: "none", border: 0, padding: 0, color: "#0f766e", fontWeight: 700, cursor: "pointer", textAlign: "left" }}>{t.ticket_number} · {t.subject}</button>
                                    {t.warranty_covered && <div style={{ fontSize: 11, color: "#047857", display: "inline-flex", alignItems: "center", gap: 4, marginTop: 2 }}><ShieldCheck size={12} /> Warranty Claim</div>}
                                </td>
                                <td style={{ padding: "13px 14px" }}>
                                    <strong>{t.customer?.name || "—"}</strong>
                                    <div style={{ fontSize: 11.5, color: "#64748b" }}>{t.product_name || ""} {t.serial_number ? `· SN: ${t.serial_number}` : ""} {t.invoice ? `· ${t.invoice.number}` : ""}</div>
                                </td>
                                <td style={{ padding: "13px 14px", textTransform: "capitalize" }}>{t.category} · <strong>{t.priority}</strong></td>
                                <td style={{ padding: "13px 14px", whiteSpace: "nowrap" }}>{t.sla_due_date || "—"}</td>
                                <td style={{ padding: "13px 14px" }}>
                                    {canManage ? (
                                        <select value={t.status} onChange={(e) => void updateStatus(t.id, e.target.value)} style={{ padding: "4px 8px", borderRadius: 6, border: "1px solid #cbd5e1", fontSize: 12 }}>
                                            {["open", "in_progress", "awaiting_parts", "resolved", "closed"].map((s) => <option key={s} value={s}>{s.replace("_", " ")}</option>)}
                                        </select>
                                    ) : t.status}
                                </td>
                                <td style={{ padding: "13px 14px", textAlign: "right" }}>
                                    <button type="button" onClick={() => setActiveId(t.id)} style={{ padding: "5px 10px", borderRadius: 6, border: "1px solid #cbd5e1", background: "#fff", fontSize: 12, fontWeight: 600, cursor: "pointer" }}>Work Log ({t.logs.length})</button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {data.tickets.length === 0 && <div style={{ textAlign: "center", padding: 36, color: "#64748b" }}><Wrench size={26} style={{ margin: "0 auto 8px", opacity: 0.4 }} /><div>No service tickets logged yet.</div></div>}
            </div>

            {active && (
                <div style={{ position: "fixed", inset: 0, zIndex: 9990, background: "rgba(15,23,42,0.55)", display: "flex", alignItems: "center", justifyContent: "center", padding: 16 }}>
                    <div style={{ width: "100%", maxWidth: 680, maxHeight: "88vh", background: "#fff", borderRadius: 12, overflow: "hidden", display: "flex", flexDirection: "column" }}>
                        <div style={{ padding: "14px 18px", borderBottom: "1px solid #e2e8f0", display: "flex", justifyContent: "space-between", alignItems: "center", background: "#f8fafc" }}>
                            <div><strong>{active.ticket_number} · {active.subject}</strong><div style={{ fontSize: 12, color: "#64748b" }}>{active.customer?.name} · {active.product_name}</div></div>
                            <button type="button" onClick={() => setActiveId(null)} style={{ border: "1px solid #cbd5e1", background: "#fff", borderRadius: 6, width: 30, height: 30, display: "grid", placeItems: "center", cursor: "pointer" }}><X size={15} /></button>
                        </div>
                        <div style={{ padding: 18, overflowY: "auto" }}>
                            {canManage && (
                                <form onSubmit={addLog} style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 8, marginBottom: 16, padding: 12, background: "#f8fafc", borderRadius: 8 }}>
                                    <input required placeholder="Technician work note..." value={logForm.note} onChange={(e) => setLogForm({ ...logForm, note: e.target.value })} style={{ gridColumn: "1 / -1", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, fontSize: 13 }} />
                                    <input type="number" step="0.25" placeholder="Hours spent" value={logForm.hours_spent} onChange={(e) => setLogForm({ ...logForm, hours_spent: e.target.value })} style={{ padding: 7, border: "1px solid #cbd5e1", borderRadius: 6, fontSize: 12.5 }} />
                                    <input type="number" step="0.01" placeholder="Parts cost" value={logForm.parts_cost} onChange={(e) => setLogForm({ ...logForm, parts_cost: e.target.value })} style={{ padding: 7, border: "1px solid #cbd5e1", borderRadius: 6, fontSize: 12.5 }} />
                                    <button type="submit" style={{ gridColumn: "1 / -1", padding: 8, borderRadius: 6, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Add Technician Log</button>
                                </form>
                            )}
                            {active.logs.map((l) => (
                                <div key={l.id} style={{ padding: "10px 0", borderBottom: "1px solid #f1f5f9", fontSize: 13 }}>
                                    <div>{l.note}</div>
                                    <div style={{ fontSize: 11, color: "#64748b", marginTop: 3 }}>Hours: {l.hours_spent} · Parts: {l.parts_cost} · {new Date(l.created_at).toLocaleString()}</div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
