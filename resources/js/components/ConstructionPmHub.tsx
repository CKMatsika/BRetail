import React, { useMemo, useState } from "react";
import { AlertTriangle, CalendarRange, ClipboardCheck, HardHat, KeyRound, Printer, RefreshCw, ShieldAlert, Sparkles } from "lucide-react";

export type ConstructionPmData = {
    currency: string;
    projects: Array<{ id: number; code: string; name: string; status: string }>;
    active_project_id: number | null;
    units: Array<{ id: number; code: string; name: string }>;
    gantt_tasks: Array<{
        id: number;
        wbs_code: string | null;
        title: string;
        phase: string;
        planned_start: string;
        planned_end: string;
        progress_percent: number;
        is_critical: boolean;
        assigned_to: string | null;
        delay_reason: string | null;
        eot_days_claimed: number;
        status: string;
        duration_days: number;
        is_delayed: boolean;
        slippage_days: number;
    }>;
    delay_prompts: Array<{ task_id: number; wbs_code: string | null; title: string; phase: string; is_critical: boolean; slippage_days: number; delay_reason: string | null; eot_days_claimed: number; prompt: string }>;
    risks: Array<{ id: number; title: string; category: string; likelihood: number; impact: number; score: number; cost_exposure: string | number; schedule_impact_days: number; mitigation_plan: string | null; owner_name: string | null; status: string }>;
    qaqc_certificates: Array<{ id: number; certificate_number: string; stage_name: string; inspection_type: string; inspection_date: string; inspector_name: string; result: string; signed_by: string | null }>;
    sheq_records: Array<{ id: number; record_type: string; reference: string | null; title: string; record_date: string; conducted_by: string; attendees_count: number; hazards_identified: string | null; control_measures: string | null; severity: string; nssa_reportable: boolean; status: string }>;
    handovers: Array<{ id: number; certificate_number: string; handover_type: string; handover_date: string; dlp_months: number; dlp_end_date: string | null; retention_release_amount: string | number; snag_items: Array<{ description: string; status: string }> | null; status: string }>;
    ai_configured: boolean;
};

function csrf(): string {
    return (
        document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") ??
        decodeURIComponent(document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="))?.split("=")[1] ?? "")
    );
}

async function apiJson(url: string, method = "GET", body?: any) {
    const headers: Record<string, string> = { Accept: "application/json", "X-XSRF-TOKEN": csrf() };
    if (body !== undefined) headers["Content-Type"] = "application/json";
    const res = await fetch(url, { method, headers, credentials: "same-origin", body: body !== undefined ? JSON.stringify(body) : undefined });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(json.message || Object.values(json.errors || {}).flat().join(" ") || `Request failed (${res.status})`);
    return json;
}

const fmt = (n: number | string | null | undefined) => Number(n ?? 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function ConstructionPmHub({ initialData, canManage }: { initialData?: ConstructionPmData | null; canManage: boolean }) {
    const [data, setData] = useState<ConstructionPmData | null>(initialData ?? null);
    const [tab, setTab] = useState<"gantt" | "risks" | "qaqc" | "sheq" | "handover">("gantt");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [aiAdvisory, setAiAdvisory] = useState<string | null>(null);
    const today = new Date().toISOString().slice(0, 10);

    const [taskForm, setTaskForm] = useState({ wbs_code: "", title: "", phase: "Substructure", planned_start: today, planned_end: today, progress_percent: "0", is_critical: false, assigned_to: "" });
    const [riskForm, setRiskForm] = useState({ title: "", category: "schedule", likelihood: "3", impact: "4", cost_exposure: "0", schedule_impact_days: "7", mitigation_plan: "", owner_name: "" });
    const [qaForm, setQaForm] = useState({ stage_name: "", inspection_type: "stage_inspection", inspection_date: today, inspector_name: "", result: "pass", signed_by: "", notes: "" });
    const [sheqForm, setSheqForm] = useState({ record_type: "hira_meeting", title: "", record_date: today, conducted_by: "", attendees_count: "12", hazards_identified: "", control_measures: "", severity: "medium", nssa_reportable: false });
    const [hoForm, setHoForm] = useState({ handover_type: "practical_completion", handover_date: today, dlp_months: "12", retention_release_amount: "0", client_representative: "", snag_text: "" });

    const reload = async (projectId?: number | null) => {
        const pid = projectId ?? data?.active_project_id;
        setBusy(true);
        setError(null);
        try {
            const fresh = await apiJson(`/construction/pm/data${pid ? `?project_id=${pid}` : ""}`);
            setData(fresh);
        } catch (e: any) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    };

    const runAction = async (fn: () => Promise<any>) => {
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fn();
            if (res?.message) setNotice(res.message);
            await reload();
        } catch (e: any) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    };

    const ganttBounds = useMemo(() => {
        const tasks = data?.gantt_tasks ?? [];
        if (tasks.length === 0) return { min: Date.now(), span: 1 };
        const starts = tasks.map((t) => new Date(t.planned_start).getTime());
        const ends = tasks.map((t) => new Date(t.planned_end).getTime());
        const min = Math.min(...starts);
        const max = Math.max(...ends);
        return { min, span: Math.max(86400000, max - min + 86400000) };
    }, [data]);

    if (!data) return <div className="panel"><button className="primary" onClick={() => reload()}>Load Construction PM</button></div>;
    const pid = data.active_project_id;
    const cur = data.currency;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
            <div className="panel" style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "center", gap: 12 }}>
                <div>
                    <div style={{ fontSize: 11, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.08em", color: "#145e4b" }}>CONSTRUCTION PROJECT CONTROL</div>
                    <h2 style={{ margin: "4px 0 2px" }}>Gantt Programme, Delays, Risks, QA/QC, SHEQ/HIRA &amp; Handovers</h2>
                    <p className="muted" style={{ margin: 0 }}>Track critical path milestones, automatic delay alerts &amp; EOT prompts, risk registers, QA/QC certificates, HIRA meetings, and practical handovers.</p>
                </div>
                <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
                    <select value={pid ?? ""} onChange={(e) => reload(Number(e.target.value))}>
                        {data.projects.map((pr) => <option key={pr.id} value={pr.id}>{pr.code} · {pr.name}</option>)}
                    </select>
                    {pid && (
                        <button className="secondary" disabled={busy} onClick={async () => {
                            setBusy(true);
                            try {
                                const res = await apiJson("/construction/ai-advisory", "POST", { project_id: pid });
                                setAiAdvisory(res.advisory);
                            } catch (e: any) { setError(e.message); } finally { setBusy(false); }
                        }}><Sparkles size={14} /> {data.ai_configured ? "Mistral AI Site Advisory" : "Site Risk Summary"}</button>
                    )}
                    <button className="secondary" disabled={busy} onClick={() => reload()}><RefreshCw size={14} /> Refresh</button>
                </div>
            </div>

            {notice && <div className="panel" style={{ background: "#ecfdf5", borderColor: "#6ee7b7", color: "#065f46" }}>{notice}</div>}
            {error && <div className="panel" style={{ background: "#fef2f2", borderColor: "#fca5a5", color: "#991b1b" }}>{error}</div>}
            {aiAdvisory && (
                <div className="panel" style={{ background: "#f0fdf4", borderColor: "#86efac", whiteSpace: "pre-line", fontSize: 13 }}>
                    <strong>Betterlink One Construction AI Advisory:</strong>{"\n"}{aiAdvisory}
                </div>
            )}

            {/* Automatic Delay Highlights & Prompts */}
            {data.delay_prompts.length > 0 && (
                <div className="panel" style={{ background: "#fef2f2", borderColor: "#fca5a5", color: "#991b1b" }}>
                    <div style={{ display: "flex", alignItems: "center", gap: 8, fontWeight: 700, marginBottom: 6 }}>
                        <AlertTriangle size={18} /> {data.delay_prompts.length} Programme Delay Alert(s) &amp; EOT Prompts
                    </div>
                    <ul style={{ margin: 0, paddingLeft: 18, fontSize: 13 }}>
                        {data.delay_prompts.map((dp) => (
                            <li key={dp.task_id}>
                                <strong>{dp.wbs_code ? `${dp.wbs_code} ` : ""}{dp.title}</strong>{dp.is_critical ? " [CRITICAL PATH]" : ""}: {dp.prompt}
                                {dp.delay_reason ? ` (Logged cause: ${dp.delay_reason})` : ""}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <div style={{ display: "flex", flexWrap: "wrap", gap: 8 }}>
                {[
                    { k: "gantt", label: `Gantt & Delays (${data.gantt_tasks.length})`, icon: CalendarRange },
                    { k: "risks", label: `Risk Register (${data.risks.length})`, icon: ShieldAlert },
                    { k: "qaqc", label: `QA/QC Certificates (${data.qaqc_certificates.length})`, icon: ClipboardCheck },
                    { k: "sheq", label: `SHEQ & HIRA (${data.sheq_records.length})`, icon: HardHat },
                    { k: "handover", label: `Handovers & DLP (${data.handovers.length})`, icon: KeyRound },
                ].map((t) => {
                    const Icon = t.icon;
                    return <button key={t.k} type="button" className={tab === t.k ? "primary" : "secondary"} onClick={() => setTab(t.k as any)} style={{ display: "inline-flex", alignItems: "center", gap: 6 }}><Icon size={15} /> {t.label}</button>;
                })}
            </div>

            {pid && tab === "gantt" && (
                <>
                    {canManage && (
                        <form className="panel" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(145px, 1fr))", gap: 8, alignItems: "end" }} onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const r = await apiJson("/construction/gantt-tasks", "POST", { ...taskForm, project_id: pid, progress_percent: Number(taskForm.progress_percent || 0) });
                                setTaskForm({ ...taskForm, wbs_code: "", title: "" });
                                return r;
                            });
                        }}>
                            <label className="field">WBS<input value={taskForm.wbs_code} onChange={(e) => setTaskForm({ ...taskForm, wbs_code: e.target.value })} placeholder="1.1" /></label>
                            <label className="field">Activity Title<input required value={taskForm.title} onChange={(e) => setTaskForm({ ...taskForm, title: e.target.value })} placeholder="e.g. Foundation Concrete Pour" /></label>
                            <label className="field">Phase<input value={taskForm.phase} onChange={(e) => setTaskForm({ ...taskForm, phase: e.target.value })} /></label>
                            <label className="field">Planned Start<input type="date" required value={taskForm.planned_start} onChange={(e) => setTaskForm({ ...taskForm, planned_start: e.target.value })} /></label>
                            <label className="field">Planned End<input type="date" required value={taskForm.planned_end} onChange={(e) => setTaskForm({ ...taskForm, planned_end: e.target.value })} /></label>
                            <label className="field">Progress %<input type="number" min={0} max={100} value={taskForm.progress_percent} onChange={(e) => setTaskForm({ ...taskForm, progress_percent: e.target.value })} /></label>
                            <label style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 12, paddingBottom: 8 }}>
                                <input type="checkbox" checked={taskForm.is_critical} onChange={(e) => setTaskForm({ ...taskForm, is_critical: e.target.checked })} /> Critical Path
                            </label>
                            <button className="primary" type="submit" disabled={busy}>+ Add Task</button>
                        </form>
                    )}

                    <div className="panel" style={{ overflowX: "auto" }}>
                        <h3 style={{ marginTop: 0 }}>Visual Programme of Works (Gantt Chart)</h3>
                        <table className="data-table">
                            <thead><tr><th>WBS / Activity</th><th>Dates</th><th style={{ minWidth: 260 }}>Timeline Bar</th><th style={{ textAlign: "right" }}>Progress</th><th>Status</th></tr></thead>
                            <tbody>
                                {data.gantt_tasks.map((t) => {
                                    const leftPct = Math.max(0, ((new Date(t.planned_start).getTime() - ganttBounds.min) / ganttBounds.span) * 100);
                                    const widthPct = Math.max(4, ((new Date(t.planned_end).getTime() - new Date(t.planned_start).getTime() + 86400000) / ganttBounds.span) * 100);
                                    const barColor = t.is_delayed ? "#dc2626" : t.progress_percent >= 100 ? "#15803d" : t.is_critical ? "#d97706" : "#145e4b";
                                    return (
                                        <tr key={t.id}>
                                            <td>
                                                <strong>{t.wbs_code ? `${t.wbs_code} · ` : ""}{t.title}</strong>
                                                <small className="muted" style={{ display: "block" }}>{t.phase}{t.is_critical ? " · CRITICAL" : ""}</small>
                                            </td>
                                            <td style={{ fontSize: 12, whiteSpace: "nowrap" }}>{t.planned_start} → {t.planned_end} ({t.duration_days}d)</td>
                                            <td>
                                                <div style={{ position: "relative", height: 22, background: "#f1f5f9", borderRadius: 6, overflow: "hidden" }}>
                                                    <div style={{ position: "absolute", left: `${leftPct}%`, width: `${Math.min(100 - leftPct, widthPct)}%`, top: 2, bottom: 2, background: barColor, opacity: 0.25, borderRadius: 4 }} />
                                                    <div style={{ position: "absolute", left: `${leftPct}%`, width: `${Math.min(100 - leftPct, (widthPct * t.progress_percent) / 100)}%`, top: 2, bottom: 2, background: barColor, borderRadius: 4 }} />
                                                </div>
                                            </td>
                                            <td style={{ textAlign: "right" }}>
                                                {canManage ? (
                                                    <select value={t.progress_percent} onChange={(e) => runAction(() => apiJson(`/construction/gantt-tasks/${t.id}`, "PATCH", { progress_percent: Number(e.target.value) }))}>
                                                        {[0, 10, 25, 40, 50, 60, 75, 90, 100].map((v) => <option key={v} value={v}>{v}%</option>)}
                                                    </select>
                                                ) : `${t.progress_percent}%`}
                                            </td>
                                            <td>
                                                {t.is_delayed ? (
                                                    <span style={{ background: "#fee2e2", color: "#b91c1c", padding: "2px 8px", borderRadius: 999, fontSize: 11, fontWeight: 700 }}>DELAYED {t.slippage_days}d</span>
                                                ) : (
                                                    <span className="soft-badge">{t.progress_percent >= 100 ? "DONE" : "ON TRACK"}</span>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                                {data.gantt_tasks.length === 0 && <tr><td colSpan={5} className="muted" style={{ textAlign: "center" }}>No programme tasks added yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {pid && tab === "risks" && (
                <>
                    {canManage && (
                        <form className="panel" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: 8, alignItems: "end" }} onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const r = await apiJson("/construction/risks", "POST", { ...riskForm, project_id: pid, likelihood: Number(riskForm.likelihood), impact: Number(riskForm.impact), cost_exposure: Number(riskForm.cost_exposure || 0), schedule_impact_days: Number(riskForm.schedule_impact_days || 0) });
                                setRiskForm({ ...riskForm, title: "", mitigation_plan: "" });
                                return r;
                            });
                        }}>
                            <label className="field">Risk Title<input required value={riskForm.title} onChange={(e) => setRiskForm({ ...riskForm, title: e.target.value })} placeholder="e.g. Cement supply shortage" /></label>
                            <label className="field">Category<select value={riskForm.category} onChange={(e) => setRiskForm({ ...riskForm, category: e.target.value })}><option value="schedule">Schedule</option><option value="cost">Cost</option><option value="safety">Safety / SHEQ</option><option value="supply_chain">Supply Chain</option><option value="weather">Weather</option><option value="technical">Technical</option></select></label>
                            <label className="field">Likelihood (1-5)<input type="number" min={1} max={5} value={riskForm.likelihood} onChange={(e) => setRiskForm({ ...riskForm, likelihood: e.target.value })} /></label>
                            <label className="field">Impact (1-5)<input type="number" min={1} max={5} value={riskForm.impact} onChange={(e) => setRiskForm({ ...riskForm, impact: e.target.value })} /></label>
                            <label className="field">Cost Exposure ({cur})<input type="number" step="0.01" value={riskForm.cost_exposure} onChange={(e) => setRiskForm({ ...riskForm, cost_exposure: e.target.value })} /></label>
                            <label className="field">Mitigation Plan<input value={riskForm.mitigation_plan} onChange={(e) => setRiskForm({ ...riskForm, mitigation_plan: e.target.value })} /></label>
                            <button className="primary" type="submit" disabled={busy}>+ Log Risk</button>
                        </form>
                    )}
                    <div className="panel">
                        <table className="data-table">
                            <thead><tr><th>Risk</th><th>Category</th><th style={{ textAlign: "right" }}>Score (L×I)</th><th style={{ textAlign: "right" }}>Cost Exposure</th><th>Mitigation</th><th>Status</th></tr></thead>
                            <tbody>
                                {data.risks.map((r) => (
                                    <tr key={r.id}>
                                        <td><strong>{r.title}</strong></td>
                                        <td>{r.category}</td>
                                        <td style={{ textAlign: "right", fontWeight: 700, color: r.score >= 15 ? "#b91c1c" : r.score >= 8 ? "#b45309" : "#15803d" }}>{r.score} ({r.likelihood}×{r.impact})</td>
                                        <td style={{ textAlign: "right" }}>{cur} {fmt(r.cost_exposure)}</td>
                                        <td>{r.mitigation_plan || "—"}</td>
                                        <td><span className="soft-badge">{r.status.toUpperCase()}</span></td>
                                    </tr>
                                ))}
                                {data.risks.length === 0 && <tr><td colSpan={6} className="muted" style={{ textAlign: "center" }}>No project risks logged yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {pid && tab === "qaqc" && (
                <>
                    {canManage && (
                        <form className="panel" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(155px, 1fr))", gap: 8, alignItems: "end" }} onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const r = await apiJson("/construction/qaqc", "POST", { ...qaForm, project_id: pid });
                                setQaForm({ ...qaForm, stage_name: "", notes: "" });
                                return r;
                            });
                        }}>
                            <label className="field">Stage / Test Name<input required value={qaForm.stage_name} onChange={(e) => setQaForm({ ...qaForm, stage_name: e.target.value })} placeholder="e.g. 28-Day Concrete Cube Test" /></label>
                            <label className="field">Type<select value={qaForm.inspection_type} onChange={(e) => setQaForm({ ...qaForm, inspection_type: e.target.value })}><option value="stage_inspection">Stage Inspection</option><option value="material_test">Material / Lab Test</option><option value="structural">Structural Sign-off</option><option value="commissioning">MEP Commissioning</option></select></label>
                            <label className="field">Inspector<input required value={qaForm.inspector_name} onChange={(e) => setQaForm({ ...qaForm, inspector_name: e.target.value })} placeholder="QA/QC Engineer" /></label>
                            <label className="field">Date<input type="date" required value={qaForm.inspection_date} onChange={(e) => setQaForm({ ...qaForm, inspection_date: e.target.value })} /></label>
                            <label className="field">Result<select value={qaForm.result} onChange={(e) => setQaForm({ ...qaForm, result: e.target.value })}><option value="pass">PASS</option><option value="conditional">CONDITIONAL</option><option value="fail">FAIL / REWORK</option></select></label>
                            <button className="primary" type="submit" disabled={busy}>+ Issue QA/QC Cert</button>
                        </form>
                    )}
                    <div className="panel">
                        <table className="data-table">
                            <thead><tr><th>Cert #</th><th>Date</th><th>Stage / Test</th><th>Type</th><th>Inspector</th><th>Result</th></tr></thead>
                            <tbody>
                                {data.qaqc_certificates.map((q) => (
                                    <tr key={q.id}><td><strong>{q.certificate_number}</strong></td><td>{q.inspection_date}</td><td>{q.stage_name}</td><td>{q.inspection_type}</td><td>{q.inspector_name}</td><td><span className="soft-badge">{q.result.toUpperCase()}</span></td></tr>
                                ))}
                                {data.qaqc_certificates.length === 0 && <tr><td colSpan={6} className="muted" style={{ textAlign: "center" }}>No QA/QC certificates issued yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {pid && tab === "sheq" && (
                <>
                    {canManage && (
                        <form className="panel" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 8, alignItems: "end" }} onSubmit={(e) => {
                            e.preventDefault();
                            runAction(async () => {
                                const r = await apiJson("/construction/sheq", "POST", { ...sheqForm, project_id: pid, attendees_count: Number(sheqForm.attendees_count || 0) });
                                setSheqForm({ ...sheqForm, title: "", hazards_identified: "", control_measures: "" });
                                return r;
                            });
                        }}>
                            <label className="field">Record Type<select value={sheqForm.record_type} onChange={(e) => setSheqForm({ ...sheqForm, record_type: e.target.value })}><option value="hira_meeting">HIRA Meeting</option><option value="toolbox_talk">Daily Toolbox Talk</option><option value="permit_to_work">Permit to Work</option><option value="incident">Safety Incident</option><option value="near_miss">Near Miss</option><option value="sheq_audit">SHEQ Audit</option></select></label>
                            <label className="field">Title<input required value={sheqForm.title} onChange={(e) => setSheqForm({ ...sheqForm, title: e.target.value })} placeholder="e.g. Working at Height HIRA" /></label>
                            <label className="field">Conducted By<input required value={sheqForm.conducted_by} onChange={(e) => setSheqForm({ ...sheqForm, conducted_by: e.target.value })} placeholder="SHEQ Officer" /></label>
                            <label className="field">Attendees<input type="number" value={sheqForm.attendees_count} onChange={(e) => setSheqForm({ ...sheqForm, attendees_count: e.target.value })} /></label>
                            <label className="field">Hazards Identified<input value={sheqForm.hazards_identified} onChange={(e) => setSheqForm({ ...sheqForm, hazards_identified: e.target.value })} /></label>
                            <label className="field">Control Measures<input value={sheqForm.control_measures} onChange={(e) => setSheqForm({ ...sheqForm, control_measures: e.target.value })} /></label>
                            <label style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 12, paddingBottom: 8 }}>
                                <input type="checkbox" checked={sheqForm.nssa_reportable} onChange={(e) => setSheqForm({ ...sheqForm, nssa_reportable: e.target.checked })} /> NSSA Reportable
                            </label>
                            <button className="primary" type="submit" disabled={busy}>+ Save SHEQ / HIRA</button>
                        </form>
                    )}
                    <div className="panel">
                        <table className="data-table">
                            <thead><tr><th>Ref</th><th>Date</th><th>Type</th><th>Title</th><th>Conducted By</th><th>Attendees</th><th>Hazards &amp; Controls</th></tr></thead>
                            <tbody>
                                {data.sheq_records.map((s) => (
                                    <tr key={s.id}>
                                        <td><strong>{s.reference}</strong></td>
                                        <td>{s.record_date}</td>
                                        <td><span className="soft-badge">{s.record_type.replaceAll("_", " ").toUpperCase()}</span></td>
                                        <td><strong>{s.title}</strong>{s.nssa_reportable ? " [NSSA]" : ""}</td>
                                        <td>{s.conducted_by}</td>
                                        <td>{s.attendees_count}</td>
                                        <td style={{ fontSize: 12 }}>{s.hazards_identified || "—"} {s.control_measures ? `→ ${s.control_measures}` : ""}</td>
                                    </tr>
                                ))}
                                {data.sheq_records.length === 0 && <tr><td colSpan={7} className="muted" style={{ textAlign: "center" }}>No SHEQ or HIRA meetings logged yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {pid && tab === "handover" && (
                <>
                    {canManage && (
                        <form className="panel" style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 8, alignItems: "end" }} onSubmit={(e) => {
                            e.preventDefault();
                            const snags = hoForm.snag_text.split(",").map((s) => s.trim()).filter(Boolean).map((description) => ({ description, status: "open" }));
                            runAction(async () => {
                                const r = await apiJson("/construction/handovers", "POST", {
                                    project_id: pid,
                                    handover_type: hoForm.handover_type,
                                    handover_date: hoForm.handover_date,
                                    dlp_months: Number(hoForm.dlp_months || 12),
                                    retention_release_amount: Number(hoForm.retention_release_amount || 0),
                                    client_representative: hoForm.client_representative,
                                    snag_items: snags,
                                });
                                setHoForm({ ...hoForm, snag_text: "" });
                                return r;
                            });
                        }}>
                            <label className="field">Handover Type<select value={hoForm.handover_type} onChange={(e) => setHoForm({ ...hoForm, handover_type: e.target.value })}><option value="practical_completion">Practical Completion</option><option value="sectional_handover">Sectional / Unit Handover</option><option value="final_completion">Final Completion</option></select></label>
                            <label className="field">Handover Date<input type="date" required value={hoForm.handover_date} onChange={(e) => setHoForm({ ...hoForm, handover_date: e.target.value })} /></label>
                            <label className="field">DLP (Months)<input type="number" value={hoForm.dlp_months} onChange={(e) => setHoForm({ ...hoForm, dlp_months: e.target.value })} /></label>
                            <label className="field">Retention Release ({cur})<input type="number" step="0.01" value={hoForm.retention_release_amount} onChange={(e) => setHoForm({ ...hoForm, retention_release_amount: e.target.value })} /></label>
                            <label className="field">Client Rep<input value={hoForm.client_representative} onChange={(e) => setHoForm({ ...hoForm, client_representative: e.target.value })} /></label>
                            <label className="field">Snag Items (comma-separated)<input value={hoForm.snag_text} onChange={(e) => setHoForm({ ...hoForm, snag_text: e.target.value })} placeholder="Touch-up paint, Door lock" /></label>
                            <button className="primary" type="submit" disabled={busy}>+ Issue Handover Cert</button>
                        </form>
                    )}
                    <div className="panel">
                        <table className="data-table">
                            <thead><tr><th>Cert #</th><th>Type</th><th>Handover Date</th><th>DLP Ends</th><th style={{ textAlign: "right" }}>Retention Release</th><th>Snags</th><th>Print</th></tr></thead>
                            <tbody>
                                {data.handovers.map((h) => (
                                    <tr key={h.id}>
                                        <td><strong>{h.certificate_number}</strong></td>
                                        <td>{h.handover_type.replaceAll("_", " ").toUpperCase()}</td>
                                        <td>{h.handover_date}</td>
                                        <td>{h.dlp_end_date || "—"}</td>
                                        <td style={{ textAlign: "right" }}>{cur} {fmt(h.retention_release_amount)}</td>
                                        <td>{(h.snag_items ?? []).length} snag(s)</td>
                                        <td><a href={`/construction/handovers/${h.id}/certificate`} target="_blank" rel="noreferrer" className="secondary button-link" style={{ display: "inline-flex", alignItems: "center", gap: 4, fontSize: 12 }}><Printer size={13} /> Certificate</a></td>
                                    </tr>
                                ))}
                                {data.handovers.length === 0 && <tr><td colSpan={7} className="muted" style={{ textAlign: "center" }}>No handover certificates issued yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </>
            )}
        </div>
    );
}
