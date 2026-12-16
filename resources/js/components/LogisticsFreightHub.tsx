import React, { useState } from "react";
import { Truck, Boxes, CheckCircle2, Plus, Award, ShieldCheck, Download, AlertTriangle, Printer, BarChart3 } from "lucide-react";
import TeamChatHub from "./TeamChatHub";

export type FreightData = {
    portal_slug?: string;
    transporter_app_url?: string;
    telemetry_webhook_url?: string;
    summary: {
        verified_transporters: number;
        pending_transporters: number;
        open_loads: number;
        in_transit_loads: number;
        delivered_loads: number;
        total_freight_spend_usd: number;
        active_3pl_storage: number;
        total_demurrage_usd?: number;
        zimra_detained_loads?: number;
        total_pod_payable_usd?: number;
        fuel_theft_alerts?: number;
    };
    transporters: Array<any>;
    loads: Array<any>;
    storage_bookings: Array<any>;
    clearing_records?: Array<any>;
    settlement_items?: Array<any>;
    trip_expenses?: Array<any>;
    telemetry_logs?: Array<any>;
    options: { cargo_categories: Record<string, string> };
    permissions: { can_manage: boolean };
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function LogisticsFreightHub({ initialData }: { initialData?: FreightData }) {
    const [data, setData] = useState<FreightData | null>(initialData ?? null);
    const [tab, setTab] = useState<"loads" | "clearing" | "settlements" | "expenses_telemetry" | "pnl" | "transporters" | "storage" | "chat">("loads");
    const [pnlRange, setPnlRange] = useState({
        from: `${new Date().getFullYear()}-01-01`,
        to: `${new Date().getFullYear()}-12-31`,
    });
    const [pnlData, setPnlData] = useState<any>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const [loadForm, setLoadForm] = useState({
        client_name: "",
        cargo_category: "agri_inputs",
        cargo_description: "",
        origin: "Harare Depot",
        destination: "Karoi Depot",
        required_truck_type: "30MT Flatbed",
        quantity: "30",
        unit: "MT",
        target_rate_usd: "1200",
        client_billing_rate_usd: "1650",
        is_own_fleet: false,
        assigned_truck_reg: "",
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

    const [clearForm, setClearForm] = useState({
        load_id: "",
        border_post: "Beitbridge",
        clearing_agency_name: "",
        asycuda_entry_number: "",
        paperwork_stage: "entry_lodged",
        zimra_duty_usd: "0",
        zimra_import_vat_usd: "0",
        clearing_agency_fee_usd: "250",
        border_arrival_date: new Date().toISOString().slice(0, 10),
        border_exit_date: "",
        free_standing_days: "2",
        demurrage_rate_per_day_usd: "250",
        inspection_notes: "",
    });

    const [settleForm, setSettleForm] = useState({
        load_id: "",
        entry_type: "loading_advance_cash",
        amount_usd: "",
        fuel_litres: "",
        payment_channel: "bank_eft",
        payout_reference: "",
        notes: "",
    });

    const [expForm, setExpForm] = useState({
        load_id: "",
        category: "border_runner",
        description: "",
        amount_usd: "",
        paid_to: "",
    });

    const [telForm, setTelForm] = useState({
        truck_reg: "",
        tracker_vendor: "teltonika",
        speed_kmh: "0",
        ignition_on: false,
        previous_fuel_litres: "600",
        current_fuel_litres: "520",
        expected_refill_litres: "",
    });

    const loadPnl = async (from = pnlRange.from, to = pnlRange.to) => {
        setBusy(true);
        try {
            const res = await fetch(`/freight/pnl?from=${from}&to=${to}`, {
                headers: { Accept: "application/json" },
            });
            if (res.ok) setPnlData(await res.json());
        } finally {
            setBusy(false);
        }
    };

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
                {([
                    ["loads", "1. Load Board & Bids"],
                    ["clearing", "2. ZIMRA Clearing & Demurrage"],
                    ["settlements", "3. Split Settlements & Payouts"],
                    ["expenses_telemetry", "4. Trip Expenses & Anti-Theft GPS"],
                    ["pnl", "5. Per-Load & Per-Truck P&L"],
                    ["transporters", "6. Verified Transporters"],
                    ["storage", "7. 3PL Storage"],
                    ["chat", "8. Team & Driver Chat"],
                ] as const).map(([k, l]) => (
                    <button key={k} className={tab === k ? "primary" : "secondary"} onClick={() => { setTab(k); if (k === "pnl") loadPnl(); }}>{l}</button>
                ))}
            </div>

            {tab === "loads" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    {data.permissions.can_manage && (
                        <section className="panel">
                            <h2>Post New Load to Verified Transporters</h2>
                            <form onSubmit={(e) => { e.preventDefault(); post("/freight/loads", { ...loadForm, quantity: Number(loadForm.quantity), target_rate_usd: Number(loadForm.target_rate_usd), client_billing_rate_usd: Number(loadForm.client_billing_rate_usd || 0) }, "Load published!"); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(155px, 1fr))", gap: "0.75rem", marginTop: "0.75rem", alignItems: "end" }}>
                                <label className="field">Client / Shipper<input value={loadForm.client_name} onChange={(e) => setLoadForm({ ...loadForm, client_name: e.target.value })} placeholder="e.g. CBZ Agro-Yield" /></label>
                                <label className="field">Cargo Type<select value={loadForm.cargo_category} onChange={(e) => setLoadForm({ ...loadForm, cargo_category: e.target.value })}>{Object.entries(data.options.cargo_categories).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                                <label className="field">Description<input required value={loadForm.cargo_description} onChange={(e) => setLoadForm({ ...loadForm, cargo_description: e.target.value })} placeholder="e.g. 30MT Compound C Fertiliser" /></label>
                                <label className="field">Origin<input required value={loadForm.origin} onChange={(e) => setLoadForm({ ...loadForm, origin: e.target.value })} /></label>
                                <label className="field">Destination<input required value={loadForm.destination} onChange={(e) => setLoadForm({ ...loadForm, destination: e.target.value })} /></label>
                                <label className="field">Qty<input type="number" step="0.1" required value={loadForm.quantity} onChange={(e) => setLoadForm({ ...loadForm, quantity: e.target.value })} /></label>
                                <label className="field">Client Billing ($)<input type="number" value={loadForm.client_billing_rate_usd} onChange={(e) => setLoadForm({ ...loadForm, client_billing_rate_usd: e.target.value })} /></label>
                                <label className="field">Transporter Offer ($)<input type="number" required value={loadForm.target_rate_usd} onChange={(e) => setLoadForm({ ...loadForm, target_rate_usd: e.target.value })} /></label>
                                <label className="field">Own Truck Reg (optional)<input value={loadForm.assigned_truck_reg} onChange={(e) => setLoadForm({ ...loadForm, assigned_truck_reg: e.target.value, is_own_fleet: e.target.value.trim() !== "" })} placeholder="Leave blank for bidding" /></label>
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

            {tab === "clearing" && (
                <section className="panel">
                    <h2>Cross-Border Clearing Agencies, ZIMRA Inspection &amp; Demurrage</h2>
                    {data.permissions.can_manage && data.loads.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/freight/clearing", { ...clearForm, load_id: Number(clearForm.load_id || data.loads[0]?.id), zimra_duty_usd: Number(clearForm.zimra_duty_usd || 0), zimra_import_vat_usd: Number(clearForm.zimra_import_vat_usd || 0), clearing_agency_fee_usd: Number(clearForm.clearing_agency_fee_usd || 0), free_standing_days: Number(clearForm.free_standing_days || 2), demurrage_rate_per_day_usd: Number(clearForm.demurrage_rate_per_day_usd || 250) }, "Border clearing & demurrage record saved."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Load<select value={clearForm.load_id || String(data.loads[0]?.id ?? "")} onChange={(e) => setClearForm({ ...clearForm, load_id: e.target.value })}>{data.loads.map((l) => <option key={l.id} value={l.id}>{l.load_number} — {l.origin} → {l.destination}</option>)}</select></label>
                            <label className="field">Border Post<select value={clearForm.border_post} onChange={(e) => setClearForm({ ...clearForm, border_post: e.target.value })}><option>Beitbridge</option><option>Forbes / Machipanda</option><option>Chirundu</option><option>Plumtree</option><option>Nyamapanda</option></select></label>
                            <label className="field">Clearing Agency<input required value={clearForm.clearing_agency_name} onChange={(e) => setClearForm({ ...clearForm, clearing_agency_name: e.target.value })} placeholder="e.g. Manica / Freight World" /></label>
                            <label className="field">ASYCUDA Entry #<input value={clearForm.asycuda_entry_number} onChange={(e) => setClearForm({ ...clearForm, asycuda_entry_number: e.target.value })} /></label>
                            <label className="field">Paperwork / ZIMRA Stage<select value={clearForm.paperwork_stage} onChange={(e) => setClearForm({ ...clearForm, paperwork_stage: e.target.value })}><option value="docs_sent">Docs Sent to Agent</option><option value="entry_lodged">ASYCUDA Entry Lodged</option><option value="duty_paid">Duty &amp; VAT Paid</option><option value="zimra_inspection">ZIMRA Physical Inspection</option><option value="condemned_detained">ZIMRA Condemned / Detained</option><option value="release_issued">ZIMRA Release Order</option><option value="crossed_border">Crossed Border</option></select></label>
                            <label className="field">ZIMRA Duty ($)<input type="number" step="0.01" value={clearForm.zimra_duty_usd} onChange={(e) => setClearForm({ ...clearForm, zimra_duty_usd: e.target.value })} /></label>
                            <label className="field">Agency Fee ($)<input type="number" step="0.01" value={clearForm.clearing_agency_fee_usd} onChange={(e) => setClearForm({ ...clearForm, clearing_agency_fee_usd: e.target.value })} /></label>
                            <label className="field">Arrival Date<input type="date" value={clearForm.border_arrival_date} onChange={(e) => setClearForm({ ...clearForm, border_arrival_date: e.target.value })} /></label>
                            <label className="field">Exit Date<input type="date" value={clearForm.border_exit_date} onChange={(e) => setClearForm({ ...clearForm, border_exit_date: e.target.value })} /></label>
                            <label className="field">Demurrage $/day<input type="number" value={clearForm.demurrage_rate_per_day_usd} onChange={(e) => setClearForm({ ...clearForm, demurrage_rate_per_day_usd: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Log Clearance</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Load &amp; Border</th><th>Clearing Agency / ASYCUDA</th><th>Stage &amp; Inspection</th><th>Duty + Fee</th><th>Demurrage</th></tr></thead>
                            <tbody>
                                {(data.clearing_records ?? []).map((c) => (
                                    <tr key={c.id}>
                                        <td><strong>{c.load_number}</strong> · {c.border_post}</td>
                                        <td>{c.clearing_agency_name}<small style={{ display: "block" }}>{c.asycuda_entry_number || "Pending entry"}</small></td>
                                        <td><span className="soft-badge" style={c.zimra_condemned_detained ? { background: "#fee2e2", color: "#991b1b" } : undefined}>{c.paperwork_stage.replace("_", " ").toUpperCase()}</span></td>
                                        <td>${(Number(c.zimra_duty_usd) + Number(c.zimra_import_vat_usd) + Number(c.clearing_agency_fee_usd)).toFixed(2)}</td>
                                        <td><strong>${c.total_demurrage_usd}</strong> ({c.billable_demurrage_days}d)</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "settlements" && (
                <section className="panel">
                    <div className="section-heading">
                        <div>
                            <h2>Split Transporter Settlement (Loading Advance + Fuel Advance + POD Balance)</h2>
                            <p className="muted">Direct-to-company corporate bank EFT &amp; Fuel Vouchers — eliminates raw-cash-to-driver risk.</p>
                        </div>
                        <a className="primary" href="/freight/payouts/export-csv" style={{ display: "inline-flex", alignItems: "center", gap: 6, textDecoration: "none", padding: "0.5rem 0.9rem", borderRadius: 6 }}>
                            <Download size={15} /> Export Bank / EcoCash Payout CSV
                        </a>
                    </div>
                    {data.permissions.can_manage && data.loads.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/freight/settlements", { ...settleForm, load_id: Number(settleForm.load_id || data.loads[0]?.id), amount_usd: Number(settleForm.amount_usd), fuel_litres: settleForm.fuel_litres ? Number(settleForm.fuel_litres) : undefined }, "Settlement entry posted to Live GL."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Load<select value={settleForm.load_id || String(data.loads[0]?.id ?? "")} onChange={(e) => setSettleForm({ ...settleForm, load_id: e.target.value })}>{data.loads.map((l) => <option key={l.id} value={l.id}>{l.load_number} (POD Bal: ${l.net_pod_balance_usd})</option>)}</select></label>
                            <label className="field">Settlement Type<select value={settleForm.entry_type} onChange={(e) => setSettleForm({ ...settleForm, entry_type: e.target.value })}><option value="loading_advance_cash">Loading Advance (Bank/EcoCash)</option><option value="fuel_advance_voucher">Fuel Advance Voucher (Part-Fuel)</option><option value="pod_balance_payout">Final POD Balance Payout</option><option value="short_delivery_claim">Short-Delivery / Damage Claim</option><option value="demurrage_credit">Approved Demurrage Credit</option></select></label>
                            <label className="field">Amount (USD)<input type="number" step="0.01" required value={settleForm.amount_usd} onChange={(e) => setSettleForm({ ...settleForm, amount_usd: e.target.value })} /></label>
                            <label className="field">Fuel Litres (if Fuel Adv)<input type="number" step="0.1" value={settleForm.fuel_litres} onChange={(e) => setSettleForm({ ...settleForm, fuel_litres: e.target.value })} /></label>
                            <label className="field">Channel<select value={settleForm.payment_channel} onChange={(e) => setSettleForm({ ...settleForm, payment_channel: e.target.value })}><option value="bank_eft">Corporate Bank EFT</option><option value="ecocash_business">EcoCash Business</option><option value="innbucks_business">InnBucks Business</option><option value="fuel_station_voucher">Fuel Station Voucher</option></select></label>
                            <label className="field">Reference<input value={settleForm.payout_reference} onChange={(e) => setSettleForm({ ...settleForm, payout_reference: e.target.value })} placeholder="EFT / Voucher #" /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Post Settlement</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Load</th><th>Type &amp; Channel</th><th>Amount USD</th><th>Fuel Litres</th><th>Reference</th></tr></thead>
                            <tbody>
                                {(data.settlement_items ?? []).map((s) => (
                                    <tr key={s.id}><td><strong>{s.load_number}</strong></td><td>{s.entry_type.replaceAll("_", " ")} ({s.payment_channel})</td><td><strong>${s.amount_usd}</strong></td><td>{s.fuel_litres ? `${s.fuel_litres} L` : "—"}</td><td>{s.payout_reference || "—"}</td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "expenses_telemetry" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    <section className="panel">
                        <h2>Driver Allowances, Border Runner &amp; Trip Expenses</h2>
                        {data.permissions.can_manage && data.loads.length > 0 && (
                            <form onSubmit={(e) => { e.preventDefault(); post("/freight/trip-expenses", { ...expForm, load_id: Number(expForm.load_id || data.loads[0]?.id), amount_usd: Number(expForm.amount_usd) }, "Trip expense recorded."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                                <label className="field">Load<select value={expForm.load_id || String(data.loads[0]?.id ?? "")} onChange={(e) => setExpForm({ ...expForm, load_id: e.target.value })}>{data.loads.map((l) => <option key={l.id} value={l.id}>{l.load_number}</option>)}</select></label>
                                <label className="field">Category<select value={expForm.category} onChange={(e) => setExpForm({ ...expForm, category: e.target.value })}><option value="driver_allowance">Driver Subsistence / Night-Out</option><option value="border_runner">Border Runner / Facilitation</option><option value="tollgates">ZINARA / Regional Tolls</option><option value="weighbridge_permit">Weighbridge / Permits</option><option value="roadside_repair">Tyre / Roadside Repair</option></select></label>
                                <label className="field">Description<input required value={expForm.description} onChange={(e) => setExpForm({ ...expForm, description: e.target.value })} /></label>
                                <label className="field">Amount (USD)<input type="number" step="0.01" required value={expForm.amount_usd} onChange={(e) => setExpForm({ ...expForm, amount_usd: e.target.value })} /></label>
                                <label className="field">Paid To<input value={expForm.paid_to} onChange={(e) => setExpForm({ ...expForm, paid_to: e.target.value })} /></label>
                                <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Log Expense</button>
                            </form>
                        )}
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Load</th><th>Category</th><th>Description</th><th>Paid To</th><th>Amount USD</th></tr></thead>
                                <tbody>
                                    {(data.trip_expenses ?? []).map((e) => (
                                        <tr key={e.id}><td><strong>{e.load_number}</strong></td><td>{e.category.replaceAll("_", " ")}</td><td>{e.description}</td><td>{e.paid_to || "—"}</td><td><strong>${e.amount_usd}</strong></td></tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section className="panel" style={{ borderLeft: "4px solid #b91c1c" }}>
                        <h2 style={{ display: "flex", alignItems: "center", gap: 8 }}><AlertTriangle size={18} /> Anti-Theft Fuel Telemetry &amp; GPS Webhook</h2>
                        <p className="muted">Connect Teltonika FMC650, Omnicomm/Escort Capacitive Fuel Probes, Wialon, or Cartrack directly to <code>{data.telemetry_webhook_url}</code> to catch stationary siphoning, tank-cap tampering, and fake fuel receipts automatically.</p>
                        {data.permissions.can_manage && (
                            <form onSubmit={(e) => { e.preventDefault(); post("/freight/telemetry", { ...telForm, speed_kmh: Number(telForm.speed_kmh), previous_fuel_litres: Number(telForm.previous_fuel_litres), current_fuel_litres: Number(telForm.current_fuel_litres), expected_refill_litres: telForm.expected_refill_litres ? Number(telForm.expected_refill_litres) : undefined }, "Telemetry ping analysed."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(140px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                                <label className="field">Truck Reg<input required value={telForm.truck_reg} onChange={(e) => setTelForm({ ...telForm, truck_reg: e.target.value })} placeholder="AEZ-9981" /></label>
                                <label className="field">Tracker<select value={telForm.tracker_vendor} onChange={(e) => setTelForm({ ...telForm, tracker_vendor: e.target.value })}><option value="teltonika">Teltonika + Escort/Omnicomm</option><option value="wialon">Wialon</option><option value="cartrack">Cartrack</option><option value="mix_telematics">MiX Telematics</option></select></label>
                                <label className="field">Prev Fuel (L)<input type="number" required value={telForm.previous_fuel_litres} onChange={(e) => setTelForm({ ...telForm, previous_fuel_litres: e.target.value })} /></label>
                                <label className="field">Curr Fuel (L)<input type="number" required value={telForm.current_fuel_litres} onChange={(e) => setTelForm({ ...telForm, current_fuel_litres: e.target.value })} /></label>
                                <label className="field">Speed (km/h)<input type="number" value={telForm.speed_kmh} onChange={(e) => setTelForm({ ...telForm, speed_kmh: e.target.value })} /></label>
                                <label className="field">Expected Refill (L)<input type="number" value={telForm.expected_refill_litres} onChange={(e) => setTelForm({ ...telForm, expected_refill_litres: e.target.value })} placeholder="Optional voucher L" /></label>
                                <button className="primary" type="submit" disabled={busy}>Simulate / Log Ping</button>
                            </form>
                        )}
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Truck &amp; Vendor</th><th>Fuel Delta</th><th>Alert Type</th><th>Analysis Message</th></tr></thead>
                                <tbody>
                                    {(data.telemetry_logs ?? []).map((t) => (
                                        <tr key={t.id}>
                                            <td><strong>{t.truck_reg}</strong> ({t.tracker_vendor})</td>
                                            <td>{t.previous_fuel_litres}L &rarr; {t.current_fuel_litres}L ({t.fuel_delta_litres}L)</td>
                                            <td><span className="soft-badge" style={t.severity === "critical" ? { background: "#fee2e2", color: "#991b1b" } : undefined}>{t.alert_type.replaceAll("_", " ").toUpperCase()}</span></td>
                                            <td>{t.alert_message}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "pnl" && (
                <section className="panel">
                    <div className="section-heading" style={{ flexWrap: "wrap", gap: 10 }}>
                        <div>
                            <h2 style={{ display: "flex", alignItems: "center", gap: 8 }}><BarChart3 size={18} /> Periodic Income Statement (Per Truck &amp; Per Load)</h2>
                            <p className="muted">Live GL synced: Client Freight Revenue minus Subcontractor Costs, ZIMRA Clearing/Demurrage, Trip Expenses &amp; Fleet Fuel/Maintenance.</p>
                        </div>
                        <div style={{ display: "flex", gap: 8, alignItems: "center", flexWrap: "wrap" }}>
                            <input type="date" value={pnlRange.from} onChange={(e) => setPnlRange({ ...pnlRange, from: e.target.value })} />
                            <input type="date" value={pnlRange.to} onChange={(e) => setPnlRange({ ...pnlRange, to: e.target.value })} />
                            <button className="primary" disabled={busy} onClick={() => loadPnl()}>Run P&amp;L</button>
                            <a className="secondary" href={`/freight/pnl/print?from=${pnlRange.from}&to=${pnlRange.to}`} target="_blank" rel="noreferrer" style={{ display: "inline-flex", alignItems: "center", gap: 6, textDecoration: "none", padding: "0.45rem 0.85rem", borderRadius: 6 }}>
                                <Printer size={15} /> Print P&amp;L PDF
                            </a>
                        </div>
                    </div>

                    {pnlData && (
                        <div style={{ display: "flex", flexDirection: "column", gap: "1rem", marginTop: "1rem" }}>
                            <div className="stats-grid">
                                <div className="stat-card"><span>Period Revenue</span><strong>${pnlData.totals.revenue_usd.toLocaleString()}</strong></div>
                                <div className="stat-card"><span>Total Direct &amp; Fleet Costs</span><strong>${pnlData.totals.total_cost_usd.toLocaleString()}</strong></div>
                                <div className="stat-card"><span>Net Logistics Profit</span><strong style={{ color: pnlData.totals.net_profit_usd >= 0 ? "#065f46" : "#b91c1c" }}>${pnlData.totals.net_profit_usd.toLocaleString()}</strong></div>
                                <div className="stat-card"><span>Net Margin</span><strong>{pnlData.totals.margin_percent}%</strong></div>
                            </div>

                            <h3>1. Income Statement Per Truck</h3>
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Truck Reg</th><th>Trips</th><th>Revenue</th><th>Direct Trip Costs</th><th>Fleet Fuel &amp; Maint</th><th>Net Profit</th><th>Margin %</th></tr></thead>
                                    <tbody>
                                        {pnlData.per_truck.map((tr: any) => (
                                            <tr key={tr.truck_reg}>
                                                <td><strong>{tr.truck_reg}</strong></td>
                                                <td>{tr.trips_count}</td>
                                                <td>${tr.revenue_usd.toLocaleString()}</td>
                                                <td>${tr.direct_trip_costs_usd.toLocaleString()}</td>
                                                <td>${tr.fleet_fuel_maint_usd.toLocaleString()}</td>
                                                <td style={{ color: tr.net_profit_usd >= 0 ? "#065f46" : "#b91c1c", fontWeight: 700 }}>${tr.net_profit_usd.toLocaleString()}</td>
                                                <td>{tr.margin_percent}%</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <h3>2. Income Statement Per Load</h3>
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Load #</th><th>Client &amp; Route</th><th>Truck</th><th>Revenue</th><th>Subcontract</th><th>Clearing/Demurrage</th><th>Trip Exp</th><th>Net Profit</th></tr></thead>
                                    <tbody>
                                        {pnlData.per_load.map((l: any) => (
                                            <tr key={l.id}>
                                                <td><strong>{l.load_number}</strong></td>
                                                <td>{l.client_name} · {l.route}</td>
                                                <td>{l.truck_reg}</td>
                                                <td>${l.revenue_usd.toLocaleString()}</td>
                                                <td>${l.subcontractor_cost_usd.toLocaleString()}</td>
                                                <td>${l.clearing_demurrage_usd.toLocaleString()}</td>
                                                <td>${l.trip_expenses_usd.toLocaleString()}</td>
                                                <td style={{ color: l.net_profit_usd >= 0 ? "#065f46" : "#b91c1c", fontWeight: 700 }}>${l.net_profit_usd.toLocaleString()} ({l.margin_percent}%)</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </section>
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

            {tab === "chat" && <TeamChatHub />}
        </div>
    );
}
