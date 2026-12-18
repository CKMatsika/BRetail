import React, { useState } from "react";
import axios from "axios";
import { Layers, Plus, Sprout, Tractor, TrendingUp } from "lucide-react";

export type FarmEstateData = {
    kpis: {
        total_hectares: number;
        planted_hectares: number;
        active_seasons: number;
        total_livestock: number;
        total_cost_usd: number;
        total_revenue_usd: number;
        net_margin_usd: number;
        cost_per_ha: number;
    };
    blocks: any[];
    seasons: any[];
    herds: any[];
    operations: any[];
    agro_integration: {
        tobacco_growers: number;
        tobacco_bales_delivered: number;
        fertiliser_batches: number;
        soil_recommendations: number;
    };
    variants: { id: number; name: string; sku: string; selling_price: string; product?: { name: string } }[];
};

const fmt = (n: number) => `$${Number(n || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export default function FarmEstateHub({ initial }: { initial: FarmEstateData }) {
    const [d, setD] = useState<FarmEstateData>(initial);
    const [tab, setTab] = useState<"overview" | "blocks" | "livestock" | "operations">("overview");
    const [notice, setNotice] = useState("");
    const [busy, setBusy] = useState(false);

    const [blockForm, setBlockForm] = useState({ code: "", name: "", hectares: "", soil_type: "Red Clay Loam", irrigation_type: "pivot", enterprise_type: "crop", notes: "" });
    const [seasonForm, setSeasonForm] = useState({ block_id: "", season_name: "2026/27 Summer", crop_name: "Maize", variety: "SC 513", planted_hectares: "", budget_usd: "", expected_yield_tons: "" });
    const [herdForm, setHerdForm] = useState({ herd_code: "", species: "broilers", breed: "Cobb 500", initial_count: "", next_vaccination_date: "", next_dipping_date: "", notes: "" });
    const [opForm, setOpForm] = useState({ block_id: "", crop_season_id: "", herd_id: "", operation_type: "fertilising", variant_id: "", item_label: "", quantity: "1", unit_cost_usd: "0", yield_qty: "0", yield_unit: "tons", revenue_usd: "0", notes: "" });

    const reload = async () => {
        const res = await axios.get("/farm-estate/overview");
        if (res.data?.data) setD(res.data.data);
    };

    const submit = async (url: string, payload: Record<string, any>, onDone?: () => void) => {
        setBusy(true);
        setNotice("");
        try {
            const res = await axios.post(url, payload);
            await reload();
            setNotice(res.data?.message || "Saved successfully.");
            onDone?.();
        } catch (e: any) {
            setNotice(e?.response?.data?.message || "Failed to save.");
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="suite-page">
            <div className="stat-grid" style={{ marginBottom: 16 }}>
                <section className="stat-card">
                    <div><span>Farm Land & Planted Area</span><Layers size={17} /></div>
                    <strong>{d.kpis.planted_hectares} / {d.kpis.total_hectares} Ha</strong>
                    <small>{d.kpis.active_seasons} active crop season(s)</small>
                </section>
                <section className="stat-card">
                    <div><span>Livestock & Poultry</span><Sprout size={17} /></div>
                    <strong>{d.kpis.total_livestock.toLocaleString()}</strong>
                    <small>{d.herds.length} registered herd(s) / flock(s)</small>
                </section>
                <section className="stat-card">
                    <div><span>Total Farm Cost</span><Tractor size={17} /></div>
                    <strong>{fmt(d.kpis.total_cost_usd)}</strong>
                    <small>Avg {fmt(d.kpis.cost_per_ha)} / Ha</small>
                </section>
                <section className="stat-card">
                    <div><span>Net Farm Margin</span><TrendingUp size={17} /></div>
                    <strong style={{ color: d.kpis.net_margin_usd >= 0 ? "#065f46" : "#b91c1c" }}>{fmt(d.kpis.net_margin_usd)}</strong>
                    <small>Revenue: {fmt(d.kpis.total_revenue_usd)}</small>
                </section>
            </div>

            {notice && <div className="banner-info" style={{ marginBottom: 12 }}>{notice}</div>}

            <div className="erp-tabs" style={{ marginBottom: 16 }}>
                <button type="button" className={`erp-tab${tab === "overview" ? " is-active" : ""}`} onClick={() => setTab("overview")}>Overview & Agro Sync</button>
                <button type="button" className={`erp-tab${tab === "blocks" ? " is-active" : ""}`} onClick={() => setTab("blocks")}>Land Blocks & Crop Seasons</button>
                <button type="button" className={`erp-tab${tab === "livestock" ? " is-active" : ""}`} onClick={() => setTab("livestock")}>Livestock, Dairy & Poultry</button>
                <button type="button" className={`erp-tab${tab === "operations" ? " is-active" : ""}`} onClick={() => setTab("operations")}>Store-to-Field Costing & Harvest</button>
            </div>

            {tab === "overview" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Integrated Zimbabwe Agriculture Ecosystem</h3>
                        <p className="muted" style={{ marginBottom: 12 }}>
                            Connected live with your existing Betterlink One Agriculture modules (TIMB Tobacco Contract Growing, Fertiliser Plant & Soil Labs, and Multi-Warehouse Farm Stores).
                        </p>
                        <div className="stat-grid">
                            <div className="stat-card">
                                <span>TIMB Tobacco Growers</span>
                                <strong>{d.agro_integration.tobacco_growers}</strong>
                                <small>{d.agro_integration.tobacco_bales_delivered} bales delivered</small>
                            </div>
                            <div className="stat-card">
                                <span>Fertiliser Plant Batches</span>
                                <strong>{d.agro_integration.fertiliser_batches}</strong>
                                <small>{d.agro_integration.soil_recommendations} soil lab reports</small>
                            </div>
                            <div className="stat-card">
                                <span>Farm Blocks / Paddocks</span>
                                <strong>{d.blocks.length}</strong>
                                <small>{d.kpis.total_hectares} Ha total estate</small>
                            </div>
                            <div className="stat-card">
                                <span>Logged Field Operations</span>
                                <strong>{d.operations.length}</strong>
                                <small>Inputs, labour, fuel & harvest</small>
                            </div>
                        </div>
                    </section>
                </div>
            )}

            {tab === "blocks" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3><Plus size={15} /> Register Farm Block / Field / Paddock</h3>
                        <div className="form-grid" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 10 }}>
                            <input placeholder="Block Code (e.g. BLK-A)" value={blockForm.code} onChange={(e) => setBlockForm({ ...blockForm, code: e.target.value })} />
                            <input placeholder="Block Name (e.g. North Pivot)" value={blockForm.name} onChange={(e) => setBlockForm({ ...blockForm, name: e.target.value })} />
                            <input type="number" step="0.1" placeholder="Hectares" value={blockForm.hectares} onChange={(e) => setBlockForm({ ...blockForm, hectares: e.target.value })} />
                            <select value={blockForm.irrigation_type} onChange={(e) => setBlockForm({ ...blockForm, irrigation_type: e.target.value })}>
                                <option value="pivot">Centre Pivot</option>
                                <option value="drip">Drip Irrigation</option>
                                <option value="sprinkler">Sprinkler</option>
                                <option value="dryland">Dryland / Rainfed</option>
                            </select>
                            <select value={blockForm.enterprise_type} onChange={(e) => setBlockForm({ ...blockForm, enterprise_type: e.target.value })}>
                                <option value="crop">Row Crops</option>
                                <option value="horticulture">Horticulture / Greenhouse</option>
                                <option value="orchard">Orchard (Macadamia / Citrus)</option>
                                <option value="pasture">Pasture / Grazing</option>
                            </select>
                            <button type="button" className="primary" disabled={busy || !blockForm.code || !blockForm.name} onClick={() => void submit("/farm-estate/blocks", blockForm, () => setBlockForm({ code: "", name: "", hectares: "", soil_type: "Red Clay Loam", irrigation_type: "pivot", enterprise_type: "crop", notes: "" }))}>
                                Save Block
                            </button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Start Crop Season on a Block</h3>
                        <div className="form-grid" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 10 }}>
                            <select value={seasonForm.block_id} onChange={(e) => setSeasonForm({ ...seasonForm, block_id: e.target.value })}>
                                <option value="">Select Block…</option>
                                {d.blocks.map((b) => <option key={b.id} value={b.id}>{b.code} · {b.name} ({b.hectares} Ha)</option>)}
                            </select>
                            <input placeholder="Season (e.g. 2026/27 Summer)" value={seasonForm.season_name} onChange={(e) => setSeasonForm({ ...seasonForm, season_name: e.target.value })} />
                            <input placeholder="Crop (e.g. Maize, Wheat, Tobacco)" value={seasonForm.crop_name} onChange={(e) => setSeasonForm({ ...seasonForm, crop_name: e.target.value })} />
                            <input placeholder="Seed Variety (e.g. SC 513)" value={seasonForm.variety} onChange={(e) => setSeasonForm({ ...seasonForm, variety: e.target.value })} />
                            <input type="number" step="0.1" placeholder="Planted Ha" value={seasonForm.planted_hectares} onChange={(e) => setSeasonForm({ ...seasonForm, planted_hectares: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Season Budget USD" value={seasonForm.budget_usd} onChange={(e) => setSeasonForm({ ...seasonForm, budget_usd: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !seasonForm.block_id || !seasonForm.crop_name} onClick={() => void submit("/farm-estate/seasons", seasonForm)}>
                                Start Season
                            </button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Active & Historical Crop Seasons</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Season</th><th>Crop / Variety</th><th>Planted Ha</th><th>Budget</th><th>Actual Cost</th><th>Yield (t)</th><th>Revenue</th><th>Status</th></tr></thead>
                                <tbody>
                                    {d.seasons.map((s) => (
                                        <tr key={s.id}>
                                            <td><strong>{s.season_name}</strong></td>
                                            <td>{s.crop_name} {s.variety ? `(${s.variety})` : ""}</td>
                                            <td>{s.planted_hectares} Ha</td>
                                            <td>{fmt(s.budget_usd)}</td>
                                            <td>{fmt(s.actual_cost_usd)}</td>
                                            <td>{s.actual_yield_tons} / {s.expected_yield_tons} t</td>
                                            <td>{fmt(s.revenue_usd)}</td>
                                            <td><span className="pill">{s.status}</span></td>
                                        </tr>
                                    ))}
                                    {!d.seasons.length && <tr><td colSpan={8} className="muted">No crop seasons yet. Add a block above to begin.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "livestock" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Register Livestock Herd / Poultry Flock</h3>
                        <div className="form-grid" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 10 }}>
                            <input placeholder="Herd / Flock Code" value={herdForm.herd_code} onChange={(e) => setHerdForm({ ...herdForm, herd_code: e.target.value })} />
                            <select value={herdForm.species} onChange={(e) => setHerdForm({ ...herdForm, species: e.target.value })}>
                                <option value="cattle">Beef Cattle</option>
                                <option value="dairy">Dairy Herd</option>
                                <option value="broilers">Broiler Poultry</option>
                                <option value="layers">Layer Poultry</option>
                                <option value="pigs">Piggery</option>
                                <option value="goats">Goats / Sheep</option>
                            </select>
                            <input placeholder="Breed (e.g. Brahman, Cobb 500)" value={herdForm.breed} onChange={(e) => setHerdForm({ ...herdForm, breed: e.target.value })} />
                            <input type="number" placeholder="Initial Head Count" value={herdForm.initial_count} onChange={(e) => setHerdForm({ ...herdForm, initial_count: e.target.value })} />
                            <input type="date" title="Next Vaccination" value={herdForm.next_vaccination_date} onChange={(e) => setHerdForm({ ...herdForm, next_vaccination_date: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !herdForm.herd_code} onClick={() => void submit("/farm-estate/herds", herdForm, () => setHerdForm({ herd_code: "", species: "broilers", breed: "Cobb 500", initial_count: "", next_vaccination_date: "", next_dipping_date: "", notes: "" }))}>
                                Save Herd / Flock
                            </button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Registered Herds & Flocks</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code</th><th>Species / Breed</th><th>Current Head</th><th>Births / Mortality</th><th>Feed + Vet Cost</th><th>Revenue</th><th>Next Vaccination</th></tr></thead>
                                <tbody>
                                    {d.herds.map((h) => (
                                        <tr key={h.id}>
                                            <td><strong>{h.herd_code}</strong></td>
                                            <td>{h.species} {h.breed ? `· ${h.breed}` : ""}</td>
                                            <td><strong>{h.current_count}</strong></td>
                                            <td>+{h.births_count} / -{h.mortality_count}</td>
                                            <td>{fmt(Number(h.feed_cost_usd) + Number(h.vet_cost_usd))}</td>
                                            <td>{fmt(h.revenue_usd)}</td>
                                            <td>{h.next_vaccination_date || "—"}</td>
                                        </tr>
                                    ))}
                                    {!d.herds.length && <tr><td colSpan={7} className="muted">No herds or flocks registered yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "operations" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Log Store-to-Field Input Issue, Labour, Veterinary or Harvest</h3>
                        <div className="form-grid" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 10 }}>
                            <select value={opForm.operation_type} onChange={(e) => setOpForm({ ...opForm, operation_type: e.target.value })}>
                                <option value="planting">Seed Planting</option>
                                <option value="fertilising">Fertiliser Application</option>
                                <option value="spraying">Agro-Chemical Spraying</option>
                                <option value="fuel">Tractor / Diesel Cost</option>
                                <option value="labour">Casual / Seasonal Labour</option>
                                <option value="feeding">Livestock Feeding</option>
                                <option value="vaccination">Vaccination / Dipping</option>
                                <option value="harvest">Harvest & Offtake Sale</option>
                                <option value="birth">Livestock Births</option>
                                <option value="mortality">Livestock Mortality</option>
                            </select>
                            <select value={opForm.crop_season_id} onChange={(e) => setOpForm({ ...opForm, crop_season_id: e.target.value })}>
                                <option value="">Crop Season (optional)…</option>
                                {d.seasons.map((s) => <option key={s.id} value={s.id}>{s.season_name} · {s.crop_name}</option>)}
                            </select>
                            <select value={opForm.herd_id} onChange={(e) => setOpForm({ ...opForm, herd_id: e.target.value })}>
                                <option value="">Livestock Herd (optional)…</option>
                                {d.herds.map((h) => <option key={h.id} value={h.id}>{h.herd_code} · {h.species}</option>)}
                            </select>
                            <select value={opForm.variant_id} onChange={(e) => setOpForm({ ...opForm, variant_id: e.target.value })}>
                                <option value="">Farm Store Item (optional)…</option>
                                {d.variants.map((v) => <option key={v.id} value={v.id}>{v.product?.name || v.name} ({v.sku})</option>)}
                            </select>
                            <input type="number" step="0.01" placeholder="Quantity" value={opForm.quantity} onChange={(e) => setOpForm({ ...opForm, quantity: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Unit Cost USD" value={opForm.unit_cost_usd} onChange={(e) => setOpForm({ ...opForm, unit_cost_usd: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Harvest Yield (tons)" value={opForm.yield_qty} onChange={(e) => setOpForm({ ...opForm, yield_qty: e.target.value })} />
                            <input type="number" step="0.01" placeholder="Sale Revenue USD" value={opForm.revenue_usd} onChange={(e) => setOpForm({ ...opForm, revenue_usd: e.target.value })} />
                            <button type="button" className="primary" disabled={busy} onClick={() => void submit("/farm-estate/operations", opForm)}>
                                Record Operation
                            </button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Recent Farm Operations & Harvest Log</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Date</th><th>Operation</th><th>Item / Notes</th><th>Qty</th><th>Cost</th><th>Yield</th><th>Revenue</th></tr></thead>
                                <tbody>
                                    {d.operations.map((o) => (
                                        <tr key={o.id}>
                                            <td>{o.operation_date}</td>
                                            <td><span className="pill">{o.operation_type}</span></td>
                                            <td>{o.item_label || o.notes || "—"}</td>
                                            <td>{o.quantity}</td>
                                            <td>{fmt(o.total_cost_usd)}</td>
                                            <td>{Number(o.yield_qty) > 0 ? `${o.yield_qty} ${o.yield_unit || ""}` : "—"}</td>
                                            <td>{Number(o.revenue_usd) > 0 ? fmt(o.revenue_usd) : "—"}</td>
                                        </tr>
                                    ))}
                                    {!d.operations.length && <tr><td colSpan={7} className="muted">No operations logged yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}
        </div>
    );
}
