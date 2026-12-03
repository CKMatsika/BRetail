import React, { useState } from "react";
import axios from "axios";
import { AlertTriangle, Calculator, Car, Plus, Wrench, X } from "lucide-react";

export interface FixedAssetsData {
    assets: {
        id: number;
        asset_tag: string;
        name: string;
        category: string;
        registration_number: string | null;
        purchase_date: string;
        purchase_cost: string;
        salvage_value: string;
        useful_life_months: number;
        accumulated_depreciation: string;
        net_book_value: number;
        monthly_depreciation: number;
        currency: string;
        status: string;
        insurance_expiry: string | null;
        license_expiry: string | null;
        alerts: string[];
        branch?: { id: number; name: string } | null;
        maintenance_logs?: { id: number; service_date: string; service_type: string; vendor: string | null; cost: string; notes: string | null }[];
    }[];
    stats: { active_count: number; total_cost: number; total_nbv: number; expiring_alerts: number };
    currency: string;
    lookups: { branches: { id: number; name: string }[]; today: string };
}

const fmt = (v: number | string) => Number(v || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function FixedAssetsHub({ initialData, canManage }: { initialData?: FixedAssetsData; canManage: boolean }) {
    const [data, setData] = useState<FixedAssetsData>(
        initialData ?? { assets: [], stats: { active_count: 0, total_cost: 0, total_nbv: 0, expiring_alerts: 0 }, currency: "USD", lookups: { branches: [], today: new Date().toISOString().slice(0, 10) } },
    );
    const [showCreate, setShowCreate] = useState(false);
    const [activeId, setActiveId] = useState<number | null>(null);
    const [notice, setNotice] = useState("");
    const [busyId, setBusyId] = useState<number | null>(null);
    const [form, setForm] = useState({
        name: "",
        category: "vehicle",
        registration_number: "",
        branch_id: String(initialData?.lookups.branches[0]?.id ?? ""),
        purchase_date: initialData?.lookups.today || new Date().toISOString().slice(0, 10),
        purchase_cost: "",
        salvage_value: "0",
        useful_life_months: "60",
        insurance_expiry: "",
        license_expiry: "",
    });
    const [maint, setMaint] = useState({ service_date: initialData?.lookups.today || new Date().toISOString().slice(0, 10), service_type: "service", vendor: "", odometer_reading: "", cost: "0", notes: "" });

    const active = data.assets.find((a) => a.id === activeId) ?? null;

    const createAsset = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await axios.post("/assets", form);
        setData(res.data.data);
        setShowCreate(false);
        setForm({ ...form, name: "", registration_number: "", purchase_cost: "" });
        setNotice(res.data.message);
    };

    const postDepreciation = async (id: number) => {
        setBusyId(id);
        try {
            const res = await axios.post(`/assets/${id}/depreciate`);
            setData(res.data.data);
            setNotice(res.data.message);
        } catch (err: any) {
            setNotice(err.response?.data?.message || "Could not post depreciation.");
        } finally {
            setBusyId(null);
        }
    };

    const addMaintenance = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!active) return;
        const res = await axios.post(`/assets/${active.id}/maintenance`, maint);
        setData(res.data.data);
        setMaint({ ...maint, vendor: "", odometer_reading: "", cost: "0", notes: "" });
        setNotice(res.data.message);
    };

    return (
        <div style={{ maxWidth: 1360 }}>
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", flexWrap: "wrap", gap: 12, marginBottom: 18 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#0f766e" }}>Fixed Assets & Fleet</div>
                    <h2 style={{ margin: "4px 0 4px", fontSize: 25, fontWeight: 700, color: "#0f172a" }}>Asset & Vehicle Register</h2>
                    <p style={{ margin: 0, fontSize: 13, color: "#64748b" }}>Track vehicles & machinery, insurance/license expiry alerts, maintenance logs, and post monthly depreciation straight to Accounting.</p>
                </div>
                {canManage && (
                    <button type="button" onClick={() => setShowCreate(!showCreate)} style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "9px 16px", borderRadius: 8, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, fontSize: 13, cursor: "pointer" }}>
                        <Plus size={15} /> Register Asset
                    </button>
                )}
            </div>

            {notice && <div style={{ marginBottom: 14, padding: "10px 14px", borderRadius: 8, background: "#ecfdf5", border: "1px solid #a7f3d0", color: "#065f46", fontSize: 13 }}>{notice}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(190px, 1fr))", gap: 12, marginBottom: 18 }}>
                {[
                    { label: "Active Assets", val: String(data.stats.active_count), color: "#0f766e" },
                    { label: "Original Cost", val: `${data.currency} ${fmt(data.stats.total_cost)}`, color: "#0f172a" },
                    { label: "Net Book Value", val: `${data.currency} ${fmt(data.stats.total_nbv)}`, color: "#15803d" },
                    { label: "Expiry Alerts", val: String(data.stats.expiring_alerts), color: data.stats.expiring_alerts > 0 ? "#dc2626" : "#64748b" },
                ].map((c) => (
                    <div key={c.label} style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, padding: "14px 16px" }}>
                        <div style={{ fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{c.label}</div>
                        <div style={{ fontSize: 21, fontWeight: 700, color: c.color, marginTop: 4 }}>{c.val}</div>
                    </div>
                ))}
            </div>

            {showCreate && (
                <form onSubmit={createAsset} style={{ background: "#fff", border: "1px solid #cbd5e1", borderRadius: 10, padding: 18, marginBottom: 18, display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(190px, 1fr))", gap: 12 }}>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Asset / Vehicle Name *<input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="e.g. Isuzu KB250 Truck" style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Category<select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}>{["vehicle", "machinery", "equipment", "it_hardware", "furniture", "building"].map((c) => <option key={c} value={c}>{c.replace("_", " ")}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Reg / Plate #<input value={form.registration_number} onChange={(e) => setForm({ ...form, registration_number: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Branch *<select required value={form.branch_id} onChange={(e) => setForm({ ...form, branch_id: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}>{data.lookups.branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Purchase Date *<input type="date" required value={form.purchase_date} onChange={(e) => setForm({ ...form, purchase_date: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Purchase Cost *<input type="number" step="0.01" required value={form.purchase_cost} onChange={(e) => setForm({ ...form, purchase_cost: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Useful Life (Months)<input type="number" required value={form.useful_life_months} onChange={(e) => setForm({ ...form, useful_life_months: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Insurance Expiry<input type="date" value={form.insurance_expiry} onChange={(e) => setForm({ ...form, insurance_expiry: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>License / ZINARA Expiry<input type="date" value={form.license_expiry} onChange={(e) => setForm({ ...form, license_expiry: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <div style={{ gridColumn: "1 / -1", display: "flex", gap: 8 }}>
                        <button type="submit" style={{ padding: "8px 16px", borderRadius: 7, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Save Asset</button>
                        <button type="button" onClick={() => setShowCreate(false)} style={{ padding: "8px 14px", borderRadius: 7, border: "1px solid #cbd5e1", background: "#fff", cursor: "pointer" }}>Cancel</button>
                    </div>
                </form>
            )}

            <div style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, overflow: "hidden" }}>
                <table style={{ width: "100%", borderCollapse: "collapse", fontSize: 13 }}>
                    <thead>
                        <tr style={{ background: "#f8fafc", borderBottom: "1px solid #e2e8f0" }}>
                            {["Asset", "Category / Alerts", "Cost", "Net Book Value", "Monthly Dep.", "Actions"].map((h, i) => (
                                <th key={h} style={{ padding: "11px 14px", textAlign: i >= 2 ? "right" : "left", fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {data.assets.map((a) => (
                            <tr key={a.id} style={{ borderBottom: "1px solid #f1f5f9" }}>
                                <td style={{ padding: "13px 14px" }}><strong>{a.asset_tag} · {a.name}</strong><div style={{ fontSize: 11.5, color: "#64748b" }}>{a.registration_number || a.branch?.name}</div></td>
                                <td style={{ padding: "13px 14px" }}>
                                    <span style={{ textTransform: "capitalize" }}>{a.category.replace("_", " ")}</span>
                                    {a.alerts.map((al) => <div key={al} style={{ fontSize: 11, color: "#dc2626", fontWeight: 600, display: "flex", alignItems: "center", gap: 4, marginTop: 2 }}><AlertTriangle size={11} /> {al}</div>)}
                                </td>
                                <td style={{ padding: "13px 14px", textAlign: "right", fontVariantNumeric: "tabular-nums" }}>{a.currency} {fmt(a.purchase_cost)}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", fontWeight: 700, fontVariantNumeric: "tabular-nums" }}>{a.currency} {fmt(a.net_book_value)}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", fontVariantNumeric: "tabular-nums" }}>{a.currency} {fmt(a.monthly_depreciation)}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", whiteSpace: "nowrap" }}>
                                    {canManage && (
                                        <>
                                            <button type="button" disabled={busyId === a.id} onClick={() => void postDepreciation(a.id)} style={{ display: "inline-flex", alignItems: "center", gap: 4, padding: "5px 10px", borderRadius: 6, border: 0, background: "#0f766e", color: "#fff", fontSize: 12, fontWeight: 600, cursor: "pointer", marginRight: 6 }}>
                                                <Calculator size={12} /> {busyId === a.id ? "Posting…" : "Post Dep."}
                                            </button>
                                            <button type="button" onClick={() => setActiveId(a.id)} style={{ display: "inline-flex", alignItems: "center", gap: 4, padding: "5px 10px", borderRadius: 6, border: "1px solid #cbd5e1", background: "#fff", fontSize: 12, fontWeight: 600, cursor: "pointer" }}>
                                                <Wrench size={12} /> Service
                                            </button>
                                        </>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {data.assets.length === 0 && <div style={{ textAlign: "center", padding: 36, color: "#64748b" }}><Car size={26} style={{ margin: "0 auto 8px", opacity: 0.4 }} /><div>No fixed assets or vehicles registered yet.</div></div>}
            </div>

            {active && (
                <div style={{ position: "fixed", inset: 0, zIndex: 9990, background: "rgba(15,23,42,0.55)", display: "flex", alignItems: "center", justifyContent: "center", padding: 16 }}>
                    <div style={{ width: "100%", maxWidth: 660, maxHeight: "88vh", background: "#fff", borderRadius: 12, overflow: "hidden", display: "flex", flexDirection: "column" }}>
                        <div style={{ padding: "14px 18px", borderBottom: "1px solid #e2e8f0", display: "flex", justifyContent: "space-between", alignItems: "center", background: "#f8fafc" }}>
                            <strong>Service Log · {active.asset_tag} ({active.name})</strong>
                            <button type="button" onClick={() => setActiveId(null)} style={{ border: "1px solid #cbd5e1", background: "#fff", borderRadius: 6, width: 30, height: 30, display: "grid", placeItems: "center", cursor: "pointer" }}><X size={15} /></button>
                        </div>
                        <div style={{ padding: 18, overflowY: "auto" }}>
                            <form onSubmit={addMaintenance} style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 8, marginBottom: 16, padding: 12, background: "#f8fafc", borderRadius: 8 }}>
                                <input type="date" required value={maint.service_date} onChange={(e) => setMaint({ ...maint, service_date: e.target.value })} style={{ padding: 7, border: "1px solid #cbd5e1", borderRadius: 6 }} />
                                <select value={maint.service_type} onChange={(e) => setMaint({ ...maint, service_type: e.target.value })} style={{ padding: 7, border: "1px solid #cbd5e1", borderRadius: 6 }}>{["service", "repair", "inspection", "insurance_renewal", "license_renewal"].map((s) => <option key={s} value={s}>{s.replace("_", " ")}</option>)}</select>
                                <input placeholder="Vendor / Garage" value={maint.vendor} onChange={(e) => setMaint({ ...maint, vendor: e.target.value })} style={{ padding: 7, border: "1px solid #cbd5e1", borderRadius: 6 }} />
                                <input type="number" step="0.01" placeholder="Cost" value={maint.cost} onChange={(e) => setMaint({ ...maint, cost: e.target.value })} style={{ padding: 7, border: "1px solid #cbd5e1", borderRadius: 6 }} />
                                <input placeholder="Notes / Mileage" value={maint.notes} onChange={(e) => setMaint({ ...maint, notes: e.target.value })} style={{ gridColumn: "1 / -1", padding: 7, border: "1px solid #cbd5e1", borderRadius: 6 }} />
                                <button type="submit" style={{ gridColumn: "1 / -1", padding: 8, borderRadius: 6, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Log Service Entry</button>
                            </form>
                            {(active.maintenance_logs ?? []).map((m) => (
                                <div key={m.id} style={{ padding: "9px 0", borderBottom: "1px solid #f1f5f9", fontSize: 13, display: "flex", justifyContent: "space-between" }}>
                                    <div><strong style={{ textTransform: "capitalize" }}>{m.service_type.replace("_", " ")}</strong> · {m.vendor || "Internal"}<div style={{ fontSize: 11.5, color: "#64748b" }}>{m.service_date} · {m.notes || ""}</div></div>
                                    <strong>{active.currency} {fmt(m.cost)}</strong>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
