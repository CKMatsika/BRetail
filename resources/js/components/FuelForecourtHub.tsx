import React, { useState } from "react";
import { Fuel, Gauge, AlertTriangle, Truck, Plus, Users } from "lucide-react";

export type FuelForecourtData = {
    summary: {
        total_wet_stock_litres: number;
        total_litres_sold: number;
        total_forecourt_sales_usd: number;
        total_shift_variance_usd: number;
        dip_alerts_count: number;
        active_fleet_accounts: number;
    };
    tanks: Array<any>;
    deliveries: Array<any>;
    shifts: Array<any>;
    dips: Array<any>;
    fleet_accounts: Array<any>;
    permissions: { can_shift: boolean; can_manage: boolean };
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function FuelForecourtHub({ initialData }: { initialData?: FuelForecourtData }) {
    const [data, setData] = useState<FuelForecourtData | null>(initialData ?? null);
    const [tab, setTab] = useState<"shifts" | "dips" | "tanks" | "fleets">("shifts");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const [tankForm, setTankForm] = useState({
        tank_code: "T1-D50",
        fuel_grade: "Diesel 50ppm",
        capacity_litres: "45000",
        current_book_litres: "25000",
        pump_price_usd: "1.62",
        cost_per_litre_usd: "1.40",
    });

    const [delivForm, setDelivForm] = useState({
        tank_id: "",
        waybill_number: "",
        supplier_name: "NOIC / Zuva Wholesale",
        tanker_reg: "",
        litres_delivered: "36000",
        unit_cost_usd: "1.40",
    });

    const [shiftForm, setShiftForm] = useState({
        tank_id: "",
        shift_name: "Morning",
        pump_nozzle: "Pump 1 - Diesel",
        attendant_name: "",
        opening_meter: "10000",
        closing_meter: "11500",
        cash_collected_usd: "1500",
        card_ecocash_usd: "700",
        fleet_coupons_usd: "230",
    });

    const [dipForm, setDipForm] = useState({
        tank_id: "",
        physical_dip_litres: "",
        sync_book_to_dip: false,
        notes: "",
    });

    const [fleetForm, setFleetForm] = useState({
        company_name: "",
        contact_phone: "",
        credit_limit_usd: "5000",
        allowed_vehicles: "",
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

    if (!data) return <section className="panel"><p className="muted">Loading Fuel Forecourt Hub…</p></section>;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            <section className="panel" style={{ display: "flex", alignItems: "center", gap: 10 }}>
                <Fuel size={22} />
                <div>
                    <strong>Fuel Service Station &amp; Forecourt Retail</strong>
                    <div className="muted" style={{ fontSize: "0.85rem" }}>Underground Tanks, Daily Dipping (ZERA 0.5% Shrinkage Alert), Pump Shift Totalizers → GL &amp; Corporate Fleet Accounts</div>
                </div>
            </section>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            <div className="stats-grid">
                <section className="stat-card"><div><span>Total Wet Stock</span><Fuel size={18} /></div><strong>{data.summary.total_wet_stock_litres.toLocaleString()} L</strong><small>Across {data.tanks.length} underground tanks</small></section>
                <section className="stat-card"><div><span>Forecourt Sales</span><Gauge size={18} /></div><strong>${data.summary.total_forecourt_sales_usd.toLocaleString()}</strong><small>{data.summary.total_litres_sold.toLocaleString()} L metered</small></section>
                <section className="stat-card"><div><span>Shift Cash-Up Variance</span><AlertTriangle size={18} /></div><strong style={{ color: data.summary.total_shift_variance_usd < 0 ? "#b91c1c" : "#065f46" }}>${data.summary.total_shift_variance_usd.toLocaleString()}</strong><small>Dip Alerts (&gt;0.5%): {data.summary.dip_alerts_count}</small></section>
                <section className="stat-card"><div><span>Corporate Fleet Accounts</span><Users size={18} /></div><strong>{data.summary.active_fleet_accounts}</strong><small>Fuel coupons &amp; monthly B2B</small></section>
            </div>

            <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap" }}>
                {([["shifts", "1. Pump Shifts & Attendant Cash-Up"], ["dips", "2. Daily Tank Dipping & Variance"], ["tanks", "3. Underground Tanks & Deliveries"], ["fleets", "4. Corporate Fleet Accounts"]] as const).map(([k, l]) => (
                    <button key={k} className={tab === k ? "primary" : "secondary"} onClick={() => setTab(k)}>{l}</button>
                ))}
            </div>

            {tab === "shifts" && (
                <section className="panel">
                    <h2>Pump Nozzle Shift Totalizers &amp; Cash-Up (Posts to Live GL)</h2>
                    {data.permissions.can_shift && data.tanks.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/fuel/shifts", { ...shiftForm, tank_id: Number(shiftForm.tank_id || data.tanks[0]?.id), opening_meter: Number(shiftForm.opening_meter), closing_meter: Number(shiftForm.closing_meter), cash_collected_usd: Number(shiftForm.cash_collected_usd), card_ecocash_usd: Number(shiftForm.card_ecocash_usd), fleet_coupons_usd: Number(shiftForm.fleet_coupons_usd) }, "Shift closed, tank stock updated & posted to GL."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(145px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Tank<select value={shiftForm.tank_id || String(data.tanks[0]?.id ?? "")} onChange={(e) => setShiftForm({ ...shiftForm, tank_id: e.target.value })}>{data.tanks.map((t) => <option key={t.id} value={t.id}>{t.tank_code} — {t.fuel_grade} (${t.pump_price_usd}/L)</option>)}</select></label>
                            <label className="field">Shift<select value={shiftForm.shift_name} onChange={(e) => setShiftForm({ ...shiftForm, shift_name: e.target.value })}><option>Morning</option><option>Afternoon</option><option>Night</option></select></label>
                            <label className="field">Pump Nozzle<input required value={shiftForm.pump_nozzle} onChange={(e) => setShiftForm({ ...shiftForm, pump_nozzle: e.target.value })} /></label>
                            <label className="field">Attendant<input required value={shiftForm.attendant_name} onChange={(e) => setShiftForm({ ...shiftForm, attendant_name: e.target.value })} /></label>
                            <label className="field">Open Meter<input type="number" step="0.01" required value={shiftForm.opening_meter} onChange={(e) => setShiftForm({ ...shiftForm, opening_meter: e.target.value })} /></label>
                            <label className="field">Close Meter<input type="number" step="0.01" required value={shiftForm.closing_meter} onChange={(e) => setShiftForm({ ...shiftForm, closing_meter: e.target.value })} /></label>
                            <label className="field">Cash ($)<input type="number" step="0.01" value={shiftForm.cash_collected_usd} onChange={(e) => setShiftForm({ ...shiftForm, cash_collected_usd: e.target.value })} /></label>
                            <label className="field">Swipe/EcoCash ($)<input type="number" step="0.01" value={shiftForm.card_ecocash_usd} onChange={(e) => setShiftForm({ ...shiftForm, card_ecocash_usd: e.target.value })} /></label>
                            <label className="field">Fleet Coupons ($)<input type="number" step="0.01" value={shiftForm.fleet_coupons_usd} onChange={(e) => setShiftForm({ ...shiftForm, fleet_coupons_usd: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Close Shift</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Date &amp; Shift</th><th>Pump &amp; Attendant</th><th>Litres Sold</th><th>Expected USD</th><th>Collected (Cash/Card/Fleet)</th><th>Variance</th></tr></thead>
                            <tbody>
                                {data.shifts.map((s) => (
                                    <tr key={s.id}>
                                        <td>{s.shift_date} · {s.shift_name}</td>
                                        <td><strong>{s.pump_nozzle}</strong> ({s.attendant_name})</td>
                                        <td>{s.litres_sold} L</td>
                                        <td><strong>${s.expected_sales_usd}</strong></td>
                                        <td>${s.cash_collected_usd} / ${s.card_ecocash_usd} / ${s.fleet_coupons_usd}</td>
                                        <td style={{ color: Number(s.variance_usd) < 0 ? "#b91c1c" : "#065f46", fontWeight: 700 }}>${s.variance_usd}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "dips" && (
                <section className="panel">
                    <h2>Daily Physical Tank Dipping &amp; Wet-Stock Variance (ZERA 0.5% Threshold)</h2>
                    {data.permissions.can_shift && data.tanks.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/fuel/dips", { ...dipForm, tank_id: Number(dipForm.tank_id || data.tanks[0]?.id), physical_dip_litres: Number(dipForm.physical_dip_litres) }, "Physical dip reconciled."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Tank<select value={dipForm.tank_id || String(data.tanks[0]?.id ?? "")} onChange={(e) => setDipForm({ ...dipForm, tank_id: e.target.value })}>{data.tanks.map((t) => <option key={t.id} value={t.id}>{t.tank_code} — {t.fuel_grade} (Book: {t.current_book_litres} L)</option>)}</select></label>
                            <label className="field">Physical Dip (Litres)<input type="number" step="0.1" required value={dipForm.physical_dip_litres} onChange={(e) => setDipForm({ ...dipForm, physical_dip_litres: e.target.value })} /></label>
                            <label className="field">Notes<input value={dipForm.notes} onChange={(e) => setDipForm({ ...dipForm, notes: e.target.value })} placeholder="Morning dip / temperature check" /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Record Dip</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Date</th><th>Tank</th><th>Book Stock</th><th>Physical Dip</th><th>Variance (L / %)</th><th>Status</th></tr></thead>
                            <tbody>
                                {data.dips.map((d) => (
                                    <tr key={d.id}>
                                        <td>{d.dip_date}</td>
                                        <td><strong>{d.tank_label}</strong></td>
                                        <td>{d.book_litres} L</td>
                                        <td>{d.physical_dip_litres} L</td>
                                        <td style={{ color: d.alert_triggered ? "#b91c1c" : "#065f46", fontWeight: 700 }}>{d.variance_litres} L ({d.variance_percent}%)</td>
                                        <td><span className="soft-badge">{d.alert_triggered ? "VARIANCE ALERT" : "WITHIN TOLERANCE"}</span></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "tanks" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    <section className="panel">
                        <h2>Underground Tanks &amp; Pricing</h2>
                        {data.permissions.can_manage && (
                            <form onSubmit={(e) => { e.preventDefault(); post("/fuel/tanks", { ...tankForm, capacity_litres: Number(tankForm.capacity_litres), current_book_litres: Number(tankForm.current_book_litres), pump_price_usd: Number(tankForm.pump_price_usd), cost_per_litre_usd: Number(tankForm.cost_per_litre_usd) }, "Underground tank added."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(140px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                                <label className="field">Code<input required value={tankForm.tank_code} onChange={(e) => setTankForm({ ...tankForm, tank_code: e.target.value })} /></label>
                                <label className="field">Fuel Grade<input required value={tankForm.fuel_grade} onChange={(e) => setTankForm({ ...tankForm, fuel_grade: e.target.value })} /></label>
                                <label className="field">Capacity (L)<input type="number" required value={tankForm.capacity_litres} onChange={(e) => setTankForm({ ...tankForm, capacity_litres: e.target.value })} /></label>
                                <label className="field">Opening Stock (L)<input type="number" value={tankForm.current_book_litres} onChange={(e) => setTankForm({ ...tankForm, current_book_litres: e.target.value })} /></label>
                                <label className="field">Pump Price ($/L)<input type="number" step="0.01" required value={tankForm.pump_price_usd} onChange={(e) => setTankForm({ ...tankForm, pump_price_usd: e.target.value })} /></label>
                                <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Add Tank</button>
                            </form>
                        )}
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Tank</th><th>Fuel Grade</th><th>Book Stock / Capacity</th><th>Pump Price</th><th>Cost / L</th></tr></thead>
                                <tbody>
                                    {data.tanks.map((t) => (
                                        <tr key={t.id}><td><strong>{t.tank_code}</strong></td><td>{t.fuel_grade}</td><td><strong>{Number(t.current_book_litres).toLocaleString()} L</strong> / {Number(t.capacity_litres).toLocaleString()} L</td><td>${t.pump_price_usd}</td><td>${t.cost_per_litre_usd}</td></tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    {data.permissions.can_manage && data.tanks.length > 0 && (
                        <section className="panel">
                            <h2>Receive Bulk Fuel Tanker Delivery</h2>
                            <form onSubmit={(e) => { e.preventDefault(); post("/fuel/deliveries", { ...delivForm, tank_id: Number(delivForm.tank_id || data.tanks[0]?.id), litres_delivered: Number(delivForm.litres_delivered), unit_cost_usd: Number(delivForm.unit_cost_usd) }, "Bulk fuel tanker received into tank."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", marginTop: "0.75rem", alignItems: "end" }}>
                                <label className="field">Tank<select value={delivForm.tank_id || String(data.tanks[0]?.id ?? "")} onChange={(e) => setDelivForm({ ...delivForm, tank_id: e.target.value })}>{data.tanks.map((t) => <option key={t.id} value={t.id}>{t.tank_code} — {t.fuel_grade}</option>)}</select></label>
                                <label className="field">Waybill #<input required value={delivForm.waybill_number} onChange={(e) => setDelivForm({ ...delivForm, waybill_number: e.target.value })} /></label>
                                <label className="field">Supplier<input required value={delivForm.supplier_name} onChange={(e) => setDelivForm({ ...delivForm, supplier_name: e.target.value })} /></label>
                                <label className="field">Tanker Reg<input value={delivForm.tanker_reg} onChange={(e) => setDelivForm({ ...delivForm, tanker_reg: e.target.value })} /></label>
                                <label className="field">Litres<input type="number" required value={delivForm.litres_delivered} onChange={(e) => setDelivForm({ ...delivForm, litres_delivered: e.target.value })} /></label>
                                <button className="primary" type="submit" disabled={busy}><Truck size={15} /> Receive Fuel</button>
                            </form>
                        </section>
                    )}
                </div>
            )}

            {tab === "fleets" && (
                <section className="panel">
                    <h2>Corporate Fleet Fuel Accounts &amp; Coupons</h2>
                    {data.permissions.can_manage && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/fuel/fleets", { ...fleetForm, credit_limit_usd: Number(fleetForm.credit_limit_usd) }, "Corporate fleet fuel account created."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Company Name<input required value={fleetForm.company_name} onChange={(e) => setFleetForm({ ...fleetForm, company_name: e.target.value })} /></label>
                            <label className="field">Contact Phone<input value={fleetForm.contact_phone} onChange={(e) => setFleetForm({ ...fleetForm, contact_phone: e.target.value })} /></label>
                            <label className="field">Credit Limit (USD)<input type="number" required value={fleetForm.credit_limit_usd} onChange={(e) => setFleetForm({ ...fleetForm, credit_limit_usd: e.target.value })} /></label>
                            <label className="field">Allowed Vehicles<input value={fleetForm.allowed_vehicles} onChange={(e) => setFleetForm({ ...fleetForm, allowed_vehicles: e.target.value })} placeholder="AEZ-1102, AFG-4410" /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Add Fleet Account</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Account #</th><th>Company</th><th>Allowed Vehicles</th><th>Credit Limit</th><th>Current Balance</th></tr></thead>
                            <tbody>
                                {data.fleet_accounts.map((f) => (
                                    <tr key={f.id}><td><strong>{f.account_code}</strong></td><td>{f.company_name}</td><td>{f.allowed_vehicles || "Any"}</td><td>${Number(f.credit_limit_usd).toLocaleString()}</td><td><strong>${Number(f.current_balance_usd).toLocaleString()}</strong></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </div>
    );
}
