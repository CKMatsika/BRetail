<?php

namespace App\Services\Suite;

use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\DivisionAllocationService;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EducationPhase2Service
{
    private function tenantId(): int
    {
        return app(TenantContext::class)->requireId();
    }

    public function slugForTenant(int $tenantId): string
    {
        $company = Company::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
        $base = Str::slug($company?->name ?? 'school');

        return ($base ?: 'school').'-'.$tenantId;
    }

    public function parentAppUrl(int $tenantId): string
    {
        return url('/school-app/'.$this->slugForTenant($tenantId));
    }

    public function feesOverview(): array
    {
        $tid = $this->tenantId();

        $structures = DB::table('school_fee_structures')
            ->where('tenant_id', $tid)
            ->orderByDesc('id')
            ->get();

        $invoices = DB::table('school_fee_invoices')
            ->join('school_students', 'school_fee_invoices.student_id', '=', 'school_students.id')
            ->leftJoin('school_classes', 'school_students.class_id', '=', 'school_classes.id')
            ->where('school_fee_invoices.tenant_id', $tid)
            ->select(
                'school_fee_invoices.*',
                'school_students.full_name as student_name',
                'school_students.admission_number',
                'school_students.funding_type',
                'school_classes.name as class_name',
            )
            ->orderByDesc('school_fee_invoices.id')
            ->limit(200)
            ->get();

        $payments = DB::table('school_fee_payments')
            ->join('school_students', 'school_fee_payments.student_id', '=', 'school_students.id')
            ->join('school_fee_invoices', 'school_fee_payments.fee_invoice_id', '=', 'school_fee_invoices.id')
            ->where('school_fee_payments.tenant_id', $tid)
            ->select(
                'school_fee_payments.*',
                'school_students.full_name as student_name',
                'school_students.admission_number',
                'school_fee_invoices.invoice_number',
            )
            ->orderByDesc('school_fee_payments.id')
            ->limit(200)
            ->get();

        $billed = round((float) $invoices->sum('total_billed_usd'), 2);
        $grants = round((float) $invoices->sum('funding_grant_usd'), 2);
        $netDue = round((float) $invoices->sum('net_due_usd'), 2);
        $collected = round((float) $invoices->sum('paid_usd'), 2);

        return [
            'kpis' => [
                'structures_count' => $structures->count(),
                'invoices_count' => $invoices->count(),
                'total_billed_usd' => $billed,
                'beam_grants_usd' => $grants,
                'collected_usd' => $collected,
                'outstanding_usd' => round(max(0, $netDue - $collected), 2),
                'gl_posted_count' => $invoices->whereNotNull('journal_batch_id')->count() + $payments->whereNotNull('journal_batch_id')->count(),
                'ai_matched_count' => $payments->where('matched_by', 'ai_fuzzy')->count(),
            ],
            'live_gl_enabled' => $this->isLiveAccountingEnabled($tid),
            'parent_app_url' => $this->parentAppUrl($tid),
            'structures' => $structures,
            'invoices' => $invoices,
            'payments' => $payments,
        ];
    }

    public function storeFeeStructure(array $data): object
    {
        $tid = $this->tenantId();
        $tuition = round((float) ($data['tuition_usd'] ?? 0), 2);
        $boarding = round((float) ($data['boarding_usd'] ?? 0), 2);
        $levy = round((float) ($data['levy_usd'] ?? 0), 2);
        $exam = round((float) ($data['exam_fee_usd'] ?? 0), 2);
        $total = round($tuition + $boarding + $levy + $exam, 2);

        $id = DB::table('school_fee_structures')->insertGetId([
            'tenant_id' => $tid,
            'division_id' => ! empty($data['division_id']) ? (int) $data['division_id'] : null,
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'level' => $data['level'] ?? 'all',
            'academic_year' => $data['academic_year'] ?? date('Y'),
            'term' => $data['term'] ?? 'Term 1',
            'student_type' => $data['student_type'] ?? 'all',
            'tuition_usd' => $tuition,
            'boarding_usd' => $boarding,
            'levy_usd' => $levy,
            'exam_fee_usd' => $exam,
            'total_usd' => $total,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Audit::record('school.fee_structure_created', (string) $id, ['code' => $data['code'], 'total_usd' => $total]);

        return DB::table('school_fee_structures')->where('id', $id)->first();
    }

    public function generateTermInvoices(User $user, int $feeStructureId, ?string $dueOn = null, float $beamCoveragePct = 100.0): array
    {
        $tid = $this->tenantId();
        $fs = DB::table('school_fee_structures')->where('tenant_id', $tid)->where('id', $feeStructureId)->first();
        abort_unless($fs, 404, 'Fee structure not found.');

        $students = DB::table('school_students')
            ->leftJoin('school_classes', 'school_students.class_id', '=', 'school_classes.id')
            ->where('school_students.tenant_id', $tid)
            ->where('school_students.status', 'active')
            ->select('school_students.*', 'school_classes.level as class_level', 'school_classes.division_id as class_division_id')
            ->get()
            ->filter(function ($s) use ($fs) {
                if ($fs->student_type !== 'all' && $s->student_type !== $fs->student_type) {
                    return false;
                }
                if ($fs->level !== 'all' && $s->class_level && $s->class_level !== $fs->level) {
                    return false;
                }

                return true;
            });

        $created = 0;
        $skipped = 0;
        $glPosted = 0;
        $liveGl = $this->isLiveAccountingEnabled($tid);
        $issuedOn = AccountingLedger::today();
        $due = $dueOn ?: now()->addDays(30)->toDateString();
        $beamPct = max(0, min(100, $beamCoveragePct)) / 100.0;

        foreach ($students as $s) {
            $already = DB::table('school_fee_invoices')
                ->where('tenant_id', $tid)
                ->where('student_id', $s->id)
                ->where('fee_structure_id', $fs->id)
                ->exists();
            if ($already) {
                $skipped++;

                continue;
            }

            $total = round((float) $fs->total_usd, 2);
            $fundingSource = in_array($s->funding_type, ['beam', 'scholarship', 'sponsor'], true) ? $s->funding_type : 'none';
            $grant = $fundingSource !== 'none' ? round($total * $beamPct, 2) : 0.0;
            $netDue = round(max(0, $total - $grant), 2);
            $seq = DB::table('school_fee_invoices')->where('tenant_id', $tid)->count() + 1;
            $invNo = 'SCH-'.date('Y').'-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
            $divisionId = $fs->division_id ?: ($s->class_division_id ?: null);

            $journalId = null;
            if ($liveGl && $total > 0) {
                $arAcc = $this->ensureAccount($tid, '1230', 'School Tuition & Fees Receivable', 'asset', false);
                $revAcc = $this->ensureAccount($tid, '4100', 'School Tuition & Boarding Revenue', 'income', false);
                $grantAcc = $this->ensureAccount($tid, '5250', 'BEAM & Scholarship Concessions', 'expense', false);

                $lines = [
                    ['account_id' => $revAcc->id, 'debit' => '0.00', 'credit' => number_format($total, 2, '.', '')],
                ];
                if ($netDue > 0) {
                    $lines[] = ['account_id' => $arAcc->id, 'debit' => number_format($netDue, 2, '.', ''), 'credit' => '0.00'];
                }
                if ($grant > 0) {
                    $lines[] = ['account_id' => $grantAcc->id, 'debit' => number_format($grant, 2, '.', ''), 'credit' => '0.00'];
                }

                $batch = app(AccountingLedger::class)->system($user, [
                    'book' => 'live',
                    'branch_id' => (int) Branch::where('tenant_id', $tid)->value('id'),
                    'date' => $issuedOn,
                    'source_type' => 'school_fee_invoice',
                    'source_id' => $invNo,
                    'reference' => $invNo,
                    'description' => "Term Invoice {$invNo} — {$s->full_name} ({$fs->term} {$fs->academic_year})",
                    'cashflow' => 'operating',
                    'lines' => $lines,
                ]);
                $journalId = $batch?->id;
                if ($journalId) {
                    $glPosted++;
                    if ($divisionId) {
                        app(DivisionAllocationService::class)->reallocate($user, 'journal_batches', [$journalId], (int) $divisionId, 'School term invoice allocation', false);
                    }
                }
            }

            $invId = DB::table('school_fee_invoices')->insertGetId([
                'tenant_id' => $tid,
                'division_id' => $divisionId,
                'student_id' => $s->id,
                'fee_structure_id' => $fs->id,
                'invoice_number' => $invNo,
                'academic_year' => $fs->academic_year,
                'term' => $fs->term,
                'total_billed_usd' => $total,
                'funding_grant_usd' => $grant,
                'net_due_usd' => $netDue,
                'paid_usd' => 0,
                'funding_source' => $fundingSource,
                'status' => $netDue <= 0 ? 'waived' : 'unpaid',
                'journal_batch_id' => $journalId,
                'issued_on' => $issuedOn,
                'due_on' => $due,
                'notes' => $fundingSource !== 'none' ? strtoupper($fundingSource).' grant applied ('.round($beamPct * 100).'%).' : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($divisionId) {
                DB::table('division_allocations')->updateOrInsert(
                    ['tenant_id' => $tid, 'entity_type' => 'school_fee_invoice', 'entity_id' => $invId],
                    ['division_id' => (int) $divisionId, 'reason' => 'Fee structure division', 'updated_at' => now(), 'created_at' => now()],
                );
            }

            $created++;
        }

        Audit::record('school.term_invoices_generated', (string) $fs->id, ['created' => $created, 'gl_posted' => $glPosted]);

        return [
            'created' => $created,
            'skipped' => $skipped,
            'gl_posted' => $glPosted,
            'gl_status' => $liveGl ? 'posted' : 'skipped_no_live_gl',
        ];
    }

    public function recordFeePayment(User $user, array $data): object
    {
        $tid = $this->tenantId();

        return DB::transaction(function () use ($tid, $user, $data) {
            $inv = DB::table('school_fee_invoices')->where('tenant_id', $tid)->where('id', (int) $data['fee_invoice_id'])->first();
            abort_unless($inv, 404, 'Fee invoice not found.');

            $amount = round((float) $data['amount_usd'], 2);
            abort_if($amount <= 0, 422, 'Payment amount must be greater than zero.');

            $seq = DB::table('school_fee_payments')->where('tenant_id', $tid)->count() + 1;
            $rcpNo = 'SRCP-'.date('Y').'-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
            $payDate = $data['payment_date'] ?? AccountingLedger::today();

            $journalId = null;
            if ($this->isLiveAccountingEnabled($tid)) {
                $cashAcc = ChartAccount::where('tenant_id', $tid)->where('is_cash', true)->where('active', true)->first()
                    ?? $this->ensureAccount($tid, '1010', 'Cash & Bank', 'asset', true);
                $arAcc = $this->ensureAccount($tid, '1230', 'School Tuition & Fees Receivable', 'asset', false);

                $batch = app(AccountingLedger::class)->system($user, [
                    'book' => 'live',
                    'branch_id' => (int) Branch::where('tenant_id', $tid)->value('id'),
                    'date' => $payDate,
                    'source_type' => 'school_fee_payment',
                    'source_id' => $rcpNo,
                    'reference' => ($data['reference'] ?? null) ?: $rcpNo,
                    'description' => "School Fee Receipt {$rcpNo} against {$inv->invoice_number}",
                    'cashflow' => 'operating',
                    'lines' => [
                        ['account_id' => $cashAcc->id, 'debit' => number_format($amount, 2, '.', ''), 'credit' => '0.00'],
                        ['account_id' => $arAcc->id, 'debit' => '0.00', 'credit' => number_format($amount, 2, '.', '')],
                    ],
                ]);
                $journalId = $batch?->id;
                if ($journalId && $inv->division_id) {
                    app(DivisionAllocationService::class)->reallocate($user, 'journal_batches', [$journalId], (int) $inv->division_id, 'School fee receipt allocation', false);
                }
            }

            $payId = DB::table('school_fee_payments')->insertGetId([
                'tenant_id' => $tid,
                'fee_invoice_id' => $inv->id,
                'student_id' => $inv->student_id,
                'receipt_number' => $rcpNo,
                'payment_date' => $payDate,
                'amount_usd' => $amount,
                'method' => $data['method'] ?? 'bank',
                'reference' => $data['reference'] ?? null,
                'bank_narrative' => $data['bank_narrative'] ?? null,
                'matched_by' => $data['matched_by'] ?? 'manual',
                'confidence_score' => isset($data['confidence_score']) ? (float) $data['confidence_score'] : null,
                'journal_batch_id' => $journalId,
                'recorded_by' => $user->name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $newPaid = round((float) $inv->paid_usd + $amount, 2);
            $status = $newPaid >= (float) $inv->net_due_usd ? 'paid' : 'partial';

            DB::table('school_fee_invoices')->where('id', $inv->id)->update([
                'paid_usd' => $newPaid,
                'status' => $status,
                'updated_at' => now(),
            ]);

            Audit::record('school.fee_payment_recorded', (string) $payId, ['receipt' => $rcpNo, 'amount' => $amount]);

            return DB::table('school_fee_payments')->where('id', $payId)->first();
        });
    }

    /**
     * Shona / Zimbabwean Bank-Statement Fuzzy AI Matcher.
     * Matches raw bank lines against open student invoices using admission numbers,
     * Shona phonetic normalization (dh/d, bh/b, sv/s, zv/z, nh/n, etc.), inverted word order,
     * guardian names/phones, and amount equality.
     */
    public function matchBankStatement(string $rawStatement): array
    {
        $tid = $this->tenantId();

        $openInvoices = DB::table('school_fee_invoices')
            ->join('school_students', 'school_fee_invoices.student_id', '=', 'school_students.id')
            ->leftJoin('school_guardians', 'school_students.guardian_id', '=', 'school_guardians.id')
            ->leftJoin('school_classes', 'school_students.class_id', '=', 'school_classes.id')
            ->where('school_fee_invoices.tenant_id', $tid)
            ->whereIn('school_fee_invoices.status', ['unpaid', 'partial'])
            ->select(
                'school_fee_invoices.*',
                'school_students.full_name as student_name',
                'school_students.admission_number',
                'school_guardians.full_name as guardian_name',
                'school_guardians.phone as guardian_phone',
                'school_classes.name as class_name',
            )
            ->get();

        $lines = preg_split('/\r\n|\r|\n/', trim($rawStatement)) ?: [];
        $results = [];

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            // Extract last numeric monetary amount from the statement line
            $amount = 0.0;
            if (preg_match('/\$?\s*(\d{1,3}(?:,\d{3})*(?:\.\d{1,2})?|\d+(?:\.\d{1,2})?)\s*(?:USD)?$/i', $line, $m)) {
                $amount = (float) str_replace(',', '', $m[1]);
                $narrative = trim(preg_replace('/\$?\s*'.preg_quote($m[1], '/').'\s*(?:USD)?$/i', '', $line) ?? $line);
            } else {
                $narrative = $line;
            }

            $normNarrative = $this->phoneticNormalize($narrative);
            $narrativeTokens = array_values(array_filter(explode(' ', $normNarrative), fn ($w) => strlen($w) >= 3));
            $upperLine = strtoupper($line);

            $candidates = [];
            foreach ($openInvoices as $inv) {
                $score = 0.0;
                $reasons = [];

                // 1. Exact admission number match (strongest signal)
                if ($inv->admission_number && str_contains($upperLine, strtoupper($inv->admission_number))) {
                    $score += 65;
                    $reasons[] = 'Admission number match';
                }

                // 2. Invoice number match
                if ($inv->invoice_number && str_contains($upperLine, strtoupper($inv->invoice_number))) {
                    $score += 60;
                    $reasons[] = 'Invoice ref match';
                }

                // 3. Guardian phone tail (last 6 digits)
                $phoneDigits = preg_replace('/\D/', '', (string) ($inv->guardian_phone ?? ''));
                $lineDigits = preg_replace('/\D/', '', $line);
                if (strlen($phoneDigits) >= 6 && str_contains($lineDigits, substr($phoneDigits, -6))) {
                    $score += 35;
                    $reasons[] = 'Guardian phone match';
                }

                // 4. Fuzzy Shona / inverted name token matching (student + guardian)
                $studentTokens = array_values(array_filter(explode(' ', $this->phoneticNormalize($inv->student_name)), fn ($w) => strlen($w) >= 3));
                $guardianTokens = array_values(array_filter(explode(' ', $this->phoneticNormalize((string) ($inv->guardian_name ?? ''))), fn ($w) => strlen($w) >= 3));

                $nameHits = 0;
                foreach ($studentTokens as $st) {
                    foreach ($narrativeTokens as $nt) {
                        $pct = 0.0;
                        similar_text($st, $nt, $pct);
                        if ($st === $nt || $pct >= 76 || (strlen($st) >= 4 && strlen($nt) >= 4 && levenshtein($st, $nt) <= 2)) {
                            $nameHits++;
                            break;
                        }
                    }
                }
                if (! empty($studentTokens) && $nameHits > 0) {
                    $ratio = $nameHits / count($studentTokens);
                    $score += round($ratio * 55, 1);
                    $reasons[] = "Student name match ({$nameHits}/".count($studentTokens).' tokens)';
                }

                $guardHits = 0;
                foreach ($guardianTokens as $gt) {
                    foreach ($narrativeTokens as $nt) {
                        $pct = 0.0;
                        similar_text($gt, $nt, $pct);
                        if ($gt === $nt || $pct >= 78) {
                            $guardHits++;
                            break;
                        }
                    }
                }
                if ($guardHits > 0) {
                    $score += min(25, $guardHits * 15);
                    $reasons[] = 'Guardian surname match';
                }

                // 5. Balance equality boost
                $balance = round(max(0, (float) $inv->net_due_usd - (float) $inv->paid_usd), 2);
                if ($amount > 0 && $balance > 0) {
                    if (abs($amount - $balance) < 0.01) {
                        $score += 20;
                        $reasons[] = 'Exact balance match';
                    } elseif ($amount < $balance) {
                        $score += 5;
                    }
                }

                if ($score >= 25) {
                    $candidates[] = [
                        'fee_invoice_id' => $inv->id,
                        'invoice_number' => $inv->invoice_number,
                        'student_name' => $inv->student_name,
                        'admission_number' => $inv->admission_number,
                        'class_name' => $inv->class_name,
                        'balance_usd' => $balance,
                        'confidence' => min(100, round($score, 1)),
                        'reasons' => $reasons,
                    ];
                }
            }

            usort($candidates, fn ($a, $b) => $b['confidence'] <=> $a['confidence']);

            $results[] = [
                'raw_line' => $line,
                'narrative' => $narrative,
                'amount_usd' => $amount,
                'best_match' => $candidates[0] ?? null,
                'suggestions' => array_slice($candidates, 0, 3),
            ];
        }

        return $results;
    }

    /**
     * Normalize Shona & Zimbabwean banking spelling variants for robust fuzzy matching.
     */
    private function phoneticNormalize(string $text): string
    {
        $s = strtolower(trim($text));
        // Strip common bank noise words
        $s = preg_replace('/\b(zipit|ecocash|rtgs|nostro|fees|fee|tuition|term|school|payment|pay|ref|from|by|to|zwl|usd|mr|mrs|ms|miss|dr)\b/i', ' ', $s) ?? $s;
        $s = preg_replace('/[^a-z0-9\s]/', ' ', $s) ?? $s;
        // Shona digraph / orthographic folding
        $s = str_replace(['dh', 'bh', 'nh', 'mh', 'sv', 'zv', 'sh', 'ch', 'dz', 'ts', 'ty', 'dy', 'ph', 'th'], ['d', 'b', 'n', 'm', 's', 'z', 's', 'c', 'z', 't', 't', 'd', 'f', 't'], $s);
        $s = preg_replace('/\s+/', ' ', $s) ?? $s;

        return trim($s);
    }

    // ─── TIMETABLE BUILDER & CONFLICT-FREE AUTO-GENERATOR ─────────────────────

    public function timetableOverview(): array
    {
        $tid = $this->tenantId();
        $slots = DB::table('school_timetable_slots')
            ->join('school_classes', 'school_timetable_slots.class_id', '=', 'school_classes.id')
            ->join('school_subjects', 'school_timetable_slots.subject_id', '=', 'school_subjects.id')
            ->where('school_timetable_slots.tenant_id', $tid)
            ->select(
                'school_timetable_slots.*',
                'school_classes.name as class_name',
                'school_subjects.name as subject_name',
                'school_subjects.code as subject_code',
            )
            ->orderBy('school_timetable_slots.class_id')
            ->orderBy('school_timetable_slots.day_of_week')
            ->orderBy('school_timetable_slots.period_number')
            ->get();

        return ['slots' => $slots];
    }

    public function generateTimetable(int $classId, string $academicYear = '2026', string $term = 'Term 1', int $periodsPerDay = 6): array
    {
        $tid = $this->tenantId();
        $class = DB::table('school_classes')->where('tenant_id', $tid)->where('id', $classId)->first();
        abort_unless($class, 404, 'Class not found.');

        $subjects = DB::table('school_subjects')
            ->where('tenant_id', $tid)
            ->where('active', true)
            ->where(function ($q) use ($class) {
                $q->where('level', $class->level)->orWhere('level', 'all');
            })
            ->orderByDesc('is_compulsory')
            ->orderBy('name')
            ->get();

        if ($subjects->isEmpty()) {
            $subjects = DB::table('school_subjects')->where('tenant_id', $tid)->where('active', true)->orderBy('name')->get();
        }
        abort_if($subjects->isEmpty(), 422, 'Add at least one subject before generating a timetable.');

        $periods = max(4, min(8, $periodsPerDay));

        // Load teacher clashes from OTHER classes in the same year & term
        $busyTeachers = DB::table('school_timetable_slots')
            ->where('tenant_id', $tid)
            ->where('academic_year', $academicYear)
            ->where('term', $term)
            ->where('class_id', '!=', $classId)
            ->whereNotNull('teacher_name')
            ->get()
            ->map(fn ($r) => $r->day_of_week.'-'.$r->period_number.'-'.strtolower(trim($r->teacher_name)))
            ->flip()
            ->all();

        // Clear existing slots for this class/term
        DB::table('school_timetable_slots')
            ->where('tenant_id', $tid)
            ->where('class_id', $classId)
            ->where('academic_year', $academicYear)
            ->where('term', $term)
            ->delete();

        $totalSlots = 5 * $periods;
        $subjectList = $subjects->values()->all();
        $count = count($subjectList);
        $teacher = $class->class_teacher ?: null;

        $inserted = [];
        $idx = 0;
        for ($day = 1; $day <= 5; $day++) {
            $usedToday = [];
            for ($period = 1; $period <= $periods; $period++) {
                // Pick next subject avoiding consecutive repeat on same day
                $chosen = null;
                for ($tries = 0; $tries < $count; $tries++) {
                    $cand = $subjectList[($idx + $tries) % $count];
                    $prev = end($usedToday);
                    if ($count > 1 && $prev === $cand->id) {
                        continue;
                    }
                    $chosen = $cand;
                    $idx = ($idx + $tries + 1) % $count;
                    break;
                }
                $chosen ??= $subjectList[$idx % $count];
                $usedToday[] = $chosen->id;

                $assignedTeacher = null;
                if ($teacher) {
                    $key = $day.'-'.$period.'-'.strtolower(trim($teacher));
                    if (! isset($busyTeachers[$key])) {
                        $assignedTeacher = $teacher;
                    }
                }

                $room = $class->code ? 'Room '.$class->code : 'Main Block';

                DB::table('school_timetable_slots')->insert([
                    'tenant_id' => $tid,
                    'class_id' => $classId,
                    'subject_id' => $chosen->id,
                    'day_of_week' => $day,
                    'period_number' => $period,
                    'teacher_name' => $assignedTeacher,
                    'room' => $room,
                    'academic_year' => $academicYear,
                    'term' => $term,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $inserted[] = ['day' => $day, 'period' => $period, 'subject' => $chosen->name];
            }
        }

        return [
            'class_id' => $classId,
            'slots_created' => count($inserted),
            'expected_slots' => $totalSlots,
            'subjects_used' => $count,
        ];
    }

    public function storeTimetableSlot(array $data): object
    {
        $tid = $this->tenantId();
        $year = $data['academic_year'] ?? date('Y');
        $term = $data['term'] ?? 'Term 1';
        $day = (int) $data['day_of_week'];
        $period = (int) $data['period_number'];
        $classId = (int) $data['class_id'];

        // Teacher conflict guard across other classes
        if (! empty($data['teacher_name'])) {
            $clash = DB::table('school_timetable_slots')
                ->join('school_classes', 'school_timetable_slots.class_id', '=', 'school_classes.id')
                ->where('school_timetable_slots.tenant_id', $tid)
                ->where('school_timetable_slots.academic_year', $year)
                ->where('school_timetable_slots.term', $term)
                ->where('school_timetable_slots.day_of_week', $day)
                ->where('school_timetable_slots.period_number', $period)
                ->where('school_timetable_slots.class_id', '!=', $classId)
                ->whereRaw('LOWER(school_timetable_slots.teacher_name) = ?', [strtolower(trim($data['teacher_name']))])
                ->select('school_classes.name as class_name')
                ->first();
            abort_if($clash, 422, "Teacher clash: {$data['teacher_name']} is already assigned to {$clash?->class_name} in Day {$day} Period {$period}.");
        }

        DB::table('school_timetable_slots')->updateOrInsert(
            [
                'tenant_id' => $tid,
                'class_id' => $classId,
                'day_of_week' => $day,
                'period_number' => $period,
                'academic_year' => $year,
                'term' => $term,
            ],
            [
                'subject_id' => (int) $data['subject_id'],
                'teacher_name' => $data['teacher_name'] ?? null,
                'room' => $data['room'] ?? null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return DB::table('school_timetable_slots')
            ->where('tenant_id', $tid)
            ->where('class_id', $classId)
            ->where('day_of_week', $day)
            ->where('period_number', $period)
            ->first();
    }

    // ─── PARENT / STUDENT MOBILE PWA LOOKUP ───────────────────────────────────

    public function parentPortalLookup(int $tid, string $admissionNumber, string $phoneTail = ''): array
    {
        $student = DB::table('school_students')
            ->leftJoin('school_classes', 'school_students.class_id', '=', 'school_classes.id')
            ->leftJoin('school_guardians', 'school_students.guardian_id', '=', 'school_guardians.id')
            ->leftJoin('school_hostels', 'school_students.hostel_id', '=', 'school_hostels.id')
            ->where('school_students.tenant_id', $tid)
            ->whereRaw('UPPER(school_students.admission_number) = ?', [strtoupper(trim($admissionNumber))])
            ->select(
                'school_students.*',
                'school_classes.name as class_name',
                'school_guardians.full_name as guardian_name',
                'school_guardians.phone as guardian_phone',
                'school_hostels.name as hostel_name',
            )
            ->first();

        abort_unless($student, 404, 'No student found with that admission number.');

        // Verify last 4 digits of guardian phone when a phone is registered
        $registeredDigits = preg_replace('/\D/', '', (string) ($student->guardian_phone ?? ''));
        $providedDigits = preg_replace('/\D/', '', $phoneTail);
        if (strlen($registeredDigits) >= 4) {
            abort_unless(
                strlen($providedDigits) >= 4 && str_ends_with($registeredDigits, substr($providedDigits, -4)),
                403,
                'Guardian phone verification did not match our records (enter the last 4 digits).',
            );
        }

        $invoices = DB::table('school_fee_invoices')
            ->where('tenant_id', $tid)
            ->where('student_id', $student->id)
            ->orderByDesc('id')
            ->get();

        $payments = DB::table('school_fee_payments')
            ->where('tenant_id', $tid)
            ->where('student_id', $student->id)
            ->orderByDesc('id')
            ->get();

        $attendance = DB::table('school_attendance')
            ->where('tenant_id', $tid)
            ->where('student_id', $student->id)
            ->orderByDesc('attendance_date')
            ->limit(30)
            ->get();

        $results = DB::table('school_results')
            ->join('school_subjects', 'school_results.subject_id', '=', 'school_subjects.id')
            ->join('school_exams', 'school_results.exam_id', '=', 'school_exams.id')
            ->where('school_results.tenant_id', $tid)
            ->where('school_results.student_id', $student->id)
            ->select('school_results.*', 'school_subjects.name as subject_name', 'school_exams.name as exam_name', 'school_exams.term')
            ->orderByDesc('school_results.id')
            ->get();

        $netDue = (float) $invoices->sum('net_due_usd');
        $paid = (float) $invoices->sum('paid_usd');

        return [
            'student' => [
                'id' => $student->id,
                'admission_number' => $student->admission_number,
                'full_name' => $student->full_name,
                'class_name' => $student->class_name,
                'student_type' => $student->student_type,
                'hostel_name' => $student->hostel_name,
                'funding_type' => $student->funding_type,
                'guardian_name' => $student->guardian_name,
            ],
            'fees_summary' => [
                'net_due_usd' => round($netDue, 2),
                'paid_usd' => round($paid, 2),
                'balance_usd' => round(max(0, $netDue - $paid), 2),
            ],
            'invoices' => $invoices,
            'payments' => $payments,
            'attendance' => [
                'total_days' => $attendance->count(),
                'present_days' => $attendance->whereIn('status', ['present', 'late'])->count(),
                'rate_pct' => $attendance->count() > 0 ? round(($attendance->whereIn('status', ['present', 'late'])->count() / $attendance->count()) * 100, 1) : 0.0,
                'recent' => $attendance->take(10)->values(),
            ],
            'results' => $results,
        ];
    }

    private function isLiveAccountingEnabled(int $tenantId): bool
    {
        return (bool) DB::table('accounting_settings')
            ->where('tenant_id', $tenantId)
            ->value('live_enabled');
    }

    private function ensureAccount(int $tenantId, string $code, string $name, string $type, bool $isCash): ChartAccount
    {
        $existing = ChartAccount::where('tenant_id', $tenantId)->where('code', $code)->first();
        if ($existing) {
            return $existing;
        }

        return ChartAccount::create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'report_group' => $type,
            'is_cash' => $isCash,
            'active' => true,
        ]);
    }
}
