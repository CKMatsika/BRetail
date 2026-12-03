import React, { useState } from "react";
import { Download, ExternalLink, FileText, X, ZoomIn, ZoomOut } from "lucide-react";

export interface PreviewTarget {
    title: string;
    fileName?: string | null;
    mimeType?: string | null;
    previewUrl: string;
    downloadUrl: string;
}

const inferKind = (mime?: string | null, fileName?: string | null): "image" | "pdf" | "text" | "other" => {
    const m = (mime || "").toLowerCase();
    const f = (fileName || "").toLowerCase();
    if (m.startsWith("image/") || /\.(jpg|jpeg|png|webp|gif|bmp|svg)$/.test(f)) return "image";
    if (m === "application/pdf" || f.endsWith(".pdf")) return "pdf";
    if (m.startsWith("text/") || /\.(txt|csv|json|xml|log)$/.test(f)) return "text";
    return "other";
};

export default function DocumentPreviewModal({
    doc,
    onClose,
}: {
    doc: PreviewTarget | null;
    onClose: () => void;
}) {
    const [zoom, setZoom] = useState(100);

    if (!doc) return null;

    const kind = inferKind(doc.mimeType, doc.fileName || doc.title);

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-label={`Preview ${doc.title}`}
            onClick={onClose}
            style={{
                position: "fixed",
                inset: 0,
                zIndex: 9998,
                background: "rgba(15, 23, 42, 0.65)",
                display: "flex",
                alignItems: "center",
                justifyContent: "center",
                padding: 16,
            }}
        >
            <div
                onClick={(e) => e.stopPropagation()}
                style={{
                    width: "100%",
                    maxWidth: 1080,
                    height: "90vh",
                    background: "#ffffff",
                    borderRadius: 14,
                    overflow: "hidden",
                    display: "flex",
                    flexDirection: "column",
                    boxShadow: "0 24px 60px rgba(15, 23, 42, 0.3)",
                }}
            >
                {/* Header Toolbar */}
                <div
                    style={{
                        padding: "12px 18px",
                        borderBottom: "1px solid #e2e8f0",
                        background: "#f8fafc",
                        display: "flex",
                        alignItems: "center",
                        justifyContent: "space-between",
                        gap: 12,
                        flexWrap: "wrap",
                    }}
                >
                    <div style={{ minWidth: 0 }}>
                        <div style={{ fontWeight: 700, fontSize: 14.5, color: "#0f172a", overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap" }}>
                            {doc.title}
                        </div>
                        {doc.fileName && doc.fileName !== doc.title && (
                            <div style={{ fontSize: 11.5, color: "#64748b" }}>{doc.fileName}</div>
                        )}
                    </div>

                    <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
                        {kind === "image" && (
                            <>
                                <button
                                    type="button"
                                    onClick={() => setZoom((z) => Math.max(50, z - 25))}
                                    title="Zoom out"
                                    style={{ border: "1px solid #cbd5e1", background: "#fff", borderRadius: 6, width: 32, height: 32, display: "grid", placeItems: "center", cursor: "pointer" }}
                                >
                                    <ZoomOut size={15} />
                                </button>
                                <span style={{ fontSize: 12, fontWeight: 600, color: "#475569", minWidth: 42, textAlign: "center" }}>
                                    {zoom}%
                                </span>
                                <button
                                    type="button"
                                    onClick={() => setZoom((z) => Math.min(250, z + 25))}
                                    title="Zoom in"
                                    style={{ border: "1px solid #cbd5e1", background: "#fff", borderRadius: 6, width: 32, height: 32, display: "grid", placeItems: "center", cursor: "pointer" }}
                                >
                                    <ZoomIn size={15} />
                                </button>
                            </>
                        )}
                        <a
                            href={doc.previewUrl}
                            target="_blank"
                            rel="noreferrer"
                            style={{
                                display: "inline-flex",
                                alignItems: "center",
                                gap: 5,
                                padding: "6px 11px",
                                borderRadius: 6,
                                border: "1px solid #cbd5e1",
                                background: "#fff",
                                color: "#1e293b",
                                fontSize: 12,
                                fontWeight: 600,
                                textDecoration: "none",
                            }}
                        >
                            <ExternalLink size={13} /> Open in tab
                        </a>
                        <a
                            href={doc.downloadUrl}
                            download
                            style={{
                                display: "inline-flex",
                                alignItems: "center",
                                gap: 5,
                                padding: "6px 11px",
                                borderRadius: 6,
                                border: "1px solid #0f766e",
                                background: "#0f766e",
                                color: "#fff",
                                fontSize: 12,
                                fontWeight: 600,
                                textDecoration: "none",
                            }}
                        >
                            <Download size={13} /> Download
                        </a>
                        <button
                            type="button"
                            onClick={onClose}
                            aria-label="Close preview"
                            style={{ border: "1px solid #cbd5e1", background: "#fff", borderRadius: 6, width: 32, height: 32, display: "grid", placeItems: "center", cursor: "pointer" }}
                        >
                            <X size={16} />
                        </button>
                    </div>
                </div>

                {/* Viewer Body */}
                <div style={{ flex: 1, minHeight: 0, background: "#e2e8f0", overflow: "auto", display: "flex", alignItems: kind === "image" ? "flex-start" : "stretch", justifyContent: "center", padding: kind === "image" ? 20 : 0 }}>
                    {kind === "image" && (
                        <img
                            src={doc.previewUrl}
                            alt={doc.title}
                            style={{
                                width: `${zoom}%`,
                                maxWidth: "none",
                                height: "auto",
                                borderRadius: 6,
                                boxShadow: "0 8px 24px rgba(15, 23, 42, 0.15)",
                                background: "#fff",
                            }}
                        />
                    )}
                    {(kind === "pdf" || kind === "text") && (
                        <iframe
                            src={kind === "pdf" ? `${doc.previewUrl}#toolbar=1` : doc.previewUrl}
                            title={doc.title}
                            style={{ width: "100%", height: "100%", border: 0, background: "#fff" }}
                        />
                    )}
                    {kind === "other" && (
                        <div style={{ margin: "auto", textAlign: "center", padding: 36, background: "#fff", borderRadius: 12, border: "1px solid #cbd5e1", maxWidth: 420 }}>
                            <FileText size={40} style={{ color: "#64748b", margin: "0 auto 12px" }} />
                            <div style={{ fontWeight: 700, fontSize: 15, color: "#0f172a" }}>{doc.fileName || doc.title}</div>
                            <p style={{ fontSize: 13, color: "#64748b", margin: "8px 0 18px" }}>
                                Browsers cannot render this file format inline. You can open it in a new tab or download it directly.
                            </p>
                            <a
                                href={doc.downloadUrl}
                                download
                                style={{
                                    display: "inline-flex",
                                    alignItems: "center",
                                    gap: 6,
                                    padding: "9px 18px",
                                    borderRadius: 8,
                                    background: "#0f766e",
                                    color: "#fff",
                                    fontWeight: 600,
                                    fontSize: 13,
                                    textDecoration: "none",
                                }}
                            >
                                <Download size={14} /> Download File
                            </a>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
