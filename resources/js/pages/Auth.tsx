import React, { useState } from "react";
import { Link, useForm } from "@inertiajs/react";
import { ArrowRight, Check } from "lucide-react";
import { BrandMark } from "../components/BrandMark";
type TemplateInfo = {
    label: string;
    tagline?: string;
    recommended_modules?: string[];
};
type Props = {
    mode: string;
    templates?: Record<string, TemplateInfo>;
    availableModules?: Array<{ key: string; name: string }>;
};
export default function Auth({ mode, templates = {}, availableModules = [] }: Props) {
    const register = mode === "register";
    const [step, setStep] = useState(0);
    const defaultIndustry = templates.construction ? "construction" : (Object.keys(templates)[0] || "general");
    const f = useForm({
        name: "",
        email: "",
        password: "",
        password_confirmation: "",
        company_name: "",
        industry: defaultIndustry,
        base_currency: "USD",
        accepted_currencies: [] as string[],
        branch_name: "Main branch",
        branch_code: "MAIN",
        warehouse_name: "Main Store",
        registration: "",
        tax_id: "",
        contact_email: "",
        phone: "",
        address: "",
        financial_year_start: "01-01",
        tax_label: "VAT",
        tax_rate: "15.5",
        receipt_footer: "Thank you for your business.",
        invoice_prefix: "INV",
        preferred_modules: (templates[defaultIndustry]?.recommended_modules ?? []) as string[],
    });
    const activeTemplate = templates[f.data.industry];
    const recommendedSet = new Set(activeTemplate?.recommended_modules ?? []);
    const handleIndustryChange = (nextIndustry: string) => {
        f.setData((prev) => ({
            ...prev,
            industry: nextIndustry,
            preferred_modules: [...(templates[nextIndustry]?.recommended_modules ?? [])],
        }));
    };
    const togglePreferredModule = (key: string) => {
        const exists = f.data.preferred_modules.includes(key);
        f.setData(
            "preferred_modules",
            exists
                ? f.data.preferred_modules.filter((m) => m !== key)
                : [...f.data.preferred_modules, key],
        );
    };
    const field = (key: keyof typeof f.data, label: string, type = "text") => (
        <label className="field" key={key}>
            {label}
            <input
                type={type}
                value={String(f.data[key])}
                onChange={(e) => f.setData(key, e.target.value as never)}
            />
            {f.errors[key] && <small className="error">{f.errors[key]}</small>}
        </label>
    );
    return (
        <div className="auth-layout">
            <aside className="auth-story">
                <div className="brand">
                    <BrandMark size={28} /> Betterlink One.
                </div>
                <div>
                    <span className="eyebrow">YOUR BUSINESS, CONNECTED</span>
                    <h1>
                        A little simpler.
                        <br />A lot more
                        <br />
                        <em>in control.</em>
                    </h1>
                    <p>
                        One home for your people, your branches, and your next
                        chapter.
                    </p>
                    <div className="story-check">
                        <Check size={18} />
                        Built for the way small businesses grow
                    </div>
                </div>
                <small>SMART RETAIL · STRONG FOUNDATIONS</small>
            </aside>
            <main className="auth-main">
                <div className="auth-card">
                    <span className="eyebrow">
                        {register ? "LET’S GET YOU STARTED" : "WELCOME BACK"}
                    </span>
                    <h2>
                        {register
                            ? "Make room for growth."
                            : "Your business awaits."}
                    </h2>
                    <p className="muted">
                        {register
                            ? "Set up your workspace in three simple steps."
                            : "Sign in to your Betterlink One workspace."}
                    </p>
                    {register && (
                        <div className="steps">
                            {[
                                "Your account",
                                "Your business",
                                "Your first branch",
                            ].map((s, i) => (
                                <button
                                    key={s}
                                    type="button"
                                    className={step === i ? "selected" : ""}
                                    onClick={() => setStep(i)}
                                >
                                    {i + 1}. {s}
                                </button>
                            ))}
                        </div>
                    )}
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            f.post(register ? "/register" : "/login", {
                                onError: () => setStep(0),
                            });
                        }}
                    >
                        {(!register || step === 0) && (
                            <>
                                {register && field("name", "Your name")}
                                {field("email", "Email address", "email")}
                                {field(
                                    "password",
                                    register
                                        ? "Password · 12+ characters, letters and numbers"
                                        : "Password",
                                    "password",
                                )}
                                {register &&
                                    field(
                                        "password_confirmation",
                                        "Confirm password",
                                        "password",
                                    )}
                            </>
                        )}
                        {register && step === 1 && (
                            <>
                                <div className="form-grid">
                                    {field("company_name", "Business name")}
                                    <label className="field">
                                        Organization type / sector
                                        <select
                                            value={f.data.industry}
                                            onChange={(e) =>
                                                handleIndustryChange(
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            {Object.entries(templates).map(
                                                ([k, v]) => (
                                                    <option key={k} value={k}>
                                                        {v.label}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </label>
                                    {field(
                                        "base_currency",
                                        "Base currency · 3-letter code",
                                    )}
                                    {field(
                                        "registration",
                                        "Registration number",
                                    )}
                                    {field("tax_id", "Tax identification")}
                                    {field(
                                        "contact_email",
                                        "Business email",
                                        "email",
                                    )}
                                    {field("phone", "Phone")}
                                    {field(
                                        "financial_year_start",
                                        "Financial year starts · MM-DD",
                                    )}
                                    {field("tax_label", "Tax label")}
                                    {field("tax_rate", "Tax rate %")}
                                </div>
                                <label className="field">
                                    Additional accepted currencies
                                    <input
                                        placeholder="e.g. ZWG, ZAR"
                                        value={f.data.accepted_currencies.join(
                                            ",",
                                        )}
                                        onChange={(e) =>
                                            f.setData(
                                                "accepted_currencies",
                                                e.target.value
                                                    .toUpperCase()
                                                    .split(",")
                                                    .map((s) => s.trim())
                                                    .filter(Boolean),
                                            )
                                        }
                                    />
                                </label>
                            </>
                        )}
                        {register && step === 2 && (
                            <>
                                <div className="form-grid">
                                    {field("branch_name", "Branch name")}
                                    {field("branch_code", "Branch code")}
                                    {field(
                                        "warehouse_name",
                                        "Default warehouse",
                                    )}
                                    {field("invoice_prefix", "Invoice prefix")}
                                </div>
                                {field("address", "Business address")}
                                {field("receipt_footer", "Receipt footer")}
                                {availableModules.length > 0 && (
                                    <div style={{ marginTop: 12, padding: 12, borderRadius: 8, background: "#f8fafc", border: "1px solid #e2e8f0" }}>
                                        <div style={{ fontWeight: 700, fontSize: 13, color: "#145e4b", marginBottom: 4 }}>
                                            Recommended Modules for {activeTemplate?.label ?? "Your Organization"}
                                        </div>
                                        {activeTemplate?.tagline && (
                                            <p className="muted" style={{ fontSize: 12, margin: "0 0 8px" }}>
                                                {activeTemplate.tagline}
                                            </p>
                                        )}
                                        <div style={{ display: "flex", flexWrap: "wrap", gap: 6, maxHeight: 150, overflowY: "auto" }}>
                                            {availableModules.map((m) => {
                                                const checked = f.data.preferred_modules.includes(m.key);
                                                const isRec = recommendedSet.has(m.key);
                                                return (
                                                    <label
                                                        key={m.key}
                                                        style={{
                                                            display: "inline-flex",
                                                            alignItems: "center",
                                                            gap: 5,
                                                            padding: "4px 8px",
                                                            borderRadius: 999,
                                                            fontSize: 11,
                                                            cursor: "pointer",
                                                            background: checked ? "#e6f4ef" : "#fff",
                                                            border: `1px solid ${checked ? "#145e4b" : "#cbd5e1"}`,
                                                            color: checked ? "#0f4739" : "#475569",
                                                        }}
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            checked={checked}
                                                            onChange={() => togglePreferredModule(m.key)}
                                                        />
                                                        <span>{m.name}{isRec ? " ★" : ""}</span>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                        <small className="muted" style={{ display: "block", marginTop: 6 }}>
                                            ★ Pre-selected for your sector. You can add or remove any module now or later in Modules.
                                        </small>
                                    </div>
                                )}
                            </>
                        )}
                        {Object.keys(f.errors).length > 0 && (
                            <div className="notice error" role="alert">
                                {Object.values(f.errors).join(" ")}
                            </div>
                        )}
                        {register && step < 2 ? (
                            <button
                                className="primary wide"
                                type="button"
                                key="continue"
                                onClick={(e) => {
                                    e.preventDefault();
                                    setStep(step + 1);
                                }}
                            >
                                Continue
                                <ArrowRight size={17} />
                            </button>
                        ) : (
                            <button
                                key="submit"
                                type="submit"
                                className="primary wide"
                                disabled={f.processing}
                            >
                                {f.processing
                                    ? "Please wait…"
                                    : register
                                      ? "Create my workspace"
                                      : "Sign in"}
                                <ArrowRight size={17} />
                            </button>
                        )}
                    </form>
                    <p className="auth-switch">
                        {register
                            ? "Already have a workspace?"
                            : "New to Betterlink One?"}{" "}
                        <Link href={register ? "/login" : "/register"}>
                            {register ? "Sign in" : "Set up your business"}
                        </Link>
                    </p>
                </div>
                <footer className="copyright-footer auth-copyright">© 2026 Betterlink Industries Pvt Ltd</footer>
            </main>
        </div>
    );
}
