import React, { useState } from "react";
import { Truck, Boxes, CheckCircle2, Plus, Award, ShieldCheck } from "lucide-react";

export type FreightData = {
    portal_slug?: string;
    transporter_app_url?: string;
    summary: {
        verified_transporters: number;
        pending_transporters: number;
        open_loads: number;
        in_transit_loads: number;
        delivered_loads: number;
        total_freight_spend_usd: number;
        active_3pl_storage: number;
    };
    transporters: Array<any>;
    loads: Array<any>;
    storage_bookings: Array<any>;
    options: { cargo_categories: Record<string, string> };
    permissions: { can_manage: boolean };
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function LogisticsFreightHub({ initialData }: { initialData?: FreightData }) {
    const [data, setData] = useState<FreightData | null>(initialData ?? null);
    const [tab, setTab] = useState<"loads" | "transporters" | "storage">("loads");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const [loadForm, setLoadForm] = useState({
        cargo_category: "agri_inputs",
        cargo_description: "",
        origin: "Harare Depot",
        destination: "Karoi Depot",
        required_truck_type: "30MT Flatbed",
        quantity: "30",
        unit: "MT",
        target_rate_usd: "1200",
    });

    const [trnForm, setTrnForm] = useState({
        company_name: "",
        contact_name: "",
        phone: "",
        git_policy_number: "",
        zera_hazmat_permit: "",
        fleet_types: "30MT Flatbed, Fuel Tanker",
        truck_count: "3",
        pin: "1234",
    });

    const [storForm, setStorForm] = useState({
        client_name: "",
        cargo_description: "",
        quantity: "50",
        unit: "MT",
        rate_per_unit_day_usd: "0.50",
    });

    const post = async (url: string, body: any, okMsg: string) => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fetch(url, {
                method: "POST",
                headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
                body: JSON.stringify(body),
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) { setError(json.message || "Action failed."); return null; }
            if (json.dashboard) setData(json.dashboard);
            setNotice(okMsg);
            return json;
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <section className="panel"><p className="muted">Loading Logistics &amp; Load Exchange…</p></section>;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            <section className="panel" style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: "0.75rem", borderLeft: "4px solid #0d5c46" }}>
                <div>
                    <strong style={{ display: "flex", alignItems: "center", gap: 8 }}><Truck size={20} /> Direct Load Exchange &amp; 3PL Warehousing (Zero Middlemen)</strong>
                    <div className="muted" style={{ fontSize: "0.85rem" }}>
                        Transporter Mobile Bidding App (Installable PWA): <code>{data.transporter_app_url}</code>
                    </div>
                </div>
                {data.transporter_app_url && (
                    <div style={{ display: "flex", gap: 8 }}>
                        <button className="secondary" onClick={() => { navigator.clipboard?.writeText(data.transporter_app_url || ""); setNotice("Transporter App link copied!"); }}>Copy App Link</button>
                        <a className="primary" href={data.transporter_app_url} target="_blank" rel="noreferrer" style={{ textDecoration: "none", padding: "0.5rem 0.9rem", borderRadius: 6 }}>Open Transporter App</a>
                    </div>
                )}
            </section>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            <div className="stats-grid">
                <section className="stat-card"><div><span>Open Loads for Bidding</span><Truck size={18} /></div><strong>{data.summary.open_loads}</strong><small>{data.summary.in_transit_loads} awarded/in-transit · {data.summary.delivered_loads} delivered</small></section>
                <section className="stat-card"><div><span>Verified Transporters</span><ShieldCheck size={18} /></div><strong>{data.summary.verified_transporters}</strong><small>{data.summary.pending_transporters} awaiting verification</small></section>
                <section className="stat-card"><div><span>Delivered Freight Spend</span><Award size={18} /></div><strong>${data.summary.total_freight_spend_usd.toLocaleString()}</strong><small>Auto-posted to GL on POD</small></section>
                <section className="stat-card"><div><span>Active 3PL Warehouse Lots</span><Boxes size={18} /></div><strong>{data.summary.active_3pl_storage}</strong><small>Daily/MT storage billing</small></section>
            </div>

            <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap" }}>
                {([["loads", "1. Direct Load Board & Bids"], ["transporters", "2. Verified Transporters"], ["storage", "3. 3PL Warehousing Storage"]] as const).map(([k, l]) => (
                    <button key={k} className={tab === k ? "primary" : "secondary"} onClick={() => setTab(k)}>{l}</button>
                ))}
            </div>

            {tab === "loads" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    {data.permissions.can_manage && (
                        <section className="panel">
                            <h2>Post New Load to Verified Transporters</h2>
                            <form onSubmit={(e) => { e.preventDefault(); post("/freight/loads", { ...loadForm, quantity: Number(loadForm.quantity), target_rate_usd: Number(loadForm.target_rate_usd) }, "Load published to Transporter App!"); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", marginTop: "0.75rem", alignItems: "end" }}>
                                <label className="field">Cargo Type<select value={loadForm.cargo_category} onChange={(e) => setLoadForm({ ...loadForm, cargo_category: e.target.value })}>{Object.entries(data.options.cargo_categories).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                                <label className="field">Description<input required value={loadForm.cargo_description} onChange={(e) => setLoadForm({ ...loadForm, cargo_description: e.target.value })} placeholder="e.g. 30MT Compound C Fertiliser" /></label>
                                <label className="field">Origin<input required value={loadForm.origin} onChange={(e) => setLoadForm({ ...loadForm, origin: e.target.value })} /></label>
                                <label className="field">Destination<input required value={loadForm.destination} onChange={(e) => setLoadForm({ ...loadForm, destination: e.target.value })} /></label>
                                <label className="field">Truck Type<input value={loadForm.required_truck_type} onChange={(e) => setLoadForm({ ...loadForm, required_truck_type: e.target.value })} /></label>
                                <label className="field">Qty<input type="number" step="0.1" required value={loadForm.quantity} onChange={(e) => setLoadForm({ ...loadForm, quantity: e.target.value })} /></label>
                                <label className="field">Target Offer (USD)<input type="number" required value={loadForm.target_rate_usd} onChange={(e) => setLoadForm({ ...loadForm, target_rate_usd: e.target.value })} /></label>
                                <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Post Load</button>
                            </form>
                        </section>
                    )}

                    <section className="panel">
                        <h2>Load Board, Direct Bids &amp; POD Fulfilment</h2>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Load # &amp; Route</th><th>Cargo</th><th>Target / Agreed</th><th>Transporter Bids / Awarded</th><th>Status</th><th>Action</th></tr></thead>
                                <tbody>
                                    {data.loads.map((l) => (
                                        <tr key={l.id}>
                                            <td><strong>{l.load_number}</strong><small style={{ display: "block" }}>{l.origin} &rarr; {l.destination}</small></td>
                                            <td>{l.cargo_description}<small style={{ display: "block" }}>{l.quantity} {l.unit} · {l.required_truck_type}</small></td>
                                            <td>Target: ${l.target_rate_usd}{l.agreed_rate_usd ? <strong style={{ display: "block", color: "#065f46" }}>Agreed: ${l.agreed_rate_usd}</strong> : null}</td>
                                            <td>
                                                {l.awarded_transporter_name ? (
                                                    <span><strong>{l.awarded_transporter_name}</strong> ({l.assigned_truck_reg})</span>
                                                ) : l.bids.length === 0 ? (
                                                    <span className="muted">No bids yet</span>
                                                ) : (
                                                    l.bids.map((b: any) => (
                                                        <div key={b.id} style={{ display: "flex", gap: 6, alignItems: "center", marginBottom: 4 }}>
                                                            <span><strong>{b.transporter_name}</strong>: ${b.bid_amount_usd} ({b.truck_reg})</span>
                                                            {data.permissions.can_manage && l.status === "open_for_bids" && (
                                                                <button className="primary" style={{ padding: "3px 8px", fontSize: 11 }} onClick={() => post(`/freight/bids/${b.id}/award`, {}, "Load awarded to transporter!")}>Award</button>
                                                            )}
                                                        </div>
                                                    ))
                                                )}
                                            </td>
                                            <td><span className="soft-badge">{l.status.replace("_", " ").toUpperCase()}</span></td>
                                            <td>
                                                {data.permissions.can_manage && ["awarded", "loading", "in_transit"].includes(l.status) && (
                                                    <button className="secondary" onClick={() => post(`/freight/loads/${l.id}/fulfilment`, { status: "delivered", pod_reference: `POD-${l.load_number}` }, "POD confirmed & posted to GL!")}>
                                                        <CheckCircle2 size={14} /> Confirm POD
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "transporters" && (
                <section className="panel">
                    <h2>Verified Transporter Directory (GIT &amp; ZERA Hazmat Screened)</h2>
                    {data.permissions.can_manage && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/freight/transporters", { ...trnForm, truck_count: Number(trnForm.truck_count), verification_status: "verified" }, "Transporter onboarded & verified."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Company Name<input required value={trnForm.company_name} onChange={(e) => setTrnForm({ ...trnForm, company_name: e.target.value })} /></label>
                            <label className="field">Contact<input required value={trnForm.contact_name} onChange={(e) => setTrnForm({ ...trnForm, contact_name: e.target.value })} /></label>
                            <label className="field">Phone<input required value={trnForm.phone} onChange={(e) => setTrnForm({ ...trnForm, phone: e.target.value })} /></label>
                            <label className="field">GIT Policy #<input value={trnForm.git_policy_number} onChange={(e) => setTrnForm({ ...trnForm, git_policy_number: e.target.value })} /></label>
                            <label className="field">ZERA Hazmat<input value={trnForm.zera_hazmat_permit} onChange={(e) => setTrnForm({ ...trnForm, zera_hazmat_permit: e.target.value })} /></label>
                            <label className="field">App PIN<input value={trnForm.pin} onChange={(e) => setTrnForm({ ...trnForm, pin: e.target.value })} maxLength={6} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Add Transporter</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Code &amp; Company</th><th>Contact &amp; Fleet</th><th>GIT / ZERA Permit</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody>
                                {data.transporters.map((t) => (
                                    <tr key={t.id}>
                                        <td><strong>{t.transporter_code}</strong> — {t.company_name}</td>
                                        <td>{t.contact_name} ({t.phone}) · {t.truck_count} trucks</td>
                                        <td>GIT: {t.git_policy_number || "—"} · ZERA: {t.zera_hazmat_permit || "—"}</td>
                                        <td><span className="soft-badge">{t.verification_status.toUpperCase()}</span></td>
                                        <td>
                                            {data.permissions.can_manage && t.verification_status !== "verified" && (
                                                <button className="primary" onClick={() => post(`/freight/transporters/${t.id}/verify`, { status: "verified" }, "Transporter verified!")}>Verify</button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "storage" && (
                <section className="panel">
                    <h2>3PL Client Warehouse Storage &amp; Handling</h2>
                    {data.permissions.can_manage && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/freight/storage", { ...storForm, quantity: Number(storForm.quantity), rate_per_unit_day_usd: Number(storForm.rate_per_unit_day_usd) }, "3PL storage lot recorded."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Client<input required value={storForm.client_name} onChange={(e) => setStorForm({ ...storForm, client_name: e.target.value })} /></label>
                            <label className="field">Cargo<input required value={storForm.cargo_description} onChange={(e) => setStorForm({ ...storForm, cargo_description: e.target.value })} /></label>
                            <label className="field">Qty<input type="number" step="0.1" required value={storForm.quantity} onChange={(e) => setStorForm({ ...storForm, quantity: e.target.value })} /></label>
                            <label className="field">Rate ($/unit/day)<input type="number" step="0.01" value={storForm.rate_per_unit_day_usd} onChange={(e) => setStorForm({ ...storForm, rate_per_unit_day_usd: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Check-In Cargo</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Booking #</th><th>Client</th><th>Cargo &amp; Qty</th><th>Check-In</th><th>Charge USD</th><th>Status</th></tr></thead>
                            <tbody>
                                {data.storage_bookings.map((s) => (
                                    <tr key={s.id}><td><strong>{s.booking_number}</strong></td><td>{s.client_name}</td><td>{s.cargo_description} ({s.quantity} {s.unit})</td><td>{s.check_in_date}</td><td><strong>${s.total_charge_usd}</strong></td><td><span className="soft-badge">{s.status}</span></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </div>
    );
}
