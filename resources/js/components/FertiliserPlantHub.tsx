import React, { useState } from "react";
import { Factory, FlaskConical, Truck, Sprout, Plus, Printer } from "lucide-react";

export type FertiliserData = {
    summary: {
        raw_mt_imported: number;
        total_landed_spend_usd: number;
        batches_passed_qc: number;
        batches_quarantined: number;
        total_dispatched_mt: number;
        total_dispatched_bags: number;
        soil_tests_count: number;
    };
    landed_costs: Array<any>;
    batch_coas: Array<any>;
    dispatches: Array<any>;
    soil_tests: Array<any>;
    permissions: { can_field: boolean; can_manage: boolean };
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function FertiliserPlantHub({ initialData }: { initialData?: FertiliserData }) {
    const [data, setData] = useState<FertiliserData | null>(initialData ?? null);
    const [tab, setTab] = useState<"landed" | "coa" | "dispatch" | "soil">("landed");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const [landedForm, setLandedForm] = useState({
        shipment_ref: "",
        raw_material: "Urea (46% N)",
        port_of_entry: "Beira",
        quantity_mt: "500",
        fob_cost_usd: "180000",
        ocean_freight_usd: "25000",
        port_clearing_usd: "8500",
        inland_haulage_usd: "32000",
    });

    const [coaForm, setCoaForm] = useState({
        batch_number: "",
        product_blend: "Compound C (6-15-12)",
        quantity_mt: "100",
        target_n: "6",
        target_p: "15",
        target_k: "12",
        target_s: "7",
        actual_n: "6.1",
        actual_p: "15.0",
        actual_k: "12.2",
        actual_s: "7.0",
        moisture_percent: "0.9",
        qc_status: "passed",
    });

    const [dispForm, setDispForm] = useState({
        destination_type: "tobacco_merchant",
        destination_name: "",
        product_blend: "Compound C (6-15-12)",
        truck_reg: "",
        driver_name: "",
        gross_weight_mt: "46.5",
        tare_weight_mt: "16.5",
    });

    const [soilForm, setSoilForm] = useState({
        farmer_name: "",
        district: "Marondera",
        target_crop: "Tobacco",
        hectares: "5",
        soil_ph: "5.0",
        recommended_blend: "Compound C (6-15-12) + AN + Agric Lime",
        basal_kg_per_ha: "600",
        top_dressing_kg_per_ha: "150",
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
            if (!res.ok) {
                setError(json.message || "Action failed.");
                return null;
            }
            if (json.dashboard) setData(json.dashboard);
            setNotice(okMsg);
            return json;
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <section className="panel"><p className="muted">Loading Fertiliser Plant-to-Farmer Hub…</p></section>;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            <section className="panel" style={{ display: "flex", alignItems: "center", gap: 10 }}>
                <Factory size={22} />
                <div>
                    <strong>Fertiliser Manufacturing — Plant to Farmer</strong>
                    <div className="muted" style={{ fontSize: "0.85rem" }}>Beira/Durban Import Landed Costing, N-P-K-S Batch CoA (Cap 18:12), Weighbridge Dispatch &amp; Farm Soil Recommendations</div>
                </div>
            </section>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            <div className="stats-grid">
                <section className="stat-card"><div><span>Raw Material Imported</span><Factory size={18} /></div><strong>{data.summary.raw_mt_imported.toLocaleString()} MT</strong><small>Landed: ${data.summary.total_landed_spend_usd.toLocaleString()}</small></section>
                <section className="stat-card"><div><span>QC Passed Batches (CoA)</span><FlaskConical size={18} /></div><strong>{data.summary.batches_passed_qc}</strong><small>Quarantined/Rejected: {data.summary.batches_quarantined}</small></section>
                <section className="stat-card"><div><span>Weighbridge Dispatched</span><Truck size={18} /></div><strong>{data.summary.total_dispatched_mt.toLocaleString()} MT</strong><small>{data.summary.total_dispatched_bags.toLocaleString()} &times; 50kg bags</small></section>
                <section className="stat-card"><div><span>Soil Tests &amp; Prescriptions</span><Sprout size={18} /></div><strong>{data.summary.soil_tests_count}</strong><small>Farm-to-blend agronomy</small></section>
            </div>

            <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap" }}>
                {([["landed", "1. Import Landed Costing"], ["coa", "2. N-P-K-S Batch CoA"], ["dispatch", "3. Weighbridge Dispatch"], ["soil", "4. Soil Tests & Blends"]] as const).map(([k, l]) => (
                    <button key={k} className={tab === k ? "primary" : "secondary"} onClick={() => setTab(k)}>{l}</button>
                ))}
            </div>

            {tab === "landed" && (
                <section className="panel">
                    <h2>Raw Material Import Landed Costing (Beira / Durban → Plant)</h2>
                    {data.permissions.can_manage && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/agri/fertiliser/landed-costs", { ...landedForm, quantity_mt: Number(landedForm.quantity_mt), fob_cost_usd: Number(landedForm.fob_cost_usd), ocean_freight_usd: Number(landedForm.ocean_freight_usd), port_clearing_usd: Number(landedForm.port_clearing_usd), inland_haulage_usd: Number(landedForm.inland_haulage_usd) }, "Landed cost per MT & 50kg bag calculated."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Shipment Ref<input required value={landedForm.shipment_ref} onChange={(e) => setLandedForm({ ...landedForm, shipment_ref: e.target.value })} placeholder="IMP-BEIRA-01" /></label>
                            <label className="field">Raw Material<input required value={landedForm.raw_material} onChange={(e) => setLandedForm({ ...landedForm, raw_material: e.target.value })} /></label>
                            <label className="field">Port<input value={landedForm.port_of_entry} onChange={(e) => setLandedForm({ ...landedForm, port_of_entry: e.target.value })} /></label>
                            <label className="field">Qty (MT)<input type="number" step="0.1" required value={landedForm.quantity_mt} onChange={(e) => setLandedForm({ ...landedForm, quantity_mt: e.target.value })} /></label>
                            <label className="field">FOB USD<input type="number" required value={landedForm.fob_cost_usd} onChange={(e) => setLandedForm({ ...landedForm, fob_cost_usd: e.target.value })} /></label>
                            <label className="field">Freight USD<input type="number" value={landedForm.ocean_freight_usd} onChange={(e) => setLandedForm({ ...landedForm, ocean_freight_usd: e.target.value })} /></label>
                            <label className="field">Clearing USD<input type="number" value={landedForm.port_clearing_usd} onChange={(e) => setLandedForm({ ...landedForm, port_clearing_usd: e.target.value })} /></label>
                            <label className="field">Haulage USD<input type="number" value={landedForm.inland_haulage_usd} onChange={(e) => setLandedForm({ ...landedForm, inland_haulage_usd: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Save Landed Cost</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Ref &amp; Material</th><th>Port</th><th>Qty (MT)</th><th>Total Landed USD</th><th>Cost / MT</th><th>Cost / 50kg Bag</th></tr></thead>
                            <tbody>
                                {data.landed_costs.map((c) => (
                                    <tr key={c.id}><td><strong>{c.shipment_ref}</strong> — {c.raw_material}</td><td>{c.port_of_entry}</td><td>{c.quantity_mt} MT</td><td>${Number(c.total_landed_usd).toLocaleString()}</td><td><strong>${c.cost_per_mt_usd}</strong></td><td><strong>${c.cost_per_50kg_bag_usd}</strong></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "coa" && (
                <section className="panel">
                    <h2>Batch N-P-K-S Lab Assay &amp; Certificate of Analysis (Cap 18:12)</h2>
                    {data.permissions.can_manage && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/agri/fertiliser/batch-coas", { ...coaForm, quantity_mt: Number(coaForm.quantity_mt), target_n: Number(coaForm.target_n), target_p: Number(coaForm.target_p), target_k: Number(coaForm.target_k), target_s: Number(coaForm.target_s), actual_n: Number(coaForm.actual_n), actual_p: Number(coaForm.actual_p), actual_k: Number(coaForm.actual_k), actual_s: Number(coaForm.actual_s), moisture_percent: Number(coaForm.moisture_percent) }, "Batch CoA recorded."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(130px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Batch #<input required value={coaForm.batch_number} onChange={(e) => setCoaForm({ ...coaForm, batch_number: e.target.value })} placeholder="BCH-2612-01" /></label>
                            <label className="field">Blend<input required value={coaForm.product_blend} onChange={(e) => setCoaForm({ ...coaForm, product_blend: e.target.value })} /></label>
                            <label className="field">Qty (MT)<input type="number" step="0.1" required value={coaForm.quantity_mt} onChange={(e) => setCoaForm({ ...coaForm, quantity_mt: e.target.value })} /></label>
                            <label className="field">Actual N %<input type="number" step="0.1" value={coaForm.actual_n} onChange={(e) => setCoaForm({ ...coaForm, actual_n: e.target.value })} /></label>
                            <label className="field">Actual P %<input type="number" step="0.1" value={coaForm.actual_p} onChange={(e) => setCoaForm({ ...coaForm, actual_p: e.target.value })} /></label>
                            <label className="field">Actual K %<input type="number" step="0.1" value={coaForm.actual_k} onChange={(e) => setCoaForm({ ...coaForm, actual_k: e.target.value })} /></label>
                            <label className="field">QC Status<select value={coaForm.qc_status} onChange={(e) => setCoaForm({ ...coaForm, qc_status: e.target.value })}><option value="passed">Passed</option><option value="quarantined">Quarantined</option><option value="rejected">Rejected</option></select></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Issue CoA</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Batch # &amp; Blend</th><th>Output</th><th>Actual N-P-K-S</th><th>Moisture</th><th>Status</th><th>Certificate</th></tr></thead>
                            <tbody>
                                {data.batch_coas.map((b) => (
                                    <tr key={b.id}>
                                        <td><strong>{b.batch_number}</strong> — {b.product_blend}</td>
                                        <td>{b.quantity_mt} MT ({b.bags_50kg} bags)</td>
                                        <td>{b.actual_n}-{b.actual_p}-{b.actual_k}-{b.actual_s}</td>
                                        <td>{b.moisture_percent}%</td>
                                        <td><span className="soft-badge">{b.qc_status.toUpperCase()}</span></td>
                                        <td><a className="secondary" href={`/agri/fertiliser/batch-coas/${b.id}/print`} target="_blank" rel="noreferrer" style={{ textDecoration: "none", padding: "4px 8px", borderRadius: 6 }}><Printer size={13} /> Print CoA</a></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "dispatch" && (
                <section className="panel">
                    <h2>Weighbridge Dispatch Waybills (Plant → Depot / Farm / Tobacco Merchant)</h2>
                    {data.permissions.can_field && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/agri/fertiliser/dispatches", { ...dispForm, gross_weight_mt: Number(dispForm.gross_weight_mt), tare_weight_mt: Number(dispForm.tare_weight_mt) }, "Weighbridge waybill dispatched."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Destination Type<select value={dispForm.destination_type} onChange={(e) => setDispForm({ ...dispForm, destination_type: e.target.value })}><option value="regional_depot">Regional Depot</option><option value="agro_dealer">Agro-Dealer</option><option value="commercial_farm">Commercial Farm</option><option value="tobacco_merchant">Tobacco Contractor</option></select></label>
                            <label className="field">Destination Name<input required value={dispForm.destination_name} onChange={(e) => setDispForm({ ...dispForm, destination_name: e.target.value })} placeholder="e.g. Karoi Depot" /></label>
                            <label className="field">Blend<input required value={dispForm.product_blend} onChange={(e) => setDispForm({ ...dispForm, product_blend: e.target.value })} /></label>
                            <label className="field">Truck Reg<input value={dispForm.truck_reg} onChange={(e) => setDispForm({ ...dispForm, truck_reg: e.target.value })} placeholder="AEZ-4410" /></label>
                            <label className="field">Gross (MT)<input type="number" step="0.1" value={dispForm.gross_weight_mt} onChange={(e) => setDispForm({ ...dispForm, gross_weight_mt: e.target.value })} /></label>
                            <label className="field">Tare (MT)<input type="number" step="0.1" value={dispForm.tare_weight_mt} onChange={(e) => setDispForm({ ...dispForm, tare_weight_mt: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Dispatch Truck</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Waybill</th><th>Destination</th><th>Blend</th><th>Truck</th><th>Net MT / 50kg Bags</th><th>Status</th></tr></thead>
                            <tbody>
                                {data.dispatches.map((d) => (
                                    <tr key={d.id}><td><strong>{d.waybill_number}</strong></td><td>{d.destination_name} ({d.destination_type})</td><td>{d.product_blend}</td><td>{d.truck_reg || "—"}</td><td><strong>{d.net_weight_mt} MT</strong> ({d.bags_50kg} bags)</td><td><span className="soft-badge">{d.status}</span></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "soil" && (
                <section className="panel">
                    <h2>Soil Testing &amp; Fertiliser Blend Prescriptions</h2>
                    {data.permissions.can_field && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/agri/fertiliser/soil-tests", { ...soilForm, hectares: Number(soilForm.hectares), soil_ph: Number(soilForm.soil_ph), basal_kg_per_ha: Number(soilForm.basal_kg_per_ha), top_dressing_kg_per_ha: Number(soilForm.top_dressing_kg_per_ha) }, "Soil prescription saved."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Farmer / Estate<input required value={soilForm.farmer_name} onChange={(e) => setSoilForm({ ...soilForm, farmer_name: e.target.value })} /></label>
                            <label className="field">District<input value={soilForm.district} onChange={(e) => setSoilForm({ ...soilForm, district: e.target.value })} /></label>
                            <label className="field">Crop<input required value={soilForm.target_crop} onChange={(e) => setSoilForm({ ...soilForm, target_crop: e.target.value })} /></label>
                            <label className="field">Hectares<input type="number" step="0.1" required value={soilForm.hectares} onChange={(e) => setSoilForm({ ...soilForm, hectares: e.target.value })} /></label>
                            <label className="field">Soil pH<input type="number" step="0.1" required value={soilForm.soil_ph} onChange={(e) => setSoilForm({ ...soilForm, soil_ph: e.target.value })} /></label>
                            <label className="field">Recommended Blend<input required value={soilForm.recommended_blend} onChange={(e) => setSoilForm({ ...soilForm, recommended_blend: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Save Prescription</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Farmer &amp; District</th><th>Crop / Ha</th><th>Soil pH</th><th>Recommended Blend</th><th>Lime (kg/ha)</th><th>Total 50kg Bags</th></tr></thead>
                            <tbody>
                                {data.soil_tests.map((s) => (
                                    <tr key={s.id}><td><strong>{s.farmer_name}</strong> ({s.district || "—"})</td><td>{s.target_crop} · {s.hectares} ha</td><td>{s.soil_ph}</td><td>{s.recommended_blend}</td><td>{s.lime_kg_per_ha}</td><td><strong>{s.total_50kg_bags_required} bags</strong></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </div>
    );
}
