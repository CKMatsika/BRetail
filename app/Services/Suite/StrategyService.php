<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Models\ComplianceDocument;
use App\Models\Project;
use App\Models\StrategicCheckin;
use App\Models\StrategicKpi;
use App\Models\StrategicPillar;
use App\Models\StrategicPlan;
use App\Models\Tender;
use App\Models\User;
use App\Services\Ai\MistralClient;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StrategyService
{
    public const DEPARTMENTS = [
        'executive' => 'Executive / ExCo',
        'finance' => 'Finance & Accounting',
        'sales' => 'Sales & Commercial',
        'operations' => 'Operations & Production',
        'projects' => 'Projects & Engineering',
        'procurement' => 'Procurement & Supply Chain',
        'hr' => 'Human Resources',
        'legal_cosec' => 'Legal & Company Secretary',
        'it' => 'IT & Systems',
    ];

    public const PERSPECTIVES = [
        'financial' => 'Financial',
        'customer' => 'Customer & Market',
        'internal_operations' => 'Internal Operations',
        'people_learning' => 'People & Learning',
        'governance_esg' => 'Governance & ESG',
    ];

    public const METRIC_SOURCES = [
        'manual' => 'Manual Departmental Input',
        'gl_revenue' => 'Live ERP — GL Revenue (Posted)',
        'gl_profit' => 'Live ERP — GL Net Operating Profit',
        'gl_cash_balance' => 'Live ERP — Cash & Bank Balance',
        'projects_completed' => 'Live ERP — Completed Projects Count',
        'tenders_won' => 'Live ERP — Tenders Awarded / Won',
        'compliance_score' => 'Live ERP — Compliance Health (%)',
    ];

    public function __construct(private readonly MistralClient $mistral) {}

    public function dashboard(User $user, ?int $planId = null): array
    {
        $tenantId = $user->tenant_id;

        $plans = StrategicPlan::where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get();

        $activePlan = null;
        if ($planId) {
            $activePlan = $plans->firstWhere('id', $planId);
        }
        if (! $activePlan) {
            $activePlan = $plans->firstWhere('status', 'active')
                ?? $plans->firstWhere('status', 'board_approved')
                ?? $plans->first();
        }

        $periodStart = $activePlan?->period_start?->format('Y-m-d') ?? now()->startOfYear()->format('Y-m-d');
        $periodEnd = $activePlan?->period_end?->format('Y-m-d') ?? now()->endOfYear()->format('Y-m-d');

        $liveMetrics = $this->resolveLiveMetrics($tenantId, $periodStart, $periodEnd);

        $pillars = $activePlan
            ? StrategicPillar::where('tenant_id', $tenantId)->where('plan_id', $activePlan->id)->orderBy('id')->get()
            : collect();

        $kpis = $activePlan
            ? StrategicKpi::where('tenant_id', $tenantId)->where('plan_id', $activePlan->id)->orderBy('pillar_id')->orderBy('id')->get()
            : collect();

        $checkins = $activePlan
            ? StrategicCheckin::where('tenant_id', $tenantId)->where('plan_id', $activePlan->id)->orderByDesc('id')->limit(100)->get()
            : collect();

        $userNames = User::where('tenant_id', $tenantId)->pluck('name', 'id');

        $latestCheckinByKpi = $checkins->groupBy('kpi_id')->map(fn ($grp) => $grp->first());

        $enrichedKpis = $kpis->map(function (StrategicKpi $kpi) use ($liveMetrics, $latestCheckinByKpi, $pillars) {
            $isLive = $kpi->metric_source !== 'manual' && array_key_exists($kpi->metric_source, $liveMetrics);
            $effective = $isLive ? (float) $liveMetrics[$kpi->metric_source] : (float) $kpi->current_value;
            $target = (float) $kpi->target_value;
            $achievement = $this->computeAchievement($effective, $target);
            $rag = $this->computeRag($achievement);
            $last = $latestCheckinByKpi->get($kpi->id);
            $pillar = $pillars->firstWhere('id', $kpi->pillar_id);

            return [
                'id' => $kpi->id,
                'plan_id' => $kpi->plan_id,
                'pillar_id' => $kpi->pillar_id,
                'pillar_name' => $pillar?->name ?? 'Unassigned',
                'department' => $kpi->department,
                'department_label' => self::DEPARTMENTS[$kpi->department] ?? ucfirst($kpi->department),
                'title' => $kpi->title,
                'unit' => $kpi->unit,
                'metric_source' => $kpi->metric_source,
                'metric_source_label' => self::METRIC_SOURCES[$kpi->metric_source] ?? $kpi->metric_source,
                'is_live_erp' => $isLive,
                'baseline_value' => (float) $kpi->baseline_value,
                'target_value' => $target,
                'current_value' => (float) $kpi->current_value,
                'effective_current_value' => round($effective, 2),
                'variance' => round($effective - $target, 2),
                'achievement_percent' => $achievement,
                'rag_status' => $rag,
                'weight_percent' => (float) $kpi->weight_percent,
                'owner_name' => $kpi->owner_name,
                'due_date' => $kpi->due_date?->format('Y-m-d'),
                'notes' => $kpi->notes,
                'last_checkin_period' => $last?->period_label,
                'last_checkin_at' => $last?->created_at?->format('Y-m-d'),
                'last_corrective_action' => $last?->corrective_action,
            ];
        })->values();

        // Roll up pillar scores
        $pillarScores = $pillars->map(function (StrategicPillar $pillar) use ($enrichedKpis) {
            $pKpis = $enrichedKpis->where('pillar_id', $pillar->id);
            $totalWeight = (float) $pKpis->sum('weight_percent');
            $score = 0.0;
            if ($pKpis->isNotEmpty()) {
                if ($totalWeight > 0) {
                    $score = $pKpis->sum(fn ($k) => min(100.0, (float) $k['achievement_percent']) * ((float) $k['weight_percent'] / $totalWeight));
                } else {
                    $score = $pKpis->avg(fn ($k) => min(100.0, (float) $k['achievement_percent']));
                }
            }
            $score = round($score, 1);

            return [
                'id' => $pillar->id,
                'plan_id' => $pillar->plan_id,
                'name' => $pillar->name,
                'perspective' => $pillar->perspective,
                'perspective_label' => self::PERSPECTIVES[$pillar->perspective] ?? ucfirst($pillar->perspective),
                'weight_percent' => (float) $pillar->weight_percent,
                'owner_name' => $pillar->owner_name,
                'description' => $pillar->description,
                'kpi_count' => $pKpis->count(),
                'score_percent' => $score,
                'rag_status' => $pKpis->isEmpty() ? 'pending' : $this->computeRag($score),
                'on_track_count' => $pKpis->where('rag_status', 'on_track')->count(),
                'at_risk_count' => $pKpis->where('rag_status', 'at_risk')->count(),
                'off_track_count' => $pKpis->where('rag_status', 'off_track')->count(),
            ];
        })->values();

        // Overall weighted execution score
        $pillarWeightSum = (float) $pillarScores->sum('weight_percent');
        $overallScore = 0.0;
        if ($pillarScores->isNotEmpty()) {
            if ($pillarWeightSum > 0) {
                $overallScore = $pillarScores->sum(fn ($p) => (float) $p['score_percent'] * ((float) $p['weight_percent'] / $pillarWeightSum));
            } else {
                $overallScore = $pillarScores->avg('score_percent');
            }
        }
        $overallScore = round($overallScore, 1);

        // Departmental scorecard
        $departmentScores = $enrichedKpis->groupBy('department')->map(function ($deptKpis, $deptKey) {
            $avg = round((float) $deptKpis->avg(fn ($k) => min(100.0, (float) $k['achievement_percent'])), 1);

            return [
                'department' => $deptKey,
                'department_label' => self::DEPARTMENTS[$deptKey] ?? ucfirst($deptKey),
                'kpi_count' => $deptKpis->count(),
                'score_percent' => $avg,
                'rag_status' => $this->computeRag($avg),
                'on_track' => $deptKpis->where('rag_status', 'on_track')->count(),
                'at_risk' => $deptKpis->where('rag_status', 'at_risk')->count(),
                'off_track' => $deptKpis->where('rag_status', 'off_track')->count(),
            ];
        })->values();

        $kpiMap = $enrichedKpis->keyBy('id');
        $enrichedCheckins = $checkins->map(function (StrategicCheckin $c) use ($kpiMap, $userNames) {
            $k = $kpiMap->get($c->kpi_id);

            return [
                'id' => $c->id,
                'plan_id' => $c->plan_id,
                'kpi_id' => $c->kpi_id,
                'kpi_title' => $k['title'] ?? 'KPI #'.$c->kpi_id,
                'department_label' => $k['department_label'] ?? '—',
                'unit' => $k['unit'] ?? '',
                'period_label' => $c->period_label,
                'reported_value' => (float) $c->reported_value,
                'rag_status' => $c->rag_status,
                'variance_commentary' => $c->variance_commentary,
                'corrective_action' => $c->corrective_action,
                'action_due_date' => $c->action_due_date?->format('Y-m-d'),
                'submitted_by_name' => $userNames[$c->submitted_by] ?? 'System',
                'created_at' => $c->created_at?->format('Y-m-d H:i'),
            ];
        })->values();

        $targetsLocked = $activePlan && in_array($activePlan->status, ['board_approved', 'active', 'closed'], true);

        return [
            'plans' => $plans->map(fn (StrategicPlan $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'period_start' => $p->period_start?->format('Y-m-d'),
                'period_end' => $p->period_end?->format('Y-m-d'),
                'review_cadence' => $p->review_cadence,
                'vision' => $p->vision,
                'mission' => $p->mission,
                'status' => $p->status,
                'approved_by_name' => $p->approved_by ? ($userNames[$p->approved_by] ?? 'Board') : null,
                'approved_at' => $p->approved_at?->format('Y-m-d H:i'),
            ])->values(),
            'active_plan' => $activePlan ? [
                'id' => $activePlan->id,
                'title' => $activePlan->title,
                'period_start' => $activePlan->period_start?->format('Y-m-d'),
                'period_end' => $activePlan->period_end?->format('Y-m-d'),
                'review_cadence' => $activePlan->review_cadence,
                'vision' => $activePlan->vision,
                'mission' => $activePlan->mission,
                'status' => $activePlan->status,
                'approved_by_name' => $activePlan->approved_by ? ($userNames[$activePlan->approved_by] ?? 'Board') : null,
                'approved_at' => $activePlan->approved_at?->format('Y-m-d H:i'),
                'targets_locked' => $targetsLocked,
            ] : null,
            'summary' => [
                'overall_score' => $overallScore,
                'overall_rag' => $enrichedKpis->isEmpty() ? 'pending' : $this->computeRag($overallScore),
                'pillar_count' => $pillarScores->count(),
                'pillar_weight_total' => round($pillarWeightSum, 1),
                'kpi_count' => $enrichedKpis->count(),
                'live_erp_kpis' => $enrichedKpis->where('is_live_erp', true)->count(),
                'on_track' => $enrichedKpis->where('rag_status', 'on_track')->count(),
                'at_risk' => $enrichedKpis->where('rag_status', 'at_risk')->count(),
                'off_track' => $enrichedKpis->where('rag_status', 'off_track')->count(),
                'checkin_count' => $enrichedCheckins->count(),
            ],
            'live_metrics' => $liveMetrics,
            'pillars' => $pillarScores,
            'kpis' => $enrichedKpis,
            'department_scores' => $departmentScores,
            'checkins' => $enrichedCheckins,
            'options' => [
                'departments' => self::DEPARTMENTS,
                'perspectives' => self::PERSPECTIVES,
                'metric_sources' => self::METRIC_SOURCES,
            ],
            'permissions' => [
                'can_manage' => $user->canDo('strategy.manage'),
                'can_checkin' => $user->canDo('strategy.checkin'),
                'can_approve' => $user->canDo('strategy.approve'),
            ],
            'ai_configured' => $this->mistral->isConfigured(),
        ];
    }

    public function resolveLiveMetrics(int $tenantId, string $periodStart, string $periodEnd): array
    {
        $revenue = (float) DB::table('journal_lines as jl')
            ->join('journal_batches as jb', 'jb.id', '=', 'jl.batch_id')
            ->join('chart_accounts as ca', 'ca.id', '=', 'jl.account_id')
            ->where('jl.tenant_id', $tenantId)
            ->where('jb.book', 'live')
            ->where('jb.status', 'posted')
            ->whereBetween('jb.date', [$periodStart, $periodEnd])
            ->whereIn('ca.type', ['revenue', 'income'])
            ->selectRaw('COALESCE(SUM(jl.credit - jl.debit), 0) as total')
            ->value('total');

        $expenses = (float) DB::table('journal_lines as jl')
            ->join('journal_batches as jb', 'jb.id', '=', 'jl.batch_id')
            ->join('chart_accounts as ca', 'ca.id', '=', 'jl.account_id')
            ->where('jl.tenant_id', $tenantId)
            ->where('jb.book', 'live')
            ->where('jb.status', 'posted')
            ->whereBetween('jb.date', [$periodStart, $periodEnd])
            ->whereIn('ca.type', ['expense', 'expenses', 'cogs'])
            ->selectRaw('COALESCE(SUM(jl.debit - jl.credit), 0) as total')
            ->value('total');

        $cashBalance = (float) DB::table('journal_lines as jl')
            ->join('journal_batches as jb', 'jb.id', '=', 'jl.batch_id')
            ->join('chart_accounts as ca', 'ca.id', '=', 'jl.account_id')
            ->where('jl.tenant_id', $tenantId)
            ->where('jb.book', 'live')
            ->where('jb.status', 'posted')
            ->where('jb.date', '<=', $periodEnd)
            ->where('ca.is_cash', true)
            ->selectRaw('COALESCE(SUM(jl.debit - jl.credit), 0) as total')
            ->value('total');

        $projectsCompleted = Project::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->count();

        $tendersWon = Tender::where('tenant_id', $tenantId)
            ->whereIn('status', ['awarded', 'won'])
            ->count();

        $activeDocs = ComplianceDocument::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->get();
        $complianceScore = 100.0;
        if ($activeDocs->isNotEmpty()) {
            $nonExpired = $activeDocs->filter(fn (ComplianceDocument $d) => $d->calculateComputedStatus() !== 'expired')->count();
            $complianceScore = round(($nonExpired / $activeDocs->count()) * 100, 1);
        }

        return [
            'gl_revenue' => round($revenue, 2),
            'gl_profit' => round($revenue - $expenses, 2),
            'gl_cash_balance' => round($cashBalance, 2),
            'projects_completed' => (float) $projectsCompleted,
            'tenders_won' => (float) $tendersWon,
            'compliance_score' => $complianceScore,
        ];
    }

    public function savePlan(User $user, array $data, ?int $id = null): StrategicPlan
    {
        if ($id) {
            $plan = StrategicPlan::where('tenant_id', $user->tenant_id)->findOrFail($id);
            $isLocked = in_array($plan->status, ['board_approved', 'active', 'closed'], true);
            if ($isLocked && ! $user->canDo('strategy.approve')) {
                throw ValidationException::withMessages([
                    'status' => 'This Strategic Plan is Board-Approved and locked. Board/Owner approval (strategy.approve) is required to modify plan parameters.',
                ]);
            }
            $plan->update([
                'title' => $data['title'],
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'review_cadence' => $data['review_cadence'] ?? $plan->review_cadence,
                'vision' => $data['vision'] ?? null,
                'mission' => $data['mission'] ?? null,
            ]);
            Audit::record('strategy.plan.updated', (string) $plan->id, ['title' => $plan->title]);

            return $plan;
        }

        $plan = StrategicPlan::create([
            'tenant_id' => $user->tenant_id,
            'title' => $data['title'],
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'],
            'review_cadence' => $data['review_cadence'] ?? 'quarterly',
            'vision' => $data['vision'] ?? null,
            'mission' => $data['mission'] ?? null,
            'status' => 'draft',
            'created_by' => $user->id,
        ]);

        Audit::record('strategy.plan.created', (string) $plan->id, ['title' => $plan->title]);

        return $plan;
    }

    public function deletePlan(User $user, int $id): void
    {
        $plan = StrategicPlan::where('tenant_id', $user->tenant_id)->findOrFail($id);
        if (in_array($plan->status, ['board_approved', 'active', 'closed'], true) && ! $user->canDo('strategy.approve')) {
            throw ValidationException::withMessages([
                'status' => 'Board-Approved plans cannot be deleted without Board/Owner approval (strategy.approve).',
            ]);
        }
        StrategicCheckin::where('tenant_id', $user->tenant_id)->where('plan_id', $plan->id)->delete();
        StrategicKpi::where('tenant_id', $user->tenant_id)->where('plan_id', $plan->id)->delete();
        StrategicPillar::where('tenant_id', $user->tenant_id)->where('plan_id', $plan->id)->delete();
        $plan->delete();
        Audit::record('strategy.plan.deleted', (string) $id);
    }

    public function approvePlan(User $user, int $id, string $status = 'board_approved'): StrategicPlan
    {
        abort_unless($user->canDo('strategy.approve'), 403, 'Board/Owner approval permission (strategy.approve) is required.');

        $plan = StrategicPlan::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $allowed = ['draft', 'board_approved', 'active', 'closed'];
        if (! in_array($status, $allowed, true)) {
            $status = 'board_approved';
        }

        $updates = ['status' => $status];
        if (in_array($status, ['board_approved', 'active'], true) && ! $plan->approved_at) {
            $updates['approved_by'] = $user->id;
            $updates['approved_at'] = now();
        }
        $plan->update($updates);
        Audit::record('strategy.plan.status_changed', (string) $plan->id, ['status' => $status]);

        return $plan;
    }

    public function savePillar(User $user, array $data, ?int $id = null): StrategicPillar
    {
        $plan = StrategicPlan::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['plan_id']);
        if (in_array($plan->status, ['board_approved', 'active', 'closed'], true) && ! $user->canDo('strategy.approve')) {
            throw ValidationException::withMessages([
                'plan_id' => 'Strategic Plan is Board-Approved and locked. Pillars cannot be altered without Board/Owner approval.',
            ]);
        }

        if ($id) {
            $pillar = StrategicPillar::where('tenant_id', $user->tenant_id)->findOrFail($id);
            $pillar->update([
                'name' => $data['name'],
                'perspective' => $data['perspective'] ?? 'financial',
                'weight_percent' => $data['weight_percent'] ?? 25,
                'owner_name' => $data['owner_name'] ?? null,
                'description' => $data['description'] ?? null,
            ]);

            return $pillar;
        }

        return StrategicPillar::create([
            'tenant_id' => $user->tenant_id,
            'plan_id' => $plan->id,
            'name' => $data['name'],
            'perspective' => $data['perspective'] ?? 'financial',
            'weight_percent' => $data['weight_percent'] ?? 25,
            'owner_name' => $data['owner_name'] ?? null,
            'description' => $data['description'] ?? null,
        ]);
    }

    public function deletePillar(User $user, int $id): void
    {
        $pillar = StrategicPillar::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $plan = StrategicPlan::where('tenant_id', $user->tenant_id)->find($pillar->plan_id);
        if ($plan && in_array($plan->status, ['board_approved', 'active', 'closed'], true) && ! $user->canDo('strategy.approve')) {
            throw ValidationException::withMessages([
                'pillar' => 'Cannot delete a pillar from a Board-Approved plan without strategy.approve.',
            ]);
        }
        StrategicKpi::where('tenant_id', $user->tenant_id)->where('pillar_id', $pillar->id)->delete();
        $pillar->delete();
    }

    public function saveKpi(User $user, array $data, ?int $id = null): StrategicKpi
    {
        $plan = StrategicPlan::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['plan_id']);
        $pillar = StrategicPillar::where('tenant_id', $user->tenant_id)
            ->where('plan_id', $plan->id)
            ->findOrFail((int) $data['pillar_id']);

        $isLocked = in_array($plan->status, ['board_approved', 'active', 'closed'], true);

        if ($id) {
            $kpi = StrategicKpi::where('tenant_id', $user->tenant_id)->findOrFail($id);
            $targetChanged = round((float) ($data['target_value'] ?? $kpi->target_value), 2) !== round((float) $kpi->target_value, 2);
            $weightChanged = round((float) ($data['weight_percent'] ?? $kpi->weight_percent), 2) !== round((float) $kpi->weight_percent, 2);

            if ($isLocked && ($targetChanged || $weightChanged) && ! $user->canDo('strategy.approve')) {
                throw ValidationException::withMessages([
                    'target_value' => 'Strategic Plan is Board-Approved and targets are locked. Board/Owner approval (strategy.approve) is required to revise approved targets or weights.',
                ]);
            }

            $kpi->update([
                'pillar_id' => $pillar->id,
                'department' => $data['department'] ?? $kpi->department,
                'title' => $data['title'],
                'unit' => $data['unit'] ?? $kpi->unit,
                'metric_source' => $data['metric_source'] ?? $kpi->metric_source,
                'baseline_value' => $data['baseline_value'] ?? $kpi->baseline_value,
                'target_value' => $data['target_value'] ?? $kpi->target_value,
                'current_value' => $data['current_value'] ?? $kpi->current_value,
                'weight_percent' => $data['weight_percent'] ?? $kpi->weight_percent,
                'owner_name' => $data['owner_name'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            Audit::record('strategy.kpi.updated', (string) $kpi->id, ['title' => $kpi->title]);

            return $kpi;
        }

        if ($isLocked && ! $user->canDo('strategy.approve')) {
            throw ValidationException::withMessages([
                'plan_id' => 'Cannot add new KPI targets to a Board-Approved plan without Board/Owner approval (strategy.approve).',
            ]);
        }

        $kpi = StrategicKpi::create([
            'tenant_id' => $user->tenant_id,
            'plan_id' => $plan->id,
            'pillar_id' => $pillar->id,
            'department' => $data['department'] ?? 'executive',
            'title' => $data['title'],
            'unit' => $data['unit'] ?? 'USD',
            'metric_source' => $data['metric_source'] ?? 'manual',
            'baseline_value' => $data['baseline_value'] ?? 0,
            'target_value' => $data['target_value'] ?? 0,
            'current_value' => $data['current_value'] ?? ($data['baseline_value'] ?? 0),
            'weight_percent' => $data['weight_percent'] ?? 10,
            'owner_name' => $data['owner_name'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
        Audit::record('strategy.kpi.created', (string) $kpi->id, ['title' => $kpi->title]);

        return $kpi;
    }

    public function deleteKpi(User $user, int $id): void
    {
        $kpi = StrategicKpi::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $plan = StrategicPlan::where('tenant_id', $user->tenant_id)->find($kpi->plan_id);
        if ($plan && in_array($plan->status, ['board_approved', 'active', 'closed'], true) && ! $user->canDo('strategy.approve')) {
            throw ValidationException::withMessages([
                'kpi' => 'Cannot delete a KPI from a Board-Approved plan without strategy.approve.',
            ]);
        }
        StrategicCheckin::where('tenant_id', $user->tenant_id)->where('kpi_id', $kpi->id)->delete();
        $kpi->delete();
    }

    public function recordCheckin(User $user, array $data): StrategicCheckin
    {
        $kpi = StrategicKpi::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['kpi_id']);
        $plan = StrategicPlan::where('tenant_id', $user->tenant_id)->findOrFail($kpi->plan_id);

        $reportedValue = (float) ($data['reported_value'] ?? 0);
        if ($kpi->metric_source !== 'manual') {
            $live = $this->resolveLiveMetrics(
                $user->tenant_id,
                $plan->period_start->format('Y-m-d'),
                $plan->period_end->format('Y-m-d')
            );
            if (array_key_exists($kpi->metric_source, $live)) {
                $reportedValue = (float) $live[$kpi->metric_source];
            }
        } else {
            $kpi->update(['current_value' => $reportedValue]);
        }

        $achievement = $this->computeAchievement($reportedValue, (float) $kpi->target_value);
        $rag = $this->computeRag($achievement);

        $checkin = StrategicCheckin::create([
            'tenant_id' => $user->tenant_id,
            'plan_id' => $plan->id,
            'kpi_id' => $kpi->id,
            'period_label' => $data['period_label'],
            'reported_value' => $reportedValue,
            'rag_status' => $rag,
            'variance_commentary' => $data['variance_commentary'] ?? null,
            'corrective_action' => $data['corrective_action'] ?? null,
            'action_due_date' => $data['action_due_date'] ?? null,
            'submitted_by' => $user->id,
        ]);

        Audit::record('strategy.checkin.recorded', (string) $checkin->id, [
            'kpi_id' => $kpi->id,
            'period' => $checkin->period_label,
            'rag' => $rag,
        ]);

        return $checkin;
    }

    public function generateAiBrief(User $user, int $planId): array
    {
        $board = $this->dashboard($user, $planId);
        $company = Company::where('tenant_id', $user->tenant_id)->first();
        $plan = $board['active_plan'];
        abort_unless($plan !== null, 404, 'Strategic plan not found.');

        $payload = [
            'company' => $company?->name ?? 'Organisation',
            'plan' => $plan,
            'summary' => $board['summary'],
            'pillars' => $board['pillars'],
            'department_scores' => $board['department_scores'],
            'kpis' => collect($board['kpis'])->map(fn ($k) => [
                'title' => $k['title'],
                'department' => $k['department_label'],
                'target' => $k['target_value'],
                'actual' => $k['effective_current_value'],
                'unit' => $k['unit'],
                'achievement_percent' => $k['achievement_percent'],
                'rag' => $k['rag_status'],
                'source' => $k['is_live_erp'] ? 'Live ERP' : 'Manual',
                'last_corrective_action' => $k['last_corrective_action'],
            ])->all(),
        ];

        $aiResult = null;
        if ($this->mistral->isConfigured()) {
            $systemPrompt = 'You are an executive strategy advisor preparing a concise Board Strategy Review Brief for a Zimbabwean enterprise using Betterlink One ERP. Return ONLY valid JSON with keys: executive_summary (string), top_wins (array of strings), critical_variances (array of strings), departmental_interventions (array of strings), board_recommendations (array of strings).';
            $prompt = "Analyse this live Balanced Scorecard & OKR execution data and produce a crisp Board Strategy Review Brief:\n".json_encode($payload, JSON_PRETTY_PRINT);
            $aiResult = $this->mistral->chatJson($prompt, $systemPrompt, [], 45);
        }

        if (is_array($aiResult) && ! empty($aiResult['executive_summary'])) {
            return [
                'source' => 'mistral',
                'generated_at' => now()->format('Y-m-d H:i'),
                'executive_summary' => (string) $aiResult['executive_summary'],
                'top_wins' => array_values((array) ($aiResult['top_wins'] ?? [])),
                'critical_variances' => array_values((array) ($aiResult['critical_variances'] ?? [])),
                'departmental_interventions' => array_values((array) ($aiResult['departmental_interventions'] ?? [])),
                'board_recommendations' => array_values((array) ($aiResult['board_recommendations'] ?? [])),
            ];
        }

        // Deterministic fallback if AI is offline or not configured
        $offTrack = collect($board['kpis'])->where('rag_status', 'off_track');
        $onTrack = collect($board['kpis'])->where('rag_status', 'on_track');

        return [
            'source' => 'deterministic',
            'generated_at' => now()->format('Y-m-d H:i'),
            'executive_summary' => sprintf(
                '%s is currently tracking at %.1f%% overall strategic execution across %d KPIs (%d On Track, %d At Risk, %d Off Track).',
                $plan['title'],
                $board['summary']['overall_score'],
                $board['summary']['kpi_count'],
                $board['summary']['on_track'],
                $board['summary']['at_risk'],
                $board['summary']['off_track']
            ),
            'top_wins' => $onTrack->take(4)->map(fn ($k) => "{$k['department_label']}: {$k['title']} at {$k['achievement_percent']}% of target.")->values()->all(),
            'critical_variances' => $offTrack->take(4)->map(fn ($k) => "{$k['department_label']}: {$k['title']} at {$k['achievement_percent']}% ({$k['effective_current_value']} vs {$k['target_value']} {$k['unit']}).")->values()->all(),
            'departmental_interventions' => $offTrack->take(3)->map(fn ($k) => "Require HoD ({$k['department_label']}) to submit a corrective action plan for '{$k['title']}' before next ExCo review.")->values()->all(),
            'board_recommendations' => [
                'Maintain Board target lock on approved strategic KPIs and review off-track variances at the next quarterly review.',
                'Prioritise live ERP-linked financial and operational KPIs to eliminate manual reporting lag.',
            ],
        ];
    }

    private function computeAchievement(float $effective, float $target): float
    {
        if ($target == 0.0) {
            return $effective >= 0 ? 100.0 : 0.0;
        }
        $pct = ($effective / $target) * 100.0;

        return round(max(0.0, min(150.0, $pct)), 1);
    }

    private function computeRag(float $achievement): string
    {
        if ($achievement >= 80.0) {
            return 'on_track';
        }
        if ($achievement >= 50.0) {
            return 'at_risk';
        }

        return 'off_track';
    }
}
