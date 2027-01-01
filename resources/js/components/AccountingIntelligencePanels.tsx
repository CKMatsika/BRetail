import React, { useEffect, useState } from "react";
import {
    Landmark,
    TrendingUp,
    ArrowDownLeft,
    ArrowUpRight,
    Sparkles,
    Plus,
    Trash2,
    Pin,
    ShieldCheck,
    KeyRound,
    Printer,
    AlertTriangle,
    CheckCircle2,
} from "lucide-react";

type AccountOption = { id: number; code: string; name: string; type: string };

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";
const fmt = (n: number) => `$${Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export function AccountingIntelligencePanels({
    mode,
    accounts,
    onNavigate,
}: {
    mode: "overview" | "executive_pl" | "budgets" | "bank_rules" | "ai_audit";
    accounts: AccountOption[];
    onNavigate?: (tab: string) => void;
}) {
    const [data, setData] = useState<any>(null);
    const [selectedDivision, setSelectedDivision] = useState<string>("");
    const [cfoAi, setCfoAi] = useState<any>(null);
    const [forensic, setForensic] = useState<any>(null);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    const [budgetForm, setBudgetForm] = useState({
        account_id: "",
        fiscal_year: String(new Date().getFullYear()),
        annual_budget_usd: "",
        notes: "",
    });

    const [ruleForm, setRuleForm] = useState({
        rule_name: "",
        match_keyword: "",
        direction: "money_out",
        account_id: "",
        vat_rate: "15",
    });

    const [testNarration, setTestNarration] = useState({ narration: "", amount: "-250" });
    const [aiSuggestion, setAiSuggestion] = useState<any>(null);

    const [passForm, setPassForm] = useState({
        auditor_firm_name: "",
        auditor_name: "",
        auditor_email: "",
        fiscal_year: `FY${new Date().getFullYear()}`,
        valid_days: "14",
    });

    const loadOverview = async (divId = selectedDivision) => {
        const q = divId ? `?division_id=${divId}` : "";
        const res = await fetch(`/accounting/intelligence/overview${q}`, { headers: { Accept: "application/json" } });
        if (res.ok) setData(await res.json());
    };

    useEffect(() => {
        loadOverview(selectedDivision);
    }, [mode, selectedDivision]);

    const postJson = async (url: string, payload: Record<string, any>, okMsg: string, method = "POST") => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fetch(url, {
                method,
                headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
                body: method === "DELETE" ? undefined : JSON.stringify(payload),
            });
            const json = await res.json();
            if (!res.ok) {
                setError(json.message || "Action failed.");
                return null;
            }
            if (json.overview) setData(json.overview);
            else await loadOverview();
            setNotice(okMsg);
            return json;
        } finally {
            setBusy(false);
        }
    };

    const runCfoAi = async () => {
        setBusy(true);
        setError(null);
        try {
            const res = await fetch("/accounting/intelligence/ai-cfo-narrative", { headers: { Accept: "application/json" } });
            if (res.ok) {
                setCfoAi(await res.json());
                setNotice("AI CFO Executive Commentary generated.");
            }
        } finally {
            setBusy(false);
        }
    };

    const runForensicScan = async () => {
        setBusy(true);
        setError(null);
        try {
            const res = await fetch("/accounting/ai-audit-scan", { headers: { Accept: "application/json" } });
            if (res.ok) {
                setForensic(await res.json());
                setNotice("100% Population ISA 240 GL Forensic Scan completed.");
            }
        } finally {
            setBusy(false);
        }
    };

    const testAiCategory = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!testNarration.narration.trim()) return;
        setBusy(true);
        try {
            const res = await fetch("/accounting/intelligence/ai-categorize", {
                method: "POST",
                headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
                body: JSON.stringify({ narration: testNarration.narration, amount: Number(testNarration.amount || 0) }),
            });
            if (res.ok) setAiSuggestion(await res.json());
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <section className="panel">Loading Financial Intelligence…</section>;

    const maxBar = Math.max(
        1,
        ...(data.cashflow_6m || []).flatMap((m: any) => [Number(m.cash_in || 0), Number(m.cash_out || 0)])
    );

    const arTotal = Object.values(data.ar_buckets || {}).reduce((a: number, b: any) => a + Number(b || 0), 0) || 1;
    const apTotal = Object.values(data.ap_buckets || {}).reduce((a: number, b: any) => a + Number(b || 0), 0) || 1;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            {mode === "overview" && (
                <>
                    {(data.divisions || []).length > 0 && (
                        <section className="panel" style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 10, padding: "0.75rem 1rem" }}>
                            <div>
                                <strong>Operating Division Scope</strong>
                                <div className="muted" style={{ fontSize: 12 }}>Switch between Consolidated Group (all divisions) or inspect a standalone Operating Division.</div>
                            </div>
                            <select
                                value={selectedDivision}
                                onChange={(e) => setSelectedDivision(e.target.value)}
                                style={{ padding: "7px 12px", borderRadius: 8, border: "1px solid #cbd5e1", minWidth: 240, fontWeight: 600 }}
                            >
                                <option value="">Consolidated Group (All Divisions)</option>
                                {data.divisions.map((div: any) => (
                                    <option key={div.id} value={String(div.id)}>{div.code} — {div.name}</option>
                                ))}
                            </select>
                        </section>
                    )}

                    <div className="stat-grid">
                        <section
                            className="stat-card"
                            role="button"
                            tabIndex={0}
                            style={{ cursor: "pointer", transition: "transform 0.12s, box-shadow 0.12s" }}
                            onClick={() => onNavigate?.("cashbook")}
                            onKeyDown={(e) => e.key === "Enter" && onNavigate?.("cashbook")}
                            title="Open Cashbook & Bank Balances"
                        >
                            <div><span>Total Cash &amp; Bank</span><Landmark size={18} /></div>
                            <strong>{fmt(data.kpis.total_cash_usd)}</strong>
                            <small>Runway: {data.ratios.cash_runway_months} months · <span style={{ color: "#0d5c46", fontWeight: 700 }}>Open Cashbook →</span></small>
                        </section>
                        <section
                            className="stat-card"
                            role="button"
                            tabIndex={0}
                            style={{ cursor: "pointer", transition: "transform 0.12s, box-shadow 0.12s" }}
                            onClick={() => onNavigate?.("reports")}
                            onKeyDown={(e) => e.key === "Enter" && onNavigate?.("reports")}
                            title="Open Profit & Loss & Financial Reports"
                        >
                            <div><span>Net Profit YTD ({data.fiscal_year})</span><TrendingUp size={18} /></div>
                            <strong style={{ color: data.kpis.net_profit_ytd_usd >= 0 ? "#065f46" : "#b91c1c" }}>{fmt(data.kpis.net_profit_ytd_usd)}</strong>
                            <small>Gross: {data.ratios.gross_margin_pct}% · Net: {data.ratios.net_margin_pct}% · <span style={{ color: "#0d5c46", fontWeight: 700 }}>View P&amp;L →</span></small>
                        </section>
                        <section
                            className="stat-card"
                            role="button"
                            tabIndex={0}
                            style={{ cursor: "pointer", transition: "transform 0.12s, box-shadow 0.12s" }}
                            onClick={() => { window.location.href = "/sales?tab=invoices&status=outstanding"; }}
                            onKeyDown={(e) => { if (e.key === "Enter") window.location.href = "/sales?tab=invoices&status=outstanding"; }}
                            title="Open Unpaid Customer Invoices (Debtors)"
                        >
                            <div><span>Invoices Owed to You (AR)</span><ArrowDownLeft size={18} /></div>
                            <strong>{fmt(data.kpis.ar_owed_usd)}</strong>
                            <small>Debtor Days: {data.ratios.debtor_days}d · <span style={{ color: "#0d5c46", fontWeight: 700 }}>View Debtors →</span></small>
                        </section>
                        <section
                            className="stat-card"
                            role="button"
                            tabIndex={0}
                            style={{ cursor: "pointer", transition: "transform 0.12s, box-shadow 0.12s" }}
                            onClick={() => { window.location.href = "/purchasing?tab=bills&status=outstanding"; }}
                            onKeyDown={(e) => { if (e.key === "Enter") window.location.href = "/purchasing?tab=bills&status=outstanding"; }}
                            title="Open Unpaid Supplier Bills (Creditors)"
                        >
                            <div><span>Bills You Owe (AP)</span><ArrowUpRight size={18} /></div>
                            <strong>{fmt(data.kpis.ap_owed_usd)}</strong>
                            <small>Creditor Days: {data.ratios.creditor_days}d · CR: {data.ratios.current_ratio}x · <span style={{ color: "#0d5c46", fontWeight: 700 }}>View Creditors →</span></small>
                        </section>
                    </div>

                    {/* AI CFO Commentary Banner */}
                    <section className="panel" style={{ borderLeft: "4px solid #0d5c46" }}>
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8 }}>
                            <div>
                                <strong style={{ display: "flex", alignItems: "center", gap: 6 }}>
                                    <Sparkles size={17} /> AI CFO Financial Intelligence &amp; Executive Summary
                                </strong>
                                <div className="muted" style={{ fontSize: 12.5 }}>
                                    Live narrative on margins, cash runway, debtor velocity, and ZIMRA statutory readiness.
                                </div>
                            </div>
                            <button className="primary" onClick={runCfoAi} disabled={busy}>
                                <Sparkles size={14} /> {cfoAi ? "Refresh AI Commentary" : "Generate AI CFO Commentary"}
                            </button>
                        </div>
                        {cfoAi && (
                            <div style={{ marginTop: "0.75rem", padding: "0.85rem", background: "#f0fdf4", border: "1px solid #bbf7d0", borderRadius: 8 }}>
                                <strong>{cfoAi.headline}</strong>
                                <p style={{ margin: "0.4rem 0", fontSize: 13.5 }}>{cfoAi.narrative}</p>
                                <p style={{ margin: "0.25rem 0", fontSize: 13, color: "#065f46" }}><strong>Cashflow Outlook:</strong> {cfoAi.cashflow_outlook}</p>
                                <ul style={{ margin: "0.4rem 0 0 1.2rem", fontSize: 12.5 }}>
                                    {(cfoAi.action_items || []).map((a: string, i: number) => <li key={i}>{a}</li>)}
                                </ul>
                            </div>
                        )}
                    </section>

                    {data.divisional_consolidation && (data.divisional_consolidation.rows || []).length > 0 && (
                        <section className="panel" style={{ borderLeft: "4px solid #0d5c46" }}>
                            <h3>Side-by-Side Divisional Performance &amp; Group Consolidation ({data.fiscal_year})</h3>
                            <div className="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Division &amp; Head</th>
                                            <th>Branches</th>
                                            <th>Revenue YTD</th>
                                            <th>% Share</th>
                                            <th>Expenses YTD</th>
                                            <th>Net Profit</th>
                                            <th>Margin</th>
                                            <th>Cash &amp; Assets</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data.divisional_consolidation.rows.map((r: any) => (
                                            <tr key={r.code}>
                                                <td><strong>{r.code}</strong> · {r.name}<small style={{ display: "block" }}>{r.head_name || "—"}</small></td>
                                                <td>{r.branch_count}</td>
                                                <td>{fmt(r.revenue_usd)}</td>
                                                <td><strong>{r.revenue_share_pct}%</strong></td>
                                                <td>{fmt(r.expense_usd)}</td>
                                                <td style={{ color: r.net_profit_usd >= 0 ? "#065f46" : "#b91c1c" }}><strong>{fmt(r.net_profit_usd)}</strong></td>
                                                <td>{r.net_margin_pct}%</td>
                                                <td>{fmt(r.cash_usd)}<small style={{ display: "block" }}>Assets: {fmt(r.assets_usd)}</small></td>
                                            </tr>
                                        ))}
                                        <tr style={{ background: "#f0fdf4", fontWeight: 700 }}>
                                            <td>CONSOLIDATED GROUP TOTAL</td>
                                            <td>—</td>
                                            <td>{fmt(data.divisional_consolidation.consolidated.revenue_usd)}</td>
                                            <td>100%</td>
                                            <td>{fmt(data.divisional_consolidation.consolidated.expense_usd)}</td>
                                            <td>{fmt(data.divisional_consolidation.consolidated.net_profit_usd)}</td>
                                            <td>{data.divisional_consolidation.consolidated.net_margin_pct}%</td>
                                            <td>{fmt(data.divisional_consolidation.consolidated.cash_usd)}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}

                    {/* 6-Month Cash In vs Cash Out + Bank Account Cards */}
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(320px, 1fr))", gap: "1rem" }}>
                        <section className="panel">
                            <h3>Cash In vs. Cash Out (Last 6 Months)</h3>
                            <div style={{ display: "grid", gridTemplateColumns: "repeat(6, 1fr)", gap: 8, alignItems: "end", height: 170, paddingTop: 12 }}>
                                {(data.cashflow_6m || []).map((m: any) => (
                                    <div key={m.month} style={{ display: "flex", flexDirection: "column", alignItems: "center", gap: 4 }}>
                                        <div style={{ display: "flex", gap: 3, alignItems: "end", height: 125, width: "100%", justifyContent: "center" }}>
                                            <div title={`In: ${fmt(m.cash_in)}`} style={{ width: 14, height: `${Math.max(4, (m.cash_in / maxBar) * 120)}px`, background: "#0d5c46", borderRadius: "4px 4px 0 0" }} />
                                            <div title={`Out: ${fmt(m.cash_out)}`} style={{ width: 14, height: `${Math.max(4, (m.cash_out / maxBar) * 120)}px`, background: "#e11d48", borderRadius: "4px 4px 0 0" }} />
                                        </div>
                                        <span style={{ fontSize: 10.5, color: "#64748b" }}>{m.month.split(" ")[0]}</span>
                                    </div>
                                ))}
                            </div>
                            <div style={{ display: "flex", gap: 14, fontSize: 11.5, marginTop: 8, color: "#475569" }}>
                                <span><span style={{ display: "inline-block", width: 10, height: 10, background: "#0d5c46", borderRadius: 2, marginRight: 4 }} />Cash In</span>
                                <span><span style={{ display: "inline-block", width: 10, height: 10, background: "#e11d48", borderRadius: 2, marginRight: 4 }} />Cash Out</span>
                            </div>
                        </section>

                        <section className="panel">
                            <h3>Bank Accounts &amp; Account Watchlist</h3>
                            {(data.bank_cards || []).length > 0 && (
                                <div style={{ display: "flex", flexDirection: "column", gap: 6, marginBottom: 12 }}>
                                    {data.bank_cards.map((b: any) => (
                                        <div key={b.id} style={{ display: "flex", justifyContent: "space-between", padding: "8px 10px", background: "#f8faf9", borderRadius: 8, border: "1px solid #e2eae6" }}>
                                            <strong>{b.name}</strong>
                                            <strong style={{ color: "#0d5c46" }}>{fmt(b.gl_balance)}</strong>
                                        </div>
                                    ))}
                                </div>
                            )}
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Watchlist Account</th><th>This Month</th><th>YTD</th><th></th></tr></thead>
                                    <tbody>
                                        {(data.watchlist || []).map((w: any) => (
                                            <tr key={w.account_id}>
                                                <td><strong>{w.code}</strong> {w.name}</td>
                                                <td>{fmt(w.mtd)}</td>
                                                <td><strong>{fmt(w.ytd)}</strong></td>
                                                <td>
                                                    <button className="secondary" style={{ padding: "2px 6px", fontSize: 11 }} onClick={() => postJson("/accounting/intelligence/watchlist/toggle", { account_id: w.account_id }, "Watchlist updated.")} title="Pin/Unpin">
                                                        <Pin size={12} />
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </div>

                    {/* 30/60/90-Day Cashflow Forecast + AR/AP Aging Bars */}
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(320px, 1fr))", gap: "1rem" }}>
                        <section className="panel">
                            <h3>30 / 60 / 90-Day Cashflow Forecast (Incl. ZIMRA Statutories)</h3>
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Horizon</th><th>Expected In</th><th>Expected Out</th><th>ZIMRA Due</th><th>Projected Cash</th></tr></thead>
                                    <tbody>
                                        {(data.cashflow_forecast || []).map((f: any) => (
                                            <tr key={f.horizon}>
                                                <td><strong>{f.horizon}</strong></td>
                                                <td style={{ color: "#065f46" }}>+{fmt(f.expected_inflows)}</td>
                                                <td style={{ color: "#b91c1c" }}>-{fmt(f.expected_outflows)}</td>
                                                <td style={{ color: "#92400e" }}>-{fmt(f.zimra_statutories)}</td>
                                                <td><strong>{fmt(f.projected_cash)}</strong></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <section className="panel">
                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 6, marginBottom: 8 }}>
                                <h3 style={{ margin: 0 }}>Debtors (AR) &amp; Creditors (AP) Aging</h3>
                                <div style={{ display: "flex", gap: 6 }}>
                                    <a href="/reports?report=debtors" className="secondary" style={{ fontSize: 11.5, padding: "4px 8px", textDecoration: "none" }}>Full Debtors</a>
                                    <a href="/reports?report=creditors" className="secondary" style={{ fontSize: 11.5, padding: "4px 8px", textDecoration: "none" }}>Full Creditors</a>
                                </div>
                            </div>
                            {[
                                { label: "Invoices Owed to You (AR)", buckets: data.ar_buckets, total: arTotal, color: "#0d5c46" },
                                { label: "Bills You Owe (AP)", buckets: data.ap_buckets, total: apTotal, color: "#b91c1c" },
                            ].map((grp) => (
                                <div key={grp.label} style={{ marginBottom: 12 }}>
                                    <strong style={{ fontSize: 13 }}>{grp.label}</strong>
                                    <div style={{ display: "grid", gridTemplateColumns: "repeat(5, 1fr)", gap: 6, marginTop: 6 }}>
                                        {[
                                            ["Current", grp.buckets?.current || 0],
                                            ["1–30d", grp.buckets?.d1_30 || 0],
                                            ["31–60d", grp.buckets?.d31_60 || 0],
                                            ["61–90d", grp.buckets?.d61_90 || 0],
                                            ["90d+", grp.buckets?.d90_plus || 0],
                                        ].map(([lbl, val]: any) => (
                                            <div key={lbl} style={{ padding: 6, background: "#f8faf9", borderRadius: 6, border: "1px solid #e2eae6", textAlign: "center" }}>
                                                <div style={{ fontSize: 10.5, color: "#64748b" }}>{lbl}</div>
                                                <strong style={{ fontSize: 12, color: grp.color }}>${Number(val).toLocaleString()}</strong>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </section>
                    </div>
                </>
            )}

            {mode === "executive_pl" && (
                <section className="panel">
                    <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8, marginBottom: "0.75rem" }}>
                        <div>
                            <h2 style={{ margin: 0 }}>Comparative P&amp;L &amp; Budget Variance ({data.fiscal_year})</h2>
                            <div className="muted" style={{ fontSize: 12.5 }}>This Month vs. Last Month vs. YTD Actual vs. Annual Budget</div>
                        </div>
                        <button className="secondary" onClick={() => window.print()}><Printer size={14} /> Print / Save PDF</button>
                    </div>
                    <div className="table-wrap">
                        <table>
                            <thead>
                                <tr><th>Account</th><th>Type</th><th>This Month</th><th>Last Month</th><th>YTD Actual</th><th>Annual Budget</th><th>Variance ($)</th><th>Var %</th></tr>
                            </thead>
                            <tbody>
                                {(data.comparative_pl || []).length === 0 ? (
                                    <tr><td colSpan={8} className="muted">No posted income/expense lines or budgets yet for {data.fiscal_year}.</td></tr>
                                ) : (
                                    data.comparative_pl.map((r: any) => (
                                        <tr key={r.account_id}>
                                            <td><strong>{r.code}</strong> · {r.name}</td>
                                            <td><span className="soft-badge">{r.type.toUpperCase()}</span></td>
                                            <td>{fmt(r.this_month)}</td>
                                            <td>{fmt(r.last_month)}</td>
                                            <td><strong>{fmt(r.ytd_actual)}</strong></td>
                                            <td>{fmt(r.annual_budget)}</td>
                                            <td style={{ color: r.type === "expense" && r.variance_usd > 0 ? "#b91c1c" : "#065f46" }}>
                                                {fmt(r.variance_usd)}
                                            </td>
                                            <td>{r.variance_pct !== null ? `${r.variance_pct}%` : "—"}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {mode === "budgets" && (
                <section className="panel">
                    <h2>Budget Manager &amp; Watchlist Pinning ({data.fiscal_year})</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            postJson(
                                "/accounting/intelligence/budgets",
                                {
                                    account_id: Number(budgetForm.account_id || accounts[0]?.id),
                                    fiscal_year: budgetForm.fiscal_year,
                                    annual_budget_usd: Number(budgetForm.annual_budget_usd || 0),
                                    notes: budgetForm.notes,
                                },
                                "Account budget saved!"
                            );
                        }}
                        style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}
                    >
                        <label className="field">
                            GL Account
                            <select value={budgetForm.account_id || String(accounts[0]?.id ?? "")} onChange={(e) => setBudgetForm({ ...budgetForm, account_id: e.target.value })}>
                                {accounts.filter((a) => ["income", "expense"].includes(a.type)).map((a) => (
                                    <option key={a.id} value={a.id}>{a.code} — {a.name} ({a.type})</option>
                                ))}
                            </select>
                        </label>
                        <label className="field">Fiscal Year<input value={budgetForm.fiscal_year} onChange={(e) => setBudgetForm({ ...budgetForm, fiscal_year: e.target.value })} /></label>
                        <label className="field">Annual Budget (USD)<input required type="number" step="0.01" value={budgetForm.annual_budget_usd} onChange={(e) => setBudgetForm({ ...budgetForm, annual_budget_usd: e.target.value })} placeholder="e.g. 120000" /></label>
                        <label className="field">Notes<input value={budgetForm.notes} onChange={(e) => setBudgetForm({ ...budgetForm, notes: e.target.value })} placeholder="Board approved FY budget" /></label>
                        <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Save Budget</button>
                    </form>
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Account</th><th>Monthly Budget</th><th>Annual Budget</th><th>YTD Actual</th><th>Variance</th></tr></thead>
                            <tbody>
                                {(data.comparative_pl || []).filter((r: any) => r.annual_budget > 0).map((r: any) => (
                                    <tr key={r.account_id}>
                                        <td><strong>{r.code}</strong> · {r.name}</td>
                                        <td>{fmt(r.monthly_budget)}</td>
                                        <td><strong>{fmt(r.annual_budget)}</strong></td>
                                        <td>{fmt(r.ytd_actual)}</td>
                                        <td style={{ color: r.type === "expense" && r.variance_usd > 0 ? "#b91c1c" : "#065f46" }}>{fmt(r.variance_usd)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {mode === "bank_rules" && (
                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(320px, 1fr))", gap: "1rem", marginBottom: "1rem" }}>
                    <section className="panel">
                        <h3>Auto-Coding Bank Rules</h3>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                postJson(
                                    "/accounting/intelligence/bank-rules",
                                    {
                                        ...ruleForm,
                                        account_id: Number(ruleForm.account_id || accounts[0]?.id),
                                        vat_rate: Number(ruleForm.vat_rate || 0),
                                    },
                                    "Bank coding rule saved."
                                );
                            }}
                            style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: "0.6rem", margin: "0.6rem 0 0.85rem" }}
                        >
                            <label className="field">Rule Name<input required value={ruleForm.rule_name} onChange={(e) => setRuleForm({ ...ruleForm, rule_name: e.target.value })} placeholder="e.g. ZESA Power" /></label>
                            <label className="field">Keyword Contains<input required value={ruleForm.match_keyword} onChange={(e) => setRuleForm({ ...ruleForm, match_keyword: e.target.value })} placeholder="e.g. ZESA" /></label>
                            <label className="field">Target GL Account<select value={ruleForm.account_id || String(accounts[0]?.id ?? "")} onChange={(e) => setRuleForm({ ...ruleForm, account_id: e.target.value })}>{accounts.map((a) => <option key={a.id} value={a.id}>{a.code} {a.name}</option>)}</select></label>
                            <label className="field">VAT %<input type="number" step="0.5" value={ruleForm.vat_rate} onChange={(e) => setRuleForm({ ...ruleForm, vat_rate: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy} style={{ gridColumn: "span 2" }}><Plus size={14} /> Add Bank Rule</button>
                        </form>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Rule</th><th>Keyword</th><th>GL Account</th><th>VAT</th><th></th></tr></thead>
                                <tbody>
                                    {(data.bank_rules || []).map((r: any) => (
                                        <tr key={r.id}>
                                            <td><strong>{r.rule_name}</strong></td>
                                            <td><code>{r.match_keyword}</code></td>
                                            <td>{r.account_label}</td>
                                            <td>{r.vat_rate}%</td>
                                            <td><button className="secondary" style={{ padding: "3px 6px" }} onClick={() => postJson(`/accounting/intelligence/bank-rules/${r.id}`, {}, "Rule removed.", "DELETE")}><Trash2 size={12} /></button></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>AI Bank Narration Categorizer (Mistral AI + Rules)</h3>
                        <form onSubmit={testAiCategory} style={{ display: "flex", flexDirection: "column", gap: "0.6rem", marginTop: "0.6rem" }}>
                            <label className="field">Bank Statement Narration<input required value={testNarration.narration} onChange={(e) => setTestNarration({ ...testNarration, narration: e.target.value })} placeholder="e.g. RTGS ZESA PREPAID METER HARARE" /></label>
                            <label className="field">Amount USD (- for outflow, + for inflow)<input type="number" step="0.01" value={testNarration.amount} onChange={(e) => setTestNarration({ ...testNarration, amount: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Sparkles size={14} /> Suggest GL Account &amp; VAT</button>
                        </form>
                        {aiSuggestion && (
                            <div style={{ marginTop: "0.85rem", padding: "0.75rem", background: "#f0fdf4", border: "1px solid #bbf7d0", borderRadius: 8, fontSize: 13 }}>
                                <div><strong>Suggested Account:</strong> {aiSuggestion.account_label}</div>
                                <div><strong>VAT Rate:</strong> {aiSuggestion.vat_rate}% &middot; <strong>Confidence:</strong> {aiSuggestion.confidence}% ({aiSuggestion.source})</div>
                                <div className="muted" style={{ marginTop: 4 }}>{aiSuggestion.reason}</div>
                            </div>
                        )}
                    </section>
                </div>
            )}

            {mode === "ai_audit" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    <section className="panel" style={{ borderLeft: "4px solid #0d5c46" }}>
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8 }}>
                            <div>
                                <strong style={{ display: "flex", alignItems: "center", gap: 6 }}><ShieldCheck size={18} /> 100% Population ISA 240 AI GL Forensic Scanner</strong>
                                <div className="muted" style={{ fontSize: 12.5 }}>Scans every posted journal for Management Override, Weekend Postings, Round-Dollar patterns, SoD breaches &amp; Benford&apos;s Law.</div>
                            </div>
                            <button className="primary" onClick={runForensicScan} disabled={busy}><Sparkles size={14} /> Run Full GL Forensic Scan</button>
                        </div>
                        {forensic && (
                            <div style={{ marginTop: "0.85rem" }}>
                                {forensic.ai_commentary && (
                                    <div style={{ padding: "0.8rem", background: "#f0fdf4", border: "1px solid #bbf7d0", borderRadius: 8, marginBottom: "0.75rem" }}>
                                        <strong>AI Audit Opinion ({forensic.ai_commentary.going_concern_status}):</strong>
                                        <p style={{ margin: "0.35rem 0", fontSize: 13 }}>{forensic.ai_commentary.executive_narrative}</p>
                                    </div>
                                )}
                                <div className="table-wrap">
                                    <table>
                                        <thead><tr><th>ISA</th><th>Severity</th><th>Journal #</th><th>Date</th><th>Amount</th><th>Detail</th></tr></thead>
                                        <tbody>
                                            {(forensic.flags || []).length === 0 ? (
                                                <tr><td colSpan={6} className="muted">Zero ISA 240 exceptions across {forensic.summary?.batches_scanned ?? 0} journals.</td></tr>
                                            ) : (
                                                forensic.flags.map((f: any, i: number) => (
                                                    <tr key={i}>
                                                        <td><strong>{f.isa}</strong></td>
                                                        <td><span className="soft-badge" style={f.severity === "high" ? { background: "#fee2e2", color: "#991b1b" } : undefined}>{f.severity.toUpperCase()}</span></td>
                                                        <td>{f.journal}</td>
                                                        <td>{f.date}</td>
                                                        <td><strong>{fmt(f.amount_usd)}</strong></td>
                                                        <td>{f.detail}</td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}
                    </section>

                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(340px, 1fr))", gap: "1rem" }}>
                        <section className="panel">
                            <h3>Read-Only External Auditor Portal Passes</h3>
                            <form onSubmit={(e) => { e.preventDefault(); postJson("/accounting/auditor-pass", { ...passForm, valid_days: Number(passForm.valid_days || 14) }, "External Auditor Read-Only Pass issued!"); }} style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: "0.6rem", margin: "0.6rem 0 0.85rem" }}>
                                <label className="field">Audit Firm<input required value={passForm.auditor_firm_name} onChange={(e) => setPassForm({ ...passForm, auditor_firm_name: e.target.value })} placeholder="PAAB / ICAZ Firm" /></label>
                                <label className="field">Auditor Name<input required value={passForm.auditor_name} onChange={(e) => setPassForm({ ...passForm, auditor_name: e.target.value })} /></label>
                                <label className="field">Valid Days<input type="number" min="1" max="90" value={passForm.valid_days} onChange={(e) => setPassForm({ ...passForm, valid_days: e.target.value })} /></label>
                                <button className="primary" type="submit" disabled={busy} style={{ alignSelf: "end" }}><KeyRound size={14} /> Issue Pass</button>
                            </form>
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Firm / Auditor</th><th>Status</th><th>Portal</th></tr></thead>
                                    <tbody>
                                        {(data.auditor_passes || []).map((p: any) => (
                                            <tr key={p.id}>
                                                <td><strong>{p.auditor_firm_name}</strong><small style={{ display: "block" }}>{p.auditor_name}</small></td>
                                                <td><span className="soft-badge">{p.is_active ? "ACTIVE" : "REVOKED"}</span></td>
                                                <td>{p.is_active && <a href={p.portal_url} target="_blank" rel="noreferrer" className="secondary" style={{ textDecoration: "none", padding: "3px 7px", fontSize: 11.5 }}>Open Portal</a>}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <section className="panel">
                            <h3>1-Click Post Audit Adjustments (AAJEs) to Live GL</h3>
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Code</th><th>Dr / Cr</th><th>Amount</th><th>Action</th></tr></thead>
                                    <tbody>
                                        {(data.pending_aajes || []).length === 0 ? (
                                            <tr><td colSpan={4} className="muted">No audit adjustments queued from Audit Practice.</td></tr>
                                        ) : (
                                            data.pending_aajes.map((a: any) => (
                                                <tr key={a.id}>
                                                    <td><strong>{a.aaje_code}</strong></td>
                                                    <td>Dr {a.debit_account} / Cr {a.credit_account}</td>
                                                    <td><strong>{fmt(a.amount_usd)}</strong></td>
                                                    <td>
                                                        {a.status !== "accepted" ? (
                                                            <button className="primary" style={{ padding: "4px 8px", fontSize: 11.5 }} onClick={() => postJson(`/accounting/intelligence/aaje/${a.id}/post`, {}, "AAJE posted to Live GL!")} disabled={busy}>
                                                                <CheckCircle2 size={12} /> Post to GL
                                                            </button>
                                                        ) : (
                                                            <span className="soft-badge">POSTED</span>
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
                </div>
            )}
        </div>
    );
}
