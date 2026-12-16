import React, { useEffect, useState } from "react";
import axios from "axios";
import { Sparkles, Award, BarChart3, CheckCircle2, RefreshCw } from "lucide-react";

export default function FleetIntelligencePanel({ canManage }: { canManage: boolean }) {
    const [range, setRange] = useState({
        from: `${new Date().getFullYear()}-01-01`,
        to: `${new Date().getFullYear()}-12-31`,
    });
    const [data, setData] = useState<any>(null);
    const [ai, setAi] = useState<any>(null);
    const [busy, setBusy] = useState(false);
    const [msg, setMsg] = useState<string | null>(null);

    const [bonusRule, setBonusRule] = useState({
        period_label: new Date().toISOString().slice(0, 7),
        bonus_per_trip_usd: "25",
        fuel_saving_bonus_usd: "50",
        target_l100km: "38",
        theft_penalty_usd: "100",
    });

    const load = async () => {
        setBusy(true);
        try {
            const res = await axios.get(`/assets/intelligence?from=${range.from}&to=${range.to}`);
            setData(res.data);
        } finally {
            setBusy(false);
        }
    };

    useEffect(() => {
        load();
    }, []);

    const runAi = async () => {
        setBusy(true);
        try {
            const res = await axios.post("/assets/intelligence/ai-advisory", range);
            setAi(res.data);
        } finally {
            setBusy(false);
        }
    };

    const calcBonuses = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setMsg(null);
        try {
            const res = await axios.post("/assets/bonuses/calculate", {
                ...bonusRule,
                bonus_per_trip_usd: Number(bonusRule.bonus_per_trip_usd),
                fuel_saving_bonus_usd: Number(bonusRule.fuel_saving_bonus_usd),
                target_l100km: Number(bonusRule.target_l100km),
                theft_penalty_usd: Number(bonusRule.theft_penalty_usd),
                from: range.from,
                to: range.to,
            });
            setData(res.data.analytics);
            setMsg(`Calculated performance bonuses for ${res.data.bonuses.length} driver(s).`);
        } finally {
            setBusy(false);
        }
    };

    const syncPayroll = async (bonusId: number) => {
        setBusy(true);
        setMsg(null);
        try {
            const res = await axios.post(`/assets/bonuses/${bonusId}/sync-payroll`);
            setData(res.data.analytics);
            setMsg(`Bonus for ${res.data.bonus.driver_name} ($${res.data.bonus.net_bonus_usd}) approved & synced to Payroll/GL!`);
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <section className="panel"><p className="muted">Loading Fleet Intelligence, Tyre Brand Analytics &amp; Driver Scorecards…</p></section>;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem", marginBottom: 20 }}>
            <section className="panel" style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 10 }}>
                <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
                    <BarChart3 size={20} color="#0f766e" />
                    <strong>Fleet Revenue/Cost Contribution, AI Disposal, Tyre Brands &amp; Driver Bonuses</strong>
                </div>
                <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
                    <input type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} />
                    <input type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} />
                    <button className="secondary" disabled={busy} onClick={load}><RefreshCw size={14} /> Refresh</button>
                    <button className="primary" disabled={busy} onClick={runAi}><Sparkles size={14} /> AI Disposal &amp; Tyre Advisory</button>
                </div>
            </section>

            {msg && <div className="notice success">{msg}</div>}

            {ai && (
                <section className="panel" style={{ borderLeft: "4px solid #0f766e", background: "#f0fdf4" }}>
                    <strong style={{ display: "flex", alignItems: "center", gap: 6, color: "#065f46" }}><Sparkles size={16} /> Fleet AI Advisory ({ai.source})</strong>
                    <p style={{ margin: "8px 0" }}>{ai.executive_summary}</p>
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(220px, 1fr))", gap: 10, fontSize: 12.5 }}>
                        <div><strong>Disposal / Replace Candidates</strong><ul>{(ai.disposal_recommendations ?? []).map((x: string, i: number) => <li key={i}>{x}</li>)}</ul></div>
                        <div><strong>Tyre Brand Verdict</strong><p style={{ marginTop: 4 }}>{ai.tyre_brand_verdict}</p></div>
                        <div><strong>Driver Coaching</strong><ul>{(ai.driver_coaching ?? []).map((x: string, i: number) => <li key={i}>{x}</li>)}</ul></div>
                    </div>
                </section>
            )}

            {/* 1. TRUCK REVENUE & COST CONTRIBUTION + DISPOSAL */}
            <section className="panel">
                <h3>1. Truck / Asset Revenue &amp; Cost Contribution (% of Fleet) + Disposal Advisor</h3>
                <div className="table-wrap">
                    <table>
                        <thead><tr><th>Asset / Reg</th><th>Revenue ($ / % Share)</th><th>Total Cost ($ / % Share)</th><th>Net Contribution</th><th>Maint / NBV</th><th>AI Recommendation</th></tr></thead>
                        <tbody>
                            {data.assets_contribution.map((a: any) => (
                                <tr key={a.id}>
                                    <td><strong>{a.registration_number}</strong> <small style={{ display: "block" }}>{a.name}</small></td>
                                    <td>${a.revenue_usd.toLocaleString()} ({a.revenue_share_percent}%)</td>
                                    <td>${a.total_cost_usd.toLocaleString()} ({a.cost_share_percent}%) <small style={{ display: "block" }}>F:${a.fuel_cost_usd} · M:${a.maintenance_cost_usd} · T:${a.tyre_cost_usd}</small></td>
                                    <td style={{ color: a.net_contribution_usd >= 0 ? "#065f46" : "#b91c1c", fontWeight: 700 }}>${a.net_contribution_usd.toLocaleString()}</td>
                                    <td>{a.maint_to_nbv_percent}%</td>
                                    <td>
                                        <span className="soft-badge" style={a.recommendation === "DISPOSE_REPLACE" ? { background: "#fee2e2", color: "#991b1b" } : a.recommendation === "MONITOR_OVERHAUL" ? { background: "#fef3c7", color: "#92400e" } : { background: "#d1fae5", color: "#065f46" }}>
                                            {a.recommendation.replace("_", " / ")}
                                        </span>
                                        <small style={{ display: "block" }}>{a.reason}</small>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            {/* 2. TYRE BRAND PERFORMANCE */}
            <section className="panel">
                <h3>2. Tyre Brand Performance Benchmark (Cost per 1,000 km)</h3>
                <div className="table-wrap">
                    <table>
                        <thead><tr><th>Tyre Brand</th><th>Tyres Fitted</th><th>Avg km / Tyre</th><th>Total Spend</th><th>Cost / 1,000 km</th><th>Burst / Damage %</th></tr></thead>
                        <tbody>
                            {data.tyre_brands.length === 0 ? (
                                <tr><td colSpan={6} className="muted">Fit tyres with odometer readings on your vehicles to benchmark brands.</td></tr>
                            ) : (
                                data.tyre_brands.map((tb: any) => (
                                    <tr key={tb.brand}>
                                        <td><strong>{tb.brand}</strong></td>
                                        <td>{tb.tyres_count}</td>
                                        <td>{tb.avg_km_per_tyre.toLocaleString()} km</td>
                                        <td>${tb.total_cost_usd.toLocaleString()}</td>
                                        <td><strong>${tb.cost_per_1000km_usd}</strong></td>
                                        <td>{tb.damage_rate_percent}% ({tb.damaged_count})</td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </section>

            {/* 3. DRIVER SCORECARD & TRIP BONUS -> PAYROLL */}
            <section className="panel">
                <h3 style={{ display: "flex", alignItems: "center", gap: 8 }}><Award size={18} /> 3. Driver / Operator Analytics &amp; Performance Trip Bonus → Payroll</h3>
                {canManage && (
                    <form onSubmit={calcBonuses} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(145px, 1fr))", gap: 10, margin: "10px 0 14px", alignItems: "end" }}>
                        <label className="field">Payroll Period<input required value={bonusRule.period_label} onChange={(e) => setBonusRule({ ...bonusRule, period_label: e.target.value })} placeholder="2026-12" /></label>
                        <label className="field">Bonus / Trip ($)<input type="number" value={bonusRule.bonus_per_trip_usd} onChange={(e) => setBonusRule({ ...bonusRule, bonus_per_trip_usd: e.target.value })} /></label>
                        <label className="field">Fuel Saving Bonus ($)<input type="number" value={bonusRule.fuel_saving_bonus_usd} onChange={(e) => setBonusRule({ ...bonusRule, fuel_saving_bonus_usd: e.target.value })} /></label>
                        <label className="field">Target L/100km<input type="number" value={bonusRule.target_l100km} onChange={(e) => setBonusRule({ ...bonusRule, target_l100km: e.target.value })} /></label>
                        <label className="field">Theft Penalty ($)<input type="number" value={bonusRule.theft_penalty_usd} onChange={(e) => setBonusRule({ ...bonusRule, theft_penalty_usd: e.target.value })} /></label>
                        <button className="primary" type="submit" disabled={busy}>Calculate Driver Bonuses</button>
                    </form>
                )}

                <div className="table-wrap">
                    <table>
                        <thead><tr><th>Driver / Period</th><th>Trips &amp; Revenue</th><th>Fuel L/100km</th><th>Theft Alerts</th><th>Score</th><th>Net Bonus (Base + Fuel − Pen)</th><th>Payroll Sync</th></tr></thead>
                        <tbody>
                            {data.bonuses.length === 0 ? (
                                data.drivers.map((d: any) => (
                                    <tr key={d.driver_name}>
                                        <td><strong>{d.driver_name}</strong></td>
                                        <td>{d.trips_completed} trips · ${d.revenue_generated_usd.toLocaleString()}</td>
                                        <td>{d.fuel_efficiency_l100km || "—"}</td>
                                        <td>{d.theft_alerts_count}</td>
                                        <td><strong>{d.performance_score}/100</strong></td>
                                        <td className="muted">Click Calculate Driver Bonuses</td>
                                        <td>—</td>
                                    </tr>
                                ))
                            ) : (
                                data.bonuses.map((b: any) => (
                                    <tr key={b.id}>
                                        <td><strong>{b.driver_name}</strong> <small style={{ display: "block" }}>{b.period_label}</small></td>
                                        <td>{b.trips_completed} trips · ${Number(b.revenue_generated_usd).toLocaleString()}</td>
                                        <td>{b.fuel_efficiency_l100km || "—"}</td>
                                        <td style={{ color: b.theft_alerts_count > 0 ? "#b91c1c" : "#065f46" }}>{b.theft_alerts_count}</td>
                                        <td><strong>{b.performance_score}/100</strong></td>
                                        <td><strong>${b.net_bonus_usd}</strong> <small style={{ display: "block" }}>(${b.base_trip_bonus_usd} + ${b.fuel_saving_bonus_usd} − ${b.penalty_deduction_usd})</small></td>
                                        <td>
                                            {b.status === "synced_to_payroll" ? (
                                                <span className="soft-badge" style={{ background: "#d1fae5", color: "#065f46" }}><CheckCircle2 size={12} /> Synced to Payroll/GL</span>
                                            ) : canManage ? (
                                                <button className="primary" disabled={busy} onClick={() => syncPayroll(b.id)}>Approve &amp; Sync to Payroll</button>
                                            ) : (
                                                <span className="soft-badge">Draft</span>
                                            )}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    );
}
