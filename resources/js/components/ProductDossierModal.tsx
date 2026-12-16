import React, { useEffect, useState } from "react";
import { X, Upload, BarChart3, Award, Warehouse, Layers } from "lucide-react";

export type InventoryProfile = {
    industry: string;
    label: string;
    badge: string;
    comparator_label: string;
    features: Record<string, boolean>;
    fields: Array<{
        key: string;
        label: string;
        type: "text" | "select" | "date";
        options?: string[];
        placeholder?: string;
    }>;
};

const csrf = () =>
    (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)
        ?.content || "";

export function ProductDossierModal({
    productId,
    canConfigure,
    onClose,
}: {
    productId: number;
    canConfigure: boolean;
    onClose: () => void;
}) {
    const [data, setData] = useState<any>(null);
    const [loading, setLoading] = useState(true);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const load = async () => {
        setLoading(true);
        try {
            const res = await fetch(`/inventory/products/${productId}/dossier`, {
                headers: { Accept: "application/json" },
            });
            if (res.ok) setData(await res.json());
            else setError("Could not load product dossier.");
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        load();
    }, [productId]);

    const uploadPhoto = async (file: File) => {
        setUploading(true);
        setError(null);
        try {
            const fd = new FormData();
            fd.append("image", file);
            const res = await fetch(`/inventory/products/${productId}/image`, {
                method: "POST",
                headers: { "X-CSRF-TOKEN": csrf(), Accept: "application/json" },
                body: fd,
            });
            if (!res.ok) {
                setError("Photo upload failed (max 4MB image).");
                return;
            }
            await load();
        } finally {
            setUploading(false);
        }
    };

    return (
        <div className="modal-backdrop">
            <section
                className="modal"
                role="dialog"
                aria-modal="true"
                style={{ maxWidth: 860, width: "95%", maxHeight: "90vh", overflowY: "auto" }}
            >
                <div className="section-heading" style={{ marginBottom: 12 }}>
                    <div>
                        <span className="eyebrow">
                            {data?.profile?.badge ?? "360° PRODUCT INTELLIGENCE"}
                        </span>
                        <h2 style={{ margin: "4px 0 0" }}>
                            {data?.product?.name ?? "Loading Product Dossier…"}
                        </h2>
                    </div>
                    <button className="icon-button" onClick={onClose} aria-label="Close">
                        <X size={18} />
                    </button>
                </div>

                {error && <div className="notice error">{error}</div>}
                {loading && <p className="muted">Fetching live ERP production, sales, stock &amp; distributor analytics…</p>}

                {data && (
                    <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                        {/* Header: Photo + Core Details */}
                        <div style={{ display: "grid", gridTemplateColumns: "180px 1fr", gap: "1rem", alignItems: "start" }}>
                            <div style={{ border: "1px solid #e2e8f0", borderRadius: 10, padding: 8, textAlign: "center", background: "#f8fafc" }}>
                                {data.product.image_url ? (
                                    <img
                                        src={data.product.image_url}
                                        alt={data.product.name}
                                        style={{ width: "100%", height: 140, objectFit: "cover", borderRadius: 6 }}
                                    />
                                ) : (
                                    <div style={{ height: 140, display: "grid", placeItems: "center", color: "#94a3b8", fontSize: 12 }}>
                                        No photo yet
                                    </div>
                                )}
                                {canConfigure && (
                                    <label
                                        className="secondary"
                                        style={{
                                            display: "inline-flex",
                                            alignItems: "center",
                                            gap: 5,
                                            marginTop: 8,
                                            padding: "5px 10px",
                                            borderRadius: 6,
                                            cursor: "pointer",
                                            fontSize: 11,
                                        }}
                                    >
                                        <Upload size={13} /> {uploading ? "Uploading…" : "Upload Photo"}
                                        <input
                                            type="file"
                                            accept="image/*"
                                            style={{ display: "none" }}
                                            onChange={(e) => {
                                                const f = e.target.files?.[0];
                                                if (f) uploadPhoto(f);
                                            }}
                                        />
                                    </label>
                                )}
                            </div>

                            <div>
                                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(130px, 1fr))", gap: 8 }}>
                                    <div className="stat-card" style={{ padding: 10 }}>
                                        <span>Produced</span>
                                        <strong>{data.metrics.produced_qty.toLocaleString()}</strong>
                                        <small>{data.product.unit}</small>
                                    </div>
                                    <div className="stat-card" style={{ padding: 10 }}>
                                        <span>Sold (Qty / Rev)</span>
                                        <strong>{data.metrics.sold_qty.toLocaleString()}</strong>
                                        <small>${data.metrics.sold_revenue.toLocaleString()}</small>
                                    </div>
                                    <div className="stat-card" style={{ padding: 10 }}>
                                        <span>Stock On Hand</span>
                                        <strong>{data.metrics.on_hand_qty.toLocaleString()}</strong>
                                        <small>{data.metrics.sell_through_percent}% sell-through</small>
                                    </div>
                                </div>
                                {data.product.description && (
                                    <p className="muted" style={{ marginTop: 10 }}>{data.product.description}</p>
                                )}
                                <div style={{ marginTop: 8, display: "flex", flexWrap: "wrap", gap: 6 }}>
                                    {data.product.variants.map((v: any) => (
                                        <span key={v.id} className="soft-badge">
                                            SKU {v.sku} · {v.name} (${v.selling_price})
                                        </span>
                                    ))}
                                </div>
                            </div>
                        </div>

                        {/* Industry Agronomy / Technical Specs */}
                        {data.profile.fields?.length > 0 && (
                            <div style={{ border: "1px solid #d1fae5", background: "#f0fdf4", borderRadius: 10, padding: 12 }}>
                                <strong style={{ color: "#065f46", display: "block", marginBottom: 8 }}>
                                    {data.profile.label}
                                </strong>
                                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(175px, 1fr))", gap: 8 }}>
                                    {data.profile.fields.map((fld: any) => (
                                        <div key={fld.key} style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 6, padding: "7px 9px" }}>
                                            <small style={{ color: "#64748b", display: "block" }}>{fld.label}</small>
                                            <strong style={{ fontSize: 12.5 }}>
                                                {data.product.technical_specs?.[fld.key] || "—"}
                                            </strong>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        {/* Top 5 Distributors + Stock by Depot */}
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(280px, 1fr))", gap: "1rem" }}>
                            <div style={{ border: "1px solid #e2e8f0", borderRadius: 10, padding: 12 }}>
                                <strong style={{ display: "flex", alignItems: "center", gap: 6, marginBottom: 8 }}>
                                    <Award size={16} /> Top 5 Distributors / Clients
                                </strong>
                                {data.top_distributors.length === 0 ? (
                                    <p className="muted">No sales recorded for this product yet.</p>
                                ) : (
                                    <table>
                                        <thead><tr><th>#</th><th>Distributor</th><th>Qty</th><th>Revenue</th></tr></thead>
                                        <tbody>
                                            {data.top_distributors.map((d: any, i: number) => (
                                                <tr key={d.name}>
                                                    <td>{i + 1}</td>
                                                    <td><strong>{d.name}</strong></td>
                                                    <td>{d.quantity}</td>
                                                    <td><strong>${d.revenue.toLocaleString()}</strong></td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                            </div>

                            <div style={{ border: "1px solid #e2e8f0", borderRadius: 10, padding: 12 }}>
                                <strong style={{ display: "flex", alignItems: "center", gap: 6, marginBottom: 8 }}>
                                    <Warehouse size={16} /> Live Stock by Depot / Warehouse
                                </strong>
                                {data.stock_by_depot.length === 0 ? (
                                    <p className="muted">No stock balances recorded.</p>
                                ) : (
                                    <table>
                                        <thead><tr><th>Depot</th><th>Qty On Hand</th><th>Valuation</th></tr></thead>
                                        <tbody>
                                            {data.stock_by_depot.map((s: any) => (
                                                <tr key={s.warehouse_id}>
                                                    <td><strong>{s.warehouse_name}</strong></td>
                                                    <td>{s.quantity.toLocaleString()}</td>
                                                    <td>${s.value.toLocaleString()}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                            </div>
                        </div>
                    </div>
                )}
            </section>
        </div>
    );
}

export function VarietyComparatorModal({
    products,
    profile,
    onClose,
}: {
    products: Array<{ id: number; name: string; brand: string | null }>;
    profile?: InventoryProfile;
    onClose: () => void;
}) {
    const [selected, setSelected] = useState<number[]>(products.slice(0, 3).map((p) => p.id));
    const [result, setResult] = useState<any>(null);
    const [loading, setLoading] = useState(false);

    const runCompare = async (ids: number[]) => {
        if (ids.length === 0) {
            setResult(null);
            return;
        }
        setLoading(true);
        try {
            const res = await fetch(`/inventory/compare?ids=${ids.join(",")}`, {
                headers: { Accept: "application/json" },
            });
            if (res.ok) setResult(await res.json());
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        if (selected.length > 0) runCompare(selected);
    }, []);

    const toggle = (id: number) => {
        const next = selected.includes(id)
            ? selected.filter((x) => x !== id)
            : [...selected, id].slice(0, 4);
        setSelected(next);
        runCompare(next);
    };

    return (
        <div className="modal-backdrop">
            <section className="modal" role="dialog" aria-modal="true" style={{ maxWidth: 960, width: "96%", maxHeight: "90vh", overflowY: "auto" }}>
                <div className="section-heading" style={{ marginBottom: 10 }}>
                    <div>
                        <span className="eyebrow">IN-HOUSE PERFORMANCE &amp; SPEC ANALYSIS</span>
                        <h2 style={{ margin: "4px 0 0", display: "flex", alignItems: "center", gap: 8 }}>
                            <Layers size={18} /> {profile?.comparator_label ?? "Compare Products / Varieties"}
                        </h2>
                    </div>
                    <button className="icon-button" onClick={onClose} aria-label="Close"><X size={18} /></button>
                </div>

                <div style={{ display: "flex", flexWrap: "wrap", gap: 6, marginBottom: 14 }}>
                    {products.map((p) => {
                        const on = selected.includes(p.id);
                        return (
                            <button
                                key={p.id}
                                type="button"
                                className={on ? "primary" : "secondary"}
                                style={{ padding: "5px 10px", fontSize: 12 }}
                                onClick={() => toggle(p.id)}
                            >
                                {p.name}{p.brand ? ` (${p.brand})` : ""}
                            </button>
                        );
                    })}
                </div>

                {loading && <p className="muted">Comparing varieties against live ERP metrics…</p>}

                {result?.items?.length > 0 && (
                    <div className="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Metric / Specification</th>
                                    {result.items.map((it: any) => (
                                        <th key={it.id}>
                                            <strong>{it.name}</strong>
                                            <div style={{ fontSize: 11, fontWeight: 400, color: "#64748b" }}>{it.skus || it.brand || "—"}</div>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>Produced (Units)</strong></td>
                                    {result.items.map((it: any) => <td key={it.id}>{it.metrics.produced_qty.toLocaleString()}</td>)}
                                </tr>
                                <tr>
                                    <td><strong>Sold (Qty / Revenue)</strong></td>
                                    {result.items.map((it: any) => <td key={it.id}><strong>{it.metrics.sold_qty.toLocaleString()}</strong> (${it.metrics.sold_revenue.toLocaleString()})</td>)}
                                </tr>
                                <tr>
                                    <td><strong>Stock On Hand / Sell-Through</strong></td>
                                    {result.items.map((it: any) => <td key={it.id}>{it.metrics.on_hand_qty.toLocaleString()} ({it.metrics.sell_through_percent}%)</td>)}
                                </tr>
                                <tr>
                                    <td><strong>#1 Distributor</strong></td>
                                    {result.items.map((it: any) => <td key={it.id}>{it.top_distributor ? `${it.top_distributor.name} ($${it.top_distributor.revenue.toLocaleString()})` : "—"}</td>)}
                                </tr>
                                {(result.profile?.fields ?? []).map((fld: any) => (
                                    <tr key={fld.key}>
                                        <td><strong>{fld.label}</strong></td>
                                        {result.items.map((it: any) => (
                                            <td key={it.id}>{it.technical_specs?.[fld.key] || "—"}</td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </div>
    );
}
