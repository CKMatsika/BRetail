import React, { Suspense, lazy, useState } from "react";
import ErrorBoundary from "../components/ErrorBoundary";
import { BrandMark } from "../components/BrandMark";
import CompanyLogo from "./CompanyLogo";
import Inventory, { InventoryProps } from "./Inventory";
import Pos, { PosProps } from "./Pos";
import Accounting, { AccountingData } from "./Accounting";
import Trade, { TradeData } from "./Trade";
import Hr, { HrData } from "./Hr";
import Payroll, { PayrollData } from "./Payroll";
import Manufacturing from "./Manufacturing";
import DeviceManager from "./DeviceManager";
import Reports, { AnalyticsData } from "./Reports";
import Loyalty, { LoyaltyData } from "./Loyalty";
import ComplianceCenter, { ComplianceData } from "../components/ComplianceCenter";
import TenderRegistry, { TenderData } from "../components/TenderRegistry";
import DocumentHub, { DocumentHubData } from "../components/DocumentHub";
import ProjectsHub, { ProjectsData } from "../components/ProjectsHub";
import CrmHub, { CrmData } from "../components/CrmHub";
import SignaturesHub, { SignaturesData } from "../components/SignaturesHub";
import RecurringBillingHub, { RecurringData } from "../components/RecurringBillingHub";
import ServiceDeskHub, { ServiceDeskData } from "../components/ServiceDeskHub";
import FixedAssetsHub, { FixedAssetsData } from "../components/FixedAssetsHub";
import CampaignsHub, { CampaignsData } from "../components/CampaignsHub";
import FiscalisationHub from "../components/FiscalisationHub";
import StatutoriesHub, { StatutoriesData } from "../components/StatutoriesHub";
import type { ConstructionQsData } from "../components/ConstructionQsHub";
import type { ConstructionSiteData } from "../components/ConstructionSiteHub";
import type { ConstructionPmData } from "../components/ConstructionPmHub";
import type { LegalPracticeData } from "../components/LegalPracticeHub";
import type { LegalAiData } from "../components/LegalAiHub";
import type { GovernanceData } from "../components/CorporateGovernanceHub";
import type { StrategyData } from "../components/StrategyHub";
import type { MfiLendingData } from "../components/MicrofinanceLendingHub";
import type { MfiPortfolioData } from "../components/MicrofinancePortfolioHub";
import type { TobaccoData } from "../components/TobaccoContractHub";
import type { FertiliserData } from "../components/FertiliserPlantHub";
import type { FreightData } from "../components/LogisticsFreightHub";
import type { FuelForecourtData } from "../components/FuelForecourtHub";
import type { AuditPracticeData } from "../components/AuditPracticeHub";
import type { InternalAuditData } from "../components/InternalAuditHub";
import type { RealEstateData } from "../components/RealEstateHub";
import type { AssetManagementData } from "../components/AssetManagementHub";
import type { FarmEstateData } from "../components/FarmEstateHub";
import type { MedicalPracticeData } from "../components/MedicalPracticeHub";

const ConstructionQsHub = lazy(() => import("../components/ConstructionQsHub"));
const ConstructionSiteHub = lazy(() => import("../components/ConstructionSiteHub"));
const ConstructionPmHub = lazy(() => import("../components/ConstructionPmHub"));
const LegalPracticeHub = lazy(() => import("../components/LegalPracticeHub"));
const LegalAiHub = lazy(() => import("../components/LegalAiHub"));
const CorporateGovernanceHub = lazy(() => import("../components/CorporateGovernanceHub"));
const StrategyHub = lazy(() => import("../components/StrategyHub"));
const MicrofinanceLendingHub = lazy(() => import("../components/MicrofinanceLendingHub"));
const MicrofinancePortfolioHub = lazy(() => import("../components/MicrofinancePortfolioHub"));
const TobaccoContractHub = lazy(() => import("../components/TobaccoContractHub"));
const FertiliserPlantHub = lazy(() => import("../components/FertiliserPlantHub"));
const LogisticsFreightHub = lazy(() => import("../components/LogisticsFreightHub"));
const FuelForecourtHub = lazy(() => import("../components/FuelForecourtHub"));
const AuditPracticeHub = lazy(() => import("../components/AuditPracticeHub"));
const InternalAuditHub = lazy(() => import("../components/InternalAuditHub"));
const RealEstateHub = lazy(() => import("../components/RealEstateHub"));
const AssetManagementHub = lazy(() => import("../components/AssetManagementHub"));
const FarmEstateHub = lazy(() => import("../components/FarmEstateHub"));
const MedicalPracticeHub = lazy(() => import("../components/MedicalPracticeHub"));
const SchoolSisHub = lazy(() => import("../components/SchoolSisHub"));
const SchoolAcademicsHub = lazy(() => import("../components/SchoolAcademicsHub"));
const WaterCatchmentHub = lazy(() => import("../components/WaterCatchmentHub"));
import DivisionsManager from "../components/DivisionsManager";
import { CommandCenterBar } from "../components/CommandCenterBar";
import { ActionRemindersPortlet } from "../components/ActionRemindersPortlet";
import AiTourGuide from "../components/AiTourGuide";
import { useDialog } from "../useDialog";
import { Link, router, useForm, usePage } from "@inertiajs/react";
import {
    ShoppingBag,
    BookOpen,
    BarChart3,
    Truck,
    Landmark,
    ArrowLeftRight,
    LayoutDashboard,
    Building2,
    Users,
    Boxes,
    Settings,
    ShieldCheck,
    ArrowUpRight,
    Plus,
    Check,
    ChevronRight,
    Menu,
    X,
    LogOut,
    Sun,
    Moon,
    Warehouse,
    Activity,
    ArrowRight,
    Smartphone,
    Award,
    Factory,
    FileSpreadsheet,
    FolderKanban,
    Target,
    PenTool,
    Repeat,
    Wrench,
    Car,
    Megaphone,
    QrCode,
    Scale,
    Compass,
    HardHat,
    Briefcase,
    Sparkles,
    Gavel,
    Layers,
} from "lucide-react";
type Branch = {
    id: number;
    name: string;
    code: string;
    address: string | null;
    active: boolean;
    warehouses: { id: number; name: string }[];
};
type Module = {
    id: number;
    key: string;
    name: string;
    phase: number;
    available?: boolean;
    enabled: boolean;
    settings: { preferred?: boolean };
};
type Person = {
    id: number;
    name: string;
    email: string;
    active: boolean;
    role: string;
    role_id: number;
    branch_ids: number[];
};
type Props = InventoryProps &
    PosProps & {
        section: string;
        accounting?: AccountingData;
        trade?: TradeData;
        hr?: HrData;
        payroll?: PayrollData;
        analytics?: AnalyticsData;
        loyalty?: LoyaltyData;
        compliance?: ComplianceData;
        manufacturing?: React.ComponentProps<typeof Manufacturing>["data"];
        tenders_data?: TenderData;
        documents_data?: DocumentHubData;
        projects_data?: ProjectsData;
        crm_data?: CrmData;
        signatures_data?: SignaturesData;
        recurring_data?: RecurringData;
        servicedesk_data?: ServiceDeskData;
        assets_data?: FixedAssetsData;
        campaigns_data?: CampaignsData;
        statutories_data?: StatutoriesData;
        construction_qs_data?: ConstructionQsData;
        construction_site_data?: ConstructionSiteData;
        construction_pm_data?: ConstructionPmData;
        legal_practice_data?: LegalPracticeData;
        legal_ai_data?: LegalAiData;
        governance_data?: GovernanceData;
        strategy_data?: StrategyData;
        mfi_lending_data?: MfiLendingData;
        mfi_portfolio_data?: MfiPortfolioData;
        tobacco_data?: TobaccoData;
        fertiliser_data?: FertiliserData;
        freight_data?: FreightData;
        fuel_data?: FuelForecourtData;
        audit_practice_data?: AuditPracticeData;
        internal_audit_data?: InternalAuditData;
        real_estate_data?: RealEstateData;
        asset_mgmt_data?: AssetManagementData;
        user: { id: number; name: string };
        role: string;
        permissions: string[];
        company: {
            name: string;
            industry: string;
            logo_url?: string | null;
            base_currency: string;
            accepted_currencies: string[];
            settings: Record<string, any>;
        };
        branches: Branch[];
        modules: Module[];
        users?: Person[];
        roles?: { id: number; name: string; permissions: string[] }[];
        devices?: {
            id: number;
            device_uuid: string;
            name: string;
            platform: string;
            user: string;
            branch: string;
            last_seen_at: string | null;
            revoked_at: string | null;
        }[];
        events?: {
            id: number;
            action: string;
            subject: string;
            created_at: string;
        }[];
        flash?: { success?: string };
    };
const nav = [
    {
        key: "dashboard",
        label: "Overview",
        icon: LayoutDashboard,
        permission: "dashboard.view",
    },
    { key: "hr", label: "People & HR", icon: Users, permission: "hr.view" },
    {
        key: "payroll",
        label: "Payroll",
        icon: Activity,
        permission: "payroll.view",
    },
    {
        key: "currencies",
        label: "Currencies & transfers",
        icon: ArrowLeftRight,
        permission: "currencies.view",
    },
    {
        key: "purchasing",
        label: "Procurement",
        icon: Truck,
        permission: "purchasing.view",
    },
    {
        key: "tenders",
        label: "Tender management",
        icon: ShieldCheck,
        permission: "tenders.view",
    },
    { key: "compliance", label: "Compliance documents", icon: ShieldCheck, permission: "compliance.view" },
    { key: "documents", label: "Document management", icon: FileSpreadsheet, permission: "documents.view" },
    { key: "projects", label: "Projects & jobs", icon: FolderKanban, permission: "projects.view" },
    { key: "crm", label: "CRM & pipeline", icon: Target, permission: "crm.view" },
    { key: "signatures", label: "Digital signatures", icon: PenTool, permission: "signatures.view" },
    { key: "recurring", label: "Recurring billing", icon: Repeat, permission: "recurring.view" },
    { key: "servicedesk", label: "Service desk", icon: Wrench, permission: "servicedesk.view" },
    { key: "assets", label: "Assets & fleet", icon: Car, permission: "assets.view" },
    { key: "campaigns", label: "Campaigns", icon: Megaphone, permission: "campaigns.view" },
    { key: "fiscalisation", label: "Fiscalisation (VFD)", icon: QrCode, permission: "fiscalisation.view" },
    { key: "statutories", label: "Tax & Statutories", icon: Scale, permission: "statutories.view" },
    { key: "construction_qs", label: "QS, BOQs & IPCs", icon: Compass, permission: "construction.view" },
    { key: "construction_site", label: "Site Stores & BOQ", icon: Boxes, permission: "construction.view" },
    { key: "construction_pm", label: "Gantt, QA/QC & SHEQ", icon: HardHat, permission: "construction.view" },
    { key: "legal_practice", label: "Legal Practice & Trust", icon: Briefcase, permission: "legal.view" },
    { key: "legal_ai", label: "Legal AI Vault", icon: Sparkles, permission: "legal.view" },
    { key: "corporate_governance", label: "CoSec & Governance", icon: Gavel, permission: "governance.view" },
    { key: "strategy", label: "Strategy & OKRs", icon: Target, permission: "strategy.view" },
    { key: "microfinance_lending", label: "MFI Loans & Collections", icon: Landmark, permission: "mfi.view" },
    { key: "microfinance_portfolio", label: "MFI PAR & RBZ Risk", icon: ShieldCheck, permission: "mfi.view" },
    { key: "agri_tobacco", label: "Tobacco & TIMB", icon: Award, permission: "agri.view" },
    { key: "agri_fertiliser", label: "Fertiliser Plant", icon: Factory, permission: "agri.view" },
    { key: "logistics_freight", label: "Load Exchange & 3PL", icon: Truck, permission: "freight.view" },
    { key: "fuel_forecourt", label: "Fuel Forecourt", icon: Activity, permission: "fuel.view" },
    { key: "accounting_audit_practice", label: "Audit & Accounting Practice", icon: Briefcase, permission: "audit_practice.view" },
    { key: "internal_audit", label: "Internal Audit & AI Forensics", icon: ShieldCheck, permission: "internal_audit.view" },
    { key: "real_estate_property", label: "Real Estate & Property", icon: Building2, permission: "property.view" },
    { key: "asset_management", label: "Asset Management & Funds", icon: Landmark, permission: "asset_mgmt.view" },
    { key: "farm_estate", label: "Farm & Agricultural Estate", icon: Layers, permission: "inventory.view" },
    { key: "medical_practice", label: "Medical, Dental & Wound Care", icon: Activity, permission: "inventory.view" },
    { key: "school_sis", label: "School SIS & Boarding", icon: Users, permission: "dashboard.view" },
    { key: "school_academics", label: "Academics, Exams & Reports", icon: BookOpen, permission: "dashboard.view" },
    { key: "water_catchment", label: "Water Catchment (ICWRMS)", icon: Compass, permission: "dashboard.view" },
    { key: "manufacturing", label: "Manufacturing", icon: Factory, permission: "manufacturing.view" },
    {
        key: "sales",
        label: "Customers & sales",
        icon: ShoppingBag,
        permission: "sales.view",
    },
    {
        key: "accounting",
        label: "Accounting & finance",
        icon: BookOpen,
        permission: "accounting.view",
    },
    {
        key: "reports",
        label: "Reports & analytics",
        icon: BarChart3,
        permission: "reports.view",
    },
    {
        key: "loyalty",
        label: "Loyalty & promotions",
        icon: Award,
        permission: "loyalty.view",
    },
    {
        key: "pos",
        label: "Point of sale",
        icon: ShoppingBag,
        permission: "pos.view",
    },
    {
        key: "inventory",
        label: "Inventory",
        icon: Boxes,
        permission: "inventory.view",
    },
    {
        key: "branches",
        label: "Branches & warehouses",
        icon: Building2,
        permission: "branches.view",
    },
    {
        key: "team",
        label: "Team & access",
        icon: Users,
        permission: "users.view",
    },
    {
        key: "devices",
        label: "Devices",
        icon: Smartphone,
        permission: "devices.manage",
    },
    {
        key: "modules",
        label: "Modules",
        icon: Boxes,
        permission: "modules.view",
    },
    {
        key: "company",
        label: "Company settings",
        icon: Settings,
        permission: "company.view",
    },
    {
        key: "audit",
        label: "Activity log",
        icon: Activity,
        permission: "audit.view",
    },
];
const navigationOrder = [
    "dashboard",
    "pos",
    "sales",
    "purchasing",
    "tenders",
    "compliance",
    "documents",
    "projects",
    "crm",
    "signatures",
    "recurring",
    "servicedesk",
    "assets",
    "campaigns",
    "fiscalisation",
    "statutories",
    "construction_qs",
    "construction_site",
    "construction_pm",
    "legal_practice",
    "legal_ai",
    "corporate_governance",
    "strategy",
    "microfinance_lending",
    "microfinance_portfolio",
    "agri_tobacco",
    "agri_fertiliser",
    "logistics_freight",
    "fuel_forecourt",
    "accounting_audit_practice",
    "internal_audit",
    "real_estate_property",
    "asset_management",
    "farm_estate",
    "medical_practice",
    "school_sis",
    "school_academics",
    "water_catchment",
    "inventory",
    "manufacturing",
    "loyalty",
    "backoffice",
    "accounting",
    "reports",
    "currencies",
    "hr",
    "payroll",
    "branches",
    "team",
    "devices",
    "modules",
    "company",
    "audit",
];
const navigationGroup = (key: string) =>
    ["backoffice", "accounting", "reports", "currencies"].includes(key)
        ? "Finance & reporting"
        : ["hr", "payroll"].includes(key)
          ? "People"
          : [
                  "branches",
                  "team",
                  "devices",
                  "modules",
                  "company",
                  "audit",
              ].includes(key)
            ? "Administration"
            : "Operations";
function Errors({ errors }: { errors: Record<string, string | undefined> }) {
    return Object.keys(errors).length ? (
        <div className="notice error" role="alert">
            {Object.values(errors).join(" ")}
        </div>
    ) : null;
}
const newTaxProfileId = () =>
    globalThis.crypto?.randomUUID?.() ??
    "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, (c) => {
        const r = Math.random() * 16 | 0;
        return (c === "x" ? r : (r & 0x3) | 0x8).toString(16);
    });
function BranchForm({
    branch,
    onClose,
}: {
    branch?: Branch;
    onClose: () => void;
}) {
    useDialog(onClose);
    const f = useForm({
        name: branch?.name ?? "",
        code: branch?.code ?? "",
        address: branch?.address ?? "",
        warehouse_name: "Main warehouse",
        active: branch?.active ?? true,
    });
    return (
        <div className="modal-backdrop">
            <section
                className="modal"
                role="dialog"
                aria-modal="true"
                aria-label="Branch details"
            >
                <div className="section-heading">
                    <h2>{branch ? "Edit branch" : "A new place to grow"}</h2>
                    <button
                        className="icon-button"
                        onClick={onClose}
                        aria-label="Close"
                    >
                        <X />
                    </button>
                </div>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        branch
                            ? f.patch("/branches/" + branch.id, {
                                  onSuccess: onClose,
                              })
                            : f.post("/branches", { onSuccess: onClose });
                    }}
                >
                    {[
                        "name",
                        ...(branch ? [] : ["code", "warehouse_name"]),
                        "address",
                    ].map((k) => (
                        <label className="field" key={k}>
                            {k.replaceAll("_", " ")}
                            <input
                                autoFocus={k === "name"}
                                value={String(f.data[k as keyof typeof f.data])}
                                onChange={(e) =>
                                    f.setData(
                                        k as keyof typeof f.data,
                                        e.target.value as never,
                                    )
                                }
                            />
                        </label>
                    ))}
                    {branch && (
                        <label className="checkbox">
                            <input
                                type="checkbox"
                                checked={f.data.active}
                                onChange={(e) =>
                                    f.setData("active", e.target.checked)
                                }
                            />
                            Active branch
                        </label>
                    )}
                    <Errors errors={f.errors} />
                    <button className="primary" disabled={f.processing}>
                        Save branch
                    </button>
                </form>
            </section>
        </div>
    );
}
function TeamForm({
    person,
    roles,
    branches,
    onClose,
}: {
    person?: Person;
    roles: NonNullable<Props["roles"]>;
    branches: Branch[];
    onClose: () => void;
}) {
    useDialog(onClose);
    const f = useForm({
        name: person?.name ?? "",
        email: person?.email ?? "",
        password: "",
        role_id:
            person?.role_id ?? roles.find((r) => r.name === "Cashier")?.id ?? 0,
        active: person?.active ?? true,
        branch_ids: person?.branch_ids ?? ([] as number[]),
    });
    return (
        <div className="modal-backdrop">
            <section
                className="modal"
                role="dialog"
                aria-modal="true"
                aria-label="Team member"
            >
                <div className="section-heading">
                    <h2>{person ? "Manage access" : "Add a teammate"}</h2>
                    <button
                        className="icon-button"
                        onClick={onClose}
                        aria-label="Close"
                    >
                        <X />
                    </button>
                </div>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        person
                            ? f.patch("/team/" + person.id, {
                                  onSuccess: onClose,
                              })
                            : f.post("/team", { onSuccess: onClose });
                    }}
                >
                    {!person &&
                        (["name", "email", "password"] as const).map((k) => (
                            <label className="field" key={k}>
                                {k}
                                <input
                                    type={
                                        k === "password"
                                            ? "password"
                                            : k === "email"
                                              ? "email"
                                              : "text"
                                    }
                                    value={f.data[k]}
                                    onChange={(e) =>
                                        f.setData(k, e.target.value)
                                    }
                                />
                            </label>
                        ))}
                    <label className="field">
                        Role
                        <select
                            value={f.data.role_id}
                            onChange={(e) =>
                                f.setData("role_id", Number(e.target.value))
                            }
                        >
                            {roles.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <div className="notice">
                        Permissions:{" "}
                        {roles
                            .find((r) => r.id === f.data.role_id)
                            ?.permissions.join(", ")}
                    </div>
                    <p>Branch access</p>
                    {branches.map((b) => (
                        <label className="checkbox" key={b.id}>
                            <input
                                type="checkbox"
                                checked={f.data.branch_ids.includes(b.id)}
                                onChange={(e) =>
                                    f.setData(
                                        "branch_ids",
                                        e.target.checked
                                            ? [...f.data.branch_ids, b.id]
                                            : f.data.branch_ids.filter(
                                                  (id) => id !== b.id,
                                              ),
                                    )
                                }
                            />
                            {b.name}
                        </label>
                    ))}
                    {person && (
                        <label className="checkbox">
                            <input
                                type="checkbox"
                                checked={f.data.active}
                                onChange={(e) =>
                                    f.setData("active", e.target.checked)
                                }
                            />
                            Account active
                        </label>
                    )}
                    <Errors errors={f.errors} />
                    <button className="primary" disabled={f.processing}>
                        Save team member
                    </button>
                </form>
            </section>
        </div>
    );
}
function CompanyForm({
    company,
    editable,
}: {
    company: Props["company"];
    editable: boolean;
}) {
    const f = useForm({
        name: company.name,
        settings: {
            ...company.settings,
            tax_rates: Array.isArray(company.settings.tax_rates)
                ? company.settings.tax_rates.map((tax: any) => ({ ...tax, id: tax.id ?? newTaxProfileId() }))
                : [{ id: newTaxProfileId(), name: company.settings.tax_label || "VAT", rate: Number(company.settings.tax_rate || 0), type: Number(company.settings.tax_rate || 0) === 0 ? "zero" : "standard" }],
        },
    });
    return (
        <form
            className="panel settings-form"
            onSubmit={(e) => {
                e.preventDefault();
                f.patch("/company");
            }}
        >
            <h2>Business details</h2>
            <p className="muted">
                Keep your business identity and documents up to date.
            </p>
            <label className="field">
                Business name
                <input
                    disabled={!editable}
                    value={f.data.name}
                    onChange={(e) => f.setData("name", e.target.value)}
                />
            </label>
            <div className="form-grid">
                {[
                    { key: "registration", label: "Registration number" },
                    { key: "tax_id", label: "Tax ID" },
                    { key: "vat_number", label: "VAT Number" },
                    {
                        key: "contact_email",
                        label: "Contact email",
                        type: "email",
                    },
                    { key: "phone", label: "Contact number", type: "tel" },
                    {
                        key: "alternative_phone",
                        label: "Alternative contact number",
                        type: "tel",
                    },
                    { key: "receipt_footer", label: "Receipt footer" },
                    { key: "invoice_prefix", label: "Invoice prefix" },
                ].map(({ key, label, type }) => (
                    <label key={key} className="field">
                        {label}
                        <input
                            disabled={!editable}
                            type={type ?? "text"}
                            value={f.data.settings[key] ?? ""}
                            onChange={(e) =>
                                f.setData("settings", {
                                    ...f.data.settings,
                                    [key]: e.target.value,
                                })
                            }
                        />
                    </label>
                ))}
            </div>
            <label className="field">
                Company address
                <textarea
                    disabled={!editable}
                    rows={3}
                    maxLength={255}
                    value={f.data.settings.address ?? ""}
                    onChange={(e) =>
                        f.setData("settings", {
                            ...f.data.settings,
                            address: e.target.value,
                        })
                    }
                />
            </label>
            <section
                style={{
                    borderTop: "1px solid var(--line)",
                    paddingTop: 20,
                    marginTop: 20,
                }}
            >
                <h3>Invoice & quotation payment details</h3>
                <p className="muted">
                    Banking details appear near the bottom of invoices and
                    quotations.
                </p>
                <label className="field">
                    Banking details
                    <textarea
                        disabled={!editable}
                        rows={6}
                        maxLength={2000}
                        placeholder={
                            "Bank name: …\nAccount name: …\nAccount number: …\nBranch: …\nCurrency: …\nSWIFT / branch code: …"
                        }
                        value={f.data.settings.banking_details ?? ""}
                        onChange={(e) =>
                            f.setData("settings", {
                                ...f.data.settings,
                                banking_details: e.target.value,
                            })
                        }
                    />
                </label>
                <p className="muted">
                    Enter one detail per line. You can include multiple bank
                    accounts and their currencies. These details are not printed
                    on POS receipts.
                </p>
            </section>
            <section style={{ borderTop: "1px solid var(--line)", paddingTop: 20, marginTop: 20 }}>
                <h3>Commercial Document Controls (Invoicing &amp; GRV Policy)</h3>
                <p className="muted">Choose whether staff can create Invoices directly without a Quotation, or receive stock (GRV) directly without a Purchase Order.</p>
                <div style={{ display: "flex", flexDirection: "column", gap: 10, marginTop: 8 }}>
                    <label style={{ display: "flex", alignItems: "center", gap: 8, cursor: "pointer", fontSize: 13.5 }}>
                        <input
                            type="checkbox"
                            disabled={!editable}
                            checked={(f.data.settings.allow_direct_invoice_without_quote ?? true) !== false}
                            onChange={(e) => f.setData("settings", { ...f.data.settings, allow_direct_invoice_without_quote: e.target.checked })}
                        />
                        <span><strong>Allow Direct Customer Invoices without a Quotation</strong> (uncheck to require approved quotations first)</span>
                    </label>
                    <label style={{ display: "flex", alignItems: "center", gap: 8, cursor: "pointer", fontSize: 13.5 }}>
                        <input
                            type="checkbox"
                            disabled={!editable}
                            checked={(f.data.settings.allow_direct_grv_without_po ?? true) !== false}
                            onChange={(e) => f.setData("settings", { ...f.data.settings, allow_direct_grv_without_po: e.target.checked })}
                        />
                        <span><strong>Allow Direct Goods Received (GRV) without a Purchase Order</strong> (uncheck to enforce mandatory PO approval)</span>
                    </label>
                </div>
            </section>
            <section style={{ borderTop: "1px solid var(--line)", paddingTop: 20, marginTop: 20 }}>
                <h3>Tax settings</h3>
                <p className="muted">Set the tax rates available on sales and purchase documents. Use zero-rated for VAT at 0% and exempt for items outside VAT.</p>
                {(f.data.settings.tax_rates ?? []).map((tax: any, index: number) => (
                    <div className="form-grid" key={index} style={{ alignItems: "end" }}>
                        <label className="field">Tax name<input disabled={!editable} value={tax.name} onChange={(e) => { const rows = [...f.data.settings.tax_rates]; rows[index] = { ...tax, name: e.target.value }; f.setData("settings", { ...f.data.settings, tax_rates: rows }); }} /></label>
                        <label className="field">Type<select disabled={!editable} value={tax.type} onChange={(e) => { const type = e.target.value; const rows = [...f.data.settings.tax_rates]; rows[index] = { ...tax, type, rate: type === "zero" || type === "exempt" ? 0 : tax.rate }; f.setData("settings", { ...f.data.settings, tax_rates: rows }); }}><option value="standard">Standard rate</option><option value="zero">Zero-rated (0%)</option><option value="exempt">Exempt (0%)</option></select></label>
                        <label className="field">Rate %<input disabled={!editable || tax.type !== "standard"} type="number" min="0" max="100" step="0.0001" value={tax.rate} onChange={(e) => { const rows = [...f.data.settings.tax_rates]; rows[index] = { ...tax, rate: e.target.value }; f.setData("settings", { ...f.data.settings, tax_rates: rows }); }} /></label>
                        {editable && <button type="button" className="secondary" onClick={() => f.setData("settings", { ...f.data.settings, tax_rates: f.data.settings.tax_rates.filter((_: any, i: number) => i !== index) })}>Remove</button>}
                    </div>
                ))}
                {editable && <button type="button" className="secondary" onClick={() => f.setData("settings", { ...f.data.settings, tax_rates: [...f.data.settings.tax_rates, { id: newTaxProfileId(), name: "", rate: 0, type: "zero" }] })}>Add tax rate</button>}
            </section>
            <div className="notice">
                Base currency: {company.base_currency} · Accepted:{" "}
                {company.accepted_currencies.join(", ")}
                <br />
                Financial year: {company.settings.financial_year_start} · Tax:{" "}
                {company.settings.tax_label}, {company.settings.tax_rate}%<br />
                Industry: {company.industry}
            </div>
            <Errors errors={f.errors} />
            {editable && (
                <button className="primary" disabled={f.processing}>
                    Save changes
                </button>
            )}
        </form>
    );
}
export default function Workspace(p: Props) {
    const [menu, setMenu] = useState(false);
    const [dark, setDark] = useState(
        () =>
            (localStorage.getItem("betterlink-one-theme") ??
                localStorage.getItem("bretail-theme")) === "dark",
    );
    const [bm, setBm] = useState<Branch | true | null>(null);
    const [tm, setTm] = useState<Person | true | null>(null);
    const [search, setSearch] = useState("");
    const [failedLogo, setFailedLogo] = useState<string | null>(null);
    const [collapsedGroups, setCollapsedGroups] = useState<Record<string, boolean>>({});
    const toggleGroup = (g: string) =>
        setCollapsedGroups((prev) => ({ ...prev, [g]: !prev[g] }));
    const can = (s: string) =>
        p.permissions.includes("*") || p.permissions.includes(s);
    const visibleNav = nav
        .filter(
            (n) =>
                (can(n.permission) ||
                    (n.key === "backoffice" && can("sales.view"))) &&
                p.modules.some(
                    (m) =>
                        m.key ===
                            ((
                                {
                                    team: "access",
                                    devices: "access",
                                    company: "administration",
                                    modules: "administration",
                                    audit: "administration",
                                } as Record<string, string>
                            )[n.key] ?? n.key) && m.enabled,
                ),
        )
        .sort(
            (a, b) =>
                navigationOrder.indexOf(a.key) - navigationOrder.indexOf(b.key),
        );
    const title = nav.find((n) => n.key === p.section)?.label ?? "Overview";
    const errors = (usePage().props as any).errors ?? {};
    return (
        <div className={"workspace " + (dark ? "dark" : "")}>
            <aside className={"sidebar " + (menu ? "open" : "")}>
                <Link href="/dashboard" className="brand">
                    <BrandMark size={26} />
                    <span>
                        Betterlink One<span className="brand-dot">.</span>
                    </span>
                </Link>
                <div className="company-switch">
                    <span className="company-avatar">
                        {p.company.logo_url &&
                        failedLogo !== p.company.logo_url ? (
                            <img
                                src={p.company.logo_url}
                                alt="Company logo"
                                onError={() =>
                                    setFailedLogo(p.company.logo_url ?? null)
                                }
                                style={{
                                    width: "100%",
                                    height: "100%",
                                    objectFit: "contain",
                                }}
                            />
                        ) : (
                            p.company.name.slice(0, 2).toUpperCase()
                        )}
                    </span>
                    <div>
                        <strong>{p.company.name}</strong>
                        <small>Business workspace</small>
                    </div>
                    <span className="status-dot" />
                </div>
                <span className="nav-label">WORKSPACE</span>
                <nav>
                    {visibleNav.map((n, index, visible) => {
                        const group = navigationGroup(n.key);
                        const isNewGroup = index === 0 || navigationGroup(visible[index - 1].key) !== group;
                        const isActiveGroup = navigationGroup(p.section) === group;
                        const isCollapsed = !isActiveGroup && Boolean(collapsedGroups[group]);
                        return (
                            <React.Fragment key={n.key}>
                                {isNewGroup && (
                                    <button
                                        type="button"
                                        className="nav-section-label"
                                        onClick={() => toggleGroup(group)}
                                        style={{
                                            width: "100%",
                                            display: "flex",
                                            justifyContent: "space-between",
                                            alignItems: "center",
                                            border: "none",
                                            background: "transparent",
                                            cursor: "pointer",
                                            textAlign: "left",
                                        }}
                                    >
                                        <span>{group}</span>
                                        <span style={{ fontSize: 10, opacity: 0.65 }}>{isCollapsed ? "▸" : "▾"}</span>
                                    </button>
                                )}
                                {!isCollapsed && (
                                    <Link
                                        href={"/" + n.key}
                                        onClick={() => setMenu(false)}
                                        className={
                                            p.section === n.key ? "active" : ""
                                        }
                                    >
                                        <n.icon size={19} />
                                        {n.label}
                                        {p.section === n.key && (
                                            <span className="nav-active-dot" />
                                        )}
                                    </Link>
                                )}
                            </React.Fragment>
                        );
                    })}
                </nav>
                <div className="sidebar-bottom">
                    <div className="profile">
                        <span className="avatar">
                            {p.user.name
                                .split(" ")
                                .map((n) => n[0])
                                .slice(0, 2)
                                .join("")}
                        </span>
                        <div>
                            <strong>{p.user.name}</strong>
                            <small>{p.role}</small>
                        </div>
                        <button
                            className="icon-button"
                            aria-label="Sign out"
                            onClick={() => router.post("/logout")}
                        >
                            <LogOut size={17} />
                        </button>
                    </div>
                </div>
            </aside>
            {menu && (
                <button
                    className="mobile-overlay"
                    onClick={() => setMenu(false)}
                    aria-label="Close navigation"
                />
            )}
            <main className="main">
                <header className="topbar">
                    <div className="breadcrumbs">
                        <button
                            className="icon-button mobile-menu"
                            onClick={() => setMenu(!menu)}
                            aria-label="Open navigation"
                        >
                            <Menu />
                        </button>
                        <span>Workspace</span>
                        <ChevronRight size={14} />
                        <strong>{title}</strong>
                    </div>
                    <div className="topbar-right" style={{ display: "flex", alignItems: "center", gap: 8, flexWrap: "wrap" }}>
                        <CommandCenterBar
                            currentSection={p.section}
                            availableNav={visibleNav.map((n) => ({ key: n.key, label: n.label }))}
                            permissions={p.permissions}
                        />
                        <button
                            className="icon-button"
                            aria-label="Toggle colour theme"
                            onClick={() => {
                                localStorage.setItem(
                                    "betterlink-one-theme",
                                    dark ? "light" : "dark",
                                );
                                setDark(!dark);
                            }}
                        >
                            {dark ? <Sun size={18} /> : <Moon size={18} />}
                        </button>
                        <span className="currency-tag">
                            {p.company.base_currency}
                        </span>
                    </div>
                </header>
                <div className="content">
                    {p.flash?.success && (
                        <div className="notice success" role="status">
                            <Check size={17} />
                            {p.flash.success}
                        </div>
                    )}
                    <Errors errors={errors} />
                    <div className="page-heading">
                        <div>
                            <div className="eyebrow">
                                {p.section === "dashboard"
                                    ? "A CLEARER PICTURE, EVERY DAY"
                                    : "BUSINESS OPERATIONS"}
                            </div>
                            <h1>
                                {p.section === "dashboard"
                                    ? `Welcome back, ${p.user.name.split(" ")[0]}.`
                                    : title}
                            </h1>
                            <p className="muted">
                                {p.section === "dashboard"
                                    ? "Your next chapter starts with a strong foundation. Here’s where you stand."
                                    : p.section === "branches"
                                      ? "Every location. One connected business."
                                      : p.section === "team"
                                        ? "The right people, with the right access."
                                        : p.section === "reports"
                                          ? "A clear view of sales, stock, and financial performance."
                                          : p.section === "loyalty"
                                            ? "Reward customer visits with clear rules, consent, and a complete points history."
                                            : "A workspace that grows at your pace."}
                            </p>
                        </div>
                        {p.section === "branches" && can("branches.create") && (
                            <button
                                className="primary"
                                onClick={() => setBm(true)}
                            >
                                <Plus size={17} />
                                Add branch
                            </button>
                        )}
                        {p.section === "team" && can("users.configure") && (
                            <button
                                className="primary"
                                onClick={() => setTm(true)}
                            >
                                <Plus size={17} />
                                Add team member
                            </button>
                        )}
                    </div>
                    {p.section === "dashboard" && (
                        <>
                            <section className="welcome-banner">
                                <div>
                                    <span className="banner-tag">
                                        <span className="status-dot" />
                                        BUSINESS WORKSPACE
                                    </span>
                                    <h2>{p.company.name}</h2>
                                    <p>
                                        Manage daily operations, review your
                                        reports and keep your business records
                                        up to date.
                                    </p>
                                    {can("company.view") && (
                                        <Link
                                            className="banner-link"
                                            href="/company"
                                        >
                                            Review your business setup
                                            <ArrowRight size={16} />
                                        </Link>
                                    )}
                                </div>
                                <div className="banner-art" aria-hidden="true">
                                    <div className="orbit orbit-one" />
                                    <div className="orbit orbit-two" />
                                    <div className="art-main">
                                        <ShoppingBag size={44} />
                                    </div>
                                    <div className="art-small art-branch">
                                        <Building2 size={24} />
                                    </div>
                                    <div className="art-small art-team">
                                        <Users size={23} />
                                    </div>
                                    <div className="art-small art-check">
                                        <Check size={22} />
                                    </div>
                                </div>
                            </section>
                            <ActionRemindersPortlet />
                            <div className="stat-grid">
                                {[
                                    {
                                        label: "Branches",
                                        value: p.branches.length,
                                        detail: "Locations in your access",
                                        icon: Building2,
                                    },
                                    {
                                        label: "Warehouses",
                                        value: p.branches.reduce(
                                            (s, b) => s + b.warehouses.length,
                                            0,
                                        ),
                                        detail: "Ready for inventory",
                                        icon: Warehouse,
                                    },
                                    {
                                        label: "Active modules",
                                        value: p.modules.filter(
                                            (m) => m.enabled,
                                        ).length,
                                        detail: "Enabled for this company",
                                        icon: Boxes,
                                    },
                                    {
                                        label: "Base currency",
                                        value: p.company.base_currency,
                                        detail:
                                            p.company.accepted_currencies
                                                .length +
                                            " accepted currencies",
                                        icon: ShieldCheck,
                                    },
                                ].map((s) => (
                                    <section
                                        className="stat-card"
                                        key={s.label}
                                    >
                                        <div>
                                            <span>{s.label}</span>
                                            <s.icon size={19} />
                                        </div>
                                        <strong>{s.value}</strong>
                                        <small>{s.detail}</small>
                                    </section>
                                ))}
                            </div>
                            <div className="dashboard-grid">
                                <section className="panel">
                                    <div className="section-heading">
                                        <div>
                                            <h2>Your foundation checklist</h2>
                                            <p className="muted">
                                                The essentials, all in place.
                                            </p>
                                        </div>
                                        <span className="soft-badge">
                                            3 of 3 ready
                                        </span>
                                    </div>
                                    <div className="checklist">
                                        {[
                                            {
                                                title: "Company profile created",
                                                detail:
                                                    p.company.name +
                                                    " · " +
                                                    p.company.base_currency +
                                                    " base currency",
                                                url: "company",
                                                permission: "company.view",
                                            },
                                            {
                                                title: "First branch connected",
                                                detail:
                                                    p.branches[0]?.name ??
                                                    "No branch assigned",
                                                url: "branches",
                                                permission: "branches.view",
                                            },
                                            {
                                                title: "Secure access configured",
                                                detail: "Role permissions and tenant isolation are active",
                                                url: "team",
                                                permission: "users.view",
                                            },
                                        ].map((item) => (
                                            <div
                                                className="checklist-row"
                                                key={item.title}
                                            >
                                                <span className="check-icon">
                                                    <Check size={16} />
                                                </span>
                                                <div>
                                                    <strong>
                                                        {item.title}
                                                    </strong>
                                                    <small>{item.detail}</small>
                                                </div>
                                                {can(item.permission) && (
                                                    <Link
                                                        href={"/" + item.url}
                                                        aria-label={
                                                            "View " + item.title
                                                        }
                                                    >
                                                        <ArrowUpRight
                                                            size={18}
                                                        />
                                                    </Link>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </section>
                                <section className="panel next-panel">
                                    <span className="mini-icon">
                                        <Boxes size={23} />
                                    </span>
                                    <span className="eyebrow">
                                        WORKSPACE TOOLS
                                    </span>
                                    <h2>
                                        Manage your
                                        <br />
                                        operations.
                                    </h2>
                                    <p className="muted">
                                        Keep daily work organized across the
                                        modules enabled for your business.
                                    </p>
                                    {can("modules.view") && (
                                        <Link href="/modules">
                                            Manage modules
                                            <ArrowRight size={16} />
                                        </Link>
                                    )}
                                </section>
                            </div>
                            <section className="panel">
                                <div className="section-heading">
                                    <div>
                                        <h2>A home for every branch</h2>
                                        <p className="muted">
                                            Your connected locations at a
                                            glance.
                                        </p>
                                    </div>
                                    {can("branches.view") && (
                                        <Link
                                            className="text-link"
                                            href="/branches"
                                        >
                                            View branches
                                            <ArrowRight size={16} />
                                        </Link>
                                    )}
                                </div>
                                <div className="branch-preview">
                                    {p.branches.slice(0, 3).map((b) => (
                                        <div key={b.id}>
                                            <span className="branch-icon">
                                                <Building2 size={21} />
                                            </span>
                                            <div>
                                                <strong>{b.name}</strong>
                                                <small>
                                                    {b.warehouses.length}{" "}
                                                    warehouse · {b.code}
                                                </small>
                                            </div>
                                            <span className="soft-badge">
                                                {b.active
                                                    ? "Active"
                                                    : "Inactive"}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            </section>
                        </>
                    )}
                    {p.section === "branches" && (
                        <>
                        <DivisionsManager canManage={can("branches.manage") || can("branches.create")} />
                        <section className="panel">
                            <div className="section-heading">
                                <h2>
                                    Branch directory{" "}
                                    <span className="count">
                                        {p.branches.length}
                                    </span>
                                </h2>
                                <input
                                    className="search"
                                    placeholder="Find a branch…"
                                    aria-label="Find a branch"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>
                            <div className="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Branch</th>
                                            <th>Code</th>
                                            <th>Warehouse</th>
                                            <th>Status</th>
                                            <th />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {p.branches
                                            .filter((b) =>
                                                (b.name + " " + b.code)
                                                    .toLowerCase()
                                                    .includes(
                                                        search.toLowerCase(),
                                                    ),
                                            )
                                            .map((b) => (
                                                <tr key={b.id}>
                                                    <td>
                                                        <strong>
                                                            {b.name}
                                                        </strong>
                                                        <small>
                                                            {b.address ||
                                                                "No address added"}
                                                        </small>
                                                    </td>
                                                    <td>{b.code}</td>
                                                    <td>
                                                        {b.warehouses
                                                            .map((w) => w.name)
                                                            .join(", ")}
                                                    </td>
                                                    <td>
                                                        <span className="soft-badge">
                                                            {b.active
                                                                ? "Active"
                                                                : "Inactive"}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        {can(
                                                            "branches.edit",
                                                        ) && (
                                                            <button
                                                                className="secondary"
                                                                onClick={() =>
                                                                    setBm(b)
                                                                }
                                                            >
                                                                Edit
                                                            </button>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                        </>
                    )}
                    {p.section === "team" && (
                        <section className="panel">
                            <h2>
                                Your team{" "}
                                <span className="count">{p.users?.length}</span>
                            </h2>
                            <div className="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Team member</th>
                                            <th>Role</th>
                                            <th>Branch access</th>
                                            <th>Status</th>
                                            <th />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {p.users?.map((u) => (
                                            <tr key={u.id}>
                                                <td>
                                                    <strong>{u.name}</strong>
                                                    <small>{u.email}</small>
                                                </td>
                                                <td>{u.role}</td>
                                                <td>
                                                    {u.branch_ids
                                                        .map(
                                                            (id) =>
                                                                p.branches.find(
                                                                    (b) =>
                                                                        b.id ===
                                                                        id,
                                                                )?.name,
                                                        )
                                                        .filter(Boolean)
                                                        .join(", ") ||
                                                        "Company-wide"}
                                                </td>
                                                <td>
                                                    {u.active
                                                        ? "Active"
                                                        : "Inactive"}
                                                </td>
                                                <td>
                                                    {can("users.configure") &&
                                                        u.id !== p.user.id && (
                                                            <button
                                                                className="secondary"
                                                                onClick={() =>
                                                                    setTm(u)
                                                                }
                                                            >
                                                                Manage
                                                            </button>
                                                        )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}
                    {p.section === "devices" && (
                        <DeviceManager
                            devices={p.devices ?? []}
                            branches={p.branches.map((branch) => ({
                                id: branch.id,
                                name: branch.name,
                            }))}
                        />
                    )}
                    {p.section === "modules" && (
                        <>
                            <section className="panel" style={{ background: "#f0fdf4", borderColor: "#86efac" }}>
                                <div style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "center", gap: 12 }}>
                                    <div>
                                        <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#145e4b" }}>
                                            SMART SECTOR MODULE ADVISOR
                                        </div>
                                        <h2 style={{ margin: "4px 0 4px" }}>
                                            Recommended for {(p.templates?.[p.company.industry] as any)?.label ?? p.company.industry}
                                        </h2>
                                        <p className="muted" style={{ margin: 0 }}>
                                            {(p.templates?.[p.company.industry] as any)?.tagline ?? "Pick your organization type to auto-enable the ideal module bundle. You can still toggle any individual module below."}
                                        </p>
                                    </div>
                                    {can("modules.configure") && (
                                        <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
                                            <select
                                                defaultValue={p.company.industry}
                                                onChange={(e) =>
                                                    router.post("/modules/apply-preset", { industry: e.target.value })
                                                }
                                            >
                                                {Object.entries(p.templates ?? {}).map(([k, v]: [string, any]) => (
                                                    <option key={k} value={k}>
                                                        Switch &amp; Apply: {v.label}
                                                    </option>
                                                ))}
                                            </select>
                                            <button
                                                type="button"
                                                className="primary"
                                                onClick={() =>
                                                    router.post("/modules/apply-preset", { industry: p.company.industry })
                                                }
                                            >
                                                Enable Recommended Bundle
                                            </button>
                                        </div>
                                    )}
                                </div>
                            </section>
                            <section className="panel">
                                <h2>Your foundation</h2>
                                <p className="muted">
                                    Required modules keep your workspace
                                    reliable.
                                </p>
                                <div className="module-grid">
                                    {p.modules
                                        .filter((m) => m.phase === 1)
                                        .map((m) => (
                                            <div
                                                className="module-card"
                                                key={m.key}
                                            >
                                                <ShieldCheck size={21} />
                                                <h3>{m.name}</h3>
                                                <span className="soft-badge">
                                                    Enabled · required
                                                </span>
                                            </div>
                                        ))}
                                </div>
                            </section>
                            <section className="panel">
                                <h2>Optional modules</h2>
                                <p className="muted">
                                    Enable the tools your organization uses.
                                </p>
                                <div className="module-grid">
                                    {p.modules
                                        .filter(
                                            (m) => m.phase > 1 && m.available,
                                        )
                                        .map((m) => (
                                            <div
                                                className="module-card"
                                                key={m.key}
                                            >
                                                <h3>{m.name}</h3>
                                                <span className="muted">
                                                    {m.enabled
                                                        ? "Enabled"
                                                        : "Available"}
                                                </span>
                                                {m.available &&
                                                    can(
                                                        "modules.configure",
                                                    ) && (
                                                        <button
                                                            className="secondary"
                                                            onClick={() =>
                                                                router.patch(
                                                                    "/modules/" +
                                                                        m.key,
                                                                    {
                                                                        enabled:
                                                                            !m.enabled,
                                                                        preferred:
                                                                            !!m
                                                                                .settings
                                                                                .preferred,
                                                                    },
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            {(m.enabled
                                                                ? "Disable "
                                                                : "Enable ") +
                                                                m.name.toLowerCase()}
                                                        </button>
                                                    )}
                                            </div>
                                        ))}
                                </div>
                            </section>
                        </>
                    )}
                    <ErrorBoundary scope="module" moduleName={p.section} resetKey={p.section}>
                    <Suspense fallback={<div className="panel" style={{ padding: 28, textAlign: "center", color: "#64748b" }}>Loading module…</div>}>
                    {p.section === "pos" && p.pos && (
                        <Pos pos={p.pos} permissions={p.permissions} />
                    )}
                    {p.section === "accounting" && p.accounting && (
                        <Accounting
                            initial={p.accounting}
                            permissions={p.permissions}
                        />
                    )}
                    {p.section === "hr" && p.hr && <Hr initial={p.hr} />}
                    {p.section === "payroll" && p.payroll && (
                        <Payroll initial={p.payroll} />
                    )}
                    {p.section === "reports" && p.analytics && (
                        <Reports
                            initial={p.analytics}
                            permissions={p.permissions}
                        />
                    )}
                    {p.section === "loyalty" && p.loyalty && (
                        <Loyalty initial={p.loyalty} />
                    )}
                    {["purchasing", "sales", "backoffice"].includes(
                        p.section,
                    ) &&
                        p.trade && (
                            <Trade
                                key={p.section}
                                section={p.section}
                                initial={p.trade}
                                permissions={p.permissions}
                                onAreaChange={(area) =>
                                    router.visit("/" + area)
                                }
                                showBackoffice={p.modules.some(
                                    (m) => m.key === "backoffice" && m.enabled,
                                )}
                            />
                        )}
                    {p.section === "inventory" && (
                        <Inventory
                            {...p}
                            baseCurrency={p.company.base_currency}
                        />
                    )}
                    {p.section === "manufacturing" && p.manufacturing && <Manufacturing data={p.manufacturing} />}
                    {p.section === "company" && (
                        <>
                            <CompanyForm company={p.company} editable={can("company.configure")} />
                            {can("company.configure") && <CompanyLogo logoUrl={p.company.logo_url} />}
                            <DivisionsManager canManage={can("company.configure") || can("branches.manage") || can("branches.create")} />
                        </>
                    )}
                    {p.section === "compliance" && p.compliance && (
                        <ComplianceCenter initialData={p.compliance} canManage={can("compliance.manage")} />
                    )}
                    {p.section === "tenders" && (
                        <TenderRegistry
                            initialData={p.tenders_data}
                            complianceData={p.compliance}
                            canManage={can("tenders.manage")}
                            canManageCompliance={can("compliance.manage")}
                        />
                    )}
                    {p.section === "documents" && (
                        <DocumentHub
                            initialData={p.documents_data}
                            canUpload={can("documents.upload")}
                            canProcess={can("documents.process")}
                        />
                    )}
                    {p.section === "projects" && (
                        <ProjectsHub
                            initialData={p.projects_data}
                            canManage={can("projects.manage")}
                        />
                    )}
                    {p.section === "crm" && (
                        <CrmHub
                            initialData={p.crm_data}
                            canManage={can("crm.manage")}
                        />
                    )}
                    {p.section === "signatures" && (
                        <SignaturesHub
                            initialData={p.signatures_data}
                            canManage={can("signatures.manage")}
                        />
                    )}
                    {p.section === "recurring" && (
                        <RecurringBillingHub
                            initialData={p.recurring_data}
                            canManage={can("recurring.manage")}
                        />
                    )}
                    {p.section === "servicedesk" && (
                        <ServiceDeskHub
                            initialData={p.servicedesk_data}
                            canManage={can("servicedesk.manage")}
                        />
                    )}
                    {p.section === "assets" && (
                        <FixedAssetsHub
                            initialData={p.assets_data}
                            canManage={can("assets.manage")}
                        />
                    )}
                    {p.section === "campaigns" && (
                        <CampaignsHub
                            initialData={p.campaigns_data}
                            canManage={can("campaigns.manage")}
                        />
                    )}
                    {p.section === "fiscalisation" && (
                        <FiscalisationHub
                            canManage={can("fiscalisation.manage")}
                        />
                    )}
                    {p.section === "statutories" && (
                        <StatutoriesHub
                            initialData={p.statutories_data}
                            canManage={can("statutories.manage")}
                        />
                    )}
                    {p.section === "construction_qs" && (
                        <ConstructionQsHub
                            initialData={p.construction_qs_data}
                            canManage={can("construction.manage")}
                        />
                    )}
                    {p.section === "construction_site" && (
                        <ConstructionSiteHub
                            initialData={p.construction_site_data}
                            canManage={can("construction.manage")}
                        />
                    )}
                    {p.section === "construction_pm" && (
                        <ConstructionPmHub
                            initialData={p.construction_pm_data}
                            canManage={can("construction.manage")}
                        />
                    )}
                    {p.section === "legal_practice" && (
                        <LegalPracticeHub
                            initialData={p.legal_practice_data}
                            canManage={can("legal.manage")}
                        />
                    )}
                    {p.section === "legal_ai" && (
                        <LegalAiHub
                            initialData={p.legal_ai_data}
                            canManage={can("legal.manage")}
                        />
                    )}
                    {p.section === "corporate_governance" && (
                        <CorporateGovernanceHub
                            initialData={p.governance_data}
                            canManage={can("governance.manage")}
                        />
                    )}
                    {p.section === "strategy" && (
                        <StrategyHub initialData={p.strategy_data} />
                    )}
                    {p.section === "microfinance_lending" && (
                        <MicrofinanceLendingHub initialData={p.mfi_lending_data} />
                    )}
                    {p.section === "microfinance_portfolio" && (
                        <MicrofinancePortfolioHub initialData={p.mfi_portfolio_data} />
                    )}
                    {p.section === "agri_tobacco" && (
                        <TobaccoContractHub initialData={p.tobacco_data} />
                    )}
                    {p.section === "agri_fertiliser" && (
                        <FertiliserPlantHub initialData={p.fertiliser_data} />
                    )}
                    {p.section === "logistics_freight" && (
                        <LogisticsFreightHub initialData={p.freight_data} />
                    )}
                    {p.section === "fuel_forecourt" && (
                        <FuelForecourtHub initialData={p.fuel_data} />
                    )}
                    {p.section === "accounting_audit_practice" && (
                        <AuditPracticeHub initialData={p.audit_practice_data} />
                    )}
                    {p.section === "internal_audit" && (
                        <InternalAuditHub initialData={p.internal_audit_data} />
                    )}
                    {p.section === "real_estate_property" && (
                        <RealEstateHub initialData={p.real_estate_data} />
                    )}
                    {p.section === "asset_management" && (
                        <AssetManagementHub initialData={p.asset_mgmt_data} />
                    )}
                    {p.section === "farm_estate" && (p as any).farm_estate_data && (
                        <FarmEstateHub initial={(p as any).farm_estate_data} />
                    )}
                    {p.section === "medical_practice" && (p as any).medical_practice_data && (
                        <MedicalPracticeHub initial={(p as any).medical_practice_data} />
                    )}
                    {p.section === "school_sis" && (p as any).school_sis_data && (
                        <SchoolSisHub initial={(p as any).school_sis_data} />
                    )}
                    {p.section === "school_academics" && (p as any).school_academics_data && (
                        <SchoolAcademicsHub initial={(p as any).school_academics_data} />
                    )}
                    {p.section === "water_catchment" && (p as any).water_catchment_data && (
                        <WaterCatchmentHub initial={(p as any).water_catchment_data} />
                    )}
                    </Suspense>
                    </ErrorBoundary>
                    {p.section === "audit" && (
                        <section className="panel">
                            <h2>Recent activity</h2>
                            <p className="muted">
                                Latest 100 events in this company. Credentials
                                are never recorded.
                            </p>
                            <div className="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Action</th>
                                            <th>Record</th>
                                            <th>Time</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {p.events?.map((e) => (
                                            <tr key={e.id}>
                                                <td>{e.action}</td>
                                                <td>{e.subject}</td>
                                                <td>
                                                    {new Date(
                                                        e.created_at,
                                                    ).toLocaleString()}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}
                    <footer className="footer">
                        <span>© 2026 Betterlink Industries Pvt Ltd</span>
                    </footer>
                </div>
            </main>
            {bm && (
                <BranchForm
                    branch={bm === true ? undefined : bm}
                    onClose={() => setBm(null)}
                />
            )}{" "}
            {tm && (
                <TeamForm
                    person={tm === true ? undefined : tm}
                    roles={p.roles ?? []}
                    branches={p.branches}
                    onClose={() => setTm(null)}
                />
            )}
            <AiTourGuide section={p.section} />
        </div>
    );
}
