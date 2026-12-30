import React, { useState } from "react";
import axios from "axios";
import { BedDouble, BookOpen, Bus, CheckCircle2, Download, ExternalLink, HeartPulse, MessageCircle, Smartphone, Sparkles, UserPlus, Users, Wallet } from "lucide-react";

export type SchoolSisData = {
    kpis: {
        total_students: number;
        boarders_count: number;
        pending_admissions: number;
        beam_scholarship_count: number;
        total_beds: number;
        occupied_beds: number;
        attendance_today_rate: number;
    };
    students: any[];
    guardians: any[];
    classes: any[];
    hostels: any[];
    admissions: any[];
    attendance_today: any[];
    today: string;
    fees?: {
        kpis: {
            structures_count: number;
            invoices_count: number;
            total_billed_usd: number;
            beam_grants_usd: number;
            collected_usd: number;
            outstanding_usd: number;
            gl_posted_count: number;
            ai_matched_count: number;
        };
        live_gl_enabled: boolean;
        parent_app_url: string;
        structures: any[];
        invoices: any[];
        payments: any[];
    };
    p3?: {
        welfare: any[];
        books: any[];
        loans: any[];
        routes: any[];
        assignments: any[];
        reminders: any[];
    };
};

const usd = (n: number) => `$${Number(n || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export default function SchoolSisHub({ initial }: { initial: SchoolSisData }) {
    const [d, setD] = useState<SchoolSisData>(initial);
    const [tab, setTab] = useState<"students" | "admissions" | "boarding" | "attendance" | "fees" | "welfare" | "library" | "transport">("students");
    const [notice, setNotice] = useState("");
    const [busy, setBusy] = useState(false);

    const [welfareForm, setWelfareForm] = useState({ student_id: "", log_type: "exeat", category: "weekend_exeat", points: "0", summary: "", destination: "", parent_notified: true });
    const [bookForm, setBookForm] = useState({ isbn: "", title: "", author: "", subject: "", total_copies: "10" });
    const [loanForm, setLoanForm] = useState({ book_id: "", student_id: "" });
    const [routeForm, setRouteForm] = useState({ code: "", name: "", driver_name: "", vehicle_reg: "", term_fee_usd: "45", stops_csv: "" });
    const [assignForm, setAssignForm] = useState({ route_id: "", student_id: "", pickup_stop: "" });

    const [feeForm, setFeeForm] = useState({ code: "", name: "", level: "all", term: "Term 1", academic_year: String(new Date().getFullYear()), student_type: "all", tuition_usd: "250", boarding_usd: "0", levy_usd: "45", exam_fee_usd: "0" });
    const [genForm, setGenForm] = useState({ fee_structure_id: "", beam_coverage_pct: "100" });
    const [payForm, setPayForm] = useState({ fee_invoice_id: "", amount_usd: "", method: "bank", reference: "" });
    const [statementText, setStatementText] = useState("");
    const [matches, setMatches] = useState<any[]>([]);

    const [studentForm, setStudentForm] = useState({
        full_name: "", gender: "female", student_type: "day", class_id: "", guardian_name: "", guardian_phone: "", hostel_id: "", house: "", funding_type: "self",
    });
    const [admForm, setAdmForm] = useState({
        applicant_name: "", gender: "female", applying_level: "o_level", target_class_id: "", student_type: "day", guardian_name: "", guardian_phone: "", previous_school: "", entry_results: "",
    });
    const [hostelForm, setHostelForm] = useState({
        code: "", name: "", gender: "boys", matron_name: "", total_beds: "40",
    });

    const reload = async () => {
        const res = await axios.get("/education/sis/overview");
        if (res.data?.data) setD(res.data.data);
    };

    const submit = async (url: string, payload: Record<string, any>, onDone?: () => void) => {
        setBusy(true);
        setNotice("");
        try {
            const res = await axios.post(url, payload);
            await reload();
            setNotice(res.data?.message || "Saved successfully.");
            onDone?.();
        } catch (e: any) {
            setNotice(e?.response?.data?.message || "Unable to save.");
        } finally {
            setBusy(false);
        }
    };

    const attByStudent = new Map(d.attendance_today.map((a) => [Number(a.student_id), a.status]));

    return (
        <div className="suite-page">
            <div className="stat-grid" style={{ marginBottom: 16 }}>
                <section className="stat-card">
                    <div><span>Active Students</span><Users size={17} /></div>
                    <strong>{d.kpis.total_students}</strong>
                    <small>{d.kpis.boarders_count} boarder(s) · {d.kpis.beam_scholarship_count} BEAM/scholarship</small>
                </section>
                <section className="stat-card">
                    <div><span>Pending Admissions</span><UserPlus size={17} /></div>
                    <strong>{d.kpis.pending_admissions}</strong>
                    <small>Awaiting review &amp; enrolment</small>
                </section>
                <section className="stat-card">
                    <div><span>Boarding Bed Occupancy</span><BedDouble size={17} /></div>
                    <strong>{d.kpis.occupied_beds} / {d.kpis.total_beds}</strong>
                    <small>{d.hostels.length} registered hostel(s)</small>
                </section>
                <section className="stat-card">
                    <div><span>Today's Attendance</span><CheckCircle2 size={17} /></div>
                    <strong>{d.kpis.attendance_today_rate}%</strong>
                    <small>{d.attendance_today.length} register mark(s) today</small>
                </section>
            </div>

            {notice && <div className="banner-info" style={{ marginBottom: 12 }}>{notice}</div>}

            <div className="erp-tabs" style={{ marginBottom: 16 }}>
                <button type="button" className={`erp-tab${tab === "students" ? " is-active" : ""}`} onClick={() => setTab("students")}>Students &amp; Guardians</button>
                <button type="button" className={`erp-tab${tab === "admissions" ? " is-active" : ""}`} onClick={() => setTab("admissions")}>Admissions Pipeline</button>
                <button type="button" className={`erp-tab${tab === "boarding" ? " is-active" : ""}`} onClick={() => setTab("boarding")}>Boarding &amp; Hostels</button>
                <button type="button" className={`erp-tab${tab === "attendance" ? " is-active" : ""}`} onClick={() => setTab("attendance")}>Daily Attendance ({d.today})</button>
                <button type="button" className={`erp-tab${tab === "fees" ? " is-active" : ""}`} onClick={() => setTab("fees")}><Wallet size={14} style={{ marginRight: 4, verticalAlign: -2 }} /> Fees, BEAM &amp; AI Matcher</button>
                <button type="button" className={`erp-tab${tab === "welfare" ? " is-active" : ""}`} onClick={() => setTab("welfare")}><HeartPulse size={14} style={{ marginRight: 4, verticalAlign: -2 }} /> Exeat &amp; Welfare</button>
                <button type="button" className={`erp-tab${tab === "library" ? " is-active" : ""}`} onClick={() => setTab("library")}><BookOpen size={14} style={{ marginRight: 4, verticalAlign: -2 }} /> Library</button>
                <button type="button" className={`erp-tab${tab === "transport" ? " is-active" : ""}`} onClick={() => setTab("transport")}><Bus size={14} style={{ marginRight: 4, verticalAlign: -2 }} /> Transport</button>
            </div>

            {d.fees?.parent_app_url && (
                <section className="panel" style={{ marginBottom: 16, borderLeft: "4px solid #0d5c46", display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 12 }}>
                    <div>
                        <div style={{ display: "inline-flex", alignItems: "center", gap: 6, fontWeight: 700, color: "#0d5c46", fontSize: 14 }}>
                            <Smartphone size={16} /> Parent &amp; Student Mobile Portal (PWA)
                        </div>
                        <p className="muted" style={{ margin: "4px 0 0", fontSize: 13 }}>
                            Parents check fee balances, receipts, attendance &amp; exam results using Admission # + phone digits: <code>{d.fees.parent_app_url}</code>
                        </p>
                    </div>
                    <div style={{ display: "flex", gap: 8 }}>
                        <button type="button" onClick={() => { navigator.clipboard?.writeText(d.fees?.parent_app_url || ""); setNotice("Parent portal link copied!"); }}>Copy Link</button>
                        <a className="primary" href={d.fees.parent_app_url} target="_blank" rel="noreferrer" style={{ display: "inline-flex", alignItems: "center", gap: 6, textDecoration: "none", padding: "8px 14px", borderRadius: 8 }}>
                            Open Parent App <ExternalLink size={14} />
                        </a>
                    </div>
                </section>
            )}

            {tab === "students" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Enrol New Student &amp; Guardian</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(165px, 1fr))", gap: 10 }}>
                            <input placeholder="Student Full Name *" value={studentForm.full_name} onChange={(e) => setStudentForm({ ...studentForm, full_name: e.target.value })} />
                            <select value={studentForm.gender} onChange={(e) => setStudentForm({ ...studentForm, gender: e.target.value })}>
                                <option value="female">Female</option>
                                <option value="male">Male</option>
                            </select>
                            <select value={studentForm.student_type} onChange={(e) => setStudentForm({ ...studentForm, student_type: e.target.value })}>
                                <option value="day">Day Scholar</option>
                                <option value="boarder">Boarder</option>
                            </select>
                            <select value={studentForm.class_id} onChange={(e) => setStudentForm({ ...studentForm, class_id: e.target.value })}>
                                <option value="">Assign Class…</option>
                                {d.classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                            <select value={studentForm.funding_type} onChange={(e) => setStudentForm({ ...studentForm, funding_type: e.target.value })}>
                                <option value="self">Self-Funded</option>
                                <option value="beam">BEAM</option>
                                <option value="scholarship">Scholarship</option>
                                <option value="sponsor">External Sponsor</option>
                            </select>
                            <input placeholder="Guardian Name" value={studentForm.guardian_name} onChange={(e) => setStudentForm({ ...studentForm, guardian_name: e.target.value })} />
                            <input placeholder="Guardian Phone" value={studentForm.guardian_phone} onChange={(e) => setStudentForm({ ...studentForm, guardian_phone: e.target.value })} />
                            <input placeholder="House (e.g. Chaminuka)" value={studentForm.house} onChange={(e) => setStudentForm({ ...studentForm, house: e.target.value })} />
                            {studentForm.student_type === "boarder" && (
                                <select value={studentForm.hostel_id} onChange={(e) => setStudentForm({ ...studentForm, hostel_id: e.target.value })}>
                                    <option value="">Assign Hostel…</option>
                                    {d.hostels.map((h) => <option key={h.id} value={h.id}>{h.name} ({h.occupied_beds}/{h.total_beds})</option>)}
                                </select>
                            )}
                            <button type="button" className="primary" disabled={busy || !studentForm.full_name} onClick={() => void submit("/education/students", studentForm, () => setStudentForm({ full_name: "", gender: "female", student_type: "day", class_id: "", guardian_name: "", guardian_phone: "", hostel_id: "", house: "", funding_type: "self" }))}>
                                Enrol Student
                            </button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Student Register ({d.students.length})</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Adm #</th><th>Student</th><th>Class</th><th>Type / Hostel</th><th>Guardian</th><th>Funding</th><th>Status</th></tr></thead>
                                <tbody>
                                    {d.students.map((s) => (
                                        <tr key={s.id}>
                                            <td><strong>{s.admission_number}</strong></td>
                                            <td><strong>{s.full_name}</strong>{s.house ? <><br /><small className="muted">House: {s.house}</small></> : null}</td>
                                            <td>{s.class_name || "Unassigned"}</td>
                                            <td>{s.student_type}{s.hostel_name ? ` · ${s.hostel_name}` : ""}</td>
                                            <td>{s.guardian_name || "—"}<br /><small className="muted">{s.guardian_phone || ""}</small></td>
                                            <td><span className="pill">{String(s.funding_type || "self").toUpperCase()}</span></td>
                                            <td><span className="pill">{s.status}</span></td>
                                        </tr>
                                    ))}
                                    {!d.students.length && <tr><td colSpan={7} className="muted">No students enrolled yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "admissions" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>New Admission Application</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(165px, 1fr))", gap: 10 }}>
                            <input placeholder="Applicant Full Name *" value={admForm.applicant_name} onChange={(e) => setAdmForm({ ...admForm, applicant_name: e.target.value })} />
                            <select value={admForm.applying_level} onChange={(e) => setAdmForm({ ...admForm, applying_level: e.target.value })}>
                                <option value="primary">Primary</option>
                                <option value="o_level">O-Level (Form 1–4)</option>
                                <option value="a_level">A-Level (Lower/Upper 6)</option>
                                <option value="college">College / Diploma</option>
                            </select>
                            <select value={admForm.target_class_id} onChange={(e) => setAdmForm({ ...admForm, target_class_id: e.target.value })}>
                                <option value="">Target Class…</option>
                                {d.classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                            <select value={admForm.student_type} onChange={(e) => setAdmForm({ ...admForm, student_type: e.target.value })}>
                                <option value="day">Day Scholar</option>
                                <option value="boarder">Boarder</option>
                            </select>
                            <input placeholder="Guardian Name *" value={admForm.guardian_name} onChange={(e) => setAdmForm({ ...admForm, guardian_name: e.target.value })} />
                            <input placeholder="Guardian Phone" value={admForm.guardian_phone} onChange={(e) => setAdmForm({ ...admForm, guardian_phone: e.target.value })} />
                            <input placeholder="Previous School" value={admForm.previous_school} onChange={(e) => setAdmForm({ ...admForm, previous_school: e.target.value })} />
                            <input placeholder="Entry Results (e.g. 8 Units)" value={admForm.entry_results} onChange={(e) => setAdmForm({ ...admForm, entry_results: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !admForm.applicant_name || !admForm.guardian_name} onClick={() => void submit("/education/admissions", admForm, () => setAdmForm({ applicant_name: "", gender: "female", applying_level: "o_level", target_class_id: "", student_type: "day", guardian_name: "", guardian_phone: "", previous_school: "", entry_results: "" }))}>
                                Submit Application
                            </button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Applications Queue</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Ref</th><th>Applicant</th><th>Level</th><th>Guardian</th><th>Entry Results</th><th>Status</th><th>Action</th></tr></thead>
                                <tbody>
                                    {d.admissions.map((a) => (
                                        <tr key={a.id}>
                                            <td><strong>{a.application_ref}</strong></td>
                                            <td>{a.applicant_name}</td>
                                            <td>{a.applying_level} ({a.student_type})</td>
                                            <td>{a.guardian_name}<br /><small className="muted">{a.guardian_phone || ""}</small></td>
                                            <td>{a.entry_results || "—"}</td>
                                            <td><span className="pill">{a.status}</span></td>
                                            <td>
                                                {a.status !== "enrolled" && (
                                                    <button type="button" className="primary" disabled={busy} onClick={() => void submit(`/education/admissions/${a.id}/enroll`, {})}>
                                                        Admit &amp; Enrol
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                    {!d.admissions.length && <tr><td colSpan={7} className="muted">No admission applications yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "boarding" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Add Boarding Hostel / Dormitory</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 10 }}>
                            <input placeholder="Code (e.g. HST-B1)" value={hostelForm.code} onChange={(e) => setHostelForm({ ...hostelForm, code: e.target.value })} />
                            <input placeholder="Hostel Name *" value={hostelForm.name} onChange={(e) => setHostelForm({ ...hostelForm, name: e.target.value })} />
                            <select value={hostelForm.gender} onChange={(e) => setHostelForm({ ...hostelForm, gender: e.target.value })}>
                                <option value="boys">Boys</option>
                                <option value="girls">Girls</option>
                                <option value="mixed">Mixed</option>
                            </select>
                            <input placeholder="Matron / Boarding Master" value={hostelForm.matron_name} onChange={(e) => setHostelForm({ ...hostelForm, matron_name: e.target.value })} />
                            <input type="number" placeholder="Total Beds" value={hostelForm.total_beds} onChange={(e) => setHostelForm({ ...hostelForm, total_beds: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !hostelForm.code || !hostelForm.name} onClick={() => void submit("/education/hostels", hostelForm, () => setHostelForm({ code: "", name: "", gender: "boys", matron_name: "", total_beds: "40" }))}>
                                Save Hostel
                            </button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Hostels &amp; Bed Capacity</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code</th><th>Hostel</th><th>Gender</th><th>Matron / Master</th><th>Occupied / Total Beds</th></tr></thead>
                                <tbody>
                                    {d.hostels.map((h) => (
                                        <tr key={h.id}>
                                            <td><strong>{h.code}</strong></td>
                                            <td>{h.name}</td>
                                            <td>{h.gender}</td>
                                            <td>{h.matron_name || "—"}</td>
                                            <td><strong>{h.occupied_beds} / {h.total_beds}</strong></td>
                                        </tr>
                                    ))}
                                    {!d.hostels.length && <tr><td colSpan={5} className="muted">No boarding hostels configured yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "attendance" && (
                <section className="panel">
                    <h3>Mark Daily Register · {d.today}</h3>
                    <div className="table-wrap">
                        <table>
                            <thead><tr><th>Adm #</th><th>Student</th><th>Class</th><th>Today's Status</th><th>Mark</th></tr></thead>
                            <tbody>
                                {d.students.filter((s) => s.status === "active").map((s) => {
                                    const current = attByStudent.get(Number(s.id)) || "unmarked";
                                    return (
                                        <tr key={s.id}>
                                            <td><strong>{s.admission_number}</strong></td>
                                            <td>{s.full_name}</td>
                                            <td>{s.class_name || "—"}</td>
                                            <td><span className="pill">{current}</span></td>
                                            <td style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                                                {(["present", "absent", "late", "excused"] as const).map((st) => (
                                                    <button
                                                        key={st}
                                                        type="button"
                                                        className={current === st ? "primary" : ""}
                                                        disabled={busy}
                                                        onClick={() => void submit("/education/attendance", { student_id: s.id, class_id: s.class_id, attendance_date: d.today, status: st })}
                                                    >
                                                        {st}
                                                    </button>
                                                ))}
                                            </td>
                                        </tr>
                                    );
                                })}
                                {!d.students.length && <tr><td colSpan={5} className="muted">Enrol students first to mark attendance.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {tab === "fees" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <div className="stat-grid">
                        <section className="stat-card">
                            <div><span>Term Billed (USD)</span><Wallet size={16} /></div>
                            <strong>{usd(d.fees?.kpis.total_billed_usd || 0)}</strong>
                            <small>{d.fees?.kpis.invoices_count || 0} invoice(s) · {d.fees?.live_gl_enabled ? "Live GL Synced" : "GL live book off"}</small>
                        </section>
                        <section className="stat-card">
                            <div><span>BEAM / Grants Offset</span><Sparkles size={16} /></div>
                            <strong>{usd(d.fees?.kpis.beam_grants_usd || 0)}</strong>
                            <small>Automatic concession deductions</small>
                        </section>
                        <section className="stat-card">
                            <div><span>Collected (USD)</span><CheckCircle2 size={16} /></div>
                            <strong>{usd(d.fees?.kpis.collected_usd || 0)}</strong>
                            <small>{d.fees?.kpis.ai_matched_count || 0} AI-matched receipt(s)</small>
                        </section>
                        <section className="stat-card">
                            <div><span>Outstanding Balance</span><Users size={16} /></div>
                            <strong>{usd(d.fees?.kpis.outstanding_usd || 0)}</strong>
                            <small>{d.fees?.kpis.gl_posted_count || 0} GL batch(es) posted</small>
                        </section>
                    </div>

                    <section className="panel">
                        <h3>Create Termly Fee Structure &amp; Bulk Invoice Students</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(145px, 1fr))", gap: 10 }}>
                            <input placeholder="Code (e.g. OLV-DAY)" value={feeForm.code} onChange={(e) => setFeeForm({ ...feeForm, code: e.target.value })} />
                            <input placeholder="Name (e.g. O-Level Day T1)" value={feeForm.name} onChange={(e) => setFeeForm({ ...feeForm, name: e.target.value })} />
                            <select value={feeForm.level} onChange={(e) => setFeeForm({ ...feeForm, level: e.target.value })}>
                                <option value="all">All Levels</option>
                                <option value="primary">Primary</option>
                                <option value="o_level">O-Level</option>
                                <option value="a_level">A-Level</option>
                                <option value="college">College</option>
                            </select>
                            <select value={feeForm.student_type} onChange={(e) => setFeeForm({ ...feeForm, student_type: e.target.value })}>
                                <option value="all">Day &amp; Boarders</option>
                                <option value="day">Day Only</option>
                                <option value="boarder">Boarders Only</option>
                            </select>
                            <input type="number" placeholder="Tuition $" value={feeForm.tuition_usd} onChange={(e) => setFeeForm({ ...feeForm, tuition_usd: e.target.value })} />
                            <input type="number" placeholder="Boarding $" value={feeForm.boarding_usd} onChange={(e) => setFeeForm({ ...feeForm, boarding_usd: e.target.value })} />
                            <input type="number" placeholder="Levy $" value={feeForm.levy_usd} onChange={(e) => setFeeForm({ ...feeForm, levy_usd: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !feeForm.code || !feeForm.name} onClick={() => void submit("/education/fees/structures", feeForm, () => setFeeForm({ ...feeForm, code: "", name: "" }))}>Save Structure</button>
                        </div>

                        <div style={{ marginTop: 14, display: "flex", gap: 10, flexWrap: "wrap", alignItems: "center" }}>
                            <select style={{ minWidth: 220 }} value={genForm.fee_structure_id} onChange={(e) => setGenForm({ ...genForm, fee_structure_id: e.target.value })}>
                                <option value="">Select Fee Structure to Bill…</option>
                                {(d.fees?.structures || []).map((s) => <option key={s.id} value={s.id}>{s.code} · {s.name} ({usd(s.total_usd)})</option>)}
                            </select>
                            <input style={{ width: 140 }} type="number" placeholder="BEAM % (100)" value={genForm.beam_coverage_pct} onChange={(e) => setGenForm({ ...genForm, beam_coverage_pct: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !genForm.fee_structure_id} onClick={() => void submit("/education/fees/generate-invoices", genForm)}>Generate Term Invoices</button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Shona / Fuzzy AI Bank-Statement Matcher</h3>
                        <p className="muted" style={{ fontSize: 13, marginTop: 0 }}>Paste raw EcoCash, ZIPIT, or bank deposit lines (one per line, ending with amount). Handles Shona spelling variants (dh/d, bh/b, sv/s), inverted surnames, admission numbers &amp; guardian phones.</p>
                        <textarea rows={3} style={{ width: "100%", padding: 10, borderRadius: 8, border: "1px solid #d7e3ea" }} placeholder={"ZIPIT GUMBO TADIWA FEES 295.00\nECOCASH NDLOVU FARAI STU-2026-0002 150.00"} value={statementText} onChange={(e) => setStatementText(e.target.value)} />
                        <div style={{ marginTop: 8 }}>
                            <button type="button" className="primary" disabled={busy || !statementText.trim()} onClick={async () => {
                                setBusy(true); setNotice("");
                                try {
                                    const res = await axios.post("/education/fees/match-statement", { statement: statementText });
                                    setMatches(res.data?.data || []);
                                    setNotice(`Analysed ${(res.data?.data || []).length} bank line(s).`);
                                } finally { setBusy(false); }
                            }}>Run AI Match</button>
                        </div>
                        {matches.length > 0 && (
                            <div className="table-wrap" style={{ marginTop: 12 }}>
                                <table>
                                    <thead><tr><th>Bank Line</th><th>Amount</th><th>Best Match</th><th>Confidence</th><th>Action</th></tr></thead>
                                    <tbody>
                                        {matches.map((m, i) => (
                                            <tr key={i}>
                                                <td><small>{m.raw_line}</small></td>
                                                <td><strong>{usd(m.amount_usd)}</strong></td>
                                                <td>{m.best_match ? <><strong>{m.best_match.student_name}</strong> ({m.best_match.invoice_number})<br /><small className="muted">{(m.best_match.reasons || []).join(" · ")}</small></> : <span className="muted">No strong match</span>}</td>
                                                <td>{m.best_match ? <span className="pill">{m.best_match.confidence}%</span> : "—"}</td>
                                                <td>{m.best_match && m.amount_usd > 0 ? (
                                                    <button type="button" className="primary" disabled={busy} onClick={() => void submit("/education/fees/payments", {
                                                        fee_invoice_id: m.best_match.fee_invoice_id,
                                                        amount_usd: m.amount_usd,
                                                        method: "bank",
                                                        bank_narrative: m.raw_line,
                                                        matched_by: "ai_fuzzy",
                                                        confidence_score: m.best_match.confidence,
                                                    })}>Confirm &amp; Post</button>
                                                ) : "—"}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>

                    <section className="panel">
                        <h3>Record Manual Fee Payment</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 10 }}>
                            <select value={payForm.fee_invoice_id} onChange={(e) => setPayForm({ ...payForm, fee_invoice_id: e.target.value })}>
                                <option value="">Select Invoice…</option>
                                {(d.fees?.invoices || []).filter((i) => i.status !== "paid").map((i) => <option key={i.id} value={i.id}>{i.invoice_number} · {i.student_name} (Due {usd(i.net_due_usd - i.paid_usd)})</option>)}
                            </select>
                            <input type="number" step="0.01" placeholder="Amount USD" value={payForm.amount_usd} onChange={(e) => setPayForm({ ...payForm, amount_usd: e.target.value })} />
                            <select value={payForm.method} onChange={(e) => setPayForm({ ...payForm, method: e.target.value })}>
                                <option value="bank">Bank / ZIPIT</option>
                                <option value="ecocash">EcoCash</option>
                                <option value="cash">Cash</option>
                                <option value="beam_grant">BEAM Grant</option>
                            </select>
                            <input placeholder="Reference" value={payForm.reference} onChange={(e) => setPayForm({ ...payForm, reference: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !payForm.fee_invoice_id || !payForm.amount_usd} onClick={() => void submit("/education/fees/payments", payForm, () => setPayForm({ ...payForm, amount_usd: "", reference: "" }))}>Post Receipt</button>
                        </div>
                    </section>

                    <section className="panel">
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 10, marginBottom: 10 }}>
                            <h3 style={{ margin: 0 }}>Student Fee Invoices &amp; GL Sync</h3>
                            <a href="/education/reports/mopse-csv" style={{ display: "inline-flex", alignItems: "center", gap: 6, color: "#0d5c46", fontWeight: 700, textDecoration: "none", fontSize: 13 }}>
                                <Download size={14} /> Download MoPSE Return CSV
                            </a>
                        </div>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Invoice #</th><th>Student</th><th>Term</th><th>Billed</th><th>Grant</th><th>Paid / Net Due</th><th>GL</th><th>Status</th></tr></thead>
                                <tbody>
                                    {(d.fees?.invoices || []).map((inv) => (
                                        <tr key={inv.id}>
                                            <td><strong>{inv.invoice_number}</strong></td>
                                            <td>{inv.student_name}<br /><small className="muted">{inv.admission_number}</small></td>
                                            <td>{inv.term} {inv.academic_year}</td>
                                            <td>{usd(inv.total_billed_usd)}</td>
                                            <td>{inv.funding_grant_usd > 0 ? `${usd(inv.funding_grant_usd)} (${String(inv.funding_source).toUpperCase()})` : "—"}</td>
                                            <td><strong>{usd(inv.paid_usd)}</strong> / {usd(inv.net_due_usd)}</td>
                                            <td>{inv.journal_batch_id ? <span className="pill">JB-{inv.journal_batch_id}</span> : <span className="muted">Pending GL</span>}</td>
                                            <td><span className="pill">{inv.status}</span></td>
                                        </tr>
                                    ))}
                                    {!(d.fees?.invoices || []).length && <tr><td colSpan={8} className="muted">No term fee invoices generated yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    {(d.p3?.reminders || []).length > 0 && (
                        <section className="panel">
                            <h3 style={{ display: "flex", alignItems: "center", gap: 6 }}><MessageCircle size={16} /> One-Click WhatsApp Fee Reminders</h3>
                            <div className="table-wrap">
                                <table>
                                    <thead><tr><th>Student</th><th>Guardian</th><th>Balance</th><th>Action</th></tr></thead>
                                    <tbody>
                                        {(d.p3?.reminders || []).map((rm) => (
                                            <tr key={rm.invoice_number}>
                                                <td><strong>{rm.student_name}</strong> ({rm.invoice_number})</td>
                                                <td>{rm.guardian_name || "—"} {rm.guardian_phone ? `· ${rm.guardian_phone}` : ""}</td>
                                                <td><strong>{usd(rm.balance_usd)}</strong></td>
                                                <td>{rm.whatsapp_url ? <a href={rm.whatsapp_url} target="_blank" rel="noreferrer" style={{ color: "#0d5c46", fontWeight: 700 }}>Send WhatsApp Reminder</a> : <span className="muted">No phone</span>}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}
                </div>
            )}

            {tab === "welfare" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Log Boarding Exeat, Discipline or Sickbay Visit</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(155px, 1fr))", gap: 10 }}>
                            <select value={welfareForm.student_id} onChange={(e) => setWelfareForm({ ...welfareForm, student_id: e.target.value })}>
                                <option value="">Select Student…</option>
                                {d.students.map((s) => <option key={s.id} value={s.id}>{s.full_name} ({s.admission_number})</option>)}
                            </select>
                            <select value={welfareForm.log_type} onChange={(e) => setWelfareForm({ ...welfareForm, log_type: e.target.value })}>
                                <option value="exeat">Boarding Exeat Pass</option>
                                <option value="discipline">Discipline / Merit</option>
                                <option value="sickbay">Sickbay / Clinic Visit</option>
                            </select>
                            <input placeholder="Summary *" value={welfareForm.summary} onChange={(e) => setWelfareForm({ ...welfareForm, summary: e.target.value })} />
                            <input placeholder="Destination (if exeat)" value={welfareForm.destination} onChange={(e) => setWelfareForm({ ...welfareForm, destination: e.target.value })} />
                            <input type="number" placeholder="Points (+/-)" value={welfareForm.points} onChange={(e) => setWelfareForm({ ...welfareForm, points: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !welfareForm.student_id || !welfareForm.summary} onClick={() => void submit("/education/welfare", welfareForm, () => setWelfareForm({ ...welfareForm, summary: "", destination: "", points: "0" }))}>Save Log</button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Welfare, Exeat &amp; Discipline Register</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Student</th><th>Type</th><th>Summary</th><th>Points</th><th>Status</th><th>Action</th></tr></thead>
                                <tbody>
                                    {(d.p3?.welfare || []).map((w) => (
                                        <tr key={w.id}>
                                            <td><strong>{w.student_name}</strong><br /><small className="muted">{w.admission_number}</small></td>
                                            <td><span className="pill">{w.log_type}</span></td>
                                            <td>{w.summary}{w.destination ? ` → ${w.destination}` : ""}</td>
                                            <td>{w.points !== 0 ? w.points : "—"}</td>
                                            <td><span className="pill">{w.status}</span></td>
                                            <td>{w.status === "open" ? <button type="button" disabled={busy} onClick={() => void submit(`/education/welfare/${w.id}/close`, {})}>{w.log_type === "exeat" ? "Mark Returned" : "Close"}</button> : "—"}</td>
                                        </tr>
                                    ))}
                                    {!(d.p3?.welfare || []).length && <tr><td colSpan={6} className="muted">No welfare logs recorded yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "library" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Add Book &amp; Issue to Student</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: 10 }}>
                            <input placeholder="ISBN" value={bookForm.isbn} onChange={(e) => setBookForm({ ...bookForm, isbn: e.target.value })} />
                            <input placeholder="Title *" value={bookForm.title} onChange={(e) => setBookForm({ ...bookForm, title: e.target.value })} />
                            <input placeholder="Author" value={bookForm.author} onChange={(e) => setBookForm({ ...bookForm, author: e.target.value })} />
                            <input type="number" min={1} placeholder="Copies" value={bookForm.total_copies} onChange={(e) => setBookForm({ ...bookForm, total_copies: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !bookForm.title} onClick={() => void submit("/education/library/books", bookForm, () => setBookForm({ isbn: "", title: "", author: "", subject: "", total_copies: "10" }))}>Add Book</button>
                        </div>
                        <div style={{ marginTop: 12, display: "flex", gap: 10, flexWrap: "wrap" }}>
                            <select value={loanForm.book_id} onChange={(e) => setLoanForm({ ...loanForm, book_id: e.target.value })}>
                                <option value="">Select Book…</option>
                                {(d.p3?.books || []).filter((b) => b.available_copies > 0).map((b) => <option key={b.id} value={b.id}>{b.title} ({b.available_copies} avail)</option>)}
                            </select>
                            <select value={loanForm.student_id} onChange={(e) => setLoanForm({ ...loanForm, student_id: e.target.value })}>
                                <option value="">Select Student…</option>
                                {d.students.map((s) => <option key={s.id} value={s.id}>{s.full_name}</option>)}
                            </select>
                            <button type="button" className="primary" disabled={busy || !loanForm.book_id || !loanForm.student_id} onClick={() => void submit("/education/library/issue", loanForm)}>Issue Copy</button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Active &amp; Past Textbook Loans</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Book</th><th>Student</th><th>Issued</th><th>Due</th><th>Fine</th><th>Status</th><th>Action</th></tr></thead>
                                <tbody>
                                    {(d.p3?.loans || []).map((l) => (
                                        <tr key={l.id}>
                                            <td><strong>{l.book_title}</strong></td>
                                            <td>{l.student_name}</td>
                                            <td>{l.issued_on}</td>
                                            <td>{l.due_on}</td>
                                            <td>{l.fine_usd > 0 ? usd(l.fine_usd) : "—"}</td>
                                            <td><span className="pill">{l.status}</span></td>
                                            <td>{l.status === "issued" ? <button type="button" disabled={busy} onClick={() => void submit(`/education/library/loans/${l.id}/return`, {})}>Mark Returned</button> : "—"}</td>
                                        </tr>
                                    ))}
                                    {!(d.p3?.loans || []).length && <tr><td colSpan={7} className="muted">No library loans issued yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "transport" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>School Bus Routes &amp; Student Assignments</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(150px, 1fr))", gap: 10 }}>
                            <input placeholder="Code (e.g. RT-01)" value={routeForm.code} onChange={(e) => setRouteForm({ ...routeForm, code: e.target.value })} />
                            <input placeholder="Route Name *" value={routeForm.name} onChange={(e) => setRouteForm({ ...routeForm, name: e.target.value })} />
                            <input placeholder="Driver Name" value={routeForm.driver_name} onChange={(e) => setRouteForm({ ...routeForm, driver_name: e.target.value })} />
                            <input placeholder="Bus Reg #" value={routeForm.vehicle_reg} onChange={(e) => setRouteForm({ ...routeForm, vehicle_reg: e.target.value })} />
                            <input type="number" placeholder="Term Fee $" value={routeForm.term_fee_usd} onChange={(e) => setRouteForm({ ...routeForm, term_fee_usd: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !routeForm.code || !routeForm.name} onClick={() => void submit("/education/transport/routes", routeForm, () => setRouteForm({ code: "", name: "", driver_name: "", vehicle_reg: "", term_fee_usd: "45", stops_csv: "" }))}>Add Route</button>
                        </div>
                        <div style={{ marginTop: 12, display: "flex", gap: 10, flexWrap: "wrap" }}>
                            <select value={assignForm.route_id} onChange={(e) => setAssignForm({ ...assignForm, route_id: e.target.value })}>
                                <option value="">Select Bus Route…</option>
                                {(d.p3?.routes || []).map((r) => <option key={r.id} value={r.id}>{r.code} · {r.name}</option>)}
                            </select>
                            <select value={assignForm.student_id} onChange={(e) => setAssignForm({ ...assignForm, student_id: e.target.value })}>
                                <option value="">Select Student…</option>
                                {d.students.map((s) => <option key={s.id} value={s.id}>{s.full_name}</option>)}
                            </select>
                            <input placeholder="Pickup Stop" value={assignForm.pickup_stop} onChange={(e) => setAssignForm({ ...assignForm, pickup_stop: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !assignForm.route_id || !assignForm.student_id} onClick={() => void submit("/education/transport/assign", assignForm)}>Assign Student</button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Bus Pickup Roster</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Route</th><th>Student</th><th>Adm #</th><th>Pickup Stop</th></tr></thead>
                                <tbody>
                                    {(d.p3?.assignments || []).map((a) => (
                                        <tr key={a.id}>
                                            <td><strong>{a.route_name}</strong></td>
                                            <td>{a.student_name}</td>
                                            <td>{a.admission_number}</td>
                                            <td>{a.pickup_stop || "—"}</td>
                                        </tr>
                                    ))}
                                    {!(d.p3?.assignments || []).length && <tr><td colSpan={4} className="muted">No students assigned to bus routes yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}
        </div>
    );
}
