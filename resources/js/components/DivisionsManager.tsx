import React, { useEffect, useState } from "react";
import { Building2, Plus, Layers } from "lucide-react";

type Division = {
    id: number;
    code: string;
    name: string;
    trading_name?: string | null;
    industry_focus?: string | null;
    head_name?: string | null;
    invoice_prefix?: string | null;
    active: boolean;
    branches?: Array<{ id: number; name: string; code: string }>;
};

type BranchRow = {
    id: number;
    division_id?: number | null;
    name: string;
    code: string;
    active: boolean;
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function DivisionsManager({ canManage }: { canManage: boolean }) {
    const [divisions, setDivisions] = useState<Division[]>([]);
    const [branches, setBranches] = useState<BranchRow[]>([]);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    const [form, setForm] = useState({
        name: "",
        code: "",
        trading_name: "",
        head_name: "",
        industry_focus: "",
        invoice_prefix: "",
    });

    const load = async () => {
        const res = await fetch("/divisions", { headers: { Accept: "application/json" } });
        if (res.ok) {
            const j = await res.json();
            setDivisions(j.divisions || []);
            setBranches(j.branches || []);
        }
    };

    useEffect(() => {
        load();
    }, []);

    const createDivision = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fetch("/divisions", {
                method: "POST",
                headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
                body: JSON.stringify(form),
            });
            const j = await res.json();
            if (!res.ok) setError(j.message || "Could not create division.");
            else {
                setDivisions(j.divisions || []);
                setBranches(j.branches || []);
                setForm({ name: "", code: "", trading_name: "", head_name: "", industry_focus: "", invoice_prefix: "" });
                setNotice("Operating Division created! Assign branches below to enable Divisional P&L & Consolidation.");
            }
        } finally {
            setBusy(false);
        }
    };

    const assignBranch = async (branchId: number, divisionId: string) => {
        setBusy(true);
        setError(null);
        try {
            const res = await fetch(`/divisions/branches/${branchId}/assign`, {
                method: "POST",
                headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
                body: JSON.stringify({ division_id: divisionId ? Number(divisionId) : null }),
            });
            const j = await res.json();
            if (res.ok) {
                setDivisions(j.divisions || []);
                setBranches(j.branches || []);
                setNotice("Branch assigned to Operating Division.");
            }
        } finally {
            setBusy(false);
        }
    };

    return (
        <section className="panel" style={{ marginBottom: "1rem", borderLeft: "4px solid #0d5c46" }}>
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8, marginBottom: "0.75rem" }}>
                <div>
                    <strong style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 16 }}>
                        <Layers size={18} /> Operating Divisions (Company → Divisions → Branches → Warehouses)
                    </strong>
                    <div className="muted" style={{ fontSize: 12.5 }}>
                        Optional for multi-division groups (e.g. Construction Division, Logistics Division, Retail Division). Unlock standalone Divisional P&amp;L and Consolidated Group reporting in Accounting.
                    </div>
                </div>
            </div>

            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            {canManage && (
                <form
                    onSubmit={createDivision}
                    style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: "0.7rem", marginBottom: "1rem", alignItems: "end" }}
                >
                    <label className="field">Division Name<input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="e.g. Logistics & Fleet Division" /></label>
                    <label className="field">Code<input value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} placeholder="e.g. LOG" /></label>
                    <label className="field">Trading Name<input value={form.trading_name} onChange={(e) => setForm({ ...form, trading_name: e.target.value })} placeholder="Optional letterhead name" /></label>
                    <label className="field">Divisional Head<input value={form.head_name} onChange={(e) => setForm({ ...form, head_name: e.target.value })} placeholder="Divisional MD / Director" /></label>
                    <label className="field">Invoice Prefix<input value={form.invoice_prefix} onChange={(e) => setForm({ ...form, invoice_prefix: e.target.value })} placeholder="e.g. LOG-INV" /></label>
                    <button className="primary" type="submit" disabled={busy}><Plus size={14} /> Add Division</button>
                </form>
            )}

            {divisions.length > 0 && (
                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(300px, 1fr))", gap: "1rem" }}>
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Code &amp; Division</th><th>Divisional Head</th><th>Prefix</th><th>Branches</th></tr></thead>
                            <tbody>
                                {divisions.map((d) => (
                                    <tr key={d.id}>
                                        <td><strong>{d.code}</strong> · {d.name}</td>
                                        <td>{d.head_name || "—"}</td>
                                        <td><code>{d.invoice_prefix || "Default"}</code></td>
                                        <td><strong>{d.branches?.length ?? 0}</strong></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Branch</th><th>Assigned Operating Division</th></tr></thead>
                            <tbody>
                                {branches.map((b) => (
                                    <tr key={b.id}>
                                        <td><Building2 size={13} style={{ marginRight: 5 }} /><strong>{b.name}</strong> ({b.code})</td>
                                        <td>
                                            <select
                                                disabled={!canManage || busy}
                                                value={b.division_id ? String(b.division_id) : ""}
                                                onChange={(e) => assignBranch(b.id, e.target.value)}
                                                style={{ padding: "5px 8px", borderRadius: 6, border: "1px solid #cbd5e1", width: "100%" }}
                                            >
                                                <option value="">Corporate HQ / Unassigned</option>
                                                {divisions.map((d) => (
                                                    <option key={d.id} value={d.id}>{d.code} — {d.name}</option>
                                                ))}
                                            </select>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </section>
    );
}
