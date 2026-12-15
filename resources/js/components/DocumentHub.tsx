import React, { useMemo, useRef, useState } from "react";
import axios from "axios";
import {
    AlertCircle,
    ArrowRight,
    Camera,
    CheckCircle2,
    Copy,
    Download,
    ExternalLink,
    Eye,
    FileCheck2,
    FileText,
    FolderArchive,
    Loader2,
    QrCode,
    RefreshCw,
    Search,
    Sparkles,
    Trash2,
    Upload,
    X,
    XCircle,
} from "lucide-react";
import DocumentPreviewModal, { PreviewTarget } from "./DocumentPreviewModal";

export interface ManagedDocumentItem {
    id: number;
    source: string;
    original_filename: string;
    mime_type: string | null;
    file_size_bytes: number;
    detected_type: string;
    confidence_score: string | number;
    title: string;
    document_number: string | null;
    counterparty_name: string | null;
    document_date: string | null;
    due_date: string | null;
    currency: string;
    subtotal: string | null;
    tax_amount: string | null;
    total_amount: string | null;
    extracted_data: {
        summary?: string;
        procurement_category?: string;
        compliance_category?: string;
        compliance_type_key?: string;
        classifier?: string;
        line_items?: { description?: string; quantity?: number; unit_cost?: number }[];
    } | null;
    status: "pending_review" | "processed" | "archived" | "rejected";
    target_module: string | null;
    linked_type: string | null;
    linked_id: number | null;
    linked_reference: string | null;
    processing_notes: string | null;
    created_at: string;
    processed_at: string | null;
    uploader?: { id: number; name: string } | null;
    processor?: { id: number; name: string } | null;
}

export interface DocumentHubData {
    documents: ManagedDocumentItem[];
    stats: {
        pending_review: number;
        processed: number;
        archived: number;
        rejected: number;
        total: number;
    };
    types: Record<string, { label: string; target_module: string; description: string }>;
    enabled_modules: string[];
    lookups: {
        suppliers: { id: number; code: string; name: string; terms_days: number }[];
        warehouses: { id: number; branch_id: number; name: string }[];
        branches: { id: number; name: string }[];
        cash_accounts: { id: number; code: string; name: string }[];
        expense_accounts: { id: number; code: string; name: string; type: string; report_group: string }[];
        today: string;
    };
    mobile_upload_url: string;
}

const formatMoney = (value?: string | number | null): string => {
    if (value == null || value === "") return "—";
    const n = Number(value);
    if (!Number.isFinite(n)) return String(value);
    return n.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

const formatDate = (iso?: string | null): string => {
    if (!iso) return "—";
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso);
    if (!m) return iso;
    const months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
    return `${m[3]} ${months[Number(m[2]) - 1] ?? m[2]} ${m[1]}`;
};

const typeBadgeStyle = (type: string) => {
    switch (type) {
        case "supplier_invoice":
            return { bg: "#eff6ff", color: "#1d4ed8", border: "#bfdbfe" };
        case "expense_receipt":
            return { bg: "#fef3c7", color: "#b45309", border: "#fde68a" };
        case "tender_rfp":
            return { bg: "#f3e8ff", color: "#7e22ce", border: "#e9d5ff" };
        case "compliance_certificate":
            return { bg: "#ecfdf5", color: "#047857", border: "#a7f3d0" };
        default:
            return { bg: "#f1f5f9", color: "#475569", border: "#cbd5e1" };
    }
};

const statusBadgeStyle = (status: string) => {
    switch (status) {
        case "pending_review":
            return { label: "Needs review", bg: "#fef3c7", color: "#b45309" };
        case "processed":
            return { label: "Processed", bg: "#dcfce7", color: "#15803d" };
        case "archived":
            return { label: "Archived", bg: "#e0f2fe", color: "#0369a1" };
        case "rejected":
            return { label: "Rejected", bg: "#fee2e2", color: "#b91c1c" };
        default:
            return { label: status, bg: "#f1f5f9", color: "#475569" };
    }
};

export default function DocumentHub({
    initialData,
    canUpload,
    canProcess,
}: {
    initialData?: DocumentHubData;
    canUpload: boolean;
    canProcess: boolean;
}) {
    const [data, setData] = useState<DocumentHubData>(
        initialData ?? {
            documents: [],
            stats: { pending_review: 0, processed: 0, archived: 0, rejected: 0, total: 0 },
            types: {},
            enabled_modules: [],
            lookups: {
                suppliers: [],
                warehouses: [],
                branches: [],
                cash_accounts: [],
                expense_accounts: [],
                today: new Date().toISOString().slice(0, 10),
            },
            mobile_upload_url: "",
        },
    );

    const [statusFilter, setStatusFilter] = useState<string>("all");
    const [typeFilter, setTypeFilter] = useState<string>("all");
    const [search, setSearch] = useState("");
    const [uploading, setUploading] = useState(false);
    const [refreshing, setRefreshing] = useState(false);
    const [dragActive, setDragActive] = useState(false);
    const [notice, setNotice] = useState<{ kind: "success" | "error"; text: string } | null>(null);
    const [showQrModal, setShowQrModal] = useState(false);
    const [copiedQr, setCopiedQr] = useState(false);

    // Split-screen review drawer state
    const [reviewDoc, setReviewDoc] = useState<ManagedDocumentItem | null>(null);
    const [previewDoc, setPreviewDoc] = useState<PreviewTarget | null>(null);
    const [form, setForm] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const cameraInputRef = useRef<HTMLInputElement | null>(null);

    const reload = async () => {
        setRefreshing(true);
        try {
            const res = await axios.get("/documents/data");
            setData(res.data.data);
        } catch {
            // ignore
        } finally {
            setRefreshing(false);
        }
    };

    const openReview = (doc: ManagedDocumentItem) => {
        const matchedSupplier = data.lookups.suppliers.find(
            (s) =>
                doc.counterparty_name &&
                s.name.toLowerCase().includes(doc.counterparty_name.toLowerCase().slice(0, 8)),
        );
        const defaultExpense =
            data.lookups.expense_accounts.find((a) => a.type === "expense") ??
            data.lookups.expense_accounts[0];
        const defaultDate = doc.document_date || data.lookups.today;

        setReviewDoc(doc);
        setForm({
            detected_type: doc.detected_type || "general",
            title: doc.title || "",
            document_number: doc.document_number || "",
            counterparty_name: doc.counterparty_name || "",
            document_date: defaultDate,
            due_date: doc.due_date || defaultDate,
            currency: doc.currency || "USD",
            total_amount: doc.total_amount ? String(Number(doc.total_amount)) : "",
            tax_rate: "0",
            supplier_id: matchedSupplier
                ? String(matchedSupplier.id)
                : String(data.lookups.suppliers[0]?.id ?? ""),
            warehouse_id: String(data.lookups.warehouses[0]?.id ?? ""),
            branch_id: String(data.lookups.branches[0]?.id ?? ""),
            cash_account_id: String(data.lookups.cash_accounts[0]?.id ?? ""),
            expense_account_id: defaultExpense ? String(defaultExpense.id) : "",
            procurement_category: doc.extracted_data?.procurement_category || "goods",
            compliance_category: doc.extracted_data?.compliance_category || "statutory",
            compliance_type_key: doc.extracted_data?.compliance_type_key || "zimra_tax_clearance",
            processing_notes: doc.processing_notes || doc.extracted_data?.summary || "",
        });
    };

    const handleUploadFiles = async (files: FileList | null, source: "upload" | "camera") => {
        if (!files || files.length === 0) return;
        setUploading(true);
        setNotice(null);
        try {
            const fd = new FormData();
            fd.append("source", source);
            Array.from(files).forEach((f) => fd.append("files[]", f));
            const res = await axios.post("/documents/upload", fd, {
                headers: { "Content-Type": "multipart/form-data" },
            });
            setData(res.data.data);
            setNotice({ kind: "success", text: res.data.message || "Document uploaded and identified." });
            if (res.data.document) {
                openReview(res.data.document);
            }
        } catch (err: any) {
            const msg =
                err.response?.data?.message ||
                Object.values(err.response?.data?.errors ?? {}).flat().join(" ") ||
                "Upload failed.";
            setNotice({ kind: "error", text: msg });
        } finally {
            setUploading(false);
            if (fileInputRef.current) fileInputRef.current.value = "";
            if (cameraInputRef.current) cameraInputRef.current.value = "";
        }
    };

    const handleApproveAndPost = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!reviewDoc) return;
        setProcessing(true);
        setNotice(null);
        try {
            const res = await axios.post(`/documents/${reviewDoc.id}/process`, form);
            setData(res.data.data);
            setReviewDoc(null);
            setNotice({ kind: "success", text: res.data.message || "Document processed successfully." });
        } catch (err: any) {
            const msg =
                Object.values(err.response?.data?.errors ?? {}).flat().join(" ") ||
                err.response?.data?.message ||
                "Failed to process document.";
            setNotice({ kind: "error", text: msg });
        } finally {
            setProcessing(false);
        }
    };

    const handleReject = async () => {
        if (!reviewDoc) return;
        setProcessing(true);
        try {
            const res = await axios.post(`/documents/${reviewDoc.id}/reject`, {
                reason: form.processing_notes || "Rejected during review",
            });
            setData(res.data.data);
            setReviewDoc(null);
            setNotice({ kind: "success", text: res.data.message });
        } catch (err: any) {
            setNotice({ kind: "error", text: err.response?.data?.message || "Failed to reject document." });
        } finally {
            setProcessing(false);
        }
    };

    const handleDelete = async (doc: ManagedDocumentItem) => {
        if (!window.confirm(`Delete "${doc.title}"?`)) return;
        try {
            const res = await axios.delete(`/documents/${doc.id}`);
            setData(res.data.data);
            if (reviewDoc?.id === doc.id) setReviewDoc(null);
            setNotice({ kind: "success", text: "Document deleted." });
        } catch (err: any) {
            setNotice({ kind: "error", text: err.response?.data?.message || "Cannot delete document." });
        }
    };

    const filteredDocs = useMemo(() => {
        const q = search.trim().toLowerCase();
        return data.documents.filter((doc) => {
            if (statusFilter !== "all" && doc.status !== statusFilter) return false;
            if (typeFilter !== "all" && doc.detected_type !== typeFilter) return false;
            if (!q) return true;
            return `${doc.title} ${doc.original_filename} ${doc.document_number ?? ""} ${doc.counterparty_name ?? ""}`
                .toLowerCase()
                .includes(q);
        });
    }, [data.documents, statusFilter, typeFilter, search]);

    const selectedTypeMeta = data.types[form.detected_type] ?? {
        label: form.detected_type,
        target_module: "documents",
        description: "",
    };
    const targetModuleEnabled =
        selectedTypeMeta.target_module === "documents" ||
        data.enabled_modules.includes(selectedTypeMeta.target_module);

    const qrImageUrl = data.mobile_upload_url
        ? `https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=${encodeURIComponent(data.mobile_upload_url)}`
        : "";

    return (
        <div style={{ maxWidth: 1380 }}>
            {/* Header */}
            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", flexWrap: "wrap", gap: 16, marginBottom: 20 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, letterSpacing: "0.08em", textTransform: "uppercase", color: "#0f766e" }}>
                        AI Document Intake & Vault
                    </div>
                    <h2 style={{ margin: "4px 0 6px", fontSize: 26, fontWeight: 700, color: "#0f172a", letterSpacing: "-0.02em" }}>
                        Document Management
                    </h2>
                    <p style={{ margin: 0, fontSize: 13.5, color: "#64748b" }}>
                        Scan from camera, phone QR, or upload PDFs. Betterlink One identifies each document and routes it into Accounting, Purchasing, Tenders, or Compliance once approved.
                    </p>
                </div>

                <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
                    {canUpload && (
                        <>
                            <input
                                ref={fileInputRef}
                                type="file"
                                multiple
                                accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt"
                                style={{ display: "none" }}
                                onChange={(e) => void handleUploadFiles(e.target.files, "upload")}
                            />
                            <input
                                ref={cameraInputRef}
                                type="file"
                                accept="image/*"
                                capture="environment"
                                style={{ display: "none" }}
                                onChange={(e) => void handleUploadFiles(e.target.files, "camera")}
                            />
                            <button
                                type="button"
                                disabled={uploading}
                                onClick={() => fileInputRef.current?.click()}
                                style={{
                                    display: "inline-flex",
                                    alignItems: "center",
                                    gap: 7,
                                    padding: "9px 16px",
                                    borderRadius: 8,
                                    border: "1px solid #0f766e",
                                    background: "#0f766e",
                                    color: "#fff",
                                    fontWeight: 600,
                                    fontSize: 13,
                                    cursor: "pointer",
                                }}
                            >
                                {uploading ? <Loader2 size={15} className="animate-spin" /> : <Upload size={15} />}
                                {uploading ? "Scanning…" : "Upload PDF / Image"}
                            </button>
                            <button
                                type="button"
                                disabled={uploading}
                                onClick={() => cameraInputRef.current?.click()}
                                style={{
                                    display: "inline-flex",
                                    alignItems: "center",
                                    gap: 7,
                                    padding: "9px 14px",
                                    borderRadius: 8,
                                    border: "1px solid #cbd5e1",
                                    background: "#fff",
                                    color: "#0f172a",
                                    fontWeight: 600,
                                    fontSize: 13,
                                    cursor: "pointer",
                                }}
                            >
                                <Camera size={15} />
                                Take Photo
                            </button>
                            <button
                                type="button"
                                onClick={() => setShowQrModal(true)}
                                style={{
                                    display: "inline-flex",
                                    alignItems: "center",
                                    gap: 7,
                                    padding: "9px 14px",
                                    borderRadius: 8,
                                    border: "1px solid #cbd5e1",
                                    background: "#fff",
                                    color: "#0f172a",
                                    fontWeight: 600,
                                    fontSize: 13,
                                    cursor: "pointer",
                                }}
                            >
                                <QrCode size={15} />
                                Scan from Phone
                            </button>
                        </>
                    )}
                    <button
                        type="button"
                        onClick={() => void reload()}
                        disabled={refreshing}
                        title="Refresh inbox"
                        style={{
                            display: "inline-flex",
                            alignItems: "center",
                            justifyContent: "center",
                            width: 38,
                            height: 38,
                            borderRadius: 8,
                            border: "1px solid #e2e8f0",
                            background: "#fff",
                            color: "#475569",
                            cursor: "pointer",
                        }}
                    >
                        <RefreshCw size={15} />
                    </button>
                </div>
            </div>

            {notice && (
                <div
                    style={{
                        marginBottom: 16,
                        padding: "12px 16px",
                        borderRadius: 8,
                        border: `1px solid ${notice.kind === "success" ? "#a7f3d0" : "#fecaca"}`,
                        background: notice.kind === "success" ? "#ecfdf5" : "#fef2f2",
                        color: notice.kind === "success" ? "#065f46" : "#991b1b",
                        fontSize: 13,
                        fontWeight: 500,
                        display: "flex",
                        alignItems: "center",
                        justifyContent: "space-between",
                        gap: 12,
                    }}
                >
                    <span style={{ display: "inline-flex", alignItems: "center", gap: 8 }}>
                        {notice.kind === "success" ? <CheckCircle2 size={16} /> : <AlertCircle size={16} />}
                        {notice.text}
                    </span>
                    <button type="button" onClick={() => setNotice(null)} style={{ background: "none", border: 0, cursor: "pointer", color: "inherit" }}>
                        <X size={15} />
                    </button>
                </div>
            )}

            {/* Drag & Drop Capture Strip */}
            {canUpload && (
                <div
                    onDragOver={(e) => {
                        e.preventDefault();
                        setDragActive(true);
                    }}
                    onDragLeave={() => setDragActive(false)}
                    onDrop={(e) => {
                        e.preventDefault();
                        setDragActive(false);
                        void handleUploadFiles(e.dataTransfer.files, "upload");
                    }}
                    onClick={() => fileInputRef.current?.click()}
                    style={{
                        border: `2px dashed ${dragActive ? "#0f766e" : "#cbd5e1"}`,
                        background: dragActive ? "#f0fdfa" : "#f8fafc",
                        borderRadius: 10,
                        padding: "18px 20px",
                        marginBottom: 20,
                        cursor: "pointer",
                        display: "flex",
                        alignItems: "center",
                        justifyContent: "space-between",
                        flexWrap: "wrap",
                        gap: 12,
                        transition: "all 0.15s ease",
                    }}
                >
                    <div style={{ display: "flex", alignItems: "center", gap: 12 }}>
                        <div style={{ width: 40, height: 40, borderRadius: 10, background: "#e6f4f1", color: "#0f766e", display: "grid", placeItems: "center" }}>
                            <Sparkles size={18} />
                        </div>
                        <div>
                            <div style={{ fontWeight: 600, fontSize: 13.5, color: "#0f172a" }}>
                                Drop supplier invoices, receipts, tender RFPs, or compliance certificates here
                            </div>
                            <div style={{ fontSize: 12, color: "#64748b" }}>
                                Supports PDF, JPG, PNG, WebP, DOCX (up to 25 MB) · Automatic AI identification & field extraction
                            </div>
                        </div>
                    </div>
                    <span style={{ fontSize: 12, fontWeight: 600, color: "#0f766e" }}>Click to browse →</span>
                </div>
            )}

            {/* KPI Summary Cards */}
            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))", gap: 12, marginBottom: 20 }}>
                {[
                    { label: "Pending Review", value: data.stats.pending_review, color: "#b45309", filter: "pending_review" },
                    { label: "Processed to Modules", value: data.stats.processed, color: "#15803d", filter: "processed" },
                    { label: "Archived in Vault", value: data.stats.archived, color: "#0369a1", filter: "archived" },
                    { label: "Total Documents", value: data.stats.total, color: "#0f172a", filter: "all" },
                ].map((card) => (
                    <button
                        key={card.label}
                        type="button"
                        onClick={() => setStatusFilter(card.filter)}
                        style={{
                            textAlign: "left",
                            padding: "14px 16px",
                            borderRadius: 10,
                            border: statusFilter === card.filter ? "1.5px solid #0f766e" : "1px solid #e2e8f0",
                            background: "#fff",
                            cursor: "pointer",
                        }}
                    >
                        <div style={{ fontSize: 11, fontWeight: 600, textTransform: "uppercase", letterSpacing: "0.05em", color: "#64748b" }}>
                            {card.label}
                        </div>
                        <div style={{ fontSize: 24, fontWeight: 700, color: card.color, marginTop: 4 }}>
                            {card.value}
                        </div>
                    </button>
                ))}
            </div>

            {/* Filter Toolbar */}
            <div
                style={{
                    background: "#fff",
                    border: "1px solid #e2e8f0",
                    borderRadius: 10,
                    overflow: "hidden",
                    boxShadow: "0 1px 3px rgba(15,23,42,0.04)",
                }}
            >
                <div
                    style={{
                        display: "flex",
                        flexWrap: "wrap",
                        gap: 10,
                        alignItems: "center",
                        justifyContent: "space-between",
                        padding: "12px 16px",
                        background: "#f8fafc",
                        borderBottom: "1px solid #e2e8f0",
                    }}
                >
                    <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
                        <div style={{ position: "relative" }}>
                            <Search size={14} style={{ position: "absolute", left: 10, top: "50%", transform: "translateY(-50%)", color: "#94a3b8" }} />
                            <input
                                type="text"
                                placeholder="Search title, ref #, supplier…"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                style={{
                                    padding: "7px 10px 7px 30px",
                                    borderRadius: 7,
                                    border: "1px solid #cbd5e1",
                                    fontSize: 12.5,
                                    minWidth: 220,
                                    background: "#fff",
                                }}
                            />
                        </div>
                        <select
                            value={typeFilter}
                            onChange={(e) => setTypeFilter(e.target.value)}
                            style={{ padding: "7px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 12.5, background: "#fff" }}
                        >
                            <option value="all">All document types</option>
                            {Object.entries(data.types).map(([key, meta]) => (
                                <option key={key} value={key}>
                                    {meta.label}
                                </option>
                            ))}
                        </select>
                        <select
                            value={statusFilter}
                            onChange={(e) => setStatusFilter(e.target.value)}
                            style={{ padding: "7px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 12.5, background: "#fff" }}
                        >
                            <option value="all">All statuses</option>
                            <option value="pending_review">Pending review</option>
                            <option value="processed">Processed</option>
                            <option value="archived">Archived</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>
                    <div style={{ fontSize: 12, color: "#64748b" }}>
                        Showing <strong>{filteredDocs.length}</strong> {filteredDocs.length === 1 ? "document" : "documents"}
                    </div>
                </div>

                {/* Xero-Style Table */}
                <div style={{ overflowX: "auto" }}>
                    <table style={{ width: "100%", borderCollapse: "collapse", fontSize: 13 }}>
                        <thead>
                            <tr style={{ background: "#fff", borderBottom: "1px solid #e2e8f0" }}>
                                {["Document", "Identified As", "Counterparty / Ref", "Date", "Amount", "Status", "Actions"].map((col, idx) => (
                                    <th
                                        key={col}
                                        style={{
                                            padding: "11px 14px",
                                            textAlign: idx === 4 || idx === 6 ? "right" : "left",
                                            fontSize: 11,
                                            fontWeight: 600,
                                            textTransform: "uppercase",
                                            letterSpacing: "0.05em",
                                            color: "#64748b",
                                            whiteSpace: "nowrap",
                                        }}
                                    >
                                        {col}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {filteredDocs.map((doc) => {
                                const tStyle = typeBadgeStyle(doc.detected_type);
                                const sStyle = statusBadgeStyle(doc.status);
                                const typeLabel = data.types[doc.detected_type]?.label ?? doc.detected_type;
                                return (
                                    <tr key={doc.id} style={{ borderBottom: "1px solid #f1f5f9" }}>
                                        <td style={{ padding: "13px 14px" }}>
                                            <button
                                                type="button"
                                                onClick={() => openReview(doc)}
                                                style={{
                                                    background: "none",
                                                    border: 0,
                                                    padding: 0,
                                                    color: "#0f766e",
                                                    fontWeight: 600,
                                                    fontSize: 13,
                                                    cursor: "pointer",
                                                    textAlign: "left",
                                                }}
                                            >
                                                {doc.title}
                                            </button>
                                            <div style={{ fontSize: 11.5, color: "#64748b", marginTop: 2 }}>
                                                {doc.original_filename} ·{" "}
                                                <span style={{ textTransform: "capitalize" }}>{doc.source.replace("_", " ")}</span>
                                            </div>
                                        </td>
                                        <td style={{ padding: "13px 14px", whiteSpace: "nowrap" }}>
                                            <span
                                                style={{
                                                    display: "inline-block",
                                                    padding: "3px 9px",
                                                    borderRadius: 999,
                                                    fontSize: 11.5,
                                                    fontWeight: 600,
                                                    background: tStyle.bg,
                                                    color: tStyle.color,
                                                    border: `1px solid ${tStyle.border}`,
                                                }}
                                            >
                                                {typeLabel}
                                            </span>
                                            <div style={{ fontSize: 11, color: "#64748b", marginTop: 3 }}>
                                                {Math.round(Number(doc.confidence_score || 0))}% confidence
                                            </div>
                                        </td>
                                        <td style={{ padding: "13px 14px" }}>
                                            <div style={{ fontWeight: 500, color: "#0f172a" }}>
                                                {doc.counterparty_name || "—"}
                                            </div>
                                            {doc.document_number && (
                                                <div style={{ fontSize: 11.5, color: "#64748b", marginTop: 2 }}>
                                                    Ref: {doc.document_number}
                                                </div>
                                            )}
                                        </td>
                                        <td style={{ padding: "13px 14px", whiteSpace: "nowrap", color: "#334155" }}>
                                            {formatDate(doc.document_date || doc.created_at)}
                                        </td>
                                        <td style={{ padding: "13px 14px", textAlign: "right", whiteSpace: "nowrap", fontVariantNumeric: "tabular-nums", fontWeight: 600 }}>
                                            {doc.total_amount != null ? `${doc.currency} ${formatMoney(doc.total_amount)}` : "—"}
                                        </td>
                                        <td style={{ padding: "13px 14px", whiteSpace: "nowrap" }}>
                                            <span
                                                style={{
                                                    display: "inline-block",
                                                    padding: "3px 10px",
                                                    borderRadius: 999,
                                                    fontSize: 11.5,
                                                    fontWeight: 600,
                                                    background: sStyle.bg,
                                                    color: sStyle.color,
                                                }}
                                            >
                                                {sStyle.label}
                                            </span>
                                            {doc.linked_reference && (
                                                <div style={{ fontSize: 11, color: "#0f766e", marginTop: 3, fontWeight: 500 }}>
                                                    → {doc.linked_reference}
                                                </div>
                                            )}
                                        </td>
                                        <td style={{ padding: "13px 14px", textAlign: "right", whiteSpace: "nowrap" }}>
                                            <div style={{ display: "inline-flex", gap: 6, alignItems: "center" }}>
                                                <button
                                                    type="button"
                                                    onClick={() => openReview(doc)}
                                                    style={{
                                                        padding: "6px 12px",
                                                        borderRadius: 6,
                                                        border: doc.status === "pending_review" ? "1px solid #0f766e" : "1px solid #cbd5e1",
                                                        background: doc.status === "pending_review" ? "#0f766e" : "#fff",
                                                        color: doc.status === "pending_review" ? "#fff" : "#1e293b",
                                                        fontSize: 12,
                                                        fontWeight: 600,
                                                        cursor: "pointer",
                                                    }}
                                                >
                                                    {doc.status === "pending_review" ? "Review & Post" : "Inspect"}
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setPreviewDoc({
                                                            title: doc.title,
                                                            fileName: doc.original_filename,
                                                            mimeType: doc.mime_type,
                                                            previewUrl: `/documents/${doc.id}/preview`,
                                                            downloadUrl: `/documents/${doc.id}/download`,
                                                        })
                                                    }
                                                    title="Preview in app"
                                                    style={{
                                                        display: "inline-flex",
                                                        alignItems: "center",
                                                        justifyContent: "center",
                                                        width: 30,
                                                        height: 30,
                                                        borderRadius: 6,
                                                        border: "1px solid #e2e8f0",
                                                        color: "#0f766e",
                                                        background: "#fff",
                                                        cursor: "pointer",
                                                    }}
                                                >
                                                    <Eye size={14} />
                                                </button>
                                                <a
                                                    href={`/documents/${doc.id}/download`}
                                                    title="Download original"
                                                    style={{
                                                        display: "inline-flex",
                                                        alignItems: "center",
                                                        justifyContent: "center",
                                                        width: 30,
                                                        height: 30,
                                                        borderRadius: 6,
                                                        border: "1px solid #e2e8f0",
                                                        color: "#475569",
                                                        background: "#fff",
                                                    }}
                                                >
                                                    <Download size={14} />
                                                </a>
                                                {canProcess && doc.status !== "processed" && (
                                                    <button
                                                        type="button"
                                                        onClick={() => void handleDelete(doc)}
                                                        title="Delete"
                                                        style={{
                                                            display: "inline-flex",
                                                            alignItems: "center",
                                                            justifyContent: "center",
                                                            width: 30,
                                                            height: 30,
                                                            borderRadius: 6,
                                                            border: "1px solid #fee2e2",
                                                            color: "#dc2626",
                                                            background: "#fff",
                                                            cursor: "pointer",
                                                        }}
                                                    >
                                                        <Trash2 size={14} />
                                                    </button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                    {filteredDocs.length === 0 && (
                        <div style={{ textAlign: "center", padding: "36px 20px", color: "#64748b" }}>
                            <FolderArchive size={28} style={{ margin: "0 auto 8px", opacity: 0.4 }} />
                            <div style={{ fontWeight: 600, color: "#334155" }}>No documents in this view</div>
                            <div style={{ fontSize: 12.5, marginTop: 4 }}>
                                Upload a PDF, snap a photo, or scan from your phone to start automated intake.
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Split-Screen Review & Automated Routing Modal */}
            {reviewDoc && (
                <div
                    style={{
                        position: "fixed",
                        inset: 0,
                        zIndex: 9990,
                        background: "rgba(15, 23, 42, 0.55)",
                        display: "flex",
                        alignItems: "center",
                        justifyContent: "center",
                        padding: 16,
                    }}
                >
                    <div
                        style={{
                            width: "100%",
                            maxWidth: 1120,
                            maxHeight: "92vh",
                            background: "#fff",
                            borderRadius: 14,
                            overflow: "hidden",
                            display: "flex",
                            flexDirection: "column",
                            boxShadow: "0 24px 60px rgba(15, 23, 42, 0.25)",
                        }}
                    >
                        {/* Modal Header */}
                        <div style={{ padding: "14px 20px", borderBottom: "1px solid #e2e8f0", display: "flex", justifyContent: "space-between", alignItems: "center", background: "#f8fafc" }}>
                            <div>
                                <div style={{ fontWeight: 700, fontSize: 15, color: "#0f172a" }}>{reviewDoc.title}</div>
                                <div style={{ fontSize: 12, color: "#64748b" }}>
                                    {reviewDoc.original_filename} · AI detected{" "}
                                    <strong>{data.types[reviewDoc.detected_type]?.label ?? reviewDoc.detected_type}</strong> (
                                    {Math.round(Number(reviewDoc.confidence_score || 0))}%)
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setReviewDoc(null)}
                                style={{ border: "1px solid #cbd5e1", background: "#fff", borderRadius: 6, width: 32, height: 32, display: "grid", placeItems: "center", cursor: "pointer" }}
                            >
                                <X size={16} />
                            </button>
                        </div>

                        {/* Split Content */}
                        <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", flex: 1, minHeight: 0, overflow: "hidden" }}>
                            {/* Left Pane: Document Preview */}
                            <div style={{ background: "#f1f5f9", borderRight: "1px solid #e2e8f0", padding: 16, display: "flex", flexDirection: "column", overflow: "auto" }}>
                                <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 10 }}>
                                    <span style={{ fontSize: 11.5, fontWeight: 600, color: "#475569", textTransform: "uppercase" }}>Original Scan / File</span>
                                    <a
                                        href={`/documents/${reviewDoc.id}/download`}
                                        style={{ fontSize: 12, fontWeight: 600, color: "#0f766e", textDecoration: "none", display: "inline-flex", alignItems: "center", gap: 4 }}
                                    >
                                        <Download size={13} /> Download
                                    </a>
                                </div>
                                {reviewDoc.mime_type?.startsWith("image/") ? (
                                    <img
                                        src={`/documents/${reviewDoc.id}/preview`}
                                        alt={reviewDoc.title}
                                        style={{ width: "100%", borderRadius: 8, border: "1px solid #cbd5e1", background: "#fff", objectFit: "contain" }}
                                    />
                                ) : reviewDoc.mime_type === "application/pdf" ? (
                                    <iframe
                                        src={`/documents/${reviewDoc.id}/preview`}
                                        title={reviewDoc.title}
                                        style={{ width: "100%", flex: 1, minHeight: 460, border: "1px solid #cbd5e1", borderRadius: 8, background: "#fff" }}
                                    />
                                ) : (
                                    <div style={{ padding: 36, textAlign: "center", background: "#fff", borderRadius: 8, border: "1px solid #cbd5e1" }}>
                                        <FileText size={36} style={{ color: "#64748b", margin: "0 auto 10px" }} />
                                        <div style={{ fontWeight: 600 }}>{reviewDoc.original_filename}</div>
                                        <div style={{ fontSize: 12, color: "#64748b", marginTop: 4 }}>Preview not available for this file type. Use Download above.</div>
                                    </div>
                                )}
                            </div>

                            {/* Right Pane: Review & Route Form */}
                            <form onSubmit={handleApproveAndPost} style={{ padding: 20, overflowY: "auto", display: "flex", flexDirection: "column", gap: 14 }}>
                                {reviewDoc.extracted_data?.summary && (
                                    <div style={{ padding: "10px 12px", borderRadius: 8, background: "#f0fdfa", border: "1px solid #99f6e4", fontSize: 12.5, color: "#115e59" }}>
                                        <strong>AI Summary:</strong> {reviewDoc.extracted_data.summary}
                                    </div>
                                )}

                                {reviewDoc.status === "processed" && (
                                    <div style={{ padding: "12px 14px", borderRadius: 8, background: "#ecfdf5", border: "1px solid #a7f3d0", fontSize: 13, color: "#065f46" }}>
                                        <FileCheck2 size={16} style={{ display: "inline", marginRight: 6 }} />
                                        Processed into <strong>{reviewDoc.target_module}</strong> · Linked Ref: <strong>{reviewDoc.linked_reference}</strong>
                                    </div>
                                )}

                                <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                    Identified Document Type & Target Workflow
                                    <select
                                        disabled={reviewDoc.status === "processed"}
                                        value={form.detected_type}
                                        onChange={(e) => setForm({ ...form, detected_type: e.target.value })}
                                        style={{ padding: "9px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                    >
                                        {Object.entries(data.types).map(([key, meta]) => (
                                            <option key={key} value={key}>
                                                {meta.label} — {meta.description}
                                            </option>
                                        ))}
                                    </select>
                                </label>

                                {!targetModuleEnabled && (
                                    <div style={{ padding: "10px 12px", borderRadius: 8, background: "#fef2f2", border: "1px solid #fecaca", fontSize: 12, color: "#991b1b" }}>
                                        The <strong>{selectedTypeMeta.target_module}</strong> module is currently disabled. Enable it in Modules, or switch to <strong>General / Archive Document</strong>.
                                    </div>
                                )}

                                <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 }}>
                                    <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                        Document Title
                                        <input
                                            required
                                            disabled={reviewDoc.status === "processed"}
                                            value={form.title || ""}
                                            onChange={(e) => setForm({ ...form, title: e.target.value })}
                                            style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                        />
                                    </label>
                                    <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                        Reference / Document #
                                        <input
                                            required={["supplier_invoice", "tender_rfp"].includes(form.detected_type)}
                                            disabled={reviewDoc.status === "processed"}
                                            value={form.document_number || ""}
                                            onChange={(e) => setForm({ ...form, document_number: e.target.value })}
                                            style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                        />
                                    </label>
                                </div>

                                {/* Dynamic fields per workflow */}
                                {form.detected_type === "supplier_invoice" && (
                                    <>
                                        <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 }}>
                                            <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                                Supplier
                                                <select
                                                    required
                                                    disabled={reviewDoc.status === "processed"}
                                                    value={form.supplier_id || ""}
                                                    onChange={(e) => setForm({ ...form, supplier_id: e.target.value })}
                                                    style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                                >
                                                    <option value="">Select supplier…</option>
                                                    {data.lookups.suppliers.map((s) => (
                                                        <option key={s.id} value={s.id}>
                                                            {s.name} ({s.code})
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                            <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                                Warehouse / Branch
                                                <select
                                                    required
                                                    disabled={reviewDoc.status === "processed"}
                                                    value={form.warehouse_id || ""}
                                                    onChange={(e) => setForm({ ...form, warehouse_id: e.target.value })}
                                                    style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                                >
                                                    {data.lookups.warehouses.map((w) => (
                                                        <option key={w.id} value={w.id}>
                                                            {w.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                        </div>
                                        <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                            Expense / Cost of Sales Account
                                            <select
                                                required
                                                disabled={reviewDoc.status === "processed"}
                                                value={form.expense_account_id || ""}
                                                onChange={(e) => setForm({ ...form, expense_account_id: e.target.value })}
                                                style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                            >
                                                {data.lookups.expense_accounts.map((a) => (
                                                    <option key={a.id} value={a.id}>
                                                        {a.code} — {a.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    </>
                                )}

                                {form.detected_type === "expense_receipt" && (
                                    <>
                                        <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 }}>
                                            <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                                Branch
                                                <select
                                                    required
                                                    disabled={reviewDoc.status === "processed"}
                                                    value={form.branch_id || ""}
                                                    onChange={(e) => setForm({ ...form, branch_id: e.target.value })}
                                                    style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                                >
                                                    {data.lookups.branches.map((b) => (
                                                        <option key={b.id} value={b.id}>
                                                            {b.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                            <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                                Paid From (Cash / Bank Account)
                                                <select
                                                    required
                                                    disabled={reviewDoc.status === "processed"}
                                                    value={form.cash_account_id || ""}
                                                    onChange={(e) => setForm({ ...form, cash_account_id: e.target.value })}
                                                    style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                                >
                                                    {data.lookups.cash_accounts.map((a) => (
                                                        <option key={a.id} value={a.id}>
                                                            {a.code} — {a.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                        </div>
                                        <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                            Expense Account
                                            <select
                                                required
                                                disabled={reviewDoc.status === "processed"}
                                                value={form.expense_account_id || ""}
                                                onChange={(e) => setForm({ ...form, expense_account_id: e.target.value })}
                                                style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                            >
                                                {data.lookups.expense_accounts.map((a) => (
                                                    <option key={a.id} value={a.id}>
                                                        {a.code} — {a.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    </>
                                )}

                                {form.detected_type === "tender_rfp" && (
                                    <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 }}>
                                        <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                            Procuring Entity
                                            <input
                                                required
                                                disabled={reviewDoc.status === "processed"}
                                                value={form.counterparty_name || ""}
                                                onChange={(e) => setForm({ ...form, counterparty_name: e.target.value })}
                                                style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                            />
                                        </label>
                                        <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                            Procurement Category
                                            <select
                                                disabled={reviewDoc.status === "processed"}
                                                value={form.procurement_category || "goods"}
                                                onChange={(e) => setForm({ ...form, procurement_category: e.target.value })}
                                                style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                            >
                                                <option value="goods">Goods</option>
                                                <option value="services">Services</option>
                                                <option value="works">Works / Construction</option>
                                                <option value="ict">ICT & Software</option>
                                                <option value="consultancy">Consultancy</option>
                                            </select>
                                        </label>
                                    </div>
                                )}

                                {form.detected_type === "compliance_certificate" && (
                                    <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 }}>
                                        <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                            Compliance Category
                                            <select
                                                disabled={reviewDoc.status === "processed"}
                                                value={form.compliance_category || "statutory"}
                                                onChange={(e) => setForm({ ...form, compliance_category: e.target.value })}
                                                style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                            >
                                                <option value="tax">Tax (ZIMRA)</option>
                                                <option value="praz">PRAZ</option>
                                                <option value="statutory">Statutory (NSSA / NEC)</option>
                                                <option value="company">Company Registration</option>
                                                <option value="industry">Industry / Licenses</option>
                                            </select>
                                        </label>
                                        <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                            Certificate Type Key
                                            <input
                                                required
                                                disabled={reviewDoc.status === "processed"}
                                                value={form.compliance_type_key || ""}
                                                onChange={(e) => setForm({ ...form, compliance_type_key: e.target.value })}
                                                placeholder="e.g. zimra_tax_clearance"
                                                style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                            />
                                        </label>
                                        <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155", gridColumn: "1 / -1" }}>
                                            Issuing Authority
                                            <input
                                                disabled={reviewDoc.status === "processed"}
                                                value={form.counterparty_name || ""}
                                                onChange={(e) => setForm({ ...form, counterparty_name: e.target.value })}
                                                placeholder="e.g. ZIMRA, PRAZ, NSSA"
                                                style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                            />
                                        </label>
                                    </div>
                                )}

                                {/* Dates & Amount */}
                                <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr 1fr", gap: 10 }}>
                                    <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                        {form.detected_type === "compliance_certificate" ? "Issue Date" : "Document Date"}
                                        <input
                                            type="date"
                                            disabled={reviewDoc.status === "processed"}
                                            value={form.document_date || ""}
                                            onChange={(e) => setForm({ ...form, document_date: e.target.value })}
                                            style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                        />
                                    </label>
                                    <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                        {form.detected_type === "tender_rfp"
                                            ? "Closing Date"
                                            : form.detected_type === "compliance_certificate"
                                              ? "Expiry Date"
                                              : "Due Date"}
                                        <input
                                            type="date"
                                            required={["supplier_invoice", "tender_rfp"].includes(form.detected_type)}
                                            disabled={reviewDoc.status === "processed"}
                                            value={form.due_date || ""}
                                            onChange={(e) => setForm({ ...form, due_date: e.target.value })}
                                            style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                        />
                                    </label>
                                    {["supplier_invoice", "expense_receipt", "tender_rfp"].includes(form.detected_type) && (
                                        <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                            Amount ({form.currency || "USD"})
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                required={["supplier_invoice", "expense_receipt"].includes(form.detected_type)}
                                                disabled={reviewDoc.status === "processed"}
                                                value={form.total_amount || ""}
                                                onChange={(e) => setForm({ ...form, total_amount: e.target.value })}
                                                style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }}
                                            />
                                        </label>
                                    )}
                                </div>

                                <label style={{ display: "flex", flexDirection: "column", gap: 5, fontSize: 12, fontWeight: 600, color: "#334155" }}>
                                    Notes
                                    <textarea
                                        rows={2}
                                        disabled={reviewDoc.status === "processed"}
                                        value={form.processing_notes || ""}
                                        onChange={(e) => setForm({ ...form, processing_notes: e.target.value })}
                                        style={{ padding: "8px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13, fontFamily: "inherit" }}
                                    />
                                </label>

                                {/* Action Buttons */}
                                <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", gap: 10, paddingTop: 12, borderTop: "1px solid #e2e8f0", marginTop: "auto" }}>
                                    {canProcess && reviewDoc.status !== "processed" ? (
                                        <button
                                            type="button"
                                            disabled={processing}
                                            onClick={() => void handleReject()}
                                            style={{
                                                display: "inline-flex",
                                                alignItems: "center",
                                                gap: 6,
                                                padding: "9px 14px",
                                                borderRadius: 8,
                                                border: "1px solid #fecaca",
                                                background: "#fff",
                                                color: "#dc2626",
                                                fontWeight: 600,
                                                fontSize: 13,
                                                cursor: "pointer",
                                            }}
                                        >
                                            <XCircle size={15} /> Reject
                                        </button>
                                    ) : (
                                        <span />
                                    )}

                                    <div style={{ display: "flex", gap: 8 }}>
                                        <button
                                            type="button"
                                            onClick={() => setReviewDoc(null)}
                                            style={{
                                                padding: "9px 14px",
                                                borderRadius: 8,
                                                border: "1px solid #cbd5e1",
                                                background: "#fff",
                                                color: "#334155",
                                                fontWeight: 600,
                                                fontSize: 13,
                                                cursor: "pointer",
                                            }}
                                        >
                                            Close
                                        </button>
                                        {canProcess && reviewDoc.status !== "processed" && (
                                            <button
                                                type="submit"
                                                disabled={processing || !targetModuleEnabled}
                                                style={{
                                                    display: "inline-flex",
                                                    alignItems: "center",
                                                    gap: 7,
                                                    padding: "9px 18px",
                                                    borderRadius: 8,
                                                    border: "1px solid #0f766e",
                                                    background: "#0f766e",
                                                    color: "#fff",
                                                    fontWeight: 600,
                                                    fontSize: 13,
                                                    cursor: processing || !targetModuleEnabled ? "not-allowed" : "pointer",
                                                    opacity: processing || !targetModuleEnabled ? 0.6 : 1,
                                                }}
                                            >
                                                {processing ? <Loader2 size={15} /> : <ArrowRight size={15} />}
                                                {processing
                                                    ? "Posting…"
                                                    : form.detected_type === "general"
                                                      ? "Archive in Vault"
                                                      : `Approve & Post to ${selectedTypeMeta.target_module.toUpperCase()}`}
                                            </button>
                                        )}
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            )}

            {/* Mobile QR Scanner Modal */}
            <DocumentPreviewModal doc={previewDoc} onClose={() => setPreviewDoc(null)} />
            {showQrModal && (
                <div
                    style={{
                        position: "fixed",
                        inset: 0,
                        zIndex: 9995,
                        background: "rgba(15, 23, 42, 0.55)",
                        display: "flex",
                        alignItems: "center",
                        justifyContent: "center",
                        padding: 16,
                    }}
                >
                    <div style={{ width: "100%", maxWidth: 420, background: "#fff", borderRadius: 14, padding: 24, textAlign: "center", boxShadow: "0 20px 50px rgba(15,23,42,0.22)" }}>
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 12 }}>
                            <strong style={{ fontSize: 16, color: "#0f172a" }}>Scan Document from Phone</strong>
                            <button type="button" onClick={() => setShowQrModal(false)} style={{ background: "none", border: 0, cursor: "pointer" }}>
                                <X size={18} />
                            </button>
                        </div>
                        <p style={{ fontSize: 13, color: "#64748b", margin: "0 0 16px" }}>
                            Point your smartphone camera at this QR code to snap photos of paper invoices, receipts, or tenders straight into your Betterlink One inbox.
                        </p>
                        {qrImageUrl && (
                            <img
                                src={qrImageUrl}
                                alt="Mobile scan QR code"
                                style={{ width: 210, height: 210, borderRadius: 10, border: "1px solid #e2e8f0", padding: 8, margin: "0 auto 14px" }}
                            />
                        )}
                        <div style={{ display: "flex", gap: 8, justifyContent: "center", marginBottom: 12 }}>
                            <button
                                type="button"
                                onClick={() => {
                                    void navigator.clipboard.writeText(data.mobile_upload_url);
                                    setCopiedQr(true);
                                    setTimeout(() => setCopiedQr(false), 2000);
                                }}
                                style={{
                                    display: "inline-flex",
                                    alignItems: "center",
                                    gap: 6,
                                    padding: "8px 14px",
                                    borderRadius: 8,
                                    border: "1px solid #cbd5e1",
                                    background: "#fff",
                                    fontSize: 12.5,
                                    fontWeight: 600,
                                    cursor: "pointer",
                                }}
                            >
                                <Copy size={14} /> {copiedQr ? "Link Copied!" : "Copy Mobile Link"}
                            </button>
                            <a
                                href={data.mobile_upload_url}
                                target="_blank"
                                rel="noreferrer"
                                style={{
                                    display: "inline-flex",
                                    alignItems: "center",
                                    gap: 6,
                                    padding: "8px 14px",
                                    borderRadius: 8,
                                    border: "1px solid #0f766e",
                                    background: "#0f766e",
                                    color: "#fff",
                                    fontSize: 12.5,
                                    fontWeight: 600,
                                    textDecoration: "none",
                                }}
                            >
                                <ExternalLink size={14} /> Open Scanner
                            </a>
                        </div>
                        <button
                            type="button"
                            onClick={() => {
                                setShowQrModal(false);
                                void reload();
                            }}
                            style={{ fontSize: 12.5, color: "#0f766e", background: "none", border: 0, fontWeight: 600, cursor: "pointer" }}
                        >
                            Done — Refresh Inbox
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
