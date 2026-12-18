import React, { useState } from "react";
import axios from "axios";
import { Send, Sparkles, X } from "lucide-react";

const STEP_TIPS: Record<number, { title: string; body: string; prompts: string[] }> = {
    0: {
        title: "Step 1: Owner Account & Organisation",
        body: "Enter your full name, work email, a strong password (12+ characters), and select the industry closest to your core business. We'll automatically recommend the exact modules for your sector.",
        prompts: [
            "Which industry should I select for my business?",
            "Can I enable extra modules or Divisions later?",
        ],
    },
    1: {
        title: "Step 2: Currency, Branch & Tax Setup",
        body: "Pick your primary reporting currency (e.g. USD) and any extra currencies (ZWG, ZAR), enter your main branch/store name, and set your Financial Year Start (e.g. 01-01) and VAT rate (15.5%).",
        prompts: [
            "What if my company is not yet VAT registered?",
            "How does USD & ZWG multi-currency work?",
        ],
    },
    2: {
        title: "Step 3: Review Recommended Modules",
        body: "Your industry modules are pre-selected cleanly so your workspace stays clutter-free. You can add or remove any module now or anytime later from your workspace.",
        prompts: [
            "Do I get the Mobile Apps (House-Call, MFI, Tenant, Transporter)?",
            "How do Divisions and branches work after signup?",
        ],
    },
};

export default function OnboardingAiGuide({
    step,
    selectedIndustry,
    industryLabel,
}: {
    step: number;
    selectedIndustry: string;
    industryLabel?: string;
}) {
    const [open, setOpen] = useState(true);
    const [input, setInput] = useState("");
    const [loading, setLoading] = useState(false);
    const [messages, setMessages] = useState<{ role: "user" | "assistant"; text: string }[]>([]);

    const tip = STEP_TIPS[step] ?? STEP_TIPS[0];

    const ask = async (q: string) => {
        const trimmed = q.trim();
        if (!trimmed || loading) return;
        setInput("");
        setMessages((m) => [...m, { role: "user", text: trimmed }]);
        setLoading(true);
        try {
            const res = await axios.post("/ai-guide/onboarding-ask", {
                question: trimmed,
                step,
                industry: selectedIndustry,
            });
            setMessages((m) => [
                ...m,
                { role: "assistant", text: res.data?.data?.answer || "Happy to help — fill in the fields above and click Continue." },
            ]);
        } catch {
            setMessages((m) => [
                ...m,
                { role: "assistant", text: "You can complete the highlighted fields above and customize any setting or module later inside your workspace." },
            ]);
        } finally {
            setLoading(false);
        }
    };

    return (
        <>
            {open && (
                <div
                    role="dialog"
                    aria-label="Onboarding AI Guide"
                    style={{
                        position: "fixed",
                        right: 20,
                        bottom: 72,
                        zIndex: 1180,
                        width: "min(380px, calc(100vw - 28px))",
                        maxHeight: "min(500px, calc(100vh - 105px))",
                        background: "#ffffff",
                        border: "1px solid #cbd5e1",
                        borderRadius: 14,
                        boxShadow: "0 18px 44px rgba(15, 23, 42, 0.2)",
                        display: "flex",
                        flexDirection: "column",
                        overflow: "hidden",
                    }}
                >
                    <div
                        style={{
                            padding: "11px 14px",
                            background: "linear-gradient(135deg, #0d5c46 0%, #0f766e 100%)",
                            color: "#fff",
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "space-between",
                        }}
                    >
                        <div>
                            <div style={{ display: "flex", alignItems: "center", gap: 6, fontWeight: 700, fontSize: 13.5 }}>
                                <Sparkles size={14} /> Onboarding AI Guide
                            </div>
                            <div style={{ fontSize: 11, opacity: 0.9 }}>
                                {industryLabel ? `Industry: ${industryLabel}` : "Guided Workspace Setup"}
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            aria-label="Minimize guide"
                            style={{ background: "rgba(255,255,255,0.16)", border: 0, color: "#fff", borderRadius: 7, width: 28, height: 28, cursor: "pointer", display: "inline-flex", alignItems: "center", justifyContent: "center" }}
                        >
                            <X size={15} />
                        </button>
                    </div>

                    <div style={{ flex: 1, overflowY: "auto", padding: "12px 14px", display: "flex", flexDirection: "column", gap: 10 }}>
                        <div style={{ background: "#f0fdf4", border: "1px solid #bbf7d0", borderRadius: 10, padding: "10px 12px" }}>
                            <div style={{ fontWeight: 700, fontSize: 12.5, color: "#14532d", marginBottom: 4 }}>{tip.title}</div>
                            <p style={{ margin: 0, fontSize: 12, color: "#166534", lineHeight: 1.48 }}>{tip.body}</p>
                        </div>

                        <div style={{ display: "flex", flexDirection: "column", gap: 5 }}>
                            {tip.prompts.map((p, i) => (
                                <button
                                    key={i}
                                    type="button"
                                    onClick={() => void ask(p)}
                                    style={{
                                        textAlign: "left",
                                        padding: "7px 10px",
                                        borderRadius: 8,
                                        border: "1px solid #e2e8f0",
                                        background: "#f8fafc",
                                        fontSize: 12,
                                        color: "#0f172a",
                                        cursor: "pointer",
                                    }}
                                >
                                    {p}
                                </button>
                            ))}
                        </div>

                        {messages.map((m, i) => (
                            <div
                                key={i}
                                style={{
                                    alignSelf: m.role === "user" ? "flex-end" : "flex-start",
                                    maxWidth: "90%",
                                    background: m.role === "user" ? "#0d5c46" : "#f1f5f9",
                                    color: m.role === "user" ? "#fff" : "#0f172a",
                                    padding: "8px 11px",
                                    borderRadius: 10,
                                    fontSize: 12,
                                    lineHeight: 1.45,
                                }}
                            >
                                {m.text}
                            </div>
                        ))}
                        {loading && <div style={{ fontSize: 11.5, color: "#64748b", fontStyle: "italic" }}>Thinking…</div>}
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            void ask(input);
                        }}
                        style={{ padding: "8px 10px", borderTop: "1px solid #e2e8f0", background: "#f8fafc", display: "flex", gap: 6 }}
                    >
                        <input
                            type="text"
                            value={input}
                            onChange={(e) => setInput(e.target.value)}
                            placeholder="Ask anything about setting up…"
                            style={{ flex: 1, padding: "7px 9px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 12, background: "#fff" }}
                        />
                        <button
                            type="submit"
                            disabled={loading || !input.trim()}
                            aria-label="Ask onboarding guide"
                            style={{ background: "#0d5c46", color: "#fff", border: 0, borderRadius: 7, padding: "0 10px", cursor: "pointer", display: "inline-flex", alignItems: "center" }}
                        >
                            <Send size={13} />
                        </button>
                    </form>
                </div>
            )}

            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                style={{
                    position: "fixed",
                    right: 20,
                    bottom: 20,
                    zIndex: 1160,
                    display: "inline-flex",
                    alignItems: "center",
                    gap: 8,
                    padding: "10px 15px",
                    borderRadius: 999,
                    border: "1px solid rgba(255,255,255,0.2)",
                    background: "linear-gradient(135deg, #0d5c46 0%, #0f766e 100%)",
                    color: "#fff",
                    fontWeight: 700,
                    fontSize: 12.5,
                    boxShadow: "0 10px 24px rgba(13, 92, 70, 0.35)",
                    cursor: "pointer",
                }}
            >
                <Sparkles size={15} />
                <span>{open ? "Hide Setup Guide" : "AI Setup Guide"}</span>
            </button>
        </>
    );
}
