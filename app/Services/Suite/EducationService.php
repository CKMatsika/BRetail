<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;

final class EducationService
{
    private function tenantId(): int
    {
        return app(TenantContext::class)->requireId();
    }

    /**
     * Calculate ZIMSEC-style letter grade & points from percentage score.
     *
     * @return array{grade: string, points: int}
     */
    public function computeGrade(float $score, float $maxScore = 100.0): array
    {
        $pct = $maxScore > 0 ? ($score / $maxScore) * 100.0 : 0.0;

        return match (true) {
            $pct >= 75 => ['grade' => 'A', 'points' => 5],
            $pct >= 65 => ['grade' => 'B', 'points' => 4],
            $pct >= 50 => ['grade' => 'C', 'points' => 3],
            $pct >= 40 => ['grade' => 'D', 'points' => 2],
            $pct >= 30 => ['grade' => 'E', 'points' => 1],
            default => ['grade' => 'U', 'points' => 0],
        };
    }

    public function sisOverview(): array
    {
        $tid = $this->tenantId();

        $classes = DB::table('school_classes')->where('tenant_id', $tid)->orderBy('level')->orderBy('name')->get();
        $hostels = DB::table('school_hostels')->where('tenant_id', $tid)->orderBy('name')->get();
        $guardians = DB::table('school_guardians')->where('tenant_id', $tid)->orderBy('full_name')->get();
        $students = DB::table('school_students')
            ->leftJoin('school_classes', 'school_students.class_id', '=', 'school_classes.id')
            ->leftJoin('school_guardians', 'school_students.guardian_id', '=', 'school_guardians.id')
            ->leftJoin('school_hostels', 'school_students.hostel_id', '=', 'school_hostels.id')
            ->where('school_students.tenant_id', $tid)
            ->select(
                'school_students.*',
                'school_classes.name as class_name',
                'school_guardians.full_name as guardian_name',
                'school_guardians.phone as guardian_phone',
                'school_hostels.name as hostel_name',
            )
            ->orderByDesc('school_students.id')
            ->get();

        $admissions = DB::table('school_admissions')
            ->where('tenant_id', $tid)
            ->orderByDesc('id')
            ->get();

        $today = AccountingLedger::today();
        $attendanceToday = DB::table('school_attendance')
            ->where('tenant_id', $tid)
            ->where('attendance_date', $today)
            ->get();

        $presentCount = $attendanceToday->whereIn('status', ['present', 'late'])->count();
        $attendanceRate = $attendanceToday->count() > 0 ? round(($presentCount / $attendanceToday->count()) * 100, 1) : 0.0;

        return [
            'kpis' => [
                'total_students' => $students->where('status', 'active')->count(),
                'boarders_count' => $students->where('status', 'active')->where('student_type', 'boarder')->count(),
                'pending_admissions' => $admissions->where('status', 'pending')->count(),
                'beam_scholarship_count' => $students->whereIn('funding_type', ['beam', 'scholarship', 'sponsor'])->count(),
                'total_beds' => (int) $hostels->sum('total_beds'),
                'occupied_beds' => (int) $hostels->sum('occupied_beds'),
                'attendance_today_rate' => $attendanceRate,
            ],
            'students' => $students,
            'guardians' => $guardians,
            'classes' => $classes,
            'hostels' => $hostels,
            'admissions' => $admissions,
            'attendance_today' => $attendanceToday,
            'today' => $today,
            'fees' => app(EducationPhase2Service::class)->feesOverview(),
            'p3' => app(EducationPhase3Service::class)->sisExtras(),
        ];
    }

    public function academicsOverview(): array
    {
        $tid = $this->tenantId();
        $classes = DB::table('school_classes')->where('tenant_id', $tid)->orderBy('level')->orderBy('name')->get();
        $subjects = DB::table('school_subjects')->where('tenant_id', $tid)->orderBy('level')->orderBy('name')->get();
        $exams = DB::table('school_exams')->where('tenant_id', $tid)->orderByDesc('id')->get();
        $students = DB::table('school_students')
            ->leftJoin('school_classes', 'school_students.class_id', '=', 'school_classes.id')
            ->where('school_students.tenant_id', $tid)
            ->where('school_students.status', 'active')
            ->select('school_students.id', 'school_students.admission_number', 'school_students.full_name', 'school_students.class_id', 'school_classes.name as class_name')
            ->orderBy('school_students.full_name')
            ->get();

        $results = DB::table('school_results')
            ->join('school_students', 'school_results.student_id', '=', 'school_students.id')
            ->join('school_subjects', 'school_results.subject_id', '=', 'school_subjects.id')
            ->join('school_exams', 'school_results.exam_id', '=', 'school_exams.id')
            ->where('school_results.tenant_id', $tid)
            ->select(
                'school_results.*',
                'school_students.full_name as student_name',
                'school_students.admission_number',
                'school_subjects.name as subject_name',
                'school_subjects.code as subject_code',
                'school_exams.name as exam_name',
                'school_exams.term',
            )
            ->orderByDesc('school_results.id')
            ->limit(250)
            ->get();

        $passCount = $results->whereIn('grade', ['A', 'B', 'C'])->count();
        $passRate = $results->count() > 0 ? round(($passCount / $results->count()) * 100, 1) : 0.0;
        $avgScore = $results->count() > 0 ? round((float) $results->avg('score'), 1) : 0.0;

        $divisions = DB::table('divisions')->where('tenant_id', $tid)->orderBy('code')->get(['id', 'code', 'name']);

        return [
            'kpis' => [
                'classes_count' => $classes->count(),
                'subjects_count' => $subjects->count(),
                'exams_count' => $exams->count(),
                'results_count' => $results->count(),
                'pass_rate_pct' => $passRate,
                'average_score' => $avgScore,
            ],
            'classes' => $classes,
            'subjects' => $subjects,
            'exams' => $exams,
            'students' => $students,
            'results' => $results,
            'divisions' => $divisions,
            'timetable' => app(EducationPhase2Service::class)->timetableOverview(),
            'p3' => app(EducationPhase3Service::class)->academicsExtras(),
        ];
    }

    public function createClass(array $data): object
    {
        $tid = $this->tenantId();
        $id = DB::table('school_classes')->insertGetId([
            'tenant_id' => $tid,
            'division_id' => ! empty($data['division_id']) ? (int) $data['division_id'] : null,
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'level' => $data['level'] ?? 'o_level',
            'stream' => $data['stream'] ?? null,
            'academic_year' => $data['academic_year'] ?? date('Y'),
            'capacity' => (int) ($data['capacity'] ?? 40),
            'class_teacher' => $data['class_teacher'] ?? null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Audit::record('school.class_created', (string) $id, ['code' => $data['code']]);

        return DB::table('school_classes')->where('id', $id)->first();
    }

    public function createSubject(array $data): object
    {
        $tid = $this->tenantId();
        $id = DB::table('school_subjects')->insertGetId([
            'tenant_id' => $tid,
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'level' => $data['level'] ?? 'o_level',
            'board' => $data['board'] ?? 'ZIMSEC',
            'department' => $data['department'] ?? null,
            'is_compulsory' => (bool) ($data['is_compulsory'] ?? false),
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Audit::record('school.subject_created', (string) $id, ['code' => $data['code']]);

        return DB::table('school_subjects')->where('id', $id)->first();
    }

    public function createHostel(array $data): object
    {
        $tid = $this->tenantId();
        $id = DB::table('school_hostels')->insertGetId([
            'tenant_id' => $tid,
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'gender' => $data['gender'] ?? 'mixed',
            'matron_name' => $data['matron_name'] ?? null,
            'total_beds' => (int) ($data['total_beds'] ?? 0),
            'occupied_beds' => 0,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('school_hostels')->where('id', $id)->first();
    }

    public function createStudent(array $data): object
    {
        $tid = $this->tenantId();

        return DB::transaction(function () use ($tid, $data) {
            $guardianId = ! empty($data['guardian_id']) ? (int) $data['guardian_id'] : null;
            if (! $guardianId && ! empty($data['guardian_name'])) {
                $guardianId = DB::table('school_guardians')->insertGetId([
                    'tenant_id' => $tid,
                    'full_name' => trim($data['guardian_name']),
                    'relationship' => $data['guardian_relationship'] ?? 'parent',
                    'phone' => $data['guardian_phone'] ?? null,
                    'email' => $data['guardian_email'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $admNo = ! empty($data['admission_number'])
                ? strtoupper(trim($data['admission_number']))
                : 'STU-'.date('Y').'-'.str_pad((string) (DB::table('school_students')->where('tenant_id', $tid)->count() + 1), 4, '0', STR_PAD_LEFT);

            $hostelId = ! empty($data['hostel_id']) ? (int) $data['hostel_id'] : null;

            $id = DB::table('school_students')->insertGetId([
                'tenant_id' => $tid,
                'admission_number' => $admNo,
                'full_name' => trim($data['full_name']),
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender' => $data['gender'] ?? null,
                'national_id' => $data['national_id'] ?? null,
                'student_type' => $data['student_type'] ?? 'day',
                'class_id' => ! empty($data['class_id']) ? (int) $data['class_id'] : null,
                'guardian_id' => $guardianId,
                'hostel_id' => $hostelId,
                'bed_label' => $data['bed_label'] ?? null,
                'house' => $data['house'] ?? null,
                'funding_type' => $data['funding_type'] ?? 'self',
                'status' => 'active',
                'medical_notes' => $data['medical_notes'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($hostelId) {
                DB::table('school_hostels')->where('tenant_id', $tid)->where('id', $hostelId)->increment('occupied_beds');
            }

            Audit::record('school.student_enrolled', (string) $id, ['admission_number' => $admNo]);

            return DB::table('school_students')->where('id', $id)->first();
        });
    }

    public function createAdmission(array $data): object
    {
        $tid = $this->tenantId();
        $ref = 'ADM-'.date('Y').'-'.str_pad((string) (DB::table('school_admissions')->where('tenant_id', $tid)->count() + 1), 4, '0', STR_PAD_LEFT);
        $id = DB::table('school_admissions')->insertGetId([
            'tenant_id' => $tid,
            'application_ref' => $ref,
            'applicant_name' => trim($data['applicant_name']),
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'gender' => $data['gender'] ?? null,
            'applying_level' => $data['applying_level'] ?? 'o_level',
            'target_class_id' => ! empty($data['target_class_id']) ? (int) $data['target_class_id'] : null,
            'student_type' => $data['student_type'] ?? 'day',
            'guardian_name' => trim($data['guardian_name']),
            'guardian_phone' => $data['guardian_phone'] ?? null,
            'guardian_email' => $data['guardian_email'] ?? null,
            'previous_school' => $data['previous_school'] ?? null,
            'entry_results' => $data['entry_results'] ?? null,
            'status' => 'pending',
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('school_admissions')->where('id', $id)->first();
    }

    public function enrollAdmission(int $admissionId): object
    {
        $tid = $this->tenantId();

        return DB::transaction(function () use ($tid, $admissionId) {
            $adm = DB::table('school_admissions')->where('tenant_id', $tid)->where('id', $admissionId)->first();
            abort_unless($adm, 404);
            if ($adm->status === 'enrolled' && $adm->enrolled_student_id) {
                return DB::table('school_students')->where('id', $adm->enrolled_student_id)->first();
            }

            $student = $this->createStudent([
                'full_name' => $adm->applicant_name,
                'date_of_birth' => $adm->date_of_birth,
                'gender' => $adm->gender,
                'student_type' => $adm->student_type,
                'class_id' => $adm->target_class_id,
                'guardian_name' => $adm->guardian_name,
                'guardian_phone' => $adm->guardian_phone,
                'guardian_email' => $adm->guardian_email,
            ]);

            DB::table('school_admissions')->where('id', $admissionId)->update([
                'status' => 'enrolled',
                'enrolled_student_id' => $student->id,
                'updated_at' => now(),
            ]);

            Audit::record('school.admission_enrolled', (string) $admissionId, ['student_id' => $student->id]);

            return $student;
        });
    }

    public function markAttendance(array $data): void
    {
        $tid = $this->tenantId();
        $date = $data['attendance_date'] ?? AccountingLedger::today();

        DB::table('school_attendance')->updateOrInsert(
            [
                'tenant_id' => $tid,
                'student_id' => (int) $data['student_id'],
                'attendance_date' => $date,
            ],
            [
                'class_id' => ! empty($data['class_id']) ? (int) $data['class_id'] : null,
                'status' => $data['status'] ?? 'present',
                'reason' => $data['reason'] ?? null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    public function createExam(array $data): object
    {
        $tid = $this->tenantId();
        $id = DB::table('school_exams')->insertGetId([
            'tenant_id' => $tid,
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'academic_year' => $data['academic_year'] ?? date('Y'),
            'term' => $data['term'] ?? 'Term 1',
            'exam_type' => $data['exam_type'] ?? 'end_of_term',
            'starts_on' => $data['starts_on'] ?? null,
            'ends_on' => $data['ends_on'] ?? null,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('school_exams')->where('id', $id)->first();
    }

    public function recordResult(array $data): object
    {
        $tid = $this->tenantId();
        $score = (float) $data['score'];
        $max = (float) ($data['max_score'] ?? 100);
        $computed = $this->computeGrade($score, $max);

        DB::table('school_results')->updateOrInsert(
            [
                'tenant_id' => $tid,
                'exam_id' => (int) $data['exam_id'],
                'student_id' => (int) $data['student_id'],
                'subject_id' => (int) $data['subject_id'],
            ],
            [
                'score' => $score,
                'max_score' => $max,
                'grade' => $computed['grade'],
                'points' => $computed['points'],
                'teacher_comment' => $data['teacher_comment'] ?? null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return DB::table('school_results')
            ->where('tenant_id', $tid)
            ->where('exam_id', (int) $data['exam_id'])
            ->where('student_id', (int) $data['student_id'])
            ->where('subject_id', (int) $data['subject_id'])
            ->first();
    }

    public function reportCardData(int $examId, int $studentId): array
    {
        $tid = $this->tenantId();
        $company = Company::firstOrFail();
        $exam = DB::table('school_exams')->where('tenant_id', $tid)->where('id', $examId)->first();
        $student = DB::table('school_students')
            ->leftJoin('school_classes', 'school_students.class_id', '=', 'school_classes.id')
            ->leftJoin('school_guardians', 'school_students.guardian_id', '=', 'school_guardians.id')
            ->where('school_students.tenant_id', $tid)
            ->where('school_students.id', $studentId)
            ->select('school_students.*', 'school_classes.name as class_name', 'school_guardians.full_name as guardian_name')
            ->first();

        abort_unless($exam && $student, 404);

        $rows = DB::table('school_results')
            ->join('school_subjects', 'school_results.subject_id', '=', 'school_subjects.id')
            ->where('school_results.tenant_id', $tid)
            ->where('school_results.exam_id', $examId)
            ->where('school_results.student_id', $studentId)
            ->select('school_results.*', 'school_subjects.code as subject_code', 'school_subjects.name as subject_name', 'school_subjects.board')
            ->orderBy('school_subjects.name')
            ->get();

        return [
            'company' => $company,
            'exam' => $exam,
            'student' => $student,
            'rows' => $rows,
            'average' => $rows->count() > 0 ? round((float) $rows->avg('score'), 1) : 0.0,
            'total_points' => (int) $rows->sum('points'),
            'passes' => $rows->whereIn('grade', ['A', 'B', 'C'])->count(),
        ];
    }
}
