<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Performance Report · {{ $student->full_name }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #0f172a; margin: 28px; font-size: 13px; }
        .hdr { display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid #0d5c46; padding-bottom: 12px; margin-bottom: 18px; }
        .hdr h1 { margin: 0; color: #0d5c46; font-size: 20px; }
        .meta { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 8px 10px; text-align: left; }
        th { background: #ecfdf5; color: #065f46; font-size: 11px; text-transform: uppercase; }
        .num { text-align: right; }
        .summary { margin-top: 16px; display: flex; gap: 20px; font-weight: 700; background: #f0fdf4; border: 1px solid #86efac; padding: 10px 14px; border-radius: 8px; }
        .sigs { display: flex; justify-content: space-between; margin-top: 42px; font-size: 12px; }
        .sig-line { width: 220px; border-top: 1px solid #0f172a; padding-top: 4px; text-align: center; }
        @media print { .no-print { display: none; } body { margin: 12px; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 12px;">
        <button onclick="window.print()" style="background:#0d5c46;color:#fff;border:0;padding:8px 14px;border-radius:6px;cursor:pointer;">Print / Save PDF Report Card</button>
    </div>
    <div class="hdr">
        <div>
            <h1>{{ $company->name }}</h1>
            <div>Academic Performance Report · <strong>{{ $exam->name }}</strong> ({{ $exam->term }}, {{ $exam->academic_year }})</div>
        </div>
        <div style="text-align:right;font-size:12px;">
            <div>Admission #: <strong>{{ $student->admission_number }}</strong></div>
            <div>Issued: {{ now()->format('d M Y') }}</div>
        </div>
    </div>

    <div class="meta">
        <div><strong>Student:</strong> {{ $student->full_name }}</div>
        <div><strong>Class / Form:</strong> {{ $student->class_name ?? '—' }}</div>
        <div><strong>Boarder / Day:</strong> {{ ucfirst($student->student_type) }}</div>
        <div><strong>Guardian:</strong> {{ $student->guardian_name ?? '—' }}</div>
        <div><strong>House:</strong> {{ $student->house ?? '—' }}</div>
        <div><strong>Funding:</strong> {{ strtoupper($student->funding_type) }}</div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Subject</th>
                <th>Board</th>
                <th class="num">Score</th>
                <th>Grade</th>
                <th class="num">Points</th>
                <th>Teacher Comment</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $r)
                <tr>
                    <td>{{ $r->subject_code }}</td>
                    <td><strong>{{ $r->subject_name }}</strong></td>
                    <td>{{ $r->board }}</td>
                    <td class="num">{{ number_format((float)$r->score, 1) }} / {{ number_format((float)$r->max_score, 0) }}</td>
                    <td><strong>{{ $r->grade }}</strong></td>
                    <td class="num">{{ $r->points }}</td>
                    <td>{{ $r->teacher_comment ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:#64748b;">No results recorded for this examination yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="summary">
        <div>Average Score: {{ $average }}%</div>
        <div>Total Points: {{ $total_points }}</div>
        <div>Subjects Passed (A–C): {{ $passes }} / {{ $rows->count() }}</div>
    </div>

    <div class="sigs">
        <div class="sig-line">Class Teacher Signature</div>
        <div class="sig-line">Headmaster / Principal Signature</div>
        <div class="sig-line">School Stamp &amp; Date</div>
    </div>
</body>
</html>
