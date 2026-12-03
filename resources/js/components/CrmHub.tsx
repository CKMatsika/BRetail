import React, { useState } from "react";
import axios from "axios";
import { Plus, Trash2, UserPlus } from "lucide-react";

export interface CrmData {
    leads: {
        id: number;
        company_name: string;
        contact_name: string | null;
        email: string | null;
        phone: string | null;
        source: string;
        stage: string;
        expected_value: string;
        currency: string;
        next_follow_up: string | null;
        customer_id: number | null;
        notes: string | null;
        activities: { id: number; type: string; subject: string; created_at: string }[];
    }[];
    stats: { open_deals: number; pipeline_value: number; won_deals: number; won_value: number };
    currency: string;
}

const fmt = (v: number | string) => Number(v || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const stages = ["new", "contacted", "qualified", "proposal", "won", "lost"];

export default function CrmHub({ initialData, canManage }: { initialData?: CrmData; canManage: boolean }) {
    const [data, setData] = useState<CrmData>(
        initialData ?? { leads: [], stats: { open_deals: 0, pipeline_value: 0, won_deals: 0, won_value: 0 }, currency: "USD" },
    );
    const [stageFilter, setStageFilter] = useState("all");
    const [showCreate, setShowCreate] = useState(false);
    const [notice, setNotice] = useState("");
    const [form, setForm] = useState({ company_name: "", contact_name: "", email: "", phone: "", expected_value: "", next_follow_up: "", notes: "" });

    const createLead = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await axios.post("/crm/leads", form);
        setData(res.data.data);
        setShowCreate(false);
        setForm({ company_name: "", contact_name: "", email: "", phone: "", expected_value: "", next_follow_up: "", notes: "" });
        setNotice(res.data.message);
    };

    const moveStage = async (id: number, stage: string) => {
        const res = await axios.patch(`/crm/leads/${id}`, { stage });
        setData(res.data.data);
    };

    const convert = async (id: number) => {
        try {
            const res = await axios.post(`/crm/leads/${id}/convert-customer`);
            setData(res.data.data);
            setNotice(res.data.message);
        } catch (err: any) {
            setNotice(err.response?.data?.message || "Could not convert lead.");
        }
    };

    const remove = async (id: number) => {
        const res = await axios.delete(`/crm/leads/${id}`);
        setData(res.data.data);
    };

    const visible = data.leads.filter((l) => stageFilter === "all" || l.stage === stageFilter);

    return (
        <div style={{ maxWidth: 1360 }}>
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", flexWrap: "wrap", gap: 12, marginBottom: 18 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#0f766e" }}>CRM & Sales Pipeline</div>
                    <h2 style={{ margin: "4px 0 4px", fontSize: 25, fontWeight: 700, color: "#0f172a" }}>Leads & Deals</h2>
                    <p style={{ margin: 0, fontSize: 13, color: "#64748b" }}>Track prospective customers, pipeline value, follow-ups, and convert qualified leads directly into Sales customers.</p>
                </div>
                {canManage && (
                    <button type="button" onClick={() => setShowCreate(!showCreate)} style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "9px 16px", borderRadius: 8, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, fontSize: 13, cursor: "pointer" }}>
                        <Plus size={15} /> Add Lead
                    </button>
                )}
            </div>

            {notice && <div style={{ marginBottom: 14, padding: "10px 14px", borderRadius: 8, background: "#ecfdf5", border: "1px solid #a7f3d0", color: "#065f46", fontSize: 13 }}>{notice}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(190px, 1fr))", gap: 12, marginBottom: 18 }}>
                {[
                    { label: "Open Deals", val: String(data.stats.open_deals), color: "#0369a1" },
                    { label: "Pipeline Value", val: `${data.currency} ${fmt(data.stats.pipeline_value)}`, color: "#0f172a" },
                    { label: "Won Deals", val: String(data.stats.won_deals), color: "#15803d" },
                    { label: "Won Revenue", val: `${data.currency} ${fmt(data.stats.won_value)}`, color: "#15803d" },
                ].map((c) => (
                    <div key={c.label} style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, padding: "14px 16px" }}>
                        <div style={{ fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{c.label}</div>
                        <div style={{ fontSize: 21, fontWeight: 700, color: c.color, marginTop: 4 }}>{c.val}</div>
                    </div>
                ))}
            </div>

            {showCreate && (
                <form onSubmit={createLead} style={{ background: "#fff", border: "1px solid #cbd5e1", borderRadius: 10, padding: 18, marginBottom: 18, display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(200px, 1fr))", gap: 12 }}>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Company / Prospect *<input required value={form.company_name} onChange={(e) => setForm({ ...form, company_name: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Contact Person<input value={form.contact_name} onChange={(e) => setForm({ ...form, contact_name: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Email<input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Phone<input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Expected Deal Value<input type="number" step="0.01" value={form.expected_value} onChange={(e) => setForm({ ...form, expected_value: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Next Follow-up<input type="date" value={form.next_follow_up} onChange={(e) => setForm({ ...form, next_follow_up: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <div style={{ gridColumn: "1 / -1", display: "flex", gap: 8 }}>
                        <button type="submit" style={{ padding: "8px 16px", borderRadius: 7, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Save Lead</button>
                        <button type="button" onClick={() => setShowCreate(false)} style={{ padding: "8px 14px", borderRadius: 7, border: "1px solid #cbd5e1", background: "#fff", cursor: "pointer" }}>Cancel</button>
                    </div>
                </form>
            )}

            <div style={{ display: "flex", gap: 6, flexWrap: "wrap", marginBottom: 14 }}>
                {["all", ...stages].map((s) => (
                    <button key={s} type="button" onClick={() => setStageFilter(s)} style={{ padding: "6px 12px", borderRadius: 999, border: "1px solid #cbd5e1", background: stageFilter === s ? "#0f766e" : "#fff", color: stageFilter === s ? "#fff" : "#334155", fontSize: 12, fontWeight: 600, textTransform: "capitalize", cursor: "pointer" }}>
                        {s}
                    </button>
                ))}
            </div>

            <div style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, overflow: "hidden" }}>
                <table style={{ width: "100%", borderCollapse: "collapse", fontSize: 13 }}>
                    <thead>
                        <tr style={{ background: "#f8fafc", borderBottom: "1px solid #e2e8f0" }}>
                            {["Company / Contact", "Contact Info", "Stage", "Follow-up", "Expected Value", "Actions"].map((h, i) => (
                                <th key={h} style={{ padding: "11px 14px", textAlign: i >= 4 ? "right" : "left", fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {visible.map((l) => (
                            <tr key={l.id} style={{ borderBottom: "1px solid #f1f5f9" }}>
                                <td style={{ padding: "13px 14px" }}><strong>{l.company_name}</strong>{l.contact_name && <div style={{ fontSize: 11.5, color: "#64748b" }}>{l.contact_name}</div>}</td>
                                <td style={{ padding: "13px 14px", fontSize: 12, color: "#475569" }}>{l.email || "—"}<div>{l.phone || ""}</div></td>
                                <td style={{ padding: "13px 14px" }}>
                                    {canManage ? (
                                        <select value={l.stage} onChange={(e) => void moveStage(l.id, e.target.value)} style={{ padding: "4px 8px", borderRadius: 6, border: "1px solid #cbd5e1", fontSize: 12, textTransform: "capitalize" }}>
                                            {stages.map((s) => <option key={s} value={s}>{s}</option>)}
                                        </select>
                                    ) : l.stage}
                                </td>
                                <td style={{ padding: "13px 14px", whiteSpace: "nowrap" }}>{l.next_follow_up || "—"}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", fontWeight: 600, fontVariantNumeric: "tabular-nums" }}>{l.currency} {fmt(l.expected_value)}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", whiteSpace: "nowrap" }}>
                                    {canManage && !l.customer_id && (
                                        <button type="button" onClick={() => void convert(l.id)} style={{ display: "inline-flex", alignItems: "center", gap: 5, padding: "5px 10px", borderRadius: 6, border: "1px solid #0f766e", background: "#f0fdfa", color: "#0f766e", fontSize: 12, fontWeight: 600, cursor: "pointer", marginRight: 6 }}>
                                            <UserPlus size={13} /> Convert to Customer
                                        </button>
                                    )}
                                    {l.customer_id && <span style={{ fontSize: 11.5, color: "#15803d", fontWeight: 600, marginRight: 8 }}>✓ Customer</span>}
                                    {canManage && <button type="button" onClick={() => void remove(l.id)} style={{ background: "none", border: 0, color: "#dc2626", cursor: "pointer" }}><Trash2 size={14} /></button>}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {visible.length === 0 && <div style={{ textAlign: "center", padding: 34, color: "#64748b" }}>No leads in this stage yet.</div>}
            </div>
        </div>
    );
}
