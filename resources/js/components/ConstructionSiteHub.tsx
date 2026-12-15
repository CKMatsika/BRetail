import React, { useState } from "react";
import { AlertTriangle, ArrowRightLeft, Boxes, CheckCircle2, RefreshCw, Warehouse as WarehouseIcon } from "lucide-react";

export type ConstructionSiteData = {
    currency: string;
    projects: Array<{ id: number; code: string; name: string; status: string }>;
    active_project_id: number | null;
    warehouses: Array<{ id: number; name: string; warehouse_type: string; project_id: number | null }>;
    variants: Array<{ id: number; label: string; cost_price: number }>;
    units: Array<{ id: number; code: string; name: string }>;
    boq_items: Array<{ id: number; item_code: string | null; description: string; unit_of_measure: string; budget_qty: string | number }>;
    issues: Array<{ id: number; issue_date: string; movement_type: string; item_description: string; unit_of_measure: string; quantity: string | number; total_cost: string | number; received_by_name: string | null; reference: string | null }>;
    reconciliation: Array<{
        boq_item_id: number;
        item_code: string | null;
        boq_type: string;
        description: string;
        unit_name: string;
        unit_of_measure: string;
        budget_qty: number;
        budget_amount: number;
        transferred_to_site: number;
        net_allocated_to_unit: number;
        variance_qty: number;
        usage_percent: number;
        actual_cost: number;
        flag: "on_budget" | "watch" | "overrun";
    }>;
    overrun_count: number;
    total_material_cost: number;
};

function csrf(): string {
    return (
        document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") ??
        decodeURIComponent(document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="))?.split("=")[1] ?? "")
    );
}

async function apiJson(url: string, method = "GET", body?: any) {
    const headers: Record<string, string> = { Accept: "application/json", "X-XSRF-TOKEN": csrf() };
    if (body !== undefined) headers["Content-Type"] = "application/json";
    const res = await fetch(url, { method, headers, credentials: "same-origin", body: body !== undefined ? JSON.stringify(body) : undefined });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(json.message || Object.values(json.errors || {}).flat().join(" ") || `Request failed (${res.status})`);
    return json;
}

const fmt = (n: number | string | null | undefined) => Number(n ?? 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function ConstructionSiteHub({ initialData, canManage }: { initialData?: ConstructionSiteData | null; canManage: boolean }) {
    const [data, setData] = useState<ConstructionSiteData | null>(initialData ?? null);
    const [tab, setTab] = useState<"reconcile" | "movements" | "stores">("reconcile");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const today = new Date().toISOString().slice(0, 10);

    const [form, setForm] = useState({
        movement_type: "site_to_unit",
        source_warehouse_id: "",
        site_warehouse_id: "",
        unit_id: "",
        boq_item_id: "",
        item_description: "",
        unit_of_measure: "bags",
        quantity: "",
        unit_cost: "",
        issue_date: today,
        received_by_name: "",
        reference: "",
    });

    const reload = async (projectId?: number | null) => {
        const pid = projectId ?? data?.active_project_id;
        setBusy(true);
        setError(null);
        try {
            const fresh = await apiJson(`/construction/site/data${pid ? `?project_id=${pid}` : ""}`);
            setData(fresh);
        } catch (e: any) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    };

    const runAction = async (fn: () => Promise<any>) => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fn();
            if (res?.message) setNotice(res.message);
            await reload();
        } catch (e: any) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <div className="panel"><button className="primary" onClick={() => reload()}>Load Site Stores</button></div>;
    const pid = data.active_project_id;
    const cur = data.currency;
    const mainStores = data.warehouses.filter((w) => w.warehouse_type !== "site_store");
    const siteStores = data.warehouses.filter((w) => w.warehouse_type === "site_store");

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
            <div className="panel" style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "center", gap: 12 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#145e4b" }}>SITE STORES &amp; MATERIAL CONTROL</div>
                    <h2 style={{ margin: "4px 0 2px" }}>Main Store → Site Store → House/Unit &amp; BOQ Reconciliation</h2>
                    <p className="muted" style={{ margin: 0 }}>Track material releases from Main Yard to Site Stores and Houses/Units, automatically reconciling against Approved/Provisional BOQ quantities.</p>
                </div>
                <div style={{ display: "flex", gap: 8 }}>
                    <select value={pid ?? ""} onChange={(e) => reload(Number(e.target.value))}>
                        {data.projects.map((pr) => <option key={pr.id} value={pr.id}>{pr.code} · {pr.name}</option>)}
                    </select>
                    <button className="secondary" disabled={busy} onClick={() => reload()}><RefreshCw size={14} /> Refresh</button>
                </div>
            </div>

            {notice && <div className="panel" style={{ background: "#ecfdf5", borderColor: "#6ee7b7", color: "#065f46" }}>{notice}</div>}
            {error && <div className="panel" style={{ background: "#fef2f2", borderColor: "#fca5a5", color: "#991b1b" }}>{error}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(190px, 1fr))", gap: 12 }}>
                <div className="panel"><small className="muted">BOQ OVERRUN ALERTS</small><div style={{ fontSize: 22, fontWeight: 700, color: data.overrun_count > 0 ? "#b91c1c" : "#145e4b" }}>{data.overrun_count} Line(s) Over BOQ</div></div>
                <div className="panel"><small className="muted">NET MATERIAL COST ALLOCATED</small><div style={{ fontSize: 22, fontWeight: 700 }}>{cur} {fmt(data.total_material_cost)}</div></div>
                <div className="panel"><small className="muted">MAIN STORES / SITE STORES</small><div style={{ fontSize: 22, fontWeight: 700 }}>{mainStores.length} Main · {siteStores.length} Site</div></div>
            </div>

            <div style={{ display: "flex", flexWrap: "wrap", gap: 8 }}>
                {[
                    { k: "reconcile", label: `BOQ Reconciliation (${data.reconciliation.length})`, icon: Boxes },
                    { k: "movements", label: `Issue & Transfer Log (${data.issues.length})`, icon: ArrowRightLeft },
                    { k: "stores", label: `Main & Site Stores (${data.warehouses.length})`, icon: WarehouseIcon },
                ].map((t) => {
                    const Icon = t.icon;
                    return <button key={t.k} type="button" className={tab === t.k ? "primary" : "secondary"} onClick={() => setTab(t.k as any)} style={{ display: "inline-flex", alignItems: "center", gap: 6 }}><Icon size={15} /> {t.label}</button>;
                })}
            </div>

            {canManage && pid && tab !== "stores" && (
                <form className="panel" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 8, alignItems: "end" }} onSubmit={(e) => {
                    e.preventDefault();
                    runAction(async () => {
                        const r = await apiJson("/construction/site-issues", "POST", {
                            ...form,
                            project_id: pid,
                            source_warehouse_id: form.source_warehouse_id ? Number(form.source_warehouse_id) : null,
                            site_warehouse_id: form.site_warehouse_id ? Number(form.site_warehouse_id) : null,
                            unit_id: form.unit_id ? Number(form.unit_id) : null,
                            boq_item_id: form.boq_item_id ? Number(form.boq_item_id) : null,
                            quantity: Number(form.quantity),
                            unit_cost: Number(form.unit_cost || 0),
                        });
                        setForm({ ...form, item_description: "", quantity: "", unit_cost: "", reference: "" });
                        return r;
                    });
                }}>
                    <label className="field">Movement Type
                        <select value={form.movement_type} onChange={(e) => setForm({ ...form, movement_type: e.target.value })}>
                            <option value="main_to_site">Main Store → Site Store</option>
                            <option value="site_to_unit">Site Store → Unit / House (Job Cost)</option>
                            <option value="return_to_store">Return Surplus to Store</option>
                        </select>
                    </label>
                    <label className="field">Linked BOQ Line
                        <select value={form.boq_item_id} onChange={(e) => {
                            const b = data.boq_items.find((x) => String(x.id) === e.target.value);
                            setForm({ ...form, boq_item_id: e.target.value, item_description: b ? b.description : form.item_description, unit_of_measure: b ? b.unit_of_measure : form.unit_of_measure });
                        }}>
                            <option value="">Select BOQ item...</option>
                            {data.boq_items.map((b) => <option key={b.id} value={b.id}>{b.item_code ? `${b.item_code} · ` : ""}{b.description}</option>)}
                        </select>
                    </label>
                    <label className="field">Unit / House
                        <select value={form.unit_id} onChange={(e) => setForm({ ...form, unit_id: e.target.value })}>
                            <option value="">Project-Wide</option>
                            {data.units.map((u) => <option key={u.id} value={u.id}>{u.code} · {u.name}</option>)}
                        </select>
                    </label>
                    <label className="field">Material / Item<input required value={form.item_description} onChange={(e) => setForm({ ...form, item_description: e.target.value })} placeholder="e.g. PPC Cement 50kg" /></label>
                    <label className="field">Qty<input type="number" step="0.01" required value={form.quantity} onChange={(e) => setForm({ ...form, quantity: e.target.value })} /></label>
                    <label className="field">Unit Cost ({cur})<input type="number" step="0.01" value={form.unit_cost} onChange={(e) => setForm({ ...form, unit_cost: e.target.value })} /></label>
                    <label className="field">Received By (Foreman)<input value={form.received_by_name} onChange={(e) => setForm({ ...form, received_by_name: e.target.value })} placeholder="Site Foreman" /></label>
                    <button className="primary" type="submit" disabled={busy}>Record Material Movement</button>
                </form>
            )}

            {tab === "reconcile" && (
                <div className="panel" style={{ overflowX: "auto" }}>
                    <h3 style={{ marginTop: 0 }}>Live BOQ Material Reconciliation (Budget vs Site Transfer vs Unit Allocation)</h3>
                    <table className="data-table">
                        <thead><tr><th>Code</th><th>BOQ Item</th><th>Unit/House</th><th style={{ textAlign: "right" }}>BOQ Budget</th><th style={{ textAlign: "right" }}>To Site Store</th><th style={{ textAlign: "right" }}>Issued to Unit</th><th style={{ textAlign: "right" }}>Remaining</th><th style={{ textAlign: "right" }}>Actual Cost</th><th>Status</th></tr></thead>
                        <tbody>
                            {data.reconciliation.map((r) => (
                                <tr key={r.boq_item_id} style={r.flag === "overrun" ? { background: "#fef2f2" } : undefined}>
                                    <td><strong>{r.item_code || "—"}</strong></td>
                                    <td>{r.description} <small className="muted">({r.boq_type})</small></td>
                                    <td>{r.unit_name}</td>
                                    <td style={{ textAlign: "right" }}>{fmt(r.budget_qty)} {r.unit_of_measure}</td>
                                    <td style={{ textAlign: "right" }}>{fmt(r.transferred_to_site)}</td>
                                    <td style={{ textAlign: "right" }}><strong>{fmt(r.net_allocated_to_unit)}</strong> ({r.usage_percent}%)</td>
                                    <td style={{ textAlign: "right", color: r.variance_qty < 0 ? "#b91c1c" : "#145e4b", fontWeight: 700 }}>{fmt(r.variance_qty)}</td>
                                    <td style={{ textAlign: "right" }}>{cur} {fmt(r.actual_cost)}</td>
                                    <td>
                                        {r.flag === "overrun" ? (
                                            <span style={{ background: "#fee2e2", color: "#b91c1c", padding: "2px 8px", borderRadius: 999, fontSize: 11, fontWeight: 700, display: "inline-flex", alignItems: "center", gap: 4 }}><AlertTriangle size={12} /> OVERRUN</span>
                                        ) : r.flag === "watch" ? (
                                            <span style={{ background: "#fef3c7", color: "#b45309", padding: "2px 8px", borderRadius: 999, fontSize: 11, fontWeight: 700 }}>NEAR LIMIT</span>
                                        ) : (
                                            <span style={{ background: "#dcfce7", color: "#15803d", padding: "2px 8px", borderRadius: 999, fontSize: 11, fontWeight: 700, display: "inline-flex", alignItems: "center", gap: 4 }}><CheckCircle2 size={12} /> ON BUDGET</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {data.reconciliation.length === 0 && <tr><td colSpan={9} className="muted" style={{ textAlign: "center" }}>Add BOQ items in Construction QS to reconcile site material issues automatically.</td></tr>}
                        </tbody>
                    </table>
                </div>
            )}

            {tab === "movements" && (
                <div className="panel" style={{ overflowX: "auto" }}>
                    <h3 style={{ marginTop: 0 }}>Material Issue &amp; Transfer Register</h3>
                    <table className="data-table">
                        <thead><tr><th>Date</th><th>Movement</th><th>Item</th><th style={{ textAlign: "right" }}>Qty</th><th style={{ textAlign: "right" }}>Total Cost</th><th>Received By</th></tr></thead>
                        <tbody>
                            {data.issues.map((i) => (
                                <tr key={i.id}>
                                    <td>{i.issue_date}</td>
                                    <td><span className="soft-badge">{i.movement_type.replaceAll("_", " ").toUpperCase()}</span></td>
                                    <td><strong>{i.item_description}</strong></td>
                                    <td style={{ textAlign: "right" }}>{fmt(i.quantity)} {i.unit_of_measure}</td>
                                    <td style={{ textAlign: "right" }}>{cur} {fmt(i.total_cost)}</td>
                                    <td>{i.received_by_name || "—"}</td>
                                </tr>
                            ))}
                            {data.issues.length === 0 && <tr><td colSpan={6} className="muted" style={{ textAlign: "center" }}>No material movements logged yet.</td></tr>}
                        </tbody>
                    </table>
                </div>
            )}

            {tab === "stores" && (
                <div className="panel">
                    <h3 style={{ marginTop: 0 }}>Classify Warehouses as Main Store or Project Site Store</h3>
                    <table className="data-table">
                        <thead><tr><th>Warehouse / Store</th><th>Store Role</th><th>Assigned Project</th></tr></thead>
                        <tbody>
                            {data.warehouses.map((w) => (
                                <tr key={w.id}>
                                    <td><strong>{w.name}</strong></td>
                                    <td>
                                        <select disabled={!canManage || busy} value={w.warehouse_type || "main_store"} onChange={(e) => runAction(() => apiJson(`/construction/warehouses/${w.id}/tag`, "PATCH", { warehouse_type: e.target.value, project_id: e.target.value === "site_store" ? pid : null }))}>
                                            <option value="main_store">Main Store (Central Yard)</option>
                                            <option value="site_store">Site Store (Project Site)</option>
                                        </select>
                                    </td>
                                    <td>{w.warehouse_type === "site_store" ? (data.projects.find((p) => p.id === w.project_id)?.name ?? "Assigned Site") : "Central Yard"}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
