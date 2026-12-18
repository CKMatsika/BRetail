import React, { useState } from "react";
import { AlertTriangle, BookOpen, FileText, RefreshCw, Save, Sparkles, Trash2, Upload } from "lucide-react";

type AiReview = {
    risk_level?: string;
    summary?: string;
    parties?: string[];
    governing_law?: string;
    key_dates?: string[];
    red_flags?: Array<{ clause: string; issue: string; severity: string }>;
    missing_clauses?: string[];
    suggested_redlines?: Array<{ clause: string; proposed_wording: string }>;
    zimbabwe_law_notes?: string;
};

export type LegalAiData = {
    active_matter_id: number | null;
    matters: Array<{ id: number; matter_number: string; title: string; practice_area: string; client_name: string }>;
    workflows: Record<string, string>;
    vault_documents: Array<{ id: number; matter_id: number; title: string; document_type: string; file_name: string | null; ai_review: AiReview | null; reviewed_at: string | null }>;
    ai_drafts: Array<{ id: number; matter_id: number | null; workflow_type: string; title: string; content: string; model_used: string; status: string; created_at: string }>;
    ai_configured: boolean;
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

export default function LegalAiHub({ initialData, canManage }: { initialData?: LegalAiData | null; canManage: boolean }) {
    const [data, setData] = useState<LegalAiData | null>(initialData ?? null);
    const [tab, setTab] = useState<"vault" | "drafting">("vault");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [selectedDocId, setSelectedDocId] = useState<number | null>(initialData?.vault_documents?.[0]?.id ?? null);
    const [selectedDraftId, setSelectedDraftId] = useState<number | null>(initialData?.ai_drafts?.[0]?.id ?? null);
    const [draftEditContent, setDraftEditContent] = useState<string | null>(null);

    const [uploadForm, setUploadForm] = useState<{ title: string; document_type: string; pasted_text: string; file: File | null }>({
        title: "",
        document_type: "contract",
        pasted_text: "",
        file: null,
    });

    const [draftForm, setDraftForm] = useState({
        workflow_type: "letter_of_demand",
        title: "",
        prompt: "",
    });

    const reload = async (matterId?: number | null) => {
        const mid = matterId ?? data?.active_matter_id;
        setBusy(true);
        setError(null);
        try {
            const fresh = await apiJson(`/legal/ai/data${mid ? `?matter_id=${mid}` : ""}`);
            setData(fresh);
        } catch (e: any) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <div className="panel"><button className="primary" onClick={() => reload()}>Load Betterlink Legal AI</button></div>;
    const mid = data.active_matter_id;
    const activeDoc = data.vault_documents.find((d) => d.id === selectedDocId) ?? data.vault_documents[0] ?? null;
    const activeDraft = data.ai_drafts.find((d) => d.id === selectedDraftId) ?? data.ai_drafts[0] ?? null;
    const currentDraftText = draftEditContent !== null ? draftEditContent : (activeDraft?.content ?? "");

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
            <div className="panel" style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "center", gap: 12 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#145e4b" }}>
                        BETTERLINK LEGAL AI · MATTER VAULT &amp; DRAFTING ASSISTANT ({data.ai_configured ? "MISTRAL AI ACTIVE" : "TEMPLATE MODE"})
                    </div>
                    <h2 style={{ margin: "4px 0 2px" }}>Matter Vault, Contract Redlining &amp; Legal Drafting Studio</h2>
                    <p className="muted" style={{ margin: 0 }}>Upload contracts, deeds &amp; pleadings (with OCR), run automated Zimbabwe-law risk &amp; redline reviews, and draft &amp; edit legal instruments grounded in your Matter Vault.</p>
                </div>
                <div style={{ display: "flex", gap: 8 }}>
                    {data.matters.length > 0 && (
                        <select value={mid ?? ""} onChange={(e) => reload(Number(e.target.value))}>
                            {data.matters.map((m) => <option key={m.id} value={m.id}>{m.matter_number} · {m.title}</option>)}
                        </select>
                    )}
                    <button className="secondary" disabled={busy} onClick={() => reload()}><RefreshCw size={14} /> Refresh</button>
                </div>
            </div>

            {notice && <div className="panel" style={{ background: "#ecfdf5", borderColor: "#6ee7b7", color: "#065f46" }}>{notice}</div>}
            {error && <div className="panel" style={{ background: "#fef2f2", borderColor: "#fca5a5", color: "#991b1b" }}>{error}</div>}

            <div className="erp-tabs" role="tablist">
                <button type="button" className={tab === "vault" ? "primary" : "secondary"} onClick={() => setTab("vault")} style={{ display: "inline-flex", alignItems: "center", gap: 6 }}>
                    <FileText size={15} /> Matter Vault &amp; Contract Review ({data.vault_documents.length})
                </button>
                <button type="button" className={tab === "drafting" ? "primary" : "secondary"} onClick={() => setTab("drafting")} style={{ display: "inline-flex", alignItems: "center", gap: 6 }}>
                    <BookOpen size={15} /> AI Drafting &amp; Research Studio ({data.ai_drafts.length})
                </button>
            </div>

            {tab === "vault" && (
                <div style={{ display: "grid", gridTemplateColumns: "minmax(280px, 340px) 1fr", gap: 16, alignItems: "start" }}>
                    <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                        {canManage && mid && (
                            <form className="panel" onSubmit={async (e) => {
                                e.preventDefault();
                                setBusy(true);
                                setError(null);
                                setNotice(null);
                                try {
                                    const fd = new FormData();
                                    fd.append("matter_id", String(mid));
                                    fd.append("title", uploadForm.title);
                                    fd.append("document_type", uploadForm.document_type);
                                    if (uploadForm.pasted_text) fd.append("pasted_text", uploadForm.pasted_text);
                                    if (uploadForm.file) fd.append("file", uploadForm.file);
                                    const res = await fetch("/legal/ai/vault", {
                                        method: "POST",
                                        headers: { Accept: "application/json", "X-XSRF-TOKEN": csrf() },
                                        credentials: "same-origin",
                                        body: fd,
                                    });
                                    const json = await res.json();
                                    if (!res.ok) throw new Error(json.message || "Upload failed");
                                    setNotice(json.message);
                                    setSelectedDocId(json.document?.id ?? null);
                                    setUploadForm({ title: "", document_type: "contract", pasted_text: "", file: null });
                                    await reload();
                                } catch (err: any) {
                                    setError(err.message);
                                } finally {
                                    setBusy(false);
                                }
                            }}>
                                <h3 style={{ marginTop: 0, display: "flex", alignItems: "center", gap: 6 }}><Upload size={16} /> Add to Matter Vault</h3>
                                <label className="field">Title<input required value={uploadForm.title} onChange={(e) => setUploadForm({ ...uploadForm, title: e.target.value })} placeholder="e.g. Commercial Lease Agreement" /></label>
                                <label className="field">Document Type
                                    <select value={uploadForm.document_type} onChange={(e) => setUploadForm({ ...uploadForm, document_type: e.target.value })}>
                                        <option value="contract">Contract / Agreement</option>
                                        <option value="pleading">Pleading / Summons</option>
                                        <option value="deed">Title Deed / Conveyancing</option>
                                        <option value="affidavit">Affidavit</option>
                                        <option value="correspondence">Correspondence</option>
                                        <option value="opinion">Legal Opinion</option>
                                    </select>
                                </label>
                                <label className="field">Upload PDF / Image (OCR)<input type="file" accept=".pdf,.png,.jpg,.jpeg,.txt" onChange={(e) => setUploadForm({ ...uploadForm, file: e.target.files?.[0] ?? null })} /></label>
                                <label className="field">Or Paste Clause / Contract Text<textarea rows={3} value={uploadForm.pasted_text} onChange={(e) => setUploadForm({ ...uploadForm, pasted_text: e.target.value })} placeholder="Optional: paste text directly for instant AI review..." /></label>
                                <button className="primary" type="submit" disabled={busy} style={{ width: "100%" }}>Upload to Vault</button>
                            </form>
                        )}

                        <div className="panel">
                            <h3 style={{ marginTop: 0 }}>Vault Documents</h3>
                            <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
                                {data.vault_documents.map((d) => (
                                    <button key={d.id} type="button" className={activeDoc?.id === d.id ? "primary" : "secondary"} onClick={() => setSelectedDocId(d.id)} style={{ textAlign: "left" }}>
                                        <strong>{d.title}</strong>
                                        <small style={{ display: "block", opacity: 0.85 }}>{d.document_type.toUpperCase()} {d.ai_review?.risk_level ? `· RISK: ${d.ai_review.risk_level.toUpperCase()}` : "· Pending AI Review"}</small>
                                    </button>
                                ))}
                                {data.vault_documents.length === 0 && <p className="muted">Upload a contract, deed, or pleading to run AI legal review.</p>}
                            </div>
                        </div>
                    </div>

                    <div className="panel">
                        {!activeDoc ? (
                            <p className="muted">Select a Vault document to run automated risk analysis, red-flag detection, and suggested redlines.</p>
                        ) : (
                            <div style={{ display: "flex", flexDirection: "column", gap: 14 }}>
                                <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8 }}>
                                    <div>
                                        <h3 style={{ margin: 0 }}>{activeDoc.title}</h3>
                                        <small className="muted">{activeDoc.document_type.toUpperCase()} {activeDoc.file_name ? `· ${activeDoc.file_name}` : ""}</small>
                                    </div>
                                    {canManage && (
                                        <div style={{ display: "flex", gap: 6 }}>
                                            <button
                                                type="button"
                                                className="primary"
                                                disabled={busy}
                                                onClick={async () => {
                                                    setBusy(true);
                                                    setError(null);
                                                    try {
                                                        const r = await apiJson(`/legal/ai/vault/${activeDoc.id}/review`, "POST");
                                                        setNotice(r.message);
                                                        await reload();
                                                    } catch (e: any) { setError(e.message); } finally { setBusy(false); }
                                                }}
                                            >
                                                <Sparkles size={15} /> Run AI Contract &amp; Risk Review
                                            </button>
                                            <button
                                                type="button"
                                                className="secondary"
                                                style={{ color: "#b91c1c" }}
                                                disabled={busy}
                                                onClick={async () => {
                                                    if (!confirm("Delete this document from the Matter Vault?")) return;
                                                    setBusy(true);
                                                    try {
                                                        const r = await apiJson(`/legal/ai/vault/${activeDoc.id}`, "DELETE");
                                                        setNotice(r.message);
                                                        setSelectedDocId(null);
                                                        await reload();
                                                    } catch (e: any) { setError(e.message); } finally { setBusy(false); }
                                                }}
                                            >
                                                <Trash2 size={14} />
                                            </button>
                                        </div>
                                    )}
                                </div>

                                {!activeDoc.ai_review ? (
                                    <p className="muted">Click <strong>Run AI Contract &amp; Risk Review</strong> to extract parties, governing law, key dates, red-flag clauses, missing protections, and Zimbabwe-law redlines.</p>
                                ) : (
                                    <>
                                        <div style={{ padding: 12, borderRadius: 8, background: activeDoc.ai_review.risk_level === "high" ? "#fef2f2" : activeDoc.ai_review.risk_level === "medium" ? "#fffbeb" : "#ecfdf5", border: "1px solid #cbd5e1" }}>
                                            <strong>OVERALL RISK: {(activeDoc.ai_review.risk_level || "medium").toUpperCase()}</strong>
                                            <p style={{ margin: "6px 0 0", fontSize: 13 }}>{activeDoc.ai_review.summary}</p>
                                        </div>

                                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(200px, 1fr))", gap: 10 }}>
                                            <div style={{ background: "#f8fafc", padding: 10, borderRadius: 8 }}>
                                                <small className="muted">PARTIES</small>
                                                <div style={{ fontSize: 13 }}>{(activeDoc.ai_review.parties ?? []).join(" · ") || "—"}</div>
                                            </div>
                                            <div style={{ background: "#f8fafc", padding: 10, borderRadius: 8 }}>
                                                <small className="muted">GOVERNING LAW</small>
                                                <div style={{ fontSize: 13 }}>{activeDoc.ai_review.governing_law || "—"}</div>
                                            </div>
                                        </div>

                                        {(activeDoc.ai_review.red_flags?.length ?? 0) > 0 && (
                                            <div>
                                                <h4 style={{ margin: "0 0 6px", display: "flex", alignItems: "center", gap: 6, color: "#b91c1c" }}><AlertTriangle size={15} /> Red-Flag Clauses</h4>
                                                {activeDoc.ai_review.red_flags!.map((rf, i) => (
                                                    <div key={i} style={{ padding: 8, borderLeft: "3px solid #dc2626", background: "#fef2f2", marginBottom: 6, fontSize: 13 }}>
                                                        <strong>{rf.clause}:</strong> {rf.issue}
                                                    </div>
                                                ))}
                                            </div>
                                        )}

                                        {(activeDoc.ai_review.suggested_redlines?.length ?? 0) > 0 && (
                                            <div>
                                                <h4 style={{ margin: "0 0 6px", color: "#145e4b" }}>Suggested Redline Wording</h4>
                                                {activeDoc.ai_review.suggested_redlines!.map((rl, i) => (
                                                    <div key={i} style={{ padding: 8, borderLeft: "3px solid #145e4b", background: "#f0fdf4", marginBottom: 6, fontSize: 13 }}>
                                                        <strong>{rl.clause}:</strong> {rl.proposed_wording}
                                                    </div>
                                                ))}
                                            </div>
                                        )}

                                        {activeDoc.ai_review.zimbabwe_law_notes && (
                                            <div style={{ padding: 10, borderRadius: 8, background: "#f8fafc", fontSize: 13 }}>
                                                <strong>Zimbabwe Law &amp; Statutory Notes:</strong> {activeDoc.ai_review.zimbabwe_law_notes}
                                            </div>
                                        )}
                                    </>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {tab === "drafting" && (
                <div style={{ display: "grid", gridTemplateColumns: "minmax(290px, 380px) 1fr", gap: 16, alignItems: "start" }}>
                    <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                        {canManage && (
                            <form className="panel" onSubmit={async (e) => {
                                e.preventDefault();
                                setBusy(true);
                                setError(null);
                                setNotice(null);
                                try {
                                    const r = await apiJson("/legal/ai/drafts", "POST", { ...draftForm, matter_id: mid });
                                    setNotice(r.message);
                                    setSelectedDraftId(r.draft?.id ?? null);
                                    setDraftEditContent(null);
                                    setDraftForm({ ...draftForm, title: "", prompt: "" });
                                    await reload();
                                } catch (err: any) { setError(err.message); } finally { setBusy(false); }
                            }}>
                                <h3 style={{ marginTop: 0, display: "flex", alignItems: "center", gap: 6 }}><Sparkles size={16} /> Legal AI Drafting Studio</h3>
                                <label className="field">Legal Workflow
                                    <select value={draftForm.workflow_type} onChange={(e) => setDraftForm({ ...draftForm, workflow_type: e.target.value })}>
                                        {Object.entries(data.workflows).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                                    </select>
                                </label>
                                <label className="field">Draft Title<input value={draftForm.title} onChange={(e) => setDraftForm({ ...draftForm, title: e.target.value })} placeholder="e.g. Final Letter of Demand — USD 18,500" /></label>
                                <label className="field">Instructions &amp; Key Facts<textarea rows={4} required value={draftForm.prompt} onChange={(e) => setDraftForm({ ...draftForm, prompt: e.target.value })} placeholder="Describe the facts, relief sought, dates, amounts, and clauses needed..." /></label>
                                <button className="primary" type="submit" disabled={busy} style={{ width: "100%" }}>Generate Legal Draft</button>
                            </form>
                        )}
                        <div className="panel">
                            <h3 style={{ marginTop: 0 }}>Saved Legal Drafts</h3>
                            <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
                                {data.ai_drafts.map((dr) => (
                                    <button key={dr.id} type="button" className={activeDraft?.id === dr.id ? "primary" : "secondary"} onClick={() => { setSelectedDraftId(dr.id); setDraftEditContent(null); }} style={{ textAlign: "left" }}>
                                        <strong>{dr.title}</strong>
                                        <small style={{ display: "block", opacity: 0.85 }}>{dr.status.replace("_", " ").toUpperCase()} · {dr.model_used}</small>
                                    </button>
                                ))}
                                {data.ai_drafts.length === 0 && <p className="muted">No drafts generated yet.</p>}
                            </div>
                        </div>
                    </div>

                    <div className="panel">
                        {!activeDraft ? (
                            <p className="muted">Select or generate a legal draft to edit, review, and approve.</p>
                        ) : (
                            <div style={{ display: "flex", flexDirection: "column", gap: 10 }}>
                                <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8 }}>
                                    <div>
                                        <h3 style={{ margin: 0 }}>{activeDraft.title}</h3>
                                        <small className="muted">Engine: {activeDraft.model_used} · Governance: Partner Review Required</small>
                                    </div>
                                    {canManage && (
                                        <div style={{ display: "flex", gap: 6, alignItems: "center" }}>
                                            <select value={activeDraft.status} onChange={async (e) => {
                                                setBusy(true);
                                                try {
                                                    const r = await apiJson(`/legal/ai/drafts/${activeDraft.id}`, "PATCH", { status: e.target.value });
                                                    setNotice(r.message);
                                                    await reload();
                                                } catch (err: any) { setError(err.message); } finally { setBusy(false); }
                                            }}>
                                                <option value="draft">Draft</option>
                                                <option value="partner_reviewed">Partner Reviewed</option>
                                                <option value="approved">Approved for Issue</option>
                                            </select>
                                            <button type="button" className="primary" disabled={busy} onClick={async () => {
                                                setBusy(true);
                                                try {
                                                    const r = await apiJson(`/legal/ai/drafts/${activeDraft.id}`, "PATCH", { content: currentDraftText });
                                                    setNotice(r.message);
                                                    setDraftEditContent(null);
                                                    await reload();
                                                } catch (err: any) { setError(err.message); } finally { setBusy(false); }
                                            }}><Save size={14} /> Save Edits</button>
                                            <button type="button" className="secondary" style={{ color: "#b91c1c" }} disabled={busy} onClick={async () => {
                                                if (!confirm("Delete this legal draft?")) return;
                                                setBusy(true);
                                                try {
                                                    const r = await apiJson(`/legal/ai/drafts/${activeDraft.id}`, "DELETE");
                                                    setNotice(r.message);
                                                    setSelectedDraftId(null);
                                                    setDraftEditContent(null);
                                                    await reload();
                                                } catch (err: any) { setError(err.message); } finally { setBusy(false); }
                                            }}><Trash2 size={14} /></button>
                                        </div>
                                    )}
                                </div>
                                <textarea
                                    rows={18}
                                    value={currentDraftText}
                                    readOnly={!canManage}
                                    onChange={(e) => setDraftEditContent(e.target.value)}
                                    style={{ width: "100%", fontFamily: "inherit", background: "#f8fafc", padding: 14, borderRadius: 8, border: "1px solid #e2e8f0", fontSize: 13, lineHeight: 1.55 }}
                                />
                            </div>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
