import React, { useMemo, useState } from "react";
import {
    AlertTriangle,
    Building2,
    Calculator,
    CalendarClock,
    CheckCircle2,
    FileSpreadsheet,
    Landmark,
    Printer,
    RefreshCw,
    Scale,
    Settings,
    Sparkles,
    Users,
} from "lucide-react";

type StatutoryProfile = {
    id: number;
    sector: string;
    tin_number: string | null;
    vat_number: string | null;
    bp_number: string | null;
    nssa_number: string | null;
    zimdef_number: string | null;
    sdf_number: string | null;
    nec_name: string | null;
    vat_registered: boolean;
    vat_category: string;
    vat_rate: string | number;
    corporate_tax_rate: string | number;
    aids_levy_rate: string | number;
    zimdef_rate: string | number;
    sdf_rate: string | number;
    wcif_rate: string | number;
    nec_rate: string | number;
    pmv_cost_cap: string | number;
    fiscal_year_start_month: number;
};

type VatTx = {
    key: string;
    source: string;
    side: "output" | "input";
    date: string;
    number: string;
    reference?: string;
    party_name: string;
    kind: string;
    net: number;
    tax: number;
    total: number;
    included: boolean;
};

type VatAdjustment = {
    side: "output" | "input";
    description: string;
    amount: number;
};

type VatWorkingFile = {
    id: number;
    period_label: string;
    period_start: string;
    period_end: string;
    due_date: string;
    currency: string;
    vat_rate: string | number;
    status: string;
    standard_rated_sales: string | number;
    zero_rated_sales: string | number;
    exempt_sales: string | number;
    output_vat: string | number;
    standard_rated_purchases: string | number;
    import_vat: string | number;
    input_vat: string | number;
    output_adjustments: string | number;
    input_adjustments: string | number;
    net_vat_payable: string | number;
    transactions_snapshot: VatTx[] | null;
    adjustments: VatAdjustment[] | null;
    concerns: Array<{ severity: string; title: string; detail: string }> | null;
    cashflow_snapshot: { opinion?: string; status?: string; total_cash_available?: number } | null;
    ai_opinion: string | null;
    zimra_receipt_number: string | null;
    notes: string | null;
};

type StatutoryFiling = {
    id: number;
    filing_type: string;
    tax_year: number;
    period_label: string;
    period_start: string;
    period_end: string;
    due_date: string;
    currency: string;
    status: string;
    base_amount: string | number;
    rate_percent: string | number;
    qpd_percentage: string | number | null;
    tax_amount: string | number;
    levy_amount: string | number;
    penalties_interest: string | number;
    total_payable: string | number;
    amount_paid: string | number;
    calculation_breakdown: Record<string, any> | null;
    reference_number: string | null;
    notes: string | null;
};

type SiaRow = {
    id: number;
    fixed_asset_id: number | null;
    asset_name: string;
    asset_tag: string | null;
    tax_class: string;
    tax_class_label: string;
    date_brought_into_use: string;
    first_tax_year: number;
    allowance_method: string;
    sia_elected: boolean;
    annual_rate_percent: number;
    acquisition_cost: number;
    tax_cost_base: number;
    pmv_capped: boolean;
    stage_label: string;
    current_year_allowance: number;
    cumulative_allowance: number;
    twdv: number;
};

export type StatutoriesData = {
    tax_year: number;
    currency: string;
    profile: StatutoryProfile;
    effective_corporate_tax_rate: number;
    sectors: Record<string, { label: string; wcif: number; corp_tax: number; nec_hint: string }>;
    tax_classes: Record<string, { label: string; default_method: string; default_rate: number }>;
    summary: {
        overdue_count: number;
        due_soon_count: number;
        unpaid_vat: number;
        unpaid_other_statutories: number;
        total_statutory_due: number;
        annual_sia_allowance: number;
        ytd_accounting_profit: number;
        unsynced_fixed_assets: number;
    };
    cashflow: {
        currency: string;
        accounts: Array<{ account_id: number; code: string; name: string; currency: string; balance: number }>;
        total_cash_available: number;
        total_statutory_due: number;
        net_after_statutories: number;
        coverage_ratio: number | null;
        status: "healthy" | "watch" | "critical";
        opinion: string;
    };
    deadlines: Array<{
        code: string;
        label: string;
        authority: string;
        due_date: string;
        days_remaining: number;
        status: string;
        urgency: string;
        amount: number;
        currency: string;
    }>;
    concerns: Array<{ severity: string; area: string; title: string; detail: string }>;
    vat_working_files: VatWorkingFile[];
    payroll_filings: StatutoryFiling[];
    recent_payroll_months: Array<{ id: number; month: string; status: string; currency: string }>;
    qpd_filings: StatutoryFiling[];
    gl_profit_summary: { tax_year: number; revenue: number; expenses: number; profit_before_tax: number };
    sia_schedule: {
        tax_year: number;
        rows: SiaRow[];
        totals: {
            acquisition_cost: number;
            tax_cost_base: number;
            current_year_allowance: number;
            cumulative_allowance: number;
            twdv: number;
        };
    };
    ai_configured: boolean;
};

function csrf(): string {
    return (
        document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") ??
        decodeURIComponent(
            document.cookie
                .split("; ")
                .find((r) => r.startsWith("XSRF-TOKEN="))
                ?.split("=")[1] ?? "",
        )
    );
}

async function apiJson(url: string, method = "GET", body?: any) {
    const headers: Record<string, string> = {
        Accept: "application/json",
        "X-XSRF-TOKEN": csrf(),
    };
    if (body !== undefined) {
        headers["Content-Type"] = "application/json";
    }
    const res = await fetch(url, {
        method,
        headers,
        credentials: "same-origin",
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw new Error(json.message || Object.values(json.errors || {}).flat().join(" ") || `Request failed (${res.status})`);
    }
    return json;
}

const fmt = (n: number | string | null | undefined) =>
    Number(n ?? 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const FILING_LABELS: Record<string, string> = {
    paye_p2: "PAYE & AIDS Levy (ZIMRA P2)",
    nssa_p4: "NSSA POBS & WCIF (P4)",
    zimdef: "ZIMDEF Training Levy (1%)",
    sdf: "Standards Development Fund (0.5%)",
    nec: "Sector NEC Levy",
    qpd_1: "QPD 1 · 10% (25 Mar)",
    qpd_2: "QPD 2 · 25% (25 Jun)",
    qpd_3: "QPD 3 · 35% (25 Sep)",
    qpd_4: "QPD 4 · 30% (20 Dec)",
    itf12c_final: "Final Corporate Tax (ITF 12C · 30 Apr)",
};

export default function StatutoriesHub({
    initialData,
    canManage,
}: {
    initialData?: StatutoriesData | null;
    canManage: boolean;
}) {
    const [data, setData] = useState<StatutoriesData | null>(initialData ?? null);
    const [tab, setTab] = useState<"overview" | "vat" | "payroll" | "qpd" | "sia" | "profile">("overview");
    const [taxYear, setTaxYear] = useState<number>(initialData?.tax_year ?? new Date().getFullYear());
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    // VAT creation & editing state
    const nowDate = new Date();
    const defaultStart = `${nowDate.getFullYear()}-${String(nowDate.getMonth() + 1).padStart(2, "0")}-01`;
    const lastDay = new Date(nowDate.getFullYear(), nowDate.getMonth() + 1, 0).getDate();
    const defaultEnd = `${nowDate.getFullYear()}-${String(nowDate.getMonth() + 1).padStart(2, "0")}-${String(lastDay).padStart(2, "0")}`;
    const [vatForm, setVatForm] = useState({
        period_label: `${nowDate.getFullYear()}-${String(nowDate.getMonth() + 1).padStart(2, "0")}`,
        period_start: defaultStart,
        period_end: defaultEnd,
        import_vat: "0",
        exempt_sales: "0",
        notes: "",
    });
    const [selectedVatId, setSelectedVatId] = useState<number | null>(initialData?.vat_working_files?.[0]?.id ?? null);
    const [newAdj, setNewAdj] = useState<{ side: "output" | "input"; description: string; amount: string }>({
        side: "input",
        description: "",
        amount: "",
    });

    // Payroll month state
    const [payrollMonth, setPayrollMonth] = useState(
        initialData?.recent_payroll_months?.[0]?.month ?? `${nowDate.getFullYear()}-${String(nowDate.getMonth() + 1).padStart(2, "0")}`,
    );

    // QPD calculator state
    const [qpdForm, setQpdForm] = useState({
        estimated_annual_profit: String(initialData?.gl_profit_summary?.profit_before_tax ?? 0),
        non_deductible_addbacks: "0",
        other_tax_deductions: "0",
        assessed_loss_bf: "0",
    });

    // SIA form state
    const [siaForm, setSiaForm] = useState({
        asset_name: "",
        asset_tag: "",
        tax_class: "machinery_plant",
        date_brought_into_use: defaultStart,
        acquisition_cost: "",
        prior_claimed_allowance: "0",
        notes: "",
    });

    // Profile form state
    const [profileForm, setProfileForm] = useState<StatutoryProfile | null>(initialData?.profile ?? null);

    const reload = async (yearOverride?: number) => {
        const y = yearOverride ?? taxYear;
        setBusy(true);
        setError(null);
        try {
            const fresh: StatutoriesData = await apiJson(`/statutories/data?tax_year=${y}`);
            setData(fresh);
            setProfileForm(fresh.profile);
            if (!selectedVatId && fresh.vat_working_files.length > 0) {
                setSelectedVatId(fresh.vat_working_files[0].id);
            }
        } catch (e: any) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    };

    const selectedVat = useMemo(
        () => data?.vat_working_files.find((f) => f.id === selectedVatId) ?? data?.vat_working_files[0] ?? null,
        [data, selectedVatId],
    );

    const runAction = async (fn: () => Promise<any>, successFallback?: string) => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fn();
            if (res?.message || successFallback) {
                setNotice(res?.message || successFallback || "Saved.");
            }
            await reload();
            return res;
        } catch (e: any) {
            setError(e.message);
            return null;
        } finally {
            setBusy(false);
        }
    };

    if (!data) {
        return (
            <div className="panel">
                <h2>Tax &amp; Statutories</h2>
                <p className="muted">Loading statutory dashboard...</p>
                <button className="primary" onClick={() => reload()}>Load Data</button>
            </div>
        );
    }

    const cur = data.currency;

    const urgencyBadge = (u: string) => {
        const colors: Record<string, { bg: string; fg: string; label: string }> = {
            overdue: { bg: "#fee2e2", fg: "#b91c1c", label: "OVERDUE" },
            due_soon: { bg: "#fef3c7", fg: "#b45309", label: "DUE SOON" },
            upcoming: { bg: "#e0f2fe", fg: "#0369a1", label: "UPCOMING" },
            submitted: { bg: "#dbeafe", fg: "#1d4ed8", label: "SUBMITTED" },
            paid: { bg: "#dcfce7", fg: "#15803d", label: "PAID" },
        };
        const c = colors[u] ?? { bg: "#f1f5f9", fg: "#475569", label: u.toUpperCase() };
        return (
            <span style={{ background: c.bg, color: c.fg, padding: "2px 8px", borderRadius: 999, fontSize: 11, fontWeight: 700 }}>
                {c.label}
            </span>
        );
    };

    const cfColors = {
        healthy: { bg: "#ecfdf5", border: "#6ee7b7", fg: "#065f46" },
        watch: { bg: "#fffbeb", border: "#fcd34d", fg: "#92400e" },
        critical: { bg: "#fef2f2", border: "#fca5a5", fg: "#991b1b" },
    }[data.cashflow.status];

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
            {/* Top Bar */}
            <div className="panel" style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "center", gap: 12 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#145e4b" }}>
                        ZIMBABWE STATUTORY &amp; TAX MANAGEMENT · {data.sectors[data.profile.sector]?.label ?? data.profile.sector}
                    </div>
                    <h2 style={{ margin: "4px 0 2px" }}>Tax &amp; Statutories Hub</h2>
                    <p className="muted" style={{ margin: 0 }}>
                        VAT7 working files, PAYE (P2), NSSA (P4), ZIMDEF, SDF, QPDs (ITF 12B/12C), 4th Schedule SIA &amp; live bank cashflow intelligence.
                    </p>
                </div>
                <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
                    <label style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 13 }}>
                        Tax Year:
                        <select
                            value={taxYear}
                            onChange={(e) => {
                                const y = Number(e.target.value);
                                setTaxYear(y);
                                reload(y);
                            }}
                        >
                            {[taxYear - 2, taxYear - 1, taxYear, taxYear + 1].map((y) => (
                                <option key={y} value={y}>{y}</option>
                            ))}
                        </select>
                    </label>
                    <button className="secondary" disabled={busy} onClick={() => reload()}>
                        <RefreshCw size={14} /> Refresh
                    </button>
                </div>
            </div>

            {notice && <div className="panel" style={{ background: "#ecfdf5", borderColor: "#6ee7b7", color: "#065f46" }}>{notice}</div>}
            {error && <div className="panel" style={{ background: "#fef2f2", borderColor: "#fca5a5", color: "#991b1b" }}>{error}</div>}

            {/* Navigation Tabs */}
            <div className="erp-tabs" role="tablist">
                {[
                    { k: "overview", label: "Overview & Deadlines", icon: CalendarClock },
                    { k: "vat", label: "VAT & Working Files (VAT7)", icon: FileSpreadsheet },
                    { k: "payroll", label: "PAYE · NSSA · ZIMDEF · SDF", icon: Users },
                    { k: "qpd", label: "QPDs & Final Tax (ITF 12B/C)", icon: Calculator },
                    { k: "sia", label: "SIA & Capital Allowances", icon: Building2 },
                    { k: "profile", label: "Statutory Profile & Rates", icon: Settings },
                ].map((t) => {
                    const Icon = t.icon;
                    const active = tab === t.k;
                    return (
                        <button
                            key={t.k}
                            type="button"
                            className={active ? "primary" : "secondary"}
                            onClick={() => setTab(t.k as any)}
                            style={{ display: "inline-flex", alignItems: "center", gap: 6 }}
                        >
                            <Icon size={15} /> {t.label}
                        </button>
                    );
                })}
            </div>

            {/* TAB 1: OVERVIEW & DEADLINES */}
            {tab === "overview" && (
                <>
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(210px, 1fr))", gap: 12 }}>
                        <div className="panel">
                            <small className="muted">DEADLINE ALERTS</small>
                            <div style={{ fontSize: 24, fontWeight: 700, color: data.summary.overdue_count > 0 ? "#b91c1c" : "#145e4b" }}>
                                {data.summary.overdue_count} Overdue · {data.summary.due_soon_count} Due Soon
                            </div>
                            <small className="muted">ZIMRA, NSSA, ZIMDEF &amp; SDF</small>
                        </div>
                        <div className="panel">
                            <small className="muted">UNPAID STATUTORY LIABILITIES</small>
                            <div style={{ fontSize: 24, fontWeight: 700 }}>{cur} {fmt(data.summary.total_statutory_due)}</div>
                            <small className="muted">VAT: {cur} {fmt(data.summary.unpaid_vat)} · Other: {cur} {fmt(data.summary.unpaid_other_statutories)}</small>
                        </div>
                        <div className="panel">
                            <small className="muted">LIVE BANK &amp; CASH BALANCE</small>
                            <div style={{ fontSize: 24, fontWeight: 700, color: cfColors.fg }}>{cur} {fmt(data.cashflow.total_cash_available)}</div>
                            <small className="muted">
                                {data.cashflow.coverage_ratio !== null ? `${data.cashflow.coverage_ratio}× statutory coverage` : "No unpaid liabilities"}
                            </small>
                        </div>
                        <div className="panel">
                            <small className="muted">{taxYear} SIA TAX SHIELD</small>
                            <div style={{ fontSize: 24, fontWeight: 700, color: "#145e4b" }}>{cur} {fmt(data.summary.annual_sia_allowance)}</div>
                            <small className="muted">{data.summary.unsynced_fixed_assets} fixed asset(s) pending sync</small>
                        </div>
                    </div>

                    {/* ZIMRA $25,000 VAT Registration Threshold Monitor */}
                    {(data as any).vat_threshold_monitor && (() => {
                        const vt = (data as any).vat_threshold_monitor;
                        const isUrgent = vt.status === "mandatory_registration_required";
                        const isWatch = vt.status === "approaching_threshold";
                        return (
                            <div
                                className="panel"
                                style={{
                                    borderLeft: `4px solid ${isUrgent ? "#b91c1c" : isWatch ? "#d97706" : "#0d5c46"}`,
                                    background: isUrgent ? "#fef2f2" : isWatch ? "#fffbeb" : "#f0fdf4",
                                }}
                            >
                                <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8 }}>
                                    <div>
                                        <strong style={{ fontSize: 14.5, color: isUrgent ? "#991b1b" : isWatch ? "#92400e" : "#065f46" }}>
                                            ZIMRA VAT Registration Threshold Monitor (USD $25,000 Rolling 12 Months)
                                        </strong>
                                        <div style={{ fontSize: 13, marginTop: 4, color: "#1e293b" }}>{vt.advisory}</div>
                                    </div>
                                    <div style={{ textAlign: "right" }}>
                                        <strong style={{ fontSize: 18 }}>
                                            {cur} {fmt(vt.rolling_12m_sales_usd)} / $25,000
                                        </strong>
                                        <div style={{ fontSize: 11.5, color: "#475569" }}>
                                            {vt.utilization_pct}% of threshold · {vt.vat_registered ? "VAT Registered" : "Not Yet Registered"}
                                        </div>
                                    </div>
                                </div>
                                <div style={{ marginTop: 8, height: 8, background: "#e2e8f0", borderRadius: 999, overflow: "hidden" }}>
                                    <div
                                        style={{
                                            width: `${Math.min(100, Number(vt.utilization_pct || 0))}%`,
                                            height: "100%",
                                            background: isUrgent ? "#dc2626" : isWatch ? "#d97706" : "#0d5c46",
                                        }}
                                    />
                                </div>
                            </div>
                        );
                    })()}

                    {/* Cashflow Opinion Banner */}
                    <div className="panel" style={{ background: cfColors.bg, borderColor: cfColors.border, color: cfColors.fg }}>
                        <div style={{ display: "flex", alignItems: "center", gap: 8, fontWeight: 700, marginBottom: 6 }}>
                            <Landmark size={18} /> Cashflow &amp; Bank Liquidity Opinion
                        </div>
                        <p style={{ margin: "0 0 10px" }}>{data.cashflow.opinion}</p>
                        {data.cashflow.accounts.length > 0 && (
                            <div style={{ display: "flex", flexWrap: "wrap", gap: 8 }}>
                                {data.cashflow.accounts.map((acc) => (
                                    <span key={acc.account_id} style={{ background: "#ffffffcc", padding: "4px 10px", borderRadius: 6, fontSize: 12 }}>
                                        <strong>{acc.code} {acc.name}:</strong> {acc.currency} {fmt(acc.balance)}
                                    </span>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Areas of Concern */}
                    <div className="panel">
                        <h3 style={{ display: "flex", alignItems: "center", gap: 8, marginTop: 0 }}>
                            <AlertTriangle size={18} color="#b45309" /> Areas of Concern &amp; Audit Flags ({data.concerns.length})
                        </h3>
                        {data.concerns.length === 0 ? (
                            <p className="muted" style={{ display: "flex", alignItems: "center", gap: 6 }}>
                                <CheckCircle2 size={16} color="#15803d" /> No statutory red flags detected across your live books.
                            </p>
                        ) : (
                            <div style={{ display: "flex", flexDirection: "column", gap: 8 }}>
                                {data.concerns.map((c, i) => (
                                    <div
                                        key={i}
                                        style={{
                                            padding: 10,
                                            borderRadius: 8,
                                            borderLeft: `4px solid ${c.severity === "high" ? "#dc2626" : c.severity === "medium" ? "#d97706" : "#0284c7"}`,
                                            background: "#f8fafc",
                                        }}
                                    >
                                        <div style={{ fontWeight: 700, fontSize: 13 }}>
                                            [{c.area}] {c.title}
                                        </div>
                                        <div className="muted" style={{ fontSize: 12, marginTop: 2 }}>{c.detail}</div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Statutory Deadline Radar */}
                    <div className="panel">
                        <h3 style={{ marginTop: 0 }}>Zimbabwe Statutory Deadlines &amp; Filing Radar ({taxYear})</h3>
                        <div style={{ overflowX: "auto" }}>
                            <table className="data-table">
                                <thead>
                                    <tr>
                                        <th>Return / Obligation</th>
                                        <th>Authority</th>
                                        <th>Due Date</th>
                                        <th>Timing</th>
                                        <th>Status</th>
                                        <th style={{ textAlign: "right" }}>Amount ({cur})</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.deadlines.map((d) => (
                                        <tr key={d.code + d.due_date}>
                                            <td><strong>{d.label}</strong></td>
                                            <td>{d.authority}</td>
                                            <td>{d.due_date}</td>
                                            <td>
                                                {d.days_remaining < 0
                                                    ? `${Math.abs(d.days_remaining)}d overdue`
                                                    : d.days_remaining === 0
                                                        ? "Due today"
                                                        : `In ${d.days_remaining}d`}
                                            </td>
                                            <td>{urgencyBadge(d.urgency)}</td>
                                            <td style={{ textAlign: "right" }}>{fmt(d.amount)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </>
            )}

            {/* TAB 2: VAT & WORKING FILES */}
            {tab === "vat" && (
                <div style={{ display: "grid", gridTemplateColumns: "minmax(280px, 340px) 1fr", gap: 16, alignItems: "start" }}>
                    <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                        {canManage && (
                            <form
                                className="panel"
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    const res = await runAction(() =>
                                        apiJson("/statutories/vat-working-files", "POST", {
                                            ...vatForm,
                                            import_vat: Number(vatForm.import_vat || 0),
                                            exempt_sales: Number(vatForm.exempt_sales || 0),
                                        }),
                                    );
                                    if (res?.working_file?.id) setSelectedVatId(res.working_file.id);
                                }}
                            >
                                <h3 style={{ marginTop: 0 }}>New VAT Working File</h3>
                                <label className="field">
                                    Period Label (e.g. 2026-12)
                                    <input value={vatForm.period_label} onChange={(e) => setVatForm({ ...vatForm, period_label: e.target.value })} required />
                                </label>
                                <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 8 }}>
                                    <label className="field">
                                        Start Date
                                        <input type="date" value={vatForm.period_start} onChange={(e) => setVatForm({ ...vatForm, period_start: e.target.value })} required />
                                    </label>
                                    <label className="field">
                                        End Date
                                        <input type="date" value={vatForm.period_end} onChange={(e) => setVatForm({ ...vatForm, period_end: e.target.value })} required />
                                    </label>
                                </div>
                                <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 8 }}>
                                    <label className="field">
                                        Import VAT ({cur})
                                        <input type="number" step="0.01" value={vatForm.import_vat} onChange={(e) => setVatForm({ ...vatForm, import_vat: e.target.value })} />
                                    </label>
                                    <label className="field">
                                        Exempt Sales ({cur})
                                        <input type="number" step="0.01" value={vatForm.exempt_sales} onChange={(e) => setVatForm({ ...vatForm, exempt_sales: e.target.value })} />
                                    </label>
                                </div>
                                <button className="primary" type="submit" disabled={busy} style={{ width: "100%" }}>
                                    Pull Live Transactions &amp; Create
                                </button>
                            </form>
                        )}

                        <div className="panel">
                            <h3 style={{ marginTop: 0 }}>Saved VAT Working Files</h3>
                            {data.vat_working_files.length === 0 ? (
                                <p className="muted">No VAT working files yet. Create one above to pull live invoices, POS sales, and supplier bills.</p>
                            ) : (
                                <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
                                    {data.vat_working_files.map((wf) => (
                                        <button
                                            key={wf.id}
                                            type="button"
                                            className={selectedVat?.id === wf.id ? "primary" : "secondary"}
                                            onClick={() => setSelectedVatId(wf.id)}
                                            style={{ display: "flex", justifyContent: "space-between", alignItems: "center", textAlign: "left" }}
                                        >
                                            <span>
                                                <strong>{wf.period_label}</strong>
                                                <small style={{ display: "block", opacity: 0.85 }}>{wf.status.toUpperCase()} · Due {wf.due_date}</small>
                                            </span>
                                            <span>{wf.currency} {fmt(wf.net_vat_payable)}</span>
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Right Pane: Working File Editor */}
                    <div className="panel">
                        {!selectedVat ? (
                            <p className="muted">Select or create a VAT working file to review transactions, post adjustments, and generate the final ZIMRA VAT7 return.</p>
                        ) : (
                            <div style={{ display: "flex", flexDirection: "column", gap: 14 }}>
                                <div style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "center", gap: 8 }}>
                                    <div>
                                        <h3 style={{ margin: 0 }}>VAT7 Working File · {selectedVat.period_label}</h3>
                                        <small className="muted">
                                            {selectedVat.period_start} to {selectedVat.period_end} · Due {selectedVat.due_date} · Rate {selectedVat.vat_rate}%
                                        </small>
                                    </div>
                                    <div style={{ display: "flex", flexWrap: "wrap", gap: 6 }}>
                                        {canManage && (
                                            <button
                                                type="button"
                                                className="secondary"
                                                disabled={busy}
                                                onClick={() =>
                                                    runAction(() => apiJson(`/statutories/vat-working-files/${selectedVat.id}`, "PATCH", { refresh_transactions: true }))
                                                }
                                            >
                                                <RefreshCw size={14} /> Re-pull Books
                                            </button>
                                        )}
                                        {canManage && (
                                            <button
                                                type="button"
                                                className="secondary"
                                                disabled={busy}
                                                onClick={() =>
                                                    runAction(() => apiJson(`/statutories/vat-working-files/${selectedVat.id}/ai-opinion`, "POST"))
                                                }
                                            >
                                                <Sparkles size={14} /> {data.ai_configured ? "Mistral AI Advisory" : "Generate Risk Summary"}
                                            </button>
                                        )}
                                        <a
                                            href={`/statutories/vat-working-files/${selectedVat.id}/return`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="primary button-link"
                                            style={{ display: "inline-flex", alignItems: "center", gap: 6 }}
                                        >
                                            <Printer size={14} /> Final VAT7 Return
                                        </a>
                                    </div>
                                </div>

                                {/* VAT7 Box Summary */}
                                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: 8 }}>
                                    <div style={{ background: "#f8fafc", padding: 10, borderRadius: 8 }}>
                                        <small className="muted">OUTPUT VAT (+ADJ)</small>
                                        <div style={{ fontSize: 18, fontWeight: 700 }}>
                                            {selectedVat.currency} {fmt(Number(selectedVat.output_vat) + Number(selectedVat.output_adjustments))}
                                        </div>
                                        <small className="muted">Sales: {fmt(selectedVat.standard_rated_sales)}</small>
                                    </div>
                                    <div style={{ background: "#f8fafc", padding: 10, borderRadius: 8 }}>
                                        <small className="muted">INPUT VAT (+IMPORT/ADJ)</small>
                                        <div style={{ fontSize: 18, fontWeight: 700 }}>
                                            {selectedVat.currency} {fmt(Number(selectedVat.input_vat) + Number(selectedVat.import_vat) + Number(selectedVat.input_adjustments))}
                                        </div>
                                        <small className="muted">Purchases: {fmt(selectedVat.standard_rated_purchases)}</small>
                                    </div>
                                    <div style={{ background: Number(selectedVat.net_vat_payable) >= 0 ? "#ecfdf5" : "#fef2f2", padding: 10, borderRadius: 8 }}>
                                        <small className="muted">{Number(selectedVat.net_vat_payable) >= 0 ? "NET VAT PAYABLE" : "VAT REFUND / CREDIT"}</small>
                                        <div style={{ fontSize: 18, fontWeight: 700, color: Number(selectedVat.net_vat_payable) >= 0 ? "#065f46" : "#b91c1c" }}>
                                            {selectedVat.currency} {fmt(selectedVat.net_vat_payable)}
                                        </div>
                                        <small className="muted">Status: {selectedVat.status.toUpperCase()}</small>
                                    </div>
                                </div>

                                {/* Status & ZIMRA Receipt Controls */}
                                {canManage && (
                                    <div style={{ display: "flex", flexWrap: "wrap", gap: 8, alignItems: "center", background: "#f8fafc", padding: 10, borderRadius: 8 }}>
                                        <strong style={{ fontSize: 12 }}>Workflow Status:</strong>
                                        {["draft", "in_review", "finalized", "submitted", "paid"].map((st) => (
                                            <button
                                                key={st}
                                                type="button"
                                                className={selectedVat.status === st ? "primary" : "secondary"}
                                                style={{ padding: "4px 10px", fontSize: 12 }}
                                                disabled={busy}
                                                onClick={() =>
                                                    runAction(() => apiJson(`/statutories/vat-working-files/${selectedVat.id}`, "PATCH", { status: st }))
                                                }
                                            >
                                                {st.replace("_", " ").toUpperCase()}
                                            </button>
                                        ))}
                                    </div>
                                )}

                                {/* AI & Cashflow Opinion */}
                                {selectedVat.cashflow_snapshot?.opinion && (
                                    <div style={{ background: "#fffbeb", border: "1px solid #fcd34d", padding: 10, borderRadius: 8, fontSize: 13 }}>
                                        <strong>Cashflow Opinion:</strong> {selectedVat.cashflow_snapshot.opinion}
                                    </div>
                                )}
                                {selectedVat.ai_opinion && (
                                    <div style={{ background: "#f0fdf4", border: "1px solid #86efac", padding: 10, borderRadius: 8, fontSize: 13, whiteSpace: "pre-line" }}>
                                        <strong>Mistral AI Statutory Advisory:</strong>
                                        {"\n"}{selectedVat.ai_opinion}
                                    </div>
                                )}

                                {/* Period Concerns */}
                                {(selectedVat.concerns?.length ?? 0) > 0 && (
                                    <div>
                                        <strong style={{ fontSize: 13 }}>Period Audit Flags ({selectedVat.concerns!.length}):</strong>
                                        <ul style={{ margin: "6px 0 0", paddingLeft: 18, fontSize: 12 }}>
                                            {selectedVat.concerns!.map((c, idx) => (
                                                <li key={idx}><strong>{c.title}:</strong> {c.detail}</li>
                                            ))}
                                        </ul>
                                    </div>
                                )}

                                {/* Manual Adjustments */}
                                <div>
                                    <h4 style={{ margin: "0 0 6px" }}>Manual Adjustments (Disallowances, Bad Debt Relief, Corrections)</h4>
                                    {canManage && (
                                        <div style={{ display: "flex", flexWrap: "wrap", gap: 6, marginBottom: 8 }}>
                                            <select value={newAdj.side} onChange={(e) => setNewAdj({ ...newAdj, side: e.target.value as any })}>
                                                <option value="input">Input VAT Adjustment (+/-)</option>
                                                <option value="output">Output VAT Adjustment (+/-)</option>
                                            </select>
                                            <input
                                                placeholder="Reason (e.g. Disallowed entertainment input VAT)"
                                                value={newAdj.description}
                                                onChange={(e) => setNewAdj({ ...newAdj, description: e.target.value })}
                                                style={{ flex: 1, minWidth: 180 }}
                                            />
                                            <input
                                                type="number"
                                                step="0.01"
                                                placeholder="Amount"
                                                value={newAdj.amount}
                                                onChange={(e) => setNewAdj({ ...newAdj, amount: e.target.value })}
                                                style={{ width: 110 }}
                                            />
                                            <button
                                                type="button"
                                                className="secondary"
                                                disabled={busy || !newAdj.description || !newAdj.amount}
                                                onClick={() => {
                                                    const updated = [
                                                        ...(selectedVat.adjustments ?? []),
                                                        { side: newAdj.side, description: newAdj.description, amount: Number(newAdj.amount) },
                                                    ];
                                                    setNewAdj({ side: "input", description: "", amount: "" });
                                                    runAction(() => apiJson(`/statutories/vat-working-files/${selectedVat.id}`, "PATCH", { adjustments: updated }));
                                                }}
                                            >
                                                Add
                                            </button>
                                        </div>
                                    )}
                                    {(selectedVat.adjustments ?? []).length > 0 && (
                                        <table className="data-table">
                                            <thead><tr><th>Side</th><th>Description</th><th style={{ textAlign: "right" }}>Amount</th><th /></tr></thead>
                                            <tbody>
                                                {(selectedVat.adjustments ?? []).map((a, idx) => (
                                                    <tr key={idx}>
                                                        <td>{a.side.toUpperCase()}</td>
                                                        <td>{a.description}</td>
                                                        <td style={{ textAlign: "right" }}>{fmt(a.amount)}</td>
                                                        <td>
                                                            {canManage && (
                                                                <button
                                                                    type="button"
                                                                    className="secondary"
                                                                    style={{ padding: "2px 8px", fontSize: 11 }}
                                                                    onClick={() => {
                                                                        const updated = (selectedVat.adjustments ?? []).filter((_, i) => i !== idx);
                                                                        runAction(() => apiJson(`/statutories/vat-working-files/${selectedVat.id}`, "PATCH", { adjustments: updated }));
                                                                    }}
                                                                >
                                                                    Remove
                                                                </button>
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    )}
                                </div>

                                {/* Transactions Snapshot Table */}
                                <div>
                                    <h4 style={{ margin: "0 0 6px" }}>Source Transactions ({(selectedVat.transactions_snapshot ?? []).length})</h4>
                                    <div style={{ maxHeight: 320, overflowY: "auto" }}>
                                        <table className="data-table">
                                            <thead>
                                                <tr>
                                                    <th>Incl.</th>
                                                    <th>Date</th>
                                                    <th>Side</th>
                                                    <th>Document #</th>
                                                    <th>Counterparty</th>
                                                    <th style={{ textAlign: "right" }}>Net</th>
                                                    <th style={{ textAlign: "right" }}>VAT</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {(selectedVat.transactions_snapshot ?? []).map((tx, idx) => (
                                                    <tr key={tx.key} style={{ opacity: tx.included ? 1 : 0.45 }}>
                                                        <td>
                                                            <input
                                                                type="checkbox"
                                                                checked={tx.included}
                                                                disabled={!canManage || busy}
                                                                onChange={() => {
                                                                    const updated = (selectedVat.transactions_snapshot ?? []).map((row, i) =>
                                                                        i === idx ? { ...row, included: !row.included } : row,
                                                                    );
                                                                    runAction(() =>
                                                                        apiJson(`/statutories/vat-working-files/${selectedVat.id}`, "PATCH", {
                                                                            transactions_snapshot: updated,
                                                                        }),
                                                                    );
                                                                }}
                                                            />
                                                        </td>
                                                        <td>{tx.date}</td>
                                                        <td>{tx.side.toUpperCase()}</td>
                                                        <td>{tx.number || "—"}</td>
                                                        <td>{tx.party_name}</td>
                                                        <td style={{ textAlign: "right" }}>{fmt(tx.net)}</td>
                                                        <td style={{ textAlign: "right" }}>{fmt(tx.tax)}</td>
                                                    </tr>
                                                ))}
                                                {(selectedVat.transactions_snapshot ?? []).length === 0 && (
                                                    <tr><td colSpan={7} className="muted" style={{ textAlign: "center" }}>No live transactions found in this period.</td></tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* TAB 3: PAYROLL STATUTORIES */}
            {tab === "payroll" && (
                <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                    {canManage && (
                        <div className="panel" style={{ display: "flex", flexWrap: "wrap", alignItems: "flex-end", gap: 12 }}>
                            <label className="field" style={{ margin: 0 }}>
                                Payroll Month (YYYY-MM)
                                <input type="month" value={payrollMonth} onChange={(e) => setPayrollMonth(e.target.value)} />
                            </label>
                            <button
                                type="button"
                                className="primary"
                                disabled={busy}
                                onClick={() => runAction(() => apiJson("/statutories/payroll/generate", "POST", { month: payrollMonth }))}
                            >
                                Calculate PAYE, NSSA, ZIMDEF &amp; SDF from Payroll
                            </button>
                            {data.recent_payroll_months.length > 0 && (
                                <div style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                                    {data.recent_payroll_months.slice(0, 4).map((pm) => (
                                        <button
                                            key={pm.id}
                                            type="button"
                                            className="secondary"
                                            style={{ fontSize: 12 }}
                                            onClick={() => setPayrollMonth(pm.month)}
                                        >
                                            {pm.month} ({pm.status})
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}

                    <div className="panel">
                        <h3 style={{ marginTop: 0 }}>Payroll Statutory Returns ({taxYear})</h3>
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Period</th>
                                    <th>Return</th>
                                    <th>Due Date</th>
                                    <th style={{ textAlign: "right" }}>Wage Base</th>
                                    <th style={{ textAlign: "right" }}>Tax / Primary</th>
                                    <th style={{ textAlign: "right" }}>Levy / WCIF</th>
                                    <th style={{ textAlign: "right" }}>Total Due</th>
                                    <th>Status</th>
                                    {canManage && <th>Action</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {data.payroll_filings.map((f) => (
                                    <tr key={f.id}>
                                        <td><strong>{f.period_label}</strong></td>
                                        <td>{FILING_LABELS[f.filing_type] ?? f.filing_type}</td>
                                        <td>{f.due_date}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(f.base_amount)}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(f.tax_amount)}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(f.levy_amount)}</td>
                                        <td style={{ textAlign: "right" }}><strong>{f.currency} {fmt(f.total_payable)}</strong></td>
                                        <td>{urgencyBadge(f.status)}</td>
                                        {canManage && (
                                            <td>
                                                <select
                                                    value={f.status}
                                                    disabled={busy}
                                                    onChange={(e) =>
                                                        runAction(() => apiJson(`/statutories/filings/${f.id}`, "PATCH", { status: e.target.value }))
                                                    }
                                                >
                                                    <option value="draft">Draft</option>
                                                    <option value="reviewed">Reviewed</option>
                                                    <option value="submitted">Submitted</option>
                                                    <option value="paid">Paid</option>
                                                </select>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                                {data.payroll_filings.length === 0 && (
                                    <tr><td colSpan={9} className="muted" style={{ textAlign: "center" }}>No payroll statutory filings generated for {taxYear} yet.</td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {/* TAB 4: QPDs & FINAL ITF 12C */}
            {tab === "qpd" && (
                <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                    <div className="panel">
                        <h3 style={{ marginTop: 0 }}>Zimbabwe Provisional Corporate Tax (QPDs — ITF 12B) &amp; Final Return (ITF 12C)</h3>
                        <p className="muted" style={{ marginTop: 0 }}>
                            Effective Corporate Tax Rate: <strong>{data.effective_corporate_tax_rate}%</strong> ({data.profile.corporate_tax_rate}% Corporate Tax + {data.profile.aids_levy_rate}% AIDS Levy).
                            Live {taxYear} GL Profit Before Tax: <strong>{cur} {fmt(data.gl_profit_summary.profit_before_tax)}</strong> ·
                            Auto-deducted {taxYear} SIA Capital Allowances: <strong>{cur} {fmt(data.sia_schedule.totals.current_year_allowance)}</strong>.
                        </p>
                        {canManage && (
                            <form
                                style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))", gap: 10, alignItems: "end" }}
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    runAction(() =>
                                        apiJson("/statutories/qpds/calculate", "POST", {
                                            tax_year: taxYear,
                                            estimated_annual_profit: Number(qpdForm.estimated_annual_profit || 0),
                                            non_deductible_addbacks: Number(qpdForm.non_deductible_addbacks || 0),
                                            other_tax_deductions: Number(qpdForm.other_tax_deductions || 0),
                                            assessed_loss_bf: Number(qpdForm.assessed_loss_bf || 0),
                                        }),
                                    );
                                }}
                            >
                                <label className="field">
                                    Estimated / Actual Profit ({cur})
                                    <input type="number" step="0.01" value={qpdForm.estimated_annual_profit} onChange={(e) => setQpdForm({ ...qpdForm, estimated_annual_profit: e.target.value })} />
                                </label>
                                <label className="field">
                                    Non-Deductible Add-Backs (e.g. Depr.)
                                    <input type="number" step="0.01" value={qpdForm.non_deductible_addbacks} onChange={(e) => setQpdForm({ ...qpdForm, non_deductible_addbacks: e.target.value })} />
                                </label>
                                <label className="field">
                                    Other Tax Deductions
                                    <input type="number" step="0.01" value={qpdForm.other_tax_deductions} onChange={(e) => setQpdForm({ ...qpdForm, other_tax_deductions: e.target.value })} />
                                </label>
                                <label className="field">
                                    Assessed Loss b/f
                                    <input type="number" step="0.01" value={qpdForm.assessed_loss_bf} onChange={(e) => setQpdForm({ ...qpdForm, assessed_loss_bf: e.target.value })} />
                                </label>
                                <button className="primary" type="submit" disabled={busy}>
                                    Calculate QPD 1–4 &amp; Final ITF 12C
                                </button>
                            </form>
                        )}
                    </div>

                    <div className="panel">
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Instalment</th>
                                    <th>Due Date</th>
                                    <th style={{ textAlign: "right" }}>QPD %</th>
                                    <th style={{ textAlign: "right" }}>Taxable Income</th>
                                    <th style={{ textAlign: "right" }}>Corp Tax</th>
                                    <th style={{ textAlign: "right" }}>AIDS Levy</th>
                                    <th style={{ textAlign: "right" }}>Total Payable</th>
                                    <th style={{ textAlign: "right" }}>Paid</th>
                                    <th>Status</th>
                                    {canManage && <th>Update</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {data.qpd_filings.map((f) => (
                                    <tr key={f.id} style={f.filing_type === "itf12c_final" ? { background: "#f0fdf4", fontWeight: 600 } : undefined}>
                                        <td>{FILING_LABELS[f.filing_type] ?? f.period_label}</td>
                                        <td>{f.due_date}</td>
                                        <td style={{ textAlign: "right" }}>{f.qpd_percentage ? `${f.qpd_percentage}%` : "—"}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(f.base_amount)}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(f.tax_amount)}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(f.levy_amount)}</td>
                                        <td style={{ textAlign: "right" }}><strong>{f.currency} {fmt(f.total_payable)}</strong></td>
                                        <td style={{ textAlign: "right" }}>{fmt(f.amount_paid)}</td>
                                        <td>{urgencyBadge(f.status)}</td>
                                        {canManage && (
                                            <td>
                                                <select
                                                    value={f.status}
                                                    disabled={busy}
                                                    onChange={(e) =>
                                                        runAction(() => apiJson(`/statutories/filings/${f.id}`, "PATCH", { status: e.target.value }))
                                                    }
                                                >
                                                    <option value="draft">Draft</option>
                                                    <option value="reviewed">Reviewed</option>
                                                    <option value="submitted">Submitted</option>
                                                    <option value="paid">Paid</option>
                                                </select>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                                {data.qpd_filings.length === 0 && (
                                    <tr><td colSpan={10} className="muted" style={{ textAlign: "center" }}>Click "Calculate QPD 1–4 &amp; Final ITF 12C" above to generate your {taxYear} schedule.</td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {/* TAB 5: SIA & CAPITAL ALLOWANCES */}
            {tab === "sia" && (
                <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                    <div className="panel" style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "center", gap: 10 }}>
                        <div>
                            <h3 style={{ margin: 0 }}>ZIMRA 4th Schedule — Special Initial Allowance (SIA) &amp; Wear-and-Tear Register ({taxYear})</h3>
                            <p className="muted" style={{ margin: "4px 0 0" }}>
                                Year 1 = 25% SIA · Years 2–4 = 25% Accelerated Wear &amp; Tear (100% over 4 yrs). Passenger Motor Vehicles capped at {cur} {fmt(data.profile.pmv_cost_cap)}.
                            </p>
                        </div>
                        {canManage && (
                            <button
                                type="button"
                                className="primary"
                                disabled={busy}
                                onClick={() => runAction(() => apiJson("/statutories/sia/sync-assets", "POST"))}
                            >
                                <RefreshCw size={14} /> Sync Fixed Assets ({data.summary.unsynced_fixed_assets} new)
                            </button>
                        )}
                    </div>

                    {canManage && (
                        <form
                            className="panel"
                            style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 10, alignItems: "end" }}
                            onSubmit={(e) => {
                                e.preventDefault();
                                runAction(async () => {
                                    const res = await apiJson("/statutories/sia", "POST", {
                                        ...siaForm,
                                        acquisition_cost: Number(siaForm.acquisition_cost || 0),
                                        prior_claimed_allowance: Number(siaForm.prior_claimed_allowance || 0),
                                    });
                                    setSiaForm({ ...siaForm, asset_name: "", asset_tag: "", acquisition_cost: "" });
                                    return res;
                                });
                            }}
                        >
                            <label className="field">
                                Asset Description
                                <input required value={siaForm.asset_name} onChange={(e) => setSiaForm({ ...siaForm, asset_name: e.target.value })} placeholder="e.g. Toyota Hilux Fleet #1" />
                            </label>
                            <label className="field">
                                ZIMRA Tax Class
                                <select value={siaForm.tax_class} onChange={(e) => setSiaForm({ ...siaForm, tax_class: e.target.value })}>
                                    {Object.entries(data.tax_classes).map(([k, v]) => (
                                        <option key={k} value={k}>{v.label}</option>
                                    ))}
                                </select>
                            </label>
                            <label className="field">
                                Date Brought Into Use
                                <input type="date" required value={siaForm.date_brought_into_use} onChange={(e) => setSiaForm({ ...siaForm, date_brought_into_use: e.target.value })} />
                            </label>
                            <label className="field">
                                Acquisition Cost ({cur})
                                <input type="number" step="0.01" required value={siaForm.acquisition_cost} onChange={(e) => setSiaForm({ ...siaForm, acquisition_cost: e.target.value })} />
                            </label>
                            <button className="secondary" type="submit" disabled={busy}>+ Add Asset to SIA Schedule</button>
                        </form>
                    )}

                    <div className="panel" style={{ overflowX: "auto" }}>
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Asset</th>
                                    <th>Tax Class</th>
                                    <th>In Use</th>
                                    <th>{taxYear} Stage</th>
                                    <th style={{ textAlign: "right" }}>Cost</th>
                                    <th style={{ textAlign: "right" }}>Tax Base</th>
                                    <th style={{ textAlign: "right" }}>{taxYear} Allowance</th>
                                    <th style={{ textAlign: "right" }}>Cumulative</th>
                                    <th style={{ textAlign: "right" }}>TWDV</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.sia_schedule.rows.map((r) => (
                                    <tr key={r.id}>
                                        <td><strong>{r.asset_name}</strong>{r.asset_tag ? <small className="muted"> ({r.asset_tag})</small> : null}</td>
                                        <td>{r.tax_class_label}</td>
                                        <td>{r.date_brought_into_use}</td>
                                        <td><span style={{ fontSize: 12, fontWeight: 600, color: "#145e4b" }}>{r.stage_label}</span></td>
                                        <td style={{ textAlign: "right" }}>{fmt(r.acquisition_cost)}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(r.tax_cost_base)}{r.pmv_capped ? " *" : ""}</td>
                                        <td style={{ textAlign: "right" }}><strong>{fmt(r.current_year_allowance)}</strong></td>
                                        <td style={{ textAlign: "right" }}>{fmt(r.cumulative_allowance)}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(r.twdv)}</td>
                                    </tr>
                                ))}
                                {data.sia_schedule.rows.length > 0 && (
                                    <tr style={{ background: "#ecfdf5", fontWeight: 700 }}>
                                        <td colSpan={4}>TOTAL CAPITAL ALLOWANCES ({taxYear})</td>
                                        <td style={{ textAlign: "right" }}>{fmt(data.sia_schedule.totals.acquisition_cost)}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(data.sia_schedule.totals.tax_cost_base)}</td>
                                        <td style={{ textAlign: "right" }}>{cur} {fmt(data.sia_schedule.totals.current_year_allowance)}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(data.sia_schedule.totals.cumulative_allowance)}</td>
                                        <td style={{ textAlign: "right" }}>{fmt(data.sia_schedule.totals.twdv)}</td>
                                    </tr>
                                )}
                                {data.sia_schedule.rows.length === 0 && (
                                    <tr><td colSpan={9} className="muted" style={{ textAlign: "center" }}>No assets in the SIA schedule yet. Click "Sync Fixed Assets" or add one above.</td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {/* TAB 6: STATUTORY PROFILE & SECTOR RATES */}
            {tab === "profile" && profileForm && (
                <form
                    className="panel"
                    onSubmit={(e) => {
                        e.preventDefault();
                        runAction(() => apiJson("/statutories/profile", "PUT", profileForm));
                    }}
                >
                    <h3 style={{ marginTop: 0, display: "flex", alignItems: "center", gap: 8 }}>
                        <Scale size={18} /> Organization Statutory Profile &amp; Sector Rates (Zimbabwe)
                    </h3>
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(210px, 1fr))", gap: 12 }}>
                        <label className="field">
                            Industry Sector
                            <select
                                value={profileForm.sector}
                                onChange={(e) => {
                                    const s = e.target.value;
                                    const preset = data.sectors[s];
                                    setProfileForm({
                                        ...profileForm,
                                        sector: s,
                                        wcif_rate: preset ? preset.wcif : profileForm.wcif_rate,
                                        corporate_tax_rate: preset ? preset.corp_tax : profileForm.corporate_tax_rate,
                                        nec_name: profileForm.nec_name || preset?.nec_hint || "",
                                    });
                                }}
                            >
                                {Object.entries(data.sectors).map(([k, v]) => (
                                    <option key={k} value={k}>{v.label}</option>
                                ))}
                            </select>
                        </label>
                        <label className="field">ZIMRA TIN Number<input value={profileForm.tin_number ?? ""} onChange={(e) => setProfileForm({ ...profileForm, tin_number: e.target.value })} /></label>
                        <label className="field">VAT Registration Number<input value={profileForm.vat_number ?? ""} onChange={(e) => setProfileForm({ ...profileForm, vat_number: e.target.value })} /></label>
                        <label className="field">ZIMRA BP Number<input value={profileForm.bp_number ?? ""} onChange={(e) => setProfileForm({ ...profileForm, bp_number: e.target.value })} /></label>
                        <label className="field">NSSA Employer Number<input value={profileForm.nssa_number ?? ""} onChange={(e) => setProfileForm({ ...profileForm, nssa_number: e.target.value })} /></label>
                        <label className="field">ZIMDEF Registration No.<input value={profileForm.zimdef_number ?? ""} onChange={(e) => setProfileForm({ ...profileForm, zimdef_number: e.target.value })} /></label>
                        <label className="field">SDF Registration No.<input value={profileForm.sdf_number ?? ""} onChange={(e) => setProfileForm({ ...profileForm, sdf_number: e.target.value })} /></label>
                        <label className="field">Sector NEC Name<input value={profileForm.nec_name ?? ""} onChange={(e) => setProfileForm({ ...profileForm, nec_name: e.target.value })} /></label>
                        <label className="field">VAT Rate (%)<input type="number" step="0.01" value={profileForm.vat_rate} onChange={(e) => setProfileForm({ ...profileForm, vat_rate: e.target.value })} /></label>
                        <label className="field">Corporate Income Tax (%)<input type="number" step="0.01" value={profileForm.corporate_tax_rate} onChange={(e) => setProfileForm({ ...profileForm, corporate_tax_rate: e.target.value })} /></label>
                        <label className="field">AIDS Levy (% of Tax)<input type="number" step="0.01" value={profileForm.aids_levy_rate} onChange={(e) => setProfileForm({ ...profileForm, aids_levy_rate: e.target.value })} /></label>
                        <label className="field">ZIMDEF Rate (% Gross)<input type="number" step="0.01" value={profileForm.zimdef_rate} onChange={(e) => setProfileForm({ ...profileForm, zimdef_rate: e.target.value })} /></label>
                        <label className="field">SDF Rate (% Gross)<input type="number" step="0.01" value={profileForm.sdf_rate} onChange={(e) => setProfileForm({ ...profileForm, sdf_rate: e.target.value })} /></label>
                        <label className="field">NSSA WCIF Rate (% Gross)<input type="number" step="0.01" value={profileForm.wcif_rate} onChange={(e) => setProfileForm({ ...profileForm, wcif_rate: e.target.value })} /></label>
                        <label className="field">NEC Levy Rate (% Gross)<input type="number" step="0.01" value={profileForm.nec_rate} onChange={(e) => setProfileForm({ ...profileForm, nec_rate: e.target.value })} /></label>
                        <label className="field">PMV Tax Cost Cap ({cur})<input type="number" step="0.01" value={profileForm.pmv_cost_cap} onChange={(e) => setProfileForm({ ...profileForm, pmv_cost_cap: e.target.value })} /></label>
                    </div>
                    {canManage && (
                        <div style={{ marginTop: 14 }}>
                            <button className="primary" type="submit" disabled={busy}>Save Statutory Profile</button>
                        </div>
                    )}
                </form>
            )}
        </div>
    );
}
