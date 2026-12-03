import React, { useState } from "react";
import axios from "axios";
import { Pause, Play, Plus, RefreshCw, Trash2 } from "lucide-react";

export interface RecurringData {
    schedules: {
        id: number;
        name: string;
        frequency: string;
        next_run_date: string;
        end_date: string | null;
        currency: string;
        auto_email: boolean;
        status: string;
        estimated_total: number;
        customer?: { id: number; name: string; email: string | null } | null;
        warehouse?: { id: number; name: string } | null;
    }[];
    stats: { active: number; paused: number; monthly_recurring_value: number };
    currency: string;
    lookups: {
        customers: { id: number; name: string; email: string | null }[];
        warehouses: { id: number; name: string }[];
        variants: { id: number; name: string; sku: string; selling_price: string; product?: { name: string } }[];
        today: string;
    };
}

const fmt = (v: number | string) => Number(v || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function RecurringBillingHub({ initialData, canManage }: { initialData?: RecurringData; canManage: boolean }) {
    const [data, setData] = useState<RecurringData>(
        initialData ?? {
            schedules: [],
            stats: { active: 0, paused: 0, monthly_recurring_value: 0 },
            currency: "USD",
            lookups: { customers: [], warehouses: [], variants: [], today: new Date().toISOString().slice(0, 10) },
        },
    );
    const [showCreate, setShowCreate] = useState(false);
    const [notice, setNotice] = useState("");
    const [runningId, setRunningId] = useState<number | null>(null);
    const [form, setForm] = useState({
        name: "",
        customer_id: String(initialData?.lookups.customers[0]?.id ?? ""),
        warehouse_id: String(initialData?.lookups.warehouses[0]?.id ?? ""),
        variant_id: String(initialData?.lookups.variants[0]?.id ?? ""),
        frequency: "monthly",
        next_run_date: initialData?.lookups.today || new Date().toISOString().slice(0, 10),
        quantity: "1",
        unit_price: initialData?.lookups.variants[0]?.selling_price || "0",
        auto_email: false,
    });

    const createSchedule = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await axios.post("/recurring", form);
        setData(res.data.data);
        setShowCreate(false);
        setNotice(res.data.message);
    };

    const runNow = async (id: number) => {
        setRunningId(id);
        try {
            const res = await axios.post(`/recurring/${id}/run-now`);
            setData(res.data.data);
            setNotice(res.data.message);
        } catch (err: any) {
            setNotice(err.response?.data?.message || "Failed to generate cycle.");
        } finally {
            setRunningId(null);
        }
    };

    const togglePause = async (id: number, status: string) => {
        const res = await axios.patch(`/recurring/${id}/status`, { status: status === "active" ? "paused" : "active" });
        setData(res.data.data);
    };

    const remove = async (id: number) => {
        const res = await axios.delete(`/recurring/${id}`);
        setData(res.data.data);
    };

    return (
        <div style={{ maxWidth: 1360 }}>
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", flexWrap: "wrap", gap: 12, marginBottom: 18 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#0f766e" }}>Recurring Billing & Retainers</div>
                    <h2 style={{ margin: "4px 0 4px", fontSize: 25, fontWeight: 700, color: "#0f172a" }}>Scheduled Billing</h2>
                    <p style={{ margin: 0, fontSize: 13, color: "#64748b" }}>Automate monthly maintenance retainers, rentals, and SLAs with optional automatic email & Paynow payment links.</p>
                </div>
                {canManage && (
                    <button type="button" onClick={() => setShowCreate(!showCreate)} style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "9px 16px", borderRadius: 8, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, fontSize: 13, cursor: "pointer" }}>
                        <Plus size={15} /> New Schedule
                    </button>
                )}
            </div>

            {notice && <div style={{ marginBottom: 14, padding: "10px 14px", borderRadius: 8, background: "#ecfdf5", border: "1px solid #a7f3d0", color: "#065f46", fontSize: 13 }}>{notice}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(190px, 1fr))", gap: 12, marginBottom: 18 }}>
                {[
                    { label: "Active Retainers", val: String(data.stats.active), color: "#15803d" },
                    { label: "Paused", val: String(data.stats.paused), color: "#b45309" },
                    { label: "Active Cycle Value", val: `${data.currency} ${fmt(data.stats.monthly_recurring_value)}`, color: "#0f172a" },
                ].map((c) => (
                    <div key={c.label} style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, padding: "14px 16px" }}>
                        <div style={{ fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{c.label}</div>
                        <div style={{ fontSize: 22, fontWeight: 700, color: c.color, marginTop: 4 }}>{c.val}</div>
                    </div>
                ))}
            </div>

            {showCreate && (
                <form onSubmit={createSchedule} style={{ background: "#fff", border: "1px solid #cbd5e1", borderRadius: 10, padding: 18, marginBottom: 18, display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(200px, 1fr))", gap: 12 }}>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Retainer / Contract Name *<input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="e.g. Monthly Boiler Maintenance SLA" style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Customer *<select required value={form.customer_id} onChange={(e) => setForm({ ...form, customer_id: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}>{data.lookups.customers.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Warehouse *<select required value={form.warehouse_id} onChange={(e) => setForm({ ...form, warehouse_id: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}>{data.lookups.warehouses.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Service / Item *<select required value={form.variant_id} onChange={(e) => {
                        const v = data.lookups.variants.find((x) => String(x.id) === e.target.value);
                        setForm({ ...form, variant_id: e.target.value, unit_price: v?.selling_price || form.unit_price });
                    }} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}>{data.lookups.variants.map((v) => <option key={v.id} value={v.id}>{v.product?.name} / {v.name}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Frequency<select value={form.frequency} onChange={(e) => setForm({ ...form, frequency: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}>{["weekly", "monthly", "quarterly", "annually"].map((f) => <option key={f} value={f}>{f}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Next Billing Date *<input type="date" required value={form.next_run_date} onChange={(e) => setForm({ ...form, next_run_date: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Unit Price ({data.currency}) *<input type="number" step="0.01" required value={form.unit_price} onChange={(e) => setForm({ ...form, unit_price: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600, display: "flex", alignItems: "center", gap: 8, marginTop: 18 }}>
                        <input type="checkbox" checked={form.auto_email} onChange={(e) => setForm({ ...form, auto_email: e.target.checked })} /> Auto-email customer with Paynow link
                    </label>
                    <div style={{ gridColumn: "1 / -1", display: "flex", gap: 8 }}>
                        <button type="submit" style={{ padding: "8px 16px", borderRadius: 7, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Save Schedule</button>
                        <button type="button" onClick={() => setShowCreate(false)} style={{ padding: "8px 14px", borderRadius: 7, border: "1px solid #cbd5e1", background: "#fff", cursor: "pointer" }}>Cancel</button>
                    </div>
                </form>
            )}

            <div style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, overflow: "hidden" }}>
                <table style={{ width: "100%", borderCollapse: "collapse", fontSize: 13 }}>
                    <thead>
                        <tr style={{ background: "#f8fafc", borderBottom: "1px solid #e2e8f0" }}>
                            {["Schedule", "Customer", "Frequency", "Next Run", "Status", "Amount", "Actions"].map((h, i) => (
                                <th key={h} style={{ padding: "11px 14px", textAlign: i >= 5 ? "right" : "left", fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {data.schedules.map((s) => (
                            <tr key={s.id} style={{ borderBottom: "1px solid #f1f5f9" }}>
                                <td style={{ padding: "13px 14px" }}><strong>{s.name}</strong>{s.auto_email && <div style={{ fontSize: 11, color: "#0f766e" }}>Auto-email enabled</div>}</td>
                                <td style={{ padding: "13px 14px" }}>{s.customer?.name}</td>
                                <td style={{ padding: "13px 14px", textTransform: "capitalize" }}>{s.frequency}</td>
                                <td style={{ padding: "13px 14px", whiteSpace: "nowrap" }}>{s.next_run_date}</td>
                                <td style={{ padding: "13px 14px" }}>
                                    <span style={{ padding: "3px 10px", borderRadius: 999, fontSize: 11.5, fontWeight: 600, background: s.status === "active" ? "#dcfce7" : "#fef3c7", color: s.status === "active" ? "#15803d" : "#b45309", textTransform: "capitalize" }}>{s.status}</span>
                                </td>
                                <td style={{ padding: "13px 14px", textAlign: "right", fontWeight: 600, fontVariantNumeric: "tabular-nums" }}>{s.currency} {fmt(s.estimated_total)}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", whiteSpace: "nowrap" }}>
                                    {canManage && (
                                        <>
                                            <button type="button" disabled={runningId === s.id} onClick={() => void runNow(s.id)} style={{ display: "inline-flex", alignItems: "center", gap: 5, padding: "5px 10px", borderRadius: 6, border: 0, background: "#0f766e", color: "#fff", fontSize: 12, fontWeight: 600, cursor: "pointer", marginRight: 6 }}>
                                                <RefreshCw size={12} /> {runningId === s.id ? "Generating…" : "Generate Now"}
                                            </button>
                                            <button type="button" onClick={() => void togglePause(s.id, s.status)} title={s.status === "active" ? "Pause" : "Resume"} style={{ padding: "5px 8px", borderRadius: 6, border: "1px solid #cbd5e1", background: "#fff", cursor: "pointer", marginRight: 6 }}>
                                                {s.status === "active" ? <Pause size={13} /> : <Play size={13} />}
                                            </button>
                                            <button type="button" onClick={() => void remove(s.id)} style={{ background: "none", border: 0, color: "#dc2626", cursor: "pointer" }}><Trash2 size={14} /></button>
                                        </>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {data.schedules.length === 0 && <div style={{ textAlign: "center", padding: 36, color: "#64748b" }}>No recurring schedules yet.</div>}
            </div>
        </div>
    );
}
