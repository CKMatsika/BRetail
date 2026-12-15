import React, { useEffect, useState } from "react";
import {
    QrCode,
    ShieldCheck,
    Play,
    Square,
    RefreshCw,
    FileText,
    Plus,
    Trash2,
    Key,
    Download,
    CheckCircle2,
    AlertTriangle,
    Globe,
    Copy,
    Receipt,
} from "lucide-react";

type FiscalDevice = {
    id: number;
    device_id: number;
    serial_no: string;
    model_name: string;
    model_version: string;
    environment: "simulator" | "test" | "production";
    operating_mode: string;
    key_algorithm: string;
    taxpayer_name: string | null;
    taxpayer_tin: string | null;
    vat_number: string | null;
    branch_name: string | null;
    qr_url: string;
    certificate_valid_till: string | null;
    status: string;
    current_fiscal_day_no: number;
    fiscal_day_status: string;
    fiscal_day_opened_at: string | null;
    last_receipt_global_no: number;
    last_receipt_counter: number;
    webhook_url: string | null;
    auto_fiscalise_sales: boolean;
    tax_mappings: {
        id: number;
        source_code: string;
        tax_id: number;
        tax_code: string;
        tax_name: string;
        tax_percent: number | null;
        is_exempt: boolean;
    }[];
    currency_mappings: {
        id: number;
        source_currency: string;
        zimra_currency: string;
        active: boolean;
    }[];
    api_keys: {
        id: number;
        name: string;
        app_name: string;
        api_key: string;
        active: boolean;
        last_used_at: string | null;
    }[];
};

type FiscalDay = {
    id: number;
    fiscal_day_no: number;
    status: string;
    opened_at: string;
    closed_at: string | null;
    receipt_count: number;
    counters: any[] | null;
};

type FiscalReceipt = {
    id: number;
    fiscal_day_no: number;
    receipt_type: string;
    invoice_no: string;
    receipt_counter: number;
    receipt_global_no: number;
    receipt_date: string;
    currency: string;
    receipt_total: number;
    verification_code: string | null;
    qr_url: string | null;
    status: string;
    validation_color: string | null;
    error_message: string | null;
};

type UnfiscalisedInvoice = {
    id: number;
    number: string;
    type: string;
    customer_name: string;
    currency: string;
    total: number;
    date: string;
    status: string;
};

type FiscalData = {
    devices: FiscalDevice[];
    active_device: FiscalDevice | null;
    fiscal_days: FiscalDay[];
    receipts: FiscalReceipt[];
    live_counters: any[];
    unfiscalised_invoices: UnfiscalisedInvoice[];
    supported_currencies: string[];
    api_base_url: string;
};

const csrf = () =>
    (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)
        ?.content || "";

async function apiFetch(url: string, options: RequestInit = {}) {
    const res = await fetch(url, {
        ...options,
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": csrf(),
            ...(options.headers || {}),
        },
    });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw new Error(json.message || json.error || `Request failed (${res.status})`);
    }
    return json;
}

export default function FiscalisationHub({ canManage }: { canManage: boolean }) {
    const [data, setData] = useState<FiscalData | null>(null);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [tab, setTab] = useState<
        "overview" | "receipts" | "reports" | "mappings" | "api"
    >("overview");

    // Device registration form
    const [devForm, setDevForm] = useState({
        device_id: "10001",
        serial_no: "BLONE-VFD-001",
        activation_key: "SIMKEY01",
        environment: "simulator",
        taxpayer_name: "",
        taxpayer_tin: "2000123456",
        vat_number: "100123456",
        branch_name: "Head Office",
    });

    // Receipt submission form
    const [rcpForm, setRcpForm] = useState({
        receipt_type: "FiscalInvoice",
        invoice_no: "",
        currency: "USD",
        tax_inclusive: true,
        payment_method: "Cash",
        buyer_name: "",
        buyer_tin: "",
        buyer_vat: "",
        buyer_phone: "",
        buyer_email: "",
        buyer_city: "",
        buyer_street: "",
        orig_global_no: "",
        orig_fiscal_day_no: "",
        receipt_notes: "",
        offline: false,
        line_name: "General Merchandise",
        hs_code: "99000000",
        quantity: "1",
        unit_price: "100.00",
        tax_code: "VAT15",
    });

    // Tax & currency mapping forms
    const [taxForm, setTaxForm] = useState({
        source_code: "OUTPUT2",
        tax_id: "1",
        tax_code: "A",
        tax_name: "Standard Rated VAT 15%",
        tax_percent: "15",
        is_exempt: false,
    });
    const [curForm, setCurForm] = useState({
        source_currency: "GBP",
        zimra_currency: "GBP",
    });

    // API Key form + one-time reveal
    const [keyForm, setKeyForm] = useState({
        name: "External ERP Connector",
        app_name: "Xero",
    });
    const [newSecret, setNewSecret] = useState<{
        api_key: string;
        api_secret: string;
    } | null>(null);

    const load = async (deviceId?: number) => {
        setLoading(true);
        setError(null);
        try {
            const qs = deviceId ? `?device_id=${deviceId}` : "";
            const res = await apiFetch(`/fiscalisation/data${qs}`);
            setData(res);
            if (!res.active_device) {
                setTab("api");
            }
        } catch (e: any) {
            setError(e.message);
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        load();
    }, []);

    const active = data?.active_device ?? null;

    const runAction = async (fn: () => Promise<void>, successMsg: string) => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            await fn();
            setNotice(successMsg);
            await load(active?.id);
        } catch (e: any) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    };

    const handleRegisterDevice = (e: React.FormEvent) => {
        e.preventDefault();
        runAction(async () => {
            const res = await apiFetch("/fiscalisation/devices", {
                method: "POST",
                body: JSON.stringify({
                    ...devForm,
                    device_id: Number(devForm.device_id),
                }),
            });
            await load(res.device?.id);
            setTab("overview");
        }, "Virtual Fiscal Device registered & certificate issued.");
    };

    const handleSubmitReceipt = (e: React.FormEvent) => {
        e.preventDefault();
        if (!active) return;
        const isAdj = rcpForm.receipt_type === "CreditNote" || rcpForm.receipt_type === "DebitNote";
        runAction(async () => {
            await apiFetch(`/fiscalisation/devices/${active.id}/receipts`, {
                method: "POST",
                body: JSON.stringify({
                    receipt_type: rcpForm.receipt_type,
                    invoice_no: rcpForm.invoice_no || undefined,
                    currency: rcpForm.currency,
                    tax_inclusive: rcpForm.tax_inclusive,
                    payment_method: rcpForm.payment_method,
                    offline: rcpForm.offline,
                    receipt_notes: rcpForm.receipt_notes || undefined,
                    credit_debit_note: isAdj
                        ? {
                              deviceID: active.device_id,
                              receiptGlobalNo: Number(rcpForm.orig_global_no) || undefined,
                              fiscalDayNo: Number(rcpForm.orig_fiscal_day_no) || undefined,
                          }
                        : undefined,
                    buyer_data: rcpForm.buyer_name
                        ? {
                              buyerRegisterName: rcpForm.buyer_name,
                              buyerTIN: rcpForm.buyer_tin || undefined,
                              VATNumber: rcpForm.buyer_vat || undefined,
                              buyerContacts:
                                  rcpForm.buyer_phone || rcpForm.buyer_email
                                      ? {
                                            phoneNo: rcpForm.buyer_phone || undefined,
                                            email: rcpForm.buyer_email || undefined,
                                        }
                                      : undefined,
                              buyerAddress:
                                  rcpForm.buyer_city || rcpForm.buyer_street
                                      ? {
                                            city: rcpForm.buyer_city || "Harare",
                                            street: rcpForm.buyer_street || "Main St",
                                            province: rcpForm.buyer_city || "Harare",
                                            houseNo: "1",
                                        }
                                      : undefined,
                          }
                        : undefined,
                    lines: [
                        {
                            name: rcpForm.line_name,
                            hs_code: rcpForm.hs_code,
                            quantity: Number(rcpForm.quantity),
                            unit_price: Number(rcpForm.unit_price),
                            tax_code: rcpForm.tax_code,
                        },
                    ],
                }),
            });
            setRcpForm((prev) => ({ ...prev, invoice_no: "", receipt_notes: "" }));
        }, rcpForm.offline ? "Receipt signed and queued offline (valid QR issued)." : "Receipt signed and fiscalised with ZIMRA FDMS.");
    };

    const handleCreateKey = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!active) return;
        setBusy(true);
        setError(null);
        try {
            const res = await apiFetch(
                `/fiscalisation/devices/${active.id}/api-keys`,
                {
                    method: "POST",
                    body: JSON.stringify(keyForm),
                },
            );
            setNewSecret({ api_key: res.api_key, api_secret: res.api_secret });
            setNotice("API Key generated. Copy the API Secret now — it is only shown once.");
            await load(active.id);
        } catch (err: any) {
            setError(err.message);
        } finally {
            setBusy(false);
        }
    };

    if (loading && !data) {
        return (
            <section className="panel">
                <p className="muted">Loading Virtual Fiscal Device console...</p>
            </section>
        );
    }

    return (
        <div className="space-y-4">
            {/* Header & Device Switcher */}
            <section className="panel">
                <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 12 }}>
                    <div>
                        <h2 style={{ display: "flex", alignItems: "center", gap: 8, margin: 0 }}>
                            <QrCode size={22} />
                            Virtual Fiscal Device (ZIMRA FDMS v7.2)
                        </h2>
                        <p className="muted" style={{ marginTop: 4 }}>
                            Standalone & integrated cloud fiscalisation with cryptographic receipt chaining, Z-Reports, and public REST API for external ERPs.
                        </p>
                    </div>
                    {data && data.devices.length > 0 && (
                        <div style={{ display: "flex", gap: 8, alignItems: "center", flexWrap: "wrap", width: "100%", maxWidth: "fit-content" }}>
                            <select
                                value={active?.id ?? ""}
                                onChange={(e) => load(Number(e.target.value))}
                                style={{ padding: "8px 10px", borderRadius: 6, border: "1px solid var(--border)", maxWidth: "100%", flex: "1 1 200px" }}
                            >
                                {data.devices.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        Device #{d.device_id} — {d.serial_no} ({d.environment.toUpperCase()})
                                    </option>
                                ))}
                            </select>
                            {canManage && active && (
                                <>
                                    <button
                                        className="btn ghost"
                                        disabled={busy}
                                        onClick={() =>
                                            runAction(
                                                () => apiFetch(`/fiscalisation/devices/${active.id}/sync`, { method: "POST" }),
                                                "FDMS configuration synced & device pinged."
                                            )
                                        }
                                    >
                                        <RefreshCw size={15} /> Sync FDMS
                                    </button>
                                    <button
                                        className="btn ghost"
                                        disabled={busy}
                                        onClick={() =>
                                            runAction(
                                                () => apiFetch(`/fiscalisation/devices/${active.id}/renew-certificate`, { method: "POST" }),
                                                "Client mTLS certificate renewed via FDMS IssueCertificate."
                                            )
                                        }
                                    >
                                        <ShieldCheck size={15} /> Renew Cert
                                    </button>
                                </>
                            )}
                        </div>
                    )}
                </div>

                {error && (
                    <div className="notice error" style={{ marginTop: 12 }}>
                        <AlertTriangle size={16} style={{ display: "inline", marginRight: 6 }} />
                        {error}
                    </div>
                )}
                {notice && (
                    <div className="notice success" style={{ marginTop: 12 }}>
                        <CheckCircle2 size={16} style={{ display: "inline", marginRight: 6 }} />
                        {notice}
                    </div>
                )}

                {/* Navigation Tabs */}
                <div style={{ display: "flex", gap: 8, marginTop: 14, flexWrap: "wrap", borderBottom: "1px solid var(--border)", paddingBottom: 10 }}>
                    {[
                        { id: "overview", label: "Overview & Fiscal Day" },
                        { id: "receipts", label: `Fiscal Receipts (${data?.receipts.length ?? 0})` },
                        { id: "reports", label: `Z-Reports (${data?.fiscal_days.length ?? 0})` },
                        { id: "mappings", label: "Tax & Currency Mappings" },
                        { id: "api", label: "Device Setup & Developer API" },
                    ].map((t) => (
                        <button
                            key={t.id}
                            className={`btn ${tab === t.id ? "primary" : "ghost"}`}
                            onClick={() => setTab(t.id as any)}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>
            </section>

            {/* TAB 1: OVERVIEW & FISCAL DAY */}
            {tab === "overview" && active && (
                <>
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 200px), 1fr))", gap: 12 }}>
                        <div className="panel">
                            <div className="muted">Device & Environment</div>
                            <div style={{ fontSize: 18, fontWeight: 700, marginTop: 4 }}>#{active.device_id}</div>
                            <div className="muted" style={{ fontSize: 12 }}>{active.serial_no} · {active.environment.toUpperCase()}</div>
                        </div>
                        <div className="panel">
                            <div className="muted">Fiscal Day Status</div>
                            <div style={{ fontSize: 18, fontWeight: 700, marginTop: 4, color: active.fiscal_day_status === "FiscalDayOpened" ? "#16a34a" : "#64748b" }}>
                                {active.fiscal_day_status === "FiscalDayOpened" ? `OPEN (Day #${active.current_fiscal_day_no})` : `CLOSED (Last #${active.current_fiscal_day_no})`}
                            </div>
                            <div className="muted" style={{ fontSize: 12 }}>
                                Global Receipt #: {active.last_receipt_global_no}
                            </div>
                        </div>
                        <div className="panel">
                            <div className="muted">Taxpayer & VAT</div>
                            <div style={{ fontSize: 15, fontWeight: 700, marginTop: 4 }}>{active.taxpayer_name || "—"}</div>
                            <div className="muted" style={{ fontSize: 12 }}>TIN: {active.taxpayer_tin || "—"} · VAT: {active.vat_number || "N/A"}</div>
                        </div>
                        <div className="panel">
                            <div className="muted">Day Controls</div>
                            <div style={{ display: "flex", gap: 8, marginTop: 8 }}>
                                {canManage && active.fiscal_day_status !== "FiscalDayOpened" && (
                                    <button
                                        className="btn primary"
                                        disabled={busy}
                                        onClick={() =>
                                            runAction(
                                                () => apiFetch(`/fiscalisation/devices/${active.id}/open-day`, { method: "POST" }),
                                                "Fiscal day opened."
                                            )
                                        }
                                    >
                                        <Play size={15} /> Open Fiscal Day
                                    </button>
                                )}
                                {canManage && active.fiscal_day_status === "FiscalDayOpened" && (
                                    <button
                                        className="btn"
                                        style={{ background: "#dc2626", color: "#fff" }}
                                        disabled={busy}
                                        onClick={() =>
                                            runAction(
                                                () => apiFetch(`/fiscalisation/devices/${active.id}/close-day`, { method: "POST" }),
                                                "Fiscal day closed and Z-Report signed."
                                            )
                                        }
                                    >
                                        <Square size={15} /> Close Day (Z-Report)
                                    </button>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* Live X-Report Counters */}
                    {active.fiscal_day_status === "FiscalDayOpened" && (
                        <section className="panel">
                            <h3>Live Fiscal Day Counters (X-Report — Day #{active.current_fiscal_day_no})</h3>
                            <div className="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Counter Type</th>
                                            <th>Currency</th>
                                            <th>Tax / Money Type</th>
                                            <th style={{ textAlign: "right" }}>Value</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data?.live_counters.length ? (
                                            data.live_counters.map((c, i) => (
                                                <tr key={i}>
                                                    <td><strong>{c.fiscalCounterType}</strong></td>
                                                    <td>{c.fiscalCounterCurrency}</td>
                                                    <td>
                                                        {c.fiscalCounterType === "BalanceByMoneyType"
                                                            ? c.fiscalCounterMoneyType
                                                            : `Tax ID #${c.fiscalCounterTaxID} (${c.fiscalCounterTaxPercent ?? "Exempt"}%)`}
                                                    </td>
                                                    <td style={{ textAlign: "right" }}>{Number(c.fiscalCounterValue).toFixed(2)}</td>
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td colSpan={4} className="muted">No fiscalised receipts yet today.</td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}

                    {/* Optional Betterlink One Trade Invoices Bridge */}
                    {data && data.unfiscalised_invoices.length > 0 && (
                        <section className="panel">
                            <h3>Unfiscalised Betterlink One Invoices</h3>
                            <p className="muted">Click Fiscalise to submit directly to ZIMRA FDMS using this device.</p>
                            <div className="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Document #</th>
                                            <th>Type</th>
                                            <th>Customer</th>
                                            <th>Date</th>
                                            <th style={{ textAlign: "right" }}>Total</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data.unfiscalised_invoices.map((inv) => (
                                            <tr key={inv.id}>
                                                <td><strong>{inv.number}</strong></td>
                                                <td>{inv.type}</td>
                                                <td>{inv.customer_name}</td>
                                                <td>{inv.date}</td>
                                                <td style={{ textAlign: "right" }}>{inv.currency} {inv.total.toFixed(2)}</td>
                                                <td>
                                                    <button
                                                        className="btn primary"
                                                        disabled={busy || active.fiscal_day_status !== "FiscalDayOpened"}
                                                        onClick={() =>
                                                            runAction(
                                                                () =>
                                                                    apiFetch(
                                                                        `/fiscalisation/devices/${active.id}/fiscalise-trade/${inv.id}`,
                                                                        { method: "POST", body: JSON.stringify({ hs_code: "99000000" }) }
                                                                    ),
                                                                `Invoice ${inv.number} fiscalised.`
                                                            )
                                                        }
                                                    >
                                                        <ShieldCheck size={14} /> Fiscalise
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}
                </>
            )}

            {/* TAB 2: FISCAL RECEIPTS & SUBMIT */}
            {tab === "receipts" && active && (
                <>
                    {canManage && (
                        <section className="panel">
                            <h3>Submit Fiscal Invoice / Credit Note</h3>
                            <form onSubmit={handleSubmitReceipt} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 160px), 1fr))", gap: 10, marginTop: 10 }}>
                                <label>
                                    Type
                                    <select value={rcpForm.receipt_type} onChange={(e) => setRcpForm({ ...rcpForm, receipt_type: e.target.value })}>
                                        <option value="FiscalInvoice">Fiscal Invoice</option>
                                        <option value="CreditNote">Credit Note</option>
                                        <option value="DebitNote">Debit Note</option>
                                    </select>
                                </label>
                                <label>
                                    Invoice # (optional)
                                    <input value={rcpForm.invoice_no} onChange={(e) => setRcpForm({ ...rcpForm, invoice_no: e.target.value })} placeholder="Auto-generated" />
                                </label>
                                <label>
                                    Currency
                                    <select value={rcpForm.currency} onChange={(e) => setRcpForm({ ...rcpForm, currency: e.target.value })}>
                                        {(data?.supported_currencies || ["USD", "ZWG", "ZAR"]).map((c) => (
                                            <option key={c} value={c}>{c}</option>
                                        ))}
                                    </select>
                                </label>
                                <label>
                                    Payment Method
                                    <select value={rcpForm.payment_method} onChange={(e) => setRcpForm({ ...rcpForm, payment_method: e.target.value })}>
                                        <option value="Cash">Cash</option>
                                        <option value="Card">Card</option>
                                        <option value="MobileWallet">Mobile Wallet</option>
                                        <option value="BankTransfer">Bank Transfer</option>
                                        <option value="Credit">Credit</option>
                                    </select>
                                </label>
                                <label>
                                    Buyer Name (optional)
                                    <input value={rcpForm.buyer_name} onChange={(e) => setRcpForm({ ...rcpForm, buyer_name: e.target.value })} placeholder="Walk-in Customer" />
                                </label>
                                <label>
                                    Buyer TIN (optional)
                                    <input value={rcpForm.buyer_tin} onChange={(e) => setRcpForm({ ...rcpForm, buyer_tin: e.target.value })} placeholder="2000..." />
                                </label>
                                <label>
                                    Buyer VAT No (optional)
                                    <input value={rcpForm.buyer_vat} onChange={(e) => setRcpForm({ ...rcpForm, buyer_vat: e.target.value })} placeholder="100..." />
                                </label>
                                <label>
                                    Buyer City / Street
                                    <input value={rcpForm.buyer_city} onChange={(e) => setRcpForm({ ...rcpForm, buyer_city: e.target.value })} placeholder="Harare" />
                                </label>
                                {(rcpForm.receipt_type === "CreditNote" || rcpForm.receipt_type === "DebitNote") && (
                                    <>
                                        <label>
                                            Original Global # *
                                            <input required type="number" value={rcpForm.orig_global_no} onChange={(e) => setRcpForm({ ...rcpForm, orig_global_no: e.target.value })} placeholder="1" />
                                        </label>
                                        <label>
                                            Original Fiscal Day # *
                                            <input required type="number" value={rcpForm.orig_fiscal_day_no} onChange={(e) => setRcpForm({ ...rcpForm, orig_fiscal_day_no: e.target.value })} placeholder="1" />
                                        </label>
                                        <label>
                                            Reason / Notes *
                                            <input required value={rcpForm.receipt_notes} onChange={(e) => setRcpForm({ ...rcpForm, receipt_notes: e.target.value })} placeholder="Returned goods" />
                                        </label>
                                    </>
                                )}
                                <label>
                                    Tax Mode
                                    <select value={rcpForm.tax_inclusive ? "incl" : "excl"} onChange={(e) => setRcpForm({ ...rcpForm, tax_inclusive: e.target.value === "incl" })}>
                                        <option value="incl">Tax Inclusive</option>
                                        <option value="excl">Tax Exclusive</option>
                                    </select>
                                </label>
                                <label>
                                    Item Description *
                                    <input required value={rcpForm.line_name} onChange={(e) => setRcpForm({ ...rcpForm, line_name: e.target.value })} />
                                </label>
                                <label>
                                    HS Code (4 or 8 digits) *
                                    <input required value={rcpForm.hs_code} onChange={(e) => setRcpForm({ ...rcpForm, hs_code: e.target.value })} placeholder="99000000" />
                                </label>
                                <label>
                                    Qty *
                                    <input required type="number" step="0.01" value={rcpForm.quantity} onChange={(e) => setRcpForm({ ...rcpForm, quantity: e.target.value })} />
                                </label>
                                <label>
                                    Unit Price *
                                    <input required type="number" step="0.01" value={rcpForm.unit_price} onChange={(e) => setRcpForm({ ...rcpForm, unit_price: e.target.value })} />
                                </label>
                                <label>
                                    Tax Code
                                    <select value={rcpForm.tax_code} onChange={(e) => setRcpForm({ ...rcpForm, tax_code: e.target.value })}>
                                        {active.tax_mappings.map((m) => (
                                            <option key={m.id} value={m.source_code}>
                                                {m.source_code} ({m.tax_name})
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label style={{ display: "flex", alignItems: "center", gap: 6, marginTop: 18 }}>
                                    <input type="checkbox" checked={rcpForm.offline} onChange={(e) => setRcpForm({ ...rcpForm, offline: e.target.checked })} />
                                    Queue Offline (SubmitFile)
                                </label>
                                <div style={{ display: "flex", alignItems: "flex-end" }}>
                                    <button
                                        className="btn primary"
                                        type="submit"
                                        disabled={busy || active.fiscal_day_status !== "FiscalDayOpened"}
                                        style={{ width: "100%" }}
                                    >
                                        <Plus size={15} /> Fiscalise Receipt
                                    </button>
                                </div>
                            </form>
                        </section>
                    )}

                    <section className="panel">
                        <h3>Fiscalised Receipts & Invoices</h3>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Global #</th>
                                        <th>Day</th>
                                        <th>Type</th>
                                        <th>Invoice #</th>
                                        <th style={{ textAlign: "right" }}>Total</th>
                                        <th>Verification Code</th>
                                        <th>Status</th>
                                        <th>Documents</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data?.receipts.length ? (
                                        data.receipts.map((r) => (
                                            <tr key={r.id}>
                                                <td><strong>#{r.receipt_global_no}</strong></td>
                                                <td>Day {r.fiscal_day_no}</td>
                                                <td>{r.receipt_type}</td>
                                                <td>{r.invoice_no}</td>
                                                <td style={{ textAlign: "right" }}>{r.currency} {Number(r.receipt_total).toFixed(2)}</td>
                                                <td style={{ fontFamily: "monospace", fontWeight: 600 }}>{r.verification_code || "—"}</td>
                                                <td>
                                                    <span style={{
                                                        padding: "2px 8px",
                                                        borderRadius: 10,
                                                        fontSize: 12,
                                                        background: r.status === "fiscalised" ? "#dcfce7" : "#fee2e2",
                                                        color: r.status === "fiscalised" ? "#166534" : "#991b1b",
                                                    }}>
                                                        {r.status}
                                                    </span>
                                                </td>
                                                <td style={{ display: "flex", gap: 6 }}>
                                                    <a className="btn ghost" href={`/fiscalisation/receipts/${r.id}/pdf?format=InvoiceA4`} target="_blank" rel="noreferrer">
                                                        <FileText size={14} /> A4 PDF
                                                    </a>
                                                    <a className="btn ghost" href={`/fiscalisation/receipts/${r.id}/pdf?format=Receipt48`} target="_blank" rel="noreferrer">
                                                        <Receipt size={14} /> 48mm
                                                    </a>
                                                </td>
                                            </tr>
                                        ))
                                    ) : (
                                        <tr>
                                            <td colSpan={8} className="muted">No fiscal receipts recorded yet.</td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </>
            )}

            {/* TAB 3: Z-REPORTS & OFFLINE FILE */}
            {tab === "reports" && active && (
                <section className="panel">
                    <h3>Fiscal Days & Z-Reports</h3>
                    <div className="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Fiscal Day #</th>
                                    <th>Status</th>
                                    <th>Opened At</th>
                                    <th>Closed At</th>
                                    <th>Receipts</th>
                                    <th>Exports</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data?.fiscal_days.length ? (
                                    data.fiscal_days.map((d) => (
                                        <tr key={d.id}>
                                            <td><strong>Day #{d.fiscal_day_no}</strong></td>
                                            <td>{d.status}</td>
                                            <td>{new Date(d.opened_at).toLocaleString()}</td>
                                            <td>{d.closed_at ? new Date(d.closed_at).toLocaleString() : "Open"}</td>
                                            <td>{d.receipt_count}</td>
                                            <td style={{ display: "flex", gap: 6 }}>
                                                <a className="btn ghost" href={`/fiscalisation/days/${d.id}/z-report`} target="_blank" rel="noreferrer">
                                                    <Download size={14} /> {d.status === "FiscalDayClosed" ? "Z-Report PDF" : "X-Report PDF"}
                                                </a>
                                                <a className="btn ghost" href={`/fiscalisation/days/${d.id}/offline-file`} target="_blank" rel="noreferrer">
                                                    <Globe size={14} /> Offline JSON
                                                </a>
                                                {canManage && (
                                                    <button
                                                        className="btn ghost"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            runAction(
                                                                () => apiFetch(`/fiscalisation/days/${d.id}/submit-offline`, { method: "POST" }),
                                                                `Offline batch submitted to ZIMRA FDMS for Day #${d.fiscal_day_no}.`
                                                            )
                                                        }
                                                    >
                                                        <ShieldCheck size={14} /> SubmitFile
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan={6} className="muted">No fiscal days opened yet.</td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {/* TAB 4: TAX & CURRENCY MAPPINGS */}
            {tab === "mappings" && active && (
                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 290px), 1fr))", gap: 16 }}>
                    <section className="panel">
                        <h3>Tax Code Mappings</h3>
                        <p className="muted">Map external accounting tax codes (e.g. Xero OUTPUT2, Sage T1) to ZIMRA tax IDs.</p>
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    runAction(
                                        () =>
                                            apiFetch(`/fiscalisation/devices/${active.id}/tax-mappings`, {
                                                method: "POST",
                                                body: JSON.stringify({
                                                    ...taxForm,
                                                    tax_id: Number(taxForm.tax_id),
                                                    tax_percent: taxForm.is_exempt ? null : Number(taxForm.tax_percent),
                                                }),
                                            }),
                                        "Tax mapping saved."
                                    );
                                }}
                                style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 140px), 1fr))", gap: 8, marginBottom: 12 }}
                            >
                                <input required placeholder="Source Code (e.g. OUTPUT2)" value={taxForm.source_code} onChange={(e) => setTaxForm({ ...taxForm, source_code: e.target.value })} />
                                <input required type="number" placeholder="ZIMRA Tax ID" value={taxForm.tax_id} onChange={(e) => setTaxForm({ ...taxForm, tax_id: e.target.value })} />
                                <input required placeholder="ZIMRA Code (A/B/C)" value={taxForm.tax_code} onChange={(e) => setTaxForm({ ...taxForm, tax_code: e.target.value })} />
                                <input required placeholder="Tax Name" value={taxForm.tax_name} onChange={(e) => setTaxForm({ ...taxForm, tax_name: e.target.value })} />
                                <input type="number" step="0.01" disabled={taxForm.is_exempt} placeholder="Rate %" value={taxForm.tax_percent} onChange={(e) => setTaxForm({ ...taxForm, tax_percent: e.target.value })} />
                                <label style={{ display: "flex", alignItems: "center", gap: 6 }}>
                                    <input type="checkbox" checked={taxForm.is_exempt} onChange={(e) => setTaxForm({ ...taxForm, is_exempt: e.target.checked })} />
                                    Exempt
                                </label>
                                <button className="btn primary" type="submit" disabled={busy} style={{ gridColumn: "1 / -1" }}>
                                    Save Tax Mapping
                                </button>
                            </form>
                        )}
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Source</th>
                                        <th>ZIMRA</th>
                                        <th>Rate</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {active.tax_mappings.map((m) => (
                                        <tr key={m.id}>
                                            <td><strong>{m.source_code}</strong></td>
                                            <td>ID {m.tax_id} ({m.tax_code}) — {m.tax_name}</td>
                                            <td>{m.is_exempt ? "Exempt" : `${m.tax_percent}%`}</td>
                                            <td>
                                                {canManage && (
                                                    <button
                                                        className="btn ghost"
                                                        onClick={() =>
                                                            runAction(
                                                                () => apiFetch(`/fiscalisation/tax-mappings/${m.id}`, { method: "DELETE" }),
                                                                "Tax mapping removed."
                                                            )
                                                        }
                                                    >
                                                        <Trash2 size={14} />
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Currency Mappings</h3>
                        <p className="muted">Map source currencies to ZIMRA ISO-4217 codes (USD, ZWG, ZAR, GBP, EUR, BWP).</p>
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    runAction(
                                        () =>
                                            apiFetch(`/fiscalisation/devices/${active.id}/currency-mappings`, {
                                                method: "POST",
                                                body: JSON.stringify(curForm),
                                            }),
                                        "Currency mapping saved."
                                    );
                                }}
                                style={{ display: "flex", gap: 8, marginBottom: 12, flexWrap: "wrap" }}
                            >
                                <input required style={{ flex: "1 1 120px" }} placeholder="Source (e.g. ZWL)" value={curForm.source_currency} onChange={(e) => setCurForm({ ...curForm, source_currency: e.target.value })} />
                                <input required style={{ flex: "1 1 120px" }} placeholder="ZIMRA (e.g. ZWG)" value={curForm.zimra_currency} onChange={(e) => setCurForm({ ...curForm, zimra_currency: e.target.value })} />
                                <button className="btn primary" type="submit" disabled={busy}>Save</button>
                            </form>
                        )}
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Source Currency</th>
                                        <th>ZIMRA Currency</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {active.currency_mappings.map((c) => (
                                        <tr key={c.id}>
                                            <td><strong>{c.source_currency}</strong></td>
                                            <td>{c.zimra_currency}</td>
                                            <td>
                                                {canManage && (
                                                    <button
                                                        className="btn ghost"
                                                        onClick={() =>
                                                            runAction(
                                                                () => apiFetch(`/fiscalisation/currency-mappings/${c.id}`, { method: "DELETE" }),
                                                                "Currency mapping removed."
                                                            )
                                                        }
                                                    >
                                                        <Trash2 size={14} />
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {/* TAB 5: DEVICE SETUP & DEVELOPER API */}
            {tab === "api" && (
                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 290px), 1fr))", gap: 16 }}>
                    {canManage && (
                        <section className="panel">
                            <h3>Register Virtual Fiscal Device</h3>
                            <p className="muted">
                                Generates an ECC/RSA keypair & ZIMRA CSR, stores keys encrypted, and registers with ZIMRA FDMS (or Simulator for instant testing).
                            </p>
                            <form onSubmit={handleRegisterDevice} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 155px), 1fr))", gap: 10, marginTop: 10 }}>
                                <label>
                                    Environment
                                    <select value={devForm.environment} onChange={(e) => setDevForm({ ...devForm, environment: e.target.value })}>
                                        <option value="simulator">Built-in Simulator (Instant Sandbox)</option>
                                        <option value="test">ZIMRA FDMS Test (fdmsapitest.zimra.co.zw)</option>
                                        <option value="production">ZIMRA FDMS Production (fdmsapi.zimra.co.zw)</option>
                                    </select>
                                </label>
                                <label>
                                    ZIMRA Device ID *
                                    <input required type="number" value={devForm.device_id} onChange={(e) => setDevForm({ ...devForm, device_id: e.target.value })} />
                                </label>
                                <label>
                                    Device Serial No *
                                    <input required value={devForm.serial_no} onChange={(e) => setDevForm({ ...devForm, serial_no: e.target.value })} />
                                </label>
                                <label>
                                    Activation Key (8 chars)
                                    <input value={devForm.activation_key} onChange={(e) => setDevForm({ ...devForm, activation_key: e.target.value })} />
                                </label>
                                <label>
                                    Taxpayer Name
                                    <input value={devForm.taxpayer_name} onChange={(e) => setDevForm({ ...devForm, taxpayer_name: e.target.value })} placeholder="Company (Pvt) Ltd" />
                                </label>
                                <label>
                                    Taxpayer TIN
                                    <input value={devForm.taxpayer_tin} onChange={(e) => setDevForm({ ...devForm, taxpayer_tin: e.target.value })} />
                                </label>
                                <label>
                                    VAT Number
                                    <input value={devForm.vat_number} onChange={(e) => setDevForm({ ...devForm, vat_number: e.target.value })} />
                                </label>
                                <label>
                                    Branch Name
                                    <input value={devForm.branch_name} onChange={(e) => setDevForm({ ...devForm, branch_name: e.target.value })} />
                                </label>
                                <button className="btn primary" type="submit" disabled={busy} style={{ gridColumn: "1 / -1" }}>
                                    <ShieldCheck size={15} /> Register & Issue Certificate
                                </button>
                            </form>
                        </section>
                    )}

                    {active && (
                        <section className="panel">
                            <h3 style={{ display: "flex", alignItems: "center", gap: 6 }}>
                                <Key size={18} /> Public Developer API Keys (Fiscal Harmony Parity)
                            </h3>
                            <p className="muted">
                                Connect Xero, QuickBooks, Sage, Odoo, Excel, or custom ERPs directly to <code>{data?.api_base_url}</code> using <code>X-Api-Key</code> & <code>X-Signature</code> (HMAC-SHA256).
                            </p>

                            {newSecret && (
                                <div className="notice success" style={{ marginBottom: 12 }}>
                                    <strong>Save your new API credentials now:</strong>
                                    <div style={{ fontFamily: "monospace", fontSize: 12, marginTop: 6, wordBreak: "break-all" }}>
                                        X-Api-Key: {newSecret.api_key}<br />
                                        API Secret: {newSecret.api_secret}
                                    </div>
                                    <button
                                        className="btn ghost"
                                        style={{ marginTop: 6 }}
                                        onClick={() => navigator.clipboard?.writeText(`X-Api-Key: ${newSecret.api_key}\nX-Api-Secret: ${newSecret.api_secret}`)}
                                    >
                                        <Copy size={13} /> Copy Credentials
                                    </button>
                                </div>
                            )}

                            {canManage && (
                                <form onSubmit={handleCreateKey} style={{ display: "flex", gap: 8, marginBottom: 12, flexWrap: "wrap" }}>
                                    <input required style={{ flex: "1 1 140px" }} placeholder="Key Name" value={keyForm.name} onChange={(e) => setKeyForm({ ...keyForm, name: e.target.value })} />
                                    <input required style={{ flex: "1 1 120px" }} placeholder="App (Xero, Sage, Custom)" value={keyForm.app_name} onChange={(e) => setKeyForm({ ...keyForm, app_name: e.target.value })} />
                                    <button className="btn primary" type="submit" disabled={busy}>Generate Key</button>
                                </form>
                            )}

                            <div className="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>App</th>
                                            <th>API Key</th>
                                            <th>Last Used</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {active.api_keys.map((k) => (
                                            <tr key={k.id}>
                                                <td><strong>{k.name}</strong></td>
                                                <td>{k.app_name}</td>
                                                <td style={{ fontFamily: "monospace", fontSize: 12 }}>{k.api_key}</td>
                                                <td>{k.last_used_at ? new Date(k.last_used_at).toLocaleString() : "Never"}</td>
                                                <td>
                                                    {canManage && (
                                                        <button
                                                            className="btn ghost"
                                                            onClick={() =>
                                                                runAction(
                                                                    () => apiFetch(`/fiscalisation/api-keys/${k.id}`, { method: "DELETE" }),
                                                                    "API key revoked."
                                                                )
                                                            }
                                                        >
                                                            <Trash2 size={14} />
                                                        </button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <div style={{ marginTop: 14, padding: 10, background: "var(--surface-2, #f8fafc)", borderRadius: 6, fontSize: 12 }}>
                                <strong>Quick API Endpoints:</strong>
                                <pre style={{ overflowX: "auto", margin: "6px 0 0 0", fontSize: 11 }}>
{`POST ${data?.api_base_url}/invoices
POST ${data?.api_base_url}/credit-notes
GET  ${data?.api_base_url}/transactions/{id}/status
GET  ${data?.api_base_url}/transactions/{id}/pdf
GET  ${data?.api_base_url}/reports/z-report
GET  ${data?.api_base_url}/reports/z-report/download/{fiscalDay}
Headers: X-Api-Key: <api_key>  |  X-Signature: <hmac_sha256_of_body>`}
                                </pre>
                            </div>
                        </section>
                    )}
                </div>
            )}
        </div>
    );
}
