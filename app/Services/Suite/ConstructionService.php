<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Models\ConstructionBoqItem;
use App\Models\ConstructionGanttTask;
use App\Models\ConstructionHandover;
use App\Models\ConstructionIpc;
use App\Models\ConstructionQaqcCertificate;
use App\Models\ConstructionRisk;
use App\Models\ConstructionSheqRecord;
use App\Models\ConstructionSiteIssue;
use App\Models\ConstructionSurvey;
use App\Models\ConstructionUnit;
use App\Models\ProductVariant;
use App\Models\Project;
use App\Models\ProjectCost;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Ai\MistralClient;
use App\Services\Audit;
use Carbon\Carbon;

final class ConstructionService
{
    private function permit(User $user, string $permission): void
    {
        abort_unless($user->canDo($permission), 403, 'Insufficient permissions for Construction module.');
    }

    private function resolveProjectId(int $tenantId, ?int $projectId): ?int
    {
        if ($projectId) {
            return Project::where('tenant_id', $tenantId)->whereKey($projectId)->value('id');
        }

        return Project::where('tenant_id', $tenantId)->orderByDesc('id')->value('id');
    }

    public function qsDashboard(User $user, ?int $projectId = null): array
    {
        $this->permit($user, 'construction.view');
        $projects = Project::where('tenant_id', $user->tenant_id)->orderByDesc('id')->get(['id', 'code', 'name', 'budget_revenue', 'budget_cost', 'currency', 'status']);
        $activeProjectId = $this->resolveProjectId($user->tenant_id, $projectId);
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';

        if (! $activeProjectId) {
            return [
                'currency' => $currency,
                'projects' => [],
                'active_project_id' => null,
                'units' => [],
                'surveys' => [],
                'boq_items' => [],
                'boq_summary' => ['approved' => 0, 'provisional' => 0, 'variation' => 0, 'total' => 0],
                'ipcs' => [],
                'total_certified' => 0,
            ];
        }

        $units = ConstructionUnit::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderBy('code')->get();
        $surveys = ConstructionSurvey::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderByDesc('survey_date')->get();
        $boqItems = ConstructionBoqItem::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderBy('section_code')->orderBy('item_code')->get();
        $ipcs = ConstructionIpc::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderByDesc('valuation_date')->orderByDesc('id')->get();

        $approved = round((float) $boqItems->where('boq_type', 'approved')->sum('budget_amount'), 2);
        $provisional = round((float) $boqItems->where('boq_type', 'provisional')->sum('budget_amount'), 2);
        $variation = round((float) $boqItems->where('boq_type', 'variation')->sum('budget_amount'), 2);

        return [
            'currency' => $currency,
            'projects' => $projects->all(),
            'active_project_id' => $activeProjectId,
            'units' => $units->all(),
            'surveys' => $surveys->all(),
            'boq_items' => $boqItems->all(),
            'boq_summary' => [
                'approved' => $approved,
                'provisional' => $provisional,
                'variation' => $variation,
                'total' => round($approved + $provisional + $variation, 2),
            ],
            'ipcs' => $ipcs->all(),
            'total_certified' => round((float) $ipcs->max('gross_valuation'), 2),
        ];
    }

    public function siteDashboard(User $user, ?int $projectId = null): array
    {
        $this->permit($user, 'construction.view');
        $projects = Project::where('tenant_id', $user->tenant_id)->orderByDesc('id')->get(['id', 'code', 'name', 'status']);
        $activeProjectId = $this->resolveProjectId($user->tenant_id, $projectId);
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';

        $warehouses = Warehouse::where('tenant_id', $user->tenant_id)->orderBy('name')->get(['id', 'branch_id', 'name', 'warehouse_type', 'project_id']);
        $variants = ProductVariant::with('product:id,name')
            ->where('tenant_id', $user->tenant_id)
            ->where('active', true)
            ->limit(200)
            ->get(['id', 'product_id', 'name', 'sku', 'cost_price'])
            ->map(fn ($v) => [
                'id' => $v->id,
                'label' => trim(($v->product?->name ?? '').' · '.$v->name.' ('.$v->sku.')'),
                'cost_price' => (float) $v->cost_price,
            ])->values()->all();

        if (! $activeProjectId) {
            return [
                'currency' => $currency,
                'projects' => [],
                'active_project_id' => null,
                'warehouses' => $warehouses->all(),
                'variants' => $variants,
                'units' => [],
                'boq_items' => [],
                'issues' => [],
                'reconciliation' => [],
                'overrun_count' => 0,
                'total_material_cost' => 0,
            ];
        }

        $units = ConstructionUnit::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderBy('code')->get();
        $boqItems = ConstructionBoqItem::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderBy('section_code')->orderBy('item_code')->get();
        $issues = ConstructionSiteIssue::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderByDesc('issue_date')->orderByDesc('id')->get();

        // Live BOQ Material Reconciliation Engine
        $unitMap = $units->keyBy('id');
        $reconciliation = [];
        $overrunCount = 0;

        foreach ($boqItems as $boq) {
            $linked = $issues->where('boq_item_id', $boq->id);
            $transferredToSite = round((float) $linked->where('movement_type', 'main_to_site')->sum('quantity'), 2);
            $issuedToUnit = round((float) $linked->where('movement_type', 'site_to_unit')->sum('quantity'), 2);
            $returned = round((float) $linked->where('movement_type', 'return_to_store')->sum('quantity'), 2);
            $netAllocated = round(max(0, $issuedToUnit - $returned), 2);
            $actualCost = round((float) $linked->where('movement_type', 'site_to_unit')->sum('total_cost') - (float) $linked->where('movement_type', 'return_to_store')->sum('total_cost'), 2);
            $budgetQty = round((float) $boq->budget_qty, 2);
            $varianceQty = round($budgetQty - $netAllocated, 2);
            $usagePct = $budgetQty > 0 ? round(($netAllocated / $budgetQty) * 100, 1) : 0;

            $flag = 'on_budget';
            if ($budgetQty > 0 && $netAllocated > $budgetQty) {
                $flag = 'overrun';
                $overrunCount++;
            } elseif ($budgetQty > 0 && $usagePct >= 85) {
                $flag = 'watch';
            }

            $reconciliation[] = [
                'boq_item_id' => $boq->id,
                'item_code' => $boq->item_code ?: $boq->section_code,
                'boq_type' => $boq->boq_type,
                'description' => $boq->description,
                'unit_name' => $boq->unit_id && $unitMap->has($boq->unit_id) ? $unitMap->get($boq->unit_id)->name : 'Project-Wide',
                'unit_of_measure' => $boq->unit_of_measure,
                'budget_qty' => $budgetQty,
                'budget_amount' => round((float) $boq->budget_amount, 2),
                'transferred_to_site' => $transferredToSite,
                'net_allocated_to_unit' => $netAllocated,
                'variance_qty' => $varianceQty,
                'usage_percent' => $usagePct,
                'actual_cost' => $actualCost,
                'flag' => $flag,
            ];
        }

        $totalMaterialCost = round(
            (float) $issues->where('movement_type', 'site_to_unit')->sum('total_cost')
            - (float) $issues->where('movement_type', 'return_to_store')->sum('total_cost'),
            2
        );

        return [
            'currency' => $currency,
            'projects' => $projects->all(),
            'active_project_id' => $activeProjectId,
            'warehouses' => $warehouses->all(),
            'variants' => $variants,
            'units' => $units->all(),
            'boq_items' => $boqItems->all(),
            'issues' => $issues->all(),
            'reconciliation' => $reconciliation,
            'overrun_count' => $overrunCount,
            'total_material_cost' => $totalMaterialCost,
        ];
    }

    public function pmDashboard(User $user, ?int $projectId = null): array
    {
        $this->permit($user, 'construction.view');
        $projects = Project::where('tenant_id', $user->tenant_id)->orderByDesc('id')->get(['id', 'code', 'name', 'status']);
        $activeProjectId = $this->resolveProjectId($user->tenant_id, $projectId);
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';

        if (! $activeProjectId) {
            return [
                'currency' => $currency,
                'projects' => [],
                'active_project_id' => null,
                'units' => [],
                'gantt_tasks' => [],
                'delay_prompts' => [],
                'risks' => [],
                'qaqc_certificates' => [],
                'sheq_records' => [],
                'handovers' => [],
                'ai_configured' => app(MistralClient::class)->isConfigured(),
            ];
        }

        $units = ConstructionUnit::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderBy('code')->get();
        $rawTasks = ConstructionGanttTask::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderBy('planned_start')->orderBy('id')->get();
        $today = now()->startOfDay();

        $ganttTasks = [];
        $delayPrompts = [];
        foreach ($rawTasks as $t) {
            $start = Carbon::parse($t->planned_start)->startOfDay();
            $end = Carbon::parse($t->planned_end)->startOfDay();
            $totalDays = max(1, (int) $start->diffInDays($end) + 1);
            $slippageDays = 0;
            $isDelayed = false;
            $promptMsg = null;

            if ((int) $t->progress_percent < 100) {
                if ($today->gt($end)) {
                    $slippageDays = (int) $end->diffInDays($today);
                    $isDelayed = true;
                    $promptMsg = "Past planned finish ({$end->toDateString()}) by {$slippageDays} day(s) at {$t->progress_percent}% progress. Log delay cause & assess Extension of Time (EOT) claim.";
                } elseif ($today->gt($start)) {
                    $elapsedDays = (int) $start->diffInDays($today);
                    $expectedPct = min(100, (int) round(($elapsedDays / $totalDays) * 100));
                    if (($expectedPct - (int) $t->progress_percent) >= 20) {
                        $isDelayed = true;
                        $slippageDays = max(1, (int) round((($expectedPct - (int) $t->progress_percent) / 100) * $totalDays));
                        $promptMsg = "Behind schedule: expected ~{$expectedPct}% vs actual {$t->progress_percent}% (~{$slippageDays}d slippage). Review labour/materials.";
                    }
                }
            }

            $taskArr = [
                ...$t->toArray(),
                'duration_days' => $totalDays,
                'is_delayed' => $isDelayed,
                'slippage_days' => $slippageDays,
            ];
            $ganttTasks[] = $taskArr;

            if ($isDelayed) {
                $delayPrompts[] = [
                    'task_id' => $t->id,
                    'wbs_code' => $t->wbs_code,
                    'title' => $t->title,
                    'phase' => $t->phase,
                    'is_critical' => (bool) $t->is_critical,
                    'slippage_days' => $slippageDays,
                    'delay_reason' => $t->delay_reason,
                    'eot_days_claimed' => (int) $t->eot_days_claimed,
                    'prompt' => $promptMsg,
                ];
            }
        }

        $risks = ConstructionRisk::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderByDesc('score')->get();
        $qaqc = ConstructionQaqcCertificate::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderByDesc('inspection_date')->get();
        $sheq = ConstructionSheqRecord::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderByDesc('record_date')->get();
        $handovers = ConstructionHandover::where('tenant_id', $user->tenant_id)->where('project_id', $activeProjectId)->orderByDesc('handover_date')->get();

        return [
            'currency' => $currency,
            'projects' => $projects->all(),
            'active_project_id' => $activeProjectId,
            'units' => $units->all(),
            'gantt_tasks' => $ganttTasks,
            'delay_prompts' => $delayPrompts,
            'risks' => $risks->all(),
            'qaqc_certificates' => $qaqc->all(),
            'sheq_records' => $sheq->all(),
            'handovers' => $handovers->all(),
            'ai_configured' => app(MistralClient::class)->isConfigured(),
        ];
    }

    // ---- QS WRITE METHODS ----
    public function storeUnit(User $user, array $data): ConstructionUnit
    {
        $this->permit($user, 'construction.manage');

        return ConstructionUnit::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $data['project_id'],
            'code' => $data['code'],
            'name' => $data['name'],
            'unit_type' => $data['unit_type'] ?? 'house',
            'status' => $data['status'] ?? 'in_progress',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function storeSurvey(User $user, array $data): ConstructionSurvey
    {
        $this->permit($user, 'construction.manage');

        return ConstructionSurvey::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $data['project_id'],
            'unit_id' => $data['unit_id'] ?? null,
            'survey_type' => $data['survey_type'] ?? 'topographical',
            'reference' => $data['reference'] ?? null,
            'title' => $data['title'],
            'surveyor_name' => $data['surveyor_name'] ?? null,
            'survey_date' => $data['survey_date'],
            'findings' => $data['findings'] ?? null,
            'status' => $data['status'] ?? 'completed',
        ]);
    }

    public function storeBoqItem(User $user, array $data): ConstructionBoqItem
    {
        $this->permit($user, 'construction.manage');
        $qty = (float) ($data['budget_qty'] ?? 0);
        $rate = (float) ($data['unit_rate'] ?? 0);

        return ConstructionBoqItem::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $data['project_id'],
            'unit_id' => $data['unit_id'] ?? null,
            'boq_type' => $data['boq_type'] ?? 'approved',
            'section_code' => $data['section_code'] ?? null,
            'item_code' => $data['item_code'] ?? null,
            'description' => $data['description'],
            'unit_of_measure' => $data['unit_of_measure'] ?? 'unit',
            'budget_qty' => $qty,
            'unit_rate' => $rate,
            'budget_amount' => round($qty * $rate, 2),
            'inventory_variant_id' => $data['inventory_variant_id'] ?? null,
            'status' => $data['status'] ?? 'approved',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function storeIpc(User $user, array $data): ConstructionIpc
    {
        $this->permit($user, 'construction.manage');
        $projectId = (int) $data['project_id'];
        $currency = Company::where('tenant_id', $user->tenant_id)->value('base_currency') ?: 'USD';

        $boqItems = ConstructionBoqItem::where('tenant_id', $user->tenant_id)
            ->where('project_id', $projectId)
            ->get()
            ->keyBy('id');

        $measurements = is_array($data['line_measurements'] ?? null) ? $data['line_measurements'] : [];
        $grossValuation = 0.0;
        $normalizedLines = [];

        foreach ($measurements as $m) {
            $boq = $boqItems->get((int) ($m['boq_item_id'] ?? 0));
            if (! $boq) {
                continue;
            }
            $cumQty = (float) ($m['cumulative_qty'] ?? 0);
            $rate = (float) $boq->unit_rate;
            $val = round($cumQty * $rate, 2);
            $grossValuation += $val;
            $normalizedLines[] = [
                'boq_item_id' => $boq->id,
                'item_code' => $boq->item_code ?: $boq->section_code,
                'description' => $boq->description,
                'unit_of_measure' => $boq->unit_of_measure,
                'budget_qty' => (float) $boq->budget_qty,
                'unit_rate' => $rate,
                'cumulative_qty' => $cumQty,
                'cumulative_value' => $val,
            ];
        }

        if ($grossValuation <= 0 && isset($data['gross_valuation'])) {
            $grossValuation = (float) $data['gross_valuation'];
        }
        $grossValuation = round($grossValuation, 2);

        $previousCertified = isset($data['previous_certified']) && $data['previous_certified'] !== ''
            ? (float) $data['previous_certified']
            : round((float) ConstructionIpc::where('tenant_id', $user->tenant_id)->where('project_id', $projectId)->max('gross_valuation'), 2);

        $thisPeriodGross = max(0, round($grossValuation - $previousCertified, 2));
        $retentionPct = isset($data['retention_percent']) ? (float) $data['retention_percent'] : 5.0;
        $retentionAmount = round($thisPeriodGross * ($retentionPct / 100), 2);
        $advanceRecovery = (float) ($data['advance_recovery'] ?? 0);
        $netBeforeVat = max(0, round($thisPeriodGross - $retentionAmount - $advanceRecovery, 2));
        $vatRate = isset($data['vat_rate']) ? (float) $data['vat_rate'] : 15.5;
        $vatAmount = round($netBeforeVat * ($vatRate / 100), 2);
        $netPayable = round($netBeforeVat + $vatAmount, 2);

        $nextSeq = ConstructionIpc::where('tenant_id', $user->tenant_id)->where('project_id', $projectId)->count() + 1;
        $certNo = $data['certificate_number'] ?? sprintf('IPC-%03d', $nextSeq);

        $ipc = ConstructionIpc::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $projectId,
            'certificate_number' => $certNo,
            'valuation_date' => $data['valuation_date'] ?? now()->toDateString(),
            'period_from' => $data['period_from'] ?? null,
            'period_to' => $data['period_to'] ?? null,
            'currency' => $currency,
            'status' => $data['status'] ?? 'draft',
            'gross_valuation' => $grossValuation,
            'previous_certified' => $previousCertified,
            'this_period_gross' => $thisPeriodGross,
            'retention_percent' => $retentionPct,
            'retention_amount' => $retentionAmount,
            'advance_recovery' => $advanceRecovery,
            'net_before_vat' => $netBeforeVat,
            'vat_rate' => $vatRate,
            'vat_amount' => $vatAmount,
            'net_payable' => $netPayable,
            'line_measurements' => $normalizedLines,
            'certified_by' => $data['certified_by'] ?? $user->name,
            'client_rep' => $data['client_rep'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        Audit::record('construction.ipc_created', (string) $ipc->id, ['cert' => $certNo, 'net_payable' => $netPayable]);

        return $ipc;
    }

    public function updateIpcStatus(User $user, int $id, string $status): ConstructionIpc
    {
        $this->permit($user, 'construction.manage');
        $ipc = ConstructionIpc::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $ipc->update(['status' => $status]);

        return $ipc->fresh();
    }

    // ---- SITE STORES & MATERIAL ALLOCATION ----
    public function tagWarehouse(User $user, int $warehouseId, array $data): Warehouse
    {
        $this->permit($user, 'construction.manage');
        $wh = Warehouse::where('tenant_id', $user->tenant_id)->findOrFail($warehouseId);
        $wh->warehouse_type = $data['warehouse_type'];
        $wh->project_id = $data['warehouse_type'] === 'site_store' ? ($data['project_id'] ?? null) : null;
        $wh->save();

        return $wh->fresh();
    }

    public function storeSiteIssue(User $user, array $data): ConstructionSiteIssue
    {
        $this->permit($user, 'construction.manage');
        $qty = (float) $data['quantity'];
        $unitCost = (float) ($data['unit_cost'] ?? 0);
        $totalCost = round($qty * $unitCost, 2);

        $issue = ConstructionSiteIssue::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $data['project_id'],
            'unit_id' => $data['unit_id'] ?? null,
            'boq_item_id' => $data['boq_item_id'] ?? null,
            'source_warehouse_id' => $data['source_warehouse_id'] ?? null,
            'site_warehouse_id' => $data['site_warehouse_id'] ?? null,
            'movement_type' => $data['movement_type'] ?? 'site_to_unit',
            'product_variant_id' => $data['product_variant_id'] ?? null,
            'item_description' => $data['item_description'],
            'unit_of_measure' => $data['unit_of_measure'] ?? 'unit',
            'quantity' => $qty,
            'unit_cost' => $unitCost,
            'total_cost' => $totalCost,
            'issue_date' => $data['issue_date'] ?? now()->toDateString(),
            'issued_by_name' => $data['issued_by_name'] ?? $user->name,
            'received_by_name' => $data['received_by_name'] ?? null,
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        // Auto-post material allocation cost into Project Job Costing P&L
        if ($issue->movement_type === 'site_to_unit' && $totalCost > 0) {
            ProjectCost::create([
                'tenant_id' => $user->tenant_id,
                'project_id' => $issue->project_id,
                'category' => 'materials',
                'description' => "Site Issue: {$issue->item_description} ({$qty} {$issue->unit_of_measure})",
                'amount' => $totalCost,
                'cost_date' => $issue->issue_date,
                'reference' => $issue->reference ?: ('SITE-ISS-'.$issue->id),
            ]);
        }

        Audit::record('construction.site_issue_recorded', (string) $issue->id, [
            'movement_type' => $issue->movement_type,
            'qty' => $qty,
            'total_cost' => $totalCost,
        ]);

        return $issue;
    }

    // ---- PM: GANTT, RISKS, QA/QC, SHEQ/HIRA, HANDOVER ----
    public function storeGanttTask(User $user, array $data): ConstructionGanttTask
    {
        $this->permit($user, 'construction.manage');

        return ConstructionGanttTask::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $data['project_id'],
            'unit_id' => $data['unit_id'] ?? null,
            'wbs_code' => $data['wbs_code'] ?? null,
            'title' => $data['title'],
            'phase' => $data['phase'] ?? 'Superstructure',
            'planned_start' => $data['planned_start'],
            'planned_end' => $data['planned_end'],
            'actual_start' => $data['actual_start'] ?? null,
            'actual_end' => $data['actual_end'] ?? null,
            'progress_percent' => (int) ($data['progress_percent'] ?? 0),
            'dependency_task_id' => $data['dependency_task_id'] ?? null,
            'is_critical' => (bool) ($data['is_critical'] ?? false),
            'assigned_to' => $data['assigned_to'] ?? null,
            'delay_reason' => $data['delay_reason'] ?? null,
            'eot_days_claimed' => (int) ($data['eot_days_claimed'] ?? 0),
            'status' => $data['status'] ?? 'in_progress',
        ]);
    }

    public function updateGanttTask(User $user, int $id, array $data): ConstructionGanttTask
    {
        $this->permit($user, 'construction.manage');
        $task = ConstructionGanttTask::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $task->fill(collect($data)->only([
            'progress_percent', 'actual_start', 'actual_end', 'delay_reason',
            'eot_days_claimed', 'status', 'is_critical', 'assigned_to',
        ])->all());
        if ((int) $task->progress_percent >= 100) {
            $task->status = 'completed';
            if (! $task->actual_end) {
                $task->actual_end = now()->toDateString();
            }
        }
        $task->save();

        return $task->fresh();
    }

    public function storeRisk(User $user, array $data): ConstructionRisk
    {
        $this->permit($user, 'construction.manage');
        $l = max(1, min(5, (int) ($data['likelihood'] ?? 3)));
        $i = max(1, min(5, (int) ($data['impact'] ?? 3)));

        return ConstructionRisk::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $data['project_id'],
            'title' => $data['title'],
            'category' => $data['category'] ?? 'schedule',
            'likelihood' => $l,
            'impact' => $i,
            'score' => $l * $i,
            'cost_exposure' => (float) ($data['cost_exposure'] ?? 0),
            'schedule_impact_days' => (int) ($data['schedule_impact_days'] ?? 0),
            'mitigation_plan' => $data['mitigation_plan'] ?? null,
            'owner_name' => $data['owner_name'] ?? null,
            'status' => $data['status'] ?? 'open',
        ]);
    }

    public function storeQaqc(User $user, array $data): ConstructionQaqcCertificate
    {
        $this->permit($user, 'construction.manage');
        $seq = ConstructionQaqcCertificate::where('tenant_id', $user->tenant_id)->where('project_id', $data['project_id'])->count() + 1;

        return ConstructionQaqcCertificate::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $data['project_id'],
            'unit_id' => $data['unit_id'] ?? null,
            'certificate_number' => $data['certificate_number'] ?? sprintf('QAQC-%03d', $seq),
            'stage_name' => $data['stage_name'],
            'inspection_type' => $data['inspection_type'] ?? 'stage_inspection',
            'inspection_date' => $data['inspection_date'] ?? now()->toDateString(),
            'inspector_name' => $data['inspector_name'] ?? $user->name,
            'checklist_results' => $data['checklist_results'] ?? [],
            'result' => $data['result'] ?? 'pass',
            'signed_by' => $data['signed_by'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function storeSheq(User $user, array $data): ConstructionSheqRecord
    {
        $this->permit($user, 'construction.manage');
        $seq = ConstructionSheqRecord::where('tenant_id', $user->tenant_id)->where('project_id', $data['project_id'])->count() + 1;

        return ConstructionSheqRecord::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $data['project_id'],
            'record_type' => $data['record_type'] ?? 'hira_meeting',
            'reference' => $data['reference'] ?? sprintf('SHEQ-%03d', $seq),
            'title' => $data['title'],
            'record_date' => $data['record_date'] ?? now()->toDateString(),
            'conducted_by' => $data['conducted_by'] ?? $user->name,
            'attendees_count' => (int) ($data['attendees_count'] ?? 0),
            'hazards_identified' => $data['hazards_identified'] ?? null,
            'control_measures' => $data['control_measures'] ?? null,
            'severity' => $data['severity'] ?? 'low',
            'nssa_reportable' => (bool) ($data['nssa_reportable'] ?? false),
            'status' => $data['status'] ?? 'open',
        ]);
    }

    public function storeHandover(User $user, array $data): ConstructionHandover
    {
        $this->permit($user, 'construction.manage');
        $seq = ConstructionHandover::where('tenant_id', $user->tenant_id)->where('project_id', $data['project_id'])->count() + 1;
        $date = Carbon::parse($data['handover_date'] ?? now());
        $dlpMonths = (int) ($data['dlp_months'] ?? 12);
        $dlpEnd = $date->copy()->addMonths($dlpMonths)->toDateString();

        $handover = ConstructionHandover::create([
            'tenant_id' => $user->tenant_id,
            'project_id' => $data['project_id'],
            'unit_id' => $data['unit_id'] ?? null,
            'handover_type' => $data['handover_type'] ?? 'practical_completion',
            'certificate_number' => $data['certificate_number'] ?? sprintf('HO-%03d', $seq),
            'handover_date' => $date->toDateString(),
            'dlp_months' => $dlpMonths,
            'dlp_end_date' => $dlpEnd,
            'retention_release_amount' => (float) ($data['retention_release_amount'] ?? 0),
            'snag_items' => $data['snag_items'] ?? [],
            'client_representative' => $data['client_representative'] ?? null,
            'contractor_representative' => $data['contractor_representative'] ?? $user->name,
            'status' => $data['status'] ?? 'practical_issued',
            'notes' => $data['notes'] ?? null,
        ]);

        if ($handover->unit_id) {
            ConstructionUnit::where('tenant_id', $user->tenant_id)
                ->whereKey($handover->unit_id)
                ->update(['handover_status' => $handover->status, 'dlp_ends_on' => $dlpEnd]);
        }

        return $handover;
    }

    public function aiProjectAdvisory(User $user, int $projectId): array
    {
        $this->permit($user, 'construction.view');
        $pm = $this->pmDashboard($user, $projectId);
        $site = $this->siteDashboard($user, $projectId);
        $mistral = app(MistralClient::class);

        $summary = json_encode([
            'delayed_tasks' => $pm['delay_prompts'],
            'open_risks' => collect($pm['risks'])->where('status', '!=', 'closed')->take(8)->values()->all(),
            'boq_overruns' => collect($site['reconciliation'])->where('flag', 'overrun')->values()->all(),
            'sheq_high' => collect($pm['sheq_records'])->whereIn('severity', ['high', 'critical'])->values()->all(),
        ], JSON_PRETTY_PRINT);

        if ($mistral->isConfigured()) {
            $res = $mistral->chatJson(
                "You are a senior Zimbabwean Construction Project Director & QS inside Betterlink One ERP.\nReview this live site telemetry (delays, BOQ material overruns, risks, SHEQ):\n{$summary}\nReturn ONLY valid JSON with key \"advisory\" containing 4-6 concise, actionable executive bullets on schedule recovery, EOT documentation, BOQ wastage control, and SHEQ/NSSA compliance.",
                null,
                [],
                35
            );
            if (is_array($res) && ! empty($res['advisory'])) {
                $text = is_array($res['advisory'])
                    ? implode("\n", array_map(fn ($l) => '• '.ltrim((string) $l, "•- "), $res['advisory']))
                    : (string) $res['advisory'];

                return ['advisory' => $text, 'engine' => 'mistral'];
            }
        }

        return [
            'advisory' => sprintf(
                "• Schedule: %d delayed task(s) flagged — document delay causes and submit Extension of Time (EOT) notices promptly.\n• Materials & BOQ: %d BOQ line(s) in material overrun — audit site store issue notes against measured work.\n• Risk & SHEQ: %d open project risk(s) tracked; ensure HIRA meetings and QA/QC stage certificates are signed before concrete pours or handovers.",
                count($pm['delay_prompts']),
                $site['overrun_count'],
                collect($pm['risks'])->where('status', '!=', 'closed')->count()
            ),
            'engine' => 'summary',
        ];
    }
}
