<?php

namespace App\Services\Suite;

use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;

final class EducationPhase3Service
{
    private function tenantId(): int
    {
        return app(TenantContext::class)->requireId();
    }

    public function sisExtras(): array
    {
        $tid = $this->tenantId();

        $welfare = DB::table('school_welfare_logs')
            ->join('school_students', 'school_welfare_logs.student_id', '=', 'school_students.id')
            ->where('school_welfare_logs.tenant_id', $tid)
            ->select('school_welfare_logs.*', 'school_students.full_name as student_name', 'school_students.admission_number')
            ->orderByDesc('school_welfare_logs.id')
            ->limit(100)
            ->get();

        $books = DB::table('school_library_books')->where('tenant_id', $tid)->orderBy('title')->get();
        $loans = DB::table('school_library_loans')
            ->join('school_library_books', 'school_library_loans.book_id', '=', 'school_library_books.id')
            ->join('school_students', 'school_library_loans.student_id', '=', 'school_students.id')
            ->where('school_library_loans.tenant_id', $tid)
            ->select('school_library_loans.*', 'school_library_books.title as book_title', 'school_students.full_name as student_name', 'school_students.admission_number')
            ->orderByDesc('school_library_loans.id')
            ->limit(100)
            ->get();

        $routes = DB::table('school_transport_routes')->where('tenant_id', $tid)->orderBy('name')->get();
        $assignments = DB::table('school_transport_assignments')
            ->join('school_transport_routes', 'school_transport_assignments.route_id', '=', 'school_transport_routes.id')
            ->join('school_students', 'school_transport_assignments.student_id', '=', 'school_students.id')
            ->where('school_transport_assignments.tenant_id', $tid)
            ->select('school_transport_assignments.*', 'school_transport_routes.name as route_name', 'school_students.full_name as student_name', 'school_students.admission_number')
            ->orderBy('school_transport_routes.name')
            ->get();

        return [
            'welfare' => $welfare,
            'books' => $books,
            'loans' => $loans,
            'routes' => $routes,
            'assignments' => $assignments,
            'reminders' => $this->feeReminders($tid),
        ];
    }

    public function academicsExtras(): array
    {
        $tid = $this->tenantId();

        $candidates = DB::table('school_exam_candidates')
            ->join('school_students', 'school_exam_candidates.student_id', '=', 'school_students.id')
            ->join('school_exams', 'school_exam_candidates.exam_id', '=', 'school_exams.id')
            ->where('school_exam_candidates.tenant_id', $tid)
            ->select('school_exam_candidates.*', 'school_students.full_name as student_name', 'school_students.admission_number', 'school_exams.name as exam_name')
            ->orderByDesc('school_exam_candidates.id')
            ->limit(200)
            ->get();

        return ['candidates' => $candidates];
    }

    // ─── EXAM CANDIDATE REGISTRATION (ZIMSEC / HEXCO / Cambridge) ─────────────

    public function registerCandidate(array $data): object
    {
        $tid = $this->tenantId();
        $studentId = (int) $data['student_id'];
        $examId = (int) $data['exam_id'];

        // Auto-detect fee status from student fee ledger if not explicitly passed
        $feeStatus = $data['exam_fee_status'] ?? null;
        if (! $feeStatus) {
            $unpaid = DB::table('school_fee_invoices')
                ->where('tenant_id', $tid)
                ->where('student_id', $studentId)
                ->whereIn('status', ['unpaid', 'partial'])
                ->exists();
            $feeStatus = $unpaid ? 'pending' : 'paid';
        }

        $candNo = ! empty($data['candidate_number'])
            ? strtoupper(trim($data['candidate_number']))
            : strtoupper($data['board'] ?? 'ZIMSEC').'-'.str_pad((string) (DB::table('school_exam_candidates')->where('tenant_id', $tid)->count() + 1), 4, '0', STR_PAD_LEFT);

        DB::table('school_exam_candidates')->updateOrInsert(
            ['tenant_id' => $tid, 'exam_id' => $examId, 'student_id' => $studentId],
            [
                'board' => $data['board'] ?? 'ZIMSEC',
                'centre_number' => $data['centre_number'] ?? null,
                'candidate_number' => $candNo,
                'subjects_csv' => $data['subjects_csv'] ?? null,
                'exam_fee_status' => $feeStatus,
                'status' => $feeStatus === 'pending' ? 'registered' : 'confirmed',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return DB::table('school_exam_candidates')
            ->where('tenant_id', $tid)
            ->where('exam_id', $examId)
            ->where('student_id', $studentId)
            ->first();
    }

    // ─── BOARDING EXEAT, DISCIPLINE & SICKBAY WELFARE ─────────────────────────

    public function storeWelfareLog(array $data, string $recordedBy): object
    {
        $tid = $this->tenantId();
        $id = DB::table('school_welfare_logs')->insertGetId([
            'tenant_id' => $tid,
            'student_id' => (int) $data['student_id'],
            'log_type' => $data['log_type'],
            'category' => $data['category'] ?? null,
            'points' => (int) ($data['points'] ?? 0),
            'summary' => trim($data['summary']),
            'details' => $data['details'] ?? null,
            'destination' => $data['destination'] ?? null,
            'due_back_at' => ! empty($data['due_back_at']) ? $data['due_back_at'] : null,
            'parent_notified' => (bool) ($data['parent_notified'] ?? false),
            'status' => 'open',
            'recorded_by' => $recordedBy,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Audit::record('school.welfare_logged', (string) $id, ['type' => $data['log_type']]);

        return DB::table('school_welfare_logs')->where('id', $id)->first();
    }

    public function closeWelfareLog(int $id): object
    {
        $tid = $this->tenantId();
        $log = DB::table('school_welfare_logs')->where('tenant_id', $tid)->where('id', $id)->first();
        abort_unless($log, 404);

        DB::table('school_welfare_logs')->where('id', $id)->update([
            'status' => $log->log_type === 'exeat' ? 'returned' : 'closed',
            'returned_at' => $log->log_type === 'exeat' ? now() : $log->returned_at,
            'updated_at' => now(),
        ]);

        return DB::table('school_welfare_logs')->where('id', $id)->first();
    }

    // ─── LIBRARY & TEXTBOOK LENDING ───────────────────────────────────────────

    public function storeBook(array $data): object
    {
        $tid = $this->tenantId();
        $copies = max(1, (int) ($data['total_copies'] ?? 1));
        $id = DB::table('school_library_books')->insertGetId([
            'tenant_id' => $tid,
            'isbn' => $data['isbn'] ?? null,
            'title' => trim($data['title']),
            'author' => $data['author'] ?? null,
            'subject' => $data['subject'] ?? null,
            'total_copies' => $copies,
            'available_copies' => $copies,
            'replacement_usd' => (float) ($data['replacement_usd'] ?? 10.0),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('school_library_books')->where('id', $id)->first();
    }

    public function issueBook(array $data): object
    {
        $tid = $this->tenantId();

        return DB::transaction(function () use ($tid, $data) {
            $book = DB::table('school_library_books')->where('tenant_id', $tid)->where('id', (int) $data['book_id'])->first();
            abort_unless($book, 404, 'Book not found.');
            abort_if((int) $book->available_copies < 1, 422, 'No copies currently available for lending.');

            $id = DB::table('school_library_loans')->insertGetId([
                'tenant_id' => $tid,
                'book_id' => $book->id,
                'student_id' => (int) $data['student_id'],
                'issued_on' => AccountingLedger::today(),
                'due_on' => $data['due_on'] ?? now()->addDays(14)->toDateString(),
                'status' => 'issued',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('school_library_books')->where('id', $book->id)->decrement('available_copies');

            return DB::table('school_library_loans')->where('id', $id)->first();
        });
    }

    public function returnBook(int $loanId, float $fineUsd = 0.0): object
    {
        $tid = $this->tenantId();

        return DB::transaction(function () use ($tid, $loanId, $fineUsd) {
            $loan = DB::table('school_library_loans')->where('tenant_id', $tid)->where('id', $loanId)->first();
            abort_unless($loan, 404, 'Loan not found.');
            abort_if($loan->status === 'returned', 422, 'Book already returned.');

            $today = AccountingLedger::today();
            $computedFine = $fineUsd;
            if ($computedFine <= 0 && $loan->due_on && $today > $loan->due_on) {
                $daysLate = (int) now()->parse($loan->due_on)->diffInDays(now()->parse($today));
                $computedFine = round($daysLate * 0.50, 2);
            }

            DB::table('school_library_loans')->where('id', $loanId)->update([
                'returned_on' => $today,
                'fine_usd' => $computedFine,
                'status' => 'returned',
                'updated_at' => now(),
            ]);

            DB::table('school_library_books')->where('id', $loan->book_id)->increment('available_copies');

            return DB::table('school_library_loans')->where('id', $loanId)->first();
        });
    }

    // ─── SCHOOL TRANSPORT & BUS ROUTES ────────────────────────────────────────

    public function storeRoute(array $data): object
    {
        $tid = $this->tenantId();
        $id = DB::table('school_transport_routes')->insertGetId([
            'tenant_id' => $tid,
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'driver_name' => $data['driver_name'] ?? null,
            'vehicle_reg' => isset($data['vehicle_reg']) ? strtoupper(trim($data['vehicle_reg'])) : null,
            'capacity' => (int) ($data['capacity'] ?? 30),
            'term_fee_usd' => (float) ($data['term_fee_usd'] ?? 0),
            'stops_csv' => $data['stops_csv'] ?? null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('school_transport_routes')->where('id', $id)->first();
    }

    public function assignStudentRoute(array $data): object
    {
        $tid = $this->tenantId();
        DB::table('school_transport_assignments')->updateOrInsert(
            ['tenant_id' => $tid, 'student_id' => (int) $data['student_id']],
            [
                'route_id' => (int) $data['route_id'],
                'pickup_stop' => $data['pickup_stop'] ?? null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return DB::table('school_transport_assignments')
            ->where('tenant_id', $tid)
            ->where('student_id', (int) $data['student_id'])
            ->first();
    }

    // ─── WHATSAPP FEE REMINDER DRAFTS & MOPSE RETURN CSV ──────────────────────

    public function feeReminders(?int $tidOverride = null): array
    {
        $tid = $tidOverride ?? $this->tenantId();

        $rows = DB::table('school_fee_invoices')
            ->join('school_students', 'school_fee_invoices.student_id', '=', 'school_students.id')
            ->leftJoin('school_guardians', 'school_students.guardian_id', '=', 'school_guardians.id')
            ->where('school_fee_invoices.tenant_id', $tid)
            ->whereIn('school_fee_invoices.status', ['unpaid', 'partial'])
            ->select(
                'school_fee_invoices.invoice_number',
                'school_fee_invoices.term',
                'school_fee_invoices.net_due_usd',
                'school_fee_invoices.paid_usd',
                'school_students.full_name as student_name',
                'school_students.admission_number',
                'school_guardians.full_name as guardian_name',
                'school_guardians.phone as guardian_phone',
            )
            ->limit(100)
            ->get();

        return $rows->map(function ($r) {
            $bal = round(max(0, (float) $r->net_due_usd - (float) $r->paid_usd), 2);
            $phone = preg_replace('/\D/', '', (string) ($r->guardian_phone ?? ''));
            $msg = "Dear {$r->guardian_name}, reminder that {$r->student_name} ({$r->admission_number}) has an outstanding {$r->term} fee balance of USD ".number_format($bal, 2)." (Ref: {$r->invoice_number}). Thank you.";

            return [
                'invoice_number' => $r->invoice_number,
                'student_name' => $r->student_name,
                'guardian_name' => $r->guardian_name,
                'guardian_phone' => $r->guardian_phone,
                'balance_usd' => $bal,
                'message' => $msg,
                'whatsapp_url' => $phone ? 'https://wa.me/'.$phone.'?text='.rawurlencode($msg) : null,
            ];
        })->all();
    }

    public function mopseCsv(): string
    {
        $tid = $this->tenantId();
        $students = DB::table('school_students')->where('tenant_id', $tid)->get();
        $invoices = DB::table('school_fee_invoices')->where('tenant_id', $tid)->get();
        $results = DB::table('school_results')->where('tenant_id', $tid)->get();

        $male = $students->where('status', 'active')->filter(fn ($s) => strtolower((string) $s->gender) === 'male')->count();
        $female = $students->where('status', 'active')->filter(fn ($s) => strtolower((string) $s->gender) === 'female')->count();
        $boarders = $students->where('status', 'active')->where('student_type', 'boarder')->count();
        $beam = $students->where('status', 'active')->where('funding_type', 'beam')->count();
        $passes = $results->whereIn('grade', ['A', 'B', 'C'])->count();
        $passRate = $results->count() > 0 ? round(($passes / $results->count()) * 100, 1) : 0.0;

        $lines = [
            ['Metric', 'Value'],
            ['Active Students Total', $students->where('status', 'active')->count()],
            ['Active Male Students', $male],
            ['Active Female Students', $female],
            ['Boarding Students', $boarders],
            ['BEAM Assisted Students', $beam],
            ['Exam Results Recorded', $results->count()],
            ['ZIMSEC Pass Rate (A-C) %', $passRate],
            ['Total Fees Billed (USD)', number_format((float) $invoices->sum('total_billed_usd'), 2, '.', '')],
            ['BEAM / Scholarship Concessions (USD)', number_format((float) $invoices->sum('funding_grant_usd'), 2, '.', '')],
            ['Total Fees Collected (USD)', number_format((float) $invoices->sum('paid_usd'), 2, '.', '')],
        ];

        return collect($lines)->map(fn ($r) => '"'.implode('","', array_map(fn ($v) => str_replace('"', '""', (string) $v), $r)).'"')->implode("\n");
    }
}
