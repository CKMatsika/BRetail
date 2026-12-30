<?php

namespace App\Http\Controllers;

use App\Services\Suite\EducationService;
use Illuminate\Http\Request;

class EducationController extends Controller
{
    public function sisOverview(EducationService $service)
    {
        return response()->json(['data' => $service->sisOverview()]);
    }

    public function academicsOverview(EducationService $service)
    {
        return response()->json(['data' => $service->academicsOverview()]);
    }

    public function storeStudent(Request $request, EducationService $service)
    {
        $data = $request->validate([
            'admission_number' => 'nullable|string|max:40',
            'full_name' => 'required|string|max:140',
            'date_of_birth' => 'nullable|date',
            'gender' => 'nullable|string|max:20',
            'national_id' => 'nullable|string|max:40',
            'student_type' => 'nullable|in:day,boarder',
            'class_id' => 'nullable|integer',
            'guardian_id' => 'nullable|integer',
            'guardian_name' => 'nullable|string|max:140',
            'guardian_phone' => 'nullable|string|max:40',
            'guardian_email' => 'nullable|email|max:140',
            'hostel_id' => 'nullable|integer',
            'bed_label' => 'nullable|string|max:40',
            'house' => 'nullable|string|max:60',
            'funding_type' => 'nullable|in:self,beam,scholarship,sponsor',
            'medical_notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->createStudent($data), 'message' => 'Student enrolled successfully.']);
    }

    public function storeAdmission(Request $request, EducationService $service)
    {
        $data = $request->validate([
            'applicant_name' => 'required|string|max:140',
            'date_of_birth' => 'nullable|date',
            'gender' => 'nullable|string|max:20',
            'applying_level' => 'nullable|string|max:40',
            'target_class_id' => 'nullable|integer',
            'student_type' => 'nullable|in:day,boarder',
            'guardian_name' => 'required|string|max:140',
            'guardian_phone' => 'nullable|string|max:40',
            'guardian_email' => 'nullable|email|max:140',
            'previous_school' => 'nullable|string|max:140',
            'entry_results' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $service->createAdmission($data), 'message' => 'Admission application logged.']);
    }

    public function enrollAdmission(int $id, EducationService $service)
    {
        return response()->json(['data' => $service->enrollAdmission($id), 'message' => 'Applicant admitted and enrolled as an active student.']);
    }

    public function storeHostel(Request $request, EducationService $service)
    {
        $data = $request->validate([
            'code' => 'required|string|max:32',
            'name' => 'required|string|max:120',
            'gender' => 'nullable|in:boys,girls,mixed',
            'matron_name' => 'nullable|string|max:120',
            'total_beds' => 'required|integer|min:0',
        ]);

        return response()->json(['data' => $service->createHostel($data), 'message' => 'Boarding hostel saved.']);
    }

    public function markAttendance(Request $request, EducationService $service)
    {
        $data = $request->validate([
            'student_id' => 'required|integer',
            'class_id' => 'nullable|integer',
            'attendance_date' => 'nullable|date',
            'status' => 'required|in:present,absent,late,excused',
            'reason' => 'nullable|string|max:255',
        ]);
        $service->markAttendance($data);

        return response()->json(['message' => 'Attendance recorded.']);
    }

    public function storeClass(Request $request, EducationService $service)
    {
        $data = $request->validate([
            'code' => 'required|string|max:32',
            'name' => 'required|string|max:120',
            'level' => 'nullable|string|max:40',
            'stream' => 'nullable|string|max:40',
            'division_id' => 'nullable|integer',
            'academic_year' => 'nullable|string|max:16',
            'capacity' => 'nullable|integer|min:1',
            'class_teacher' => 'nullable|string|max:120',
        ]);

        return response()->json(['data' => $service->createClass($data), 'message' => 'Class created.']);
    }

    public function storeSubject(Request $request, EducationService $service)
    {
        $data = $request->validate([
            'code' => 'required|string|max:32',
            'name' => 'required|string|max:120',
            'level' => 'nullable|string|max:40',
            'board' => 'nullable|string|max:40',
            'department' => 'nullable|string|max:80',
            'is_compulsory' => 'nullable|boolean',
        ]);

        return response()->json(['data' => $service->createSubject($data), 'message' => 'Subject created.']);
    }

    public function storeExam(Request $request, EducationService $service)
    {
        $data = $request->validate([
            'code' => 'required|string|max:32',
            'name' => 'required|string|max:140',
            'academic_year' => 'nullable|string|max:16',
            'term' => 'nullable|string|max:24',
            'exam_type' => 'nullable|string|max:40',
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date',
        ]);

        return response()->json(['data' => $service->createExam($data), 'message' => 'Exam created.']);
    }

    public function storeResult(Request $request, EducationService $service)
    {
        $data = $request->validate([
            'exam_id' => 'required|integer',
            'student_id' => 'required|integer',
            'subject_id' => 'required|integer',
            'score' => 'required|numeric|min:0|max:200',
            'max_score' => 'nullable|numeric|min:1|max:200',
            'teacher_comment' => 'nullable|string|max:255',
        ]);

        return response()->json(['data' => $service->recordResult($data), 'message' => 'Exam mark saved & graded.']);
    }

    public function reportCard(int $examId, int $studentId, EducationService $service)
    {
        return view('education.report-card', $service->reportCardData($examId, $studentId));
    }
}
