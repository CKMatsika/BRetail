import React, { useState } from "react";
import axios from "axios";
import { BedDouble, CheckCircle2, UserPlus, Users } from "lucide-react";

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
};

export default function SchoolSisHub({ initial }: { initial: SchoolSisData }) {
    const [d, setD] = useState<SchoolSisData>(initial);
    const [tab, setTab] = useState<"students" | "admissions" | "boarding" | "attendance">("students");
    const [notice, setNotice] = useState("");
    const [busy, setBusy] = useState(false);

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
            </div>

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
        </div>
    );
}
