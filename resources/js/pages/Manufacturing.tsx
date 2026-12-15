import React, { useState } from "react";
import { router, useForm } from "@inertiajs/react";
import { Factory, Plus, Trash2, Wrench } from "lucide-react";

type Variant = { id: number; sku: string; name: string; cost_price: string; product: { name: string } };
type RecipeLine = { id: number; variant_id: number; quantity: string; wastage_percent?: string | number; variant: Variant };
type Recipe = { id: number; name: string; active: boolean; batch_quantity: string; output_variant_id: number; output: Variant; lines: RecipeLine[] };
type Order = {
    id: number;
    reference: string;
    quantity: string;
    status: string;
    material_cost: string | null;
    labor_cost?: string | null;
    overhead_cost?: string | null;
    total_cost?: string | null;
    specifications?: string | null;
    project_id?: number | null;
    unit_id?: number | null;
    boq_item_id?: number | null;
    destination_warehouse_id?: number | null;
    auto_issue_to_site?: boolean;
    auto_create_qaqc?: boolean;
    notes: string | null;
    recipe: Recipe;
    lines: { variant: Variant; quantity: string; unit_cost: string; value: string }[];
    warehouse_id: number;
};
type Props = {
    recipes: Recipe[];
    orders: Order[];
    variants: Variant[];
    warehouses: { id: number; name: string; branch_id: number; warehouse_type?: string }[];
    balances: { variant_id: number; warehouse_id: number; quantity: string; average_cost: string }[];
    canManage: boolean;
    canProduce: boolean;
    baseCurrency: string;
    projects?: { id: number; code: string; name: string }[];
    units?: { id: number; project_id: number; code: string; name: string }[];
    boqItems?: { id: number; project_id: number; unit_id: number | null; item_code: string | null; description: string; budget_qty: string | number; unit_of_measure: string }[];
};

const itemName = (v?: Variant) => (v ? `${v.product?.name ?? ""} · ${v.name} (${v.sku})` : "Unknown item");

export default function Manufacturing({ data }: { data: Props }) {
    const [editing, setEditing] = useState<Recipe | null>(null);
    const blank = () => ({ name: "", output_variant_id: "", batch_quantity: "1", active: true, lines: [{ variant_id: "", quantity: "1", wastage_percent: "0" }] });
    const recipeForm = useForm(blank());
    const orderForm = useForm({
        recipe_id: "",
        warehouse_id: String(data.warehouses[0]?.id ?? ""),
        destination_warehouse_id: "",
        project_id: "",
        unit_id: "",
        boq_item_id: "",
        quantity: "1",
        labor_cost: "0",
        overhead_cost: "0",
        specifications: "",
        auto_issue_to_site: true,
        auto_create_qaqc: true,
        notes: "",
    });

    const submitRecipe = (e: React.FormEvent) => {
        e.preventDefault();
        const done = () => {
            recipeForm.reset();
            setEditing(null);
        };
        if (editing) recipeForm.patch(`/manufacturing/recipes/${editing.id}`, { onSuccess: done });
        else recipeForm.post("/manufacturing/recipes", { onSuccess: done });
    };

    const editRecipe = (recipe: Recipe) => {
        setEditing(recipe);
        recipeForm.setData({
            name: recipe.name,
            output_variant_id: String(recipe.output_variant_id),
            batch_quantity: String(recipe.batch_quantity),
            active: recipe.active,
            lines: recipe.lines.map((l) => ({
                variant_id: String(l.variant_id),
                quantity: String(l.quantity),
                wastage_percent: String(l.wastage_percent ?? "0"),
            })),
        });
    };

    const money = (value: string | number | null | undefined) =>
        new Intl.NumberFormat(undefined, { style: "currency", currency: data.baseCurrency || "USD" }).format(Number(value || 0));

    const projects = data.projects ?? [];
    const filteredUnits = (data.units ?? []).filter((u) => !orderForm.data.project_id || String(u.project_id) === orderForm.data.project_id);
    const filteredBoqs = (data.boqItems ?? []).filter((b) => !orderForm.data.project_id || String(b.project_id) === orderForm.data.project_id);

    return (
        <div className="page-stack">
            <section className="panel">
                <div className="panel-heading">
                    <span className="eyebrow">OPERATIONS · MANUFACTURING &amp; CONSTRUCTION FABRICATION</span>
                    <h1>
                        <Factory size={24} /> Manufacturing &amp; production
                    </h1>
                    <p>Define recipes with offcut wastage %, link production orders directly to Construction Projects, Houses &amp; BOQ lines, include workshop labour/overhead, and dispatch straight to Site Stores with QA/QC sign-off.</p>
                </div>
                <div className="notice">
                    <strong>Full Fabrication Costing &amp; BOQ Bridge:</strong> Finished items receive raw materials (including offcut wastage %) + workshop labour + factory overhead. BOQ-linked orders automatically reconcile into Construction Site Stores, Project Job Costing, and QA/QC Certificates on completion.
                </div>
            </section>

            {data.canManage && (
                <section className="panel">
                    <h2>{editing ? "Edit recipe" : "Production recipes (BOM)"}</h2>
                    <p className="muted">Define raw materials (e.g. aluminium profiles, glass, gaskets, hinges) and expected offcut wastage % for one batch.</p>
                    <form className="form-grid" onSubmit={submitRecipe}>
                        <label>
                            Recipe name
                            <input required value={recipeForm.data.name} onChange={(e) => recipeForm.setData("name", e.target.value)} placeholder="e.g. Aluminium Sliding Window 1500x1200" />
                        </label>
                        <label>
                            Finished item
                            <select required value={recipeForm.data.output_variant_id} onChange={(e) => recipeForm.setData("output_variant_id", e.target.value)}>
                                <option value="">Choose item</option>
                                {data.variants.map((v) => (
                                    <option key={v.id} value={v.id}>
                                        {itemName(v)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Batch output quantity
                            <input required min="0.001" step="0.001" type="number" value={recipeForm.data.batch_quantity} onChange={(e) => recipeForm.setData("batch_quantity", e.target.value)} />
                        </label>
                        <div className="full-width">
                            <h3>Components &amp; Offcut Wastage</h3>
                            {recipeForm.data.lines.map((line, index) => (
                                <div className="form-grid" key={index}>
                                    <label>
                                        Raw material / component
                                        <select
                                            required
                                            value={line.variant_id}
                                            onChange={(e) =>
                                                recipeForm.setData(
                                                    "lines",
                                                    recipeForm.data.lines.map((l, i) => (i === index ? { ...l, variant_id: e.target.value } : l)),
                                                )
                                            }
                                        >
                                            <option value="">Choose component</option>
                                            {data.variants
                                                .filter((v) => String(v.id) !== recipeForm.data.output_variant_id)
                                                .map((v) => (
                                                    <option key={v.id} value={v.id}>
                                                        {itemName(v)}
                                                    </option>
                                                ))}
                                        </select>
                                    </label>
                                    <label>
                                        Qty per batch
                                        <input
                                            required
                                            min="0.001"
                                            step="0.001"
                                            type="number"
                                            value={line.quantity}
                                            onChange={(e) =>
                                                recipeForm.setData(
                                                    "lines",
                                                    recipeForm.data.lines.map((l, i) => (i === index ? { ...l, quantity: e.target.value } : l)),
                                                )
                                            }
                                        />
                                    </label>
                                    <label>
                                        Offcut / Wastage %
                                        <input
                                            min="0"
                                            max="50"
                                            step="0.5"
                                            type="number"
                                            value={line.wastage_percent}
                                            onChange={(e) =>
                                                recipeForm.setData(
                                                    "lines",
                                                    recipeForm.data.lines.map((l, i) => (i === index ? { ...l, wastage_percent: e.target.value } : l)),
                                                )
                                            }
                                        />
                                    </label>
                                    {recipeForm.data.lines.length > 1 && (
                                        <button type="button" className="secondary" onClick={() => recipeForm.setData("lines", recipeForm.data.lines.filter((_, i) => i !== index))}>
                                            <Trash2 size={16} /> Remove
                                        </button>
                                    )}
                                </div>
                            ))}
                            <button type="button" className="secondary" onClick={() => recipeForm.setData("lines", [...recipeForm.data.lines, { variant_id: "", quantity: "1", wastage_percent: "0" }])}>
                                <Plus size={16} /> Add component
                            </button>
                        </div>
                        <div className="form-actions">
                            <button type="submit" disabled={recipeForm.processing}>
                                {editing ? "Save recipe" : "Create recipe"}
                            </button>
                            {editing && (
                                <button
                                    type="button"
                                    className="secondary"
                                    onClick={() => {
                                        setEditing(null);
                                        recipeForm.reset();
                                    }}
                                >
                                    Cancel edit
                                </button>
                            )}
                        </div>
                    </form>
                </section>
            )}

            <section className="panel">
                <h2>Recipes</h2>
                {data.recipes.length ? (
                    <div className="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Recipe</th>
                                    <th>Finished item</th>
                                    <th>Batch size</th>
                                    <th>Components (+ Wastage)</th>
                                    {data.canManage && <th />}
                                </tr>
                            </thead>
                            <tbody>
                                {data.recipes.map((r) => (
                                    <tr key={r.id}>
                                        <td>
                                            {r.name}
                                            {!r.active && <small> · Inactive</small>}
                                        </td>
                                        <td>{itemName(r.output)}</td>
                                        <td>{r.batch_quantity}</td>
                                        <td>
                                            {r.lines
                                                .map((l) => `${itemName(l.variant)} × ${l.quantity}${Number(l.wastage_percent || 0) > 0 ? ` (+${l.wastage_percent}% waste)` : ""}`)
                                                .join(", ")}
                                        </td>
                                        {data.canManage && (
                                            <td>
                                                <button className="secondary" onClick={() => editRecipe(r)}>
                                                    Edit
                                                </button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <p className="muted">No recipes yet. Add a recipe above to describe the materials used to make one batch.</p>
                )}
            </section>

            {data.canManage && (
                <section className="panel">
                    <h2>Plan production order (with optional Construction BOQ &amp; Site Store link)</h2>
                    <form
                        className="form-grid"
                        onSubmit={(e) => {
                            e.preventDefault();
                            orderForm.post("/manufacturing/orders", {
                                onSuccess: () => orderForm.reset("quantity", "notes", "specifications", "labor_cost", "overhead_cost"),
                            });
                        }}
                    >
                        <label>
                            Recipe
                            <select required value={orderForm.data.recipe_id} onChange={(e) => orderForm.setData("recipe_id", e.target.value)}>
                                <option value="">Choose recipe</option>
                                {data.recipes
                                    .filter((r) => r.active)
                                    .map((r) => (
                                        <option key={r.id} value={r.id}>
                                            {r.name} — {itemName(r.output)}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        <label>
                            Source Factory / Main Store
                            <select required value={orderForm.data.warehouse_id} onChange={(e) => orderForm.setData("warehouse_id", e.target.value)}>
                                {data.warehouses.map((w) => (
                                    <option key={w.id} value={w.id}>
                                        {w.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Destination Store (e.g. Site Store)
                            <select value={orderForm.data.destination_warehouse_id} onChange={(e) => orderForm.setData("destination_warehouse_id", e.target.value)}>
                                <option value="">Same as Source Factory</option>
                                {data.warehouses.map((w) => (
                                    <option key={w.id} value={w.id}>
                                        {w.name} {w.warehouse_type === "site_store" ? "(Site Store)" : ""}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Quantity to produce
                            <input required type="number" min="0.001" step="0.001" value={orderForm.data.quantity} onChange={(e) => orderForm.setData("quantity", e.target.value)} />
                        </label>
                        <label>
                            Workshop Labour Cost ({data.baseCurrency})
                            <input type="number" min="0" step="0.01" value={orderForm.data.labor_cost} onChange={(e) => orderForm.setData("labor_cost", e.target.value)} />
                        </label>
                        <label>
                            Factory Overhead ({data.baseCurrency})
                            <input type="number" min="0" step="0.01" value={orderForm.data.overhead_cost} onChange={(e) => orderForm.setData("overhead_cost", e.target.value)} />
                        </label>
                        {projects.length > 0 && (
                            <>
                                <label>
                                    Link to Construction Project
                                    <select
                                        value={orderForm.data.project_id}
                                        onChange={(e) => orderForm.setData((prev) => ({ ...prev, project_id: e.target.value, unit_id: "", boq_item_id: "" }))}
                                    >
                                        <option value="">Standalone (No project)</option>
                                        {projects.map((pr) => (
                                            <option key={pr.id} value={pr.id}>
                                                {pr.code} · {pr.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label>
                                    Unit / House / Block
                                    <select value={orderForm.data.unit_id} onChange={(e) => orderForm.setData("unit_id", e.target.value)}>
                                        <option value="">Project-Wide</option>
                                        {filteredUnits.map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.code} · {u.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label>
                                    Linked BOQ Item
                                    <select
                                        value={orderForm.data.boq_item_id}
                                        onChange={(e) => {
                                            const b = filteredBoqs.find((x) => String(x.id) === e.target.value);
                                            orderForm.setData((prev) => ({
                                                ...prev,
                                                boq_item_id: e.target.value,
                                                quantity: b && Number(b.budget_qty) > 0 ? String(b.budget_qty) : prev.quantity,
                                            }));
                                        }}
                                    >
                                        <option value="">None</option>
                                        {filteredBoqs.map((b) => (
                                            <option key={b.id} value={b.id}>
                                                {b.item_code ? `${b.item_code} · ` : ""}
                                                {b.description} (Budget: {b.budget_qty} {b.unit_of_measure})
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </>
                        )}
                        <label>
                            Dimensions / Custom Specs
                            <input value={orderForm.data.specifications} onChange={(e) => orderForm.setData("specifications", e.target.value)} placeholder="e.g. 1500x1200 Bronze Powder-Coated" />
                        </label>
                        <label>
                            Notes
                            <input value={orderForm.data.notes} onChange={(e) => orderForm.setData("notes", e.target.value)} />
                        </label>
                        {orderForm.data.project_id && (
                            <div className="full-width" style={{ display: "flex", gap: 18, flexWrap: "wrap", fontSize: 13 }}>
                                <label style={{ display: "inline-flex", alignItems: "center", gap: 6 }}>
                                    <input type="checkbox" checked={orderForm.data.auto_issue_to_site} onChange={(e) => orderForm.setData("auto_issue_to_site", e.target.checked)} />
                                    Auto-issue to Site/Unit &amp; reconcile BOQ on completion
                                </label>
                                <label style={{ display: "inline-flex", alignItems: "center", gap: 6 }}>
                                    <input type="checkbox" checked={orderForm.data.auto_create_qaqc} onChange={(e) => orderForm.setData("auto_create_qaqc", e.target.checked)} />
                                    Auto-generate Factory QA/QC Inspection Certificate
                                </label>
                            </div>
                        )}
                        <button type="submit" disabled={orderForm.processing || !data.recipes.length}>
                            <Wrench size={16} /> Create production order
                        </button>
                    </form>
                </section>
            )}

            <section className="panel">
                <h2>Production orders</h2>
                {data.orders.length ? (
                    <div className="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Product / Specs</th>
                                    <th>Project / BOQ</th>
                                    <th>Quantity</th>
                                    <th>Status</th>
                                    <th>Total Cost (Mat + Lab + OH)</th>
                                    <th>Stores (From → To)</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.orders.map((o) => {
                                    const srcWh = data.warehouses.find((w) => w.id === o.warehouse_id)?.name ?? "—";
                                    const dstWh = o.destination_warehouse_id ? data.warehouses.find((w) => w.id === o.destination_warehouse_id)?.name ?? srcWh : srcWh;
                                    const prj = projects.find((p) => p.id === o.project_id);
                                    const boq = (data.boqItems ?? []).find((b) => b.id === o.boq_item_id);
                                    return (
                                        <tr key={o.id}>
                                            <td>
                                                <strong>{o.reference}</strong>
                                            </td>
                                            <td>
                                                {itemName(o.recipe?.output)}
                                                <small style={{ display: "block" }}>
                                                    {o.recipe?.name}
                                                    {o.specifications ? ` · ${o.specifications}` : ""}
                                                </small>
                                            </td>
                                            <td>
                                                {prj ? (
                                                    <span>
                                                        <strong>{prj.code}</strong>
                                                        {boq ? <small style={{ display: "block" }}>{boq.item_code || boq.description}</small> : null}
                                                    </span>
                                                ) : (
                                                    <span className="muted">Standalone</span>
                                                )}
                                            </td>
                                            <td>{o.quantity}</td>
                                            <td>
                                                <span className="status-pill">{o.status}</span>
                                            </td>
                                            <td>
                                                {o.status === "completed" ? (
                                                    <span>
                                                        <strong>{money(o.total_cost ?? o.material_cost)}</strong>
                                                        <small style={{ display: "block" }}>
                                                            Mat {money(o.material_cost)} · Lab {money(o.labor_cost)} · OH {money(o.overhead_cost)}
                                                        </small>
                                                    </span>
                                                ) : (
                                                    "—"
                                                )}
                                            </td>
                                            <td>
                                                {srcWh}
                                                {dstWh !== srcWh ? ` → ${dstWh}` : ""}
                                            </td>
                                            <td>
                                                {o.status === "planned" && (
                                                    <>
                                                        {data.canProduce && <button onClick={() => router.post(`/manufacturing/orders/${o.id}/complete`)}>Complete</button>}
                                                        {data.canManage && (
                                                            <button className="secondary" onClick={() => router.post(`/manufacturing/orders/${o.id}/cancel`)}>
                                                                Cancel
                                                            </button>
                                                        )}
                                                    </>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <p className="muted">Production orders will appear here.</p>
                )}
            </section>
        </div>
    );
}
