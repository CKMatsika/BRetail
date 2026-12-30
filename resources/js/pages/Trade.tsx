import { AgingReport, AgingSnapshot } from "../components/ReportViews";
import React, { useEffect, useState } from "react";
import axios from "axios";
import {
    Archive,
    ArchiveRestore,
    BookOpen,
    CheckCircle2,
    CreditCard,
    Download,
    Eye,
    FileText,
    History,
    Layers,
    MoreHorizontal,
    Pencil,
    Printer,
    RotateCcw,
    Send,
    Trash2,
    XCircle,
    Zap,
} from "lucide-react";
import TradeShareModal from "../components/TradeShareModal";
import PartyGlModal from "../components/PartyGlModal";
import { TradeDrawer } from "../components/TradeDrawer";
import "./Trade.css";

const formatMoney = (value?: string | number | null): string => {
    const n = Number(value ?? 0);
    if (!Number.isFinite(n)) return String(value ?? "0.00");
    return n.toLocaleString("en-US", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
};

const money = (value?: string | number | null, currency?: string): string =>
    `${currency ? currency + " " : ""}${formatMoney(value)}`;

const formatShortDate = (iso?: string | null): string => {
    if (!iso) return "—";
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso);
    if (!match) return iso;
    const months = [
        "Jan",
        "Feb",
        "Mar",
        "Apr",
        "May",
        "Jun",
        "Jul",
        "Aug",
        "Sep",
        "Oct",
        "Nov",
        "Dec",
    ];
    const m = Number(match[2]) - 1;
    return `${match[3]} ${months[m] ?? match[2]} ${match[1]}`;
};

type MenuAction = {
    label: string;
    icon?: React.ReactNode;
    onClick?: () => void;
    href?: string;
    target?: string;
    download?: boolean;
    variant?: "default" | "paynow" | "danger";
    dividerBefore?: boolean;
    disabled?: boolean;
};

type RowActionsConfig = {
    primary?: { label: string; onClick: () => void };
    quickShare?: () => void;
    menu: MenuAction[];
};
type Item = {
    prices_include_vat?: boolean;
    tax_rate?: string;
    net?: string;
    tax?: string;
    total?: string;
    original?: Item;
    variant_id?: number | null;
    account_id?: number | null;
    quantity: string;
    unit_cost?: string;
    unit_price?: string;
    discount_percent?: string;
    sku?: string;
    description?: string;
    value?: string;
};
type Doc = {
    invoice_editable?: boolean;
    quote_archived?: boolean;
    division_id?: number | null;
    division_code?: string | null;
    division_label?: string;
    version?: number;
    has_history?: boolean;
    superseded?: boolean;
    supplier_id?: number;
    order_id?: number;
    customer_id?: number;
    reference?: string;
    notes?: string;
    parent_id?: number;
    quote_closed?: boolean;
    net?: string;
    tax?: string;
    id: number;
    currency_snapshot?: {
        currency: string;
        original_amount: string;
        exchange_rate: string;
    };
    original_outstanding?: string;
    unallocated_credit?: string | null;
    warehouse_id?: number;
    kind: string;
    number: string;
    party_name: string;
    supplier_name?: string;
    date: string;
    due_on?: string;
    status?: string;
    total?: string;
    outstanding?: string;
    customer_email?: string;
    customer_phone?: string;
    items: Item[];
};
type Customer = {
    id: number;
    name: string;
    email?: string | null;
    phone?: string | null;
    address?: string | null;
};
export type TradeData = {
    company_logo_url?: string | null;
    divisions?: { id: number; code: string; name: string; active?: boolean }[];
    allow_direct_invoice_without_quote?: boolean;
    allow_direct_grv_without_po?: boolean;
    book: string;
    currencies?: { code: string; name: string }[];
    today: string;
    currency: string;
    purchasing: boolean;
    sales: boolean;
    warehouses: { id: number; branch_id?: number; name: string }[];
    foreign_accounts?: {
        id: number;
        branch_id: number;
        name: string;
        currency: string;
    }[];
    suppliers: {
        id: number;
        code: string;
        name: string;
        terms_days: number;
        active: boolean;
    }[];
    customers: Customer[];
    orders: Doc[];
    documents: Doc[];
    variants: {
        product?: { name?: string; item_type?: "stock" | "service" };
        id: number;
        sku: string;
        name: string;
        selling_price: string;
    }[];
    cash_accounts: { id: number; code: string; name: string }[];
    accounts?: { id: number; code: string; name: string; type: string }[];
    report: Partial<AgingSnapshot> & {
        aging: {
            id: number;
            number: string;
            party_name: string;
            kind: string;
            due_on: string;
            outstanding: string;
            bucket: string;
        }[];
        controls: {
            role: string;
            branch_id: number;
            ledger: string;
            subledger: string;
            unallocated: string;
        }[];
    };
};
type F = {
    disabled?: boolean;
    key: string;
    label: string;
    value?: string;
    type?: string;
    optional?: boolean;
    options?: { value: string; label: string }[];
};
const error = (e: unknown) =>
    axios.isAxiosError(e)
        ? Object.values(
              e.response?.data?.errors ?? {
                  error: e.response?.data?.message ?? e.message,
              },
          )
              .flat()
              .join(" ")
        : String(e);
function TradeForm({
    title,
    fields,
    save,
    children,
    preview,
    onChange,
    button = "Save",
}: {
    title: string;
    fields: F[];
    save: (v: Record<string, string>, id: string) => Promise<void>;
    children?: React.ReactNode;
    preview?: (v: Record<string, string>, id: string) => Promise<void>;
    onChange?: () => void;
    button?: string;
}) {
    const [v, setV] = useState<Record<string, string>>(() =>
        Object.fromEntries(
            fields.map((f) => [f.key, f.value ?? f.options?.[0]?.value ?? ""]),
        ),
    );
    const [id, setId] = useState(() => crypto.randomUUID());
    const [busy, setBusy] = useState(false);
    const [status, setStatus] = useState("");
    return (
        <form
            className="trade-card"
            onChange={onChange}
            onSubmit={async (e) => {
                e.preventDefault();
                if (busy) return;
                setBusy(true);
                setStatus("");
                try {
                    await save(
                        Object.fromEntries(
                            fields.map((f) => [
                                f.key,
                                v[f.key] || f.options?.[0]?.value || "",
                            ]),
                        ),
                        id,
                    );
                    setId(crypto.randomUUID());
                    setStatus("Saved successfully.");
                } catch (e) {
                    setStatus(error(e));
                } finally {
                    setBusy(false);
                }
            }}
        >
            <h3>{title}</h3>
            <div className="trade-fields">
                {fields.map((f) => (
                    <label key={f.key}>
                        {f.label}
                        {f.options ? (
                            <select
                                aria-label={f.label}
                                disabled={f.disabled}
                                value={v[f.key] || f.options?.[0]?.value || ""}
                                onChange={(e) =>
                                    setV({ ...v, [f.key]: e.target.value })
                                }
                            >
                                {f.options.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        ) : (
                            <input
                                aria-label={f.label}
                                required={!f.optional}
                                type={f.type ?? "text"}
                                value={v[f.key]}
                                onChange={(e) =>
                                    setV({ ...v, [f.key]: e.target.value })
                                }
                            />
                        )}
                    </label>
                ))}
            </div>
            {children}
            <p role="status">{status}</p>
            {preview && (
                <button
                    type="button"
                    disabled={busy}
                    onClick={async () => {
                        setBusy(true);
                        setStatus("");
                        try {
                            await preview(
                                Object.fromEntries(
                                    fields.map((f) => [
                                        f.key,
                                        v[f.key] || f.options?.[0]?.value || "",
                                    ]),
                                ),
                                id,
                            );
                        } catch (e) {
                            setStatus(error(e));
                        } finally {
                            setBusy(false);
                        }
                    }}
                >
                    Preview totals
                </button>
            )}
            <button disabled={busy} type="submit">
                {busy ? "Saving…" : button}
            </button>
        </form>
    );
}
function Form(props: Parameters<typeof TradeForm>[0]) {
    const creation =
        props.title.startsWith("Create ") ||
        props.title === "Customer credit settings";
    return creation ? (
        <details className="trade-create">
            <summary>
                {props.title === "Customer credit settings"
                    ? "Manage customer credit"
                    : "+ " + props.title}
            </summary>
            <TradeForm {...props} />
        </details>
    ) : (
        <TradeForm {...props} />
    );
}
type PreviewData = {
    items: Item[];
    net?: string;
    tax?: string;
    total?: string;
    currency_snapshot?: Doc["currency_snapshot"];
};
function DocumentPreview({
    data,
    currency,
    title,
    logoUrl,
}: {
    logoUrl?: string | null;
    data: PreviewData;
    currency: string;
    title: string;
}) {
    const original = Boolean(data.currency_snapshot),
        code = data.currency_snapshot?.currency ?? currency;
    const sum = (key: "net" | "tax" | "total") =>
        original
            ? data.items
                  .reduce(
                      (n, i) => n + Number(i.original?.[key] ?? i[key] ?? 0),
                      0,
                  )
                  .toFixed(2)
            : Number(data[key] ?? 0).toFixed(2);
    return (
        <section className="trade-card" aria-label={title}>
            {logoUrl && (
                <img
                    src={logoUrl}
                    alt="Company logo"
                    style={{
                        display: "block",
                        maxWidth: 180,
                        maxHeight: 80,
                        objectFit: "contain",
                        marginBottom: 16,
                    }}
                />
            )}
            <h3>{title}</h3>
            <p>
                {code} | Review quantities, price basis and VAT before posting.
            </p>
            <div className="trade-table">
                <table>
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Quantity</th>
                            <th>Unit price</th>
                            <th>Price basis</th>
                            <th>Discount %</th>
                            <th>VAT %</th>
                            <th>Net</th>
                            <th>VAT</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.items.map((row, n) => {
                            const i = row.original ?? row;
                            return (
                                <tr key={n}>
                                    <td>
                                        {i.description || i.sku}
                                        {i.sku && i.description && i.sku !== i.description && (
                                            <small style={{ display: "block", color: "#64748b" }}>
                                                SKU: {i.sku}
                                            </small>
                                        )}
                                    </td>
                                    <td>{i.quantity}</td>
                                    <td>{i.unit_price}</td>
                                    <td>
                                        {i.prices_include_vat
                                            ? "VAT included"
                                            : "VAT excluded"}
                                    </td>
                                    <td>{i.discount_percent}</td>
                                    <td>{i.tax_rate}</td>
                                    <td>{i.net}</td>
                                    <td>{i.tax}</td>
                                    <td>{i.total}</td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            <p>
                Net: {code} {sum("net")} | VAT: {code} {sum("tax")} |{" "}
                <strong>
                    Total: {code} {sum("total")}
                </strong>
            </p>
            {original && (
                <p>
                    Base total: {currency} {data.total} | Rate:{" "}
                    {data.currency_snapshot?.exchange_rate}
                </p>
            )}
        </section>
    );
}
export default function Trade({
    initial,
    permissions,
    section,
    onAreaChange,
    showBackoffice = true,
}: {
    onAreaChange?: (area: string) => void;
    showBackoffice?: boolean;
    section?: string;
    initial: TradeData;
    permissions: string[];
}) {
    const initialArea =
        section === "backoffice"
            ? initial.sales
                ? "sales"
                : "purchasing"
            : section === "sales" && initial.sales
              ? "sales"
              : section === "purchasing" && initial.purchasing
                ? "purchasing"
                : initial.sales
                  ? "sales"
                  : "purchasing";
    const initialVariant = initial.variants.find(
        (v) =>
            initialArea !== "purchasing" || v.product?.item_type !== "service",
    );
    const urlParams = typeof window !== "undefined" ? new URLSearchParams(window.location.search) : null;
    const initialPartyParam = urlParams?.get("customer_id") || urlParams?.get("supplier_id") || "";
    const [area, setArea] = useState(initialArea);
    const [party, setParty] = useState(initialPartyParam);
    const [editingCustomer, setEditingCustomer] = useState<Customer | null>(
        null,
    );
    const [viewingCustomer, setViewingCustomer] = useState<Customer | null>(
        null,
    );
    const [deletingCustomer, setDeletingCustomer] = useState<Customer | null>(
        null,
    );
    const [deleting, setDeleting] = useState(false);
    const initialTabParam = urlParams?.get("tab") || "";
    const initialStatusParam = urlParams?.get("status") || "all";
    const [search, setSearch] = useState("");
    const [showNewCustomerForm, setShowNewCustomerForm] = useState(false);
    const [showCreditSettings, setShowCreditSettings] = useState(false);
    const [showNewQuote, setShowNewQuote] = useState(false);
    const [showAdvanceForm, setShowAdvanceForm] = useState(false);
    const [showDirectInvoice, setShowDirectInvoice] = useState(false);
    const [showNewSupplier, setShowNewSupplier] = useState(false);
    const [showNewOrder, setShowNewOrder] = useState(false);
    const [showDirectGrv, setShowDirectGrv] = useState(false);
    const [showOpeningCustomer, setShowOpeningCustomer] = useState(false);
    const [showOpeningSupplier, setShowOpeningSupplier] = useState(false);
    const [partyGlModal, setPartyGlModal] = useState<{ role: "customer" | "supplier"; partyId: number } | null>(null);
    const [reallocatingDoc, setReallocatingDoc] = useState<Doc | null>(null);
    const [reallocDivisionId, setReallocDivisionId] = useState<string>("");
    const [reallocReason, setReallocReason] = useState<string>("");
    const [reallocCascade, setReallocCascade] = useState<boolean>(true);
    const [reallocBusy, setReallocBusy] = useState<boolean>(false);
    const [divisionFilter, setDivisionFilter] = useState<string>("all");
    const [documentStatus, setDocumentStatus] = useState(initialStatusParam);
    const [d, setD] = useState(initial),
        [tab, setTab] = useState(
            initialTabParam
                ? initialTabParam
                : section === "backoffice"
                  ? initialArea === "sales"
                      ? "debtors_aging"
                      : "creditors_aging"
                  : initialArea === "sales"
                    ? "invoices"
                    : "suppliers",
        ),
        [notice, setNotice] = useState(""),
        [selected, setSelected] = useState<Doc | null>(null),
        [directBill, setDirectBill] = useState(false);
    const [history, setHistory] = useState<{
        number: string;
        versions: Doc[];
        details: { reference: string; notes?: string; created_at: string }[];
    } | null>(null);
    const [preview, setPreview] = useState<PreviewData | null>(null);
    const [shareDoc, setShareDoc] = useState<Doc | null>(null);
    const [paynowLoading, setPaynowLoading] = useState<number | null>(null);
    const [deletingQuote, setDeletingQuote] = useState<Doc | null>(null);
    const [deletingQuoteBusy, setDeletingQuoteBusy] = useState(false);
    const [openMenu, setOpenMenu] = useState<{
        docId: number;
        top: number;
        right: number;
        items: MenuAction[];
    } | null>(null);

    const openActionMenu = (
        e: React.MouseEvent<HTMLButtonElement>,
        docId: number,
        items: MenuAction[],
    ) => {
        if (openMenu?.docId === docId) {
            setOpenMenu(null);
            return;
        }
        const rect = e.currentTarget.getBoundingClientRect();
        const estimatedHeight = items.length * 36 + 24;
        const flipUp = window.innerHeight - rect.bottom < estimatedHeight && rect.top > estimatedHeight;
        setOpenMenu({
            docId,
            top: flipUp ? Math.max(8, rect.top - estimatedHeight) : rect.bottom + 6,
            right: Math.max(8, window.innerWidth - rect.right),
            items,
        });
    };

    const handlePaynow = async (docId: number) => {
        try {
            setPaynowLoading(docId);
            setNotice("Initiating Paynow payment session...");
            const res = await axios.post(`/portal/document/${docId}/paynow`, {}, {
                headers: { Accept: "application/json" }
            });
            if (res.data?.browser_url) {
                window.open(res.data.browser_url, "_blank");
                setNotice("Paynow checkout opened in a new tab. Complete payment on Paynow.");
            } else {
                setNotice("Unable to initiate Paynow checkout.");
            }
        } catch (err: any) {
            setNotice(err.response?.data?.message || "Failed to initiate Paynow payment.");
        } finally {
            setPaynowLoading(null);
        }
    };
    const [items, setItems] = useState<Item[]>([
        {
            variant_id: initialVariant?.id ?? 0,
            quantity: "1",
            unit_cost: "0",
            unit_price: initialVariant?.selling_price ?? "0",
            discount_percent: "0",
        },
    ]);
    const can = (p: string) =>
        permissions.includes("*") || permissions.includes(p);
    const reload = async () => setD((await axios.get("/trade/data")).data.data);
    const post = async (path: string, data: unknown) => {
        await axios.post("/trade/" + path, data);
        await reload();
        setNotice("Saved successfully.");
        setSelected(null);
        setPreview(null);
        setShowNewCustomerForm(false);
        setShowCreditSettings(false);
        setShowNewQuote(false);
        setShowAdvanceForm(false);
        setShowDirectInvoice(false);
        setShowNewSupplier(false);
        setShowNewOrder(false);
        setShowDirectGrv(false);
        setDirectBill(false);
        setShowOpeningCustomer(false);
        setShowOpeningSupplier(false);
    };
    const action = async (path: string, data: unknown = {}) => {
        setNotice("");
        try {
            await post(path, data);
            setNotice("Saved successfully.");
        } catch (e) {
            setNotice(error(e));
        }
    };
    const groups = {
        sales: {
            title: "Customers & sales",
            description:
                "Manage every customer relationship, from quotation to payment and debtors ageing.",
            tabs: [
                "customers",
                "quotes",
                "invoices",
                "customer_receipts",
                "returns",
                "debtors_aging",
            ],
            steps: ["quotes", "invoices", "customer_receipts"],
        },
        purchasing: {
            title: "Procurement",
            description:
                "Keep suppliers, orders, deliveries, payments and creditors ageing in one place.",
            tabs: [
                "suppliers",
                "orders",
                "receipts",
                "bills",
                "supplier_payments",
                "creditors_aging",
            ],
            steps: ["orders", "receipts", "bills", "supplier_payments"],
        },
    };
    const group = groups[area as keyof typeof groups] ?? groups.sales;
    const labels: Record<string, string> = {
        customers: "Customers",
        quotes: "Quotations",
        invoices: "Invoices",
        customer_receipts: "Customer receipts",
        returns: "Credit returns",
        debtors_aging: "Debtors ageing",
        suppliers: "Suppliers",
        orders: "Purchase orders",
        receipts: "Goods received",
        bills: "Supplier invoices",
        supplier_payments: "Supplier payments",
        creditors_aging: "Creditors ageing",
        invoice_edit: "Edit invoice",
        invoice_details: "Edit invoice details",
    };
    const descriptions: Record<string, string> = {
        customers:
            "Manage customer accounts, credit limits, and view all customer documents.",
        suppliers:
            "Manage supplier profiles, payment terms, and view all supplier documents.",
        invoice_edit:
            "Update this unpaid invoice under the same number. Stock and accounting changes are applied together.",
        invoice_details:
            "Change reference or notes without affecting posted amounts, payments or stock.",
        quotes: "Prepare a quotation, confirm customer acceptance, then create the invoice.",
        invoices:
            "Create invoices directly or from accepted quotations. Click Receive payment on any unpaid invoice.",
        customer_receipts:
            "Record advance / standalone customer receipts or allocate unallocated credits to open invoices.",
        returns:
            "Review credit returns, or select Return unpaid items from an invoice menu.",
        debtors_aging:
            "Track overdue customer receivables by age bucket and allocate opening customer balances.",
        orders: "Create a purchase order, obtain approval, then receive the delivered goods.",
        receipts:
            "Receive goods directly or against an approved purchase order, then match the supplier invoice.",
        bills: "Match supplier invoices to goods receipts or post direct supplier expenditure.",
        supplier_payments:
            "Payments made against supplier invoices. Start a payment from an unpaid supplier invoice.",
        creditors_aging:
            "Track overdue supplier payables by age bucket and allocate opening supplier balances.",
    };
    const navigate = (next: string) => {
        setEditingCustomer(null);
        setViewingCustomer(null);
        setDeletingCustomer(null);
        setHistory(null);
        setTab(next);
        setSelected(null);
        setPreview(null);
        setNotice("");
        setDocumentStatus("all");
        const firstVariant = d.variants.find(
            (v) => next !== "orders" || v.product?.item_type !== "service",
        );
        setItems([
            {
                variant_id: firstVariant?.id ?? 0,
                quantity: "1",
                unit_cost: "0",
                unit_price: firstVariant?.selling_price ?? "0",
                discount_percent: "0",
            },
        ]);
    };
    const switchArea = (next: string) => {
        if (onAreaChange && next !== area) {
            onAreaChange(next);
            return;
        }
        setArea(next);
        setParty("");
        setSearch("");
        setDocumentStatus("all");
        navigate(
            next === "sales"
                ? "invoices"
                : "suppliers",
        );
    };
    const partyMatches = (doc: Doc) =>
        !party ||
        String(area === "sales" ? doc.customer_id : doc.supplier_id) === party;
    const matches = (doc: Doc) => {
        if (doc.kind === "quote") {
            if (documentStatus === "archived") {
                if (!doc.quote_archived) return false;
            } else if (doc.quote_archived) {
                return false;
            }
        }
        if (divisionFilter === "unallocated" && doc.division_id != null) {
            return false;
        }
        if (divisionFilter !== "all" && divisionFilter !== "unallocated" && String(doc.division_id ?? "") !== divisionFilter) {
            return false;
        }
        return (
            partyMatches(doc) &&
            [
                doc.number,
                doc.party_name,
                doc.supplier_name,
                doc.reference,
                doc.status,
            ]
                .join(" ")
                .toLowerCase()
                .includes(search.toLowerCase()) &&
            (documentStatus === "all" ||
                documentStatus === "archived" ||
                (documentStatus === "outstanding"
                    ? Number(doc.outstanding) > 0
                    : documentStatus === "overdue"
                      ? Number(doc.outstanding) > 0 && Boolean(doc.due_on) && String(doc.due_on) < d.today
                      : doc.status === documentStatus))
        );
    };
    const partyName =
        area === "sales"
            ? d.customers.find((c) => String(c.id) === party)?.name
            : d.suppliers.find((s) => String(s.id) === party)?.name;
    const related = (doc: Doc) =>
        (doc.parent_id
            ? d.documents.find((x) => x.id === doc.parent_id)
            : null) ??
        (doc.order_id ? d.orders.find((x) => x.id === doc.order_id) : null);
    const docTab = (doc: Doc) =>
        (
            ({
                quote: "quotes",
                invoice: "invoices",
                receipt: "receipts",
                bill: "bills",
                customer_receipt: "customer_receipts",
                supplier_payment: "supplier_payments",
                credit_return: "returns",
                opening_receivable: "invoices",
                opening_payable: "bills",
            }) as Record<string, string>
        )[doc.kind] ?? "orders";
    const tabKinds: Record<string, string[]> = {
        quotes: ["quote"],
        invoices: ["invoice", "opening_receivable"],
        receipts: ["receipt"],
        bills: ["bill", "opening_payable"],
        customer_receipts: ["customer_receipt"],
        supplier_payments: ["supplier_payment"],
        returns: ["credit_return"],
    };
    const count = (t: string) =>
        t === "customers"
            ? d.customers.length
            : t === "suppliers"
              ? d.suppliers.length
              : t === "orders"
                ? d.orders.filter(partyMatches).length
                : tabKinds[t]
                  ? d.documents.filter(
                        (x) => tabKinds[t].includes(x.kind) && partyMatches(x),
                    ).length
                  : null;
    const warehouses = d.warehouses.map((w) => ({
            value: String(w.id),
            label: w.name,
        })),
        suppliers = d.suppliers
            .filter((s) => s.active)
            .map((s) => ({
                value: String(s.id),
                label: s.code + " " + s.name,
            })),
        customers = d.customers.map((c) => ({
            value: String(c.id),
            label: c.name,
        }));
    const basic: F[] = [
        { key: "date", label: "Document date", type: "date", value: d.today },
        { key: "reference", label: "Reference" },
    ];
    const choose = (doc: Doc, t: string) => {
        setSelected(doc);
        setItems(doc.items.map((i) => ({ ...i, quantity: "0" })));
        setTab(t);
    };
    const lines = (kind: "cost" | "price" | "quantity") => (
        <>
            <div className="trade-table">
                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Quantity</th>
                            {kind !== "quantity" && (
                                <th>
                                    {kind === "cost"
                                        ? "Unit cost"
                                        : "Unit price"}
                                </th>
                            )}
                            {kind === "price" && <th>Discount %</th>}
                            <th />
                        </tr>
                    </thead>
                    <tbody>
                        {items.map((i, n) => (
                            <tr key={n}>
                                <td>
                                    {kind === "quantity" ? (
                                        <>
                                            {i.description || i.sku}
                                            {i.sku && i.description && i.sku !== i.description && (
                                                <small style={{ display: "block", color: "#64748b" }}>
                                                    SKU: {i.sku}
                                                </small>
                                            )}
                                        </>
                                    ) : (
                                        <div style={{ display: "flex", flexDirection: "column", gap: "4px" }}>
                                            <select
                                                aria-label={"Product or Account " + (n + 1)}
                                                value={
                                                    i.account_id
                                                        ? `acc_${i.account_id}`
                                                        : i.variant_id
                                                          ? `var_${i.variant_id}`
                                                          : ""
                                                }
                                                onChange={(e) => {
                                                    const val = e.target.value;
                                                    if (val.startsWith("acc_")) {
                                                        const accId = Number(val.replace("acc_", ""));
                                                        const acc = d.accounts?.find((a) => a.id === accId);
                                                        setItems(
                                                            items.map((v, j) =>
                                                                j === n
                                                                    ? {
                                                                          ...v,
                                                                          account_id: accId,
                                                                          variant_id: null,
                                                                          sku: acc?.code ?? "",
                                                                          description: acc ? `${acc.code} ${acc.name}` : "",
                                                                          unit_price: "0",
                                                                      }
                                                                    : v,
                                                            ),
                                                        );
                                                    } else {
                                                        const varId = Number(val.replace("var_", ""));
                                                        const variant = d.variants.find((v) => v.id === varId);
                                                        setItems(
                                                            items.map((v, j) =>
                                                                j === n
                                                                    ? {
                                                                          ...v,
                                                                          variant_id: varId,
                                                                          account_id: null,
                                                                          sku: variant?.sku ?? "",
                                                                          description: variant?.name ?? "",
                                                                          unit_price: variant?.selling_price ?? "0",
                                                                      }
                                                                    : v,
                                                            ),
                                                        );
                                                    }
                                                }}
                                            >
                                                <optgroup label="Physical Stock Items">
                                                    {d.variants
                                                        .filter(
                                                            (v) =>
                                                                kind !== "cost" ||
                                                                v.product?.item_type !== "service",
                                                        )
                                                        .map((v) => (
                                                            <option key={`var_${v.id}`} value={`var_${v.id}`}>
                                                                {v.product?.name || v.name}
                                                                {v.product?.name && v.name !== v.product.name ? ` · ${v.name}` : ""}
                                                                {v.sku ? ` · SKU: ${v.sku}` : ""}
                                                                {v.product?.item_type === "service" ? " · Service" : ""}
                                                            </option>
                                                        ))}
                                                </optgroup>
                                                {kind === "cost" && d.accounts && d.accounts.length > 0 && (
                                                    <optgroup label="Direct Ledger Accounts (Cost of Sales / Expense)">
                                                        {d.accounts.map((a) => (
                                                            <option key={`acc_${a.id}`} value={`acc_${a.id}`}>
                                                                [{a.type}] {a.code} {a.name}
                                                            </option>
                                                        ))}
                                                    </optgroup>
                                                )}
                                            </select>
                                            {kind === "cost" && i.account_id && (
                                                <input
                                                    placeholder="Expenditure description (e.g. Steel Plates for Project)"
                                                    value={i.description ?? ""}
                                                    onChange={(e) =>
                                                        setItems(
                                                            items.map((v, j) =>
                                                                j === n
                                                                    ? {
                                                                          ...v,
                                                                          description: e.target.value,
                                                                      }
                                                                    : v,
                                                            ),
                                                        )
                                                    }
                                                />
                                            )}
                                        </div>
                                    )}
                                </td>
                                <td>
                                    <input
                                        aria-label={"Quantity " + (n + 1)}
                                        value={i.quantity}
                                        onChange={(e) =>
                                            setItems(
                                                items.map((v, j) =>
                                                    j === n
                                                        ? {
                                                              ...v,
                                                              quantity:
                                                                  e.target
                                                                      .value,
                                                          }
                                                        : v,
                                                ),
                                            )
                                        }
                                    />
                                </td>
                                {kind !== "quantity" && (
                                    <td>
                                        <input
                                            aria-label={
                                                (kind === "cost"
                                                    ? "Unit cost "
                                                    : "Unit price ") +
                                                (n + 1)
                                            }
                                            value={
                                                kind === "cost"
                                                    ? i.unit_cost
                                                    : i.unit_price
                                            }
                                            onChange={(e) =>
                                                setItems(
                                                    items.map((v, j) =>
                                                        j === n
                                                            ? {
                                                                  ...v,
                                                                  [kind ===
                                                                  "cost"
                                                                      ? "unit_cost"
                                                                      : "unit_price"]:
                                                                      e.target
                                                                          .value,
                                                              }
                                                            : v,
                                                    ),
                                                )
                                            }
                                        />
                                    </td>
                                )}
                                {kind === "price" && (
                                    <td>
                                        <input
                                            aria-label={"Discount " + (n + 1)}
                                            value={i.discount_percent}
                                            onChange={(e) =>
                                                setItems(
                                                    items.map((v, j) =>
                                                        j === n
                                                            ? {
                                                                  ...v,
                                                                  discount_percent:
                                                                      e.target
                                                                          .value,
                                                              }
                                                            : v,
                                                    ),
                                                )
                                            }
                                        />
                                    </td>
                                )}
                                <td>
                                    {kind !== "quantity" && (
                                        <button
                                            type="button"
                                            disabled={items.length === 1}
                                            onClick={() => (
                                                setPreview(null),
                                                setItems(
                                                    items.filter(
                                                        (_, j) => j !== n,
                                                    ),
                                                )
                                            )}
                                        >
                                            Remove
                                        </button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {kind !== "quantity" && (
                <button
                    type="button"
                    onClick={() => {
                        setPreview(null);
                        setItems([
                            ...items,
                            {
                                variant_id:
                                    d.variants.find(
                                        (v) =>
                                            kind !== "cost" ||
                                            v.product?.item_type !== "service",
                                    )?.id ?? 0,
                                quantity: "1",
                                unit_cost: "0",
                                unit_price:
                                    d.variants.find(
                                        (v) =>
                                            kind !== "cost" ||
                                            v.product?.item_type !== "service",
                                    )?.selling_price ?? "0",
                                discount_percent: "0",
                            },
                        ]);
                    }}
                >
                    Add item
                </button>
            )}
        </>
    );
    const quotePayload = (v: Record<string, string>, id: string) => ({
        ...v,
        prices_include_vat: v.prices_include_vat === "true",
        request_id: id,
        items: items.map((i) => ({
            variant_id: i.variant_id,
            quantity: i.quantity,
            unit_price: i.unit_price,
            discount_percent: i.discount_percent,
        })),
    });
    const editQuote = (q: Doc) => {
        setHistory(null);
        setPreview(null);
        setSelected(q);
        setItems(q.items.map((i) => ({ ...i, ...(i.original ?? {}) })));
        setTab(q.kind === "invoice" ? "invoice_edit" : "quotes");
    };
    const showHistory = async (doc: Doc) => {
        try {
            const response = await axios.get(`/trade/history/${doc.id}`);
            setHistory({
                number: doc.number,
                versions: response.data.data,
                details: response.data.details ?? [],
            });
        } catch (e) {
            setNotice(error(e));
        }
    };
    const quantities = () =>
        items
            .filter((i) => i.quantity !== "" && Number(i.quantity) !== 0)
            .map((i) => ({
                variant_id: i.variant_id ?? null,
                account_id: i.account_id ?? null,
                quantity: i.quantity,
            }));
    const docStatusBadge = (doc: Doc): { label: string; tone: "open" | "paid" | "pending" | "closed" } => {
        if (doc.status) {
            const label = doc.status.replaceAll("_", " ");
            if (["approved", "received", "completed"].includes(doc.status)) {
                return { label, tone: "paid" };
            }
            if (["cancelled", "closed"].includes(doc.status)) {
                return { label, tone: "closed" };
            }
            return { label, tone: "pending" };
        }
        if (doc.outstanding != null) {
            return Number(doc.outstanding) > 0
                ? { label: "Awaiting payment", tone: "pending" }
                : { label: "Paid", tone: "paid" };
        }
        if (doc.kind === "quote") {
            if (doc.quote_archived) {
                return { label: "Archived", tone: "closed" };
            }
            return doc.quote_closed
                ? { label: "Revised / invoiced", tone: "closed" }
                : { label: "Open quotation", tone: "open" };
        }
        return { label: "Posted", tone: "paid" };
    };

    const list = (
        docs: Doc[],
        getActions?: (doc: Doc) => RowActionsConfig | null,
    ) => {
        const filtered = docs.filter(matches);
        const totalSum = filtered.reduce((acc, item) => acc + Number(item.total ?? 0), 0);
        const openSum = filtered.reduce(
            (acc, item) => acc + (item.outstanding != null ? Number(item.outstanding) : 0),
            0,
        );
        const hasAnyOutstanding = filtered.some((item) => item.outstanding != null && Number(item.outstanding) > 0);
        const hasDueColumn = filtered.some((item) => Boolean(item.due_on));

        return (
            <div className="xero-table-card">
                {filtered.length > 0 && (
                    <div className="xero-summary-bar">
                        <span>
                            Showing <strong>{filtered.length}</strong>{" "}
                            {filtered.length === 1 ? "document" : "documents"}
                        </span>
                        <div className="xero-summary-totals">
                            {filtered.some((item) => item.total != null) && (
                                <span>
                                    Total:{" "}
                                    <strong>
                                        {d.currency} {formatMoney(totalSum)}
                                    </strong>
                                </span>
                            )}
                            {hasAnyOutstanding && (
                                <span style={{ color: "#b45309" }}>
                                    Outstanding:{" "}
                                    <strong style={{ color: "#b45309" }}>
                                        {d.currency} {formatMoney(openSum)}
                                    </strong>
                                </span>
                            )}
                        </div>
                    </div>
                )}
                <div className="xero-table-scroll">
                    <table className="xero-table">
                        <thead>
                            <tr>
                                <th>Number</th>
                                <th>{area === "sales" ? "Customer" : "Supplier"}</th>
                                <th>Date</th>
                                {hasDueColumn && (
                                    <th>{tab === "quotes" ? "Expiry" : "Due date"}</th>
                                )}
                                <th>Status</th>
                                <th className="xero-num">Amount</th>
                                <th className="xero-actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {filtered.map((doc) => {
                                const badge = docStatusBadge(doc);
                                const cfg = getActions ? getActions(doc) : null;
                                const printHref =
                                    "/trade/print/" +
                                    (doc.kind ? "document" : "order") +
                                    "/" +
                                    doc.id;
                                const downloadHref =
                                    "/trade/download/" +
                                    (doc.kind ? "document" : "order") +
                                    "/" +
                                    doc.id;
                                const menuItems: MenuAction[] = [
                                    {
                                        label: "Print / View",
                                        icon: <Printer size={14} />,
                                        href: printHref,
                                        target: "_blank",
                                    },
                                    {
                                        label: "Download PDF",
                                        icon: <Download size={14} />,
                                        href: downloadHref,
                                        download: true,
                                    },
                                    ...(doc.has_history
                                        ? [
                                              {
                                                  label: "Version history",
                                                  icon: <History size={14} />,
                                                  onClick: () => void showHistory(doc),
                                              },
                                          ]
                                        : []),
                                    ...(cfg?.menu ?? []),
                                ];

                                return (
                                    <tr key={doc.id}>
                                        <td>
                                            <a
                                                className="xero-doc-link"
                                                target="_blank"
                                                rel="noreferrer"
                                                href={printHref}
                                            >
                                                {doc.number}
                                            </a>
                                            {doc.reference && (
                                                <span className="xero-sub">{doc.reference}</span>
                                            )}
                                            {d.divisions && d.divisions.length > 0 && (
                                                <span
                                                    style={{
                                                        display: "inline-block",
                                                        marginTop: 3,
                                                        padding: "1px 7px",
                                                        borderRadius: 999,
                                                        fontSize: 10.5,
                                                        fontWeight: 600,
                                                        background: doc.division_code ? "#ecfdf5" : "#f1f5f9",
                                                        color: doc.division_code ? "#065f46" : "#64748b",
                                                        border: `1px solid ${doc.division_code ? "#a7f3d0" : "#e2e8f0"}`,
                                                    }}
                                                    title={doc.division_label || "Unallocated"}
                                                >
                                                    {doc.division_code ? `${doc.division_code}` : "Unallocated"}
                                                </span>
                                            )}
                                            {related(doc) && (
                                                <button
                                                    type="button"
                                                    className="trade-related"
                                                    onClick={() => {
                                                        const parent = related(doc)!;
                                                        setSearch(parent.number);
                                                        setDocumentStatus("all");
                                                        navigate(docTab(parent));
                                                    }}
                                                >
                                                    From {related(doc)!.number}
                                                </button>
                                            )}
                                        </td>
                                        <td>
                                            <strong>{doc.party_name ?? doc.supplier_name}</strong>
                                        </td>
                                        <td className="xero-date">{formatShortDate(doc.date)}</td>
                                        {hasDueColumn && (
                                            <td className="xero-date">
                                                {formatShortDate(doc.due_on)}
                                            </td>
                                        )}
                                        <td>
                                            <span className={`xero-badge xero-badge--${badge.tone}`}>
                                                {badge.label}
                                            </span>
                                        </td>
                                        <td className="xero-num">
                                            {doc.total != null ? (
                                                <span className="xero-amount">
                                                    {d.currency} {formatMoney(doc.total)}
                                                </span>
                                            ) : (
                                                <span className="xero-sub">—</span>
                                            )}
                                            {doc.outstanding != null && Number(doc.outstanding) > 0 && (
                                                <span className="xero-due-sub">
                                                    Due {formatMoney(doc.outstanding)}
                                                </span>
                                            )}
                                            {doc.currency_snapshot && (
                                                <span className="xero-sub">
                                                    {doc.currency_snapshot.currency}{" "}
                                                    {formatMoney(doc.currency_snapshot.original_amount)} · Rate{" "}
                                                    {doc.currency_snapshot.exchange_rate}
                                                </span>
                                            )}
                                        </td>
                                        <td className="xero-actions-col">
                                            <div className="xero-row-actions">
                                                {cfg?.primary && (
                                                    <button
                                                        type="button"
                                                        className="xero-btn-primary"
                                                        onClick={cfg.primary.onClick}
                                                    >
                                                        {cfg.primary.label}
                                                    </button>
                                                )}
                                                {cfg?.quickShare && (
                                                    <button
                                                        type="button"
                                                        className="xero-btn-icon"
                                                        title="Send via Email / WhatsApp"
                                                        aria-label="Send via Email or WhatsApp"
                                                        onClick={cfg.quickShare}
                                                    >
                                                        <Send size={14} />
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    className="xero-btn-icon"
                                                    title="More actions"
                                                    aria-label={`More actions for ${doc.number}`}
                                                    aria-expanded={openMenu?.docId === doc.id}
                                                    onClick={(e) => openActionMenu(e, doc.id, menuItems)}
                                                >
                                                    <MoreHorizontal size={15} />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                    {!filtered.length && (
                        <div className="trade-empty">
                            <strong>
                                No {labels[tab]?.toLowerCase() ?? "documents"} found
                            </strong>
                            <p>
                                {party || search || documentStatus !== "all"
                                    ? "Try changing the customer, supplier or search filters."
                                    : descriptions[tab]}
                            </p>
                        </div>
                    )}
                </div>
            </div>
        );
    };
    return (
        <div className="trade">
            <header className="trade-header">
                <div>
                    <span className="trade-eyebrow">
                        {area === "sales" ? "REVENUE & RECEIVABLES" : "PROCUREMENT & PAYABLES"}
                    </span>
                    <h2>{group.title}</h2>
                    <p>{group.description}</p>
                </div>
                <span className="trade-book">
                    {d.book.toUpperCase()} BOOK · {d.currency}
                </span>
            </header>
            {group.steps.length > 0 && (
                <ol className="trade-workflow" aria-label="Document workflow">
                    {group.steps.map((step, index) => (
                        <li key={step}>
                            <button
                                onClick={() => navigate(step)}
                                aria-current={tab === step ? "step" : undefined}
                            >
                                <span>{index + 1}</span>
                                {labels[step]}
                            </button>
                            {index < group.steps.length - 1 && (
                                <span aria-hidden="true">&rarr;</span>
                            )}
                        </li>
                    ))}
                </ol>
            )}
            {area === "sales" && (() => {
                const openQuotes = d.documents.filter((x) => x.kind === "quote" && !x.quote_closed && !x.quote_archived);
                const unpaidInvs = d.documents.filter((x) => ["invoice", "opening_receivable"].includes(x.kind) && Number(x.outstanding ?? 0) > 0.0001);
                const overdueInvs = unpaidInvs.filter((x) => Boolean(x.due_on) && String(x.due_on) < d.today);
                const unallocCredits = d.documents.filter((x) => x.kind === "customer_receipt" && Number(x.unallocated_credit ?? 0) > 0.0001);
                const sumField = (arr: Doc[], key: "total" | "outstanding" | "unallocated_credit") =>
                    arr.reduce((s, x) => s + Number((x as any)[key] ?? 0), 0);
                return (
                    <div className="stat-grid" style={{ marginBottom: "1rem" }}>
                        <section
                            className="stat-card"
                            style={{ cursor: "pointer", borderColor: tab === "quotes" ? "#0d5c46" : undefined }}
                            onClick={() => { navigate("quotes"); }}
                        >
                            <div><span>Open Quotations</span><FileText size={17} /></div>
                            <strong>{money(String(sumField(openQuotes, "total")), d.currency)}</strong>
                            <small>{openQuotes.length} open quote(s) · Click to view</small>
                        </section>
                        <section
                            className="stat-card"
                            style={{ cursor: "pointer", borderColor: tab === "invoices" && documentStatus === "outstanding" ? "#0d5c46" : undefined }}
                            onClick={() => { navigate("invoices"); setDocumentStatus("outstanding"); }}
                        >
                            <div><span>Awaiting Payment</span><CreditCard size={17} /></div>
                            <strong>{money(String(sumField(unpaidInvs, "outstanding")), d.currency)}</strong>
                            <small>{unpaidInvs.length} unpaid invoice(s)</small>
                        </section>
                        <section
                            className="stat-card"
                            style={{ cursor: "pointer", borderColor: tab === "invoices" && documentStatus === "overdue" ? "#b91c1c" : undefined }}
                            onClick={() => { navigate("invoices"); setDocumentStatus("overdue"); }}
                        >
                            <div><span>Overdue Invoices</span><CreditCard size={17} /></div>
                            <strong style={{ color: overdueInvs.length > 0 ? "#b91c1c" : "#065f46" }}>
                                {money(String(sumField(overdueInvs, "outstanding")), d.currency)}
                            </strong>
                            <small>{overdueInvs.length} past due date</small>
                        </section>
                        <section
                            className="stat-card"
                            style={{ cursor: "pointer", borderColor: tab === "customer_receipts" ? "#0d5c46" : undefined }}
                            onClick={() => { navigate("customer_receipts"); }}
                        >
                            <div><span>Unallocated Credits</span><CreditCard size={17} /></div>
                            <strong style={{ color: "#0d5c46" }}>
                                {money(String(sumField(unallocCredits, "unallocated_credit")), d.currency)}
                            </strong>
                            <small>{unallocCredits.length} overpayment / advance credit(s)</small>
                        </section>
                    </div>
                );
            })()}
            {area === "purchasing" && (() => {
                const openOrders = d.orders.filter((o) => ["draft", "approved", "partially_received"].includes(o.status ?? ""));
                const grvDocs = d.documents.filter((x) => x.kind === "receipt");
                const unpaidBills = d.documents.filter((x) => ["bill", "opening_payable"].includes(x.kind) && Number(x.outstanding ?? 0) > 0.0001);
                const overdueBills = unpaidBills.filter((x) => Boolean(x.due_on) && String(x.due_on) < d.today);
                const sumVal = (arr: Doc[], key: "total" | "outstanding") =>
                    arr.reduce((s, x) => s + Number((x as any)[key] ?? 0), 0);
                return (
                    <div className="stat-grid" style={{ marginBottom: "1rem" }}>
                        <section
                            className="stat-card"
                            style={{ cursor: "pointer", borderColor: tab === "orders" ? "#0d5c46" : undefined }}
                            onClick={() => navigate("orders")}
                        >
                            <div><span>Open Purchase Orders</span><FileText size={17} /></div>
                            <strong>{money(String(sumVal(openOrders, "total")), d.currency)}</strong>
                            <small>{openOrders.length} active PO(s) · Click to view</small>
                        </section>
                        <section
                            className="stat-card"
                            style={{ cursor: "pointer", borderColor: tab === "receipts" ? "#0d5c46" : undefined }}
                            onClick={() => navigate("receipts")}
                        >
                            <div><span>Goods Received (GRVs)</span><FileText size={17} /></div>
                            <strong>{money(String(sumVal(grvDocs, "total")), d.currency)}</strong>
                            <small>{grvDocs.length} receipt voucher(s)</small>
                        </section>
                        <section
                            className="stat-card"
                            style={{ cursor: "pointer", borderColor: tab === "bills" && documentStatus === "outstanding" ? "#0d5c46" : undefined }}
                            onClick={() => { navigate("bills"); setDocumentStatus("outstanding"); }}
                        >
                            <div><span>Unpaid Supplier Bills</span><CreditCard size={17} /></div>
                            <strong>{money(String(sumVal(unpaidBills, "outstanding")), d.currency)}</strong>
                            <small>{unpaidBills.length} bill(s) awaiting payment</small>
                        </section>
                        <section
                            className="stat-card"
                            style={{ cursor: "pointer", borderColor: tab === "bills" && documentStatus === "overdue" ? "#b91c1c" : undefined }}
                            onClick={() => { navigate("bills"); setDocumentStatus("overdue"); }}
                        >
                            <div><span>Overdue Payables</span><CreditCard size={17} /></div>
                            <strong style={{ color: overdueBills.length > 0 ? "#b91c1c" : "#065f46" }}>
                                {money(String(sumVal(overdueBills, "outstanding")), d.currency)}
                            </strong>
                            <small>{overdueBills.length} past due date</small>
                        </section>
                    </div>
                );
            })()}
            <div className="trade-toolbar">
                    <label>
                        {area === "sales"
                            ? "Customer workspace"
                            : "Supplier workspace"}
                        <select
                            value={party}
                            onChange={(e) => {
                                setParty(e.target.value);
                                navigate(tab);
                            }}
                        >
                            <option value="">
                                {area === "sales"
                                    ? "All customers"
                                    : "All suppliers"}
                            </option>
                            {(area === "sales" ? d.customers : d.suppliers).map(
                                (p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ),
                            )}
                        </select>
                    </label>
                    {d.divisions && d.divisions.length > 0 && (
                        <label>
                            Division
                            <select
                                value={divisionFilter}
                                onChange={(e) => setDivisionFilter(e.target.value)}
                            >
                                <option value="all">All divisions</option>
                                <option value="unallocated">Unallocated / HQ</option>
                                {d.divisions.map((div) => (
                                    <option key={div.id} value={String(div.id)}>
                                        {div.code} · {div.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    <label>
                        Search documents
                        <input
                            type="search"
                            placeholder="Number, reference or name"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </label>
                    <label>
                        Document status
                        <select
                            disabled={
                                !["orders", "quotes", "invoices", "bills"].includes(tab)
                            }
                            value={documentStatus}
                            onChange={(e) => setDocumentStatus(e.target.value)}
                        >
                            <option value="all">
                                {tab === "quotes" ? "Active quotations" : "All statuses"}
                            </option>
                            {tab === "quotes" && (
                                <option value="archived">Archived quotations</option>
                            )}
                            {tab !== "quotes" && (
                                <>
                                    <option value="overdue">Overdue</option>
                                    <option value="outstanding">
                                        Outstanding balance
                                    </option>
                                </>
                            )}
                            {area === "purchasing" && (
                                <>
                                    <option value="draft">Draft orders</option>
                                    <option value="approved">
                                        Approved orders
                                    </option>
                                    <option value="partially_received">
                                        Partially received orders
                                    </option>
                                    <option value="completed">
                                        Completed orders
                                    </option>
                                    <option value="cancelled">
                                        Cancelled orders
                                    </option>
                                </>
                            )}
                        </select>
                    </label>
                </div>
            {partyName && (
                <div className="trade-party-banner">
                    <div>
                        <strong>{partyName}</strong>
                        <span>
                            Related documents are filtered to this{" "}
                            {area === "sales" ? "customer" : "supplier"}.
                        </span>
                    </div>
                    <button
                        onClick={() => {
                            setParty("");
                            navigate(tab);
                        }}
                    >
                        Clear selection
                    </button>
                </div>
            )}
            <nav className="trade-tabs" aria-label={`${group.title} documents`}>
                {group.tabs.map((t) => (
                    <button
                        className={tab === t ? "selected" : ""}
                        aria-current={tab === t ? "page" : undefined}
                        key={t}
                        onClick={() => navigate(t)}
                    >
                        {labels[t]}
                        {count(t) != null && (
                            <span className="trade-count" aria-hidden="true">
                                {count(t)}
                            </span>
                        )}
                    </button>
                ))}
            </nav>
            <div className="trade-section-heading">
                <h3>{labels[tab]}</h3>
                <p>{descriptions[tab]}</p>
                <small>
                    Document lists show up to the 200 most recent records
                    available in this book and your accessible warehouses.
                </small>
            </div>
            {notice && (
                <p className="trade-banner" role="status">
                    {notice}
                </p>
            )}
            <div key={`${area}-${tab}-${party}`}>
                {["customer_receipts", "supplier_payments", "returns"].includes(
                    tab,
                ) && (
                    <>
                        {tab === "customer_receipts" && can("sales.receive") && (
                            <div style={{ marginBottom: "0.75rem", display: "flex", gap: 8, flexWrap: "wrap" }}>
                                <button
                                    type="button"
                                    className="primary"
                                    onClick={() => setShowAdvanceForm(true)}
                                >
                                    + Record Advance / Standalone Receipt
                                </button>
                            </div>
                        )}
                        <TradeDrawer
                            open={tab === "customer_receipts" && can("sales.receive") && showAdvanceForm}
                            title="Advance / Standalone Customer Receipt"
                            subtitle="Record deposits or advance payments received before an invoice is issued."
                            onClose={() => setShowAdvanceForm(false)}
                        >
                            <Form
                                key={"advance-receipt-" + (party || "all")}
                                title="Receipt details"
                                fields={[
                                    {
                                        key: "customer_id",
                                        label: "Customer",
                                        options: customers,
                                        value:
                                            party ||
                                            customers[0]?.value ||
                                            "",
                                    },
                                    {
                                        key: "warehouse_id",
                                        label: "Warehouse / Branch",
                                        options: warehouses,
                                    },
                                    {
                                        key: "quote_id",
                                        label: "Quotation being paid (optional)",
                                        optional: true,
                                        options: [
                                            {
                                                value: "",
                                                label: "None — standalone advance payment",
                                            },
                                            ...d.documents
                                                .filter(
                                                    (q) =>
                                                        q.kind === "quote" &&
                                                        !q.quote_closed,
                                                )
                                                .map((q) => ({
                                                    value: String(q.id),
                                                    label: `${q.number} · ${q.party_name} (${d.currency} ${formatMoney(q.total)})`,
                                                })),
                                        ],
                                    },
                                    {
                                        key: "account_id",
                                        label: "Settlement cash / bank account",
                                        options: d.cash_accounts.map((a) => ({
                                            value: String(a.id),
                                            label: a.code + " " + a.name,
                                        })),
                                    },
                                    {
                                        key: "date",
                                        label: "Payment date",
                                        type: "date",
                                        value: d.today,
                                    },
                                    {
                                        key: "amount",
                                        label: "Amount received",
                                    },
                                    {
                                        key: "reference",
                                        label: "Payment reference (e.g. Cash, Bank ref, Deposit note)",
                                    },
                                    {
                                        key: "notes",
                                        label: "Notes (optional)",
                                        optional: true,
                                    },
                                ]}
                                save={(v, id) =>
                                    post("advance-receipts", {
                                        ...v,
                                        quote_id: v.quote_id ? Number(v.quote_id) : null,
                                        request_id: id,
                                    })
                                }
                                button="Post advance receipt"
                            >
                                <p>
                                    Use this for advance payments or deposits received before an invoice is issued.
                                    Link an open quotation if available, or leave as None and enter your payment reference.
                                </p>
                            </Form>
                        </TradeDrawer>
                        {tab === "customer_receipts" && can("sales.receive") && (() => {
                            const credits = d.documents.filter(
                                (doc) => doc.kind === "customer_receipt" && Number(doc.unallocated_credit ?? 0) > 0.0001
                            );
                            if (credits.length === 0) return null;
                            return (
                                <section className="panel" style={{ borderLeft: "4px solid #0d5c46", marginBottom: "1rem" }}>
                                    <h3 style={{ marginTop: 0 }}>Unallocated Customer Credits &amp; Overpayments</h3>
                                    <p className="muted" style={{ fontSize: 13 }}>
                                        Apply remaining overpayment or advance receipt balances to any open invoice for the same customer.
                                    </p>
                                    <div className="table-wrap">
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th>Receipt # &amp; Customer</th>
                                                    <th>Total Paid</th>
                                                    <th>Unallocated Credit</th>
                                                    <th>Allocate to Outstanding Invoice</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {credits.map((rec) => {
                                                    const openInvs = d.documents.filter(
                                                        (inv) =>
                                                            ["invoice", "opening_receivable"].includes(inv.kind) &&
                                                            inv.customer_id === rec.customer_id &&
                                                            Number(inv.outstanding ?? 0) > 0.0001
                                                    );
                                                    return (
                                                        <tr key={rec.id}>
                                                            <td>
                                                                <strong>{rec.number}</strong> · {rec.party_name}
                                                                <small style={{ display: "block" }}>{rec.date} · Ref: {rec.reference || "—"}</small>
                                                            </td>
                                                            <td>{money(rec.total, d.currency)}</td>
                                                            <td><strong style={{ color: "#0d5c46" }}>{money(rec.unallocated_credit || "0", d.currency)}</strong></td>
                                                            <td>
                                                                {openInvs.length === 0 ? (
                                                                    <span className="muted">No open invoices for this customer yet</span>
                                                                ) : (
                                                                    <form
                                                                        style={{ display: "flex", gap: 6, flexWrap: "wrap", alignItems: "center" }}
                                                                        onSubmit={(e) => {
                                                                            e.preventDefault();
                                                                            const fd = new FormData(e.currentTarget);
                                                                            const targetId = Number(fd.get("target_id"));
                                                                            const allocAmt = String(fd.get("amount") || "").trim();
                                                                            if (!targetId || !allocAmt) return;
                                                                            void post(`allocate-receipt/${rec.id}`, {
                                                                                target_id: targetId,
                                                                                amount: allocAmt,
                                                                                date: d.today,
                                                                            });
                                                                        }}
                                                                    >
                                                                        <select
                                                                            name="target_id"
                                                                            defaultValue={String(openInvs[0].id)}
                                                                            style={{ padding: "5px 8px", borderRadius: 6, border: "1px solid #cbd5e1", fontSize: 12.5 }}
                                                                        >
                                                                            {openInvs.map((inv) => (
                                                                                <option key={inv.id} value={inv.id}>
                                                                                    {inv.number} (Due: {Number(inv.outstanding).toFixed(2)})
                                                                                </option>
                                                                            ))}
                                                                        </select>
                                                                        <input
                                                                            name="amount"
                                                                            type="number"
                                                                            step="0.01"
                                                                            min="0.01"
                                                                            defaultValue={Math.min(
                                                                                Number(rec.unallocated_credit ?? 0),
                                                                                Number(openInvs[0].outstanding ?? 0)
                                                                            ).toFixed(2)}
                                                                            style={{ width: 100, padding: "5px 8px", borderRadius: 6, border: "1px solid #cbd5e1", fontSize: 12.5 }}
                                                                        />
                                                                        <button type="submit" className="primary" style={{ padding: "5px 10px", fontSize: 12 }}>
                                                                            Allocate Credit
                                                                        </button>
                                                                    </form>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            );
                        })()}
                        {tab !== "returns" && (
                            <button
                                onClick={() =>
                                    navigate(
                                        tab === "customer_receipts"
                                            ? "invoices"
                                            : "bills",
                                    )
                                }
                            >
                                {tab === "customer_receipts"
                                    ? "Receive payment from an invoice"
                                    : "Pay a supplier invoice"}
                            </button>
                        )}
                        {tab === "returns" && !selected && (
                            <button onClick={() => navigate("invoices")}>
                                Select an invoice for a return
                            </button>
                        )}
                        {list(
                            d.documents.filter(
                                (x) =>
                                    x.kind ===
                                    (tab === "customer_receipts"
                                        ? "customer_receipt"
                                        : tab === "supplier_payments"
                                          ? "supplier_payment"
                                          : "credit_return"),
                            ),
                            (doc) =>
                                tab === "customer_receipts"
                                    ? {
                                          quickShare: () => setShareDoc(doc),
                                          menu: [
                                              {
                                                  label: "Email / WhatsApp",
                                                  icon: <Send size={14} />,
                                                  dividerBefore: true,
                                                  onClick: () => setShareDoc(doc),
                                              },
                                          ],
                                      }
                                    : null,
                        )}
                    </>
                )}
                {tab === "suppliers" && (
                    <>
                        {can("purchasing.configure") && (
                            <div style={{ marginBottom: "0.75rem", display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8 }}>
                                <span className="muted" style={{ fontSize: 13 }}>
                                    Showing {d.suppliers.length} supplier(s). Select a supplier to filter procurement documents.
                                </span>
                                <button
                                    type="button"
                                    className="primary"
                                    onClick={() => setShowNewSupplier(true)}
                                >
                                    + Add New Supplier
                                </button>
                            </div>
                        )}
                        <TradeDrawer
                            open={can("purchasing.configure") && showNewSupplier}
                            title="Add New Supplier"
                            subtitle="Create a vendor profile with default payment terms."
                            onClose={() => setShowNewSupplier(false)}
                        >
                            <Form
                                title="Supplier details"
                                fields={[
                                    { key: "code", label: "Supplier code" },
                                    { key: "name", label: "Supplier name" },
                                    {
                                        key: "contact_name",
                                        label: "Contact name",
                                        optional: true,
                                    },
                                    {
                                        key: "email",
                                        label: "Email",
                                        type: "email",
                                        optional: true,
                                    },
                                    {
                                        key: "phone",
                                        label: "Phone",
                                        optional: true,
                                    },
                                    {
                                        key: "address",
                                        label: "Address",
                                        optional: true,
                                    },
                                    {
                                        key: "terms_days",
                                        label: "Payment terms (days)",
                                        value: "30",
                                    },
                                ]}
                                save={(v) =>
                                    post("suppliers", { ...v, active: true })
                                }
                            />
                        </TradeDrawer>
                        <div className="trade-card trade-table">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Supplier</th>
                                        <th>Payment terms</th>
                                        <th>Status</th>
                                        <th>Related documents</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {d.suppliers
                                        .filter(
                                            (s) =>
                                                (!party ||
                                                    String(s.id) === party) &&
                                                s.name
                                                    .toLowerCase()
                                                    .includes(
                                                        search.toLowerCase(),
                                                    ),
                                        )
                                        .map((s) => (
                                            <tr key={s.id}>
                                                <td>
                                                    <strong>{s.name}</strong>
                                                    <small>{s.code}</small>
                                                </td>
                                                <td>{s.terms_days} days</td>
                                                <td>
                                                    <span className="trade-status">
                                                        {s.active
                                                            ? "Active"
                                                            : "Inactive"}
                                                    </span>
                                                </td>
                                                <td>
                                                    <button
                                                        onClick={() => {
                                                            setParty(
                                                                String(s.id),
                                                            );
                                                            navigate("orders");
                                                        }}
                                                    >
                                                        View supplier documents
                                                    </button>
                                                    {can(
                                                        "purchasing.configure",
                                                    ) && (
                                                        <button
                                                            onClick={() =>
                                                                void action(
                                                                    "suppliers/" +
                                                                        s.id,
                                                                    {
                                                                        code: s.code,
                                                                        name: s.name,
                                                                        terms_days:
                                                                            s.terms_days,
                                                                        active: !s.active,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            {s.active
                                                                ? "Deactivate"
                                                                : "Activate"}
                                                        </button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                </tbody>
                            </table>
                            {!d.suppliers.length && (
                                <p className="trade-empty">
                                    No suppliers yet. Add your first supplier to
                                    get started.
                                </p>
                            )}
                        </div>
                    </>
                )}
                {tab === "orders" && (
                    <>
                        {can("purchasing.create") && (
                            <div style={{ marginBottom: "0.75rem", display: "flex", gap: 8, flexWrap: "wrap" }}>
                                <button
                                    type="button"
                                    className="primary"
                                    onClick={() => setShowNewOrder(true)}
                                >
                                    + New Purchase Order
                                </button>
                            </div>
                        )}
                        <TradeDrawer
                            open={can("purchasing.create") && showNewOrder}
                            title="Create Purchase Order"
                            subtitle="Issue a purchase order to a supplier for approval and goods receipt."
                            onClose={() => setShowNewOrder(false)}
                            wide
                        >
                            <Form
                                title="Order details"
                                fields={[
                                    {
                                        key: "supplier_id",
                                        label: "Supplier",
                                        options: suppliers,
                                        value:
                                            area === "purchasing"
                                                ? party
                                                : undefined,
                                    },
                                    {
                                        key: "warehouse_id",
                                        label: "Receiving warehouse",
                                        options: warehouses,
                                    },
                                    {
                                        key: "currency",
                                        label: "Order currency",
                                        options: [
                                            {
                                                value: d.currency,
                                                label: d.currency + " · Base",
                                            },
                                            ...(d.currencies ?? [])
                                                .filter(
                                                    (c) =>
                                                        c.code !== d.currency,
                                                )
                                                .map((c) => ({
                                                    value: c.code,
                                                    label:
                                                        c.code + " · " + c.name,
                                                })),
                                        ],
                                    },
                                    {
                                        key: "date",
                                        label: "Order date",
                                        type: "date",
                                        value: d.today,
                                    },
                                    {
                                        key: "expected_on",
                                        label: "Expected delivery",
                                        type: "date",
                                        optional: true,
                                    },
                                    {
                                        key: "notes",
                                        label: "Notes",
                                        optional: true,
                                    },
                                ]}
                                save={(v, id) =>
                                    post("orders", {
                                        ...v,
                                        expected_on: v.expected_on || null,
                                        request_id: id,
                                        items: items.map((i) => ({
                                            variant_id: i.variant_id ?? null,
                                            account_id: i.account_id ?? null,
                                            description: i.description ?? null,
                                            quantity: i.quantity,
                                            unit_cost: i.unit_cost,
                                        })),
                                    })
                                }
                                button="Create order"
                            >
                                {lines("cost")}
                            </Form>
                        </TradeDrawer>
                        {list(d.orders, (o) => {
                            const menu: MenuAction[] = [];
                            let primary: RowActionsConfig["primary"];
                            if (o.status === "draft" && can("purchasing.approve")) {
                                primary = {
                                    label: "Approve",
                                    onClick: () => void action("approve/" + o.id),
                                };
                            } else if (
                                ["approved", "partially_received"].includes(o.status ?? "") &&
                                can("purchasing.receive")
                            ) {
                                primary = {
                                    label: "Receive goods",
                                    onClick: () => choose(o, "receipts"),
                                };
                            }
                            if (
                                ["draft", "approved", "partially_received"].includes(o.status ?? "") &&
                                can("purchasing.create")
                            ) {
                                menu.push({
                                    label: "Cancel order",
                                    icon: <XCircle size={14} />,
                                    variant: "danger",
                                    dividerBefore: true,
                                    onClick: () => void action("cancel/" + o.id),
                                });
                            }
                            return { primary, menu };
                        })}
                    </>
                )}
                {tab === "receipts" && (
                    <>
                        <div style={{ display: "flex", gap: 8, flexWrap: "wrap", marginBottom: "0.75rem" }}>
                            {can("purchasing.receive") && d.allow_direct_grv_without_po !== false && (
                                <button type="button" className="primary" onClick={() => { setSelected(null); setShowDirectGrv(true); }}>
                                    + Direct GRV (No PO)
                                </button>
                            )}
                            <button onClick={() => navigate("orders")}>
                                Choose an approved purchase order
                            </button>
                        </div>
                        <TradeDrawer
                            open={!selected && showDirectGrv && can("purchasing.receive") && d.allow_direct_grv_without_po !== false}
                            title="Direct Goods Received Voucher (GRV — No PO)"
                            subtitle="Receives stock directly into inventory without a Purchase Order."
                            onClose={() => setShowDirectGrv(false)}
                            wide
                        >
                            <Form
                                key={"direct-grv-" + (party || "all")}
                                title="GRV details"
                                fields={[
                                    { key: "warehouse_id", label: "Warehouse", options: d.warehouses.map((w) => ({ value: String(w.id), label: w.name })), value: d.warehouses[0] ? String(d.warehouses[0].id) : "" },
                                    { key: "supplier_id", label: "Supplier", options: d.suppliers.map((s) => ({ value: String(s.id), label: s.name })), value: party || (d.suppliers[0] ? String(d.suppliers[0].id) : "") },
                                    ...(d.divisions && d.divisions.length > 0
                                        ? [{ key: "division_id", label: "Division", optional: true, value: divisionFilter !== "all" && divisionFilter !== "unallocated" ? divisionFilter : "", options: [{ value: "", label: "Unallocated / Corporate HQ" }, ...d.divisions.map((div) => ({ value: String(div.id), label: `${div.code} · ${div.name}` }))] }]
                                        : []),
                                    { key: "date", label: "Receipt date", type: "date", value: d.today },
                                    { key: "reference", label: "Delivery note / GRV ref", value: "GRV-DIRECT" },
                                ]}
                                save={async (v, id) => {
                                    await post("direct-receipts", {
                                        ...v,
                                        division_id: d.divisions && d.divisions.length > 0 ? (v.division_id ? Number(v.division_id) : null) : undefined,
                                        request_id: id,
                                        items: items.map((x) => ({ variant_id: x.variant_id, quantity: x.quantity, unit_cost: x.unit_cost || "0" })),
                                    });
                                }}
                                button="Post Direct GRV"
                            >
                                <p>Receives stock directly into inventory without a Purchase Order (configurable in Company Settings).</p>
                                {lines("cost")}
                            </Form>
                        </TradeDrawer>
                        <TradeDrawer
                            open={Boolean(selected && can("purchasing.receive"))}
                            title={selected ? "Receive " + selected.number : "Receive goods"}
                            subtitle="Enter delivered quantities only. Stock value uses the order's carrying cost."
                            onClose={() => setSelected(null)}
                            wide
                        >
                            {selected && (
                                <Form
                                    key={selected.id}
                                    title={"Receive " + selected.number}
                                    fields={basic}
                                    save={(v, id) =>
                                        post("receipts/" + selected.id, {
                                            ...v,
                                            request_id: id,
                                            items: quantities(),
                                        })
                                    }
                                    button="Post goods receipt"
                                >
                                    <p>
                                        Enter delivered quantities only. Receipt
                                        stock value uses the order's historical base
                                        carrying cost.
                                    </p>
                                    {lines("quantity")}
                                </Form>
                            )}
                        </TradeDrawer>
                        {list(
                            d.documents.filter((x) => x.kind === "receipt"),
                            (r) => ({
                                primary: can("purchasing.bill")
                                    ? {
                                          label: "Match bill",
                                          onClick: () => choose(r, "bills"),
                                      }
                                    : undefined,
                                menu: r.supplier_id
                                    ? [
                                          {
                                              label: "Supplier General Ledger (GL)",
                                              icon: <BookOpen size={14} />,
                                              onClick: () => setPartyGlModal({ role: "supplier", partyId: Number(r.supplier_id) }),
                                          },
                                          {
                                              label: "Supplier Statement (PDF Print)",
                                              icon: <Printer size={14} />,
                                              href: `/trade/statement/supplier/${r.supplier_id}/print`,
                                              target: "_blank",
                                          },
                                      ]
                                    : [],
                            }),
                        )}
                    </>
                )}
                {tab === "bills" && (
                    <>
                        <div style={{ display: "flex", gap: "8px", marginBottom: "16px", flexWrap: "wrap" }}>
                            {can("purchasing.bill") && (
                                <button
                                    type="button"
                                    className="primary"
                                    onClick={() => {
                                        setSelected(null);
                                        setDirectBill(true);
                                    }}
                                >
                                    + Record Direct Supplier Invoice
                                </button>
                            )}
                            <button onClick={() => navigate("receipts")}>
                                Choose a goods receipt to match
                            </button>
                        </div>
                        <TradeDrawer
                            open={directBill && can("purchasing.bill")}
                            title="Direct Supplier Invoice (Cost of Sales / Expense)"
                            subtitle="Post expenditure directly to GL accounts without requiring a prior PO or GRV."
                            onClose={() => setDirectBill(false)}
                            wide
                        >
                            <Form
                                title="Supplier invoice details"
                                fields={[
                                    {
                                        key: "supplier_id",
                                        label: "Supplier",
                                        options: suppliers,
                                    },
                                    ...(d.divisions && d.divisions.length > 0
                                        ? [{ key: "division_id", label: "Division", optional: true, value: divisionFilter !== "all" && divisionFilter !== "unallocated" ? divisionFilter : "", options: [{ value: "", label: "Unallocated / Corporate HQ" }, ...d.divisions.map((div) => ({ value: String(div.id), label: `${div.code} · ${div.name}` }))] }]
                                        : []),
                                    ...basic,
                                    {
                                        key: "due_on",
                                        label: "Payment due",
                                        type: "date",
                                        value: d.today,
                                    },
                                    {
                                        key: "tax_rate",
                                        label: "Input tax %",
                                        value: "0",
                                    },
                                ]}
                                save={(v, id) =>
                                    post("direct-bills", {
                                        ...v,
                                        division_id: d.divisions && d.divisions.length > 0 ? (v.division_id ? Number(v.division_id) : null) : undefined,
                                        request_id: id,
                                        items: items.map((i) => ({
                                            variant_id: i.variant_id ?? null,
                                            account_id: i.account_id ?? null,
                                            description: i.description ?? null,
                                            quantity: i.quantity,
                                            unit_cost: i.unit_cost,
                                        })),
                                    })
                                }
                                button="Post direct supplier invoice"
                            >
                                <p>
                                    Reference is the supplier invoice number.
                                    Direct expenditure lines map straight to your selected
                                    Cost of Sales or Expense accounts without requiring prior GRV or PO.
                                </p>
                                {lines("cost")}
                            </Form>
                        </TradeDrawer>
                        <TradeDrawer
                            open={Boolean(selected?.kind === "receipt" && can("purchasing.bill"))}
                            title={selected ? "Match Supplier Invoice to " + selected.number : "Match Supplier Invoice"}
                            subtitle="Clears received inventory accruals without receiving stock again."
                            onClose={() => setSelected(null)}
                            wide
                        >
                            {selected?.kind === "receipt" && (
                                <Form
                                    key={selected.id}
                                    title={"Supplier invoice against " + selected.number}
                                    fields={[
                                        ...basic,
                                        {
                                            key: "due_on",
                                            label: "Payment due",
                                            type: "date",
                                            value: d.today,
                                        },
                                        {
                                            key: "tax_rate",
                                            label: "Input tax %",
                                            value: "0",
                                        },
                                    ]}
                                    save={(v, id) =>
                                        post("bills/" + selected.id, {
                                            ...v,
                                            request_id: id,
                                            items: quantities(),
                                        })
                                    }
                                    button="Post supplier invoice"
                                >
                                    <p>
                                        Reference is the supplier invoice
                                        number. Billing clears received
                                        inventory accruals and does not receive
                                        stock again. The bill inherits the order
                                        currency and stores its approved rate
                                        for the bill date.
                                    </p>
                                    {lines("quantity")}
                                </Form>
                            )}
                        </TradeDrawer>
                        {list(
                            d.documents.filter((x) =>
                                ["bill", "opening_payable"].includes(x.kind),
                            ),
                            (b) => ({
                                primary:
                                    can("purchasing.pay") && Number(b.outstanding) > 0
                                        ? {
                                              label: "Pay bill",
                                              onClick: () => setSelected(b),
                                          }
                                        : undefined,
                                menu: b.supplier_id
                                    ? [
                                          {
                                              label: "Supplier General Ledger (GL)",
                                              icon: <BookOpen size={14} />,
                                              onClick: () => setPartyGlModal({ role: "supplier", partyId: Number(b.supplier_id) }),
                                          },
                                          {
                                              label: "Supplier Statement (PDF Print)",
                                              icon: <Printer size={14} />,
                                              href: `/trade/statement/supplier/${b.supplier_id}/print`,
                                              target: "_blank",
                                          },
                                          ...(d.divisions && d.divisions.length > 0 && (can("purchasing.bill") || can("company.configure") || can("accounting.post"))
                                              ? [
                                                    {
                                                        label: "Reallocate division",
                                                        icon: <Layers size={14} />,
                                                        dividerBefore: true,
                                                        onClick: () => {
                                                            setReallocatingDoc(b);
                                                            setReallocDivisionId(b.division_id ? String(b.division_id) : "");
                                                            setReallocReason("");
                                                            setReallocCascade(true);
                                                        },
                                                    },
                                                ]
                                              : []),
                                      ]
                                    : d.divisions && d.divisions.length > 0 && (can("purchasing.bill") || can("company.configure") || can("accounting.post"))
                                      ? [
                                            {
                                                label: "Reallocate division",
                                                icon: <Layers size={14} />,
                                                onClick: () => {
                                                    setReallocatingDoc(b);
                                                    setReallocDivisionId(b.division_id ? String(b.division_id) : "");
                                                    setReallocReason("");
                                                    setReallocCascade(true);
                                                },
                                            },
                                        ]
                                      : [],
                            }),
                        )}
                    </>
                )}
                {tab === "customers" && (
                    <>
                        <div style={{ marginBottom: "0.75rem", display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8 }}>
                            <span className="muted" style={{ fontSize: 13 }}>
                                Showing {d.customers.length} customer(s). Use the top <strong>Customer workspace</strong> dropdown on any tab to filter documents by customer.
                            </span>
                            <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
                                {can("sales.quote") && (
                                    <button
                                        type="button"
                                        className="primary"
                                        onClick={() => { setEditingCustomer(null); setShowNewCustomerForm(true); }}
                                    >
                                        + Add New Customer
                                    </button>
                                )}
                                {can("sales.configure") && (
                                    <button
                                        type="button"
                                        onClick={() => setShowCreditSettings(true)}
                                    >
                                        Credit Limits & Terms
                                    </button>
                                )}
                            </div>
                        </div>
                        <TradeDrawer
                            open={can("sales.quote") && !editingCustomer && showNewCustomerForm}
                            title="Add New Customer"
                            subtitle="Create a customer account for quotations, invoicing, and ledger tracking."
                            onClose={() => setShowNewCustomerForm(false)}
                        >
                            <Form
                                title="Customer details"
                                fields={[
                                    { key: "name", label: "Customer name" },
                                    {
                                        key: "email",
                                        label: "Customer email",
                                        type: "email",
                                        optional: true,
                                    },
                                    {
                                        key: "phone",
                                        label: "Customer phone",
                                        optional: true,
                                    },
                                    {
                                        key: "address",
                                        label: "Customer address",
                                        optional: true,
                                    },
                                ]}
                                save={(v) => post("customers", v)}
                            />
                        </TradeDrawer>
                        <TradeDrawer
                            open={Boolean(viewingCustomer)}
                            title={viewingCustomer ? viewingCustomer.name : "Customer Details"}
                            subtitle="Customer contact & billing profile"
                            onClose={() => setViewingCustomer(null)}
                        >
                            {viewingCustomer && (
                                <section
                                    className="trade-card"
                                    aria-label="Customer details"
                                >
                                    <p>
                                        <strong>Email:</strong>{" "}
                                        {viewingCustomer.email || "Not provided"}
                                    </p>
                                    <p>
                                        <strong>Phone:</strong>{" "}
                                        {viewingCustomer.phone || "Not provided"}
                                    </p>
                                    <p style={{ whiteSpace: "pre-line" }}>
                                        <strong>Address:</strong>{" "}
                                        {viewingCustomer.address || "Not provided"}
                                    </p>
                                    <div style={{ display: "flex", gap: 8, marginTop: 12 }}>
                                        <button
                                            type="button"
                                            className="primary"
                                            onClick={() => {
                                                const id = viewingCustomer.id;
                                                setViewingCustomer(null);
                                                setPartyGlModal({ role: "customer", partyId: id });
                                            }}
                                        >
                                            Open General Ledger (GL)
                                        </button>
                                        <a
                                            className="secondary"
                                            href={`/trade/statement/customer/${viewingCustomer.id}/print`}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            Statement (PDF)
                                        </a>
                                    </div>
                                </section>
                            )}
                        </TradeDrawer>
                        <TradeDrawer
                            open={Boolean(editingCustomer && can("sales.quote"))}
                            title={editingCustomer ? "Edit Customer: " + editingCustomer.name : "Edit Customer"}
                            onClose={() => setEditingCustomer(null)}
                        >
                            {editingCustomer && (
                                <Form
                                    key={editingCustomer.id}
                                    title="Customer details"
                                fields={[
                                    {
                                        key: "name",
                                        label: "Customer name",
                                        value: editingCustomer.name,
                                    },
                                    {
                                        key: "email",
                                        label: "Customer email",
                                        type: "email",
                                        optional: true,
                                        value: editingCustomer.email ?? "",
                                    },
                                    {
                                        key: "phone",
                                        label: "Customer phone",
                                        optional: true,
                                        value: editingCustomer.phone ?? "",
                                    },
                                    {
                                        key: "address",
                                        label: "Customer address",
                                        optional: true,
                                        value: editingCustomer.address ?? "",
                                    },
                                ]}
                                save={async (v) => {
                                    await axios.patch(
                                        `/trade/customers/${editingCustomer.id}`,
                                        v,
                                    );
                                    await reload();
                                    setEditingCustomer(null);
                                    setNotice("Customer updated successfully.");
                                }}
                                button="Save customer changes"
                            >
                                    <button
                                        type="button"
                                        onClick={() => setEditingCustomer(null)}
                                    >
                                        Cancel
                                    </button>
                                </Form>
                            )}
                        </TradeDrawer>
                        {deletingCustomer && (
                            <section
                                className="trade-card"
                                role="alertdialog"
                                aria-label="Confirm customer deletion"
                            >
                                <h3>Delete {deletingCustomer.name}?</h3>
                                <p>
                                    Only unused customer records can be deleted.
                                    Customers with documents, sales or loyalty
                                    history are protected.
                                </p>
                                <button
                                    disabled={deleting}
                                    onClick={async () => {
                                        setDeleting(true);
                                        try {
                                            await axios.delete(
                                                `/trade/customers/${deletingCustomer.id}`,
                                            );
                                            await reload();
                                            if (
                                                party ===
                                                String(deletingCustomer.id)
                                            )
                                                setParty("");
                                            setDeletingCustomer(null);
                                            setViewingCustomer(null);
                                            setEditingCustomer(null);
                                            setNotice(
                                                "Customer deleted successfully.",
                                            );
                                        } catch (e) {
                                            setNotice(error(e));
                                        } finally {
                                            setDeleting(false);
                                        }
                                    }}
                                >
                                    {deleting
                                        ? "Deleting…"
                                        : "Confirm delete customer"}
                                </button>
                                <button
                                    disabled={deleting}
                                    onClick={() => setDeletingCustomer(null)}
                                >
                                    Cancel deletion
                                </button>
                            </section>
                        )}
                        <div className="trade-card trade-table">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Customer / contact</th>
                                        <th>Related documents</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {d.customers
                                        .filter(
                                            (s) =>
                                                (!party ||
                                                    String(s.id) === party) &&
                                                `${s.name} ${s.email ?? ""} ${s.phone ?? ""} ${s.address ?? ""}`
                                                    .toLowerCase()
                                                    .includes(
                                                        search.toLowerCase(),
                                                    ),
                                        )
                                        .map((s) => (
                                            <tr key={s.id}>
                                                <td>
                                                    <strong>{s.name}</strong>
                                                    <small>
                                                        {s.email || "No email"}
                                                    </small>
                                                    <small>
                                                        {s.phone || "No phone"}
                                                    </small>
                                                    {s.address && (
                                                        <small>
                                                            {s.address}
                                                        </small>
                                                    )}
                                                </td>
                                                <td>
                                                    <button
                                                        onClick={() => {
                                                            setParty(
                                                                String(s.id),
                                                            );
                                                            navigate("quotes");
                                                        }}
                                                    >
                                                        View customer documents
                                                    </button>
                                                    <button
                                                        onClick={() => {
                                                            setViewingCustomer(
                                                                s,
                                                            );
                                                            setEditingCustomer(
                                                                null,
                                                            );
                                                        }}
                                                    >
                                                        View customer
                                                    </button>
                                                    {can("sales.quote") && (
                                                        <button
                                                            onClick={() => {
                                                                setEditingCustomer(
                                                                    s,
                                                                );
                                                                setViewingCustomer(
                                                                    null,
                                                                );
                                                                setDeletingCustomer(
                                                                    null,
                                                                );
                                                            }}
                                                        >
                                                            Edit customer
                                                        </button>
                                                    )}
                                                    {can("sales.configure") && (
                                                        <button
                                                            onClick={() => {
                                                                setDeletingCustomer(
                                                                    s,
                                                                );
                                                                setNotice("");
                                                            }}
                                                        >
                                                            Delete customer
                                                        </button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                </tbody>
                            </table>
                            {!d.customers.length && (
                                <p className="trade-empty">
                                    No customers yet. Add your first customer to
                                    get started.
                                </p>
                            )}
                        </div>
                        <TradeDrawer
                            open={can("sales.configure") && showCreditSettings}
                            title="Customer Credit Limits & Terms"
                            subtitle="Configure credit limit, payment terms (days), and active/blocked status."
                            onClose={() => setShowCreditSettings(false)}
                        >
                            <Form
                                title="Credit profile"
                                fields={[
                                    {
                                        key: "customer_id",
                                        label: "Credit customer",
                                        options: customers,
                                        value:
                                            area === "sales"
                                                ? party
                                                : undefined,
                                    },
                                    {
                                        key: "credit_limit",
                                        label: "Credit limit",
                                        value: "0",
                                    },
                                    {
                                        key: "terms_days",
                                        label: "Credit terms (days)",
                                        value: "30",
                                    },
                                    {
                                        key: "active",
                                        label: "Credit status",
                                        options: [
                                            { value: "true", label: "Active" },
                                            {
                                                value: "false",
                                                label: "Blocked",
                                            },
                                        ],
                                    },
                                ]}
                                save={(v) =>
                                    post("credits", {
                                        ...v,
                                        active: v.active === "true",
                                    })
                                }
                            />
                        </TradeDrawer>
                    </>
                )}
                {(tab === "quotes" ||
                    (tab === "invoice_edit" &&
                        selected?.kind === "invoice")) && (
                    <>
                        {tab === "quotes" && can("sales.quote") && (
                            <div style={{ display: "flex", gap: 8, flexWrap: "wrap", marginBottom: "0.75rem" }}>
                                <button
                                    type="button"
                                    className="primary"
                                    onClick={() => {
                                        setSelected(null);
                                        setPreview(null);
                                        setShowNewQuote(true);
                                    }}
                                >
                                    + New Quotation
                                </button>
                            </div>
                        )}
                        <TradeDrawer
                            open={
                                can(
                                    tab === "invoice_edit"
                                        ? "sales.invoice"
                                        : "sales.quote",
                                ) && (showNewQuote || Boolean(selected))
                            }
                            title={
                                selected?.id
                                    ? (tab === "invoice_edit"
                                          ? "Edit Invoice "
                                          : "Revise Quotation ") +
                                      selected.number
                                    : "Create Sales Quotation"
                            }
                            subtitle={
                                tab === "invoice_edit"
                                    ? "Stock and accounting changes are applied together under the same invoice number."
                                    : "Prepare line items, preview totals, and issue the quotation."
                            }
                            onClose={() => {
                                setShowNewQuote(false);
                                if (tab === "invoice_edit") {
                                    navigate("invoices");
                                } else {
                                    setSelected(null);
                                    setPreview(null);
                                }
                            }}
                            wide
                        >
                            <Form
                                key={"quote-" + (selected?.id ?? "new")}
                                title={
                                    selected?.id
                                        ? (tab === "invoice_edit"
                                              ? "Edit invoice "
                                              : "Edit quotation ") +
                                          selected.number
                                        : "Quotation details"
                                }
                                fields={[
                                    {
                                        key: "currency",
                                        label:
                                            tab === "invoice_edit"
                                                ? "Invoice currency"
                                                : "Quotation currency",
                                        disabled: tab === "invoice_edit",
                                        value: selected?.currency_snapshot
                                            ?.currency,
                                        options: [
                                            {
                                                value: d.currency,
                                                label: d.currency + " | Base",
                                            },
                                            ...(d.currencies ?? [])
                                                .filter(
                                                    (c) =>
                                                        c.code !== d.currency,
                                                )
                                                .map((c) => ({
                                                    value: c.code,
                                                    label:
                                                        c.code + " | " + c.name,
                                                })),
                                        ],
                                    },
                                    {
                                        key: "customer_id",
                                        label: "Customer",
                                        disabled: tab === "invoice_edit",
                                        value: selected?.customer_id
                                            ? String(selected.customer_id)
                                            : party || undefined,
                                        options: customers,
                                    },
                                    {
                                        key: "warehouse_id",
                                        label: "Selling warehouse",
                                        disabled: tab === "invoice_edit",
                                        value: selected?.warehouse_id
                                            ? String(selected.warehouse_id)
                                            : undefined,
                                        options: warehouses,
                                    },
                                    ...basic.map((f) => ({
                                        ...f,
                                        value: selected
                                            ? f.key === "date"
                                                ? tab === "invoice_edit"
                                                    ? d.today
                                                    : selected.date
                                                : (selected.reference ?? "")
                                            : f.value,
                                    })),
                                    {
                                        key: "due_on",
                                        label:
                                            tab === "invoice_edit"
                                                ? "Payment due"
                                                : "Quote expiry",
                                        type: "date",
                                        value: selected?.due_on ?? d.today,
                                    },
                                    {
                                        key: "notes",
                                        label:
                                            tab === "invoice_edit"
                                                ? "Invoice notes"
                                                : "Quote notes",
                                        optional: true,
                                        value: selected?.notes ?? "",
                                    },
                                    {
                                        key: "prices_include_vat",
                                        label: "Unit prices",
                                        value: String(
                                            selected?.items[0]
                                                ?.prices_include_vat ?? false,
                                        ),
                                        options: [
                                            {
                                                value: "false",
                                                label: "Exclude VAT: add VAT on top",
                                            },
                                            {
                                                value: "true",
                                                label: "Include VAT: extract VAT from price",
                                            },
                                        ],
                                    },
                                ]}
                                onChange={() => setPreview(null)}
                                preview={async (v, id) =>
                                    setPreview(
                                        (
                                            await axios.post(
                                                (tab === "invoice_edit"
                                                    ? "/trade/invoice-preview"
                                                    : "/trade/quote-preview") +
                                                    (selected?.id
                                                        ? "/" + selected.id
                                                        : ""),
                                                quotePayload(v, id),
                                            )
                                        ).data.data,
                                    )
                                }
                                save={async (v, id) => {
                                    await post(
                                        (tab === "invoice_edit"
                                            ? "invoice-edits"
                                            : "quotes") +
                                            (selected?.id
                                                ? "/" + selected.id
                                                : ""),
                                        quotePayload(v, id),
                                    );
                                    setSelected(null);
                                    setPreview(null);
                                    if (tab === "invoice_edit") {
                                        setTab("invoices");
                                        setNotice(
                                            "Invoice updated successfully.",
                                        );
                                    } else
                                        setNotice(
                                            "Quotation saved successfully.",
                                        );
                                }}
                                button={
                                    selected?.id
                                        ? tab === "invoice_edit"
                                            ? "Save invoice changes"
                                            : "Save quotation changes"
                                        : "Save quotation"
                                }
                            >
                                <p>
                                    Quotes do not reserve stock. Services can be
                                    invoiced without stock. Select whether
                                    entered prices include VAT. Credit and
                                    available stock are checked when invoicing.
                                </p>
                                {selected && (
                                    <p>
                                        Saving keeps the same{" "}
                                        {tab === "invoice_edit"
                                            ? "invoice"
                                            : "quotation"}{" "}
                                        number. Earlier versions are retained in
                                        History.
                                    </p>
                                )}
                                {lines("price")}
                                {preview && (
                                    <DocumentPreview
                                        logoUrl={d.company_logo_url}
                                        data={preview}
                                        currency={d.currency}
                                        title="Quotation / invoice totals preview"
                                    />
                                )}
                                {selected && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setShowNewQuote(false);
                                            navigate(
                                                tab === "invoice_edit"
                                                    ? "invoices"
                                                    : "quotes",
                                            );
                                        }}
                                    >
                                        Cancel editing
                                    </button>
                                )}
                            </Form>
                        </TradeDrawer>
                        {tab === "quotes" && deletingQuote && (
                            <section
                                className="trade-card xero-delete-alert"
                                role="alertdialog"
                                aria-label="Confirm quotation deletion"
                            >
                                <h3>Delete quotation {deletingQuote.number}?</h3>
                                <p>
                                    This removes {deletingQuote.number} ({deletingQuote.party_name} ·{" "}
                                    {d.currency} {formatMoney(deletingQuote.total)}) from active quotations.
                                    Revised or invoiced quotations cannot be deleted.
                                </p>
                                <button
                                    type="button"
                                    className="xero-btn-danger"
                                    disabled={deletingQuoteBusy}
                                    onClick={async () => {
                                        setDeletingQuoteBusy(true);
                                        try {
                                            await axios.delete(`/trade/quotes/${deletingQuote.id}`);
                                            await reload();
                                            setDeletingQuote(null);
                                            setNotice("Quotation deleted successfully.");
                                        } catch (e) {
                                            setNotice(error(e));
                                        } finally {
                                            setDeletingQuoteBusy(false);
                                        }
                                    }}
                                >
                                    {deletingQuoteBusy ? "Deleting…" : "Confirm delete quotation"}
                                </button>
                                <button
                                    type="button"
                                    disabled={deletingQuoteBusy}
                                    onClick={() => setDeletingQuote(null)}
                                >
                                    Cancel
                                </button>
                            </section>
                        )}
                        {tab === "quotes" &&
                            list(
                                d.documents.filter((x) => x.kind === "quote"),
                                (q) => {
                                    const menu: MenuAction[] = [
                                        {
                                            label: "Email / WhatsApp",
                                            icon: <Send size={14} />,
                                            dividerBefore: true,
                                            onClick: () => setShareDoc(q),
                                        },
                                    ];
                                    if (!q.quote_closed && !q.quote_archived) {
                                        menu.push({
                                            label:
                                                paynowLoading === q.id
                                                    ? "Opening Paynow…"
                                                    : "Pay Online (Paynow)",
                                            icon: <Zap size={14} />,
                                            variant: "paynow",
                                            disabled: paynowLoading === q.id,
                                            onClick: () => void handlePaynow(q.id),
                                        });
                                        if (can("sales.quote")) {
                                            menu.push({
                                                label: "Edit quotation",
                                                icon: <Pencil size={14} />,
                                                onClick: () => editQuote(q),
                                            });
                                        }
                                        if (can("sales.invoice")) {
                                            menu.push({
                                                label: "Accept & invoice",
                                                icon: <CheckCircle2 size={14} />,
                                                onClick: () => {
                                                    setSelected(q);
                                                    setPreview(null);
                                                    setTab("invoices");
                                                },
                                            });
                                        }
                                        if (can("sales.quote")) {
                                            menu.push({
                                                label: "Archive quotation",
                                                icon: <Archive size={14} />,
                                                dividerBefore: true,
                                                onClick: async () => {
                                                    try {
                                                        await axios.post(`/trade/quotes/${q.id}/archive`);
                                                        await reload();
                                                        setNotice(`Quotation ${q.number} archived.`);
                                                    } catch (e) {
                                                        setNotice(error(e));
                                                    }
                                                },
                                            });
                                            menu.push({
                                                label: "Delete quotation",
                                                icon: <Trash2 size={14} />,
                                                variant: "danger",
                                                onClick: () => {
                                                    setDeletingQuote(q);
                                                    setNotice("");
                                                },
                                            });
                                        }
                                    } else if (q.quote_archived && can("sales.quote")) {
                                        menu.push({
                                            label: "Restore quotation",
                                            icon: <ArchiveRestore size={14} />,
                                            dividerBefore: true,
                                            onClick: async () => {
                                                try {
                                                    await axios.post(`/trade/quotes/${q.id}/unarchive`);
                                                    await reload();
                                                    setNotice(`Quotation ${q.number} restored to active quotations.`);
                                                } catch (e) {
                                                    setNotice(error(e));
                                                }
                                            },
                                        });
                                    }
                                    return {
                                        primary:
                                            !q.quote_closed && !q.quote_archived && can("sales.invoice")
                                                ? {
                                                      label: "Invoice",
                                                      onClick: () => {
                                                          setSelected(q);
                                                          setPreview(null);
                                                          setTab("invoices");
                                                      },
                                                  }
                                                : undefined,
                                        quickShare: () => setShareDoc(q),
                                        menu,
                                    };
                                },
                            )}
                    </>
                )}
                {tab === "invoices" && (
                    <>
                        {can("sales.receive") && (() => {
                            const credits = d.documents.filter(
                                (doc) => doc.kind === "customer_receipt" && Number(doc.unallocated_credit ?? 0) > 0.0001
                            );
                            if (credits.length === 0) return null;
                            return (
                                <section className="panel" style={{ borderLeft: "4px solid #0d5c46", marginBottom: "1rem" }}>
                                    <h3 style={{ marginTop: 0 }}>Unallocated Customer Credits &amp; Overpayments ({credits.length})</h3>
                                    <p className="muted" style={{ fontSize: 13 }}>
                                        You have unallocated overpayment / advance receipt balances. Pick an unpaid invoice below and click <strong>Allocate Credit</strong> to clear it.
                                    </p>
                                    <div className="table-wrap">
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th>Receipt # &amp; Customer</th>
                                                    <th>Unallocated Balance</th>
                                                    <th>Allocate to Unpaid Invoice</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {credits.map((rec) => {
                                                    const openInvs = d.documents.filter(
                                                        (inv) =>
                                                            ["invoice", "opening_receivable"].includes(inv.kind) &&
                                                            inv.customer_id === rec.customer_id &&
                                                            Number(inv.outstanding ?? 0) > 0.0001
                                                    );
                                                    return (
                                                        <tr key={rec.id}>
                                                            <td>
                                                                <strong>{rec.number}</strong> · {rec.party_name}
                                                                <small style={{ display: "block" }}>{rec.date} · Ref: {rec.reference || "—"}</small>
                                                            </td>
                                                            <td><strong style={{ color: "#0d5c46" }}>{money(rec.unallocated_credit || "0", d.currency)}</strong></td>
                                                            <td>
                                                                {openInvs.length === 0 ? (
                                                                    <span className="muted">No other open invoices for this customer</span>
                                                                ) : (
                                                                    <form
                                                                        style={{ display: "flex", gap: 6, flexWrap: "wrap", alignItems: "center" }}
                                                                        onSubmit={(e) => {
                                                                            e.preventDefault();
                                                                            const fd = new FormData(e.currentTarget);
                                                                            const targetId = Number(fd.get("target_id"));
                                                                            const allocAmt = String(fd.get("amount") || "").trim();
                                                                            if (!targetId || !allocAmt) return;
                                                                            void post(`allocate-receipt/${rec.id}`, {
                                                                                target_id: targetId,
                                                                                amount: allocAmt,
                                                                                date: d.today,
                                                                            });
                                                                        }}
                                                                    >
                                                                        <select
                                                                            name="target_id"
                                                                            defaultValue={String(openInvs[0].id)}
                                                                            style={{ padding: "5px 8px", borderRadius: 6, border: "1px solid #cbd5e1", fontSize: 12.5 }}
                                                                        >
                                                                            {openInvs.map((inv) => (
                                                                                <option key={inv.id} value={inv.id}>
                                                                                    {inv.number} (Due: {Number(inv.outstanding).toFixed(2)})
                                                                                </option>
                                                                            ))}
                                                                        </select>
                                                                        <input
                                                                            name="amount"
                                                                            type="number"
                                                                            step="0.01"
                                                                            min="0.01"
                                                                            defaultValue={Math.min(
                                                                                Number(rec.unallocated_credit ?? 0),
                                                                                Number(openInvs[0].outstanding ?? 0)
                                                                            ).toFixed(2)}
                                                                            style={{ width: 100, padding: "5px 8px", borderRadius: 6, border: "1px solid #cbd5e1", fontSize: 12.5 }}
                                                                        />
                                                                        <button type="submit" className="primary" style={{ padding: "5px 10px", fontSize: 12 }}>
                                                                            Allocate Credit
                                                                        </button>
                                                                    </form>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            );
                        })()}
                        <div style={{ display: "flex", gap: 8, flexWrap: "wrap", marginBottom: "0.75rem" }}>
                            {can("sales.invoice") && d.allow_direct_invoice_without_quote !== false && (
                                <button type="button" className="primary" onClick={() => { setSelected(null); setShowDirectInvoice(true); }}>
                                    + Create Direct Invoice (No Quote)
                                </button>
                            )}
                            <button onClick={() => navigate("quotes")}>
                                Choose a quotation to invoice
                            </button>
                        </div>
                        <TradeDrawer
                            open={!selected && showDirectInvoice && can("sales.invoice") && d.allow_direct_invoice_without_quote !== false}
                            title="Create Direct Customer Invoice (No Quotation)"
                            subtitle="Creates and posts a customer invoice directly to GL & Stock without a prior quotation."
                            onClose={() => setShowDirectInvoice(false)}
                            wide
                        >
                            <Form
                                key={"direct-inv-" + (party || "all")}
                                title="Direct invoice details"
                                fields={[
                                    { key: "warehouse_id", label: "Warehouse", options: d.warehouses.map((w) => ({ value: String(w.id), label: w.name })), value: d.warehouses[0] ? String(d.warehouses[0].id) : "" },
                                    { key: "customer_id", label: "Customer", options: d.customers.map((c) => ({ value: String(c.id), label: c.name })), value: party || (d.customers[0] ? String(d.customers[0].id) : "") },
                                    ...(d.divisions && d.divisions.length > 0
                                        ? [{ key: "division_id", label: "Division", optional: true, value: divisionFilter !== "all" && divisionFilter !== "unallocated" ? divisionFilter : "", options: [{ value: "", label: "Unallocated / Corporate HQ" }, ...d.divisions.map((div) => ({ value: String(div.id), label: `${div.code} · ${div.name}` }))] }]
                                        : []),
                                    { key: "date", label: "Invoice date", type: "date", value: d.today },
                                    { key: "reference", label: "Reference / PO #", optional: true, value: "" },
                                    { key: "notes", label: "Notes (optional)", optional: true, value: "" },
                                ]}
                                save={async (v, id) => {
                                    await post("direct-invoices", {
                                        ...v,
                                        division_id: d.divisions && d.divisions.length > 0 ? (v.division_id ? Number(v.division_id) : null) : undefined,
                                        request_id: id,
                                        items: items.map((x) => ({
                                            variant_id: x.variant_id,
                                            quantity: x.quantity,
                                            unit_price: x.unit_price || "0",
                                            discount_percent: x.discount_percent || "0",
                                        })),
                                    });
                                }}
                                button="Post Direct Invoice"
                            >
                                <p>Creates and posts a customer invoice directly to GL &amp; Stock without requiring a prior quotation (configurable in Company Settings).</p>
                                {lines("price")}
                            </Form>
                        </TradeDrawer>
                        <TradeDrawer
                            open={Boolean(selected?.kind === "quote" && can("sales.invoice"))}
                            title={selected ? "Invoice Accepted Quote " + selected.number : "Invoice Quotation"}
                            subtitle="Confirm customer acceptance and post the credit invoice to GL & Stock."
                            onClose={() => setSelected(null)}
                            wide
                        >
                            {selected?.kind === "quote" && (
                                <Form
                                    key={selected.id}
                                    title={"Invoice accepted quote " + selected.number}
                                    fields={[
                                        {
                                            key: "date",
                                            label: "Invoice date",
                                            type: "date",
                                            value: d.today,
                                        },
                                    ]}
                                    save={(v, id) =>
                                        post("invoices/" + selected.id, {
                                            ...v,
                                            accepted: true,
                                            request_id: id,
                                        })
                                    }
                                    button="Accept quote and post credit invoice"
                                >
                                    <p>
                                        Confirm customer acceptance. Posting reduces
                                        physical stock and increases customer credit
                                        outstanding. Services require no stock. This
                                        preview is not a posted invoice; stock,
                                        credit and expiry are checked on posting.
                                    </p>
                                    <DocumentPreview
                                        logoUrl={d.company_logo_url}
                                        data={selected}
                                        currency={d.currency}
                                        title={"Invoice preview | " + selected.number}
                                    />
                                    {can("sales.quote") && (
                                        <button
                                            type="button"
                                            onClick={() => editQuote(selected)}
                                        >
                                            Edit quotation before invoicing
                                        </button>
                                    )}
                                </Form>
                            )}
                        </TradeDrawer>
                        {list(
                            d.documents.filter((x) =>
                                ["invoice", "opening_receivable"].includes(
                                    x.kind,
                                ),
                            ),
                            (i) => {
                                const menu: MenuAction[] = [];
                                if (i.customer_id) {
                                    menu.push(
                                        {
                                            label: "Customer General Ledger (GL)",
                                            icon: <BookOpen size={14} />,
                                            onClick: () => setPartyGlModal({ role: "customer", partyId: Number(i.customer_id) }),
                                        },
                                        {
                                            label: "Customer Statement (PDF Print)",
                                            icon: <Printer size={14} />,
                                            href: `/trade/statement/customer/${i.customer_id}/print`,
                                            target: "_blank",
                                        },
                                    );
                                }
                                if (i.kind === "invoice") {
                                    menu.push(
                                        {
                                            label: "Email / WhatsApp",
                                            icon: <Send size={14} />,
                                            dividerBefore: true,
                                            onClick: () => setShareDoc(i),
                                        },
                                        {
                                            label: "Preview invoice",
                                            icon: <Eye size={14} />,
                                            onClick: () => {
                                                setPreview(i);
                                                setSelected(null);
                                            },
                                        },
                                    );
                                    if (Number(i.outstanding) > 0) {
                                        menu.push({
                                            label:
                                                paynowLoading === i.id
                                                    ? "Opening Paynow…"
                                                    : "Pay Online (Paynow)",
                                            icon: <Zap size={14} />,
                                            variant: "paynow",
                                            disabled: paynowLoading === i.id,
                                            onClick: () => void handlePaynow(i.id),
                                        });
                                    }
                                    if (can("sales.invoice")) {
                                        if (i.invoice_editable) {
                                            menu.push({
                                                label: "Edit invoice",
                                                icon: <Pencil size={14} />,
                                                onClick: () => editQuote(i),
                                            });
                                        }
                                        menu.push({
                                            label:
                                                d.divisions && d.divisions.length > 0
                                                    ? "Edit details / division"
                                                    : "Edit reference / notes",
                                            icon: <FileText size={14} />,
                                            onClick: () => {
                                                setSelected(i);
                                                setPreview(null);
                                                setTab("invoice_details");
                                            },
                                        });
                                    }
                                    if (
                                        d.divisions &&
                                        d.divisions.length > 0 &&
                                        (can("sales.invoice") || can("company.configure") || can("accounting.post"))
                                    ) {
                                        menu.push({
                                            label: "Reallocate division",
                                            icon: <Layers size={14} />,
                                            onClick: () => {
                                                setReallocatingDoc(i);
                                                setReallocDivisionId(i.division_id ? String(i.division_id) : "");
                                                setReallocReason("");
                                                setReallocCascade(true);
                                            },
                                        });
                                    }
                                    if (can("sales.return") && Number(i.outstanding) > 0) {
                                        menu.push({
                                            label: "Return unpaid items",
                                            icon: <RotateCcw size={14} />,
                                            dividerBefore: true,
                                            onClick: () => choose(i, "returns"),
                                        });
                                    }
                                }
                                if (can("sales.receive") && Number(i.outstanding) > 0) {
                                    menu.push({
                                        label: "Receive payment",
                                        icon: <CreditCard size={14} />,
                                        onClick: () => setSelected(i),
                                    });
                                }
                                return {
                                    primary:
                                        can("sales.receive") && Number(i.outstanding) > 0
                                            ? {
                                                  label: "Receive payment",
                                                  onClick: () => setSelected(i),
                                              }
                                            : undefined,
                                    quickShare: i.kind === "invoice" ? () => setShareDoc(i) : undefined,
                                    menu,
                                };
                            },
                        )}
                    </>
                )}
                <TradeDrawer
                    open={Boolean(tab === "invoice_details" && selected && can("sales.invoice"))}
                    title={selected ? "Edit Details for " + selected.number : "Edit Invoice Details"}
                    subtitle="Reference and notes update without affecting posted amounts, payments, or stock."
                    onClose={() => navigate("invoices")}
                >
                    {selected && (
                        <Form
                            key={selected.id}
                            title={"Edit details for " + selected.number}
                            fields={[
                                {
                                    key: "reference",
                                    label: "Reference",
                                    value: selected.reference ?? "",
                                },
                                {
                                    key: "notes",
                                    label: "Invoice notes",
                                    value: selected.notes ?? "",
                                    optional: true,
                                },
                                ...(d.divisions && d.divisions.length > 0
                                    ? [
                                          {
                                              key: "division_id",
                                              label: "Allocated division",
                                              value: selected.division_id ? String(selected.division_id) : "",
                                              optional: true,
                                              options: [
                                                  { value: "", label: "Unallocated / Corporate HQ" },
                                                  ...d.divisions.map((div) => ({
                                                      value: String(div.id),
                                                      label: `${div.code} · ${div.name}`,
                                                  })),
                                              ],
                                          },
                                      ]
                                    : []),
                            ]}
                            save={async (v, id) => {
                                await post(`invoice-details/${selected.id}`, {
                                    ...v,
                                    division_id:
                                        d.divisions && d.divisions.length > 0
                                            ? v.division_id
                                                ? Number(v.division_id)
                                                : null
                                            : undefined,
                                    cascade_payments: true,
                                    request_id: id,
                                });
                                setTab("invoices");
                            }}
                            button="Save invoice details"
                        >
                            <p>
                                The invoice number, amounts, VAT, stock and all
                                received payments remain 100% intact. Selecting a
                                division automatically updates the linked GL
                                journals (revenue, VAT, COGS, and exclusively
                                linked payments) for divisional and consolidated
                                reporting.
                            </p>
                            <button
                                type="button"
                                onClick={() => navigate("invoices")}
                            >
                                Cancel editing
                            </button>
                        </Form>
                    )}
                </TradeDrawer>
                <TradeDrawer
                    open={Boolean(tab === "invoices" && preview)}
                    title="Invoice Preview"
                    subtitle="Review totals, share via Email/WhatsApp, or launch Paynow checkout."
                    onClose={() => setPreview(null)}
                    wide
                >
                    {preview && (
                        <>
                            <DocumentPreview
                                logoUrl={d.company_logo_url}
                                data={preview}
                                currency={d.currency}
                                title="Invoice preview"
                            />
                            <div style={{ display: "flex", gap: "10px", marginTop: "12px", flexWrap: "wrap" }}>
                                {"id" in preview && (
                                    <>
                                        <button
                                            type="button"
                                            onClick={() => setShareDoc(preview as Doc)}
                                            style={{ background: "#2563eb", color: "#fff", fontWeight: 600 }}
                                        >
                                            Email / WhatsApp Document
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => handlePaynow((preview as any).id)}
                                            disabled={paynowLoading === (preview as any).id}
                                            style={{
                                                background: "#008751",
                                                color: "#fff",
                                                fontWeight: 600,
                                                display: "inline-flex",
                                                alignItems: "center",
                                                gap: "6px",
                                            }}
                                        >
                                            {paynowLoading === (preview as any).id ? "Opening..." : "⚡ Pay with Paynow"}
                                        </button>
                                    </>
                                )}
                                <button onClick={() => setPreview(null)}>
                                    Close preview
                                </button>
                            </div>
                        </>
                    )}
                </TradeDrawer>
                <TradeDrawer
                    open={Boolean(
                        ["bills", "invoices"].includes(tab) &&
                        selected &&
                        [
                            "bill",
                            "invoice",
                            "opening_payable",
                            "opening_receivable",
                        ].includes(selected.kind),
                    )}
                    title={
                        selected
                            ? (area === "sales"
                                  ? "Receive Payment — "
                                  : "Pay Supplier Bill — ") + selected.number
                            : "Record Payment"
                    }
                    subtitle={
                        selected
                            ? `${selected.party_name ?? ""} · Outstanding: ${d.currency} ${formatMoney(selected.outstanding)}`
                            : undefined
                    }
                    onClose={() => setSelected(null)}
                >
                    {selected &&
                        !selected.currency_snapshot && (
                            <>
                                {area === "sales" && (
                                    <div
                                        style={{
                                            margin: "0 0 16px 0",
                                            padding: "16px 20px",
                                            background: "#f0fdf4",
                                            border: "1px solid #86efac",
                                            borderRadius: "8px",
                                            display: "flex",
                                            alignItems: "center",
                                            justifyContent: "space-between",
                                            flexWrap: "wrap",
                                            gap: "12px",
                                        }}
                                    >
                                        <div>
                                            <div
                                                style={{
                                                    fontSize: "14px",
                                                    fontWeight: 700,
                                                    color: "#166534",
                                                }}
                                            >
                                                ⚡ Instant Online Payment with Paynow
                                            </div>
                                            <div
                                                style={{
                                                    fontSize: "12px",
                                                    color: "#15803d",
                                                    marginTop: "2px",
                                                }}
                                            >
                                                Collect payment via EcoCash, OneMoney, InnBucks, Zimswitch, or Visa/Mastercard.
                                            </div>
                                            <div
                                                style={{
                                                    fontSize: "12px",
                                                    color: "#334155",
                                                    marginTop: "4px",
                                                }}
                                            >
                                                Outstanding: <strong>{d.currency} {selected.outstanding ?? "0"}</strong>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => handlePaynow(selected.id)}
                                            disabled={paynowLoading === selected.id}
                                            style={{
                                                background: "#008751",
                                                color: "#ffffff",
                                                border: "none",
                                                borderRadius: "6px",
                                                padding: "10px 20px",
                                                fontSize: "13px",
                                                fontWeight: 700,
                                                cursor: "pointer",
                                                display: "inline-flex",
                                                alignItems: "center",
                                                gap: "6px",
                                                boxShadow: "0 2px 6px rgba(0,135,81,0.25)",
                                            }}
                                        >
                                            {paynowLoading === selected.id ? "Opening Paynow..." : "⚡ Launch Paynow Checkout →"}
                                        </button>
                                    </div>
                                )}
                                <Form
                                    key={"settle" + selected.id}
                                    title={
                                        (area === "sales"
                                            ? "Manual cash/bank receipt for "
                                            : "Pay supplier invoice ") + selected.number
                                    }
                                    fields={[
                                        ...basic,
                                        {
                                            key: "account_id",
                                            label: "Settlement cash / bank account",
                                            options: d.cash_accounts.map((a) => ({
                                                value: String(a.id),
                                                label: a.code + " " + a.name,
                                            })),
                                        },
                                        {
                                            key: "amount",
                                            label: "Payment amount",
                                            value: (
                                                selected.outstanding ?? "0"
                                            ).replace(/(\.\d{2})00$/, "$1"),
                                        },
                                    ]}
                                    save={(v, id) =>
                                        post("settlements/" + selected.id, {
                                            ...v,
                                            request_id: id,
                                        })
                                    }
                                    button="Post payment"
                                >
                                    <p>
                                        The issued receipt will automatically show{" "}
                                        <strong>{selected.number}</strong> alongside the payment reference you enter above.
                                    </p>
                                </Form>
                            </>
                        )}
                    {selected &&
                        can("currencies.post") &&
                        (d.foreign_accounts ?? []).some(
                            (a) =>
                                a.branch_id ===
                                d.warehouses.find(
                                    (w) => w.id === selected.warehouse_id,
                                )?.branch_id,
                        ) && (
                            <Form
                                key={"foreign-settle" + selected.id}
                                title={
                                    "Foreign currency settlement " + selected.number
                                }
                                fields={[
                                    ...basic,
                                    {
                                        key: "foreign_account_id",
                                        label: "Foreign settlement account",
                                        options: (d.foreign_accounts ?? [])
                                            .filter(
                                                (a) =>
                                                    a.branch_id ===
                                                        d.warehouses.find(
                                                            (w) =>
                                                                w.id ===
                                                                selected.warehouse_id,
                                                        )?.branch_id &&
                                                    (!selected.currency_snapshot ||
                                                        a.currency ===
                                                            selected
                                                                .currency_snapshot
                                                                .currency),
                                            )
                                            .map((a) => ({
                                                value: String(a.id),
                                                label: a.name + " · " + a.currency,
                                            })),
                                    },
                                    {
                                        key: "original_amount",
                                        label: "Amount in account currency",
                                    },
                                ]}
                                save={(v, id) =>
                                    post("settlements/" + selected.id, {
                                        ...v,
                                        request_id: id,
                                    })
                                }
                                button="Post foreign payment"
                            >
                                <p>
                                    {selected.currency_snapshot
                                        ? "Use the invoice currency; its historical carrying value is allocated and settlement-date exchange differences are recorded."
                                        : "The approved rate for the payment date converts this amount to " +
                                          d.currency +
                                          ". The result must be exact base cents and stay within the open balance."}
                                </p>
                            </Form>
                        )}
                </TradeDrawer>
                <TradeDrawer
                    open={Boolean(tab === "returns" && selected)}
                    title={selected ? "Credit Return Against " + selected.number : "Create Credit Return"}
                    subtitle="Reduces unpaid invoice balance and returns physical items to stock at original cost."
                    onClose={() => setSelected(null)}
                    wide
                >
                    {selected && (
                        <Form
                            key={selected.id}
                            title={"Credit return against " + selected.number}
                            fields={[
                                ...basic,
                                { key: "notes", label: "Return reason" },
                            ]}
                            save={(v, id) =>
                                post("returns/" + selected.id, {
                                    ...v,
                                    request_id: id,
                                    items: quantities(),
                                })
                            }
                            button="Post credit return"
                        >
                            <p>
                                Returns reduce unpaid credit. Physical items return
                                to stock at their original cost; service credits do
                                not affect stock. This workflow does not issue cash
                                refunds for paid invoices.
                            </p>
                            {lines("quantity")}
                        </Form>
                    )}
                </TradeDrawer>
                {tab === "debtors_aging" && (
                    <div className="trade-card">
                        <div className="report-subheading" style={{ flexWrap: "wrap", gap: 10 }}>
                            <div>
                                <h3>Debtors · Customer Ageing</h3>
                                <p className="report-caption">
                                    Outstanding customer receivables by age bucket · {d.currency} · {d.book} book
                                </p>
                            </div>
                            <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
                                {d.sales && can("sales.configure") && (
                                    <button
                                        type="button"
                                        className="primary"
                                        onClick={() => setShowOpeningCustomer(true)}
                                    >
                                        + Allocate Opening Customer Balance
                                    </button>
                                )}
                                {can("reports.view") && (
                                    <a
                                        className="secondary"
                                        href="/reports?report=debtors"
                                    >
                                        Open report centre
                                    </a>
                                )}
                            </div>
                        </div>
                        {d.report.parties ? (
                            <AgingReport
                                data={d.report as AgingSnapshot}
                                role="receivable"
                                currency={d.currency}
                            />
                        ) : (
                            <p className="trade-empty">No customer ageing data yet.</p>
                        )}
                        <TradeDrawer
                            open={d.sales && can("sales.configure") && showOpeningCustomer}
                            title="Allocate Opening Customer Balance"
                            subtitle="Assign verified control-account receivable balances to a customer without double-posting the GL."
                            onClose={() => setShowOpeningCustomer(false)}
                        >
                            <Form
                                title="Opening customer receivable"
                                fields={[
                                    {
                                        key: "party_id",
                                        label: "Opening customer",
                                        options: customers,
                                        value: party || undefined,
                                    },
                                    {
                                        key: "warehouse_id",
                                        label: "Opening branch warehouse",
                                        options: warehouses,
                                    },
                                    ...basic,
                                    {
                                        key: "due_on",
                                        label: "Opening due date",
                                        type: "date",
                                        value: d.today,
                                    },
                                    {
                                        key: "amount",
                                        label: "Opening receivable amount",
                                    },
                                ]}
                                save={(v, id) =>
                                    post("openings", {
                                        ...v,
                                        request_id: id,
                                        kind: "opening_receivable",
                                    })
                                }
                                button="Allocate opening customer balance"
                            />
                        </TradeDrawer>
                    </div>
                )}
                {tab === "creditors_aging" && (
                    <div className="trade-card">
                        <div className="report-subheading" style={{ flexWrap: "wrap", gap: 10 }}>
                            <div>
                                <h3>Creditors · Supplier Ageing</h3>
                                <p className="report-caption">
                                    Outstanding supplier payables by age bucket · {d.currency} · {d.book} book
                                </p>
                            </div>
                            <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
                                {d.purchasing && can("purchasing.bill") && (
                                    <button
                                        type="button"
                                        className="primary"
                                        onClick={() => setShowOpeningSupplier(true)}
                                    >
                                        + Allocate Opening Supplier Balance
                                    </button>
                                )}
                                {can("reports.view") && (
                                    <a
                                        className="secondary"
                                        href="/reports?report=creditors"
                                    >
                                        Open report centre
                                    </a>
                                )}
                            </div>
                        </div>
                        {d.report.parties ? (
                            <AgingReport
                                data={d.report as AgingSnapshot}
                                role="payable"
                                currency={d.currency}
                            />
                        ) : (
                            <p className="trade-empty">No supplier ageing data yet.</p>
                        )}
                        <TradeDrawer
                            open={d.purchasing && can("purchasing.bill") && showOpeningSupplier}
                            title="Allocate Opening Supplier Balance"
                            subtitle="Assign verified control-account payable balances to a supplier without double-posting the GL."
                            onClose={() => setShowOpeningSupplier(false)}
                        >
                            <Form
                                title="Opening supplier payable"
                                fields={[
                                    {
                                        key: "party_id",
                                        label: "Opening supplier",
                                        options: suppliers,
                                        value: party || undefined,
                                    },
                                    {
                                        key: "warehouse_id",
                                        label: "Opening branch warehouse",
                                        options: warehouses,
                                    },
                                    ...basic,
                                    {
                                        key: "due_on",
                                        label: "Opening due date",
                                        type: "date",
                                        value: d.today,
                                    },
                                    {
                                        key: "amount",
                                        label: "Opening payable amount",
                                    },
                                ]}
                                save={(v, id) =>
                                    post("openings", {
                                        ...v,
                                        request_id: id,
                                        kind: "opening_payable",
                                    })
                                }
                                button="Allocate opening supplier balance"
                            />
                        </TradeDrawer>
                    </div>
                )}
            </div>
            <TradeDrawer
                open={Boolean(history)}
                title={history ? "Document History · " + history.number : "Document History"}
                subtitle="One document number. Earlier versions are read-only audit snapshots."
                onClose={() => setHistory(null)}
                wide
            >
                {history && (
                    <section
                        className="trade-table"
                        aria-label="Document history"
                    >
                        <table>
                            <thead>
                                <tr>
                                    <th>Version</th>
                                    <th>Date</th>
                                    <th>Reference / notes</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                    <th>Document</th>
                                </tr>
                            </thead>
                            <tbody>
                                {history.versions.map((version, index) => (
                                    <tr key={version.id}>
                                        <td>
                                            {version.version ??
                                                history.versions.length - index}
                                        </td>
                                        <td>{version.date}</td>
                                        <td>
                                            {version.reference}
                                            <small>{version.notes}</small>
                                        </td>
                                        <td>
                                            {d.currency} {version.total}
                                        </td>
                                        <td>
                                            {version.superseded
                                                ? "Previous version"
                                                : "Current"}
                                        </td>
                                        <td>
                                            <a
                                                href={`/trade/print/document/${version.id}`}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                Print version
                                            </a>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {history.details.length > 0 && (
                            <>
                                <h4 style={{ marginTop: 16 }}>Reference and note changes</h4>
                                {history.details.map((detail, index) => (
                                    <p key={index}>
                                        {detail.created_at} · {detail.reference} ·{" "}
                                        {detail.notes}
                                    </p>
                                ))}
                            </>
                        )}
                    </section>
                )}
            </TradeDrawer>

            {openMenu && (
                <>
                    <div
                        className="xero-menu-backdrop"
                        onClick={() => setOpenMenu(null)}
                    />
                    <div
                        className="xero-menu"
                        role="menu"
                        style={{ top: openMenu.top, right: openMenu.right }}
                    >
                        {openMenu.items.map((item, idx) => (
                            <React.Fragment key={idx}>
                                {item.dividerBefore && (
                                    <div className="xero-menu-divider" />
                                )}
                                {item.href ? (
                                    <a
                                        role="menuitem"
                                        className={`xero-menu-item${
                                            item.variant === "paynow"
                                                ? " xero-menu-item--paynow"
                                                : item.variant === "danger"
                                                  ? " xero-menu-item--danger"
                                                  : ""
                                        }`}
                                        href={item.href}
                                        target={item.target}
                                        rel={item.target ? "noreferrer" : undefined}
                                        download={item.download}
                                        onClick={() => setOpenMenu(null)}
                                    >
                                        {item.icon}
                                        <span>{item.label}</span>
                                    </a>
                                ) : (
                                    <button
                                        type="button"
                                        role="menuitem"
                                        disabled={item.disabled}
                                        className={`xero-menu-item${
                                            item.variant === "paynow"
                                                ? " xero-menu-item--paynow"
                                                : item.variant === "danger"
                                                  ? " xero-menu-item--danger"
                                                  : ""
                                        }`}
                                        onClick={() => {
                                            setOpenMenu(null);
                                            item.onClick?.();
                                        }}
                                    >
                                        {item.icon}
                                        <span>{item.label}</span>
                                    </button>
                                )}
                            </React.Fragment>
                        ))}
                    </div>
                </>
            )}

            <TradeDrawer
                open={Boolean(reallocatingDoc)}
                title={reallocatingDoc ? `Reallocate Division · ${reallocatingDoc.number}` : "Reallocate Division"}
                subtitle="Assign this document (even if already paid) to the right division for divisional & consolidated reports."
                onClose={() => setReallocatingDoc(null)}
            >
                {reallocatingDoc && (
                    <form
                        className="trade-card"
                        onSubmit={async (e) => {
                            e.preventDefault();
                            if (reallocBusy) return;
                            setReallocBusy(true);
                            try {
                                const res = await axios.post(`/trade/invoice-division/${reallocatingDoc.id}`, {
                                    division_id: reallocDivisionId ? Number(reallocDivisionId) : null,
                                    reason: reallocReason || null,
                                    cascade_payments: reallocCascade,
                                });
                                await reload();
                                setNotice(res.data?.message || "Division updated cleanly.");
                                setReallocatingDoc(null);
                            } catch (err) {
                                setNotice(error(err));
                            } finally {
                                setReallocBusy(false);
                            }
                        }}
                    >
                        <p style={{ marginTop: 0 }}>
                            <strong>{reallocatingDoc.number}</strong> · {reallocatingDoc.party_name}{" "}
                            {reallocatingDoc.total != null && (
                                <>· <strong>{d.currency} {formatMoney(reallocatingDoc.total)}</strong></>
                            )}
                            {reallocatingDoc.outstanding != null && Number(reallocatingDoc.outstanding) <= 0 && (
                                <span
                                    style={{
                                        marginLeft: 8,
                                        padding: "2px 8px",
                                        borderRadius: 999,
                                        fontSize: 11,
                                        fontWeight: 600,
                                        background: "#dcfce7",
                                        color: "#166534",
                                    }}
                                >
                                    Paid
                                </span>
                            )}
                        </p>
                        <p className="muted" style={{ fontSize: 12.5, lineHeight: 1.5 }}>
                            All payments received, invoice amounts, VAT, stock movements, and customer balances
                            remain <strong>100% untouched</strong>. Linked posted GL journals (Revenue, VAT, AR/AP,
                            COGS &amp; Inventory) are synced immediately for accurate <strong>By-Division</strong> and{" "}
                            <strong>Consolidated</strong> reports.
                        </p>
                        <div className="trade-fields" style={{ marginTop: 12 }}>
                            <label>
                                Target Division
                                <select
                                    value={reallocDivisionId}
                                    onChange={(e) => setReallocDivisionId(e.target.value)}
                                >
                                    <option value="">Unallocated / Corporate HQ</option>
                                    {(d.divisions ?? []).map((div) => (
                                        <option key={div.id} value={String(div.id)}>
                                            {div.code} · {div.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                Reason / Audit note (optional)
                                <input
                                    type="text"
                                    maxLength={255}
                                    placeholder="e.g. Belongs to Construction Division"
                                    value={reallocReason}
                                    onChange={(e) => setReallocReason(e.target.value)}
                                />
                            </label>
                            <label style={{ display: "flex", alignItems: "center", gap: 8, gridColumn: "1 / -1", cursor: "pointer" }}>
                                <input
                                    type="checkbox"
                                    checked={reallocCascade}
                                    onChange={(e) => setReallocCascade(e.target.checked)}
                                    style={{ width: "auto" }}
                                />
                                <span>
                                    Also move exclusively-linked payments, receipts &amp; credit returns for this invoice
                                    <small style={{ display: "block", color: "#64748b" }}>
                                        Shared lump-sum payments covering multiple invoices are automatically left untouched to protect other divisions.
                                    </small>
                                </span>
                            </label>
                        </div>
                        <div style={{ display: "flex", gap: 8, marginTop: 16 }}>
                            <button type="submit" className="primary" disabled={reallocBusy}>
                                {reallocBusy ? "Saving…" : "Save division allocation"}
                            </button>
                            <button type="button" onClick={() => setReallocatingDoc(null)} disabled={reallocBusy}>
                                Cancel
                            </button>
                        </div>
                    </form>
                )}
            </TradeDrawer>

            {shareDoc && (
                <TradeShareModal
                    isOpen={true}
                    onClose={() => setShareDoc(null)}
                    documentId={shareDoc.id}
                    documentNumber={shareDoc.number}
                    documentKind={shareDoc.kind}
                    customerName={shareDoc.party_name}
                    totalAmount={shareDoc.total || "0.00"}
                    currency={d.currency}
                    initialEmail={shareDoc.customer_email}
                    initialPhone={shareDoc.customer_phone}
                />
            )}
            {partyGlModal && (
                <PartyGlModal
                    role={partyGlModal.role}
                    partyId={partyGlModal.partyId}
                    onClose={() => setPartyGlModal(null)}
                    onCreateDirectInvoice={
                        can("sales.invoice") && d.allow_direct_invoice_without_quote !== false
                            ? (cid) => {
                                  setParty(String(cid));
                                  navigate("invoices");
                                  setShowDirectInvoice(true);
                              }
                            : undefined
                    }
                    onCreateDirectGrv={
                        can("purchasing.receive") && d.allow_direct_grv_without_po !== false
                            ? (sid) => {
                                  setParty(String(sid));
                                  navigate("receipts");
                                  setShowDirectGrv(true);
                              }
                            : undefined
                    }
                    onAllocateCredit={
                        can("sales.receive")
                            ? (cid) => {
                                  setParty(String(cid));
                                  navigate("customer_receipts");
                              }
                            : undefined
                    }
                    onCreateCreditNote={
                        can("sales.return")
                            ? (cid) => {
                                  setParty(String(cid));
                                  navigate("returns");
                              }
                            : undefined
                    }
                />
            )}
        </div>
    );
}
