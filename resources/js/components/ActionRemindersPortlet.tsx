import React, { useEffect, useState } from "react";
import { router } from "@inertiajs/react";
import { Bell, AlertTriangle, CheckCircle2, ArrowRight, Landmark, TrendingUp, ArrowDownLeft, ArrowUpRight } from "lucide-react";

type Reminder = {
    id: string;
    severity: "urgent" | "warning";
    count: number;
    label: string;
    detail: string;
    url: string;
};

type FinanceKpis = {
    total_cash_usd: number;
    net_profit_ytd_usd: number;
    ar_owed_usd: number;
    ap_owed_usd: number;
    net_margin_pct: number;
};

const fmt = (n: number) => `$${Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export function ActionRemindersPortlet() {
    const [reminders, setReminders] = useState<Reminder[]>([]);
    const [kpis, setKpis] = useState<FinanceKpis | null>(null);
    const [loaded, setLoaded] = useState(false);

    useEffect(() => {
        fetch("/command-center/reminders", { headers: { Accept: "application/json" } })
            .then((r) => (r.ok ? r.json() : null))
            .then((j) => {
                if (j) {
                    setReminders(j.reminders || []);
                    setKpis(j.finance_kpis || null);
                }
            })
            .finally(() => setLoaded(true));
    }, []);

    if (!loaded) return null;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem", marginBottom: "1rem" }}>
            {kpis && (
                <div className="stat-grid">
                    <section className="stat-card" style={{ cursor: "pointer" }} onClick={() => router.visit("/accounting")}>
                        <div><span>Cash &amp; Bank</span><Landmark size={18} /></div>
                        <strong>{fmt(kpis.total_cash_usd)}</strong>
                        <small>Live GL cash position</small>
                    </section>
                    <section className="stat-card" style={{ cursor: "pointer" }} onClick={() => router.visit("/accounting")}>
                        <div><span>Net Profit YTD</span><TrendingUp size={18} /></div>
                        <strong style={{ color: kpis.net_profit_ytd_usd >= 0 ? "#065f46" : "#b91c1c" }}>{fmt(kpis.net_profit_ytd_usd)}</strong>
                        <small>Net Margin: {kpis.net_margin_pct}%</small>
                    </section>
                    <section className="stat-card" style={{ cursor: "pointer" }} onClick={() => router.visit("/sales?tab=invoices&status=outstanding")}>
                        <div><span>Debtors (AR Owed)</span><ArrowDownLeft size={18} /></div>
                        <strong>{fmt(kpis.ar_owed_usd)}</strong>
                        <small>Click to view invoices</small>
                    </section>
                    <section className="stat-card" style={{ cursor: "pointer" }} onClick={() => router.visit("/purchasing?tab=bills&status=outstanding")}>
                        <div><span>Creditors (AP Owed)</span><ArrowUpRight size={18} /></div>
                        <strong>{fmt(kpis.ap_owed_usd)}</strong>
                        <small>Click to view bills</small>
                    </section>
                </div>
            )}

            <section className="panel" style={{ borderLeft: "4px solid #0d5c46" }}>
                <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: "0.65rem" }}>
                    <strong style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 15 }}>
                        <Bell size={16} /> Live Action Reminders
                    </strong>
                    <span className="soft-badge">{reminders.length === 0 ? "ALL CLEAR" : `${reminders.length} ACTION(S)`}</span>
                </div>
                {reminders.length === 0 ? (
                    <div style={{ display: "flex", alignItems: "center", gap: 8, color: "#065f46", fontSize: 13.5 }}>
                        <CheckCircle2 size={16} /> Everything is up to date — no overdue invoices, pending approvals, or urgent statutory alerts.
                    </div>
                ) : (
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(260px, 1fr))", gap: "0.65rem" }}>
                        {reminders.map((rem) => (
                            <button
                                key={rem.id}
                                type="button"
                                onClick={() => router.visit(rem.url)}
                                style={{
                                    textAlign: "left",
                                    padding: "0.75rem 0.9rem",
                                    borderRadius: 10,
                                    border: rem.severity === "urgent" ? "1px solid #fecaca" : "1px solid #fde68a",
                                    background: rem.severity === "urgent" ? "#fef2f2" : "#fffbeb",
                                    cursor: "pointer",
                                    display: "flex",
                                    justifyContent: "space-between",
                                    alignItems: "center",
                                    gap: 10,
                                }}
                            >
                                <div>
                                    <div style={{ display: "flex", alignItems: "center", gap: 6, fontWeight: 700, fontSize: 13.5, color: rem.severity === "urgent" ? "#991b1b" : "#92400e" }}>
                                        <AlertTriangle size={14} />
                                        <span>{rem.count} {rem.label}</span>
                                    </div>
                                    <div style={{ fontSize: 12, color: "#475569", marginTop: 3 }}>{rem.detail}</div>
                                </div>
                                <ArrowRight size={15} color="#64748b" />
                            </button>
                        ))}
                    </div>
                )}
            </section>
        </div>
    );
}
