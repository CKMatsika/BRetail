import React, { useState } from "react";
import axios from "axios";
import { Award, BookOpen, CalendarDays, GraduationCap, Printer } from "lucide-react";

export type SchoolAcademicsData = {
    kpis: {
        classes_count: number;
        subjects_count: number;
        exams_count: number;
        results_count: number;
        pass_rate_pct: number;
        average_score: number;
    };
    classes: any[];
    subjects: any[];
    exams: any[];
    students: any[];
    results: any[];
    divisions: { id: number; code: string; name: string }[];
    timetable?: { slots: any[] };
    p3?: { candidates: any[] };
};

export default function SchoolAcademicsHub({ initial }: { initial: SchoolAcademicsData }) {
    const [d, setD] = useState<SchoolAcademicsData>(initial);
    const [tab, setTab] = useState<"classes" | "subjects" | "exams" | "results" | "timetable" | "candidates">("results");
    const [notice, setNotice] = useState("");
    const [busy, setBusy] = useState(false);

    const [ttForm, setTtForm] = useState({ class_id: "", academic_year: String(new Date().getFullYear()), term: "Term 1", periods_per_day: "6" });
    const [candForm, setCandForm] = useState({ exam_id: "", student_id: "", board: "ZIMSEC", centre_number: "", subjects_csv: "" });

    const [classForm, setClassForm] = useState({ code: "", name: "", level: "o_level", stream: "A", division_id: "", capacity: "40", class_teacher: "" });
    const [subjectForm, setSubjectForm] = useState({ code: "", name: "", level: "o_level", board: "ZIMSEC", department: "Sciences", is_compulsory: false });
    const [examForm, setExamForm] = useState({ code: "", name: "", academic_year: String(new Date().getFullYear()), term: "Term 1", exam_type: "end_of_term" });
    const [markForm, setMarkForm] = useState({ exam_id: "", student_id: "", subject_id: "", score: "", max_score: "100", teacher_comment: "" });

    const reload = async () => {
        const res = await axios.get("/education/academics/overview");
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

    return (
        <div className="suite-page">
            <div className="stat-grid" style={{ marginBottom: 16 }}>
                <section className="stat-card">
                    <div><span>Classes / Forms</span><GraduationCap size={17} /></div>
                    <strong>{d.kpis.classes_count}</strong>
                    <small>Active teaching streams</small>
                </section>
                <section className="stat-card">
                    <div><span>Subjects (ZIMSEC / HEXCO)</span><BookOpen size={17} /></div>
                    <strong>{d.kpis.subjects_count}</strong>
                    <small>Curriculum catalog</small>
                </section>
                <section className="stat-card">
                    <div><span>Pass Rate (A–C)</span><Award size={17} /></div>
                    <strong>{d.kpis.pass_rate_pct}%</strong>
                    <small>{d.kpis.results_count} graded mark(s)</small>
                </section>
                <section className="stat-card">
                    <div><span>Average Score</span><Award size={17} /></div>
                    <strong>{d.kpis.average_score}%</strong>
                    <small>{d.kpis.exams_count} examination(s)</small>
                </section>
            </div>

            {notice && <div className="banner-info" style={{ marginBottom: 12 }}>{notice}</div>}

            <div className="erp-tabs" style={{ marginBottom: 16 }}>
                <button type="button" className={`erp-tab${tab === "results" ? " is-active" : ""}`} onClick={() => setTab("results")}>Marks &amp; Report Cards</button>
                <button type="button" className={`erp-tab${tab === "timetable" ? " is-active" : ""}`} onClick={() => setTab("timetable")}><CalendarDays size={14} style={{ marginRight: 4, verticalAlign: -2 }} /> Timetable Builder</button>
                <button type="button" className={`erp-tab${tab === "candidates" ? " is-active" : ""}`} onClick={() => setTab("candidates")}>ZIMSEC / HEXCO Candidates</button>
                <button type="button" className={`erp-tab${tab === "exams" ? " is-active" : ""}`} onClick={() => setTab("exams")}>Examinations</button>
                <button type="button" className={`erp-tab${tab === "classes" ? " is-active" : ""}`} onClick={() => setTab("classes")}>Classes &amp; Streams</button>
                <button type="button" className={`erp-tab${tab === "subjects" ? " is-active" : ""}`} onClick={() => setTab("subjects")}>Subjects &amp; Curriculum</button>
            </div>

            {tab === "classes" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Create Class / Form / Stream</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 10 }}>
                            <input placeholder="Code (e.g. F4A)" value={classForm.code} onChange={(e) => setClassForm({ ...classForm, code: e.target.value })} />
                            <input placeholder="Class Name (e.g. Form 4 Blue)" value={classForm.name} onChange={(e) => setClassForm({ ...classForm, name: e.target.value })} />
                            <select value={classForm.level} onChange={(e) => setClassForm({ ...classForm, level: e.target.value })}>
                                <option value="primary">Primary</option>
                                <option value="o_level">O-Level</option>
                                <option value="a_level">A-Level</option>
                                <option value="college">College / Tertiary</option>
                            </select>
                            {d.divisions.length > 0 && (
                                <select value={classForm.division_id} onChange={(e) => setClassForm({ ...classForm, division_id: e.target.value })}>
                                    <option value="">Division (Optional)…</option>
                                    {d.divisions.map((dv) => <option key={dv.id} value={dv.id}>{dv.code} · {dv.name}</option>)}
                                </select>
                            )}
                            <input placeholder="Class Teacher" value={classForm.class_teacher} onChange={(e) => setClassForm({ ...classForm, class_teacher: e.target.value })} />
                            <input type="number" placeholder="Capacity" value={classForm.capacity} onChange={(e) => setClassForm({ ...classForm, capacity: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !classForm.code || !classForm.name} onClick={() => void submit("/education/classes", classForm, () => setClassForm({ code: "", name: "", level: "o_level", stream: "A", division_id: "", capacity: "40", class_teacher: "" }))}>
                                Save Class
                            </button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Active Classes</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code</th><th>Class</th><th>Level</th><th>Class Teacher</th><th>Capacity</th></tr></thead>
                                <tbody>
                                    {d.classes.map((c) => (
                                        <tr key={c.id}>
                                            <td><strong>{c.code}</strong></td>
                                            <td>{c.name}</td>
                                            <td>{c.level}</td>
                                            <td>{c.class_teacher || "—"}</td>
                                            <td>{c.capacity}</td>
                                        </tr>
                                    ))}
                                    {!d.classes.length && <tr><td colSpan={5} className="muted">No classes created yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "subjects" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Add Curriculum Subject</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 10 }}>
                            <input placeholder="Code (e.g. MATH-4004)" value={subjectForm.code} onChange={(e) => setSubjectForm({ ...subjectForm, code: e.target.value })} />
                            <input placeholder="Subject Name *" value={subjectForm.name} onChange={(e) => setSubjectForm({ ...subjectForm, name: e.target.value })} />
                            <select value={subjectForm.board} onChange={(e) => setSubjectForm({ ...subjectForm, board: e.target.value })}>
                                <option value="ZIMSEC">ZIMSEC</option>
                                <option value="Cambridge">Cambridge</option>
                                <option value="HEXCO">HEXCO</option>
                                <option value="Internal">Internal / University</option>
                            </select>
                            <select value={subjectForm.level} onChange={(e) => setSubjectForm({ ...subjectForm, level: e.target.value })}>
                                <option value="primary">Primary</option>
                                <option value="o_level">O-Level</option>
                                <option value="a_level">A-Level</option>
                                <option value="college">College / Tertiary</option>
                            </select>
                            <input placeholder="Department" value={subjectForm.department} onChange={(e) => setSubjectForm({ ...subjectForm, department: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !subjectForm.code || !subjectForm.name} onClick={() => void submit("/education/subjects", subjectForm, () => setSubjectForm({ code: "", name: "", level: "o_level", board: "ZIMSEC", department: "Sciences", is_compulsory: false }))}>
                                Save Subject
                            </button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Subjects Catalog</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code</th><th>Subject</th><th>Board</th><th>Level</th><th>Department</th></tr></thead>
                                <tbody>
                                    {d.subjects.map((s) => (
                                        <tr key={s.id}>
                                            <td><strong>{s.code}</strong></td>
                                            <td>{s.name}</td>
                                            <td><span className="pill">{s.board}</span></td>
                                            <td>{s.level}</td>
                                            <td>{s.department || "—"}</td>
                                        </tr>
                                    ))}
                                    {!d.subjects.length && <tr><td colSpan={5} className="muted">No subjects added yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "exams" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Create Examination Session</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 10 }}>
                            <input placeholder="Code (e.g. T1-2026)" value={examForm.code} onChange={(e) => setExamForm({ ...examForm, code: e.target.value })} />
                            <input placeholder="Exam Name *" value={examForm.name} onChange={(e) => setExamForm({ ...examForm, name: e.target.value })} />
                            <select value={examForm.term} onChange={(e) => setExamForm({ ...examForm, term: e.target.value })}>
                                <option value="Term 1">Term 1</option>
                                <option value="Term 2">Term 2</option>
                                <option value="Term 3">Term 3</option>
                            </select>
                            <select value={examForm.exam_type} onChange={(e) => setExamForm({ ...examForm, exam_type: e.target.value })}>
                                <option value="end_of_term">End of Term</option>
                                <option value="mid_term">Mid-Term</option>
                                <option value="mock">ZIMSEC Mock</option>
                                <option value="coursework">Coursework / CALA</option>
                            </select>
                            <button type="button" className="primary" disabled={busy || !examForm.code || !examForm.name} onClick={() => void submit("/education/exams", examForm, () => setExamForm({ code: "", name: "", academic_year: String(new Date().getFullYear()), term: "Term 1", exam_type: "end_of_term" }))}>
                                Create Exam
                            </button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Examinations</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Code</th><th>Name</th><th>Term / Year</th><th>Type</th><th>Status</th></tr></thead>
                                <tbody>
                                    {d.exams.map((ex) => (
                                        <tr key={ex.id}>
                                            <td><strong>{ex.code}</strong></td>
                                            <td>{ex.name}</td>
                                            <td>{ex.term} · {ex.academic_year}</td>
                                            <td>{ex.exam_type}</td>
                                            <td><span className="pill">{ex.status}</span></td>
                                        </tr>
                                    ))}
                                    {!d.exams.length && <tr><td colSpan={5} className="muted">No examinations yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "results" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Record Mark (Auto-Grades ZIMSEC A–U &amp; Points)</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(155px, 1fr))", gap: 10 }}>
                            <select value={markForm.exam_id} onChange={(e) => setMarkForm({ ...markForm, exam_id: e.target.value })}>
                                <option value="">Select Exam…</option>
                                {d.exams.map((ex) => <option key={ex.id} value={ex.id}>{ex.name} ({ex.term})</option>)}
                            </select>
                            <select value={markForm.student_id} onChange={(e) => setMarkForm({ ...markForm, student_id: e.target.value })}>
                                <option value="">Select Student…</option>
                                {d.students.map((s) => <option key={s.id} value={s.id}>{s.admission_number} · {s.full_name}</option>)}
                            </select>
                            <select value={markForm.subject_id} onChange={(e) => setMarkForm({ ...markForm, subject_id: e.target.value })}>
                                <option value="">Select Subject…</option>
                                {d.subjects.map((sub) => <option key={sub.id} value={sub.id}>{sub.code} · {sub.name}</option>)}
                            </select>
                            <input type="number" step="0.5" placeholder="Score (e.g. 82)" value={markForm.score} onChange={(e) => setMarkForm({ ...markForm, score: e.target.value })} />
                            <input placeholder="Comment (optional)" value={markForm.teacher_comment} onChange={(e) => setMarkForm({ ...markForm, teacher_comment: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !markForm.exam_id || !markForm.student_id || !markForm.subject_id || markForm.score === ""} onClick={() => void submit("/education/results", markForm, () => setMarkForm({ ...markForm, score: "", teacher_comment: "" }))}>
                                Save Mark
                            </button>
                        </div>
                    </section>

                    <section className="panel">
                        <h3>Graded Results &amp; Printable Performance Reports</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Exam</th><th>Student</th><th>Subject</th><th>Score</th><th>Grade / Pts</th><th>Report Card</th></tr></thead>
                                <tbody>
                                    {d.results.map((r) => (
                                        <tr key={r.id}>
                                            <td>{r.exam_name}<br /><small className="muted">{r.term}</small></td>
                                            <td><strong>{r.student_name}</strong><br /><small className="muted">{r.admission_number}</small></td>
                                            <td>{r.subject_name}</td>
                                            <td>{r.score} / {r.max_score}</td>
                                            <td><span className="pill"><strong>{r.grade}</strong> ({r.points} pts)</span></td>
                                            <td>
                                                <a href={`/education/report-card/${r.exam_id}/${r.student_id}`} target="_blank" rel="noreferrer" style={{ display: "inline-flex", alignItems: "center", gap: 4, color: "#0d5c46", fontWeight: 600 }}>
                                                    <Printer size={14} /> PDF Report
                                                </a>
                                            </td>
                                        </tr>
                                    ))}
                                    {!d.results.length && <tr><td colSpan={6} className="muted">No marks entered yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}

            {tab === "timetable" && (() => {
                const days = ["Mon", "Tue", "Wed", "Thu", "Fri"];
                const slots = d.timetable?.slots || [];
                const activeClassId = Number(ttForm.class_id || (d.classes[0]?.id ?? 0));
                const classSlots = slots.filter((s) => Number(s.class_id) === activeClassId);
                const maxPeriod = Math.max(6, ...classSlots.map((s) => Number(s.period_number || 0)));
                const cellMap = new Map(classSlots.map((s) => [`${s.day_of_week}-${s.period_number}`, s]));

                return (
                    <div style={{ display: "grid", gap: 16 }}>
                        <section className="panel">
                            <h3>Conflict-Free Auto Timetable Generator</h3>
                            <p className="muted" style={{ fontSize: 13, marginTop: 0 }}>Balances subjects evenly across Mon–Fri, avoids back-to-back repeats, and prevents teacher clashes across classes.</p>
                            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))", gap: 10 }}>
                                <select value={ttForm.class_id} onChange={(e) => setTtForm({ ...ttForm, class_id: e.target.value })}>
                                    <option value="">Select Class…</option>
                                    {d.classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </select>
                                <select value={ttForm.term} onChange={(e) => setTtForm({ ...ttForm, term: e.target.value })}>
                                    <option value="Term 1">Term 1</option>
                                    <option value="Term 2">Term 2</option>
                                    <option value="Term 3">Term 3</option>
                                </select>
                                <input type="number" min={4} max={8} placeholder="Periods/Day" value={ttForm.periods_per_day} onChange={(e) => setTtForm({ ...ttForm, periods_per_day: e.target.value })} />
                                <button type="button" className="primary" disabled={busy || !activeClassId} onClick={() => void submit("/education/timetable/generate", { ...ttForm, class_id: activeClassId })}>Auto-Generate Timetable</button>
                            </div>
                        </section>

                        <section className="panel">
                            <h3>Weekly Timetable Grid {activeClassId ? `· ${d.classes.find((c) => Number(c.id) === activeClassId)?.name || ""}` : ""}</h3>
                            <div className="table-wrap">
                                <table>
                                    <thead>
                                        <tr><th>Period</th>{days.map((dy) => <th key={dy}>{dy}</th>)}</tr>
                                    </thead>
                                    <tbody>
                                        {Array.from({ length: maxPeriod }, (_, i) => i + 1).map((p) => (
                                            <tr key={p}>
                                                <td><strong>P{p}</strong></td>
                                                {days.map((_, dIdx) => {
                                                    const slot = cellMap.get(`${dIdx + 1}-${p}`);
                                                    return (
                                                        <td key={dIdx}>
                                                            {slot ? (
                                                                <div>
                                                                    <strong>{slot.subject_name}</strong>
                                                                    <br />
                                                                    <small className="muted">{slot.teacher_name || "TBA"} · {slot.room || "—"}</small>
                                                                </div>
                                                            ) : <span className="muted">—</span>}
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </div>
                );
            })()}

            {tab === "candidates" && (
                <div style={{ display: "grid", gap: 16 }}>
                    <section className="panel">
                        <h3>Register ZIMSEC / HEXCO / Cambridge Exam Candidate</h3>
                        <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(155px, 1fr))", gap: 10 }}>
                            <select value={candForm.exam_id} onChange={(e) => setCandForm({ ...candForm, exam_id: e.target.value })}>
                                <option value="">Select Exam…</option>
                                {d.exams.map((ex) => <option key={ex.id} value={ex.id}>{ex.name}</option>)}
                            </select>
                            <select value={candForm.student_id} onChange={(e) => setCandForm({ ...candForm, student_id: e.target.value })}>
                                <option value="">Select Student…</option>
                                {d.students.map((s) => <option key={s.id} value={s.id}>{s.admission_number} · {s.full_name}</option>)}
                            </select>
                            <select value={candForm.board} onChange={(e) => setCandForm({ ...candForm, board: e.target.value })}>
                                <option value="ZIMSEC">ZIMSEC</option>
                                <option value="HEXCO">HEXCO</option>
                                <option value="Cambridge">Cambridge</option>
                            </select>
                            <input placeholder="Centre # (e.g. 040123)" value={candForm.centre_number} onChange={(e) => setCandForm({ ...candForm, centre_number: e.target.value })} />
                            <input placeholder="Subjects (Maths, Eng, Sci)" value={candForm.subjects_csv} onChange={(e) => setCandForm({ ...candForm, subjects_csv: e.target.value })} />
                            <button type="button" className="primary" disabled={busy || !candForm.exam_id || !candForm.student_id} onClick={() => void submit("/education/candidates", candForm, () => setCandForm({ ...candForm, subjects_csv: "" }))}>Register Candidate</button>
                        </div>
                    </section>
                    <section className="panel">
                        <h3>Registered Candidates &amp; Fee Clearance</h3>
                        <div className="table-wrap">
                            <table>
                                <thead><tr><th>Candidate #</th><th>Student</th><th>Exam</th><th>Board</th><th>Subjects</th><th>Fee Status</th><th>Status</th></tr></thead>
                                <tbody>
                                    {(d.p3?.candidates || []).map((c) => (
                                        <tr key={c.id}>
                                            <td><strong>{c.candidate_number}</strong></td>
                                            <td>{c.student_name}<br /><small className="muted">{c.admission_number}</small></td>
                                            <td>{c.exam_name}</td>
                                            <td>{c.board}</td>
                                            <td>{c.subjects_csv || "—"}</td>
                                            <td><span className="pill">{c.exam_fee_status}</span></td>
                                            <td><span className="pill">{c.status}</span></td>
                                        </tr>
                                    ))}
                                    {!(d.p3?.candidates || []).length && <tr><td colSpan={7} className="muted">No exam candidates registered yet.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            )}
        </div>
    );
}
