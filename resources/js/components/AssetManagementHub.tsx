import React, { useState } from "react";
import { TrendingUp, ShieldCheck, Landmark, Sparkles, Plus, Printer, AlertTriangle } from "lucide-react";

export type AssetManagementData = {
    summary: {
        total_aum_usd: number;
        mandates_count: number;
        unrealized_gain_usd: number;
        ipec_non_compliant: number;
        fee_revenue_usd: number;
    };
    mandates: Array<any>;
    holdings: Array<any>;
    billings: Array<any>;
    permissions: { can_manage: boolean };
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function AssetManagementHub({ initialData }: { initialData?: AssetManagementData }) {
    const [data, setData] = useState<AssetManagementData | null>(initialData ?? null);
    const [tab, setTab] = useState<"mandates" | "holdings" | "fees" | "ai_cio">("mandates");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [aiCio, setAiCio] = useState<any>(null);

    const [mForm, setMForm] = useState({ client_or_fund_name: "", mandate_type: "pension_fund", custodian_bank: "Stanbic Nominees", units_in_issue: "100000", management_fee_pct: "1.5", prescribed_asset_min_pct: "20", cash_balance_usd: "25000" });
    const [hForm, setHForm] = useState({ mandate_id: "", asset_class: "zse_equity", instrument_name: "", ticker_or_isin: "", quantity: "1000", cost_basis_usd: "50000", market_value_usd: "62000", is_prescribed_asset: false });
    const [feeForm, setFeeForm] = useState({ mandate_id: "", period_label: `Q${Math.ceil((new Date().getMonth() + 1) / 3)} ${new Date().getFullYear()}`, performance_fee_usd: "0" });

    const post = async (url: string, payload: Record<string, any>, msg: string) => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fetch(url, {
                method: "POST",
                headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
                body: JSON.stringify(payload),
            });
            const json = await res.json();
            if (!res.ok) setError(json.message || "Request failed.");
            else {
                if (json.dashboard) setData(json.dashboard);
                setNotice(msg);
            }
        } finally {
            setBusy(false);
        }
    };

    const runAiCio = async () => {
        setBusy(true);
        try {
            const res = await fetch("/asset-management/ai-commentary", { headers: { Accept: "application/json" } });
            if (res.ok) {
                setAiCio(await res.json());
                setNotice("AI Investment & IPEC Compliance Commentary generated.");
            }
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <section className="panel">Loading Asset Management &amp; Wealth Suite…</section>;

    const defaultMandateId = data.mandates[0]?.id ? String(data.mandates[0].id) : "";

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            <section className="panel" style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: "0.75rem", borderLeft: "4px solid #0d5c46" }}>
                <div>
                    <strong style={{ display: "flex", alignItems: "center", gap: 8 }}>
                        <Landmark size={19} /> Asset Management, Investment Funds &amp; SECZ / IPEC Compliance
                    </strong>
                    <div className="muted" style={{ fontSize: "0.85rem" }}>
                        Client mandates &amp; unit trusts, ZSE/VFEX/Money Market/Property NAV engine, IPEC Prescribed Asset checks &amp; automated AUM fee billing to GL.
                    </div>
                </div>
                <div style={{ display: "flex", gap: 8 }}>
                    <button className="primary" onClick={() => { setTab("ai_cio"); runAiCio(); }} disabled={busy}><Sparkles size={14} /> AI CIO Commentary</button>
                    <button className="secondary" onClick={() => window.print()}><Printer size={14} /> Print Valuation</button>
                </div>
            </section>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            <div className="stat-grid">
                <section className="stat-card"><div><span>Total AUM</span><Landmark size={18} /></div><strong>${data.summary.total_aum_usd.toLocaleString()}</strong><small>{data.summary.mandates_count} active funds / mandates</small></section>
                <section className="stat-card"><div><span>Unrealized Gain / Loss</span><TrendingUp size={18} /></div><strong style={{ color: data.summary.unrealized_gain_usd >= 0 ? "#065f46" : "#b91c1c" }}>${data.summary.unrealized_gain_usd.toLocaleString()}</strong><small>Mark-to-market vs. cost</small></section>
                <section className="stat-card"><div><span>IPEC Prescribed Alerts</span><AlertTriangle size={18} /></div><strong style={{ color: data.summary.ipec_non_compliant > 0 ? "#b91c1c" : "#065f46" }}>{data.summary.ipec_non_compliant}</strong><small>Mandates below min %</small></section>
                <section className="stat-card"><div><span>Fee Revenue Billed</span><ShieldCheck size={18} /></div><strong>${data.summary.fee_revenue_usd.toLocaleString()}</strong><small>Auto-posted to GL</small></section>
            </div>

            <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap" }}>
                {([
                    ["mandates", "1. Funds, Mandates & IPEC Compliance"],
                    ["holdings", "2. Multi-Asset Holdings (ZSE / VFEX / PA)"],
                    ["fees", "3. AUM Management & Performance Fees"],
                    ["ai_cio", "4. AI CIO Quarterly Commentary"],
                ] as const).map(([k, l]) => (
                    <button key={k} className={tab === k ? "primary" : "secondary"} onClick={() => setTab(k)}>{l}</button>
                ))}
            </div>

            {tab === "mandates" && (
                <section className="panel">
                    <h2>Client Mandates, Unit Trusts &amp; Live NAV</h2>
                    {data.permissions.can_manage && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/asset-management/mandates", { ...mForm, units_in_issue: Number(mForm.units_in_issue || 100000), management_fee_pct: Number(mForm.management_fee_pct || 1.5), prescribed_asset_min_pct: Number(mForm.prescribed_asset_min_pct || 20), cash_balance_usd: Number(mForm.cash_balance_usd || 0) }, "Mandate / Fund registered."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.7rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Fund / Client Name<input required value={mForm.client_or_fund_name} onChange={(e) => setMForm({ ...mForm, client_or_fund_name: e.target.value })} placeholder="e.g. Zimbabwe Pension Balanced Fund" /></label>
                            <label className="field">Mandate Type<select value={mForm.mandate_type} onChange={(e) => setMForm({ ...mForm, mandate_type: e.target.value })}><option value="pension_fund">Pension Fund (IPEC)</option><option value="unit_trust">Unit Trust (SECZ)</option><option value="institutional">Institutional Mandate</option><option value="private_wealth">Private Wealth</option><option value="reit">Property Fund / REIT</option></select></label>
                            <label className="field">Custodian Bank<input value={mForm.custodian_bank} onChange={(e) => setMForm({ ...mForm, custodian_bank: e.target.value })} /></label>
                            <label className="field">Mgmt Fee % p.a.<input type="number" step="0.1" value={mForm.management_fee_pct} onChange={(e) => setMForm({ ...mForm, management_fee_pct: e.target.value })} /></label>
                            <label className="field">IPEC PA Min %<input type="number" step="1" value={mForm.prescribed_asset_min_pct} onChange={(e) => setMForm({ ...mForm, prescribed_asset_min_pct: e.target.value })} /></label>
                            <label className="field">Cash Balance ($)<input type="number" value={mForm.cash_balance_usd} onChange={(e) => setMForm({ ...mForm, cash_balance_usd: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={14} /> Add Mandate</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Code &amp; Fund</th><th>NAV (AUM)</th><th>Unit Price</th><th>Prescribed Assets %</th><th>IPEC Status</th></tr></thead>
                            <tbody>
                                {data.mandates.map((m) => (
                                    <tr key={m.id}>
                                        <td><strong>{m.mandate_code}</strong> · {m.client_or_fund_name}<small style={{ display: "block" }}>{m.mandate_type.replace("_", " ").toUpperCase()} · {m.custodian_bank}</small></td>
                                        <td><strong>${Number(m.nav_usd).toLocaleString()}</strong></td>
                                        <td>${Number(m.unit_price_usd).toFixed(4)}</td>
                                        <td><strong>{m.prescribed_asset_pct}%</strong> (Min {m.prescribed_asset_min_pct}%)</td>
                                        <td><span className="soft-badge" style={!m.ipec_compliant ? { background: "#fee2e2", color: "#991b1b" } : undefined}>{m.ipec_compliant ? "COMPLIANT" : "BREACH"}</span></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "holdings" && (
                <section className="panel">
                    <h2>Multi-Asset Portfolio Holdings (ZSE / VFEX / Money Market / Prescribed Assets / Property)</h2>
                    {data.permissions.can_manage && data.mandates.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/asset-management/holdings", { ...hForm, mandate_id: Number(hForm.mandate_id || defaultMandateId), quantity: Number(hForm.quantity || 1), cost_basis_usd: Number(hForm.cost_basis_usd || 0), market_value_usd: Number(hForm.market_value_usd || 0) }, "Portfolio holding added & NAV recalculated."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.7rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Mandate<select value={hForm.mandate_id || defaultMandateId} onChange={(e) => setHForm({ ...hForm, mandate_id: e.target.value })}>{data.mandates.map((m) => <option key={m.id} value={m.id}>{m.mandate_code} — {m.client_or_fund_name}</option>)}</select></label>
                            <label className="field">Asset Class<select value={hForm.asset_class} onChange={(e) => setHForm({ ...hForm, asset_class: e.target.value, is_prescribed_asset: e.target.value === "prescribed_asset" })}><option value="zse_equity">ZSE Equity</option><option value="vfex_equity">VFEX Equity (USD)</option><option value="prescribed_asset">IPEC Prescribed Asset Bond</option><option value="money_market">Money Market / T-Bills</option><option value="direct_property">Direct Property / REIT</option></select></label>
                            <label className="field">Instrument<input required value={hForm.instrument_name} onChange={(e) => setHForm({ ...hForm, instrument_name: e.target.value })} placeholder="e.g. Delta Corp / IDBZ Infra Bond" /></label>
                            <label className="field">Cost Basis ($)<input required type="number" value={hForm.cost_basis_usd} onChange={(e) => setHForm({ ...hForm, cost_basis_usd: e.target.value })} /></label>
                            <label className="field">Market Value ($)<input required type="number" value={hForm.market_value_usd} onChange={(e) => setHForm({ ...hForm, market_value_usd: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={14} /> Add Holding</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Instrument</th><th>Class</th><th>Cost Basis</th><th>Market Value</th><th>Gain / Loss</th><th>Prescribed</th></tr></thead>
                            <tbody>
                                {data.holdings.map((h) => (
                                    <tr key={h.id}>
                                        <td><strong>{h.instrument_name}</strong></td>
                                        <td>{h.asset_class.replace("_", " ").toUpperCase()}</td>
                                        <td>${Number(h.cost_basis_usd).toLocaleString()}</td>
                                        <td><strong>${Number(h.market_value_usd).toLocaleString()}</strong></td>
                                        <td style={{ color: Number(h.market_value_usd) - Number(h.cost_basis_usd) >= 0 ? "#065f46" : "#b91c1c" }}>${(Number(h.market_value_usd) - Number(h.cost_basis_usd)).toLocaleString()}</td>
                                        <td>{h.is_prescribed_asset ? <span className="soft-badge">YES</span> : "—"}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "fees" && (
                <section className="panel">
                    <h2>Automated Quarterly AUM Management &amp; Performance Fee Billing → Live GL</h2>
                    {data.permissions.can_manage && data.mandates.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/asset-management/bill-fee", { mandate_id: Number(feeForm.mandate_id || defaultMandateId), period_label: feeForm.period_label, performance_fee_usd: Number(feeForm.performance_fee_usd || 0) }, "AUM Fee billed & posted to live General Ledger!"); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.7rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Mandate<select value={feeForm.mandate_id || defaultMandateId} onChange={(e) => setFeeForm({ ...feeForm, mandate_id: e.target.value })}>{data.mandates.map((m) => <option key={m.id} value={m.id}>{m.mandate_code} — {m.client_or_fund_name} ({m.management_fee_pct}%)</option>)}</select></label>
                            <label className="field">Period Label<input required value={feeForm.period_label} onChange={(e) => setFeeForm({ ...feeForm, period_label: e.target.value })} /></label>
                            <label className="field">Performance Fee ($)<input type="number" step="0.01" value={feeForm.performance_fee_usd} onChange={(e) => setFeeForm({ ...feeForm, performance_fee_usd: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={14} /> Bill &amp; Post Fee to GL</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Billing # &amp; Period</th><th>AUM Basis</th><th>Mgmt Fee</th><th>Perf Fee</th><th>Total Fee</th><th>GL Journal</th></tr></thead>
                            <tbody>
                                {data.billings.map((b) => (
                                    <tr key={b.id}><td><strong>{b.billing_number}</strong> · {b.period_label}</td><td>${Number(b.aum_basis_usd).toLocaleString()}</td><td>${Number(b.management_fee_usd).toLocaleString()}</td><td>${Number(b.performance_fee_usd).toLocaleString()}</td><td><strong>${Number(b.total_fee_usd).toLocaleString()}</strong></td><td><code>{b.journal_number || "—"}</code></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "ai_cio" && (
                <section className="panel" style={{ borderLeft: "4px solid #0d5c46" }}>
                    <h2>AI Chief Investment Officer (CIO) &amp; IPEC Compliance Commentary</h2>
                    {!aiCio ? (
                        <button className="primary" onClick={runAiCio} disabled={busy}><Sparkles size={14} /> Generate AI CIO Commentary</button>
                    ) : (
                        <div>
                            <strong style={{ fontSize: 16 }}>{aiCio.headline}</strong>
                            <p>{aiCio.market_view}</p>
                            <p style={{ color: "#065f46" }}><strong>IPEC Compliance:</strong> {aiCio.ipec_compliance_note}</p>
                            <ul>{(aiCio.recommendations || []).map((r: string, i: number) => <li key={i}>{r}</li>)}</ul>
                        </div>
                    )}
                </section>
            )}
        </div>
    );
}
