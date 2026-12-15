import React, { useState } from "react";
import axios from "axios";
import { Copy, ExternalLink, PenTool, Plus } from "lucide-react";

export interface SignaturesData {
    signatures: {
        id: number;
        title: string;
        signer_name: string;
        signer_email: string | null;
        signer_title: string | null;
        status: "pending" | "signed" | "declined";
        signed_at: string | null;
        signing_url: string;
        document?: { id: number; number: string; kind: string; party_name: string } | null;
    }[];
    stats: { pending: number; signed: number; declined: number; total: number };
    lookups: {
        documents: { id: number; number: string; kind: string; party_name: string; total: string }[];
    };
}

export default function SignaturesHub({ initialData, canManage }: { initialData?: SignaturesData; canManage: boolean }) {
    const [data, setData] = useState<SignaturesData>(
        initialData ?? { signatures: [], stats: { pending: 0, signed: 0, declined: 0, total: 0 }, lookups: { documents: [] } },
    );
    const [showCreate, setShowCreate] = useState(false);
    const [notice, setNotice] = useState("");
    const [copiedId, setCopiedId] = useState<number | null>(null);
    const [form, setForm] = useState({ document_id: "", title: "", signer_name: "", signer_email: "", signer_title: "", notes: "" });

    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await axios.post("/signatures", {
            ...form,
            document_id: form.document_id ? Number(form.document_id) : null,
        });
        setData(res.data.data);
        setShowCreate(false);
        setForm({ document_id: "", title: "", signer_name: "", signer_email: "", signer_title: "", notes: "" });
        setNotice("Signature request created. Share the signing link with your customer.");
    };

    return (
        <div style={{ maxWidth: 1360 }}>
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", flexWrap: "wrap", gap: 12, marginBottom: 18 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#0f766e" }}>Betterlink One Sign</div>
                    <h2 style={{ margin: "4px 0 4px", fontSize: 25, fontWeight: 700, color: "#0f172a" }}>Digital Signatures</h2>
                    <p style={{ margin: 0, fontSize: 13, color: "#64748b" }}>Send Quotations, Invoices, or Contracts for online electronic signature. Signed records automatically embed on the official PDF.</p>
                </div>
                {canManage && (
                    <button type="button" onClick={() => setShowCreate(!showCreate)} style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "9px 16px", borderRadius: 8, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, fontSize: 13, cursor: "pointer" }}>
                        <Plus size={15} /> Request Signature
                    </button>
                )}
            </div>

            {notice && <div style={{ marginBottom: 14, padding: "10px 14px", borderRadius: 8, background: "#ecfdf5", border: "1px solid #a7f3d0", color: "#065f46", fontSize: 13 }}>{notice}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(170px, 1fr))", gap: 12, marginBottom: 18 }}>
                {[
                    { label: "Awaiting Signature", val: data.stats.pending, color: "#b45309" },
                    { label: "Signed", val: data.stats.signed, color: "#15803d" },
                    { label: "Declined", val: data.stats.declined, color: "#dc2626" },
                    { label: "Total Requests", val: data.stats.total, color: "#0f172a" },
                ].map((c) => (
                    <div key={c.label} style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, padding: "14px 16px" }}>
                        <div style={{ fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{c.label}</div>
                        <div style={{ fontSize: 22, fontWeight: 700, color: c.color, marginTop: 4 }}>{c.val}</div>
                    </div>
                ))}
            </div>

            {showCreate && (
                <form onSubmit={submit} style={{ background: "#fff", border: "1px solid #cbd5e1", borderRadius: 10, padding: 18, marginBottom: 18, display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(210px, 1fr))", gap: 12 }}>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Linked Quote / Invoice (optional)
                        <select value={form.document_id} onChange={(e) => {
                            const doc = data.lookups.documents.find((d) => String(d.id) === e.target.value);
                            setForm({ ...form, document_id: e.target.value, title: doc ? `Acceptance of ${doc.number}` : form.title, signer_name: doc ? doc.party_name : form.signer_name });
                        }} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }}>
                            <option value="">Standalone agreement / contract</option>
                            {data.lookups.documents.map((d) => <option key={d.id} value={d.id}>{d.number} · {d.party_name}</option>)}
                        </select>
                    </label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Document Title *<input required value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Signer Name *<input required value={form.signer_name} onChange={(e) => setForm({ ...form, signer_name: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <label style={{ fontSize: 12, fontWeight: 600 }}>Signer Email<input type="email" value={form.signer_email} onChange={(e) => setForm({ ...form, signer_email: e.target.value })} style={{ width: "100%", padding: 8, border: "1px solid #cbd5e1", borderRadius: 6, marginTop: 4 }} /></label>
                    <div style={{ gridColumn: "1 / -1", display: "flex", gap: 8 }}>
                        <button type="submit" style={{ padding: "8px 16px", borderRadius: 7, border: 0, background: "#0f766e", color: "#fff", fontWeight: 600, cursor: "pointer" }}>Create Signing Link</button>
                        <button type="button" onClick={() => setShowCreate(false)} style={{ padding: "8px 14px", borderRadius: 7, border: "1px solid #cbd5e1", background: "#fff", cursor: "pointer" }}>Cancel</button>
                    </div>
                </form>
            )}

            <div style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 10, overflow: "hidden" }}>
                <table style={{ width: "100%", borderCollapse: "collapse", fontSize: 13 }}>
                    <thead>
                        <tr style={{ background: "#f8fafc", borderBottom: "1px solid #e2e8f0" }}>
                            {["Title / Linked Doc", "Signer", "Status", "Signed Date", "Signing Link"].map((h, i) => (
                                <th key={h} style={{ padding: "11px 14px", textAlign: i === 4 ? "right" : "left", fontSize: 11, fontWeight: 600, textTransform: "uppercase", color: "#64748b" }}>{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {data.signatures.map((s) => (
                            <tr key={s.id} style={{ borderBottom: "1px solid #f1f5f9" }}>
                                <td style={{ padding: "13px 14px" }}><strong>{s.title}</strong>{s.document && <div style={{ fontSize: 11.5, color: "#0f766e" }}>Linked: {s.document.number}</div>}</td>
                                <td style={{ padding: "13px 14px" }}>{s.signer_name}{s.signer_email && <div style={{ fontSize: 11.5, color: "#64748b" }}>{s.signer_email}</div>}</td>
                                <td style={{ padding: "13px 14px" }}>
                                    <span style={{ padding: "3px 10px", borderRadius: 999, fontSize: 11.5, fontWeight: 600, background: s.status === "signed" ? "#dcfce7" : s.status === "declined" ? "#fee2e2" : "#fef3c7", color: s.status === "signed" ? "#15803d" : s.status === "declined" ? "#b91c1c" : "#b45309", textTransform: "capitalize" }}>{s.status}</span>
                                </td>
                                <td style={{ padding: "13px 14px" }}>{s.signed_at ? new Date(s.signed_at).toLocaleDateString() : "—"}</td>
                                <td style={{ padding: "13px 14px", textAlign: "right", whiteSpace: "nowrap" }}>
                                    <button type="button" onClick={() => { void navigator.clipboard.writeText(s.signing_url); setCopiedId(s.id); setTimeout(() => setCopiedId(null), 1800); }} style={{ display: "inline-flex", alignItems: "center", gap: 5, padding: "5px 10px", borderRadius: 6, border: "1px solid #cbd5e1", background: "#fff", fontSize: 12, fontWeight: 600, cursor: "pointer", marginRight: 6 }}>
                                        <Copy size={13} /> {copiedId === s.id ? "Copied" : "Copy Link"}
                                    </button>
                                    <a href={s.signing_url} target="_blank" rel="noreferrer" style={{ display: "inline-flex", alignItems: "center", gap: 5, padding: "5px 10px", borderRadius: 6, border: "1px solid #0f766e", background: "#0f766e", color: "#fff", fontSize: 12, fontWeight: 600, textDecoration: "none" }}>
                                        <ExternalLink size={13} /> Open
                                    </a>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {data.signatures.length === 0 && (
                    <div style={{ textAlign: "center", padding: 36, color: "#64748b" }}>
                        <PenTool size={28} style={{ margin: "0 auto 8px", opacity: 0.4 }} />
                        <div>No signature requests yet. Create one to send a secure signing link to your customer.</div>
                    </div>
                )}
            </div>
        </div>
    );
}
