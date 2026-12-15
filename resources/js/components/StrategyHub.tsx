import React, { useState } from "react";
import {
    Target,
    ShieldCheck,
    Lock,
    Unlock,
    Sparkles,
    Printer,
    Plus,
    Trash2,
    Edit3,
    CheckCircle2,
    AlertTriangle,
    XCircle,
    Activity,
    RefreshCw,
} from "lucide-react";

type StrategicPlanItem = {
    id: number;
    title: string;
    period_start: string;
    period_end: string;
    review_cadence: string;
    vision: string | null;
    mission: string | null;
    status: string;
    approved_by_name: string | null;
    approved_at: string | null;
    targets_locked?: boolean;
};

type StrategicPillarItem = {
    id: number;
    plan_id: number;
    name: string;
    perspective: string;
    perspective_label: string;
    weight_percent: number;
    owner_name: string | null;
    description: string | null;
    kpi_count: number;
    score_percent: number;
    rag_status: string;
    on_track_count: number;
    at_risk_count: number;
    off_track_count: number;
};

type StrategicKpiItem = {
    id: number;
    plan_id: number;
    pillar_id: number;
    pillar_name: string;
    department: string;
    department_label: string;
    title: string;
    unit: string;
    metric_source: string;
    metric_source_label: string;
    is_live_erp: boolean;
    baseline_value: number;
    target_value: number;
    current_value: number;
    effective_current_value: number;
    variance: number;
    achievement_percent: number;
    rag_status: string;
    weight_percent: number;
    owner_name: string | null;
    due_date: string | null;
    notes: string | null;
    last_checkin_period: string | null;
    last_checkin_at: string | null;
    last_corrective_action: string | null;
};

type DepartmentScoreItem = {
    department: string;
    department_label: string;
    kpi_count: number;
    score_percent: number;
    rag_status: string;
    on_track: number;
    at_risk: number;
    off_track: number;
};

type CheckinItem = {
    id: number;
    plan_id: number;
    kpi_id: number;
    kpi_title: string;
    department_label: string;
    unit: string;
    period_label: string;
    reported_value: number;
    rag_status: string;
    variance_commentary: string | null;
    corrective_action: string | null;
    action_due_date: string | null;
    submitted_by_name: string;
    created_at: string;
};

type AiBrief = {
    source: string;
    generated_at: string;
    executive_summary: string;
    top_wins: string[];
    critical_variances: string[];
    departmental_interventions: string[];
    board_recommendations: string[];
};

export type StrategyData = {
    plans: StrategicPlanItem[];
    active_plan: StrategicPlanItem | null;
    summary: {
        overall_score: number;
        overall_rag: string;
        pillar_count: number;
        pillar_weight_total: number;
        kpi_count: number;
        live_erp_kpis: number;
        on_track: number;
        at_risk: number;
        off_track: number;
        checkin_count: number;
    };
    live_metrics: Record<string, number>;
    pillars: StrategicPillarItem[];
    kpis: StrategicKpiItem[];
    department_scores: DepartmentScoreItem[];
    checkins: CheckinItem[];
    options: {
        departments: Record<string, string>;
        perspectives: Record<string, string>;
        metric_sources: Record<string, string>;
    };
    permissions: {
        can_manage: boolean;
        can_checkin: boolean;
        can_approve: boolean;
    };
    ai_configured: boolean;
};

const csrf = () =>
    (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)
        ?.content || "";

const ragBadge = (rag: string) => {
    if (rag === "on_track")
        return {
            label: "On Track",
            bg: "#d1fae5",
            color: "#065f46",
            icon: CheckCircle2,
        };
    if (rag === "at_risk")
        return {
            label: "At Risk",
            bg: "#fef3c7",
            color: "#92400e",
            icon: AlertTriangle,
        };
    if (rag === "off_track")
        return {
            label: "Off Track",
            bg: "#fee2e2",
            color: "#991b1b",
            icon: XCircle,
        };
    return {
        label: "Pending",
        bg: "#e2e8f0",
        color: "#475569",
        icon: Activity,
    };
};

export default function StrategyHub({
    initialData,
}: {
    initialData?: StrategyData;
}) {
    const [data, setData] = useState<StrategyData | null>(initialData ?? null);
    const [tab, setTab] = useState<
        "scorecard" | "kpis" | "checkins" | "governance"
    >("scorecard");
    const [deptFilter, setDeptFilter] = useState<string>("all");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [aiBrief, setAiBrief] = useState<AiBrief | null>(null);

    // Plan form state
    const [editingPlanId, setEditingPlanId] = useState<number | null>(null);
    const [planForm, setPlanForm] = useState({
        title: "",
        period_start: `${new Date().getFullYear()}-01-01`,
        period_end: `${new Date().getFullYear()}-12-31`,
        review_cadence: "quarterly",
        vision: "",
        mission: "",
    });

    // Pillar form state
    const [editingPillarId, setEditingPillarId] = useState<number | null>(null);
    const [pillarForm, setPillarForm] = useState({
        name: "",
        perspective: "financial",
        weight_percent: "25",
        owner_name: "",
        description: "",
    });

    // KPI form state
    const [editingKpiId, setEditingKpiId] = useState<number | null>(null);
    const [kpiForm, setKpiForm] = useState({
        pillar_id: "",
        department: "finance",
        title: "",
        unit: "USD",
        metric_source: "manual",
        baseline_value: "0",
        target_value: "",
        current_value: "0",
        weight_percent: "20",
        owner_name: "",
        due_date: "",
        notes: "",
    });

    // Check-in form state
    const [checkinForm, setCheckinForm] = useState({
        kpi_id: "",
        period_label: `${new Date().getFullYear()}-Q${Math.ceil((new Date().getMonth() + 1) / 3)}`,
        reported_value: "",
        variance_commentary: "",
        corrective_action: "",
        action_due_date: "",
    });

    const api = async (url: string, method = "GET", body?: any) => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fetch(url, {
                method,
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrf(),
                },
                body: body ? JSON.stringify(body) : undefined,
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg =
                    json.message ||
                    (json.errors
                        ? Object.values(json.errors).flat().join(" ")
                        : `Request failed (${res.status})`);
                setError(msg);
                return null;
            }
            return json;
        } catch (e: any) {
            setError(e?.message || "Network error");
            return null;
        } finally {
            setBusy(false);
        }
    };

    const loadPlan = async (planId?: number) => {
        const q = planId ? `?plan_id=${planId}` : "";
        const res = await api(`/strategy/data${q}`);
        if (res) {
            setData(res);
            setAiBrief(null);
        }
    };

    const submitPlan = async (e: React.FormEvent) => {
        e.preventDefault();
        const url = editingPlanId
            ? `/strategy/plans/${editingPlanId}`
            : "/strategy/plans";
        const method = editingPlanId ? "PATCH" : "POST";
        const res = await api(url, method, planForm);
        if (res?.dashboard) {
            setData(res.dashboard);
            setEditingPlanId(null);
            setPlanForm({
                title: "",
                period_start: `${new Date().getFullYear()}-01-01`,
                period_end: `${new Date().getFullYear()}-12-31`,
                review_cadence: "quarterly",
                vision: "",
                mission: "",
            });
            setNotice("Strategic plan saved.");
        }
    };

    const approvePlan = async (planId: number, status: string) => {
        const res = await api(`/strategy/plans/${planId}/approve`, "POST", {
            status,
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setNotice(
                `Strategic plan status updated to ${status.replace("_", " ").toUpperCase()}.`,
            );
        }
    };

    const deletePlan = async (planId: number) => {
        if (!confirm("Delete this Strategic Plan and all its pillars/KPIs?"))
            return;
        const res = await api(`/strategy/plans/${planId}`, "DELETE");
        if (res?.dashboard) {
            setData(res.dashboard);
            setNotice("Strategic plan deleted.");
        }
    };

    const submitPillar = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!data?.active_plan) return;
        const url = editingPillarId
            ? `/strategy/pillars/${editingPillarId}`
            : "/strategy/pillars";
        const method = editingPillarId ? "PATCH" : "POST";
        const res = await api(url, method, {
            ...pillarForm,
            plan_id: data.active_plan.id,
            weight_percent: Number(pillarForm.weight_percent),
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setEditingPillarId(null);
            setPillarForm({
                name: "",
                perspective: "financial",
                weight_percent: "25",
                owner_name: "",
                description: "",
            });
            setNotice("Strategic pillar saved.");
        }
    };

    const deletePillar = async (id: number) => {
        if (!confirm("Delete this Strategic Pillar and its KPIs?")) return;
        const res = await api(
            `/strategy/pillars/${id}?plan_id=${data?.active_plan?.id ?? ""}`,
            "DELETE",
        );
        if (res?.dashboard) {
            setData(res.dashboard);
            setNotice("Strategic pillar removed.");
        }
    };

    const submitKpi = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!data?.active_plan) return;
        const url = editingKpiId
            ? `/strategy/kpis/${editingKpiId}`
            : "/strategy/kpis";
        const method = editingKpiId ? "PATCH" : "POST";
        const res = await api(url, method, {
            ...kpiForm,
            plan_id: data.active_plan.id,
            pillar_id: Number(kpiForm.pillar_id || data.pillars[0]?.id),
            baseline_value: Number(kpiForm.baseline_value || 0),
            target_value: Number(kpiForm.target_value || 0),
            current_value: Number(kpiForm.current_value || 0),
            weight_percent: Number(kpiForm.weight_percent || 10),
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setEditingKpiId(null);
            setKpiForm({
                pillar_id: String(data.pillars[0]?.id ?? ""),
                department: "finance",
                title: "",
                unit: "USD",
                metric_source: "manual",
                baseline_value: "0",
                target_value: "",
                current_value: "0",
                weight_percent: "20",
                owner_name: "",
                due_date: "",
                notes: "",
            });
            setNotice("KPI target saved and reconciled.");
        }
    };

    const deleteKpi = async (id: number) => {
        if (!confirm("Delete this KPI?")) return;
        const res = await api(
            `/strategy/kpis/${id}?plan_id=${data?.active_plan?.id ?? ""}`,
            "DELETE",
        );
        if (res?.dashboard) {
            setData(res.dashboard);
            setNotice("KPI deleted.");
        }
    };

    const submitCheckin = async (e: React.FormEvent) => {
        e.preventDefault();
        const kpiId = Number(checkinForm.kpi_id || data?.kpis[0]?.id);
        if (!kpiId) return;
        const res = await api("/strategy/checkins", "POST", {
            ...checkinForm,
            kpi_id: kpiId,
            reported_value:
                checkinForm.reported_value !== ""
                    ? Number(checkinForm.reported_value)
                    : 0,
        });
        if (res?.dashboard) {
            setData(res.dashboard);
            setCheckinForm({
                ...checkinForm,
                reported_value: "",
                variance_commentary: "",
                corrective_action: "",
                action_due_date: "",
            });
            setNotice("Departmental check-in recorded.");
        }
    };

    const generateBrief = async () => {
        if (!data?.active_plan) return;
        const res = await api(
            `/strategy/plans/${data.active_plan.id}/ai-brief`,
            "POST",
        );
        if (res) setAiBrief(res);
    };

    if (!data) {
        return (
            <section className="panel">
                <p className="muted">Loading Strategy &amp; Balanced Scorecard…</p>
            </section>
        );
    }

    const active = data.active_plan;
    const perms = data.permissions;
    const canEditTargets =
        perms.can_manage && (!active?.targets_locked || perms.can_approve);
    const filteredKpis =
        deptFilter === "all"
            ? data.kpis
            : data.kpis.filter((k) => k.department === deptFilter);

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
            {/* Top Bar: Plan Selector & Executive Actions */}
            <section
                className="panel"
                style={{
                    display: "flex",
                    flexWrap: "wrap",
                    justifyContent: "space-between",
                    alignItems: "center",
                    gap: "0.75rem",
                }}
            >
                <div style={{ display: "flex", alignItems: "center", gap: "0.75rem", flexWrap: "wrap" }}>
                    <Target size={22} />
                    <div>
                        <strong style={{ fontSize: "1.05rem" }}>
                            {active ? active.title : "No Strategic Plan Yet"}
                        </strong>
                        <div className="muted" style={{ fontSize: "0.85rem" }}>
                            {active ? (
                                <>
                                    {active.period_start} → {active.period_end} ·{" "}
                                    {active.review_cadence.replace("_", "-")} review ·{" "}
                                    <span
                                        style={{
                                            fontWeight: 600,
                                            color: active.targets_locked
                                                ? "#065f46"
                                                : "#b45309",
                                        }}
                                    >
                                        {active.status.replace("_", " ").toUpperCase()}
                                    </span>
                                    {active.targets_locked && (
                                        <span style={{ marginLeft: 6 }}>
                                            <Lock
                                                size={12}
                                                style={{ display: "inline", verticalAlign: "middle" }}
                                            />{" "}
                                            Board Target Lock Active
                                        </span>
                                    )}
                                </>
                            ) : (
                                "Create your annual Strategic Plan in the Plans & Board Governance tab."
                            )}
                        </div>
                    </div>
                </div>

                <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap", alignItems: "center" }}>
                    {data.plans.length > 0 && (
                        <select
                            value={active?.id ?? ""}
                            onChange={(e) => loadPlan(Number(e.target.value))}
                            style={{ padding: "0.45rem 0.65rem", borderRadius: 6 }}
                        >
                            {data.plans.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.title} ({p.status.replace("_", " ")})
                                </option>
                            ))}
                        </select>
                    )}
                    <button
                        className="secondary"
                        disabled={busy}
                        onClick={() => loadPlan(active?.id)}
                    >
                        <RefreshCw size={15} /> Reconcile ERP
                    </button>
                    {active && (
                        <>
                            <button
                                className="secondary"
                                disabled={busy}
                                onClick={generateBrief}
                            >
                                <Sparkles size={15} /> AI Executive Brief
                            </button>
                            <a
                                className="secondary"
                                href={`/strategy/plans/${active.id}/board-scorecard`}
                                target="_blank"
                                rel="noreferrer"
                                style={{
                                    display: "inline-flex",
                                    alignItems: "center",
                                    gap: 6,
                                    textDecoration: "none",
                                    padding: "0.5rem 0.85rem",
                                    borderRadius: 8,
                                }}
                            >
                                <Printer size={15} /> Board Scorecard PDF
                            </a>
                        </>
                    )}
                </div>
            </section>

            {error && (
                <div className="notice error" role="alert">
                    {error}
                </div>
            )}
            {notice && <div className="notice success">{notice}</div>}

            {/* AI Executive Brief Card */}
            {aiBrief && (
                <section
                    className="panel"
                    style={{
                        borderLeft: "4px solid #065f46",
                        background: "var(--surface-alt, #f8fafc)",
                    }}
                >
                    <div
                        style={{
                            display: "flex",
                            justifyContent: "space-between",
                            alignItems: "center",
                            marginBottom: "0.5rem",
                        }}
                    >
                        <strong style={{ display: "flex", alignItems: "center", gap: 6 }}>
                            <Sparkles size={16} /> Board Strategy Review Brief ({aiBrief.source})
                        </strong>
                        <button
                            className="secondary"
                            onClick={() => setAiBrief(null)}
                        >
                            Dismiss
                        </button>
                    </div>
                    <p style={{ marginBottom: "0.75rem" }}>{aiBrief.executive_summary}</p>
                    <div
                        style={{
                            display: "grid",
                            gridTemplateColumns: "repeat(auto-fit, minmax(220px, 1fr))",
                            gap: "0.75rem",
                        }}
                    >
                        <div>
                            <strong>Top Wins</strong>
                            <ul>
                                {aiBrief.top_wins.map((w, i) => (
                                    <li key={i}>{w}</li>
                                ))}
                            </ul>
                        </div>
                        <div>
                            <strong>Critical Variances</strong>
                            <ul>
                                {aiBrief.critical_variances.map((v, i) => (
                                    <li key={i}>{v}</li>
                                ))}
                            </ul>
                        </div>
                        <div>
                            <strong>Departmental Interventions</strong>
                            <ul>
                                {aiBrief.departmental_interventions.map((d, i) => (
                                    <li key={i}>{d}</li>
                                ))}
                            </ul>
                        </div>
                        <div>
                            <strong>Board Recommendations</strong>
                            <ul>
                                {aiBrief.board_recommendations.map((r, i) => (
                                    <li key={i}>{r}</li>
                                ))}
                            </ul>
                        </div>
                    </div>
                </section>
            )}

            {/* KPI Summary Cards */}
            <div className="stats-grid">
                <section className="stat-card">
                    <div>
                        <span>Overall Execution Score</span>
                        <Target size={18} />
                    </div>
                    <strong>{data.summary.overall_score}%</strong>
                    <small>
                        Weighted across {data.summary.pillar_count} pillars (
                        {data.summary.pillar_weight_total}% weight)
                    </small>
                </section>
                <section className="stat-card">
                    <div>
                        <span>On Track (≥80%)</span>
                        <CheckCircle2 size={18} />
                    </div>
                    <strong>
                        {data.summary.on_track} / {data.summary.kpi_count}
                    </strong>
                    <small>Meeting strategic targets</small>
                </section>
                <section className="stat-card">
                    <div>
                        <span>At Risk / Off Track</span>
                        <AlertTriangle size={18} />
                    </div>
                    <strong>
                        {data.summary.at_risk} / {data.summary.off_track}
                    </strong>
                    <small>Require ExCo attention</small>
                </section>
                <section className="stat-card">
                    <div>
                        <span>Live ERP Reconciled</span>
                        <ShieldCheck size={18} />
                    </div>
                    <strong>{data.summary.live_erp_kpis} KPIs</strong>
                    <small>
                        GL Rev: ${data.live_metrics.gl_revenue?.toLocaleString() ?? 0} ·
                        Compliance: {data.live_metrics.compliance_score ?? 100}%
                    </small>
                </section>
            </div>

            {/* Navigation Tabs */}
            <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap" }}>
                {(
                    [
                        ["scorecard", "1. Executive Scorecard & Pillars"],
                        ["kpis", "2. Departmental KPIs & ERP Reconciliation"],
                        ["checkins", "3. Periodic Check-Ins & Actions"],
                        ["governance", "4. Plans & Board Governance"],
                    ] as const
                ).map(([key, label]) => (
                    <button
                        key={key}
                        className={tab === key ? "primary" : "secondary"}
                        onClick={() => setTab(key)}
                    >
                        {label}
                    </button>
                ))}
            </div>

            {/* TAB 1: SCORECARD & PILLARS */}
            {tab === "scorecard" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    {active && (active.vision || active.mission) && (
                        <section className="panel">
                            {active.vision && (
                                <p>
                                    <strong>Vision:</strong> {active.vision}
                                </p>
                            )}
                            {active.mission && (
                                <p style={{ marginTop: "0.35rem" }}>
                                    <strong>Mission:</strong> {active.mission}
                                </p>
                            )}
                        </section>
                    )}

                    <section className="panel">
                        <div className="section-heading">
                            <h2>Balanced Scorecard Pillars</h2>
                            <span className="soft-badge">
                                Total Weight: {data.summary.pillar_weight_total}%
                            </span>
                        </div>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Pillar</th>
                                        <th>Perspective</th>
                                        <th>Executive Owner</th>
                                        <th>Weight</th>
                                        <th>KPIs (G/A/R)</th>
                                        <th>Score</th>
                                        <th>Status</th>
                                        {canEditTargets && <th />}
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.pillars.length === 0 ? (
                                        <tr>
                                            <td colSpan={8} className="muted">
                                                No strategic pillars added yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        data.pillars.map((p) => {
                                            const b = ragBadge(p.rag_status);
                                            return (
                                                <tr key={p.id}>
                                                    <td>
                                                        <strong>{p.name}</strong>
                                                        {p.description && (
                                                            <small style={{ display: "block" }}>
                                                                {p.description}
                                                            </small>
                                                        )}
                                                    </td>
                                                    <td>{p.perspective_label}</td>
                                                    <td>{p.owner_name || "—"}</td>
                                                    <td>{p.weight_percent}%</td>
                                                    <td>
                                                        {p.kpi_count} ({p.on_track_count}/
                                                        {p.at_risk_count}/{p.off_track_count})
                                                    </td>
                                                    <td>
                                                        <strong>{p.score_percent}%</strong>
                                                    </td>
                                                    <td>
                                                        <span
                                                            className="soft-badge"
                                                            style={{
                                                                background: b.bg,
                                                                color: b.color,
                                                            }}
                                                        >
                                                            {b.label}
                                                        </span>
                                                    </td>
                                                    {canEditTargets && (
                                                        <td style={{ whiteSpace: "nowrap" }}>
                                                            <button
                                                                className="secondary"
                                                                onClick={() => {
                                                                    setEditingPillarId(p.id);
                                                                    setPillarForm({
                                                                        name: p.name,
                                                                        perspective: p.perspective,
                                                                        weight_percent: String(
                                                                            p.weight_percent,
                                                                        ),
                                                                        owner_name: p.owner_name || "",
                                                                        description:
                                                                            p.description || "",
                                                                    });
                                                                }}
                                                            >
                                                                <Edit3 size={14} />
                                                            </button>{" "}
                                                            <button
                                                                className="secondary"
                                                                onClick={() => deletePillar(p.id)}
                                                            >
                                                                <Trash2 size={14} />
                                                            </button>
                                                        </td>
                                                    )}
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {active && canEditTargets && (
                            <form
                                onSubmit={submitPillar}
                                style={{
                                    marginTop: "1rem",
                                    display: "grid",
                                    gridTemplateColumns:
                                        "repeat(auto-fit, minmax(180px, 1fr))",
                                    gap: "0.75rem",
                                    alignItems: "end",
                                }}
                            >
                                <label className="field">
                                    Pillar Name
                                    <input
                                        required
                                        value={pillarForm.name}
                                        onChange={(e) =>
                                            setPillarForm({
                                                ...pillarForm,
                                                name: e.target.value,
                                            })
                                        }
                                        placeholder="e.g. Revenue & Margin Growth"
                                    />
                                </label>
                                <label className="field">
                                    Perspective
                                    <select
                                        value={pillarForm.perspective}
                                        onChange={(e) =>
                                            setPillarForm({
                                                ...pillarForm,
                                                perspective: e.target.value,
                                            })
                                        }
                                    >
                                        {Object.entries(data.options.perspectives).map(
                                            ([k, v]) => (
                                                <option key={k} value={k}>
                                                    {v}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                </label>
                                <label className="field">
                                    Weight (%)
                                    <input
                                        type="number"
                                        step="0.5"
                                        min="0"
                                        max="100"
                                        required
                                        value={pillarForm.weight_percent}
                                        onChange={(e) =>
                                            setPillarForm({
                                                ...pillarForm,
                                                weight_percent: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <label className="field">
                                    Executive Owner
                                    <input
                                        value={pillarForm.owner_name}
                                        onChange={(e) =>
                                            setPillarForm({
                                                ...pillarForm,
                                                owner_name: e.target.value,
                                            })
                                        }
                                        placeholder="e.g. Finance Director"
                                    />
                                </label>
                                <div style={{ display: "flex", gap: 6 }}>
                                    <button
                                        className="primary"
                                        type="submit"
                                        disabled={busy}
                                    >
                                        <Plus size={15} />{" "}
                                        {editingPillarId ? "Update Pillar" : "Add Pillar"}
                                    </button>
                                    {editingPillarId && (
                                        <button
                                            type="button"
                                            className="secondary"
                                            onClick={() => setEditingPillarId(null)}
                                        >
                                            Cancel
                                        </button>
                                    )}
                                </div>
                            </form>
                        )}
                    </section>

                    <section className="panel">
                        <h2>Departmental Accountability Scorecard</h2>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Department</th>
                                        <th>KPIs</th>
                                        <th>On Track</th>
                                        <th>At Risk</th>
                                        <th>Off Track</th>
                                        <th>Department Score</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.department_scores.length === 0 ? (
                                        <tr>
                                            <td colSpan={7} className="muted">
                                                Assign KPIs to departments to populate the
                                                departmental scorecard.
                                            </td>
                                        </tr>
                                    ) : (
                                        data.department_scores.map((d) => {
                                            const b = ragBadge(d.rag_status);
                                            return (
                                                <tr key={d.department}>
                                                    <td>
                                                        <strong>{d.department_label}</strong>
                                                    </td>
                                                    <td>{d.kpi_count}</td>
                                                    <td>{d.on_track}</td>
                                                    <td>{d.at_risk}</td>
                                                    <td>{d.off_track}</td>
                                                    <td>
                                                        <strong>{d.score_percent}%</strong>
                                                    </td>
                                                    <td>
                                                        <span
                                                            className="soft-badge"
                                                            style={{
                                                                background: b.bg,
                                                                color: b.color,
                                                            }}
                                                        >
                                                            {b.label}
                                                        </span>
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {/* TAB 2: DEPARTMENTAL KPIS & LIVE ERP RECONCILIATION */}
            {tab === "kpis" && (
                <section className="panel">
                    <div className="section-heading">
                        <h2>Departmental KPIs &amp; Live ERP Reconciliation</h2>
                        <select
                            value={deptFilter}
                            onChange={(e) => setDeptFilter(e.target.value)}
                            style={{ padding: "0.4rem 0.65rem", borderRadius: 6 }}
                        >
                            <option value="all">All Departments</option>
                            {Object.entries(data.options.departments).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>KPI / Strategic Target</th>
                                    <th>Department</th>
                                    <th>Data Source</th>
                                    <th>Target</th>
                                    <th>Live Actual</th>
                                    <th>Achieved</th>
                                    <th>Status</th>
                                    {canEditTargets && <th />}
                                </tr>
                            </thead>
                            <tbody>
                                {filteredKpis.length === 0 ? (
                                    <tr>
                                        <td colSpan={8} className="muted">
                                            No KPIs defined for this filter yet.
                                        </td>
                                    </tr>
                                ) : (
                                    filteredKpis.map((k) => {
                                        const b = ragBadge(k.rag_status);
                                        return (
                                            <tr key={k.id}>
                                                <td>
                                                    <strong>{k.title}</strong>
                                                    <small style={{ display: "block" }}>
                                                        {k.pillar_name} · Weight {k.weight_percent}%
                                                        {k.owner_name ? ` · ${k.owner_name}` : ""}
                                                    </small>
                                                </td>
                                                <td>{k.department_label}</td>
                                                <td>
                                                    <span className="soft-badge">
                                                        {k.is_live_erp
                                                            ? "Live ERP"
                                                            : "Manual"}
                                                    </span>
                                                </td>
                                                <td>
                                                    {k.target_value.toLocaleString()} {k.unit}
                                                </td>
                                                <td>
                                                    <strong>
                                                        {k.effective_current_value.toLocaleString()}{" "}
                                                        {k.unit}
                                                    </strong>
                                                </td>
                                                <td>
                                                    <strong>{k.achievement_percent}%</strong>
                                                </td>
                                                <td>
                                                    <span
                                                        className="soft-badge"
                                                        style={{
                                                            background: b.bg,
                                                            color: b.color,
                                                        }}
                                                    >
                                                        {b.label}
                                                    </span>
                                                </td>
                                                {canEditTargets && (
                                                    <td style={{ whiteSpace: "nowrap" }}>
                                                        <button
                                                            className="secondary"
                                                            onClick={() => {
                                                                setEditingKpiId(k.id);
                                                                setKpiForm({
                                                                    pillar_id: String(k.pillar_id),
                                                                    department: k.department,
                                                                    title: k.title,
                                                                    unit: k.unit,
                                                                    metric_source: k.metric_source,
                                                                    baseline_value: String(
                                                                        k.baseline_value,
                                                                    ),
                                                                    target_value: String(
                                                                        k.target_value,
                                                                    ),
                                                                    current_value: String(
                                                                        k.current_value,
                                                                    ),
                                                                    weight_percent: String(
                                                                        k.weight_percent,
                                                                    ),
                                                                    owner_name: k.owner_name || "",
                                                                    due_date: k.due_date || "",
                                                                    notes: k.notes || "",
                                                                });
                                                            }}
                                                        >
                                                            <Edit3 size={14} />
                                                        </button>{" "}
                                                        <button
                                                            className="secondary"
                                                            onClick={() => deleteKpi(k.id)}
                                                        >
                                                            <Trash2 size={14} />
                                                        </button>
                                                    </td>
                                                )}
                                            </tr>
                                        );
                                    })
                                )}
                            </tbody>
                        </table>
                    </div>

                    {active && data.pillars.length > 0 && canEditTargets && (
                        <form
                            onSubmit={submitKpi}
                            style={{
                                marginTop: "1.25rem",
                                paddingTop: "1rem",
                                borderTop: "1px solid var(--border, #e2e8f0)",
                                display: "grid",
                                gridTemplateColumns:
                                    "repeat(auto-fit, minmax(180px, 1fr))",
                                gap: "0.75rem",
                                alignItems: "end",
                            }}
                        >
                            <label className="field">
                                Strategic Pillar
                                <select
                                    value={kpiForm.pillar_id || String(data.pillars[0]?.id ?? "")}
                                    onChange={(e) =>
                                        setKpiForm({ ...kpiForm, pillar_id: e.target.value })
                                    }
                                >
                                    {data.pillars.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="field">
                                Department
                                <select
                                    value={kpiForm.department}
                                    onChange={(e) =>
                                        setKpiForm({ ...kpiForm, department: e.target.value })
                                    }
                                >
                                    {Object.entries(data.options.departments).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="field">
                                KPI / Objective Title
                                <input
                                    required
                                    value={kpiForm.title}
                                    onChange={(e) =>
                                        setKpiForm({ ...kpiForm, title: e.target.value })
                                    }
                                    placeholder="e.g. Annual Posted Revenue"
                                />
                            </label>
                            <label className="field">
                                Metric Source (ERP Link)
                                <select
                                    value={kpiForm.metric_source}
                                    onChange={(e) =>
                                        setKpiForm({
                                            ...kpiForm,
                                            metric_source: e.target.value,
                                        })
                                    }
                                >
                                    {Object.entries(data.options.metric_sources).map(
                                        ([k, v]) => (
                                            <option key={k} value={k}>
                                                {v}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            <label className="field">
                                Target Value
                                <input
                                    type="number"
                                    step="0.01"
                                    required
                                    value={kpiForm.target_value}
                                    onChange={(e) =>
                                        setKpiForm({
                                            ...kpiForm,
                                            target_value: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label className="field">
                                Unit
                                <input
                                    value={kpiForm.unit}
                                    onChange={(e) =>
                                        setKpiForm({ ...kpiForm, unit: e.target.value })
                                    }
                                    placeholder="USD / % / count"
                                />
                            </label>
                            <label className="field">
                                Weight (%)
                                <input
                                    type="number"
                                    step="0.5"
                                    min="0"
                                    max="100"
                                    value={kpiForm.weight_percent}
                                    onChange={(e) =>
                                        setKpiForm({
                                            ...kpiForm,
                                            weight_percent: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label className="field">
                                HoD / Owner
                                <input
                                    value={kpiForm.owner_name}
                                    onChange={(e) =>
                                        setKpiForm({ ...kpiForm, owner_name: e.target.value })
                                    }
                                />
                            </label>
                            <div style={{ display: "flex", gap: 6 }}>
                                <button className="primary" type="submit" disabled={busy}>
                                    <Plus size={15} />{" "}
                                    {editingKpiId ? "Update KPI" : "Add KPI"}
                                </button>
                                {editingKpiId && (
                                    <button
                                        type="button"
                                        className="secondary"
                                        onClick={() => setEditingKpiId(null)}
                                    >
                                        Cancel
                                    </button>
                                )}
                            </div>
                        </form>
                    )}

                    {active?.targets_locked && !perms.can_approve && (
                        <div className="notice" style={{ marginTop: "1rem" }}>
                            <Lock size={14} style={{ display: "inline", marginRight: 6 }} />
                            This plan is Board-Approved. Approved KPI targets are locked — submit
                            periodic progress and corrective actions in the{" "}
                            <strong>Periodic Check-Ins</strong> tab.
                        </div>
                    )}
                </section>
            )}

            {/* TAB 3: PERIODIC CHECK-INS & CORRECTIVE ACTIONS */}
            {tab === "checkins" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    {perms.can_checkin && data.kpis.length > 0 && (
                        <section className="panel">
                            <h2>Submit Departmental Check-In</h2>
                            <p className="muted">
                                Report periodic progress, variance commentary, and corrective
                                action plans. Live ERP KPIs automatically pull the latest
                                verified ERP figure.
                            </p>
                            <form
                                onSubmit={submitCheckin}
                                style={{
                                    display: "grid",
                                    gridTemplateColumns:
                                        "repeat(auto-fit, minmax(200px, 1fr))",
                                    gap: "0.75rem",
                                    marginTop: "0.75rem",
                                }}
                            >
                                <label className="field">
                                    KPI
                                    <select
                                        value={
                                            checkinForm.kpi_id || String(data.kpis[0]?.id ?? "")
                                        }
                                        onChange={(e) =>
                                            setCheckinForm({
                                                ...checkinForm,
                                                kpi_id: e.target.value,
                                            })
                                        }
                                    >
                                        {data.kpis.map((k) => (
                                            <option key={k.id} value={k.id}>
                                                [{k.department_label}] {k.title} (
                                                {k.is_live_erp ? "Live ERP" : "Manual"})
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="field">
                                    Review Period
                                    <input
                                        required
                                        value={checkinForm.period_label}
                                        onChange={(e) =>
                                            setCheckinForm({
                                                ...checkinForm,
                                                period_label: e.target.value,
                                            })
                                        }
                                        placeholder="e.g. 2026-Q4"
                                    />
                                </label>
                                <label className="field">
                                    Reported Value (Manual KPIs)
                                    <input
                                        type="number"
                                        step="0.01"
                                        value={checkinForm.reported_value}
                                        onChange={(e) =>
                                            setCheckinForm({
                                                ...checkinForm,
                                                reported_value: e.target.value,
                                            })
                                        }
                                        placeholder="Auto-pulled for Live ERP KPIs"
                                    />
                                </label>
                                <label className="field">
                                    Action Due Date
                                    <input
                                        type="date"
                                        value={checkinForm.action_due_date}
                                        onChange={(e) =>
                                            setCheckinForm({
                                                ...checkinForm,
                                                action_due_date: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <label className="field" style={{ gridColumn: "1 / -1" }}>
                                    Variance Commentary
                                    <textarea
                                        rows={2}
                                        value={checkinForm.variance_commentary}
                                        onChange={(e) =>
                                            setCheckinForm({
                                                ...checkinForm,
                                                variance_commentary: e.target.value,
                                            })
                                        }
                                        placeholder="Explain why performance is ahead of or behind target…"
                                    />
                                </label>
                                <label className="field" style={{ gridColumn: "1 / -1" }}>
                                    Corrective Action Plan
                                    <textarea
                                        rows={2}
                                        value={checkinForm.corrective_action}
                                        onChange={(e) =>
                                            setCheckinForm({
                                                ...checkinForm,
                                                corrective_action: e.target.value,
                                            })
                                        }
                                        placeholder="Specific intervention, owner, and recovery milestone…"
                                    />
                                </label>
                                <div>
                                    <button
                                        className="primary"
                                        type="submit"
                                        disabled={busy}
                                    >
                                        Record Check-In
                                    </button>
                                </div>
                            </form>
                        </section>
                    )}

                    <section className="panel">
                        <h2>Check-In Audit Trail &amp; Corrective Actions</h2>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Period</th>
                                        <th>KPI &amp; Department</th>
                                        <th>Reported Value</th>
                                        <th>RAG</th>
                                        <th>Variance &amp; Corrective Action</th>
                                        <th>Submitted By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.checkins.length === 0 ? (
                                        <tr>
                                            <td colSpan={6} className="muted">
                                                No periodic check-ins recorded yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        data.checkins.map((c) => {
                                            const b = ragBadge(c.rag_status);
                                            return (
                                                <tr key={c.id}>
                                                    <td>
                                                        <strong>{c.period_label}</strong>
                                                        <small style={{ display: "block" }}>
                                                            {c.created_at}
                                                        </small>
                                                    </td>
                                                    <td>
                                                        <strong>{c.kpi_title}</strong>
                                                        <small style={{ display: "block" }}>
                                                            {c.department_label}
                                                        </small>
                                                    </td>
                                                    <td>
                                                        {c.reported_value.toLocaleString()} {c.unit}
                                                    </td>
                                                    <td>
                                                        <span
                                                            className="soft-badge"
                                                            style={{
                                                                background: b.bg,
                                                                color: b.color,
                                                            }}
                                                        >
                                                            {b.label}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        {c.variance_commentary && (
                                                            <div>{c.variance_commentary}</div>
                                                        )}
                                                        {c.corrective_action && (
                                                            <small style={{ color: "#065f46" }}>
                                                                Action: {c.corrective_action}
                                                                {c.action_due_date
                                                                    ? ` (Due ${c.action_due_date})`
                                                                    : ""}
                                                            </small>
                                                        )}
                                                    </td>
                                                    <td>{c.submitted_by_name}</td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {/* TAB 4: PLANS & BOARD GOVERNANCE */}
            {tab === "governance" && (
                <div style={{ display: "flex", flexDirection: "column", gap: "1rem" }}>
                    <section className="panel">
                        <h2>Strategic Plans &amp; Board Target Lock</h2>
                        <p className="muted">
                            Draft strategic plans during executive retreats, then Board-Approve
                            to lock targets against mid-year tampering.
                        </p>
                        <div className="table-wrap" style={{ marginTop: "0.75rem" }}>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Strategic Plan</th>
                                        <th>Period</th>
                                        <th>Cadence</th>
                                        <th>Status</th>
                                        <th>Board Approval</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.plans.length === 0 ? (
                                        <tr>
                                            <td colSpan={6} className="muted">
                                                No strategic plans created yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        data.plans.map((pl) => (
                                            <tr key={pl.id}>
                                                <td>
                                                    <strong>{pl.title}</strong>
                                                </td>
                                                <td>
                                                    {pl.period_start} → {pl.period_end}
                                                </td>
                                                <td>{pl.review_cadence.replace("_", "-")}</td>
                                                <td>
                                                    <span className="soft-badge">
                                                        {pl.status.replace("_", " ").toUpperCase()}
                                                    </span>
                                                </td>
                                                <td>
                                                    {pl.approved_by_name
                                                        ? `${pl.approved_by_name} (${pl.approved_at})`
                                                        : "Pending"}
                                                </td>
                                                <td style={{ whiteSpace: "nowrap" }}>
                                                    <button
                                                        className="secondary"
                                                        onClick={() => loadPlan(pl.id)}
                                                    >
                                                        Open
                                                    </button>{" "}
                                                    {perms.can_approve &&
                                                        pl.status === "draft" && (
                                                            <button
                                                                className="primary"
                                                                onClick={() =>
                                                                    approvePlan(
                                                                        pl.id,
                                                                        "board_approved",
                                                                    )
                                                                }
                                                            >
                                                                <Lock size={14} /> Board Approve
                                                                &amp; Lock
                                                            </button>
                                                        )}{" "}
                                                    {perms.can_approve &&
                                                        pl.status === "board_approved" && (
                                                            <button
                                                                className="secondary"
                                                                onClick={() =>
                                                                    approvePlan(pl.id, "active")
                                                                }
                                                            >
                                                                Set Active
                                                            </button>
                                                        )}{" "}
                                                    {perms.can_approve &&
                                                        pl.status !== "draft" && (
                                                            <button
                                                                className="secondary"
                                                                onClick={() =>
                                                                    approvePlan(pl.id, "draft")
                                                                }
                                                            >
                                                                <Unlock size={14} /> Unlock
                                                            </button>
                                                        )}{" "}
                                                    {perms.can_manage &&
                                                        (pl.status === "draft" ||
                                                            perms.can_approve) && (
                                                            <button
                                                                className="secondary"
                                                                onClick={() => deletePlan(pl.id)}
                                                            >
                                                                <Trash2 size={14} />
                                                            </button>
                                                        )}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    {perms.can_manage && (
                        <section className="panel">
                            <h2>
                                {editingPlanId
                                    ? "Edit Strategic Plan"
                                    : "Create New Strategic Plan"}
                            </h2>
                            <form
                                onSubmit={submitPlan}
                                style={{
                                    display: "grid",
                                    gridTemplateColumns:
                                        "repeat(auto-fit, minmax(200px, 1fr))",
                                    gap: "0.75rem",
                                    marginTop: "0.75rem",
                                }}
                            >
                                <label className="field">
                                    Plan Title
                                    <input
                                        required
                                        value={planForm.title}
                                        onChange={(e) =>
                                            setPlanForm({
                                                ...planForm,
                                                title: e.target.value,
                                            })
                                        }
                                        placeholder="e.g. FY2027 Strategic Plan"
                                    />
                                </label>
                                <label className="field">
                                    Period Start
                                    <input
                                        type="date"
                                        required
                                        value={planForm.period_start}
                                        onChange={(e) =>
                                            setPlanForm({
                                                ...planForm,
                                                period_start: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <label className="field">
                                    Period End
                                    <input
                                        type="date"
                                        required
                                        value={planForm.period_end}
                                        onChange={(e) =>
                                            setPlanForm({
                                                ...planForm,
                                                period_end: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <label className="field">
                                    Review Cadence
                                    <select
                                        value={planForm.review_cadence}
                                        onChange={(e) =>
                                            setPlanForm({
                                                ...planForm,
                                                review_cadence: e.target.value,
                                            })
                                        }
                                    >
                                        <option value="monthly">Monthly</option>
                                        <option value="quarterly">Quarterly</option>
                                        <option value="semi_annual">Semi-Annual</option>
                                    </select>
                                </label>
                                <label className="field" style={{ gridColumn: "1 / -1" }}>
                                    Vision Statement
                                    <textarea
                                        rows={2}
                                        value={planForm.vision}
                                        onChange={(e) =>
                                            setPlanForm({
                                                ...planForm,
                                                vision: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <label className="field" style={{ gridColumn: "1 / -1" }}>
                                    Mission Statement
                                    <textarea
                                        rows={2}
                                        value={planForm.mission}
                                        onChange={(e) =>
                                            setPlanForm({
                                                ...planForm,
                                                mission: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <div>
                                    <button
                                        className="primary"
                                        type="submit"
                                        disabled={busy}
                                    >
                                        <Plus size={15} />{" "}
                                        {editingPlanId ? "Update Plan" : "Create Plan"}
                                    </button>
                                </div>
                            </form>
                        </section>
                    )}
                </div>
            )}
        </div>
    );
}
