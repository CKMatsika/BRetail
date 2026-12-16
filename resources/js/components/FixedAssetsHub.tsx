import React, { useState } from "react";
import axios from "axios";
import {
    AlertTriangle,
    Calculator,
    Car,
    Copy,
    FileText,
    Fuel,
    MapPin,
    Plus,
    Trash2,
    Wrench,
    X,
    Sparkles,
} from "lucide-react";
import FleetIntelligencePanel from "./FleetIntelligencePanel";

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
        current_odometer?: number;
        driver_name?: string | null;
        driver_phone?: string | null;
        tracker_imei?: string | null;
        tracking_url?: string;
        last_latitude?: number | null;
        last_longitude?: number | null;
        last_speed_kmh?: number | null;
        last_tracked_at?: string | null;
        alerts: string[];
        fleet_totals?: {
            fuel_cost: number;
            fuel_litres: number;
            tyres_cost: number;
            service_cost: number;
            total_running_cost: number;
        };
        service_summary?: {
            last_service_date: string | null;
            last_service_cost: number;
            last_service_vendor: string | null;
            next_service_date: string | null;
            next_service_odometer: number | null;
            km_to_next_service: number | null;
        } | null;
        branch?: { id: number; name: string } | null;
        maintenance_logs?: {
            id: number;
            service_date: string;
            service_type: string;
            vendor: string | null;
            odometer_reading?: string | null;
            next_service_date?: string | null;
            next_service_odometer?: number | null;
            parts_used?: { part_name: string; brand?: string; part_number?: string; quantity?: number; unit_cost?: number }[] | null;
            cost: string;
            journal_entry_id?: number | null;
            trade_document_id?: number | null;
            notes: string | null;
        }[];
        fuel_logs?: {
            id: number;
            fill_date: string;
            litres: string;
            price_per_litre: string;
            total_cost: string;
            odometer: number | null;
            station: string | null;
            driver_name: string | null;
            payment_method: string;
            journal_entry_id?: number | null;
            trade_document_id?: number | null;
        }[];
        tyres?: {
            id: number;
            position: string;
            tyre_number: string;
            brand: string;
            size: string | null;
            fitted_date: string;
            fitted_odometer: number;
            km_done: number;
            cost: string;
            status: string;
            journal_entry_id?: number | null;
        }[];
        tracking_pings?: {
            id: number;
            source: string;
            latitude: number;
            longitude: number;
            speed_kmh: number | null;
            odometer: number | null;
            notes: string | null;
            recorded_at: string;
        }[];
    }[];
    stats: {
        active_count: number;
        total_cost: number;
        total_nbv: number;
        expiring_alerts: number;
        total_running_cost?: number;
    };
    currency: string;
    lookups: {
        branches: { id: number; name: string }[];
        today: string;
        expense_accounts?: { id: number; code: string; name: string }[];
        payment_accounts?: { id: number; code: string; name: string; is_cash?: boolean }[];
        supplier_bills?: { id: number; number: string; party_name: string; date: string; total: string }[];
        telemetry_webhook_url?: string;
    };
}

const fmt = (v: number | string) =>
    Number(v || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function FixedAssetsHub({ initialData, canManage }: { initialData?: FixedAssetsData; canManage: boolean }) {
    const [data, setData] = useState<FixedAssetsData>(
        initialData ?? {
            assets: [],
            stats: { active_count: 0, total_cost: 0, total_nbv: 0, expiring_alerts: 0 },
            currency: "USD",
            lookups: { branches: [], today: new Date().toISOString().slice(0, 10) },
        },
    );
    const [showCreate, setShowCreate] = useState(false);
    const [showIntel, setShowIntel] = useState(false);
    const [activeId, setActiveId] = useState<number | null>(null);
    const [assetTab, setAssetTab] = useState<"fuel" | "tyres" | "service" | "tracking" | "settings">("service");
    const [notice, setNotice] = useState("");
    const [busyId, setBusyId] = useState<number | null>(null);

    const today = initialData?.lookups.today || new Date().toISOString().slice(0, 10);

    const [form, setForm] = useState({
        name: "",
        category: "vehicle",
        registration_number: "",
        branch_id: String(initialData?.lookups.branches[0]?.id ?? ""),
        purchase_date: today,
        purchase_cost: "",
        salvage_value: "0",
        useful_life_months: "60",
        current_odometer: "0",
        driver_name: "",
        driver_phone: "",
        tracker_imei: "",
        insurance_expiry: "",
        license_expiry: "",
    });

    const [fuelForm, setFuelForm] = useState({
        fill_date: today,
        litres: "",
        total_cost: "",
        odometer: "",
        station: "",
        driver_name: "",
        payment_method: "cash",
        post_to_accounting: true,
        expense_account_id: "",
        payment_account_id: "",
        trade_document_id: "",
    });

    const [tyreForm, setTyreForm] = useState({
        position: "Front Left",
        tyre_number: "",
        brand: "",
        size: "",
        fitted_date: today,
        fitted_odometer: "",
        cost: "",
        post_to_accounting: true,
        expense_account_id: "",
        payment_account_id: "",
        trade_document_id: "",
    });

    const [maint, setMaint] = useState({
        service_date: today,
        service_type: "service",
        vendor: "",
        odometer_reading: "",
        next_service_date: "",
        next_service_odometer: "",
        cost: "",
        post_to_accounting: true,
        expense_account_id: "",
        payment_account_id: "",
        trade_document_id: "",
        notes: "",
    });
    const [parts, setParts] = useState<{ part_name: string; brand: string; quantity: string; unit_cost: string }[]>([
        { part_name: "Oil Filter", brand: "", quantity: "1", unit_cost: "" },
    ]);

    const [editMeta, setEditMeta] = useState({ current_odometer: "", driver_name: "", driver_phone: "", tracker_imei: "" });

    const active = data.assets.find((a) => a.id === activeId) ?? null;

    const openAsset = (a: FixedAssetsData["assets"][number]) => {
        setActiveId(a.id);
        setEditMeta({
            current_odometer: String(a.current_odometer ?? 0),
            driver_name: a.driver_name ?? "",
            driver_phone: a.driver_phone ?? "",
            tracker_imei: a.tracker_imei ?? "",
        });
        setTyreForm((prev) => ({ ...prev, fitted_odometer: String(a.current_odometer ?? 0) }));
    };

    const createAsset = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await axios.post("/assets", form);
        setData(res.data.data);
        setShowCreate(false);
        setForm({ ...form, name: "", registration_number: "", purchase_cost: "", driver_name: "", driver_phone: "", tracker_imei: "" });
        setNotice(res.data.message);
    };

    const updateAssetMeta = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!active) return;
        const res = await axios.patch(`/assets/${active.id}`, {
            current_odometer: Number(editMeta.current_odometer || 0),
            driver_name: editMeta.driver_name || null,
            driver_phone: editMeta.driver_phone || null,
            tracker_imei: editMeta.tracker_imei || null,
        });
        setData(res.data.data);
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

    const addFuel = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!active) return;
        const res = await axios.post(`/assets/${active.id}/fuel`, {
            ...fuelForm,
            odometer: fuelForm.odometer ? Number(fuelForm.odometer) : null,
            expense_account_id: fuelForm.expense_account_id ? Number(fuelForm.expense_account_id) : null,
            payment_account_id: fuelForm.payment_account_id ? Number(fuelForm.payment_account_id) : null,
            trade_document_id: fuelForm.trade_document_id ? Number(fuelForm.trade_document_id) : null,
        });
        setData(res.data.data);
        setFuelForm({ ...fuelForm, litres: "", total_cost: "", station: "", trade_document_id: "" });
        setNotice(res.data.message);
    };

    const addTyre = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!active) return;
        const res = await axios.post(`/assets/${active.id}/tyres`, {
            ...tyreForm,
            fitted_odometer: Number(tyreForm.fitted_odometer || 0),
            cost: Number(tyreForm.cost || 0),
            expense_account_id: tyreForm.expense_account_id ? Number(tyreForm.expense_account_id) : null,
            payment_account_id: tyreForm.payment_account_id ? Number(tyreForm.payment_account_id) : null,
            trade_document_id: tyreForm.trade_document_id ? Number(tyreForm.trade_document_id) : null,
        });
        setData(res.data.data);
        setTyreForm({ ...tyreForm, tyre_number: "", brand: "", size: "", cost: "", trade_document_id: "" });
        setNotice(res.data.message);
    };

    const markTyreStatus = async (tyreId: number, status: string) => {
        const res = await axios.patch(`/assets/tyres/${tyreId}`, {
            status,
            removed_date: status !== "fitted" ? today : null,
            removed_odometer: status !== "fitted" ? (active?.current_odometer ?? 0) : null,
        });
        setData(res.data.data);
        setNotice(res.data.message);
    };

    const addMaintenance = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!active) return;
        const cleanParts = parts
            .filter((p) => p.part_name.trim() !== "")
            .map((p) => ({
                part_name: p.part_name.trim(),
                brand: p.brand.trim() || undefined,
                quantity: Number(p.quantity || 1),
                unit_cost: Number(p.unit_cost || 0),
            }));
        const res = await axios.post(`/assets/${active.id}/maintenance`, {
            ...maint,
            cost: Number(maint.cost || 0),
            next_service_odometer: maint.next_service_odometer ? Number(maint.next_service_odometer) : null,
            parts_used: cleanParts.length ? cleanParts : null,
            expense_account_id: maint.expense_account_id ? Number(maint.expense_account_id) : null,
            payment_account_id: maint.payment_account_id ? Number(maint.payment_account_id) : null,
            trade_document_id: maint.trade_document_id ? Number(maint.trade_document_id) : null,
        });
        setData(res.data.data);
        setMaint({ ...maint, vendor: "", odometer_reading: "", next_service_date: "", next_service_odometer: "", cost: "", trade_document_id: "", notes: "" });
        setParts([{ part_name: "Oil Filter", brand: "", quantity: "1", unit_cost: "" }]);
        setNotice(res.data.message);
    };

    const whatsappTrackHref = (a: FixedAssetsData["assets"][number]) => {
        const phone = (a.driver_phone || "").replace(/\D/g, "");
        const msg = encodeURIComponent(`Hi ${a.driver_name || "Driver"}, please tap this link to share live GPS tracking for ${a.name} (${a.registration_number || a.asset_tag}): ${a.tracking_url}`);
        return phone ? `https://wa.me/${phone}?text=${msg}` : `https://wa.me/?text=${msg}`;
    };

    return (
        <div style={{ maxWidth: 1360 }}>
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", flexWrap: "wrap", gap: 12, marginBottom: 18 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#0f766e" }}>Fixed Assets &amp; Fleet Management</div>
                    <h2 style={{ margin: "4px 0 4px", fontSize: 24, fontWeight: 700, color: "#0f172a" }}>Vehicles, Fuel, Tyres, Service &amp; GPS Tracking</h2>
                    <p style={{ margin: 0, fontSize: 13, color: "#64748b" }}>Single-entry fleet expenses linked to Accounting, tyre mileage tracking, service spare-part brands, per-asset reports, and live GPS tracking.</p>
                </div>
                <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
                    <button type="button" onClick={() => setShowIntel(!showIntel)} style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "9px 14px", borderRadius: 8, border: "1px solid #0f766e", background: showIntel ? "#0f766e" : "#ecfdf5", color: showIntel ? "#fff" : "#0f766e", fontWeight: 600, fontSize: 13, cursor: "pointer" }}>
                        <Sparkles size={15} /> {showIntel ? "Hide Fleet AI & Bonuses" : "Fleet AI, Tyre & Driver Bonuses"}
                    </button>
                    {canManage && (
                        <button type="button" onClick={() => setShowCreate(!showCreate)} style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "9px 16px", borderRadius: 8, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, fontSize: 13, cursor: "pointer" }}>
                            <Plus size={15} /> Register Asset / Vehicle
                        </button>
                    )}
                </div>
            </div>

            {showIntel && <FleetIntelligencePanel canManage={canManage} />}

            {notice && <div style={{ marginBottom: 14, padding: "10px 14px", borderRadius: 8, background: "#ecfdf5", border: "1px solid #a7f3d0", color: "#065f46", fontSize: 13 }}>{notice}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 185px), 1fr))", gap: 12, marginBottom: 18 }}>
                {[
                    { label: "Active Assets", val: String(data.stats.active_count), color: "#0f766e" },
                    { label: "Net Book Value", val: `${data.currency} ${fmt(data.stats.total_nbv)}`, color: "#15803d" },
                    { label: "Total Running Cost", val: `${data.currency} ${fmt(data.stats.total_running_cost ?? 0)}`, color: "#b45309" },
                    { label: "Service / Expiry Alerts", val: String(data.stats.expiring_alerts), color: data.stats.expiring_alerts > 0 ? "#dc2626" : "#64748b" },
                ].map((c) => (
                    <div key={c.label} style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, padding: "14px 16px" }}>
                        <div style={{ fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{c.label}</div>
                        <div style={{ fontSize: 20, fontWeight: 700, color: c.color, marginTop: 4 }}>{c.val}</div>
                    </div>
                ))}
            </div>

            {showCreate && (
                <form onSubmit={createAsset} className="panel" style={{ marginBottom: 18 }}>
                    <h3 style={{ marginTop: 0 }}>Register Asset / Vehicle</h3>
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 170px), 1fr))", gap: 10 }}>
                        <input required placeholder="Vehicle / Asset Name *" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
                        <select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
                            <option value="vehicle">Vehicle / Fleet</option>
                            <option value="machinery">Machinery</option>
                            <option value="equipment">Equipment</option>
                            <option value="it_hardware">IT Hardware</option>
                            <option value="furniture">Furniture</option>
                            <option value="building">Building</option>
                        </select>
                        <input placeholder="Registration Plate (e.g. AEZ-4821)" value={form.registration_number} onChange={(e) => setForm({ ...form, registration_number: e.target.value })} />
                        <select value={form.branch_id} onChange={(e) => setForm({ ...form, branch_id: e.target.value })}>
                            {data.lookups.branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                        </select>
                        <input type="date" required value={form.purchase_date} onChange={(e) => setForm({ ...form, purchase_date: e.target.value })} />
                        <input type="number" step="0.01" required placeholder="Purchase Cost *" value={form.purchase_cost} onChange={(e) => setForm({ ...form, purchase_cost: e.target.value })} />
                        <input type="number" placeholder="Current Odometer (km)" value={form.current_odometer} onChange={(e) => setForm({ ...form, current_odometer: e.target.value })} />
                        <input placeholder="Driver Name" value={form.driver_name} onChange={(e) => setForm({ ...form, driver_name: e.target.value })} />
                        <input placeholder="Driver Phone (+263...)" value={form.driver_phone} onChange={(e) => setForm({ ...form, driver_phone: e.target.value })} />
                        <input placeholder="GPS Tracker IMEI (optional)" value={form.tracker_imei} onChange={(e) => setForm({ ...form, tracker_imei: e.target.value })} />
                        <input type="date" title="Insurance Expiry" value={form.insurance_expiry} onChange={(e) => setForm({ ...form, insurance_expiry: e.target.value })} />
                        <input type="date" title="License Expiry" value={form.license_expiry} onChange={(e) => setForm({ ...form, license_expiry: e.target.value })} />
                    </div>
                    <div style={{ marginTop: 12, display: "flex", gap: 8 }}>
                        <button type="submit" className="btn primary">Save Asset</button>
                        <button type="button" className="btn ghost" onClick={() => setShowCreate(false)}>Cancel</button>
                    </div>
                </form>
            )}

            <section className="panel">
                <div className="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Asset / Vehicle</th>
                                <th>Odometer &amp; Driver</th>
                                <th style={{ textAlign: "right" }}>Running Cost</th>
                                <th style={{ textAlign: "right" }}>Net Book Value</th>
                                <th>Alerts</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {data.assets.length ? data.assets.map((a) => (
                                <tr key={a.id}>
                                    <td>
                                        <strong>{a.asset_tag}</strong> — {a.name}
                                        <div className="muted" style={{ fontSize: 12 }}>{a.registration_number || a.category} · {a.branch?.name || "—"}</div>
                                    </td>
                                    <td>
                                        <div><strong>{(a.current_odometer ?? 0).toLocaleString()} km</strong></div>
                                        <div className="muted" style={{ fontSize: 12 }}>{a.driver_name || "Unassigned"} {a.driver_phone ? `(${a.driver_phone})` : ""}</div>
                                    </td>
                                    <td style={{ textAlign: "right" }}>
                                        <strong>{a.currency} {fmt(a.fleet_totals?.total_running_cost ?? 0)}</strong>
                                        <div className="muted" style={{ fontSize: 11 }}>
                                            Fuel {fmt(a.fleet_totals?.fuel_cost ?? 0)} · Tyres {fmt(a.fleet_totals?.tyres_cost ?? 0)} · Svc {fmt(a.fleet_totals?.service_cost ?? 0)}
                                        </div>
                                    </td>
                                    <td style={{ textAlign: "right" }}>{a.currency} {fmt(a.net_book_value)}</td>
                                    <td>
                                        {a.alerts.length > 0 ? (
                                            <span style={{ display: "inline-flex", alignItems: "center", gap: 4, color: "#dc2626", fontSize: 12, fontWeight: 600 }}>
                                                <AlertTriangle size={13} /> {a.alerts.join(", ")}
                                            </span>
                                        ) : <span className="muted">OK</span>}
                                    </td>
                                    <td style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                                        <button className="btn primary" onClick={() => openAsset(a)}>
                                            <Car size={14} /> Manage Fleet
                                        </button>
                                        <a className="btn ghost" href={`/assets/${a.id}/report-pdf`} target="_blank" rel="noreferrer">
                                            <FileText size={14} /> Report PDF
                                        </a>
                                    </td>
                                </tr>
                            )) : (
                                <tr><td colSpan={6} className="muted">No assets or vehicles registered yet.</td></tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </section>

            {/* VEHICLE / ASSET TABBED MANAGEMENT PANEL */}
            {active && (
                <section className="panel" style={{ marginTop: 18, border: "2px solid #0f766e" }}>
                    <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 10, marginBottom: 12 }}>
                        <div>
                            <h3 style={{ margin: 0 }}>{active.asset_tag} — {active.name} {active.registration_number ? `(${active.registration_number})` : ""}</h3>
                            <div className="muted" style={{ fontSize: 12 }}>
                                Odometer: <strong>{(active.current_odometer ?? 0).toLocaleString()} km</strong> · Driver: {active.driver_name || "Unassigned"} {active.driver_phone ? `· ${active.driver_phone}` : ""}
                            </div>
                        </div>
                        <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
                            <a className="btn primary" href={`/assets/${active.id}/report-pdf`} target="_blank" rel="noreferrer">
                                <FileText size={14} /> Per-Asset Report PDF
                            </a>
                            <button className="btn ghost" onClick={() => setActiveId(null)}><X size={15} /> Close</button>
                        </div>
                    </div>

                    {/* Sub-Tabs: Fuel | Tyres | Service & Parts | Live Tracking | Settings */}
                    <div style={{ display: "flex", gap: 8, flexWrap: "wrap", borderBottom: "1px solid #e2e8f0", paddingBottom: 10, marginBottom: 14 }}>
                        <button className={`btn ${assetTab === "fuel" ? "primary" : "ghost"}`} onClick={() => setAssetTab("fuel")}>
                            <Fuel size={14} /> Fuel ({active.fuel_logs?.length ?? 0})
                        </button>
                        <button className={`btn ${assetTab === "tyres" ? "primary" : "ghost"}`} onClick={() => setAssetTab("tyres")}>
                            Tyres ({active.tyres?.length ?? 0})
                        </button>
                        <button className={`btn ${assetTab === "service" ? "primary" : "ghost"}`} onClick={() => setAssetTab("service")}>
                            <Wrench size={14} /> Service &amp; Repairs ({active.maintenance_logs?.length ?? 0})
                        </button>
                        <button className={`btn ${assetTab === "tracking" ? "primary" : "ghost"}`} onClick={() => setAssetTab("tracking")}>
                            <MapPin size={14} /> Live GPS Tracking
                        </button>
                        <button className={`btn ${assetTab === "settings" ? "primary" : "ghost"}`} onClick={() => setAssetTab("settings")}>
                            <Calculator size={14} /> Odometer &amp; Depreciation
                        </button>
                    </div>

                    {/* TAB 1: FUEL */}
                    {assetTab === "fuel" && (
                        <>
                            {canManage && (
                                <form onSubmit={addFuel} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 155px), 1fr))", gap: 8, marginBottom: 14 }}>
                                    <input type="date" required value={fuelForm.fill_date} onChange={(e) => setFuelForm({ ...fuelForm, fill_date: e.target.value })} />
                                    <input required type="number" step="0.01" placeholder="Litres *" value={fuelForm.litres} onChange={(e) => setFuelForm({ ...fuelForm, litres: e.target.value })} />
                                    <input required type="number" step="0.01" placeholder="Total Cost *" value={fuelForm.total_cost} onChange={(e) => setFuelForm({ ...fuelForm, total_cost: e.target.value })} />
                                    <input type="number" placeholder="Odometer (km)" value={fuelForm.odometer} onChange={(e) => setFuelForm({ ...fuelForm, odometer: e.target.value })} />
                                    <input placeholder="Station (e.g. Zuva, Puma)" value={fuelForm.station} onChange={(e) => setFuelForm({ ...fuelForm, station: e.target.value })} />
                                    <select value={fuelForm.trade_document_id} onChange={(e) => setFuelForm({ ...fuelForm, trade_document_id: e.target.value, post_to_accounting: !e.target.value })}>
                                        <option value="">Captured Here (Not via Bill)</option>
                                        {(data.lookups.supplier_bills || []).map((b) => <option key={b.id} value={b.id}>Link Bill {b.number} ({fmt(b.total)})</option>)}
                                    </select>
                                    {!fuelForm.trade_document_id && (
                                        <>
                                            <label style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 12 }}>
                                                <input type="checkbox" checked={fuelForm.post_to_accounting} onChange={(e) => setFuelForm({ ...fuelForm, post_to_accounting: e.target.checked })} />
                                                Post to Accounting GL
                                            </label>
                                            {fuelForm.post_to_accounting && (
                                                <>
                                                    <select value={fuelForm.expense_account_id} onChange={(e) => setFuelForm({ ...fuelForm, expense_account_id: e.target.value })}>
                                                        <option value="">Default: Fuel &amp; Oil Expense</option>
                                                        {(data.lookups.expense_accounts || []).map((a) => <option key={a.id} value={a.id}>{a.code} — {a.name}</option>)}
                                                    </select>
                                                    <select value={fuelForm.payment_account_id} onChange={(e) => setFuelForm({ ...fuelForm, payment_account_id: e.target.value })}>
                                                        <option value="">Default: Cash on Hand</option>
                                                        {(data.lookups.payment_accounts || []).map((a) => <option key={a.id} value={a.id}>{a.code} — {a.name}</option>)}
                                                    </select>
                                                </>
                                            )}
                                        </>
                                    )}
                                    <button type="submit" className="btn primary"><Plus size={14} /> Log Fuel</button>
                                </form>
                            )}
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Date</th><th>Station</th><th>Odometer</th><th style={{ textAlign: "right" }}>Litres</th><th style={{ textAlign: "right" }}>Cost</th><th>Accounting Link</th></tr></thead>
                                    <tbody>
                                        {active.fuel_logs?.length ? active.fuel_logs.map((f) => (
                                            <tr key={f.id}>
                                                <td>{f.fill_date}</td>
                                                <td>{f.station || "—"}</td>
                                                <td>{f.odometer ? `${f.odometer.toLocaleString()} km` : "—"}</td>
                                                <td style={{ textAlign: "right" }}>{fmt(f.litres)} L</td>
                                                <td style={{ textAlign: "right", fontWeight: 600 }}>{active.currency} {fmt(f.total_cost)}</td>
                                                <td>{f.journal_entry_id ? `GL Journal #${f.journal_entry_id}` : f.trade_document_id ? `Supplier Bill #${f.trade_document_id}` : "Log only"}</td>
                                            </tr>
                                        )) : <tr><td colSpan={6} className="muted">No fuel logs recorded yet.</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}

                    {/* TAB 2: TYRES (SERIAL #, BRAND, FITTED DATE & MILEAGE DONE) */}
                    {assetTab === "tyres" && (
                        <>
                            {canManage && (
                                <form onSubmit={addTyre} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 155px), 1fr))", gap: 8, marginBottom: 14 }}>
                                    <select value={tyreForm.position} onChange={(e) => setTyreForm({ ...tyreForm, position: e.target.value })}>
                                        <option>Front Left</option>
                                        <option>Front Right</option>
                                        <option>Rear Left</option>
                                        <option>Rear Right</option>
                                        <option>Rear Left Inner</option>
                                        <option>Rear Left Outer</option>
                                        <option>Rear Right Inner</option>
                                        <option>Rear Right Outer</option>
                                        <option>Spare</option>
                                    </select>
                                    <input required placeholder="Tyre # / Serial / DOT *" value={tyreForm.tyre_number} onChange={(e) => setTyreForm({ ...tyreForm, tyre_number: e.target.value })} />
                                    <input required placeholder="Brand (e.g. Dunlop, Michelin) *" value={tyreForm.brand} onChange={(e) => setTyreForm({ ...tyreForm, brand: e.target.value })} />
                                    <input placeholder="Size (e.g. 265/65R17)" value={tyreForm.size} onChange={(e) => setTyreForm({ ...tyreForm, size: e.target.value })} />
                                    <input type="date" required value={tyreForm.fitted_date} onChange={(e) => setTyreForm({ ...tyreForm, fitted_date: e.target.value })} />
                                    <input required type="number" placeholder="Fitted Odometer (km) *" value={tyreForm.fitted_odometer} onChange={(e) => setTyreForm({ ...tyreForm, fitted_odometer: e.target.value })} />
                                    <input type="number" step="0.01" placeholder="Tyre Cost" value={tyreForm.cost} onChange={(e) => setTyreForm({ ...tyreForm, cost: e.target.value })} />
                                    <label style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 12 }}>
                                        <input type="checkbox" checked={tyreForm.post_to_accounting} onChange={(e) => setTyreForm({ ...tyreForm, post_to_accounting: e.target.checked })} />
                                        Post to Repairs &amp; Maint GL
                                    </label>
                                    <button type="submit" className="btn primary"><Plus size={14} /> Fit Tyre</button>
                                </form>
                            )}
                            <div className="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Position</th>
                                            <th>Tyre # / Serial</th>
                                            <th>Brand &amp; Size</th>
                                            <th>Fitted Date</th>
                                            <th style={{ textAlign: "right" }}>Fitted Odo</th>
                                            <th style={{ textAlign: "right" }}>Mileage Done</th>
                                            <th style={{ textAlign: "right" }}>Cost</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {active.tyres?.length ? active.tyres.map((t) => (
                                            <tr key={t.id}>
                                                <td><strong>{t.position}</strong></td>
                                                <td style={{ fontFamily: "monospace" }}>{t.tyre_number}</td>
                                                <td>{t.brand} {t.size || ""}</td>
                                                <td>{t.fitted_date}</td>
                                                <td style={{ textAlign: "right" }}>{t.fitted_odometer.toLocaleString()} km</td>
                                                <td style={{ textAlign: "right", fontWeight: 700, color: "#0f766e" }}>{t.km_done.toLocaleString()} km</td>
                                                <td style={{ textAlign: "right" }}>{active.currency} {fmt(t.cost)}</td>
                                                <td>
                                                    {canManage ? (
                                                        <select value={t.status} onChange={(e) => markTyreStatus(t.id, e.target.value)}>
                                                            <option value="fitted">Fitted</option>
                                                            <option value="rotated">Rotated</option>
                                                            <option value="replaced">Replaced</option>
                                                            <option value="damaged">Damaged</option>
                                                        </select>
                                                    ) : t.status}
                                                </td>
                                            </tr>
                                        )) : <tr><td colSpan={8} className="muted">No tyres fitted/recorded yet.</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}

                    {/* TAB 3: SERVICE, REPAIRS & SPARE PARTS BRANDS */}
                    {assetTab === "service" && (
                        <>
                            {active.service_summary && (
                                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 180px), 1fr))", gap: 10, marginBottom: 14, padding: 12, background: "#f8fafc", borderRadius: 8, border: "1px solid #e2e8f0" }}>
                                    <div><div className="muted" style={{ fontSize: 11 }}>Last Service Date</div><strong>{active.service_summary.last_service_date || "—"}</strong></div>
                                    <div><div className="muted" style={{ fontSize: 11 }}>Last Service Cost</div><strong>{active.currency} {fmt(active.service_summary.last_service_cost)}</strong></div>
                                    <div><div className="muted" style={{ fontSize: 11 }}>Next Service Date</div><strong>{active.service_summary.next_service_date || "—"}</strong></div>
                                    <div><div className="muted" style={{ fontSize: 11 }}>Next Service Odometer</div><strong>{active.service_summary.next_service_odometer ? `${active.service_summary.next_service_odometer.toLocaleString()} km` : "—"}</strong></div>
                                </div>
                            )}

                            {canManage && (
                                <form onSubmit={addMaintenance} style={{ marginBottom: 16, padding: 12, border: "1px solid #e2e8f0", borderRadius: 8 }}>
                                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 155px), 1fr))", gap: 8 }}>
                                        <input type="date" required value={maint.service_date} onChange={(e) => setMaint({ ...maint, service_date: e.target.value })} />
                                        <select value={maint.service_type} onChange={(e) => setMaint({ ...maint, service_type: e.target.value })}>
                                            <option value="service">Scheduled Service</option>
                                            <option value="repair">Repair / Breakdown</option>
                                            <option value="inspection">Inspection / VID</option>
                                            <option value="insurance_renewal">Insurance Renewal</option>
                                            <option value="license_renewal">License Renewal</option>
                                        </select>
                                        <input placeholder="Garage / Vendor" value={maint.vendor} onChange={(e) => setMaint({ ...maint, vendor: e.target.value })} />
                                        <input placeholder="Odometer (km)" value={maint.odometer_reading} onChange={(e) => setMaint({ ...maint, odometer_reading: e.target.value })} />
                                        <input type="number" step="0.01" placeholder="Total Cost *" value={maint.cost} onChange={(e) => setMaint({ ...maint, cost: e.target.value })} />
                                        <input type="date" title="Next Service Due Date" value={maint.next_service_date} onChange={(e) => setMaint({ ...maint, next_service_date: e.target.value })} />
                                        <input type="number" placeholder="Next Service Odo (km)" value={maint.next_service_odometer} onChange={(e) => setMaint({ ...maint, next_service_odometer: e.target.value })} />
                                        <select value={maint.trade_document_id} onChange={(e) => setMaint({ ...maint, trade_document_id: e.target.value, post_to_accounting: !e.target.value })}>
                                            <option value="">Captured Here (Not via Bill)</option>
                                            {(data.lookups.supplier_bills || []).map((b) => <option key={b.id} value={b.id}>Link Bill {b.number} ({fmt(b.total)})</option>)}
                                        </select>
                                        {!maint.trade_document_id && (
                                            <>
                                                <label style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 12 }}>
                                                    <input type="checkbox" checked={maint.post_to_accounting} onChange={(e) => setMaint({ ...maint, post_to_accounting: e.target.checked })} />
                                                    Post to Accounting GL
                                                </label>
                                                {maint.post_to_accounting && (
                                                    <>
                                                        <select value={maint.expense_account_id} onChange={(e) => setMaint({ ...maint, expense_account_id: e.target.value })}>
                                                            <option value="">Default: Repairs &amp; Maintenance</option>
                                                            {(data.lookups.expense_accounts || []).map((a) => <option key={a.id} value={a.id}>{a.code} — {a.name}</option>)}
                                                        </select>
                                                        <select value={maint.payment_account_id} onChange={(e) => setMaint({ ...maint, payment_account_id: e.target.value })}>
                                                            <option value="">Default: Cash on Hand</option>
                                                            {(data.lookups.payment_accounts || []).map((a) => <option key={a.id} value={a.id}>{a.code} — {a.name}</option>)}
                                                        </select>
                                                    </>
                                                )}
                                            </>
                                        )}
                                    </div>

                                    {/* Spare Parts & Brands Builder */}
                                    <div style={{ marginTop: 10 }}>
                                        <div style={{ fontSize: 12, fontWeight: 600, marginBottom: 6 }}>Spare Parts &amp; Consumables Used (Filters, Engine Oil Brand, Pads, etc.)</div>
                                        {parts.map((pt, idx) => (
                                            <div key={idx} style={{ display: "flex", gap: 6, flexWrap: "wrap", marginBottom: 6 }}>
                                                <input style={{ flex: "1 1 140px" }} placeholder="Part (e.g. Oil Filter, Engine Oil 15W40)" value={pt.part_name} onChange={(e) => setParts(parts.map((x, i) => i === idx ? { ...x, part_name: e.target.value } : x))} />
                                                <input style={{ flex: "1 1 120px" }} placeholder="Brand (e.g. Bosch, Castrol, Fram)" value={pt.brand} onChange={(e) => setParts(parts.map((x, i) => i === idx ? { ...x, brand: e.target.value } : x))} />
                                                <input style={{ width: 70 }} type="number" step="0.1" placeholder="Qty" value={pt.quantity} onChange={(e) => setParts(parts.map((x, i) => i === idx ? { ...x, quantity: e.target.value } : x))} />
                                                <input style={{ width: 95 }} type="number" step="0.01" placeholder="Unit Cost" value={pt.unit_cost} onChange={(e) => setParts(parts.map((x, i) => i === idx ? { ...x, unit_cost: e.target.value } : x))} />
                                                {parts.length > 1 && <button type="button" className="btn ghost" onClick={() => setParts(parts.filter((_, i) => i !== idx))}><Trash2 size={13} /></button>}
                                            </div>
                                        ))}
                                        <button type="button" className="btn ghost" onClick={() => setParts([...parts, { part_name: "", brand: "", quantity: "1", unit_cost: "" }])}>
                                            <Plus size={13} /> Add Another Part
                                        </button>
                                    </div>

                                    <div style={{ marginTop: 10 }}>
                                        <button type="submit" className="btn primary"><Plus size={14} /> Save Service / Repair Record</button>
                                    </div>
                                </form>
                            )}

                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Date</th><th>Type &amp; Garage</th><th>Odometer &amp; Next Due</th><th>Spare Parts &amp; Brands</th><th style={{ textAlign: "right" }}>Cost</th><th>GL / Bill</th></tr></thead>
                                    <tbody>
                                        {active.maintenance_logs?.length ? active.maintenance_logs.map((m) => (
                                            <tr key={m.id}>
                                                <td>{m.service_date}</td>
                                                <td><strong>{m.service_type}</strong><div className="muted" style={{ fontSize: 12 }}>{m.vendor || "—"}</div></td>
                                                <td>
                                                    <div>{m.odometer_reading || "—"}</div>
                                                    <div className="muted" style={{ fontSize: 11 }}>Next: {m.next_service_date || "—"} {m.next_service_odometer ? `(${m.next_service_odometer.toLocaleString()} km)` : ""}</div>
                                                </td>
                                                <td>
                                                    {m.parts_used?.length ? m.parts_used.map((pt, i) => (
                                                        <div key={i} style={{ fontSize: 12 }}>&bull; {pt.part_name} {pt.brand ? <strong>({pt.brand})</strong> : ""} {pt.quantity ? `x${pt.quantity}` : ""}</div>
                                                    )) : <span className="muted">{m.notes || "—"}</span>}
                                                </td>
                                                <td style={{ textAlign: "right", fontWeight: 600 }}>{active.currency} {fmt(m.cost)}</td>
                                                <td>{m.journal_entry_id ? `GL #${m.journal_entry_id}` : m.trade_document_id ? `Bill #${m.trade_document_id}` : "Log"}</td>
                                            </tr>
                                        )) : <tr><td colSpan={6} className="muted">No service records yet.</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}

                    {/* TAB 4: LIVE GPS TRACKING (DRIVER PHONE LINK + TELEMATICS WEBHOOK) */}
                    {assetTab === "tracking" && (
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 290px), 1fr))", gap: 16 }}>
                            <div>
                                <h4 style={{ marginTop: 0 }}>1. Driver Smartphone Live Tracking (Zero Hardware)</h4>
                                <p className="muted" style={{ fontSize: 12 }}>Send this unique link to {active.driver_name || "the driver"} via WhatsApp. When they tap <strong>Start Live GPS Tracking</strong>, their phone streams live coordinates straight to this map.</p>
                                <div style={{ display: "flex", gap: 8, flexWrap: "wrap", marginBottom: 12 }}>
                                    <a className="btn primary" href={whatsappTrackHref(active)} target="_blank" rel="noreferrer">Send Link via WhatsApp</a>
                                    <button className="btn ghost" onClick={() => { navigator.clipboard?.writeText(active.tracking_url || ""); setNotice("Tracking link copied."); }}>
                                        <Copy size={14} /> Copy Link
                                    </button>
                                </div>

                                <h4>2. Hardware GPS Telematics Webhook (Traccar / Teltonika)</h4>
                                <p className="muted" style={{ fontSize: 12 }}>
                                    Point your GPS tracker server to <code>{data.lookups.telemetry_webhook_url}</code> with IMEI <code>{active.tracker_imei || "(set IMEI in Settings tab)"}</code>.
                                </p>

                                <div className="table-wrap" style={{ marginTop: 10 }}>
                                    <table>
                                        <thead><tr><th>Time</th><th>Source</th><th>Coords</th><th>Speed</th></tr></thead>
                                        <tbody>
                                            {active.tracking_pings?.length ? active.tracking_pings.map((pg) => (
                                                <tr key={pg.id}>
                                                    <td style={{ fontSize: 12 }}>{new Date(pg.recorded_at).toLocaleString()}</td>
                                                    <td>{pg.source}</td>
                                                    <td style={{ fontFamily: "monospace", fontSize: 11 }}>{pg.latitude.toFixed(5)}, {pg.longitude.toFixed(5)}</td>
                                                    <td>{pg.speed_kmh ?? 0} km/h</td>
                                                </tr>
                                            )) : <tr><td colSpan={4} className="muted">No GPS pings received yet.</td></tr>}
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div>
                                <h4 style={{ marginTop: 0 }}>Live Vehicle Map (OpenStreetMap)</h4>
                                {active.last_latitude && active.last_longitude ? (
                                    <>
                                        <div className="muted" style={{ fontSize: 12, marginBottom: 6 }}>
                                            Last seen: {active.last_tracked_at ? new Date(active.last_tracked_at).toLocaleString() : "—"} · Speed: {active.last_speed_kmh ?? 0} km/h
                                        </div>
                                        <iframe
                                            title="Vehicle Live Location"
                                            style={{ width: "100%", height: 320, border: "1px solid #cbd5e1", borderRadius: 8 }}
                                            src={`https://www.openstreetmap.org/export/embed.html?bbox=${active.last_longitude - 0.015}%2C${active.last_latitude - 0.015}%2C${active.last_longitude + 0.015}%2C${active.last_latitude + 0.015}&layer=mapnik&marker=${active.last_latitude}%2C${active.last_longitude}`}
                                        />
                                    </>
                                ) : (
                                    <div style={{ padding: 24, textAlign: "center", background: "#f8fafc", border: "1px dashed #cbd5e1", borderRadius: 8 }} className="muted">
                                        Waiting for first GPS ping from driver smartphone or hardware telematics device.
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    {/* TAB 5: ODOMETER, DRIVER, IMEI & DEPRECIATION */}
                    {assetTab === "settings" && (
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 260px), 1fr))", gap: 16 }}>
                            {canManage && (
                                <form onSubmit={updateAssetMeta} style={{ display: "grid", gap: 8 }}>
                                    <h4 style={{ marginTop: 0 }}>Update Vehicle Odometer, Driver &amp; Tracker IMEI</h4>
                                    <input type="number" placeholder="Current Odometer (km)" value={editMeta.current_odometer} onChange={(e) => setEditMeta({ ...editMeta, current_odometer: e.target.value })} />
                                    <input placeholder="Driver Name" value={editMeta.driver_name} onChange={(e) => setEditMeta({ ...editMeta, driver_name: e.target.value })} />
                                    <input placeholder="Driver Phone (+263...)" value={editMeta.driver_phone} onChange={(e) => setEditMeta({ ...editMeta, driver_phone: e.target.value })} />
                                    <input placeholder="GPS Tracker IMEI" value={editMeta.tracker_imei} onChange={(e) => setEditMeta({ ...editMeta, tracker_imei: e.target.value })} />
                                    <button type="submit" className="btn primary">Save Vehicle Settings</button>
                                </form>
                            )}
                            <div>
                                <h4 style={{ marginTop: 0 }}>Monthly Depreciation Journal</h4>
                                <p className="muted" style={{ fontSize: 13 }}>
                                    Purchase Cost: <strong>{active.currency} {fmt(active.purchase_cost)}</strong> · Monthly Depreciation: <strong>{active.currency} {fmt(active.monthly_depreciation)}</strong> · Net Book Value: <strong>{active.currency} {fmt(active.net_book_value)}</strong>
                                </p>
                                {canManage && (
                                    <button className="btn primary" disabled={busyId === active.id} onClick={() => postDepreciation(active.id)}>
                                        <Calculator size={14} /> Post Monthly Depreciation to GL
                                    </button>
                                )}
                            </div>
                        </div>
                    )}
                </section>
            )}
        </div>
    );
}
