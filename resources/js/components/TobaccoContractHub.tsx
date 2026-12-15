import React, { useState } from "react";
import { Sprout, PackageCheck, Scale, Printer, Plus, ClipboardCheck } from "lucide-react";

export type TobaccoData = {
    summary: {
        grower_count: number;
        total_hectares: number;
        total_inputs_disbursed_usd: number;
        total_loan_due_usd: number;
        total_recovered_usd: number;
        outstanding_grower_debt_usd: number;
        total_kg_bought: number;
        avg_price_per_kg: number;
        alp_compliant_count: number;
        woodlot_compliant_count: number;
    };
    branches: Array<{ id: number; name: string; code: string }>;
    growers: Array<any>;
    inputs: Array<any>;
    visits: Array<any>;
    bales: Array<any>;
    options: {
        input_categories: Record<string, string>;
        crop_stages: Record<string, string>;
    };
    permissions: { can_field: boolean; can_manage: boolean };
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function TobaccoContractHub({ initialData }: { initialData?: TobaccoData }) {
    const [data, setData] = useState<TobaccoData | null>(initialData ?? null);
    const [tab, setTab] = useState<"growers" | "inputs" | "agronomy" | "floor">("growers");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const [growerForm, setGrowerForm] = useState({
        timb_grower_number: "",
        full_name: "",
        national_id: "",
        phone: "",
        season: "2026/27",
        district: "",
        grower_class: "small_scale",
        contracted_hectares: "2",
        timb_min_package_per_ha: "1000",
        interest_rate_seasonal: "12",
    });

    const [inputForm, setInputForm] = useState({
        grower_id: "",
        category: "fertiliser",
        item_description: "Compound C (6-15-12) 50kg",
        quantity: "12",
        unit: "bags",
        unit_cost_usd: "42",
    });

    const [visitForm, setVisitForm] = useState({
        grower_id: "",
        crop_stage: "planting",
        planted_hectares: "2",
        estimated_yield_kg: "4000",
        crop_health: "good",
        alp_verified: true,
        woodlot_verified: true,
        recommendations: "",
    });

    const [baleForm, setBaleForm] = useState({
        grower_id: "",
        bale_barcode: "",
        timb_grade: "L1F",
        mass_kg: "95",
        price_per_kg_usd: "4.20",
        rbz_usd_retention_percent: "75",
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

    if (!data) return <section className="panel"><p className="muted">Loading TIMB Tobacco Contract Hub…</p></section>;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            <section className="panel" style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: "0.75rem" }}>
                <div style={{ display: "flex", alignItems: "center", gap: 10 }}>
                    <Sprout size={22} />
                    <div>
                        <strong>Tobacco Contract Growing &amp; TIMB Management</strong>
                        <div className="muted" style={{ fontSize: "0.85rem" }}>TIMB Grower Registry, Minimum Input Packages, Agronomy Visits, Bale Grading, Auto Stop-Order &amp; RBZ Split</div>
                    </div>
                </div>
                <a className="secondary" href="/agri/tobacco/timb-return" target="_blank" rel="noreferrer" style={{ display: "inline-flex", alignItems: "center", gap: 6, textDecoration: "none", padding: "0.5rem 0.85rem", borderRadius: 8 }}>
                    <Printer size={15} /> TIMB Contractor Return PDF
                </a>
            </section>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            <div className="stats-grid">
                <section className="stat-card"><div><span>Contracted Growers / Ha</span><Sprout size={18} /></div><strong>{data.summary.grower_count} / {data.summary.total_hectares} ha</strong><small>ALP OK: {data.summary.alp_compliant_count} · Woodlot OK: {data.summary.woodlot_compliant_count}</small></section>
                <section className="stat-card"><div><span>Inputs Disbursed</span><PackageCheck size={18} /></div><strong>${data.summary.total_inputs_disbursed_usd.toLocaleString()}</strong><small>Loan + Interest Due: ${data.summary.total_loan_due_usd.toLocaleString()}</small></section>
                <section className="stat-card"><div><span>Leaf Bought / Avg Price</span><Scale size={18} /></div><strong>{data.summary.total_kg_bought.toLocaleString()} kg</strong><small>Avg: ${data.summary.avg_price_per_kg}/kg</small></section>
                <section className="stat-card"><div><span>Stop-Order Recovered</span><ClipboardCheck size={18} /></div><strong>${data.summary.total_recovered_usd.toLocaleString()}</strong><small>Outstanding: ${data.summary.outstanding_grower_debt_usd.toLocaleString()}</small></section>
            </div>

            <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap" }}>
                {([["growers", "1. TIMB Growers & Compliance"], ["inputs", "2. Input Packages (Depot → GL)"], ["agronomy", "3. Field Agronomy Visits"], ["floor", "4. Sales Floor Bales & Stop-Order"]] as const).map(([k, l]) => (
                    <button key={k} className={tab === k ? "primary" : "secondary"} onClick={() => setTab(k)}>{l}</button>
                ))}
            </div>

            {tab === "growers" && (
                <section className="panel">
                    <h2>Contracted Tobacco Growers (TIMB)</h2>
                    {data.permissions.can_field && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/agri/tobacco/growers", { ...growerForm, contracted_hectares: Number(growerForm.contracted_hectares), timb_min_package_per_ha: Number(growerForm.timb_min_package_per_ha), interest_rate_seasonal: Number(growerForm.interest_rate_seasonal) }, "Grower registered."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">TIMB Grower #<input required value={growerForm.timb_grower_number} onChange={(e) => setGrowerForm({ ...growerForm, timb_grower_number: e.target.value })} placeholder="V123456" /></label>
                            <label className="field">Full Name<input required value={growerForm.full_name} onChange={(e) => setGrowerForm({ ...growerForm, full_name: e.target.value })} /></label>
                            <label className="field">National ID<input required value={growerForm.national_id} onChange={(e) => setGrowerForm({ ...growerForm, national_id: e.target.value })} /></label>
                            <label className="field">Phone<input required value={growerForm.phone} onChange={(e) => setGrowerForm({ ...growerForm, phone: e.target.value })} /></label>
                            <label className="field">District<input value={growerForm.district} onChange={(e) => setGrowerForm({ ...growerForm, district: e.target.value })} placeholder="Karoi / Marondera" /></label>
                            <label className="field">Class<select value={growerForm.grower_class} onChange={(e) => setGrowerForm({ ...growerForm, grower_class: e.target.value, timb_min_package_per_ha: e.target.value === "commercial" ? "4000" : "1000" })}><option value="small_scale">Small-Scale</option><option value="commercial">Commercial</option></select></label>
                            <label className="field">Hectares<input type="number" step="0.1" required value={growerForm.contracted_hectares} onChange={(e) => setGrowerForm({ ...growerForm, contracted_hectares: e.target.value })} /></label>
                            <label className="field">TIMB Min $/ha<input type="number" value={growerForm.timb_min_package_per_ha} onChange={(e) => setGrowerForm({ ...growerForm, timb_min_package_per_ha: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Register Grower</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>TIMB # &amp; Grower</th><th>District / Ha</th><th>TIMB Min vs Issued</th><th>Loan Balance</th><th>Kg Delivered</th><th>TIMB Compliance</th></tr></thead>
                            <tbody>
                                {data.growers.map((g) => (
                                    <tr key={g.id}>
                                        <td><strong>{g.timb_grower_number}</strong> — {g.full_name}</td>
                                        <td>{g.district || "—"} · {g.contracted_hectares} ha</td>
                                        <td>${g.inputs_disbursed_usd} / ${g.timb_min_total_usd} <small style={{ display: "block", color: g.timb_package_compliant ? "#065f46" : "#b45309" }}>{g.timb_package_compliant ? "Package Compliant" : "Under-Funded"}</small></td>
                                        <td><strong>${g.loan_balance_usd}</strong></td>
                                        <td>{g.total_kg_delivered} kg</td>
                                        <td><span className="soft-badge">{g.alp_compliant ? "ALP OK" : "ALP Flag"} · {g.woodlot_compliant ? "Woodlot OK" : "Flag"}</span></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "inputs" && (
                <section className="panel">
                    <h2>Issue Seasonal Inputs (Posts Grower Loan to Live GL)</h2>
                    {data.permissions.can_field && data.growers.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/agri/tobacco/inputs", { ...inputForm, grower_id: Number(inputForm.grower_id || data.growers[0]?.id), quantity: Number(inputForm.quantity), unit_cost_usd: Number(inputForm.unit_cost_usd) }, "Input voucher issued & posted to GL."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Grower<select value={inputForm.grower_id || String(data.growers[0]?.id ?? "")} onChange={(e) => setInputForm({ ...inputForm, grower_id: e.target.value })}>{data.growers.map((g) => <option key={g.id} value={g.id}>{g.timb_grower_number} — {g.full_name}</option>)}</select></label>
                            <label className="field">Category<select value={inputForm.category} onChange={(e) => setInputForm({ ...inputForm, category: e.target.value })}>{Object.entries(data.options.input_categories).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                            <label className="field">Item<input required value={inputForm.item_description} onChange={(e) => setInputForm({ ...inputForm, item_description: e.target.value })} /></label>
                            <label className="field">Qty<input type="number" step="0.1" required value={inputForm.quantity} onChange={(e) => setInputForm({ ...inputForm, quantity: e.target.value })} /></label>
                            <label className="field">Unit Cost (USD)<input type="number" step="0.01" required value={inputForm.unit_cost_usd} onChange={(e) => setInputForm({ ...inputForm, unit_cost_usd: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Issue Input</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Voucher</th><th>Grower</th><th>Category &amp; Item</th><th>Qty</th><th>Total USD</th></tr></thead>
                            <tbody>
                                {data.inputs.map((i) => (
                                    <tr key={i.id}><td><strong>{i.voucher_number}</strong></td><td>{i.timb_grower_number} — {i.grower_name}</td><td>{i.item_description}</td><td>{i.quantity} {i.unit}</td><td><strong>${Number(i.total_cost_usd).toLocaleString()}</strong></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "agronomy" && (
                <section className="panel">
                    <h2>Field Officer Agronomy Visits &amp; Yield Forecasts</h2>
                    {data.permissions.can_field && data.growers.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/agri/tobacco/visits", { ...visitForm, grower_id: Number(visitForm.grower_id || data.growers[0]?.id), planted_hectares: Number(visitForm.planted_hectares), estimated_yield_kg: Number(visitForm.estimated_yield_kg) }, "Agronomy visit logged."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Grower<select value={visitForm.grower_id || String(data.growers[0]?.id ?? "")} onChange={(e) => setVisitForm({ ...visitForm, grower_id: e.target.value })}>{data.growers.map((g) => <option key={g.id} value={g.id}>{g.timb_grower_number} — {g.full_name}</option>)}</select></label>
                            <label className="field">Crop Stage<select value={visitForm.crop_stage} onChange={(e) => setVisitForm({ ...visitForm, crop_stage: e.target.value })}>{Object.entries(data.options.crop_stages).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                            <label className="field">Planted Ha<input type="number" step="0.1" value={visitForm.planted_hectares} onChange={(e) => setVisitForm({ ...visitForm, planted_hectares: e.target.value })} /></label>
                            <label className="field">Est. Yield (kg)<input type="number" value={visitForm.estimated_yield_kg} onChange={(e) => setVisitForm({ ...visitForm, estimated_yield_kg: e.target.value })} /></label>
                            <label className="field">Health<select value={visitForm.crop_health} onChange={(e) => setVisitForm({ ...visitForm, crop_health: e.target.value })}><option value="excellent">Excellent</option><option value="good">Good</option><option value="fair">Fair</option><option value="stressed_drought">Drought Stressed</option><option value="hail_damaged">Hail Damaged</option></select></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Log Visit</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Date</th><th>Grower</th><th>Stage &amp; Health</th><th>Planted Ha</th><th>Est. Yield</th><th>ALP / Woodlot</th></tr></thead>
                            <tbody>
                                {data.visits.map((v) => (
                                    <tr key={v.id}><td>{v.visit_date}</td><td>{v.timb_grower_number} — {v.grower_name}</td><td>{v.crop_stage} ({v.crop_health})</td><td>{v.planted_hectares} ha</td><td>{v.estimated_yield_kg} kg</td><td>{v.alp_verified ? "ALP OK" : "Flag"} / {v.woodlot_verified ? "Woodlot OK" : "Flag"}</td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "floor" && (
                <section className="panel">
                    <h2>Contract Floor Bale Sales, Stop-Order Recovery &amp; RBZ Split</h2>
                    {data.permissions.can_manage && data.growers.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/agri/tobacco/bales", { ...baleForm, grower_id: Number(baleForm.grower_id || data.growers[0]?.id), mass_kg: Number(baleForm.mass_kg), price_per_kg_usd: Number(baleForm.price_per_kg_usd), rbz_usd_retention_percent: Number(baleForm.rbz_usd_retention_percent) }, "Bale recorded with auto stop-order recovery & RBZ split."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Grower<select value={baleForm.grower_id || String(data.growers[0]?.id ?? "")} onChange={(e) => setBaleForm({ ...baleForm, grower_id: e.target.value })}>{data.growers.map((g) => <option key={g.id} value={g.id}>{g.timb_grower_number} — {g.full_name} (Bal: ${g.loan_balance_usd})</option>)}</select></label>
                            <label className="field">Bale Barcode<input required value={baleForm.bale_barcode} onChange={(e) => setBaleForm({ ...baleForm, bale_barcode: e.target.value })} placeholder="TIMB-88001" /></label>
                            <label className="field">TIMB Grade<input required value={baleForm.timb_grade} onChange={(e) => setBaleForm({ ...baleForm, timb_grade: e.target.value })} /></label>
                            <label className="field">Mass (kg)<input type="number" step="0.1" required value={baleForm.mass_kg} onChange={(e) => setBaleForm({ ...baleForm, mass_kg: e.target.value })} /></label>
                            <label className="field">Price ($/kg)<input type="number" step="0.01" required value={baleForm.price_per_kg_usd} onChange={(e) => setBaleForm({ ...baleForm, price_per_kg_usd: e.target.value })} /></label>
                            <label className="field">RBZ USD %<input type="number" value={baleForm.rbz_usd_retention_percent} onChange={(e) => setBaleForm({ ...baleForm, rbz_usd_retention_percent: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Record Bale</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Barcode &amp; Grade</th><th>Grower</th><th>Mass &amp; Gross</th><th>Levies</th><th>Stop-Order Recovered</th><th>Net Payout (USD / ZWG Eq)</th></tr></thead>
                            <tbody>
                                {data.bales.map((b) => (
                                    <tr key={b.id}>
                                        <td><strong>{b.bale_barcode}</strong> ({b.timb_grade})</td>
                                        <td>{b.timb_grower_number} — {b.grower_name}</td>
                                        <td>{b.mass_kg} kg · <strong>${b.gross_proceeds_usd}</strong></td>
                                        <td>${(Number(b.timb_levy_usd) + Number(b.afforestation_levy_usd) + Number(b.trb_levy_usd)).toFixed(2)}</td>
                                        <td style={{ color: "#065f46", fontWeight: 700 }}>${b.stop_order_recovery_usd}</td>
                                        <td><strong>${b.net_grower_payout_usd}</strong> <small style={{ display: "block" }}>USD ${b.payout_usd_nostro} / ZWG eq ${b.payout_zwg_equivalent_usd}</small></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </div>
    );
}
