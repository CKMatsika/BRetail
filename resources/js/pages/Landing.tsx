import React, { useState } from "react";
import { Link } from "@inertiajs/react";
import {
    ArrowRight,
    Check,
    ShieldCheck,
    Scale,
    HardHat,
    Briefcase,
    Sprout,
    Factory,
    Target,
    Landmark,
    Smartphone,
    Monitor,
    Mail,
    Sparkles,
    Globe,
    MessageCircle,
    Send,
} from "lucide-react";
import { BrandMark } from "../components/BrandMark";

const INDUSTRIES = [
    {
        key: "construction",
        label: "Construction & Civil",
        icon: HardHat,
        headline: "From site survey and BOQ to IPC certification and final handover.",
        description:
            "Built for Zimbabwean contractors and civil engineers. Control Main Stores to Site Stores material issues reconciled directly to approved BOQs, manage Gantt schedules, delays, QA/QC certificates, and SHEQ/HIRA compliance.",
        bullets: [
            "Surveys, BOQs, Measured Work & Interim Payment Certificates (IPCs)",
            "Site Stores material issues reconciled live to Project BOQ",
            "Gantt charts, delay flags, QA/QC certificates, SHEQ/HIRA & handovers",
            "Integrated Manufacturing bridge for in-house fabrication (windows, trusses, concrete)",
        ],
    },
    {
        key: "microfinance",
        label: "Microfinance (RBZ)",
        icon: Landmark,
        headline: "Multi-branch lending, IFRS 9 ECL, RBZ returns & a branded Client Mobile App.",
        description:
            "Run credit-only microfinance across every branch with FIU KYC, DTI affordability checks, Credit Committee approvals, GL disbursements, SSB/payroll bulk deduction reconciliation, and an installable Client Loan App.",
        bullets: [
            "Flat & reducing balance schedules with strict repayment waterfall to Live GL",
            "SSB Civil Service & corporate payroll bulk batch reconciliation",
            "Real-time PAR (1/30/60/90+), IFRS 9 3-Stage ECL & RBZ Regulatory Reserve",
            "Auto-provisioned White-Label Client Mobile App (Apply, Track Balance & Repay)",
        ],
    },
    {
        key: "law_firm",
        label: "Law Firms & CoSec",
        icon: Briefcase,
        headline: "Preventative LSZ Trust compliance, S.I. 104/2024 tariffs & Legal AI Vault.",
        description:
            "Protect Practicing Certificates with hard-coded trust vs. business segregation, dual-signatory approvals, automated monthly 3-way trust reconciliations, Section 81 audit packs, and full COBE Act Company Secretary registers.",
        bullets: [
            "LSZ Section 13 double-entry Trust Accounting & dual-signatory approvals",
            "Automated monthly 3-way trust reconciliation & Section 81 audit packs",
            "Built-in LSZ General Tariff & Conveyancing calculator + By-Law 70E statements",
            "Company Secretary (COBE Act registers, Board/AGM) & AI Legal Vault",
        ],
    },
    {
        key: "tobacco_contract",
        label: "Agriculture & Agro-Inputs",
        icon: Sprout,
        headline: "TIMB tobacco contracting, fertiliser plants, seed varieties & stockfeeds.",
        description:
            "Purpose-built for Zimbabwe's agricultural value chain—from TIMB grower input loans and sales floor stop-order recovery to Beira landed costing, N-P-K-S CoAs, and Seed Co/K2-style 360° variety agronomy dossiers.",
        bullets: [
            "TIMB grower registry, minimum input packages, agronomy visits & RBZ USD/ZWG split",
            "Fertiliser import landed costing, N-P-K-S batch CoA & weighbridge dispatch",
            "Seed Company, Agro-Chemical & Stockfeed onboarding-adaptive product dossiers",
            "Live Top 5 Distributors, depot stock & side-by-side variety comparator",
        ],
    },
    {
        key: "manufacturing",
        label: "Manufacturing & Retail",
        icon: Factory,
        headline: "Multi-branch POS, inventory control, factory BOMs & ZIMRA VFD fiscalisation.",
        description:
            "Connect raw material procurement, bills of materials, production orders, regional warehouses, counter POS, B2B invoicing, loyalty, fleet tracking, and ZIMRA fiscalisation in one real-time ledger.",
        bullets: [
            "Multi-branch POS, barcode scanning, stock counts & warehouse transfers",
            "Production BOMs, wastage tracking, workshop labour & overhead costing",
            "Multi-currency accounting (USD, ZWG, ZAR) & ZIMRA Virtual Fiscalisation",
            "Fleet & fixed assets with GPS tracking, fuel, tyres & maintenance logs",
        ],
    },
    {
        key: "general",
        label: "Board Strategy & Groups",
        icon: Target,
        headline: "Turn annual strategy retreats into live, Board-locked departmental execution.",
        description:
            "Stop losing strategic plans in PDFs. Reconcile departmental KPIs automatically against live GL revenue, profit, cash, projects, tenders, and compliance—with Board target locking and AI executive briefs.",
        bullets: [
            "Balanced Scorecard pillars & departmental KPIs reconciled live to ERP actuals",
            "Board Approve & Lock controls preventing mid-year target tampering",
            "Periodic departmental check-ins, RAG status & corrective action trails",
            "AI Executive Strategy Briefs & one-click printable Board Scorecards",
        ],
    },
];

const CORE_CAPABILITIES = [
    {
        icon: Scale,
        title: "Finance & ZIMRA Statutories",
        detail: "Double-entry multi-currency GL, VAT7 working files, PAYE P2, NSSA P4, ZIMDEF, SDF, QPDs & 4th Schedule SIA.",
    },
    {
        icon: ShieldCheck,
        title: "Governance, Compliance & Tenders",
        detail: "PRAZ tender studio, compliance expiry radar, digital e-signatures, COBE Act registers & full audit trails.",
    },
    {
        icon: Sparkles,
        title: "Built-In Enterprise AI",
        detail: "OCR document capture, tender & supplier quote analysis, legal contract review & Board strategy briefs.",
    },
    {
        icon: Globe,
        title: "Multi-Branch & Multi-Currency",
        detail: "Native USD, ZWG & ZAR operations with branch-scoped permissions and Head Office real-time consolidation.",
    },
];

const PLANS = [
    {
        key: "starter",
        name: "Starter",
        price: "$49",
        cadence: "/ month",
        badge: "SME Essentials",
        description: "Ideal for single-branch businesses moving off spreadsheets into structured control.",
        features: [
            "1 Branch & Warehouse · Up to 5 Users",
            "Multi-Currency Accounting (USD / ZWG / ZAR)",
            "Inventory, Sales Invoicing & POS",
            "ZIMRA Statutories (VAT7, QPDs, SIA) & VFD",
            "Document Management & Standard Reports",
            "Web + Installable Desktop & Mobile App",
        ],
        ctaLabel: "Start with Starter",
        href: "/register?plan=starter",
        highlighted: false,
    },
    {
        key: "business",
        name: "Business",
        price: "$149",
        cadence: "/ month",
        badge: "Most Popular",
        description: "For growing multi-branch companies needing HR, Payroll, Projects, Fleet & AI.",
        features: [
            "Up to 5 Branches · Up to 25 Users",
            "Everything in Starter, plus HR & Payroll",
            "Procurement, Tenders, CRM & Projects",
            "Manufacturing BOMs & Fleet / Fixed Assets",
            "360° Product Dossiers & Variety Comparator",
            "Digital Signatures, AI OCR & Priority Support",
        ],
        ctaLabel: "Choose Business",
        href: "/register?plan=business",
        highlighted: true,
    },
    {
        key: "enterprise",
        name: "Enterprise",
        price: "Custom",
        cadence: "tailored pricing",
        badge: "Regulated & Groups",
        description: "For microfinance houses, construction firms, law firms, agri-corporates & groups.",
        features: [
            "Unlimited Branches, Warehouses & Users",
            "Microfinance Suite (IFRS 9, RBZ & Client Mobile App)",
            "Construction ERP (BOQs, IPCs, Site Stores, Gantt)",
            "Law Firm Suite (LSZ Trust, 3-Way Recon & Legal AI)",
            "Agriculture Suite (TIMB Tobacco, Fertiliser, Seed Co)",
            "Board Strategy & OKRs + Dedicated Onboarding",
        ],
        ctaLabel: "Contact Sales",
        href: "#contact",
        secondaryHref: "/register?plan=enterprise",
        highlighted: false,
    },
];

export default function Landing({
    whatsappNumber = "",
    contactEmails = [
        "sales@betterlinkone.com",
        "support@betterlinkone.com",
        "clemence@betterlinkone.com",
    ],
}: {
    whatsappNumber?: string;
    contactEmails?: string[];
}) {
    const [activeIndustry, setActiveIndustry] = useState(INDUSTRIES[0].key);
    const current = INDUSTRIES.find((i) => i.key === activeIndustry) ?? INDUSTRIES[0];
    const CurrentIcon = current.icon;

    const [contact, setContact] = useState({
        name: "",
        company: "",
        email: "",
        phone: "",
        industry: "General Enterprise",
        topic: "demo",
        message: "",
        website: "",
    });
    const [sending, setSending] = useState(false);
    const [contactOk, setContactOk] = useState<string | null>(null);
    const [contactErr, setContactErr] = useState<string | null>(null);

    const submitContact = async (e: React.FormEvent) => {
        e.preventDefault();
        setSending(true);
        setContactOk(null);
        setContactErr(null);
        try {
            const csrf =
                (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)
                    ?.content || "";
            const res = await fetch("/contact", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrf,
                },
                body: JSON.stringify(contact),
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) {
                setContactErr(json.message || "Please check all required fields and try again.");
                return;
            }
            setContactOk(json.message || "Thank you! Your message has been sent.");
            setContact({
                name: "",
                company: "",
                email: "",
                phone: "",
                industry: "General Enterprise",
                topic: "demo",
                message: "",
                website: "",
            });
        } catch {
            setContactErr("Network error. Please email sales@betterlinkone.com directly.");
        } finally {
            setSending(false);
        }
    };

    const whatsappHref = whatsappNumber
        ? `https://wa.me/${whatsappNumber}?text=${encodeURIComponent(
              "Hi Betterlink One team, I would like to learn more about your ERP platform.",
          )}`
        : "#contact";

    return (
        <div className="landing-page">
            {/* TOP NAVBAR */}
            <header className="landing-nav">
                <div className="landing-container landing-nav-inner">
                    <Link href="/" className="brand landing-brand">
                        <BrandMark size={30} /> Betterlink One
                        <span className="landing-dot">.</span>
                    </Link>
                    <nav className="landing-nav-links">
                        <a href="#industries">Industries</a>
                        <a href="#capabilities">Platform</a>
                        <a href="#pricing">Pricing</a>
                        <a href="#contact">Contact</a>
                    </nav>
                    <div className="landing-nav-actions">
                        <Link href="/login" className="landing-btn-ghost">
                            Sign in
                        </Link>
                        <Link href="/register" className="landing-btn-primary">
                            Start Free Trial <ArrowRight size={15} />
                        </Link>
                    </div>
                </div>
            </header>

            {/* HERO */}
            <section className="landing-hero">
                <div className="landing-container landing-hero-grid">
                    <div>
                        <span className="landing-pill">
                            ZIMBABWE &amp; AFRICA ENTERPRISE OPERATING SYSTEM
                        </span>
                        <h1>
                            One unified ERP.
                            <br />
                            Built for <em>every</em> serious enterprise.
                        </h1>
                        <p className="landing-hero-lead">
                            Run multi-currency finance, ZIMRA statutories, construction,
                            microfinance, legal trust accounting, agriculture, manufacturing,
                            and Board-level strategy from one connected platform—on the web,
                            desktop, or mobile.
                        </p>
                        <div className="landing-hero-cta">
                            <Link href="/register" className="landing-btn-gold">
                                Set Up Your Organisation <ArrowRight size={16} />
                            </Link>
                            <a href="#pricing" className="landing-btn-outline-light">
                                View Plans &amp; Pricing
                            </a>
                        </div>
                        <div className="landing-hero-trust">
                            <span><Check size={14} /> Multi-Currency (USD · ZWG · ZAR)</span>
                            <span><Check size={14} /> ZIMRA · RBZ · LSZ · TIMB Ready</span>
                            <span><Check size={14} /> Installable Desktop &amp; Mobile App</span>
                        </div>
                    </div>

                    <div className="landing-hero-card">
                        <div className="landing-hero-card-head">
                            <strong>Smart Industry Onboarding</strong>
                            <span>Auto-configured in 3 steps</span>
                        </div>
                        <p>
                            Choose your sector during signup and Betterlink One automatically
                            activates the exact modules, statutory rules, and product profiles
                            your organisation needs.
                        </p>
                        <div className="landing-hero-metrics">
                            <div>
                                <strong>15+</strong>
                                <span>Industry Presets</span>
                            </div>
                            <div>
                                <strong>30+</strong>
                                <span>Integrated Modules</span>
                            </div>
                            <div>
                                <strong>100%</strong>
                                <span>Live GL Reconciled</span>
                            </div>
                        </div>
                        <div className="landing-hero-links">
                            <Link href="/register?industry=microfinance">Microfinance (RBZ) →</Link>
                            <Link href="/register?industry=construction">Construction ERP →</Link>
                            <Link href="/register?industry=law_firm">Law Firm &amp; Trust →</Link>
                            <Link href="/register?industry=tobacco_contract">Tobacco &amp; Agro →</Link>
                        </div>
                    </div>
                </div>
            </section>

            {/* INDUSTRIES SHOWCASE */}
            <section id="industries" className="landing-section">
                <div className="landing-container">
                    <div className="landing-section-head">
                        <span className="eyebrow">PURPOSE-BUILT INDUSTRY SUITES</span>
                        <h2>Engineered for how Zimbabwean industries actually operate.</h2>
                        <p className="muted">
                            No generic workarounds. Pick your sector to see how Betterlink One
                            adapts to your compliance, operations, and reporting reality.
                        </p>
                    </div>

                    <div className="landing-industry-tabs">
                        {INDUSTRIES.map((ind) => {
                            const Icon = ind.icon;
                            return (
                                <button
                                    key={ind.key}
                                    type="button"
                                    className={activeIndustry === ind.key ? "active" : ""}
                                    onClick={() => setActiveIndustry(ind.key)}
                                >
                                    <Icon size={16} /> {ind.label}
                                </button>
                            );
                        })}
                    </div>

                    <div className="landing-industry-panel">
                        <div>
                            <div className="landing-industry-badge">
                                <CurrentIcon size={16} /> {current.label}
                            </div>
                            <h3>{current.headline}</h3>
                            <p>{current.description}</p>
                            <Link
                                href={`/register?industry=${current.key}`}
                                className="landing-btn-primary"
                                style={{ marginTop: 18, display: "inline-flex" }}
                            >
                                Launch {current.label} Workspace <ArrowRight size={15} />
                            </Link>
                        </div>
                        <ul className="landing-bullet-list">
                            {current.bullets.map((b) => (
                                <li key={b}>
                                    <Check size={16} /> <span>{b}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>
            </section>

            {/* CORE CAPABILITIES */}
            <section id="capabilities" className="landing-section landing-section-alt">
                <div className="landing-container">
                    <div className="landing-section-head">
                        <span className="eyebrow">UNIFIED ENTERPRISE CORE</span>
                        <h2>Every department connected to one source of truth.</h2>
                    </div>
                    <div className="landing-cap-grid">
                        {CORE_CAPABILITIES.map((c) => {
                            const Icon = c.icon;
                            return (
                                <div className="landing-cap-card" key={c.title}>
                                    <div className="landing-cap-icon"><Icon size={20} /></div>
                                    <h3>{c.title}</h3>
                                    <p>{c.detail}</p>
                                </div>
                            );
                        })}
                    </div>
                </div>
            </section>

            {/* PRICING */}
            <section id="pricing" className="landing-section">
                <div className="landing-container">
                    <div className="landing-section-head">
                        <span className="eyebrow">TRANSPARENT PLANS</span>
                        <h2>Start small or deploy across your entire group.</h2>
                        <p className="muted">
                            Flexible tiers designed for Zimbabwean SMEs, multi-branch enterprises,
                            and regulated institutions. Upgrade or add modules anytime.
                        </p>
                    </div>

                    <div className="landing-pricing-grid">
                        {PLANS.map((plan) => (
                            <div
                                key={plan.key}
                                className={`landing-price-card ${plan.highlighted ? "featured" : ""}`}
                            >
                                <span className="landing-price-badge">{plan.badge}</span>
                                <h3>{plan.name}</h3>
                                <div className="landing-price-amount">
                                    <strong>{plan.price}</strong>
                                    <span>{plan.cadence}</span>
                                </div>
                                <p className="landing-price-desc">{plan.description}</p>
                                <ul>
                                    {plan.features.map((feat) => (
                                        <li key={feat}>
                                            <Check size={15} /> <span>{feat}</span>
                                        </li>
                                    ))}
                                </ul>
                                <div className="landing-price-actions">
                                    {plan.href.startsWith("mailto:") || plan.href.startsWith("#") ? (
                                        <a href={plan.href} className="landing-btn-primary wide-btn">
                                            <Mail size={15} /> {plan.ctaLabel}
                                        </a>
                                    ) : (
                                        <Link href={plan.href} className="landing-btn-primary wide-btn">
                                            {plan.ctaLabel} <ArrowRight size={15} />
                                        </Link>
                                    )}
                                    {plan.secondaryHref && (
                                        <Link href={plan.secondaryHref} className="landing-btn-outline wide-btn">
                                            Or Start Enterprise Trial
                                        </Link>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* WEB + DESKTOP / MOBILE APP */}
            <section id="apps" className="landing-section landing-section-alt">
                <div className="landing-container landing-app-banner">
                    <div>
                        <span className="eyebrow">ANYWHERE ACCESS</span>
                        <h2>Use in your browser or install as a Desktop &amp; Mobile App.</h2>
                        <p className="muted">
                            Sign up on <strong>betterlinkone.com</strong> and enter your workspace
                            immediately—no heavy installers required. Pin Betterlink One to your
                            Windows/Mac desktop or Android/iPhone home screen in one click.
                            Microfinance tenants also receive a branded Client Mobile Loan App
                            automatically.
                        </p>
                    </div>
                    <div className="landing-app-badges">
                        <div><Monitor size={20} /> <strong>Desktop App</strong><span>Windows &amp; macOS PWA</span></div>
                        <div><Smartphone size={20} /> <strong>Mobile Ready</strong><span>Android &amp; iOS Home Screen</span></div>
                    </div>
                </div>
            </section>

            {/* CONTACT & DEMO FORM */}
            <section id="contact" className="landing-section">
                <div className="landing-container landing-contact-grid">
                    <div>
                        <span className="eyebrow">TALK TO OUR TEAM</span>
                        <h2>Request a live demo or enterprise quote.</h2>
                        <p className="muted">
                            Tell us about your organisation and our Harare team will reach out
                            with a tailored walkthrough. Every inquiry is routed straight to our
                            sales, support, and executive desk.
                        </p>
                        <div className="landing-contact-emails">
                            {contactEmails.map((em) => (
                                <a key={em} href={`mailto:${em}`}>
                                    <Mail size={15} /> {em}
                                </a>
                            ))}
                        </div>
                        {whatsappNumber && (
                            <a
                                href={whatsappHref}
                                target="_blank"
                                rel="noreferrer"
                                className="landing-wa-inline"
                            >
                                <MessageCircle size={17} /> Quick Chat on WhatsApp
                            </a>
                        )}
                    </div>

                    <form className="landing-contact-form" onSubmit={submitContact}>
                        {/* Honeypot */}
                        <input
                            type="text"
                            name="website"
                            value={contact.website}
                            onChange={(e) => setContact({ ...contact, website: e.target.value })}
                            style={{ display: "none" }}
                            tabIndex={-1}
                            autoComplete="off"
                        />
                        <div className="landing-form-row">
                            <label className="field">
                                Full Name *
                                <input
                                    required
                                    value={contact.name}
                                    onChange={(e) => setContact({ ...contact, name: e.target.value })}
                                    placeholder="e.g. Tatenda Moyo"
                                />
                            </label>
                            <label className="field">
                                Company / Organisation
                                <input
                                    value={contact.company}
                                    onChange={(e) => setContact({ ...contact, company: e.target.value })}
                                    placeholder="e.g. Horizon Construction Pvt Ltd"
                                />
                            </label>
                        </div>
                        <div className="landing-form-row">
                            <label className="field">
                                Work Email *
                                <input
                                    type="email"
                                    required
                                    value={contact.email}
                                    onChange={(e) => setContact({ ...contact, email: e.target.value })}
                                    placeholder="you@company.co.zw"
                                />
                            </label>
                            <label className="field">
                                Phone / WhatsApp
                                <input
                                    value={contact.phone}
                                    onChange={(e) => setContact({ ...contact, phone: e.target.value })}
                                    placeholder="+263 77..."
                                />
                            </label>
                        </div>
                        <div className="landing-form-row">
                            <label className="field">
                                Industry Sector
                                <select
                                    value={contact.industry}
                                    onChange={(e) => setContact({ ...contact, industry: e.target.value })}
                                >
                                    <option>General Enterprise</option>
                                    <option>Construction &amp; Civil Engineering</option>
                                    <option>Microfinance Institution (RBZ)</option>
                                    <option>Law Firm / Company Secretary</option>
                                    <option>Tobacco Contracting / Agriculture</option>
                                    <option>Fertiliser / Seed / Agro-Inputs</option>
                                    <option>Manufacturing &amp; Retail</option>
                                </select>
                            </label>
                            <label className="field">
                                Inquiry Type
                                <select
                                    value={contact.topic}
                                    onChange={(e) => setContact({ ...contact, topic: e.target.value })}
                                >
                                    <option value="demo">Book a Product Demo</option>
                                    <option value="sales">Sales &amp; Plan Pricing</option>
                                    <option value="enterprise">Enterprise / Custom Deployment</option>
                                    <option value="support">Technical Support</option>
                                    <option value="general">General Question</option>
                                </select>
                            </label>
                        </div>
                        <label className="field">
                            How can we help? *
                            <textarea
                                rows={4}
                                required
                                value={contact.message}
                                onChange={(e) => setContact({ ...contact, message: e.target.value })}
                                placeholder="Tell us your number of branches, modules of interest, or questions…"
                            />
                        </label>
                        {contactErr && <div className="notice error">{contactErr}</div>}
                        {contactOk && <div className="notice success">{contactOk}</div>}
                        <button
                            type="submit"
                            className="landing-btn-primary wide-btn"
                            disabled={sending}
                            style={{ marginTop: 10, cursor: "pointer" }}
                        >
                            <Send size={15} /> {sending ? "Sending…" : "Send Message to Betterlink One"}
                        </button>
                    </form>
                </div>
            </section>

            {/* FOOTER */}
            <footer className="landing-footer">
                <div className="landing-container landing-footer-inner">
                    <div>
                        <div className="brand landing-brand" style={{ color: "#fff" }}>
                            <BrandMark size={26} /> Betterlink One
                            <span className="landing-dot">.</span>
                        </div>
                        <p>
                            Built by Betterlink Industries Private Limited · Harare, Zimbabwe.
                        </p>
                    </div>
                    <div className="landing-footer-links">
                        <div>
                            <strong>Contact</strong>
                            {contactEmails.map((em) => (
                                <a key={em} href={`mailto:${em}`}>{em}</a>
                            ))}
                        </div>
                        <div>
                            <strong>Workspace</strong>
                            <Link href="/login">Sign in</Link>
                            <Link href="/register">Create Organisation</Link>
                        </div>
                    </div>
                </div>
                <div className="landing-container landing-footer-bottom">
                    © {new Date().getFullYear()} Betterlink Industries Private Limited. All rights reserved.
                </div>
            </footer>

            {/* FLOATING WHATSAPP QUICK-CHAT */}
            <a
                href={whatsappHref}
                target={whatsappNumber ? "_blank" : undefined}
                rel={whatsappNumber ? "noreferrer" : undefined}
                className="landing-whatsapp-fab"
                aria-label="Chat with Betterlink One on WhatsApp"
            >
                <MessageCircle size={20} />
                <span>WhatsApp Chat</span>
            </a>
        </div>
    );
}
