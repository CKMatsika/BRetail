import React, { useEffect, useRef, useState } from "react";
import { router } from "@inertiajs/react";
import axios from "axios";
import { ArrowRight, Compass, MessageSquare, Send, Sparkles, X } from "lucide-react";

type PageBrief = {
    section: string;
    title: string;
    href: string;
    summary: string;
    highlights: string[];
    quick_prompts: string[];
};

type GuideAction = {
    label: string;
    href: string;
};

type ChatMessage = {
    id: string;
    role: "user" | "assistant";
    text: string;
    actions?: GuideAction[];
};

const AUTO_BRIEF_KEY = "betterlink_ai_guide_auto_brief";

export default function AiTourGuide({ section }: { section: string }) {
    const [open, setOpen] = useState(false);
    const [mode, setMode] = useState<"tour" | "chat">("tour");
    const [autoBrief, setAutoBrief] = useState<boolean>(() => {
        if (typeof window === "undefined") return true;
        const saved = window.localStorage.getItem(AUTO_BRIEF_KEY);
        return saved === null ? true : saved === "true";
    });
    const [brief, setBrief] = useState<PageBrief | null>(null);
    const [toastVisible, setToastVisible] = useState(false);
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [input, setInput] = useState("");
    const [loading, setLoading] = useState(false);
    const chatEndRef = useRef<HTMLDivElement | null>(null);
    const seenSectionsRef = useRef<Set<string>>(new Set());

    useEffect(() => {
        let active = true;
        axios
            .get("/ai-guide/brief", { params: { section } })
            .then((res) => {
                if (!active) return;
                const data = res.data?.data as PageBrief | undefined;
                if (data) {
                    setBrief(data);
                    if (autoBrief && !seenSectionsRef.current.has(section)) {
                        seenSectionsRef.current.add(section);
                        setToastVisible(true);
                    }
                }
            })
            .catch(() => {
                // Silent fail if offline
            });
        return () => {
            active = false;
        };
    }, [section, autoBrief]);

    useEffect(() => {
        if (open && mode === "chat") {
            chatEndRef.current?.scrollIntoView({ behavior: "smooth" });
        }
    }, [messages, open, mode]);

    const toggleAutoBrief = () => {
        const next = !autoBrief;
        setAutoBrief(next);
        if (typeof window !== "undefined") {
            window.localStorage.setItem(AUTO_BRIEF_KEY, String(next));
        }
        if (!next) setToastVisible(false);
    };

    const goTo = (href: string) => {
        setOpen(false);
        setToastVisible(false);
        router.visit(href);
    };

    const askQuestion = async (questionText: string) => {
        const trimmed = questionText.trim();
        if (!trimmed || loading) return;

        setMode("chat");
        setOpen(true);
        setToastVisible(false);
        setInput("");

        const userMsg: ChatMessage = {
            id: "u-" + Date.now(),
            role: "user",
            text: trimmed,
        };
        setMessages((prev) => [...prev, userMsg]);
        setLoading(true);

        try {
            const res = await axios.post("/ai-guide/ask", {
                question: trimmed,
                section,
            });
            const data = res.data?.data;
            setMessages((prev) => [
                ...prev,
                {
                    id: "a-" + Date.now(),
                    role: "assistant",
                    text: data?.answer || "Here are the relevant screens in Betterlink One:",
                    actions: Array.isArray(data?.actions) ? data.actions : [],
                },
            ]);
        } catch {
            setMessages((prev) => [
                ...prev,
                {
                    id: "e-" + Date.now(),
                    role: "assistant",
                    text: "I couldn't reach the guide service right now. Press Ctrl+K to jump to any module instantly.",
                },
            ]);
        } finally {
            setLoading(false);
        }
    };

    return (
        <>
            {/* Compact contextual auto-brief toast when opening a page */}
            {toastVisible && !open && brief && (
                <div
                    role="status"
                    style={{
                        position: "fixed",
                        right: 20,
                        bottom: 74,
                        zIndex: 1150,
                        width: "min(360px, calc(100vw - 32px))",
                        background: "#ffffff",
                        border: "1px solid #cbd5e1",
                        borderLeft: "4px solid #0d5c46",
                        borderRadius: 12,
                        boxShadow: "0 14px 34px rgba(15, 23, 42, 0.16)",
                        padding: "12px 14px",
                        fontSize: 12.5,
                        color: "#1e293b",
                    }}
                >
                    <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", gap: 8, marginBottom: 6 }}>
                        <span style={{ display: "inline-flex", alignItems: "center", gap: 6, fontWeight: 700, color: "#0d5c46", fontSize: 12 }}>
                            <Sparkles size={14} /> AI Page Guide · {brief.title}
                        </span>
                        <button
                            type="button"
                            onClick={() => setToastVisible(false)}
                            aria-label="Dismiss tip"
                            style={{ background: "transparent", border: 0, color: "#64748b", cursor: "pointer", padding: 2 }}
                        >
                            <X size={14} />
                        </button>
                    </div>
                    <p style={{ margin: "0 0 10px", lineHeight: 1.45, color: "#475569" }}>{brief.summary}</p>
                    <div style={{ display: "flex", gap: 8, alignItems: "center", justifyContent: "space-between" }}>
                        <button
                            type="button"
                            onClick={() => { setToastVisible(false); setMode("tour"); setOpen(true); }}
                            style={{
                                background: "#0d5c46",
                                color: "#fff",
                                border: 0,
                                borderRadius: 7,
                                padding: "5px 10px",
                                fontSize: 12,
                                fontWeight: 600,
                                cursor: "pointer",
                            }}
                        >
                            Explore Page & Ask AI
                        </button>
                        <button
                            type="button"
                            onClick={toggleAutoBrief}
                            style={{
                                background: "transparent",
                                border: 0,
                                color: "#64748b",
                                fontSize: 11,
                                cursor: "pointer",
                                textDecoration: "underline",
                            }}
                        >
                            Don't auto-pop
                        </button>
                    </div>
                </div>
            )}

            {/* Expanded AI Tour Guide & Chat Panel */}
            {open && (
                <div
                    role="dialog"
                    aria-label="Betterlink AI Tour Guide"
                    style={{
                        position: "fixed",
                        right: 20,
                        bottom: 74,
                        zIndex: 1180,
                        width: "min(410px, calc(100vw - 28px))",
                        height: "min(560px, calc(100vh - 110px))",
                        background: "#ffffff",
                        border: "1px solid #cbd5e1",
                        borderRadius: 14,
                        boxShadow: "0 20px 48px rgba(15, 23, 42, 0.22)",
                        display: "flex",
                        flexDirection: "column",
                        overflow: "hidden",
                    }}
                >
                    {/* Header */}
                    <div
                        style={{
                            padding: "12px 16px",
                            background: "linear-gradient(135deg, #0d5c46 0%, #0f766e 100%)",
                            color: "#ffffff",
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "space-between",
                            gap: 10,
                        }}
                    >
                        <div>
                            <div style={{ display: "flex", alignItems: "center", gap: 6, fontWeight: 700, fontSize: 14 }}>
                                <Sparkles size={15} /> Betterlink AI Guide
                            </div>
                            <div style={{ fontSize: 11.5, opacity: 0.9, marginTop: 2 }}>
                                {brief ? `Currently on: ${brief.title}` : "Interactive page guide & navigation"}
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            aria-label="Close AI Guide"
                            style={{
                                background: "rgba(255,255,255,0.16)",
                                border: 0,
                                color: "#fff",
                                borderRadius: 8,
                                width: 30,
                                height: 30,
                                display: "inline-flex",
                                alignItems: "center",
                                justifyContent: "center",
                                cursor: "pointer",
                            }}
                        >
                            <X size={16} />
                        </button>
                    </div>

                    {/* Sub-tabs: This Page | Ask AI */}
                    <div style={{ display: "flex", borderBottom: "1px solid #e2e8f0", background: "#f8fafc" }}>
                        <button
                            type="button"
                            onClick={() => setMode("tour")}
                            style={{
                                flex: 1,
                                padding: "9px 12px",
                                border: 0,
                                borderBottom: mode === "tour" ? "2px solid #0d5c46" : "2px solid transparent",
                                background: "transparent",
                                color: mode === "tour" ? "#0d5c46" : "#64748b",
                                fontWeight: mode === "tour" ? 700 : 500,
                                fontSize: 12.5,
                                cursor: "pointer",
                                display: "inline-flex",
                                alignItems: "center",
                                justifyContent: "center",
                                gap: 6,
                            }}
                        >
                            <Compass size={14} /> This Page Tour
                        </button>
                        <button
                            type="button"
                            onClick={() => setMode("chat")}
                            style={{
                                flex: 1,
                                padding: "9px 12px",
                                border: 0,
                                borderBottom: mode === "chat" ? "2px solid #0d5c46" : "2px solid transparent",
                                background: "transparent",
                                color: mode === "chat" ? "#0d5c46" : "#64748b",
                                fontWeight: mode === "chat" ? 700 : 500,
                                fontSize: 12.5,
                                cursor: "pointer",
                                display: "inline-flex",
                                alignItems: "center",
                                justifyContent: "center",
                                gap: 6,
                            }}
                        >
                            <MessageSquare size={14} /> Ask Where to Find…
                        </button>
                    </div>

                    {/* Body */}
                    <div style={{ flex: 1, overflowY: "auto", padding: "14px 16px" }}>
                        {mode === "tour" && brief && (
                            <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                                <div style={{ background: "#f0fdf4", border: "1px solid #bbf7d0", borderRadius: 10, padding: "10px 12px" }}>
                                    <div style={{ fontWeight: 700, fontSize: 13, color: "#14532d", marginBottom: 4 }}>
                                        What's on {brief.title}
                                    </div>
                                    <p style={{ margin: 0, fontSize: 12.5, color: "#166534", lineHeight: 1.5 }}>
                                        {brief.summary}
                                    </p>
                                </div>

                                <div>
                                    <div style={{ fontSize: 11.5, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.04em", color: "#64748b", marginBottom: 6 }}>
                                        Key Features & Shortcuts
                                    </div>
                                    <ul style={{ margin: 0, paddingLeft: 18, display: "flex", flexDirection: "column", gap: 6, fontSize: 12.5, color: "#334155", lineHeight: 1.45 }}>
                                        {brief.highlights.map((h, i) => (
                                            <li key={i}>{h}</li>
                                        ))}
                                    </ul>
                                </div>

                                {brief.quick_prompts.length > 0 && (
                                    <div>
                                        <div style={{ fontSize: 11.5, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.04em", color: "#64748b", marginBottom: 6 }}>
                                            Quick Questions
                                        </div>
                                        <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
                                            {brief.quick_prompts.map((qp, i) => (
                                                <button
                                                    key={i}
                                                    type="button"
                                                    onClick={() => void askQuestion(qp)}
                                                    style={{
                                                        textAlign: "left",
                                                        padding: "8px 10px",
                                                        borderRadius: 8,
                                                        border: "1px solid #e2e8f0",
                                                        background: "#f8fafc",
                                                        color: "#0f172a",
                                                        fontSize: 12,
                                                        cursor: "pointer",
                                                        display: "flex",
                                                        alignItems: "center",
                                                        justifyContent: "space-between",
                                                        gap: 8,
                                                    }}
                                                >
                                                    <span>{qp}</span>
                                                    <ArrowRight size={13} color="#0d5c46" />
                                                </button>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                <label style={{ display: "flex", alignItems: "center", gap: 8, fontSize: 12, color: "#475569", marginTop: 4, cursor: "pointer" }}>
                                    <input
                                        type="checkbox"
                                        checked={autoBrief}
                                        onChange={toggleAutoBrief}
                                        style={{ width: "auto" }}
                                    />
                                    Auto-show brief tip when visiting a new page
                                </label>
                            </div>
                        )}

                        {mode === "chat" && (
                            <div style={{ display: "flex", flexDirection: "column", gap: 10 }}>
                                {messages.length === 0 && (
                                    <div style={{ fontSize: 12.5, color: "#64748b", background: "#f8fafc", border: "1px solid #e2e8f0", borderRadius: 10, padding: 12, lineHeight: 1.5 }}>
                                        Type what you're looking for — e.g. <em>"Where do I print a customer statement?"</em>, <em>"How do I receive stock without a PO?"</em>, or <em>"Where is the ZIMRA VAT threshold?"</em> — and I'll guide you straight there.
                                    </div>
                                )}
                                {messages.map((m) => (
                                    <div
                                        key={m.id}
                                        style={{
                                            alignSelf: m.role === "user" ? "flex-end" : "flex-start",
                                            maxWidth: "90%",
                                            background: m.role === "user" ? "#0d5c46" : "#f1f5f9",
                                            color: m.role === "user" ? "#ffffff" : "#0f172a",
                                            padding: "9px 12px",
                                            borderRadius: 10,
                                            fontSize: 12.5,
                                            lineHeight: 1.48,
                                        }}
                                    >
                                        <div>{m.text}</div>
                                        {m.actions && m.actions.length > 0 && (
                                            <div style={{ display: "flex", flexDirection: "column", gap: 6, marginTop: 8 }}>
                                                {m.actions.map((act, idx) => (
                                                    <button
                                                        key={idx}
                                                        type="button"
                                                        onClick={() => goTo(act.href)}
                                                        style={{
                                                            display: "inline-flex",
                                                            alignItems: "center",
                                                            justifyContent: "space-between",
                                                            gap: 6,
                                                            padding: "6px 10px",
                                                            borderRadius: 7,
                                                            border: "1px solid #0d5c46",
                                                            background: "#ffffff",
                                                            color: "#0d5c46",
                                                            fontSize: 12,
                                                            fontWeight: 600,
                                                            cursor: "pointer",
                                                        }}
                                                    >
                                                        <span>{act.label}</span>
                                                        <ArrowRight size={13} />
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                ))}
                                {loading && (
                                    <div style={{ fontSize: 12, color: "#64748b", fontStyle: "italic" }}>
                                        Finding the best route…
                                    </div>
                                )}
                                <div ref={chatEndRef} />
                            </div>
                        )}
                    </div>

                    {/* Input footer */}
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            void askQuestion(input);
                        }}
                        style={{
                            padding: "10px 12px",
                            borderTop: "1px solid #e2e8f0",
                            background: "#f8fafc",
                            display: "flex",
                            gap: 8,
                        }}
                    >
                        <input
                            type="text"
                            value={input}
                            onChange={(e) => setInput(e.target.value)}
                            placeholder="Ask where to find anything…"
                            style={{
                                flex: 1,
                                padding: "8px 10px",
                                borderRadius: 8,
                                border: "1px solid #cbd5e1",
                                fontSize: 12.5,
                                background: "#fff",
                            }}
                        />
                        <button
                            type="submit"
                            disabled={loading || !input.trim()}
                            aria-label="Send question"
                            style={{
                                background: "#0d5c46",
                                color: "#fff",
                                border: 0,
                                borderRadius: 8,
                                padding: "0 12px",
                                cursor: "pointer",
                                display: "inline-flex",
                                alignItems: "center",
                                justifyContent: "center",
                            }}
                        >
                            <Send size={14} />
                        </button>
                    </form>
                </div>
            )}

            {/* Floating Launcher Pill */}
            <button
                type="button"
                onClick={() => {
                    setToastVisible(false);
                    setOpen((v) => !v);
                }}
                aria-label="Open Betterlink AI Tour Guide"
                style={{
                    position: "fixed",
                    right: 20,
                    bottom: 20,
                    zIndex: 1160,
                    display: "inline-flex",
                    alignItems: "center",
                    gap: 8,
                    padding: "10px 16px",
                    borderRadius: 999,
                    border: "1px solid rgba(255,255,255,0.2)",
                    background: "linear-gradient(135deg, #0d5c46 0%, #0f766e 100%)",
                    color: "#ffffff",
                    fontWeight: 700,
                    fontSize: 13,
                    boxShadow: "0 10px 24px rgba(13, 92, 70, 0.35)",
                    cursor: "pointer",
                }}
            >
                <Sparkles size={16} />
                <span>{open ? "Close AI Guide" : "AI Guide"}</span>
            </button>
        </>
    );
}
