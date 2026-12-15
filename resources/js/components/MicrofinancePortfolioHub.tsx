import React, { useState } from "react";
import {
    ShieldAlert,
    Landmark,
    Printer,
    RefreshCw,
    CheckCircle2,
    AlertTriangle,
} from "lucide-react";

export type MfiPortfolioData = {
    summary: {
        active_loans: number;
        gross_loan_portfolio: number;
        par_30_balance: number;
        par_30_ratio: number;
        par_90_balance: number;
        par_90_ratio: number;
        required_provision: number;
        ifrs9_total_ecl?: number;
        rbz_regulatory_reserve_transfer?: number;
        net_loan_portfolio: number;
    };
    rbz_buckets: Array<{
        label: string;
        rate: number;
        count: number;
        balance: number;
        provision: number;
    }>;
    ifrs9_stages?: Array<{
        stage: string;
        label: string;
        pd_percent: number;
        count: number;
        ead: number;
        ecl: number;
    }>;
    branch_scorecard: Array<{
        branch_name: string;
        loan_count: number;
        outstanding_balance: number;
        par_30_balance: number;
        par_30_ratio: number;
        required_provision: number;
    }>;
    officer_scorecard: Array<{
        officer_name: string;
        loan_count: number;
        outstanding_balance: number;
        par_30_ratio: number;
        required_provision: number;
    }>;
    sector_breakdown: Array<{
        sector_label: string;
        loan_count: number;
        outstanding_balance: number;
    }>;
    gender_breakdown: Array<{
        gender: string;
        loan_count: number;
        outstanding_balance: number;
    }>;
    watchlist: Array<any>;
    branches: Array<{ id: number; name: string; code: string }>;
    permissions: {
        can_manage: boolean;
        can_approve: boolean;
    };
};

const csrf = () =>
    (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)
        ?.content || "";

export default function MicrofinancePortfolioHub({
    initialData,
}: {
    initialData?: MfiPortfolioData;
}) {
    const [data, setData] = useState<MfiPortfolioData | null>(initialData ?? null);
    const [branchFilter, setBranchFilter] = useState("");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    const reload = async (branchId = branchFilter) => {
        setBusy(true);
        setError(null);
        try {
            const q = branchId ? `?branch_id=${branchId}` : "";
            const res = await fetch(`/mfi/portfolio/data${q}`, {
                headers: { Accept: "application/json" },
            });
            if (res.ok) setData(await res.json());
        } finally {
            setBusy(false);
        }
    };

    const postProvision = async () => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fetch("/mfi/portfolio/post-provision", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrf(),
                },
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) {
                setError(json.message || "Failed to post RBZ provision.");
                return;
            }
            if (json.dashboard) setData(json.dashboard);
            setNotice(json.result?.message || "RBZ provisioning posted.");
        } finally {
            setBusy(false);
        }
    };

    if (!data) {
        return (
            <section className="panel">
                <p className="muted">Loading PAR &amp; RBZ Risk Portfolio…</p>
            </section>
        );
    }

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            <section
                className="panel"
                style={{
                    display: "flex",
                    justifyContent: "space-between",
                    alignItems: "center",
                    flexWrap: "wrap",
                    gap: "0.75rem",
                }}
            >
                <div style={{ display: "flex", alignItems: "center", gap: 10 }}>
                    <ShieldAlert size={22} />
                    <div>
                        <strong>PAR Aging, RBZ Provisioning &amp; Branch Risk</strong>
                        <div className="muted" style={{ fontSize: "0.85rem" }}>
                            Real-time Portfolio at Risk (1 / 30 / 60 / 90+ Days), RBZ Prudential Classification &amp; Quarterly Return Pack
                        </div>
                    </div>
                </div>
                <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
                    <select
                        value={branchFilter}
                        onChange={(e) => {
                            setBranchFilter(e.target.value);
                            reload(e.target.value);
                        }}
                        style={{ padding: "0.45rem 0.65rem", borderRadius: 6 }}
                    >
                        <option value="">All Branches</option>
                        {data.branches.map((b) => (
                            <option key={b.id} value={b.id}>{b.name} ({b.code})</option>
                        ))}
                    </select>
                    <button className="secondary" disabled={busy} onClick={() => reload()}>
                        <RefreshCw size={15} /> Refresh
                    </button>
                    {data.permissions.can_manage && (
                        <button className="primary" disabled={busy} onClick={postProvision}>
                            <CheckCircle2 size={15} /> Post IFRS 9 ECL &amp; RBZ Reserve to GL
                        </button>
                    )}
                    <a
                        className="secondary"
                        href={`/mfi/portfolio/rbz-return${branchFilter ? `?branch_id=${branchFilter}` : ""}`}
                        target="_blank"
                        rel="noreferrer"
                        style={{ display: "inline-flex", alignItems: "center", gap: 6, textDecoration: "none", padding: "0.5rem 0.85rem", borderRadius: 8 }}
                    >
                        <Printer size={15} /> RBZ Return Pack PDF
                    </a>
                </div>
            </section>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            <div className="stats-grid">
                <section className="stat-card">
                    <div><span>Gross Loan Portfolio</span><Landmark size={18} /></div>
                    <strong>${data.summary.gross_loan_portfolio.toLocaleString()}</strong>
                    <small>{data.summary.active_loans} active loans · Net: ${data.summary.net_loan_portfolio.toLocaleString()}</small>
                </section>
                <section className="stat-card">
                    <div><span>PAR &gt; 30 Days</span><AlertTriangle size={18} /></div>
                    <strong>{data.summary.par_30_ratio}%</strong>
                    <small>${data.summary.par_30_balance.toLocaleString()} at risk</small>
                </section>
                <section className="stat-card">
                    <div><span>NPL (PAR &gt; 90 Days)</span><ShieldAlert size={18} /></div>
                    <strong>{data.summary.par_90_ratio}%</strong>
                    <small>${data.summary.par_90_balance.toLocaleString()} non-performing</small>
                </section>
                <section className="stat-card">
                    <div><span>RBZ Required Provision</span><CheckCircle2 size={18} /></div>
                    <strong>${data.summary.required_provision.toLocaleString()}</strong>
                    <small>Per RBZ Prudential Guidelines</small>
                </section>
            </div>

            {data.ifrs9_stages && (
                <section className="panel">
                    <h2>IFRS 9 3-Stage Expected Credit Loss (ECL) &amp; RBZ Reserve Reconciliation</h2>
                    <p className="muted">
                        Collateral-adjusted ECL (PD &times; LGD &times; EAD) expensed via P&amp;L (5910); any excess of RBZ Prudential Provision over IFRS 9 ECL is transferred from Retained Earnings (3200) to Regulatory Credit Risk Reserve (3250).
                    </p>
                    <div className="table-wrap" style={{ marginTop: "0.75rem" }}>
                        <table>
                            <thead>
                                <tr><th>IFRS 9 Stage</th><th>Default PD</th><th>Loans</th><th>Exposure at Default (EAD)</th><th>IFRS 9 ECL</th></tr>
                            </thead>
                            <tbody>
                                {data.ifrs9_stages.map((st) => (
                                    <tr key={st.stage}>
                                        <td><strong>{st.label}</strong></td>
                                        <td>{st.pd_percent}%</td>
                                        <td>{st.count}</td>
                                        <td>${st.ead.toLocaleString()}</td>
                                        <td><strong>${st.ecl.toLocaleString()}</strong></td>
                                    </tr>
                                ))}
                                <tr style={{ background: "var(--surface-alt, #f8fafc)" }}>
                                    <td colSpan={4}><strong>Total IFRS 9 ECL (P&amp;L Expense — Account 5910)</strong></td>
                                    <td><strong>${(data.summary.ifrs9_total_ecl ?? 0).toLocaleString()}</strong></td>
                                </tr>
                                <tr>
                                    <td colSpan={4}><strong>RBZ Prudential Provision Required</strong></td>
                                    <td><strong>${data.summary.required_provision.toLocaleString()}</strong></td>
                                </tr>
                                <tr style={{ background: "#ecfdf5" }}>
                                    <td colSpan={4}><strong>Non-Distributable Regulatory Credit Risk Reserve Transfer (Equity 3250)</strong></td>
                                    <td><strong>${(data.summary.rbz_regulatory_reserve_transfer ?? 0).toLocaleString()}</strong></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            <section className="panel">
                <h2>RBZ Prudential Classification &amp; Provisioning Matrix</h2>
                <div className="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Classification Bucket</th><th>Loans</th><th>Outstanding Balance</th><th>RBZ Rate</th><th>Required Provision</th></tr>
                        </thead>
                        <tbody>
                            {data.rbz_buckets.map((b) => (
                                <tr key={b.label}>
                                    <td><strong>{b.label}</strong></td>
                                    <td>{b.count}</td>
                                    <td>${b.balance.toLocaleString()}</td>
                                    <td>{b.rate}%</td>
                                    <td><strong>${b.provision.toLocaleString()}</strong></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            <section className="panel">
                <h2>Branch &amp; Loan Officer Portfolio Quality</h2>
                <div className="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Branch</th><th>Loans</th><th>Gross Portfolio</th><th>PAR &gt; 30</th><th>PAR 30 %</th><th>Required Provision</th></tr>
                        </thead>
                        <tbody>
                            {data.branch_scorecard.length === 0 ? (
                                <tr><td colSpan={6} className="muted">No active loans across branches.</td></tr>
                            ) : (
                                data.branch_scorecard.map((br) => (
                                    <tr key={br.branch_name}>
                                        <td><strong>{br.branch_name}</strong></td>
                                        <td>{br.loan_count}</td>
                                        <td>${br.outstanding_balance.toLocaleString()}</td>
                                        <td>${br.par_30_balance.toLocaleString()}</td>
                                        <td><strong>{br.par_30_ratio}%</strong></td>
                                        <td>${br.required_provision.toLocaleString()}</td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </section>

            <section className="panel">
                <h2>Arrears Watchlist (Overdue Accounts)</h2>
                <div className="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Loan #</th><th>Borrower</th><th>Branch &amp; Officer</th><th>Days in Arrears</th><th>Balance</th><th>RBZ Class</th><th>Provision</th></tr>
                        </thead>
                        <tbody>
                            {data.watchlist.length === 0 ? (
                                <tr><td colSpan={7} className="muted">Zero accounts in arrears — clean book!</td></tr>
                            ) : (
                                data.watchlist.map((w) => (
                                    <tr key={w.id}>
                                        <td><strong>{w.loan_number}</strong></td>
                                        <td>{w.borrower_name}</td>
                                        <td>{w.branch_name} · {w.loan_officer_name}</td>
                                        <td style={{ color: "#b91c1c", fontWeight: 700 }}>{w.days_in_arrears} days</td>
                                        <td>{w.currency} {w.outstanding_balance.toLocaleString()}</td>
                                        <td><span className="soft-badge">{w.rbz_class_label}</span></td>
                                        <td>${w.required_provision.toLocaleString()}</td>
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
