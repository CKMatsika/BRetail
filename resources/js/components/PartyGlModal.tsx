import React, { useEffect, useState } from "react";
import axios from "axios";
import { router } from "@inertiajs/react";
import { Printer, X, Plus, BookOpen, RotateCcw, CreditCard } from "lucide-react";

type StatementData = {
    role: "customer" | "supplier";
    party: { id: number; name: string; email?: string; phone?: string; address?: string };
    currency: string;
    as_at: string;
    entries: Array<{
        id: number;
        date: string;
        due_on?: string;
        number: string;
        kind: string;
        reference?: string;
        debit: number;
        credit: number;
        running_balance: number;
        outstanding: number;
        unallocated_credit: number;
    }>;
    totals: {
        debit: number;
        credit: number;
        closing_balance: number;
        unallocated_credit: number;
    };
};

const fmt = (n: number) =>
    Number(n || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function PartyGlModal({
    role,
    partyId,
    onClose,
    onCreateDirectInvoice,
    onCreateDirectGrv,
    onAllocateCredit,
    onCreateCreditNote,
}: {
    role: "customer" | "supplier";
    partyId: number;
    onClose: () => void;
    onCreateDirectInvoice?: (customerId: number) => void;
    onCreateDirectGrv?: (supplierId: number) => void;
    onAllocateCredit?: (customerId: number) => void;
    onCreateCreditNote?: (customerId: number) => void;
}) {
    const [data, setData] = useState<StatementData | null>(null);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        setLoading(true);
        axios
            .get(`/trade/statement/${role}/${partyId}`)
            .then((r) => setData(r.data))
            .finally(() => setLoading(false));
    }, [role, partyId]);

    const printUrl = `/trade/statement/${role}/${partyId}/print`;

    return (
        <div
            onClick={onClose}
            style={{
                position: "fixed",
                inset: 0,
                background: "rgba(15, 23, 42, 0.55)",
                zIndex: 999,
                display: "flex",
                justifyContent: "center",
                alignItems: "center",
                padding: 16,
            }}
        >
            <div
                onClick={(e) => e.stopPropagation()}
                style={{
                    width: "100%",
                    maxWidth: 960,
                    maxHeight: "90vh",
                    overflowY: "auto",
                    background: "#fff",
                    borderRadius: 12,
                    padding: "1.25rem",
                    boxShadow: "0 20px 50px rgba(0,0,0,0.25)",
                }}
            >
                {loading || !data ? (
                    <div style={{ padding: "2rem", textAlign: "center", color: "#64748b" }}>
                        Loading {role === "customer" ? "Customer" : "Supplier"} General Ledger &amp; Statement…
                    </div>
                ) : (
                    <>
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", gap: 12, borderBottom: "2px solid #0d5c46", paddingBottom: 12, marginBottom: 14 }}>
                            <div>
                                <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", color: "#0d5c46" }}>
                                    {role === "customer" ? "DEBTOR GENERAL LEDGER & STATEMENT" : "CREDITOR GENERAL LEDGER & STATEMENT"}
                                </div>
                                <h2 style={{ margin: "3px 0" }}>{data.party.name}</h2>
                                <div className="muted" style={{ fontSize: 12.5 }}>
                                    {data.party.email || ""} {data.party.phone ? `· ${data.party.phone}` : ""} · As at {data.as_at}
                                </div>
                            </div>
                            <div style={{ textAlign: "right", display: "flex", alignItems: "center", gap: 12 }}>
                                <div>
                                    <div style={{ fontSize: 11, color: "#64748b" }}>Closing Balance</div>
                                    <strong style={{ fontSize: 20, color: "#0d5c46" }}>
                                        {data.currency} {fmt(data.totals.closing_balance)}
                                    </strong>
                                </div>
                                <button type="button" className="secondary" onClick={onClose} style={{ padding: "6px 8px" }}>
                                    <X size={16} />
                                </button>
                            </div>
                        </div>

                        {/* Interactive Calls-to-Action right inside the GL view */}
                        <div style={{ display: "flex", gap: 8, flexWrap: "wrap", marginBottom: 14, padding: "10px 12px", background: "#f8faf9", borderRadius: 8, border: "1px solid #dce5e0" }}>
                            <a
                                href={printUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="primary"
                                style={{ textDecoration: "none", display: "inline-flex", alignItems: "center", gap: 5, fontSize: 12.5, padding: "6px 11px", borderRadius: 6 }}
                            >
                                <Printer size={14} /> Print / Save PDF Statement
                            </a>

                            {role === "customer" && onCreateDirectInvoice && (
                                <button type="button" className="secondary" style={{ fontSize: 12.5, padding: "6px 11px" }} onClick={() => { onClose(); onCreateDirectInvoice(partyId); }}>
                                    <Plus size={14} /> Create Direct Invoice
                                </button>
                            )}

                            {role === "customer" && onAllocateCredit && (
                                <button type="button" className="secondary" style={{ fontSize: 12.5, padding: "6px 11px" }} onClick={() => { onClose(); onAllocateCredit(partyId); }}>
                                    <CreditCard size={14} /> Allocate Credit {data.totals.unallocated_credit > 0 ? `(${data.currency} ${fmt(data.totals.unallocated_credit)})` : ""}
                                </button>
                            )}

                            {role === "customer" && onCreateCreditNote && (
                                <button type="button" className="secondary" style={{ fontSize: 12.5, padding: "6px 11px" }} onClick={() => { onClose(); onCreateCreditNote(partyId); }}>
                                    <RotateCcw size={14} /> Create Credit Note
                                </button>
                            )}

                            {role === "supplier" && onCreateDirectGrv && (
                                <button type="button" className="secondary" style={{ fontSize: 12.5, padding: "6px 11px" }} onClick={() => { onClose(); onCreateDirectGrv(partyId); }}>
                                    <Plus size={14} /> Direct GRV (No PO)
                                </button>
                            )}

                            <button
                                type="button"
                                className="secondary"
                                style={{ fontSize: 12.5, padding: "6px 11px" }}
                                onClick={() => { onClose(); router.visit("/accounting"); }}
                            >
                                <BookOpen size={14} /> Raise Correctional Journal
                            </button>
                        </div>

                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Document #</th>
                                        <th>Type</th>
                                        <th>Reference</th>
                                        <th style={{ textAlign: "right" }}>Debit ({data.currency})</th>
                                        <th style={{ textAlign: "right" }}>Credit ({data.currency})</th>
                                        <th style={{ textAlign: "right" }}>Running Balance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.entries.length === 0 ? (
                                        <tr><td colSpan={7} className="muted" style={{ textAlign: "center", padding: 18 }}>No posted ledger transactions for this account yet.</td></tr>
                                    ) : (
                                        data.entries.map((e) => (
                                            <tr key={e.id}>
                                                <td>{e.date}</td>
                                                <td><strong>{e.number}</strong></td>
                                                <td><span className="soft-badge">{e.kind.replace("_", " ").toUpperCase()}</span></td>
                                                <td>{e.reference || "—"}</td>
                                                <td style={{ textAlign: "right" }}>{e.debit > 0 ? fmt(e.debit) : "—"}</td>
                                                <td style={{ textAlign: "right" }}>{e.credit > 0 ? fmt(e.credit) : "—"}</td>
                                                <td style={{ textAlign: "right" }}><strong>{fmt(e.running_balance)}</strong></td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </div>
        </div>
    );
}
