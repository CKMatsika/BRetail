import React, { useState } from "react";
import { Building2, KeyRound, Receipt, Wrench, Landmark, Plus, CheckCircle2, QrCode } from "lucide-react";

export type RealEstateData = {
    portal_slug: string;
    tenant_app_url: string;
    summary: {
        properties_count: number;
        units_count: number;
        occupancy_pct: number;
        monthly_rent_roll_usd: number;
        rent_arrears_usd: number;
        trust_deposits_usd: number;
        open_tickets: number;
        stand_sales_value_usd: number;
    };
    properties: Array<any>;
    units: Array<any>;
    leases: Array<any>;
    invoices: Array<any>;
    disbursements: Array<any>;
    tickets: Array<any>;
    stand_sales: Array<any>;
    permissions: { can_manage: boolean };
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function RealEstateHub({ initialData }: { initialData?: RealEstateData }) {
    const [data, setData] = useState<RealEstateData | null>(initialData ?? null);
    const [tab, setTab] = useState<"properties" | "leases_roll" | "eacz_trust" | "maintenance" | "stands">("properties");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    const [propForm, setPropForm] = useState({ name: "", property_type: "commercial", address: "", landlord_name: "", commission_percent: "10", market_valuation_usd: "250000" });
    const [unitForm, setUnitForm] = useState({ property_id: "", unit_code: "", unit_type: "shop_office", area_sqm: "85", monthly_rent_usd: "850", monthly_levy_usd: "120", zesa_meter: "" });
    const [leaseForm, setLeaseForm] = useState({ unit_id: "", tenant_name: "", tenant_phone: "", tenant_email: "", portal_pin: "1234", monthly_rent_usd: "", monthly_levy_usd: "", deposit_held_usd: "850", escalation_percent: "5" });
    const [billingMonth, setBillingMonth] = useState(new Date().toISOString().slice(0, 7));
    const [disbPropId, setDisbPropId] = useState("");
    const [ticketForm, setTicketForm] = useState({ property_id: "", category: "plumbing", description: "", charge_to: "landlord", cost_usd: "150", status: "resolved" });
    const [standForm, setStandForm] = useState({ property_id: "", stand_or_unit_ref: "", area_sqm: "450", buyer_name: "", buyer_phone: "", sale_price_usd: "35000", deposit_paid_usd: "7000", tenure_months: "24", title_stage: "agreement_of_sale" });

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

    if (!data) return <section className="panel">Loading Real Estate &amp; Property Management Hub…</section>;

    const qrUrl = `https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=${encodeURIComponent(data.tenant_app_url)}`;
    const defaultPropId = data.properties[0]?.id ? String(data.properties[0].id) : "";
    const vacantUnits = data.units.filter((u) => u.occupancy_status === "vacant");

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            {/* Header Banner with Scannable QR Code for Tenant Mobile PWA */}
            <section className="panel" style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: "1rem", borderLeft: "4px solid #0d5c46" }}>
                <div style={{ flex: 1, minWidth: 240 }}>
                    <strong style={{ display: "flex", alignItems: "center", gap: 8, fontSize: 16 }}>
                        <Building2 size={20} /> Real Estate, EACZ Landlord Trust, Developments &amp; Tenant Mobile App
                    </strong>
                    <div className="muted" style={{ fontSize: "0.85rem", marginTop: 4 }}>
                        Have tenants scan this QR code on onboarding to install the <strong>Tenant Mobile App (PWA)</strong> for live rent invoices, statements, payment receipts &amp; fault logging:
                    </div>
                    <div style={{ marginTop: 8, display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
                        <code>{data.tenant_app_url}</code>
                        <button className="secondary" style={{ fontSize: 12, padding: "5px 9px" }} onClick={() => { navigator.clipboard?.writeText(data.tenant_app_url); setNotice("Tenant App link copied!"); }}>Copy Link</button>
                        <a className="primary" href={data.tenant_app_url} target="_blank" rel="noreferrer" style={{ textDecoration: "none", fontSize: 12, padding: "5px 10px", borderRadius: 6 }}>Open Tenant App</a>
                    </div>
                </div>
                <div style={{ textAlign: "center", padding: 8, background: "#fff", border: "1px solid #d9e4df", borderRadius: 10 }}>
                    <img src={qrUrl} alt="Tenant App QR Code" width={96} height={96} style={{ display: "block" }} />
                    <div style={{ fontSize: 10.5, fontWeight: 700, color: "#0d5c46", marginTop: 4, display: "flex", alignItems: "center", justifyContent: "center", gap: 3 }}>
                        <QrCode size={12} /> Scan for Tenant App
                    </div>
                </div>
            </section>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            <div className="stat-grid">
                <section className="stat-card"><div><span>Portfolio Occupancy</span><Building2 size={18} /></div><strong>{data.summary.occupancy_pct}%</strong><small>{data.summary.properties_count} properties · {data.summary.units_count} units</small></section>
                <section className="stat-card"><div><span>Monthly Rent Roll</span><Receipt size={18} /></div><strong>${data.summary.monthly_rent_roll_usd.toLocaleString()}</strong><small>Arrears: ${data.summary.rent_arrears_usd.toLocaleString()}</small></section>
                <section className="stat-card"><div><span>EACZ Trust Deposits</span><Landmark size={18} /></div><strong>${data.summary.trust_deposits_usd.toLocaleString()}</strong><small>Segregated client funds</small></section>
                <section className="stat-card"><div><span>Stand / Unit Sales</span><KeyRound size={18} /></div><strong>${data.summary.stand_sales_value_usd.toLocaleString()}</strong><small>{data.summary.open_tickets} open maintenance tickets</small></section>
            </div>

            <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap" }}>
                {([
                    ["properties", "1. Properties & Units"],
                    ["leases_roll", "2. Leases, Tenant App & Rent Roll"],
                    ["eacz_trust", "3. EACZ Landlord Trust & Disbursements"],
                    ["maintenance", "4. Maintenance Tickets"],
                    ["stands", "5. Development Stand / Unit Sales"],
                ] as const).map(([k, l]) => (
                    <button key={k} className={tab === k ? "primary" : "secondary"} onClick={() => setTab(k)}>{l}</button>
                ))}
            </div>

            {tab === "properties" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    <section className="panel">
                        <h2>Register Property / Estate / Development</h2>
                        {data.permissions.can_manage && (
                            <form onSubmit={(e) => { e.preventDefault(); post("/real-estate/properties", { ...propForm, commission_percent: Number(propForm.commission_percent || 10), market_valuation_usd: Number(propForm.market_valuation_usd || 0) }, "Property added."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.7rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                                <label className="field">Property Name<input required value={propForm.name} onChange={(e) => setPropForm({ ...propForm, name: e.target.value })} placeholder="e.g. Borrowdale Office Park" /></label>
                                <label className="field">Type<select value={propForm.property_type} onChange={(e) => setPropForm({ ...propForm, property_type: e.target.value })}><option value="commercial">Commercial / Mall</option><option value="residential">Residential / Clusters</option><option value="industrial">Industrial / Warehouse</option><option value="development">Stand / Cluster Development</option></select></label>
                                <label className="field">Landlord / Owner<input value={propForm.landlord_name} onChange={(e) => setPropForm({ ...propForm, landlord_name: e.target.value })} placeholder="Landlord Name" /></label>
                                <label className="field">Agency Comm %<input type="number" step="0.5" value={propForm.commission_percent} onChange={(e) => setPropForm({ ...propForm, commission_percent: e.target.value })} /></label>
                                <label className="field">Valuation (USD)<input type="number" value={propForm.market_valuation_usd} onChange={(e) => setPropForm({ ...propForm, market_valuation_usd: e.target.value })} /></label>
                                <button className="primary" type="submit" disabled={busy}><Plus size={14} /> Add Property</button>
                            </form>
                        )}
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code &amp; Property</th><th>Type</th><th>Landlord</th><th>Comm %</th><th>Valuation</th><th>Units</th></tr></thead>
                                <tbody>
                                    {data.properties.map((p) => (
                                        <tr key={p.id}><td><strong>{p.property_code}</strong> · {p.name}</td><td>{p.property_type.toUpperCase()}</td><td>{p.landlord_name || "Own Portfolio"}</td><td>{p.commission_percent}%</td><td>${Number(p.market_valuation_usd).toLocaleString()}</td><td><strong>{p.units?.length ?? 0}</strong></td></tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    {data.properties.length > 0 && (
                        <section className="panel">
                            <h2>Add Lettable Units / Suites / Shops</h2>
                            {data.permissions.can_manage && (
                                <form onSubmit={(e) => { e.preventDefault(); post("/real-estate/units", { ...unitForm, property_id: Number(unitForm.property_id || defaultPropId), area_sqm: Number(unitForm.area_sqm || 0), monthly_rent_usd: Number(unitForm.monthly_rent_usd || 0), monthly_levy_usd: Number(unitForm.monthly_levy_usd || 0) }, "Unit added."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(140px, 1fr))", gap: "0.7rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                                    <label className="field">Property<select value={unitForm.property_id || defaultPropId} onChange={(e) => setUnitForm({ ...unitForm, property_id: e.target.value })}>{data.properties.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
                                    <label className="field">Unit Code<input required value={unitForm.unit_code} onChange={(e) => setUnitForm({ ...unitForm, unit_code: e.target.value })} placeholder="e.g. Suite 104" /></label>
                                    <label className="field">Monthly Rent ($)<input required type="number" value={unitForm.monthly_rent_usd} onChange={(e) => setUnitForm({ ...unitForm, monthly_rent_usd: e.target.value })} /></label>
                                    <label className="field">Monthly Levy ($)<input type="number" value={unitForm.monthly_levy_usd} onChange={(e) => setUnitForm({ ...unitForm, monthly_levy_usd: e.target.value })} /></label>
                                    <label className="field">ZESA Meter<input value={unitForm.zesa_meter} onChange={(e) => setUnitForm({ ...unitForm, zesa_meter: e.target.value })} /></label>
                                    <button className="primary" type="submit" disabled={busy}><Plus size={14} /> Add Unit</button>
                                </form>
                            )}
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Unit</th><th>Rent + Levy</th><th>ZESA Meter</th><th>Status</th></tr></thead>
                                    <tbody>
                                        {data.units.map((u) => (
                                            <tr key={u.id}><td><strong>{u.unit_code}</strong></td><td>${u.monthly_rent_usd} + ${u.monthly_levy_usd}</td><td>{u.zesa_meter || "—"}</td><td><span className="soft-badge">{u.occupancy_status.toUpperCase()}</span></td></tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}
                </div>
            )}

            {tab === "leases_roll" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    <section className="panel">
                        <h2>Onboard Tenant Lease (Auto-Activates Tenant Mobile App)</h2>
                        {data.permissions.can_manage && vacantUnits.length > 0 && (
                            <form onSubmit={(e) => { e.preventDefault(); post("/real-estate/leases", { ...leaseForm, unit_id: Number(leaseForm.unit_id || vacantUnits[0]?.id), monthly_rent_usd: leaseForm.monthly_rent_usd ? Number(leaseForm.monthly_rent_usd) : undefined, monthly_levy_usd: leaseForm.monthly_levy_usd ? Number(leaseForm.monthly_levy_usd) : undefined, deposit_held_usd: Number(leaseForm.deposit_held_usd || 0) }, "Tenant lease created! Tenant can now scan QR code and sign in with Phone + PIN."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(145px, 1fr))", gap: "0.7rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                                <label className="field">Vacant Unit<select value={leaseForm.unit_id || String(vacantUnits[0]?.id ?? "")} onChange={(e) => setLeaseForm({ ...leaseForm, unit_id: e.target.value })}>{vacantUnits.map((u) => <option key={u.id} value={u.id}>{u.unit_code} (${u.monthly_rent_usd}/mo)</option>)}</select></label>
                                <label className="field">Tenant Name<input required value={leaseForm.tenant_name} onChange={(e) => setLeaseForm({ ...leaseForm, tenant_name: e.target.value })} /></label>
                                <label className="field">Tenant Phone<input required value={leaseForm.tenant_phone} onChange={(e) => setLeaseForm({ ...leaseForm, tenant_phone: e.target.value })} placeholder="+26377..." /></label>
                                <label className="field">Tenant App PIN<input required maxLength={6} value={leaseForm.portal_pin} onChange={(e) => setLeaseForm({ ...leaseForm, portal_pin: e.target.value })} /></label>
                                <label className="field">Deposit ($)<input type="number" value={leaseForm.deposit_held_usd} onChange={(e) => setLeaseForm({ ...leaseForm, deposit_held_usd: e.target.value })} /></label>
                                <button className="primary" type="submit" disabled={busy}><Plus size={14} /> Create Lease</button>
                            </form>
                        )}
                        <div style={{ display: "flex", gap: 8, alignItems: "center", flexWrap: "wrap", marginBottom: "0.75rem", padding: "0.65rem", background: "#f8faf9", borderRadius: 8 }}>
                            <strong>Run Monthly Rent Roll &amp; Post to GL:</strong>
                            <input type="month" value={billingMonth} onChange={(e) => setBillingMonth(e.target.value)} style={{ padding: "5px 8px", borderRadius: 6, border: "1px solid #cbd5e1" }} />
                            <button className="primary" onClick={() => post("/real-estate/rent-roll", { billing_month: billingMonth }, `Monthly Rent Roll generated for ${billingMonth}!`)} disabled={busy}>Generate Rent Invoices</button>
                        </div>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Invoice # &amp; Month</th><th>Total</th><th>Paid</th><th>Status</th><th>Action</th></tr></thead>
                                <tbody>
                                    {data.invoices.map((i) => {
                                        const due = Math.max(0, Number(i.total_usd) - Number(i.paid_usd));
                                        return (
                                            <tr key={i.id}>
                                                <td><strong>{i.invoice_number}</strong> · {i.billing_month}</td>
                                                <td>${Number(i.total_usd).toFixed(2)}</td>
                                                <td>${Number(i.paid_usd).toFixed(2)}</td>
                                                <td><span className="soft-badge">{i.status.toUpperCase()}</span></td>
                                                <td>{due > 0 && data.permissions.can_manage && <button className="secondary" style={{ fontSize: 11.5, padding: "4px 8px" }} onClick={() => post(`/real-estate/invoices/${i.id}/pay`, { amount_usd: due, payment_ref: `EFT-${i.invoice_number}` }, "Rent payment receipted & posted to GL!")}><CheckCircle2 size={12} /> Mark Paid (${due.toFixed(2)})</button>}</td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "eacz_trust" && (
                <section className="panel">
                    <h2>EACZ Segregated Landlord Trust &amp; Monthly Disbursement Statements</h2>
                    {data.permissions.can_manage && data.properties.length > 0 && (
                        <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "end", margin: "0.75rem 0 1rem" }}>
                            <label className="field">Property<select value={disbPropId || defaultPropId} onChange={(e) => setDisbPropId(e.target.value)}>{data.properties.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.commission_percent}% comm)</option>)}</select></label>
                            <label className="field">Month<input type="month" value={billingMonth} onChange={(e) => setBillingMonth(e.target.value)} /></label>
                            <button className="primary" onClick={() => post("/real-estate/disbursements", { property_id: Number(disbPropId || defaultPropId), period_month: billingMonth }, "EACZ Landlord Statement generated & Agency Commission posted to GL!")} disabled={busy}>Generate Landlord Statement</button>
                        </div>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Statement #</th><th>Month</th><th>Gross Collected</th><th>Agency Comm + VAT</th><th>Maintenance</th><th>Net Landlord Payout</th></tr></thead>
                            <tbody>
                                {data.disbursements.map((d) => (
                                    <tr key={d.id}><td><strong>{d.statement_number}</strong></td><td>{d.period_month}</td><td>${Number(d.gross_rent_collected_usd).toFixed(2)}</td><td>${(Number(d.agency_commission_usd) + Number(d.commission_vat_usd)).toFixed(2)}</td><td>${Number(d.maintenance_deductions_usd).toFixed(2)}</td><td><strong style={{ color: "#065f46" }}>${Number(d.net_landlord_payout_usd).toFixed(2)}</strong></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "maintenance" && (
                <section className="panel">
                    <h2>Maintenance Tickets (Including Tenant Mobile App Submissions)</h2>
                    {data.permissions.can_manage && data.properties.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/real-estate/tickets", { ...ticketForm, property_id: Number(ticketForm.property_id || defaultPropId), cost_usd: Number(ticketForm.cost_usd || 0) }, "Maintenance ticket recorded."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.7rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Property<select value={ticketForm.property_id || defaultPropId} onChange={(e) => setTicketForm({ ...ticketForm, property_id: e.target.value })}>{data.properties.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
                            <label className="field">Category<select value={ticketForm.category} onChange={(e) => setTicketForm({ ...ticketForm, category: e.target.value })}><option value="plumbing">Plumbing</option><option value="electrical">Electrical</option><option value="structural">Structural</option><option value="security">Security</option></select></label>
                            <label className="field">Description<input required value={ticketForm.description} onChange={(e) => setTicketForm({ ...ticketForm, description: e.target.value })} /></label>
                            <label className="field">Charge To<select value={ticketForm.charge_to} onChange={(e) => setTicketForm({ ...ticketForm, charge_to: e.target.value })}><option value="landlord">Landlord Statement</option><option value="tenant">Tenant Deposit</option><option value="agency">Agency</option></select></label>
                            <label className="field">Cost ($)<input type="number" value={ticketForm.cost_usd} onChange={(e) => setTicketForm({ ...ticketForm, cost_usd: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}><Wrench size={14} /> Log Ticket</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Ticket #</th><th>Reported By</th><th>Category &amp; Detail</th><th>Charge To</th><th>Cost</th><th>Status</th></tr></thead>
                            <tbody>
                                {data.tickets.map((t) => (
                                    <tr key={t.id}><td><strong>{t.ticket_number}</strong></td><td>{t.reported_by}</td><td>{t.category.toUpperCase()}: {t.description}</td><td>{t.charge_to.toUpperCase()}</td><td>${Number(t.cost_usd).toFixed(2)}</td><td><span className="soft-badge">{t.status.toUpperCase()}</span></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "stands" && (
                <section className="panel">
                    <h2>Property Development — Stand &amp; Cluster Unit Instalment Sales</h2>
                    {data.permissions.can_manage && data.properties.length > 0 && (
                        <form onSubmit={(e) => { e.preventDefault(); post("/real-estate/stand-sales", { ...standForm, property_id: Number(standForm.property_id || defaultPropId), area_sqm: Number(standForm.area_sqm || 0), sale_price_usd: Number(standForm.sale_price_usd || 0), deposit_paid_usd: Number(standForm.deposit_paid_usd || 0), tenure_months: Number(standForm.tenure_months || 24) }, "Stand/Unit sale registered."); }} style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(145px, 1fr))", gap: "0.7rem", margin: "0.75rem 0 1rem", alignItems: "end" }}>
                            <label className="field">Development<select value={standForm.property_id || defaultPropId} onChange={(e) => setStandForm({ ...standForm, property_id: e.target.value })}>{data.properties.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
                            <label className="field">Stand / Unit #<input required value={standForm.stand_or_unit_ref} onChange={(e) => setStandForm({ ...standForm, stand_or_unit_ref: e.target.value })} placeholder="e.g. Stand 412" /></label>
                            <label className="field">Buyer Name<input required value={standForm.buyer_name} onChange={(e) => setStandForm({ ...standForm, buyer_name: e.target.value })} /></label>
                            <label className="field">Sale Price ($)<input required type="number" value={standForm.sale_price_usd} onChange={(e) => setStandForm({ ...standForm, sale_price_usd: e.target.value })} /></label>
                            <label className="field">Deposit Paid ($)<input type="number" value={standForm.deposit_paid_usd} onChange={(e) => setStandForm({ ...standForm, deposit_paid_usd: e.target.value })} /></label>
                            <label className="field">Title Stage<select value={standForm.title_stage} onChange={(e) => setStandForm({ ...standForm, title_stage: e.target.value })}><option value="agreement_of_sale">Agreement of Sale</option><option value="servicing">Servicing</option><option value="cession_ready">Cession Ready</option><option value="title_deed_issued">Title Deed Issued</option></select></label>
                            <button className="primary" type="submit" disabled={busy}><Plus size={14} /> Record Sale</button>
                        </form>
                    )}
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Sale # &amp; Stand</th><th>Buyer</th><th>Sale Price</th><th>Deposit Paid</th><th>Balance</th><th>Title Stage</th></tr></thead>
                            <tbody>
                                {data.stand_sales.map((s) => (
                                    <tr key={s.id}><td><strong>{s.sale_number}</strong> · {s.stand_or_unit_ref}</td><td>{s.buyer_name}</td><td>${Number(s.sale_price_usd).toLocaleString()}</td><td>${Number(s.deposit_paid_usd).toLocaleString()}</td><td><strong>${(Number(s.sale_price_usd) - Number(s.deposit_paid_usd) - Number(s.instalments_paid_usd)).toLocaleString()}</strong></td><td><span className="soft-badge">{s.title_stage.replace("_", " ").toUpperCase()}</span></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </div>
    );
}
