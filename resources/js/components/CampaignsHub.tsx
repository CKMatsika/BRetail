import React, { useState } from "react";
import axios from "axios";
import { ExternalLink, Megaphone, Plus, Send, Trash2 } from "lucide-react";

export interface CampaignsData {
    campaigns: {
        id: number;
        name: string;
        channel: string;
        audience: string;
        subject: string | null;
        message: string;
        status: string;
        recipients_count: number;
        sent_count: number;
        sent_at: string | null;
    }[];
    stats: { total_campaigns: number; sent_campaigns: number; total_messages_sent: number; reachable_customers: number };
    segments: { all_customers: number; loyalty_enrolled: number; with_email: number; with_phone: number };
}

export default function CampaignsHub({ initialData, canManage }: { initialData?: CampaignsData; canManage: boolean }) {
    const [data, setData] = useState<CampaignsData>(
        initialData ?? {
            campaigns: [],
            stats: { total_campaigns: 0, sent_campaigns: 0, total_messages_sent: 0, reachable_customers: 0 },
            segments: { all_customers: 0, loyalty_enrolled: 0, with_email: 0, with_phone: 0 },
        },
    );
    const [showCreate, setShowCreate] = useState(false);
    const [notice, setNotice] = useState("");
    const [waLinks, setWaLinks] = useState<{ customer_id: number; name: string; phone: string; url: string }[]>([]);
    const [form, setForm] = useState({
        name: "",
        channel: "both",
        audience: "all_customers",
        subject: "",
        message: "Hello {name}, we have a special seasonal offer for you!",
    });

    const createCampaign = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await axios.post("/campaigns", form);
        setData(res.data.data);
        setShowCreate(false);
        setForm({ ...form, name: "", subject: "" });
        setNotice(res.data.message);
    };

    const dispatchCampaign = async (id: number) => {
        const res = await axios.post(`/campaigns/${id}/dispatch`);
        setData(res.data.data);
        setWaLinks(res.data.whatsapp_links ?? []);
        setNotice(res.data.message);
    };

    const remove = async (id: number) => {
        const res = await axios.delete(`/campaigns/${id}`);
        setData(res.data.data);
    };

    return (
        <div style={{ maxWidth: 1360 }}>
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", flexWrap: "wrap", gap: 12, marginBottom: 18 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#0f766e" }}>WhatsApp & Email Campaigns</div>
                    <h2 style={{ margin: "4px 0 4px", fontSize: 25, fontWeight: 700, color: "#0f172a" }}>Customer Broadcasts</h2>
                    <p style={{ margin: 0, fontSize: 13, color: "#64748b" }}>Send targeted promotions, announcements, or reminders to your Customer & Loyalty segments via Email and WhatsApp.</p>
                </div>
                {canManage && (
                    <button type="button" onClick={() => setShowCreate(!showCreate)} style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "9px 16px", borderRadius: 8, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, fontSize: 13, cursor: "pointer" }}>
                        <Plus size={15} /> New Campaign
                    </button>
                )}
            </div>

            {notice && <div style={{ marginBottom: 14, padding: "10px 14px", borderRadius: 8, background: "#ecfdf5", border: "1px solid #a7f3d0", color: "#065f46", fontSize: 13 }}>{notice}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(175px, 1fr))", gap: 12, marginBottom: 18 }}>
                {[
                    { label: "All Customers", val: data.segments.all_customers, color: "#0f172a" },
                    { label: "Loyalty Enrolled", val: data.segments.loyalty_enrolled, color: "#0f766e" },
                    { label: "With Email", val: data.segments.with_email, color: "#2563eb" },
                    { label: "With WhatsApp / Phone", val: data.segments.with_phone, color: "#15803d" },
                ].map((c) => (
                    <div key={c.label} style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, padding: "14px 16px" }}>
                        <div style={{ fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{c.label}</div>
                        <div style={{ fontSize: 22, fontWeight: 700, color: c.color, marginTop: 4 }}>{c.val}</div>
                    </div>
                ))}
            </div>

            {showCreate && (
                <form onSubmit={createCampaign} style={{ background: "#fff", border: "1px solid #cbd5e1", borderRadius: 10, padding: 18, marginBottom: 18, display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(220px, 1fr))", gap: 12 }}>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Campaign Name *<input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="e.g. Festive Promo 2026" style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Channel<select value={form.channel} onChange={(e) => setForm({ ...form, channel: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}><option value="both">Email & WhatsApp</option><option value="email">Email Only</option><option value="whatsapp">WhatsApp Only</option></select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Target Segment<select value={form.audience} onChange={(e) => setForm({ ...form, audience: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}><option value="all_customers">All Customers ({data.segments.all_customers})</option><option value="loyalty_enrolled">Loyalty Members ({data.segments.loyalty_enrolled})</option><option value="with_email">With Email ({data.segments.with_email})</option><option value="with_phone">With Phone ({data.segments.with_phone})</option></select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Email Subject<input value={form.subject} onChange={(e) => setForm({ ...form, subject: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600, gridColumn: "1 / -1" }}>Message (use {"{name}"} to personalize) *<textarea required rows={3} value={form.message} onChange={(e) => setForm({ ...form, message: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4, fontFamily: "inherit" }} /></label>
                    <div style={{ gridColumn: "1 / -1", display: "flex", gap: 8 }}>
                        <button type="submit" style={{ padding: "8px 16px", borderRadius: 7, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Save Campaign</button>
                        <button type="button" onClick={() => setShowCreate(false)} style={{ padding: "8px 14px", borderRadius: 7, border: "1px solid #cbd5e1", background: "#fff", cursor: "pointer" }}>Cancel</button>
                    </div>
                </form>
            )}

            {waLinks.length > 0 && (
                <div style={{ background: "#f0fdf4", border: "1px solid #86efac", borderRadius: 10, padding: 16, marginBottom: 18 }}>
                    <div style={{ fontWeight: 700, color: "#166534", marginBottom: 8 }}>WhatsApp Broadcast Queue ({waLinks.length} recipients)</div>
                    <div style={{ display: "flex", flexWrap: "wrap", gap: 8 }}>
                        {waLinks.map((w) => (
                            <a key={w.customer_id} href={w.url} target="_blank" rel="noreferrer" style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "6px 12px", borderRadius: 6, background: "#25D366", color: "#fff", fontSize: 12, fontWeight: 600, textDecoration: "none" }}>
                                {w.name} ({w.phone}) <ExternalLink size={12} />
                            </a>
                        ))}
                    </div>
                </div>
            )}

            <div style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, overflow: "hidden" }}>
                <table style={{ width: "100%", borderCollapse: "collapse", fontSize: 13 }}>
                    <thead>
                        <tr style={{ background: "#f8fafc", borderBottom: "1px solid #e2e8f0" }}>
                            {["Campaign", "Channel", "Segment", "Status", "Sent", "Actions"].map((h, i) => (
                                <th key={h} style={{ padding: "11px 14px", textAlign: i === 5 ? "right" : "left", fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {data.campaigns.map((c) => (
                            <tr key={c.id} style={{ borderBottom: "1px solid #f1f5f9" }}>
                                <td style={{ padding: "13px 14px" }}><strong>{c.name}</strong><div style={{ fontSize: 11.5, color: "#64748b" }}>{c.subject}</div></td>
                                <td style={{ padding: "13px 14px", textTransform: "capitalize" }}>{c.channel}</td>
                                <td style={{ padding: "13px 14px", textTransform: "capitalize" }}>{c.audience.replace("_", " ")}</td>
                                <td style={{ padding: "13px 14px" }}><span style={{ padding: "3px 10px", borderRadius: 999, fontSize: 11.5, fontWeight: 600, background: c.status === "sent" ? "#dcfce7" : "#f1f5f9", color: c.status === "sent" ? "#15803d" : "#475569", textTransform: "capitalize" }}>{c.status}</span></td>
                                <td style={{ padding: "13px 14px" }}>{c.sent_count} / {c.recipients_count}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", whiteSpace: "nowrap" }}>
                                    {canManage && (
                                        <>
                                            <button type="button" onClick={() => void dispatchCampaign(c.id)} style={{ display: "inline-flex", alignItems: "center", gap: 5, padding: "5px 11px", borderRadius: 6, border: 0, background: "#0f766e", color: "#fff", fontSize: 12, fontWeight: 600, cursor: "pointer", marginRight: 6 }}>
                                                <Send size={12} /> Send / Generate Links
                                            </button>
                                            <button type="button" onClick={() => void remove(c.id)} style={{ background: "none", border: 0, color: "#dc2626", cursor: "pointer" }}><Trash2 size={14} /></button>
                                        </>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {data.campaigns.length === 0 && <div style={{ textAlign: "center", padding: 36, color: "#64748b" }}><Megaphone size={26} style={{ margin: "0 auto 8px", opacity: 0.4 }} /><div>No campaigns created yet.</div></div>}
            </div>
        </div>
    );
}
