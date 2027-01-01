import React, { useState } from "react";
import axios from "axios";

export type CashbookTransaction = {
    id: number;
    number: string;
    date: string;
    branch_id: number;
    branch_name: string;
    division_id?: number | null;
    division_code?: string | null;
    division_label?: string;
    kind: "receipt" | "payment" | "transfer";
    cash_account_id?: number | null;
    cash_account_code?: string | null;
    cash_account_name?: string | null;
    offset_account_id?: number | null;
    offset_account_code?: string | null;
    offset_account_name?: string | null;
    supplier_id?: number | null;
    supplier_name?: string | null;
    is_cod_bill?: boolean;
    bill_document_id?: number | null;
    bill_number?: string | null;
    payment_document_id?: number | null;
    payment_number?: string | null;
    tax_mode?: "inclusive" | "exclusive";
    amount: string;
    tax: string;
    reference: string;
    description: string;
    cashflow: string;
    is_reversed: boolean;
    reversal_number?: string | null;
    reversal_id?: number | null;
};

type Account = {
    id: number;
    code: string;
    name: string;
    type: string;
    report_group: string;
    is_cash: boolean;
    active: boolean;
};

type CashbookViewProps = {
    transactions: CashbookTransaction[];
    accounts: Account[];
    branches: { id: number; name: string }[];
    divisions?: { id: number; code: string; name: string }[];
    suppliers?: { id: number; code: string; name: string; terms_days?: number }[];
    defaultVatRate?: number;
    vatRegistered?: boolean;
    cashAccountBalances?: Record<string, number>;
    today: string;
    book: string;
    currency: string;
    canPost: boolean;
    canReverse: boolean;
    onPost: (action: string, payload: unknown) => Promise<void>;
};

function parseAxiosError(e: unknown): string {
    if (axios.isAxiosError(e)) {
        const d = e.response?.data;
        return d?.errors
            ? Object.values(d.errors).flat().join(" ")
            : (d?.message ?? e.message);
    }
    return e instanceof Error ? e.message : "Unable to save.";
}

export function CashbookView({
    transactions = [],
    accounts,
    branches,
    divisions = [],
    suppliers = [],
    defaultVatRate = 15,
    vatRegistered = false,
    cashAccountBalances = {},
    today,
    book,
    currency,
    canPost,
    canReverse,
    onPost,
}: CashbookViewProps) {
    const cashAccounts = accounts.filter((a) => a.active && a.is_cash);
    const nonCashAccounts = accounts.filter((a) => a.active && !a.is_cash);

    // Group accounts for clear selection
    const cogsAndExpenses = nonCashAccounts.filter(
        (a) =>
            a.type.toLowerCase().includes("expense") ||
            a.type.toLowerCase().includes("cost") ||
            a.report_group.toLowerCase().includes("cost") ||
            a.report_group.toLowerCase().includes("expense")
    );
    const revenueAccounts = nonCashAccounts.filter(
        (a) =>
            a.type.toLowerCase().includes("revenue") ||
            a.type.toLowerCase().includes("income") ||
            a.report_group.toLowerCase().includes("revenue") ||
            a.report_group.toLowerCase().includes("income")
    );
    const otherAccounts = nonCashAccounts.filter(
        (a) =>
            !cogsAndExpenses.some((e) => e.id === a.id) &&
            !revenueAccounts.some((r) => r.id === a.id)
    );

    // Filter & search state
    const [filterKind, setFilterKind] = useState<"all" | "payment" | "receipt" | "transfer">("all");
    const [filterBankId, setFilterBankId] = useState<string>("all");
    const [filterDivision, setFilterDivision] = useState<string>("all");
    const [viewMode, setViewMode] = useState<"register" | "taccount">("register");
    const [search, setSearch] = useState("");
    const [showReversed, setShowReversed] = useState(false);

    // Supplier COD & Tax Management state
    const [supplierList, setSupplierList] = useState(suppliers);
    const [supplierId, setSupplierId] = useState<string>("");
    const [showQuickSupplier, setShowQuickSupplier] = useState(false);
    const [qsName, setQsName] = useState("");
    const [qsPhone, setQsPhone] = useState("");
    const [qsEmail, setQsEmail] = useState("");
    const [taxMode, setTaxMode] = useState<"inclusive" | "exclusive">("inclusive");
    const [allowOverdraft, setAllowOverdraft] = useState(false);

    // Form states
    const [editingTx, setEditingTx] = useState<CashbookTransaction | null>(null);
    const [reversingTx, setReversingTx] = useState<CashbookTransaction | null>(null);
    const [reverseDate, setReverseDate] = useState(today);
    const [reverseReason, setReverseReason] = useState("");

    const [formOpen, setFormOpen] = useState(true);
    const [formKind, setFormKind] = useState<"payment" | "receipt" | "transfer">("payment");
    const [branchId, setBranchId] = useState(String(branches[0]?.id ?? ""));
    const [divisionId, setDivisionId] = useState<string>("");
    const [date, setDate] = useState(today);
    const [reference, setReference] = useState("");
    const [description, setDescription] = useState("");
    const [cashflow, setCashflow] = useState("operating");
    const [cashAccountId, setCashAccountId] = useState(String(cashAccounts[0]?.id ?? ""));
    const [offsetAccountId, setOffsetAccountId] = useState(
        String(cogsAndExpenses[0]?.id ?? nonCashAccounts[0]?.id ?? "")
    );
    const [amount, setAmount] = useState("");
    const [taxRate, setTaxRate] = useState("");

    const [busy, setBusy] = useState(false);
    const [error, setError] = useState("");
    const [success, setSuccess] = useState("");

    // Calculate metrics
    const activeTxs = transactions.filter((t) => !t.is_reversed);
    const totalReceipts = activeTxs
        .filter((t) => t.kind === "receipt")
        .reduce((sum, t) => sum + parseFloat(t.amount || "0"), 0);
    const totalPayments = activeTxs
        .filter((t) => t.kind === "payment")
        .reduce((sum, t) => sum + parseFloat(t.amount || "0"), 0);
    const netCashflow = totalReceipts - totalPayments;

    // Filter transactions
    const filteredTxs = transactions.filter((t) => {
        if (!showReversed && t.is_reversed) return false;
        if (filterBankId !== "all" && String(t.cash_account_id ?? "") !== filterBankId && !(t.kind === "transfer" && String(t.offset_account_id ?? "") === filterBankId)) return false;
        if (filterKind !== "all" && t.kind !== filterKind) return false;
        if (filterDivision === "unallocated" && t.division_id != null) return false;
        if (filterDivision !== "all" && filterDivision !== "unallocated" && String(t.division_id ?? "") !== filterDivision) return false;
        if (search.trim()) {
            const q = search.toLowerCase();
            const matchDesc = t.description?.toLowerCase().includes(q);
            const matchRef = t.reference?.toLowerCase().includes(q);
            const matchNum = t.number?.toLowerCase().includes(q);
            const matchCash = t.cash_account_name?.toLowerCase().includes(q) || t.cash_account_code?.toLowerCase().includes(q);
            const matchOffset = t.offset_account_name?.toLowerCase().includes(q) || t.offset_account_code?.toLowerCase().includes(q);
            return matchDesc || matchRef || matchNum || matchCash || matchOffset;
        }
        return true;
    });

    // Start editing/correcting a transaction
    const startEdit = (tx: CashbookTransaction) => {
        setEditingTx(tx);
        setFormKind(tx.kind);
        setBranchId(String(tx.branch_id));
        setDivisionId(tx.division_id ? String(tx.division_id) : "");
        setDate(tx.date);
        setReference(tx.reference ?? "");
        setDescription(tx.description ?? "");
        setCashflow(tx.cashflow ?? "operating");
        setCashAccountId(String(tx.cash_account_id ?? cashAccounts[0]?.id ?? ""));
        setOffsetAccountId(String(tx.offset_account_id ?? nonCashAccounts[0]?.id ?? ""));
        setSupplierId(tx.supplier_id ? String(tx.supplier_id) : "");
        setTaxMode(tx.tax_mode === "exclusive" ? "exclusive" : "inclusive");
        setAmount(tx.amount);
        setTaxRate(parseFloat(tx.tax) > 0 ? String(defaultVatRate) : "");
        setFormOpen(true);
        setError("");
        setSuccess("");
        window.scrollTo({ top: 200, behavior: "smooth" });
    };

    const cancelEdit = () => {
        setEditingTx(null);
        setFormKind("payment");
        setDivisionId("");
        setSupplierId("");
        setTaxMode("inclusive");
        setAllowOverdraft(false);
        setReference("");
        setDescription("");
        setAmount("");
        setTaxRate("");
        setError("");
        setSuccess("");
    };

    const handleFormSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setError("");
        setSuccess("");
        setBusy(true);

        try {
            const payload = {
                book,
                branch_id: Number(branchId),
                ...(divisions.length > 0
                    ? { division_id: divisionId ? Number(divisionId) : null }
                    : {}),
                date,
                kind: formKind,
                cash_account_id: Number(cashAccountId),
                offset_account_id: Number(offsetAccountId),
                amount,
                reference: reference.trim() || `${formKind.toUpperCase()}-${date}`,
                description: description.trim() || `Cashbook ${formKind}`,
                cashflow: formKind === "transfer" ? "none" : cashflow,
                tax_rate: taxRate ? taxRate : undefined,
                tax_mode: formKind === "transfer" ? "inclusive" : taxMode,
                ...(formKind === "payment" && supplierId ? { supplier_id: Number(supplierId) } : {}),
                ...(allowOverdraft ? { allow_overdraft: true } : {}),
                request_id: crypto.randomUUID(),
            };

            if (editingTx) {
                await onPost(`cashbook-correct/${editingTx.id}`, payload);
                setSuccess(`Transaction #${editingTx.number} was successfully reversed and the corrected entry posted.`);
                cancelEdit();
            } else {
                await onPost("cashbook", payload);
                setSuccess(
                    formKind === "payment" && supplierId
                        ? "COD Supplier Bill & auto-payment posted! Synced with Creditors Statement & Tax Management."
                        : "Cashbook entry successfully posted."
                );
                setReference("");
                setDescription("");
                setAmount("");
                setTaxRate("");
                setSupplierId("");
            }
        } catch (err) {
            setError(parseAxiosError(err));
        } finally {
            setBusy(false);
        }
    };

    const handleReverseSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!reversingTx) return;
        setError("");
        setBusy(true);

        try {
            await onPost(`cashbook-reverse/${reversingTx.id}`, {
                date: reverseDate,
                reason: reverseReason.trim() || "Reversed via Cashbook management",
            });
            setSuccess(`Transaction #${reversingTx.number} was successfully reversed.`);
            setReversingTx(null);
            setReverseReason("");
        } catch (err) {
            setError(parseAxiosError(err));
        } finally {
            setBusy(false);
        }
    };

    // Live tax & DR/CR journal preview
    const parsedAmount = parseFloat(amount || "0");
    const parsedTaxRate = parseFloat(taxRate || "0");
    let taxPreview: { net: string; tax: string; total: string } | null = null;
    if (parsedAmount > 0 && formKind !== "transfer") {
        if (parsedTaxRate > 0) {
            const netNum =
                taxMode === "exclusive"
                    ? parsedAmount
                    : parsedAmount / (1 + parsedTaxRate / 100);
            const taxNum =
                taxMode === "exclusive"
                    ? parsedAmount * (parsedTaxRate / 100)
                    : parsedAmount - netNum;
            const totalNum = taxMode === "exclusive" ? netNum + taxNum : parsedAmount;
            taxPreview = {
                net: netNum.toFixed(2),
                tax: taxNum.toFixed(2),
                total: totalNum.toFixed(2),
            };
        } else {
            taxPreview = {
                net: parsedAmount.toFixed(2),
                tax: "0.00",
                total: parsedAmount.toFixed(2),
            };
        }
    }

    const selectedCashAcc = cashAccounts.find((a) => String(a.id) === cashAccountId);
    const selectedOffsetAcc = nonCashAccounts.find((a) => String(a.id) === offsetAccountId);
    const selectedSupplier = supplierList.find((s) => String(s.id) === supplierId);

    // Chronological running balance for the traditional DR/CR Register
    const chronSorted = [...filteredTxs].sort(
        (a, b) => a.date.localeCompare(b.date) || a.id - b.id
    );
    const runningBalMap = new Map<number, number>();
    let runningBal = 0;
    let totalFilteredDr = 0;
    let totalFilteredCr = 0;
    for (const row of chronSorted) {
        if (!row.is_reversed) {
            const amt = parseFloat(row.amount || "0");
            if (row.kind === "receipt") {
                runningBal += amt;
                totalFilteredDr += amt;
            } else if (row.kind === "payment") {
                runningBal -= amt;
                totalFilteredCr += amt;
            }
        }
        runningBalMap.set(row.id, runningBal);
    }

    const handleQuickAddSupplier = async () => {
        if (!qsName.trim()) return;
        setBusy(true);
        setError("");
        try {
            const res = await axios.post("/accounting/quick-supplier", {
                name: qsName.trim(),
                phone: qsPhone.trim() || undefined,
                email: qsEmail.trim() || undefined,
                terms_days: 0,
            });
            const created = res.data?.data;
            if (created?.id) {
                setSupplierList((prev) =>
                    [...prev, { id: created.id, code: created.code, name: created.name, terms_days: created.terms_days }]
                        .sort((a, b) => a.name.localeCompare(b.name))
                );
                setSupplierId(String(created.id));
                setShowQuickSupplier(false);
                setQsName("");
                setQsPhone("");
                setQsEmail("");
                setSuccess(`Supplier "${created.name}" created and selected for COD bill.`);
            }
        } catch (err) {
            setError(parseAxiosError(err));
        } finally {
            setBusy(false);
        }
    };

    // Per-account live GL balances (rolled over across ALL years — never truncated by limit(200)!)
    const hasGlBalances = Object.keys(cashAccountBalances).length > 0;
    const bankBalMap = new Map<number, number>();
    for (const acc of cashAccounts) {
        bankBalMap.set(acc.id, hasGlBalances ? Number(cashAccountBalances[String(acc.id)] ?? 0) : 0);
    }
    if (!hasGlBalances) {
        for (const t of activeTxs) {
            const amt = parseFloat(t.amount || "0");
            if (t.cash_account_id && bankBalMap.has(t.cash_account_id)) {
                const delta = t.kind === "receipt" ? amt : -amt;
                bankBalMap.set(t.cash_account_id, (bankBalMap.get(t.cash_account_id) ?? 0) + delta);
            }
            if (t.kind === "transfer" && t.offset_account_id && bankBalMap.has(t.offset_account_id)) {
                bankBalMap.set(t.offset_account_id, (bankBalMap.get(t.offset_account_id) ?? 0) + amt);
            }
        }
    }
    const allCashTotal = hasGlBalances
        ? Array.from(bankBalMap.values()).reduce((s, v) => s + v, 0)
        : netCashflow;

    return (
        <div className="cashbook-manager">
            <style>{`
                .cashbook-manager { margin: 12px 0; }
                .cb-bank-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; align-items: center; }
                .cb-bank-tab { padding: 8px 14px; border-radius: 10px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; display: flex; align-items: center; gap: 10px; transition: all 0.15s; font-size: 13px; color: #334155; }
                .cb-bank-tab:hover { border-color: #0d5c46; background: #f8fafc; }
                .cb-bank-tab.active { border-color: #0d5c46; background: #0d5c46; color: #fff; box-shadow: 0 2px 6px rgba(13,92,70,0.18); }
                .cb-bank-tab .bal { font-weight: 700; font-size: 12px; padding: 2px 8px; border-radius: 99px; background: #f1f5f9; color: #0f172a; }
                .cb-bank-tab.active .bal { background: rgba(255,255,255,0.2); color: #fff; }

                .cb-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; margin-bottom: 12px; }
                .cb-kpi-card { background: var(--surface, #fff); border: 1px solid #dce4df; border-radius: 10px; padding: 11px 14px; }
                .cb-kpi-card.receipts { border-left: 4px solid #10b981; }
                .cb-kpi-card.payments { border-left: 4px solid #ef4444; }
                .cb-kpi-card.net { border-left: 4px solid #3b82f6; }
                .cb-kpi-card.count { border-left: 4px solid #8b5cf6; }
                .cb-kpi-label { font-size: 10px; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: 0.4px; }
                .cb-kpi-val { font-size: 18px; font-weight: 700; margin-top: 3px; }
                .cb-kpi-val.pos { color: #059669; }
                .cb-kpi-val.neg { color: #dc2626; }
                .cb-kpi-val.neut { color: #2563eb; }

                .cb-voucher { background: #fff; border: 1px solid #cbd5e1; border-top: 4px solid #0d5c46; border-radius: 10px; margin-bottom: 14px; box-shadow: 0 2px 8px rgba(15,23,42,0.05); overflow: hidden; }
                .cb-voucher.editing { border-color: #d97706; border-top-color: #d97706; background: #fffdf7; }
                .cb-voucher-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; padding: 10px 14px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
                .cb-mode-seg { display: inline-flex; border: 1px solid #cbd5e1; border-radius: 7px; overflow: hidden; background: #fff; }
                .cb-mode-seg button { border: 0; padding: 6px 12px; font-size: 12px; font-weight: 700; cursor: pointer; background: #fff; color: #475569; transition: all 0.12s; }
                .cb-mode-seg button.act-payment { background: #dc2626; color: #fff; }
                .cb-mode-seg button.act-receipt { background: #059669; color: #fff; }
                .cb-mode-seg button.act-transfer { background: #2563eb; color: #fff; }
                .cb-head-ctrl { padding: 5px 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; background: #fff; color: #0f172a; }

                .cb-grid-table { width: 100%; border-collapse: collapse; table-layout: fixed; min-width: 980px; }
                .cb-grid-table th { background: #f1f5f9; color: #334155; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; padding: 7px 8px; border-bottom: 1px solid #cbd5e1; border-right: 1px solid #e2e8f0; text-align: left; }
                .cb-grid-table th.th-dr { background: #ecfdf5; color: #065f46; text-align: right; }
                .cb-grid-table th.th-cr { background: #fef2f2; color: #991b1b; text-align: right; }
                .cb-grid-table td { padding: 6px; border-right: 1px solid #e2e8f0; vertical-align: middle; background: #fff; }
                .cb-grid-table td input, .cb-grid-table td select { width: 100%; padding: 7px 8px; border: 1px solid #cbd5e1; border-radius: 5px; font-size: 12px; background: #fff; }
                .cb-grid-table td input.in-dr { text-align: right; font-weight: 700; color: #059669; background: #f7fefb; }
                .cb-grid-table td input.in-cr { text-align: right; font-weight: 700; color: #dc2626; background: #fffafa; }
                .cb-grid-table td input:focus, .cb-grid-table td select:focus { outline: none; border-color: #0d5c46; box-shadow: 0 0 0 2px rgba(13,92,70,0.12); }

                .cb-voucher-foot { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; padding: 8px 14px; background: #f8fafc; border-top: 1px solid #e2e8f0; font-size: 12px; }

                .cb-toolbar { display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; align-items: center; margin: 12px 0 10px; }
                .cb-pills { display: flex; gap: 6px; flex-wrap: wrap; }
                .cb-pill { padding: 5px 11px; border-radius: 99px; font-size: 12px; font-weight: 600; cursor: pointer; border: 1px solid #cbd5e1; background: #fff; color: #475569; }
                .cb-pill.selected { background: #1e293b; color: #fff; border-color: #1e293b; }
                .cb-pill.payment.selected { background: #dc2626; border-color: #dc2626; color: #fff; }
                .cb-pill.receipt.selected { background: #059669; border-color: #059669; color: #fff; }
                .cb-pill.transfer.selected { background: #2563eb; border-color: #2563eb; color: #fff; }

                .cb-badge { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 99px; font-size: 11px; font-weight: 600; }
                .cb-badge.payment { background: #fee2e2; color: #991b1b; }
                .cb-badge.receipt { background: #d1fae5; color: #065f46; }
                .cb-badge.transfer { background: #dbeafe; color: #1e40af; }
                .cb-badge.reversed { background: #f1f5f9; color: #64748b; text-decoration: line-through; }
                .cb-badge.active { background: #ecfdf5; color: #047857; }

                .cb-table-card { background: #fff; border: 1px solid #cbd5e1; border-radius: 10px; overflow: hidden; box-shadow: 0 1px 4px rgba(15,23,42,0.04); }
                .cb-table { width: 100%; border-collapse: collapse; font-size: 12.5px; text-align: left; }
                .cb-table th { background: #f1f5f9; color: #334155; font-weight: 700; padding: 9px 10px; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #e2e8f0; font-size: 11px; text-transform: uppercase; letter-spacing: 0.3px; }
                .cb-table td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #f1f5f9; vertical-align: middle; }
                .cb-table tbody tr:nth-child(even) td { background: #fafcfd; }
                .cb-table tbody tr:hover td { background: #f0fdf4; }
                .cb-table tr.row-reversed td { opacity: 0.6; background: #f8fafc; }

                .cb-action-btn { padding: 4px 8px; font-size: 11px; font-weight: 600; border-radius: 5px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; }
                .cb-action-btn.edit { color: #b45309; border-color: #fde68a; background: #fffbeb; }
                .cb-action-btn.reverse { color: #dc2626; border-color: #fecaca; background: #fef2f2; }

                .cb-reversal-modal { background: #fef2f2; border: 2px solid #ef4444; border-radius: 10px; padding: 14px; margin: 12px 0; }
                .cb-modal-backdrop { position: fixed; inset: 0; background: rgba(15,23,42,0.45); z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 16px; }
                .cb-modal-box { background: #fff; border-radius: 12px; padding: 20px; width: 100%; max-width: 420px; box-shadow: 0 20px 50px rgba(15,23,42,0.25); }
            `}</style>

            {/* Quick Add Supplier Floating Modal (never shifts ledger grid!) */}
            {showQuickSupplier && (
                <div className="cb-modal-backdrop" onClick={() => setShowQuickSupplier(false)}>
                    <div className="cb-modal-box" onClick={(e) => e.stopPropagation()}>
                        <h3 style={{ margin: "0 0 6px", fontSize: 16, color: "#0d5c46" }}>+ Quick Add Supplier / Creditor</h3>
                        <p style={{ margin: "0 0 12px", fontSize: 12, color: "#64748b" }}>Create a supplier once and immediately link this Cashbook payment as a COD Supplier Bill.</p>
                        <div style={{ display: "grid", gap: 10 }}>
                            <input placeholder="Supplier Name *" autoFocus value={qsName} onChange={(e) => setQsName(e.target.value)} style={{ padding: "9px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }} />
                            <input placeholder="Phone (optional)" value={qsPhone} onChange={(e) => setQsPhone(e.target.value)} style={{ padding: "9px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }} />
                            <input placeholder="Email (optional)" value={qsEmail} onChange={(e) => setQsEmail(e.target.value)} style={{ padding: "9px 10px", borderRadius: 7, border: "1px solid #cbd5e1", fontSize: 13 }} />
                            <div style={{ display: "flex", gap: 8, justifyContent: "flex-end", marginTop: 4 }}>
                                <button type="button" onClick={() => setShowQuickSupplier(false)} style={{ padding: "8px 14px", borderRadius: 7, border: "1px solid #cbd5e1", background: "#fff", cursor: "pointer" }}>Cancel</button>
                                <button type="button" disabled={busy || !qsName.trim()} onClick={handleQuickAddSupplier} style={{ padding: "8px 16px", borderRadius: 7, border: "none", background: "#0d5c46", color: "#fff", fontWeight: 700, cursor: "pointer" }}>Save &amp; Select</button>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* Xero-Style Bank / Cash Account Selector Tabs */}
            <div className="cb-bank-tabs">
                <button
                    type="button"
                    className={`cb-bank-tab ${filterBankId === "all" ? "active" : ""}`}
                    onClick={() => setFilterBankId("all")}
                >
                    <span><strong>All Cashbooks</strong></span>
                    <span className="bal">{currency} {allCashTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</span>
                </button>
                {cashAccounts.map((acc) => {
                    const ab = bankBalMap.get(acc.id) ?? 0;
                    return (
                        <button
                            key={acc.id}
                            type="button"
                            className={`cb-bank-tab ${filterBankId === String(acc.id) ? "active" : ""}`}
                            onClick={() => {
                                setFilterBankId(String(acc.id));
                                setCashAccountId(String(acc.id));
                            }}
                        >
                            <span>[{acc.code}] {acc.name}</span>
                            <span className="bal">{currency} {ab.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</span>
                        </button>
                    );
                })}
            </div>

            {/* Compact KPI Strip */}
            <div className="cb-kpis">
                <div className="cb-kpi-card receipts">
                    <div className="cb-kpi-label">Total DR · Receipts</div>
                    <div className="cb-kpi-val pos">+{currency} {totalReceipts.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                </div>
                <div className="cb-kpi-card payments">
                    <div className="cb-kpi-label">Total CR · Payments</div>
                    <div className="cb-kpi-val neg">-{currency} {totalPayments.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                </div>
                <div className="cb-kpi-card net">
                    <div className="cb-kpi-label">Net Cash Movement</div>
                    <div className={`cb-kpi-val ${netCashflow >= 0 ? "pos" : "neg"}`}>
                        {netCashflow >= 0 ? "+" : "-"}{currency} {Math.abs(netCashflow).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                    </div>
                </div>
                <div className="cb-kpi-card count">
                    <div className="cb-kpi-label">Ledger Entries</div>
                    <div className="cb-kpi-val neut">{activeTxs.length} active <small style={{ fontSize: 11, color: "#64748b", fontWeight: 500 }}>({transactions.filter((t) => t.is_reversed).length} rev.)</small></div>
                </div>
            </div>

            {/* Notifications */}
            {error && (
                <div style={{ background: "#fef2f2", color: "#991b1b", border: "1px solid #fca5a5", borderRadius: "8px", padding: "12px 16px", marginBottom: "16px", fontSize: "13px" }}>
                    <strong>Error:</strong> {error}
                </div>
            )}
            {success && (
                <div style={{ background: "#ecfdf5", color: "#065f46", border: "1px solid #6ee7b7", borderRadius: "8px", padding: "12px 16px", marginBottom: "16px", fontSize: "13px" }}>
                    <strong>Success:</strong> {success}
                </div>
            )}

            {/* Reversal Confirmation Box */}
            {reversingTx && (
                <div className="cb-reversal-modal">
                    <h4 style={{ margin: "0 0 10px", color: "#991b1b", fontSize: "16px" }}>
                        Reverse Cashbook Entry #{reversingTx.number}
                    </h4>
                    <p style={{ margin: "0 0 14px", fontSize: "13px", color: "#7f1d1d" }}>
                        You are about to reverse <strong>{reversingTx.kind.toUpperCase()}</strong> of <strong>{currency} {reversingTx.amount}</strong> posted on {reversingTx.date}.
                        This will generate a GAAP double-entry reversal journal batch to negate its balances while maintaining immutable audit history.
                    </p>
                    <form onSubmit={handleReverseSubmit} style={{ display: "flex", gap: "12px", flexWrap: "wrap", alignItems: "flex-end" }}>
                        <label style={{ fontSize: "12px", fontWeight: "600" }}>
                            Reversal Date
                            <input
                                type="date"
                                value={reverseDate}
                                onChange={(e) => setReverseDate(e.target.value)}
                                style={{ display: "block", marginTop: "4px", padding: "8px", border: "1px solid #cbd5e1", borderRadius: "6px" }}
                                required
                            />
                        </label>
                        <label style={{ fontSize: "12px", fontWeight: "600", flex: "1", minWidth: "200px" }}>
                            Reason for Reversal
                            <input
                                type="text"
                                placeholder="e.g. Captured in error, duplicate entry, incorrect amount"
                                value={reverseReason}
                                onChange={(e) => setReverseReason(e.target.value)}
                                style={{ display: "block", width: "100%", marginTop: "4px", padding: "8px", border: "1px solid #cbd5e1", borderRadius: "6px" }}
                                required
                            />
                        </label>
                        <div style={{ display: "flex", gap: "8px" }}>
                            <button
                                type="submit"
                                disabled={busy}
                                style={{ background: "#dc2626", color: "#fff", border: "none", padding: "9px 18px", borderRadius: "6px", fontWeight: "600", cursor: "pointer" }}
                            >
                                {busy ? "Reversing..." : "Confirm Reversal"}
                            </button>
                            <button
                                type="button"
                                onClick={() => setReversingTx(null)}
                                style={{ background: "#fff", border: "1px solid #cbd5e1", padding: "9px 14px", borderRadius: "6px", cursor: "pointer" }}
                            >
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {/* Compact Sage Pastel / Xero Spreadsheet Voucher Strip */}
            {canPost && formOpen && (
                <form onSubmit={handleFormSubmit} className={`cb-voucher ${editingTx ? "editing" : ""}`}>
                    <div className="cb-voucher-head">
                        <div style={{ display: "flex", gap: 8, alignItems: "center", flexWrap: "wrap" }}>
                            <span style={{ fontWeight: 800, fontSize: 13, color: editingTx ? "#b45309" : "#0d5c46" }}>
                                {editingTx ? `✏️ Editing #${editingTx.number}` : "Quick Cashbook Voucher"}
                            </span>
                            <div className="cb-mode-seg">
                                <button type="button" className={formKind === "payment" ? "act-payment" : ""} onClick={() => setFormKind("payment")}>Payment (CR)</button>
                                <button type="button" className={formKind === "receipt" ? "act-receipt" : ""} onClick={() => setFormKind("receipt")}>Receipt (DR)</button>
                                <button type="button" className={formKind === "transfer" ? "act-transfer" : ""} onClick={() => setFormKind("transfer")}>Transfer</button>
                            </div>
                            <select aria-label="Cash or Bank Account" className="cb-head-ctrl" value={cashAccountId} onChange={(e) => setCashAccountId(e.target.value)} required>
                                {cashAccounts.map((a) => (
                                    <option key={a.id} value={String(a.id)}>
                                        {formKind === "receipt" ? "Into: " : "From: "}[{a.code}] {a.name}
                                    </option>
                                ))}
                            </select>
                            <input aria-label="Posting Date" className="cb-head-ctrl" type="date" value={date} onChange={(e) => setDate(e.target.value)} required />
                            <select aria-label="Branch" className="cb-head-ctrl" value={branchId} onChange={(e) => setBranchId(e.target.value)} required>
                                {branches.map((b) => <option key={b.id} value={String(b.id)}>{b.name}</option>)}
                            </select>
                            {divisions.length > 0 && (
                                <select aria-label="Division" className="cb-head-ctrl" style={{ borderColor: "#0d5c46" }} value={divisionId} onChange={(e) => setDivisionId(e.target.value)}>
                                    <option value="">HQ / Unallocated</option>
                                    {divisions.map((dv) => <option key={dv.id} value={String(dv.id)}>{dv.code} · {dv.name}</option>)}
                                </select>
                            )}
                            {formKind !== "transfer" && (
                                <select aria-label="Cashflow Classification" className="cb-head-ctrl" value={cashflow} onChange={(e) => setCashflow(e.target.value)}>
                                    <option value="operating">Operating</option>
                                    <option value="investing">Investing</option>
                                    <option value="financing">Financing</option>
                                </select>
                            )}
                        </div>
                        <div style={{ display: "flex", gap: 6, alignItems: "center" }}>
                            {formKind === "payment" && (
                                <button type="button" onClick={() => setShowQuickSupplier(true)} style={{ padding: "5px 10px", fontSize: 11, fontWeight: 700, borderRadius: 6, border: "1px solid #0d5c46", background: "#ecfdf5", color: "#0d5c46", cursor: "pointer" }}>
                                    + New Supplier
                                </button>
                            )}
                            {editingTx ? (
                                <button type="button" onClick={cancelEdit} style={{ padding: "5px 10px", fontSize: 11, fontWeight: 600, borderRadius: 6, border: "1px solid #cbd5e1", background: "#fff", cursor: "pointer" }}>Cancel</button>
                            ) : (
                                <button type="button" onClick={() => setFormOpen(false)} style={{ padding: "4px 8px", fontSize: 11, border: "none", background: "transparent", color: "#64748b", cursor: "pointer" }}>Hide ▲</button>
                            )}
                        </div>
                    </div>

                    {/* Spreadsheet-style DR / CR Entry Row */}
                    <div style={{ overflowX: "auto" }}>
                        <table className="cb-grid-table">
                            <thead>
                                <tr>
                                    <th style={{ width: 170 }}>{formKind === "payment" ? "Supplier (COD Bill)" : "Party / Source"}</th>
                                    <th style={{ width: 110 }}>Ref / Slip # *</th>
                                    <th style={{ width: 195 }}>{formKind === "transfer" ? "Destination Cash/Bank *" : "Ledger Account *"}</th>
                                    <th>Description / Memo *</th>
                                    {formKind !== "transfer" && <th style={{ width: 155 }}>VAT % · Mode</th>}
                                    <th className="th-dr" style={{ width: 105 }}>DR (In)</th>
                                    <th className="th-cr" style={{ width: 105 }}>CR (Out)</th>
                                    <th style={{ width: 88, textAlign: "center", borderRight: 0 }}>Post</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>
                                        {formKind === "payment" ? (
                                            <select value={supplierId} onChange={(e) => setSupplierId(e.target.value)} style={{ borderColor: supplierId ? "#0d5c46" : undefined, background: supplierId ? "#f0fdf4" : undefined }}>
                                                <option value="">Direct (No Supplier)</option>
                                                {supplierList.map((s) => <option key={s.id} value={String(s.id)}>{s.name}</option>)}
                                            </select>
                                        ) : (
                                            <span style={{ fontSize: 11, color: "#64748b", paddingLeft: 4 }}>{formKind === "receipt" ? "Cash Receipt" : "Internal Transfer"}</span>
                                        )}
                                    </td>
                                    <td>
                                        <input type="text" placeholder="INV-1049" value={reference} onChange={(e) => setReference(e.target.value)} required />
                                    </td>
                                    <td>
                                        <select value={offsetAccountId} onChange={(e) => setOffsetAccountId(e.target.value)} required>
                                            {formKind === "transfer" ? (
                                                cashAccounts.filter((a) => String(a.id) !== cashAccountId).map((a) => (
                                                    <option key={a.id} value={String(a.id)}>[{a.code}] {a.name}</option>
                                                ))
                                            ) : (
                                                <>
                                                    {formKind === "payment" && (
                                                        <optgroup label="Cost of Sales & Expenses">
                                                            {cogsAndExpenses.map((a) => <option key={a.id} value={String(a.id)}>[{a.code}] {a.name}</option>)}
                                                        </optgroup>
                                                    )}
                                                    {formKind === "receipt" && (
                                                        <optgroup label="Revenue & Income">
                                                            {revenueAccounts.map((a) => <option key={a.id} value={String(a.id)}>[{a.code}] {a.name}</option>)}
                                                        </optgroup>
                                                    )}
                                                    <optgroup label="All Other Accounts">
                                                        {(formKind === "payment" ? [...revenueAccounts, ...otherAccounts] : [...cogsAndExpenses, ...otherAccounts]).map((a) => (
                                                            <option key={a.id} value={String(a.id)}>[{a.code}] {a.name}</option>
                                                        ))}
                                                    </optgroup>
                                                </>
                                            )}
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" placeholder="e.g. Steel plates, fuel, sales deposit…" value={description} onChange={(e) => setDescription(e.target.value)} required />
                                    </td>
                                    {formKind !== "transfer" && (
                                        <td>
                                            <div style={{ display: "flex", gap: 3, alignItems: "center" }}>
                                                <input type="number" step="0.01" min="0" max="100" placeholder={vatRegistered ? String(defaultVatRate) : "0"} value={taxRate} onChange={(e) => setTaxRate(e.target.value)} style={{ width: "44%" }} />
                                                <select value={taxMode} onChange={(e) => setTaxMode(e.target.value === "exclusive" ? "exclusive" : "inclusive")} style={{ width: "56%", padding: "7px 4px", fontSize: 11 }}>
                                                    <option value="inclusive">Incl.</option>
                                                    <option value="exclusive">Excl.</option>
                                                </select>
                                            </div>
                                        </td>
                                    )}
                                    <td>
                                        <input
                                            type="text"
                                            className="in-dr"
                                            placeholder="0.00"
                                            value={formKind === "receipt" ? amount : ""}
                                            onChange={(e) => {
                                                setFormKind("receipt");
                                                setAmount(e.target.value);
                                            }}
                                        />
                                    </td>
                                    <td>
                                        <input
                                            type="text"
                                            className="in-cr"
                                            placeholder="0.00"
                                            value={formKind !== "receipt" ? amount : ""}
                                            onChange={(e) => {
                                                if (formKind === "receipt") setFormKind("payment");
                                                setAmount(e.target.value);
                                            }}
                                        />
                                    </td>
                                    <td style={{ textAlign: "center", borderRight: 0 }}>
                                        <button
                                            type="submit"
                                            disabled={busy}
                                            style={{ width: "100%", background: editingTx ? "#d97706" : "#0d5c46", color: "#fff", border: "none", padding: "8px 10px", borderRadius: 6, fontSize: 12, fontWeight: 700, cursor: "pointer" }}
                                        >
                                            {busy ? "…" : editingTx ? "Save" : "Post ↵"}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {/* Compact 1-Line Live Double-Entry Preview + ZIMRA Chip */}
                    <div className="cb-voucher-foot">
                        <div style={{ color: "#14532d", display: "flex", gap: 10, flexWrap: "wrap", alignItems: "center" }}>
                            {taxPreview ? (
                                formKind === "payment" ? (
                                    <>
                                        <span><strong>DR</strong> [{selectedOffsetAcc?.code ?? "EXP"}] {currency} {taxPreview.net}</span>
                                        {parseFloat(taxPreview.tax) > 0 && <span><strong>DR</strong> Input VAT ({parsedTaxRate}%): {currency} {taxPreview.tax}</span>}
                                        <span><strong>CR</strong> [{selectedCashAcc?.code ?? "CASH"}] {currency} {taxPreview.total}</span>
                                        {selectedSupplier && <span className="cb-badge active">✓ COD Bill → {selectedSupplier.name} (Creditor &amp; ZIMRA Synced)</span>}
                                    </>
                                ) : (
                                    <>
                                        <span><strong>DR</strong> [{selectedCashAcc?.code ?? "CASH"}] {currency} {taxPreview.total}</span>
                                        <span><strong>CR</strong> [{selectedOffsetAcc?.code ?? "INC"}] {currency} {taxPreview.net}</span>
                                        {parseFloat(taxPreview.tax) > 0 && <span><strong>CR</strong> Output VAT ({parsedTaxRate}%): {currency} {taxPreview.tax}</span>}
                                    </>
                                )
                            ) : (
                                <span style={{ color: "#64748b" }}>Tip: Type into <strong>DR (In)</strong> for a Receipt or <strong>CR (Out)</strong> for a Payment. Live double-entry lines appear here.</span>
                            )}
                        </div>
                        <div style={{ display: "flex", gap: 10, alignItems: "center" }}>
                            {formKind !== "transfer" && (
                                <button type="button" onClick={() => setTaxRate(String(defaultVatRate))} style={{ fontSize: 11, color: "#0d5c46", background: "#ecfdf5", border: "1px solid #a7f3d0", borderRadius: 99, padding: "2px 9px", fontWeight: 700, cursor: "pointer" }}>
                                    Apply ZIMRA {defaultVatRate}%
                                </button>
                            )}
                            {formKind !== "receipt" && (
                                <label style={{ display: "inline-flex", alignItems: "center", gap: 4, fontSize: 11, color: "#475569", cursor: "pointer" }}>
                                    <input type="checkbox" checked={allowOverdraft} onChange={(e) => setAllowOverdraft(e.target.checked)} />
                                    Bypass balance check
                                </label>
                            )}
                        </div>
                    </div>
                </form>
            )}

            {/* Transactions Toolbar & Filters */}
            <div className="cb-toolbar">
                <div className="cb-pills">
                    <button
                        type="button"
                        className={`cb-pill ${filterKind === "all" ? "selected" : ""}`}
                        onClick={() => setFilterKind("all")}
                    >
                        All ({transactions.length})
                    </button>
                    <button
                        type="button"
                        className={`cb-pill payment ${filterKind === "payment" ? "selected" : ""}`}
                        onClick={() => setFilterKind("payment")}
                    >
                        🔴 Payments ({transactions.filter((t) => t.kind === "payment").length})
                    </button>
                    <button
                        type="button"
                        className={`cb-pill receipt ${filterKind === "receipt" ? "selected" : ""}`}
                        onClick={() => setFilterKind("receipt")}
                    >
                        🟢 Receipts ({transactions.filter((t) => t.kind === "receipt").length})
                    </button>
                    <button
                        type="button"
                        className={`cb-pill transfer ${filterKind === "transfer" ? "selected" : ""}`}
                        onClick={() => setFilterKind("transfer")}
                    >
                        🔵 Transfers ({transactions.filter((t) => t.kind === "transfer").length})
                    </button>
                </div>

                <div style={{ display: "flex", gap: "12px", alignItems: "center", flexWrap: "wrap" }}>
                    <div style={{ display: "inline-flex", border: "1px solid #cbd5e1", borderRadius: 8, overflow: "hidden", background: "#fff" }}>
                        <button type="button" onClick={() => setViewMode("register")} style={{ padding: "6px 12px", fontSize: 12, fontWeight: 700, border: 0, cursor: "pointer", background: viewMode === "register" ? "#0d5c46" : "#fff", color: viewMode === "register" ? "#fff" : "#475569" }}>DR / CR Register</button>
                        <button type="button" onClick={() => setViewMode("taccount")} style={{ padding: "6px 12px", fontSize: 12, fontWeight: 700, border: 0, cursor: "pointer", background: viewMode === "taccount" ? "#0d5c46" : "#fff", color: viewMode === "taccount" ? "#fff" : "#475569" }}>T-Account Split</button>
                    </div>
                    {divisions.length > 0 && (
                        <select
                            value={filterDivision}
                            onChange={(e) => setFilterDivision(e.target.value)}
                            style={{ padding: "7px 10px", border: "1px solid #cbd5e1", borderRadius: "6px", fontSize: "13px" }}
                        >
                            <option value="all">All divisions</option>
                            <option value="unallocated">Unallocated / HQ</option>
                            {divisions.map((dv) => (
                                <option key={dv.id} value={String(dv.id)}>
                                    {dv.code} · {dv.name}
                                </option>
                            ))}
                        </select>
                    )}
                    <input
                        type="search"
                        placeholder="Search ref, memo, account, #..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        style={{ padding: "7px 12px", border: "1px solid #cbd5e1", borderRadius: "6px", fontSize: "13px", minWidth: "220px" }}
                    />
                    <label style={{ fontSize: "12px", display: "flex", alignItems: "center", gap: "6px", cursor: "pointer" }}>
                        <input
                            type="checkbox"
                            checked={showReversed}
                            onChange={(e) => setShowReversed(e.target.checked)}
                        />
                        Include reversed
                    </label>
                    {canPost && !formOpen && (
                        <button
                            type="button"
                            onClick={() => {
                                cancelEdit();
                                setFormOpen(true);
                            }}
                            style={{ background: "#236744", color: "#fff", border: "none", padding: "7px 14px", borderRadius: "6px", fontSize: "13px", fontWeight: "600", cursor: "pointer" }}
                        >
                            + Record Entry
                        </button>
                    )}
                </div>
            </div>

            {/* Traditional DR / CR Register OR Classic T-Account Split View */}
            {viewMode === "taccount" ? (
                <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(420px, 1fr))", gap: 16 }}>
                    <div className="cb-table-card" style={{ borderTop: "4px solid #059669" }}>
                        <div style={{ padding: "12px 14px", background: "#ecfdf5", fontWeight: 700, color: "#065f46", display: "flex", justifyContent: "space-between" }}>
                            <span>DR · Receipts (Money In)</span>
                            <span>{currency} {totalFilteredDr.toFixed(2)}</span>
                        </div>
                        <div style={{ overflowX: "auto" }}>
                            <table className="cb-table">
                                <thead><tr><th>Date</th><th>Ref</th><th>Account / Memo</th><th style={{ textAlign: "right" }}>DR ({currency})</th></tr></thead>
                                <tbody>
                                    {filteredTxs.filter((t) => t.kind === "receipt").map((tx) => (
                                        <tr key={tx.id} className={tx.is_reversed ? "row-reversed" : ""}>
                                            <td>{tx.date}</td>
                                            <td><strong>{tx.reference || tx.number}</strong></td>
                                            <td>{tx.offset_account_name ?? "—"}<br /><small style={{ color: "#64748b" }}>{tx.description}</small></td>
                                            <td style={{ textAlign: "right", fontWeight: 700, color: "#059669" }}>{tx.amount}</td>
                                        </tr>
                                    ))}
                                    {filteredTxs.filter((t) => t.kind === "receipt").length === 0 && (
                                        <tr><td colSpan={4} style={{ textAlign: "center", padding: 20, color: "#64748b" }}>No receipts in this view.</td></tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div className="cb-table-card" style={{ borderTop: "4px solid #dc2626" }}>
                        <div style={{ padding: "12px 14px", background: "#fef2f2", fontWeight: 700, color: "#991b1b", display: "flex", justifyContent: "space-between" }}>
                            <span>CR · Payments (Money Out)</span>
                            <span>{currency} {totalFilteredCr.toFixed(2)}</span>
                        </div>
                        <div style={{ overflowX: "auto" }}>
                            <table className="cb-table">
                                <thead><tr><th>Date</th><th>Supplier / Ref</th><th>Account / Memo</th><th style={{ textAlign: "right" }}>CR ({currency})</th></tr></thead>
                                <tbody>
                                    {filteredTxs.filter((t) => t.kind === "payment").map((tx) => (
                                        <tr key={tx.id} className={tx.is_reversed ? "row-reversed" : ""}>
                                            <td>{tx.date}</td>
                                            <td><strong>{tx.supplier_name || tx.reference || tx.number}</strong>{tx.is_cod_bill && <><br /><span className="cb-badge active">COD {tx.bill_number}</span></>}</td>
                                            <td>{tx.offset_account_name ?? "—"}<br /><small style={{ color: "#64748b" }}>{tx.description}</small></td>
                                            <td style={{ textAlign: "right", fontWeight: 700, color: "#dc2626" }}>{tx.amount}</td>
                                        </tr>
                                    ))}
                                    {filteredTxs.filter((t) => t.kind === "payment").length === 0 && (
                                        <tr><td colSpan={4} style={{ textAlign: "center", padding: 20, color: "#64748b" }}>No payments in this view.</td></tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            ) : (
            <div className="cb-table-card">
                <div style={{ overflowX: "auto" }}>
                    <table className="cb-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Doc #</th>
                                <th>Supplier / Party &amp; Ref</th>
                                <th>Cash &amp; Ledger Account</th>
                                <th>VAT</th>
                                <th style={{ textAlign: "right", color: "#065f46" }}>DR / In ({currency})</th>
                                <th style={{ textAlign: "right", color: "#991b1b" }}>CR / Out ({currency})</th>
                                <th style={{ textAlign: "right" }}>Balance ({currency})</th>
                                <th>Status</th>
                                <th style={{ textAlign: "center" }}>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {filteredTxs.length === 0 ? (
                                <tr>
                                    <td colSpan={10} style={{ textAlign: "center", padding: "30px", color: "#64748b" }}>
                                        No cashbook transactions found matching your criteria.
                                    </td>
                                </tr>
                            ) : (
                                filteredTxs.map((tx) => {
                                    const bal = runningBalMap.get(tx.id) ?? 0;
                                    return (
                                    <tr key={`${tx.is_cod_bill ? "cod" : "cb"}-${tx.id}`} className={tx.is_reversed ? "row-reversed" : ""}>
                                        <td style={{ whiteSpace: "nowrap" }}>{tx.date}</td>
                                        <td style={{ fontWeight: "600", whiteSpace: "nowrap" }}>
                                            {tx.number}
                                            {tx.is_cod_bill && (
                                                <div style={{ marginTop: 3 }}>
                                                    <a href="/purchasing" className="cb-badge active" style={{ textDecoration: "none", fontSize: 10 }} title="Linked Supplier Bill & COD Payment">
                                                        COD · {tx.bill_number}
                                                    </a>
                                                </div>
                                            )}
                                        </td>
                                        <td>
                                            {tx.supplier_name && <div style={{ fontWeight: 700, color: "#0d5c46" }}>{tx.supplier_name}</div>}
                                            <div style={{ fontWeight: "500" }}>{tx.reference || "—"}</div>
                                            <small style={{ color: "#64748b" }}>{tx.description}</small>
                                            {divisions.length > 0 && !tx.is_cod_bill && (
                                                <div style={{ marginTop: 4 }}>
                                                    <select
                                                        aria-label={`Division for ${tx.number}`}
                                                        value={tx.division_id ? String(tx.division_id) : ""}
                                                        disabled={!canPost || busy}
                                                        onChange={async (e) => {
                                                            const nextVal = e.target.value;
                                                            setError("");
                                                            setSuccess("");
                                                            setBusy(true);
                                                            try {
                                                                const res = await axios.post("/company/divisions/reallocate", {
                                                                    source: "journal_batches",
                                                                    ids: [tx.id],
                                                                    division_id: nextVal ? Number(nextVal) : null,
                                                                    reason: "Updated inline from Cashbook",
                                                                });
                                                                await onPost("cashbook-noop-refresh", {}).catch(() => undefined);
                                                                setSuccess(res.data?.message || `Division updated for ${tx.number}.`);
                                                            } catch (err) {
                                                                setError(parseAxiosError(err));
                                                            } finally {
                                                                setBusy(false);
                                                            }
                                                        }}
                                                        style={{
                                                            fontSize: "11px",
                                                            padding: "2px 6px",
                                                            borderRadius: 999,
                                                            border: `1px solid ${tx.division_id ? "#a7f3d0" : "#cbd5e1"}`,
                                                            background: tx.division_id ? "#ecfdf5" : "#f8fafc",
                                                            color: tx.division_id ? "#065f46" : "#475569",
                                                            fontWeight: 600,
                                                        }}
                                                    >
                                                        <option value="">HQ / Unallocated</option>
                                                        {divisions.map((dv) => (
                                                            <option key={dv.id} value={String(dv.id)}>
                                                                {dv.code} · {dv.name}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </div>
                                            )}
                                            {tx.is_cod_bill && tx.division_label && (
                                                <div style={{ marginTop: 3 }}><span className="cb-badge" style={{ background: "#ecfdf5", color: "#065f46", fontSize: 10 }}>{tx.division_label}</span></div>
                                            )}
                                        </td>
                                        <td>
                                            <div style={{ fontSize: 12 }}><strong>{tx.cash_account_code ? `[${tx.cash_account_code}] ` : ""}{tx.cash_account_name ?? "—"}</strong></div>
                                            <small style={{ color: "#64748b" }}>{tx.offset_account_code ? `[${tx.offset_account_code}] ` : ""}{tx.offset_account_name ?? "—"}</small>
                                        </td>
                                        <td style={{ whiteSpace: "nowrap" }}>
                                            {parseFloat(tx.tax || "0") > 0 ? `${currency} ${tx.tax}` : "—"}
                                        </td>
                                        <td style={{ textAlign: "right", fontWeight: "700", color: "#059669", whiteSpace: "nowrap" }}>
                                            {tx.kind === "receipt" ? tx.amount : "—"}
                                        </td>
                                        <td style={{ textAlign: "right", fontWeight: "700", color: "#dc2626", whiteSpace: "nowrap" }}>
                                            {tx.kind === "payment" ? tx.amount : tx.kind === "transfer" ? `⇄ ${tx.amount}` : "—"}
                                        </td>
                                        <td style={{ textAlign: "right", fontWeight: "700", color: bal >= 0 ? "#0f172a" : "#dc2626", whiteSpace: "nowrap" }}>
                                            {bal.toFixed(2)}
                                        </td>
                                        <td>
                                            {tx.is_reversed ? (
                                                <span className="cb-badge reversed" title={`Reversed by ${tx.reversal_number}`}>
                                                    Reversed {tx.reversal_number ? `(${tx.reversal_number})` : ""}
                                                </span>
                                            ) : (
                                                <span className="cb-badge active">Active</span>
                                            )}
                                        </td>
                                        <td style={{ textAlign: "center", whiteSpace: "nowrap" }}>
                                            {!tx.is_reversed && (
                                                <div style={{ display: "inline-flex", gap: "6px" }}>
                                                    {canPost && (
                                                        <button
                                                            type="button"
                                                            className="cb-action-btn edit"
                                                            title="Edit and correct this transaction (reverses original and posts correction)"
                                                            onClick={() => startEdit(tx)}
                                                        >
                                                            ✏️ Edit
                                                        </button>
                                                    )}
                                                    {canReverse && (
                                                        <button
                                                            type="button"
                                                            className="cb-action-btn reverse"
                                                            title="Reverse this transaction"
                                                            onClick={() => {
                                                                setReversingTx(tx);
                                                                setReverseDate(today);
                                                                setReverseReason(`Reversal of ${tx.number}`);
                                                            }}
                                                        >
                                                            ✕ Reverse
                                                        </button>
                                                    )}
                                                </div>
                                            )}
                                            {tx.is_reversed && (
                                                <small style={{ color: "#94a3b8" }}>No actions</small>
                                            )}
                                        </td>
                                    </tr>
                                );
                                })
                            )}
                        </tbody>
                        <tfoot>
                            <tr style={{ background: "#f8fafc", fontWeight: 700, borderTop: "2px solid #cbd5e1" }}>
                                <td colSpan={5} style={{ textAlign: "right" }}>Totals (Active entries in view):</td>
                                <td style={{ textAlign: "right", color: "#059669" }}>{currency} {totalFilteredDr.toFixed(2)}</td>
                                <td style={{ textAlign: "right", color: "#dc2626" }}>{currency} {totalFilteredCr.toFixed(2)}</td>
                                <td style={{ textAlign: "right", color: (totalFilteredDr - totalFilteredCr) >= 0 ? "#059669" : "#dc2626" }}>{currency} {(totalFilteredDr - totalFilteredCr).toFixed(2)}</td>
                                <td colSpan={2}></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            )}
        </div>
    );
}

