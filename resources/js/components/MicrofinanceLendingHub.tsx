import React, { useState } from "react";
import {
    Landmark,
    Users,
    CreditCard,
    CheckCircle2,
    XCircle,
    Send,
    Plus,
    ShieldCheck,
    Layers,
    RefreshCw,
} from "lucide-react";

export type MfiLendingData = {
    portal_slug?: string;
    borrower_app_url?: string;
    summary: {
        active_loan_count: number;
        pending_approval_count: number;
        total_disbursed_principal: number;
        outstanding_book: number;
        total_collected: number;
        borrower_count: number;
        verified_kyc_count: number;
    };
    branches: Array<{ id: number; name: string; code: string }>;
    products: Array<any>;
    borrowers: Array<any>;
    loans: Array<any>;
    collaterals: Array<any>;
    repayments: Array<any>;
    options: {
        categories: Record<string, string>;
        sectors: Record<string, string>;
        channels: Record<string, string>;
    };
    permissions: {
        can_originate: boolean;
        can_approve: boolean;
        can_manage: boolean;
    };
};

const csrf = () =>
    (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)
        ?.content || "";

export default function MicrofinanceLendingHub({
    initialData,
}: {
    initialData?: MfiLendingData;
}) {
    const [data, setData] = useState<MfiLendingData | null>(initialData ?? null);
    const [tab, setTab] = useState<
        "loans" | "borrowers" | "repayments" | "ssb" | "collateral" | "products"
    >("loans");
    const [branchFilter, setBranchFilter] = useState<string>("");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const [productForm, setProductForm] = useState({
        code: "",
        name: "",
        category: "salary_ssb",
        currency: "USD",
        interest_method: "reducing_balance",
        interest_rate_monthly: "10",
        establishment_fee_percent: "5",
        insurance_fee_percent: "1",
        min_amount: "50",
        max_amount: "15000",
        min_tenure_months: "1",
        max_tenure_months: "24",
        max_dti_percent: "40",
    });

    const [borrowerForm, setBorrowerForm] = useState({
        branch_id: "",
        full_name: "",
        gender: "female",
        national_id: "",
        phone: "",
        borrower_type: "civil_servant",
        ec_number: "",
        employer_name: "",
        sector: "consumption",
        monthly_net_income: "",
        payout_channel: "ecocash",
        payout_account: "",
        kyc_status: "verified",
        is_pep: false,
    });

    const [loanForm, setLoanForm] = useState({
        branch_id: "",
        borrower_id: "",
        product_id: "",
        principal_amount: "",
        tenure_months: "6",
        first_repayment_date: "",
        purpose: "",
    });

    const [repayForm, setRepayForm] = useState({
        loan_id: "",
        payment_date: new Date().toISOString().slice(0, 10),
        amount: "",
        channel: "ecocash",
        reference: "",
        notes: "",
    });

    const [ssbForm, setSsbForm] = useState({
        batch_code: `SSB-${new Date().toISOString().slice(0, 7).replace("-", "")}`,
        payment_date: new Date().toISOString().slice(0, 10),
        channel: "ssb_deduction",
        raw_lines: "",
    });
    const [ssbResult, setSsbResult] = useState<any>(null);

    const [collForm, setCollForm] = useState({
        loan_id: "",
        collateral_type: "motor_vehicle",
        description: "",
        identifier: "",
        forced_sale_value: "",
        market_value: "",
        custody_status: "pledged",
    });

    const api = async (url: string, method = "GET", body?: any) => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fetch(url, {
                method,
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrf(),
                },
                body: body ? JSON.stringify(body) : undefined,
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg =
                    json.message ||
                    (json.errors
                        ? Object.values(json.errors).flat().join(" ")
                        : `Request failed (${res.status})`);
                setError(msg);
                return null;
            }
            return json;
        } catch (e: any) {
            setError(e?.message || "Network error");
            return null;
        } finally {
            setBusy(false);
        }
    };

    const reload = async (branchId = branchFilter) => {
        const q = branchId ? `?branch_id=${branchId}` : "";
        const res = await api(`/mfi/lending/data${q}`);
        if (res) setData(res);
    };

    const submitProduct = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await api("/mfi/products", "POST", {
            ...productForm,
            interest_rate_monthly: Number(productForm.interest_rate_monthly),
            establishment_fee_percent: Number(productForm.establishment_fee_percent),
            insurance_fee_percent: Number(productForm.insurance_fee_percent),
            min_amount: Number(productForm.min_amount),
            max_amount: Number(productForm.max_amount),
            min_tenure_months: Number(productForm.min_tenure_months),
            max_tenure_months: Number(productForm.max_tenure_months),
            max_dti_percent: Number(productForm.max_dti_percent),
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setProductForm({ ...productForm, code: "", name: "" });
            setNotice("Loan product saved.");
        }
    };

    const submitBorrower = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await api("/mfi/borrowers", "POST", {
            ...borrowerForm,
            branch_id: borrowerForm.branch_id ? Number(borrowerForm.branch_id) : undefined,
            monthly_net_income: Number(borrowerForm.monthly_net_income || 0),
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setBorrowerForm({
                ...borrowerForm,
                full_name: "",
                national_id: "",
                phone: "",
                ec_number: "",
                monthly_net_income: "",
            });
            setNotice("Borrower KYC profile registered.");
        }
    };

    const submitLoan = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!data) return;
        const res = await api("/mfi/loans", "POST", {
            ...loanForm,
            branch_id: loanForm.branch_id ? Number(loanForm.branch_id) : undefined,
            borrower_id: Number(loanForm.borrower_id || data.borrowers[0]?.id),
            product_id: Number(loanForm.product_id || data.products[0]?.id),
            principal_amount: Number(loanForm.principal_amount),
            tenure_months: Number(loanForm.tenure_months),
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setLoanForm({ ...loanForm, principal_amount: "", purpose: "" });
            setNotice("Loan application created with amortization schedule.");
        }
    };

    const decideLoan = async (loanId: number, decision: "approved" | "rejected") => {
        const res = await api(`/mfi/loans/${loanId}/approve`, "POST", { decision });
        if (res?.dashboard) {
            setData(res.dashboard);
            setNotice(`Loan ${decision}.`);
        }
    };

    const disburseLoan = async (loanId: number) => {
        const res = await api(`/mfi/loans/${loanId}/disburse`, "POST", {
            disbursement_date: new Date().toISOString().slice(0, 10),
            disbursement_channel: "ecocash",
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setNotice("Loan disbursed and posted to GL.");
        }
    };

    const submitRepayment = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!data) return;
        const activeLoans = data.loans.filter((l) =>
            ["active", "defaulted"].includes(l.status),
        );
        const res = await api("/mfi/repayments", "POST", {
            ...repayForm,
            loan_id: Number(repayForm.loan_id || activeLoans[0]?.id),
            amount: Number(repayForm.amount),
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setRepayForm({ ...repayForm, amount: "", reference: "", notes: "" });
            setNotice("Repayment receipted (Penalties → Interest → Fees → Principal) and posted to GL.");
        }
    };

    const submitSsbBatch = async (e: React.FormEvent) => {
        e.preventDefault();
        const items = ssbForm.raw_lines
            .split(/\r?\n/)
            .map((line) => line.trim())
            .filter(Boolean)
            .map((line) => {
                const [idPart, amtPart] = line.split(/[,\t;]+/).map((s) => s.trim());
                const isLoanNo = idPart.toUpperCase().startsWith("LN-");
                return {
                    ec_number: isLoanNo ? "" : idPart,
                    loan_number: isLoanNo ? idPart : "",
                    amount: Number(amtPart || 0),
                };
            })
            .filter((r) => r.amount > 0);

        if (items.length === 0) {
            setError("Enter at least one valid line in format: EC_NUMBER, AMOUNT (or LN-..., AMOUNT)");
            return;
        }
        const res = await api("/mfi/ssb-batch", "POST", {
            batch_code: ssbForm.batch_code,
            payment_date: ssbForm.payment_date,
            channel: ssbForm.channel,
            items,
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setSsbResult(res.batch);
            setNotice(`SSB/Payroll batch processed: ${res.batch.matched_count} matched, ${res.batch.unmatched_count} unmatched.`);
        }
    };

    const submitCollateral = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!data) return;
        const res = await api("/mfi/collaterals", "POST", {
            ...collForm,
            loan_id: Number(collForm.loan_id || data.loans[0]?.id),
            forced_sale_value: Number(collForm.forced_sale_value || 0),
            market_value: Number(collForm.market_value || 0),
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setCollForm({ ...collForm, description: "", identifier: "", forced_sale_value: "", market_value: "" });
            setNotice("Collateral asset pledged to loan.");
        }
    };

    if (!data) {
        return (
            <section className="panel">
                <p className="muted">Loading Microfinance Lending workspace…</p>
            </section>
        );
    }

    const activeLoans = data.loans.filter((l) => ["active", "defaulted"].includes(l.status));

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
                    <Landmark size={22} />
                    <div>
                        <strong>Multi-Branch Microfinance Lending &amp; Collections</strong>
                        <div className="muted" style={{ fontSize: "0.85rem" }}>
                            RBZ Credit-Only MFI Workflow · KYC, Schedules, Credit Approvals, GL Disbursements &amp; SSB Batch Recon
                        </div>
                    </div>
                </div>
                <div style={{ display: "flex", gap: 8, alignItems: "center" }}>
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
                            <option key={b.id} value={b.id}>
                                {b.name} ({b.code})
                            </option>
                        ))}
                    </select>
                    <button className="secondary" disabled={busy} onClick={() => reload()}>
                        <RefreshCw size={15} /> Refresh
                    </button>
                </div>
            </section>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            {data.borrower_app_url && (
                <section
                    className="panel"
                    style={{
                        display: "flex",
                        justifyContent: "space-between",
                        alignItems: "center",
                        flexWrap: "wrap",
                        gap: "0.75rem",
                        borderLeft: "4px solid #0d5c46",
                    }}
                >
                    <div>
                        <strong>Client Mobile Loan App (Installable PWA)</strong>
                        <div className="muted" style={{ fontSize: "0.85rem" }}>
                            Share this branded link with borrowers &amp; prospective clients to apply, check balances, and repay on their phones:{" "}
                            <code>{data.borrower_app_url}</code>
                        </div>
                    </div>
                    <div style={{ display: "flex", gap: 8 }}>
                        <button
                            className="secondary"
                            onClick={() => {
                                navigator.clipboard?.writeText(data.borrower_app_url || "");
                                setNotice("Client Mobile App link copied to clipboard!");
                            }}
                        >
                            Copy App Link
                        </button>
                        <a
                            className="primary"
                            href={data.borrower_app_url}
                            target="_blank"
                            rel="noreferrer"
                            style={{ textDecoration: "none", padding: "0.5rem 0.9rem", borderRadius: 6 }}
                        >
                            Open Client App
                        </a>
                    </div>
                </section>
            )}

            <div className="stats-grid">
                <section className="stat-card">
                    <div><span>Active Loan Book</span><Landmark size={18} /></div>
                    <strong>${data.summary.outstanding_book.toLocaleString()}</strong>
                    <small>{data.summary.active_loan_count} active loans · {data.summary.pending_approval_count} pending</small>
                </section>
                <section className="stat-card">
                    <div><span>Total Disbursed Principal</span><Send size={18} /></div>
                    <strong>${data.summary.total_disbursed_principal.toLocaleString()}</strong>
                    <small>Posted across branches</small>
                </section>
                <section className="stat-card">
                    <div><span>Total Collections</span><CreditCard size={18} /></div>
                    <strong>${data.summary.total_collected.toLocaleString()}</strong>
                    <small>Waterfall allocated &amp; GL synced</small>
                </section>
                <section className="stat-card">
                    <div><span>Borrowers (KYC Verified)</span><Users size={18} /></div>
                    <strong>{data.summary.verified_kyc_count} / {data.summary.borrower_count}</strong>
                    <small>FIU KYC &amp; PEP screened</small>
                </section>
            </div>

            <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap" }}>
                {(
                    [
                        ["loans", "1. Loans & Credit Approvals"],
                        ["borrowers", "2. Borrowers & FIU KYC"],
                        ["repayments", "3. Repayments & Waterfall"],
                        ["ssb", "4. SSB / Payroll Batch Recon"],
                        ["collateral", "5. Collateral & LTV"],
                        ["products", "6. Loan Products"],
                    ] as const
                ).map(([k, label]) => (
                    <button
                        key={k}
                        className={tab === k ? "primary" : "secondary"}
                        onClick={() => setTab(k)}
                    >
                        {label}
                    </button>
                ))}
            </div>

            {/* TAB 1: LOANS */}
            {tab === "loans" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    {data.permissions.can_originate && data.borrowers.length > 0 && data.products.length > 0 && (
                        <section className="panel">
                            <h2>Originate Loan Application</h2>
                            <form
                                onSubmit={submitLoan}
                                style={{
                                    display: "grid",
                                    gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))",
                                    gap: "0.75rem",
                                    marginTop: "0.75rem",
                                    alignItems: "end",
                                }}
                            >
                                <label className="field">
                                    Borrower
                                    <select
                                        value={loanForm.borrower_id || String(data.borrowers[0]?.id ?? "")}
                                        onChange={(e) => setLoanForm({ ...loanForm, borrower_id: e.target.value })}
                                    >
                                        {data.borrowers.map((b) => (
                                            <option key={b.id} value={b.id}>
                                                {b.full_name} ({b.borrower_code}{b.ec_number ? ` · EC ${b.ec_number}` : ""})
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="field">
                                    Loan Product
                                    <select
                                        value={loanForm.product_id || String(data.products[0]?.id ?? "")}
                                        onChange={(e) => setLoanForm({ ...loanForm, product_id: e.target.value })}
                                    >
                                        {data.products.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.name} ({p.interest_rate_monthly}%/mo {p.interest_method})
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="field">
                                    Principal Amount
                                    <input
                                        type="number"
                                        step="0.01"
                                        required
                                        value={loanForm.principal_amount}
                                        onChange={(e) => setLoanForm({ ...loanForm, principal_amount: e.target.value })}
                                    />
                                </label>
                                <label className="field">
                                    Tenure (Months)
                                    <input
                                        type="number"
                                        min="1"
                                        max="120"
                                        required
                                        value={loanForm.tenure_months}
                                        onChange={(e) => setLoanForm({ ...loanForm, tenure_months: e.target.value })}
                                    />
                                </label>
                                <label className="field">
                                    Purpose
                                    <input
                                        value={loanForm.purpose}
                                        onChange={(e) => setLoanForm({ ...loanForm, purpose: e.target.value })}
                                        placeholder="e.g. School fees / Working capital"
                                    />
                                </label>
                                <button className="primary" type="submit" disabled={busy}>
                                    <Plus size={15} /> Originate Loan
                                </button>
                            </form>
                        </section>
                    )}

                    <section className="panel">
                        <h2>Loan Register &amp; Credit Committee Queue</h2>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Loan # &amp; Branch</th>
                                        <th>Borrower</th>
                                        <th>Product</th>
                                        <th>Principal / Instalment</th>
                                        <th>Outstanding</th>
                                        <th>DTI / Arrears</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.loans.length === 0 ? (
                                        <tr><td colSpan={8} className="muted">No loans yet. Create a loan product and borrower first.</td></tr>
                                    ) : (
                                        data.loans.map((l) => (
                                            <tr key={l.id}>
                                                <td>
                                                    <strong>{l.loan_number}</strong>
                                                    <small style={{ display: "block" }}>{l.branch_name}</small>
                                                </td>
                                                <td>
                                                    <strong>{l.borrower_name}</strong>
                                                    <small style={{ display: "block" }}>{l.ec_number ? `EC: ${l.ec_number}` : l.borrower_code}</small>
                                                </td>
                                                <td>{l.product_name}</td>
                                                <td>
                                                    {l.currency} {l.principal_amount.toLocaleString()}
                                                    <small style={{ display: "block" }}>{l.monthly_instalment.toLocaleString()}/mo × {l.tenure_months}m</small>
                                                </td>
                                                <td><strong>{l.currency} {l.outstanding_balance.toLocaleString()}</strong></td>
                                                <td>
                                                    DTI {l.dti_ratio_percent}%
                                                    <small style={{ display: "block", color: l.days_in_arrears > 0 ? "#b91c1c" : "#065f46" }}>
                                                        {l.days_in_arrears > 0 ? `${l.days_in_arrears}d arrears` : "Current"}
                                                    </small>
                                                </td>
                                                <td><span className="soft-badge">{l.status.replace("_", " ").toUpperCase()}</span></td>
                                                <td style={{ whiteSpace: "nowrap" }}>
                                                    {data.permissions.can_approve && l.status === "pending_approval" && (
                                                        <>
                                                            <button className="primary" onClick={() => decideLoan(l.id, "approved")}>
                                                                <CheckCircle2 size={14} /> Approve
                                                            </button>{" "}
                                                            <button className="secondary" onClick={() => decideLoan(l.id, "rejected")}>
                                                                <XCircle size={14} /> Reject
                                                            </button>
                                                        </>
                                                    )}
                                                    {data.permissions.can_approve && l.status === "approved" && (
                                                        <button className="primary" onClick={() => disburseLoan(l.id)}>
                                                            <Send size={14} /> Disburse &amp; Post GL
                                                        </button>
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
            )}

            {/* TAB 2: BORROWERS */}
            {tab === "borrowers" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    {data.permissions.can_originate && (
                        <section className="panel">
                            <h2>Register Borrower (FIU KYC)</h2>
                            <form
                                onSubmit={submitBorrower}
                                style={{
                                    display: "grid",
                                    gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))",
                                    gap: "0.75rem",
                                    marginTop: "0.75rem",
                                    alignItems: "end",
                                }}
                            >
                                <label className="field">Branch<select value={borrowerForm.branch_id} onChange={(e) => setBorrowerForm({ ...borrowerForm, branch_id: e.target.value })}><option value="">Default Branch</option>{data.branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
                                <label className="field">Full Name<input required value={borrowerForm.full_name} onChange={(e) => setBorrowerForm({ ...borrowerForm, full_name: e.target.value })} /></label>
                                <label className="field">National ID<input required value={borrowerForm.national_id} onChange={(e) => setBorrowerForm({ ...borrowerForm, national_id: e.target.value })} placeholder="63-123456A42" /></label>
                                <label className="field">Phone<input required value={borrowerForm.phone} onChange={(e) => setBorrowerForm({ ...borrowerForm, phone: e.target.value })} placeholder="+263 77..." /></label>
                                <label className="field">Gender<select value={borrowerForm.gender} onChange={(e) => setBorrowerForm({ ...borrowerForm, gender: e.target.value })}><option value="female">Female</option><option value="male">Male</option><option value="corporate">Corporate</option></select></label>
                                <label className="field">SSB EC Number<input value={borrowerForm.ec_number} onChange={(e) => setBorrowerForm({ ...borrowerForm, ec_number: e.target.value })} placeholder="Optional (Civil Service)" /></label>
                                <label className="field">Employer / Business<input value={borrowerForm.employer_name} onChange={(e) => setBorrowerForm({ ...borrowerForm, employer_name: e.target.value })} /></label>
                                <label className="field">Net Monthly Income<input type="number" step="0.01" value={borrowerForm.monthly_net_income} onChange={(e) => setBorrowerForm({ ...borrowerForm, monthly_net_income: e.target.value })} /></label>
                                <label className="field">Sector<select value={borrowerForm.sector} onChange={(e) => setBorrowerForm({ ...borrowerForm, sector: e.target.value })}>{Object.entries(data.options.sectors).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                                <label className="field">KYC Status<select value={borrowerForm.kyc_status} onChange={(e) => setBorrowerForm({ ...borrowerForm, kyc_status: e.target.value })}><option value="verified">Verified</option><option value="pending">Pending</option><option value="flagged_pep">Flagged PEP</option></select></label>
                                <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Register Borrower</button>
                            </form>
                        </section>
                    )}

                    <section className="panel">
                        <h2>Borrower Registry</h2>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr><th>Code &amp; Name</th><th>Branch</th><th>National ID / EC#</th><th>Employer &amp; Net Pay</th><th>KYC Status</th></tr>
                                </thead>
                                <tbody>
                                    {data.borrowers.map((b) => (
                                        <tr key={b.id}>
                                            <td><strong>{b.full_name}</strong><small style={{ display: "block" }}>{b.borrower_code} · {b.phone}</small></td>
                                            <td>{b.branch_name}</td>
                                            <td>{b.national_id}{b.ec_number ? ` · EC ${b.ec_number}` : ""}</td>
                                            <td>{b.employer_name || "—"}<small style={{ display: "block" }}>Net: ${Number(b.monthly_net_income).toLocaleString()}/mo</small></td>
                                            <td><span className="soft-badge">{String(b.kyc_status).toUpperCase()}</span></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {/* TAB 3: REPAYMENTS */}
            {tab === "repayments" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    {data.permissions.can_originate && activeLoans.length > 0 && (
                        <section className="panel">
                            <h2>Record Loan Repayment (Automatic Waterfall → GL)</h2>
                            <form
                                onSubmit={submitRepayment}
                                style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))", gap: "0.75rem", marginTop: "0.75rem", alignItems: "end" }}
                            >
                                <label className="field">Loan<select value={repayForm.loan_id || String(activeLoans[0]?.id ?? "")} onChange={(e) => setRepayForm({ ...repayForm, loan_id: e.target.value })}>{activeLoans.map((l) => <option key={l.id} value={l.id}>{l.loan_number} — {l.borrower_name} (Bal: {l.outstanding_balance})</option>)}</select></label>
                                <label className="field">Payment Date<input type="date" required value={repayForm.payment_date} onChange={(e) => setRepayForm({ ...repayForm, payment_date: e.target.value })} /></label>
                                <label className="field">Amount<input type="number" step="0.01" required value={repayForm.amount} onChange={(e) => setRepayForm({ ...repayForm, amount: e.target.value })} /></label>
                                <label className="field">Channel<select value={repayForm.channel} onChange={(e) => setRepayForm({ ...repayForm, channel: e.target.value })}>{Object.entries(data.options.channels).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                                <label className="field">Reference<input value={repayForm.reference} onChange={(e) => setRepayForm({ ...repayForm, reference: e.target.value })} placeholder="EcoCash / Bank Ref" /></label>
                                <button className="primary" type="submit" disabled={busy}><CreditCard size={15} /> Receipt Payment</button>
                            </form>
                        </section>
                    )}

                    <section className="panel">
                        <h2>Recent Repayments &amp; Waterfall Allocation</h2>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr><th>Receipt #</th><th>Loan</th><th>Date &amp; Channel</th><th>Total Paid</th><th>Allocation (Pen / Int / Fee / Prin)</th></tr>
                                </thead>
                                <tbody>
                                    {data.repayments.map((r) => (
                                        <tr key={r.id}>
                                            <td><strong>{r.receipt_number}</strong></td>
                                            <td>{r.loan_number}</td>
                                            <td>{r.payment_date} · {r.channel}</td>
                                            <td><strong>{r.currency} {Number(r.amount).toLocaleString()}</strong></td>
                                            <td>{r.allocated_penalty} / {r.allocated_interest} / {r.allocated_fees} / {r.allocated_principal}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {/* TAB 4: SSB / PAYROLL BATCH */}
            {tab === "ssb" && (
                <section className="panel">
                    <h2>SSB &amp; Corporate Payroll Bulk Deduction Reconciliation</h2>
                    <p className="muted">Paste monthly SSB or employer deduction remittance lines (one per line: <code>EC_NUMBER, AMOUNT</code> or <code>LN-YYYYMM-XXXX, AMOUNT</code>) to auto-receipt and post to GL.</p>
                    <form onSubmit={submitSsbBatch} style={{ display: "grid", gap: "0.75rem", marginTop: "0.75rem" }}>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))", gap: "0.75rem" }}>
                            <label className="field">Batch Code<input required value={ssbForm.batch_code} onChange={(e) => setSsbForm({ ...ssbForm, batch_code: e.target.value })} /></label>
                            <label className="field">Remittance Date<input type="date" required value={ssbForm.payment_date} onChange={(e) => setSsbForm({ ...ssbForm, payment_date: e.target.value })} /></label>
                            <label className="field">Channel<select value={ssbForm.channel} onChange={(e) => setSsbForm({ ...ssbForm, channel: e.target.value })}><option value="ssb_deduction">SSB Civil Service</option><option value="payroll_deduction">Corporate Payroll</option></select></label>
                        </div>
                        <label className="field">
                            Remittance Lines
                            <textarea rows={5} value={ssbForm.raw_lines} onChange={(e) => setSsbForm({ ...ssbForm, raw_lines: e.target.value })} placeholder={"EC123456A, 120.00\nEC987654B, 85.50"} />
                        </label>
                        <div>
                            <button className="primary" type="submit" disabled={busy || !data.permissions.can_manage}>
                                <Layers size={15} /> Reconcile &amp; Receipt Batch
                            </button>
                        </div>
                    </form>
                    {ssbResult && (
                        <div className="notice success" style={{ marginTop: "1rem" }}>
                            Batch <strong>{ssbResult.batch_code}</strong>: {ssbResult.matched_count} matched (${ssbResult.total_collected}), {ssbResult.unmatched_count} unmatched.
                        </div>
                    )}
                </section>
            )}

            {/* TAB 5: COLLATERAL */}
            {tab === "collateral" && (
                <section className="panel">
                    <h2>Collateral &amp; Surety Register</h2>
                    {data.permissions.can_originate && data.loans.length > 0 && (
                        <form onSubmit={submitCollateral} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Loan<select value={collForm.loan_id || String(data.loans[0]?.id ?? "")} onChange={(e) => setCollForm({ ...collForm, loan_id: e.target.value })}>{data.loans.map((l) => <option key={l.id} value={l.id}>{l.loan_number} — {l.borrower_name}</option>)}</select></label>
                            <label className="field">Type<select value={collForm.collateral_type} onChange={(e) => setCollForm({ ...collForm, collateral_type: e.target.value })}><option value="motor_vehicle">Motor Vehicle</option><option value="title_deed">Title Deed</option><option value="household_chattel">Household Chattel</option><option value="business_equipment">Business Equipment</option><option value="guarantor_surety">Guarantor / Surety</option></select></label>
                            <label className="field">Description<input required value={collForm.description} onChange={(e) => setCollForm({ ...collForm, description: e.target.value })} placeholder="e.g. 2018 Honda Fit" /></label>
                            <label className="field">Reg / Deed / ID<input value={collForm.identifier} onChange={(e) => setCollForm({ ...collForm, identifier: e.target.value })} /></label>
                            <label className="field">Forced Sale Value<input type="number" step="0.01" required value={collForm.forced_sale_value} onChange={(e) => setCollForm({ ...collForm, forced_sale_value: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><ShieldCheck size={15} /> Pledge Collateral</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Loan</th><th>Type</th><th>Description</th><th>Identifier</th><th>Forced Sale Value</th><th>Custody</th></tr></thead>
                            <tbody>
                                {data.collaterals.map((c) => (
                                    <tr key={c.id}>
                                        <td><strong>{c.loan_number}</strong></td>
                                        <td>{c.collateral_type}</td>
                                        <td>{c.description}</td>
                                        <td>{c.identifier || "—"}</td>
                                        <td>${Number(c.forced_sale_value).toLocaleString()}</td>
                                        <td><span className="soft-badge">{c.custody_status}</span></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {/* TAB 6: LOAN PRODUCTS */}
            {tab === "products" && (
                <section className="panel">
                    <h2>Microfinance Loan Products</h2>
                    {data.permissions.can_manage && (
                        <form onSubmit={submitProduct} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: "0.75rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Code<input required value={productForm.code} onChange={(e) => setProductForm({ ...productForm, code: e.target.value })} placeholder="SSB-USD" /></label>
                            <label className="field">Product Name<input required value={productForm.name} onChange={(e) => setProductForm({ ...productForm, name: e.target.value })} placeholder="Civil Service SSB Loan" /></label>
                            <label className="field">Category<select value={productForm.category} onChange={(e) => setProductForm({ ...productForm, category: e.target.value })}>{Object.entries(data.options.categories).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                            <label className="field">Interest Method<select value={productForm.interest_method} onChange={(e) => setProductForm({ ...productForm, interest_method: e.target.value })}><option value="reducing_balance">Reducing Balance</option><option value="flat">Flat Rate</option></select></label>
                            <label className="field">Monthly Rate %<input type="number" step="0.1" required value={productForm.interest_rate_monthly} onChange={(e) => setProductForm({ ...productForm, interest_rate_monthly: e.target.value })} /></label>
                            <label className="field">Est. Fee %<input type="number" step="0.1" value={productForm.establishment_fee_percent} onChange={(e) => setProductForm({ ...productForm, establishment_fee_percent: e.target.value })} /></label>
                            <label className="field">Max DTI %<input type="number" step="1" value={productForm.max_dti_percent} onChange={(e) => setProductForm({ ...productForm, max_dti_percent: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={15} /> Save Product</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Code</th><th>Name</th><th>Category</th><th>Rate / Method</th><th>Fees</th><th>Limits &amp; DTI</th></tr></thead>
                            <tbody>
                                {data.products.map((p) => (
                                    <tr key={p.id}>
                                        <td><strong>{p.code}</strong></td>
                                        <td>{p.name}</td>
                                        <td>{data.options.categories[p.category] ?? p.category}</td>
                                        <td>{p.interest_rate_monthly}%/mo ({p.interest_method})</td>
                                        <td>Est {p.establishment_fee_percent}% · Ins {p.insurance_fee_percent}%</td>
                                        <td>{p.currency} {p.min_amount}–{p.max_amount} · DTI ≤ {p.max_dti_percent}%</td>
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
