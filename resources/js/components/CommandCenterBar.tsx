import React, { useEffect, useRef, useState } from "react";
import { router } from "@inertiajs/react";
import { Search, Plus, Pin, Clock, ArrowRight, X } from "lucide-react";

type NavItem = {
    key: string;
    label: string;
};

type SearchHit = {
    type: string;
    title: string;
    subtitle?: string;
    url: string;
};

const STORAGE_PINS = "b1_pinned_pages_v1";
const STORAGE_RECENT = "b1_recent_pages_v1";

export function CommandCenterBar({
    currentSection,
    availableNav,
    permissions,
}: {
    currentSection: string;
    availableNav: NavItem[];
    permissions: string[];
}) {
    const [open, setOpen] = useState(false);
    const [quickOpen, setQuickOpen] = useState(false);
    const [query, setQuery] = useState("");
    const [remoteHits, setRemoteHits] = useState<SearchHit[]>([]);
    const [loading, setLoading] = useState(false);
    const [pins, setPins] = useState<string[]>(() => {
        try {
            return JSON.parse(localStorage.getItem(STORAGE_PINS) || "[]");
        } catch {
            return [];
        }
    });
    const [recent, setRecent] = useState<string[]>(() => {
        try {
            return JSON.parse(localStorage.getItem(STORAGE_RECENT) || "[]");
        } catch {
            return [];
        }
    });

    const inputRef = useRef<HTMLInputElement | null>(null);

    // Track recent visited sections
    useEffect(() => {
        if (!currentSection || currentSection === "dashboard") return;
        setRecent((prev) => {
            const next = [currentSection, ...prev.filter((k) => k !== currentSection)].slice(0, 5);
            try {
                localStorage.setItem(STORAGE_RECENT, JSON.stringify(next));
            } catch {}
            return next;
        });
    }, [currentSection]);

    // Global Ctrl+K / Cmd+K shortcut
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "k") {
                e.preventDefault();
                setOpen((o) => !o);
                setQuickOpen(false);
            } else if (e.key === "Escape") {
                setOpen(false);
                setQuickOpen(false);
            }
        };
        window.addEventListener("keydown", onKey);
        return () => window.removeEventListener("keydown", onKey);
    }, []);

    useEffect(() => {
        if (open) setTimeout(() => inputRef.current?.focus(), 30);
        else {
            setQuery("");
            setRemoteHits([]);
        }
    }, [open]);

    // Debounced live record search
    useEffect(() => {
        if (!open || query.trim().length < 2) {
            setRemoteHits([]);
            return;
        }
        const t = window.setTimeout(async () => {
            setLoading(true);
            try {
                const res = await fetch(`/command-center/search?q=${encodeURIComponent(query.trim())}`, {
                    headers: { Accept: "application/json" },
                });
                if (res.ok) {
                    const j = await res.json();
                    setRemoteHits(j.results || []);
                }
            } finally {
                setLoading(false);
            }
        }, 220);
        return () => window.clearTimeout(t);
    }, [query, open]);

    const togglePin = (key: string) => {
        setPins((prev) => {
            const next = prev.includes(key) ? prev.filter((k) => k !== key) : [key, ...prev].slice(0, 5);
            try {
                localStorage.setItem(STORAGE_PINS, JSON.stringify(next));
            } catch {}
            return next;
        });
    };

    const go = (url: string) => {
        setOpen(false);
        setQuickOpen(false);
        router.visit(url);
    };

    const can = (p: string) => permissions.includes(p);
    const hasNav = (k: string) => availableNav.some((n) => n.key === k);

    const quickCreateActions = [
        { label: "New Quote / Invoice", url: "/sales", show: hasNav("sales") && can("sales.view") },
        { label: "Receive Customer Payment", url: "/sales", show: hasNav("sales") && can("sales.receive") },
        { label: "New Purchase Order / Bill", url: "/purchasing", show: hasNav("purchasing") && can("purchasing.view") },
        { label: "New Manual Journal / Budget", url: "/accounting", show: hasNav("accounting") && can("accounting.view") },
        { label: "ZIMRA VAT / Statutory Filing", url: "/statutories", show: hasNav("statutories") && can("statutories.view") },
        { label: "New Lease / Rent Roll", url: "/real_estate_property", show: hasNav("real_estate_property") },
        { label: "Post Freight Load / Chat", url: "/logistics_freight", show: hasNav("logistics_freight") },
        { label: "New Audit Engagement / Scan", url: "/accounting_audit_practice", show: hasNav("accounting_audit_practice") },
    ].filter((a) => a.show);

    const matchedModules = availableNav.filter((n) =>
        query.trim() === "" ? true : n.label.toLowerCase().includes(query.trim().toLowerCase()) || n.key.toLowerCase().includes(query.trim().toLowerCase())
    );

    const pinnedItems = pins
        .map((k) => availableNav.find((n) => n.key === k))
        .filter((x): x is NavItem => Boolean(x));

    const isCurrentPinned = pins.includes(currentSection);

    return (
        <>
            <div style={{ display: "flex", alignItems: "center", gap: 8, flexWrap: "wrap" }}>
                {/* Global Ctrl+K Search Pill */}
                <button
                    type="button"
                    onClick={() => { setOpen(true); setQuickOpen(false); }}
                    style={{
                        display: "inline-flex",
                        alignItems: "center",
                        gap: 8,
                        padding: "6px 12px",
                        borderRadius: 8,
                        border: "1px solid var(--line, #dce5e0)",
                        background: "var(--surface, #fff)",
                        color: "var(--muted, #64748b)",
                        fontSize: 12.5,
                        cursor: "pointer",
                        minWidth: 190,
                        justifyContent: "space-between",
                    }}
                    title="Global Search (Ctrl + K)"
                >
                    <span style={{ display: "inline-flex", alignItems: "center", gap: 6 }}>
                        <Search size={14} /> Search records &amp; modules…
                    </span>
                    <kbd style={{ fontSize: 10, padding: "1px 5px", borderRadius: 4, border: "1px solid #cbd5e1", background: "#f8fafc", color: "#475569" }}>Ctrl K</kbd>
                </button>

                {/* Pin current page toggle */}
                {currentSection !== "dashboard" && (
                    <button
                        type="button"
                        onClick={() => togglePin(currentSection)}
                        title={isCurrentPinned ? "Unpin this page" : "Pin this page to top bar"}
                        style={{
                            display: "inline-flex",
                            alignItems: "center",
                            gap: 4,
                            padding: "6px 8px",
                            borderRadius: 8,
                            border: "1px solid var(--line, #dce5e0)",
                            background: isCurrentPinned ? "#e6f4ef" : "var(--surface, #fff)",
                            color: isCurrentPinned ? "#0d5c46" : "var(--muted, #64748b)",
                            fontSize: 12,
                            cursor: "pointer",
                        }}
                    >
                        <Pin size={13} />
                    </button>
                )}

                {/* Quick Create (+) dropdown */}
                {quickCreateActions.length > 0 && (
                    <div style={{ position: "relative" }}>
                        <button
                            type="button"
                            onClick={() => setQuickOpen((o) => !o)}
                            style={{
                                display: "inline-flex",
                                alignItems: "center",
                                gap: 5,
                                padding: "6px 11px",
                                borderRadius: 8,
                                border: "none",
                                background: "#0d5c46",
                                color: "#fff",
                                fontSize: 12.5,
                                fontWeight: 600,
                                cursor: "pointer",
                            }}
                        >
                            <Plus size={14} /> Quick Create
                        </button>
                        {quickOpen && (
                            <div
                                style={{
                                    position: "absolute",
                                    right: 0,
                                    top: "calc(100% + 6px)",
                                    width: 230,
                                    background: "#fff",
                                    border: "1px solid #dce5e0",
                                    borderRadius: 10,
                                    boxShadow: "0 12px 30px rgba(0,0,0,0.12)",
                                    zIndex: 90,
                                    padding: 6,
                                }}
                            >
                                {quickCreateActions.map((a) => (
                                    <button
                                        key={a.label}
                                        type="button"
                                        onClick={() => go(a.url)}
                                        style={{
                                            width: "100%",
                                            textAlign: "left",
                                            padding: "8px 10px",
                                            borderRadius: 6,
                                            border: "none",
                                            background: "transparent",
                                            color: "#0f172a",
                                            fontSize: 13,
                                            cursor: "pointer",
                                            display: "flex",
                                            justifyContent: "space-between",
                                            alignItems: "center",
                                        }}
                                    >
                                        <span>{a.label}</span>
                                        <ArrowRight size={13} style={{ opacity: 0.5 }} />
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {/* Pinned Shortcuts Pills (desktop) */}
                {pinnedItems.length > 0 && (
                    <div style={{ display: "flex", gap: 5, flexWrap: "wrap" }}>
                        {pinnedItems.map((p) => (
                            <button
                                key={p.key}
                                type="button"
                                onClick={() => go("/" + p.key)}
                                style={{
                                    padding: "4px 9px",
                                    borderRadius: 999,
                                    border: currentSection === p.key ? "1px solid #0d5c46" : "1px solid #dce5e0",
                                    background: currentSection === p.key ? "#e6f4ef" : "#f8faf9",
                                    color: currentSection === p.key ? "#0d5c46" : "#334155",
                                    fontSize: 11.5,
                                    fontWeight: 600,
                                    cursor: "pointer",
                                }}
                            >
                                {p.label}
                            </button>
                        ))}
                    </div>
                )}
            </div>

            {/* Global Command Palette Modal */}
            {open && (
                <div
                    onClick={() => setOpen(false)}
                    style={{
                        position: "fixed",
                        inset: 0,
                        background: "rgba(15, 23, 42, 0.45)",
                        zIndex: 999,
                        display: "flex",
                        justifyContent: "center",
                        alignItems: "flex-start",
                        paddingTop: "10vh",
                    }}
                >
                    <div
                        onClick={(e) => e.stopPropagation()}
                        style={{
                            width: "92%",
                            maxWidth: 620,
                            background: "#fff",
                            borderRadius: 14,
                            boxShadow: "0 20px 50px rgba(0,0,0,0.22)",
                            overflow: "hidden",
                            border: "1px solid #dce5e0",
                        }}
                    >
                        <div style={{ display: "flex", alignItems: "center", gap: 10, padding: "12px 16px", borderBottom: "1px solid #e2e8f0" }}>
                            <Search size={18} color="#0d5c46" />
                            <input
                                ref={inputRef}
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="Search customers, invoices, suppliers, vehicles, leases, or modules…"
                                style={{ flex: 1, border: "none", outline: "none", fontSize: 15, background: "transparent" }}
                            />
                            <button type="button" onClick={() => setOpen(false)} style={{ border: "none", background: "transparent", cursor: "pointer", color: "#64748b" }}>
                                <X size={18} />
                            </button>
                        </div>

                        <div style={{ maxHeight: 420, overflowY: "auto", padding: "10px 14px" }}>
                            {loading && <div style={{ fontSize: 12.5, color: "#64748b", padding: 8 }}>Searching live records…</div>}

                            {remoteHits.length > 0 && (
                                <div style={{ marginBottom: 12 }}>
                                    <div style={{ fontSize: 11, fontWeight: 700, color: "#64748b", textTransform: "uppercase", marginBottom: 6 }}>Live Records</div>
                                    {remoteHits.map((h, i) => (
                                        <button
                                            key={i}
                                            type="button"
                                            onClick={() => go(h.url)}
                                            style={{ width: "100%", textAlign: "left", padding: "8px 10px", borderRadius: 8, border: "none", background: "transparent", cursor: "pointer", display: "flex", justifyContent: "space-between", alignItems: "center" }}
                                        >
                                            <div>
                                                <strong style={{ fontSize: 13.5, color: "#0f172a" }}>{h.title}</strong>
                                                {h.subtitle && <div style={{ fontSize: 11.5, color: "#64748b" }}>{h.subtitle}</div>}
                                            </div>
                                            <span style={{ fontSize: 10.5, padding: "2px 7px", borderRadius: 999, background: "#e6f4ef", color: "#0d5c46", fontWeight: 700 }}>{h.type}</span>
                                        </button>
                                    ))}
                                </div>
                            )}

                            {query.trim() === "" && recent.length > 0 && (
                                <div style={{ marginBottom: 12 }}>
                                    <div style={{ fontSize: 11, fontWeight: 700, color: "#64748b", textTransform: "uppercase", marginBottom: 6, display: "flex", alignItems: "center", gap: 4 }}>
                                        <Clock size={12} /> Recently Visited
                                    </div>
                                    <div style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                                        {recent.map((k) => {
                                            const item = availableNav.find((n) => n.key === k);
                                            if (!item) return null;
                                            return (
                                                <button key={k} type="button" onClick={() => go("/" + k)} className="secondary" style={{ fontSize: 12, padding: "5px 10px" }}>
                                                    {item.label}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}

                            <div>
                                <div style={{ fontSize: 11, fontWeight: 700, color: "#64748b", textTransform: "uppercase", marginBottom: 6 }}>
                                    Modules &amp; Workspaces ({matchedModules.length})
                                </div>
                                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fill, minmax(180px, 1fr))", gap: 6 }}>
                                    {matchedModules.slice(0, 18).map((m) => (
                                        <button
                                            key={m.key}
                                            type="button"
                                            onClick={() => go("/" + m.key)}
                                            style={{
                                                textAlign: "left",
                                                padding: "8px 10px",
                                                borderRadius: 8,
                                                border: "1px solid #e2eae6",
                                                background: "#f8faf9",
                                                color: "#0f172a",
                                                fontSize: 13,
                                                fontWeight: 600,
                                                cursor: "pointer",
                                            }}
                                        >
                                            {m.label}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}
