<?php

namespace App\Services\Suite;

use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\PosCustomer;
use App\Models\Project;
use App\Models\ProjectCost;
use App\Models\ProjectDocument;
use App\Models\ProjectTask;
use App\Models\Tender;
use App\Models\TenantModule;
use App\Models\TradeDocument;
use App\Models\User;
use App\Services\AccountingAccess;
use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\PosMath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class ProjectService
{
    public function list(User $user): array
    {
        abort_unless($user->canDo('projects.view'), 403);

        $projects = Project::with(['customer:id,name', 'tasks', 'costs', 'linkedDocuments.document'])
            ->latest('id')
            ->get()
            ->map(function (Project $p) {
                $pnl = $this->computePnlData($p);
                $totalTasks = $p->tasks->count();
                $doneTasks = $p->tasks->where('status', 'done')->count();

                return [
                    ...$p->toArray(),
                    'actual_cost' => $pnl['total_direct_cost'],
                    'invoiced_revenue' => $pnl['invoiced_revenue'],
                    'uninvoiced_revenue' => $pnl['uninvoiced_revenue'],
                    'contract_value' => $pnl['contract_value'],
                    'billing_status' => $pnl['billing_status'],
                    'direct_gross_profit' => $pnl['direct_gross_profit'],
                    'projected_profit' => $pnl['projected_gross_profit'],
                    'margin_percent' => $pnl['gross_margin_percent'],
                    'budget_utilization_percent' => (float) $p->budget_cost > 0 ? round(($pnl['total_direct_cost'] / (float) $p->budget_cost) * 100, 1) : 0,
                    'task_progress' => ['done' => $doneTasks, 'total' => $totalTasks],
                    'pnl' => $pnl,
                ];
            });

        $enabled = TenantModule::where('enabled', true)->pluck('key')->all();

        $expenseAccounts = ChartAccount::where('active', true)
            ->whereIn('type', ['expense', 'cost_of_sales'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type']);

        $paymentAccounts = ChartAccount::where('active', true)
            ->where(function ($q) {
                $q->where('is_cash', true)->orWhere('type', 'asset')->orWhere('type', 'liability');
            })
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_cash', 'type']);

        return [
            'projects' => $projects,
            'stats' => [
                'active' => $projects->whereIn('status', ['planning', 'in_progress'])->count(),
                'completed' => $projects->where('status', 'completed')->count(),
                'total_budget_revenue' => round((float) $projects->sum('budget_revenue'), 2),
                'total_invoiced_revenue' => round((float) $projects->sum('invoiced_revenue'), 2),
                'total_actual_cost' => round((float) $projects->sum('actual_cost'), 2),
                'total_gross_profit' => round((float) $projects->sum('direct_gross_profit'), 2),
            ],
            'currency' => Company::first()?->base_currency ?? 'USD',
            'lookups' => [
                'customers' => PosCustomer::orderBy('name')->get(['id', 'name']),
                'tenders' => in_array('tenders', $enabled, true) ? Tender::latest('id')->limit(50)->get(['id', 'reference_number', 'title']) : [],
                'quotes' => TradeDocument::current()->where('kind', 'quote')->latest('id')->limit(60)->get(['id', 'number', 'party_name', 'total', 'currency', 'date']),
                'invoices' => TradeDocument::current()->whereIn('kind', ['invoice', 'credit_note'])->latest('id')->limit(80)->get(['id', 'number', 'kind', 'party_name', 'total', 'currency', 'date', 'status']),
                'bills' => TradeDocument::current()->whereIn('kind', ['bill', 'purchase_invoice'])->latest('id')->limit(80)->get(['id', 'number', 'kind', 'party_name', 'total', 'currency', 'date', 'status']),
                'expense_accounts' => $expenseAccounts,
                'payment_accounts' => $paymentAccounts,
            ],
        ];
    }

    public function buildPnl(User $user, int $projectId): array
    {
        abort_unless($user->canDo('projects.view'), 403);
        $project = Project::with(['customer:id,name', 'costs', 'linkedDocuments.document'])->findOrFail($projectId);

        return [
            'project' => $project,
            'company' => Company::first(),
            'pnl' => $this->computePnlData($project),
        ];
    }

    public function computePnlData(Project $p): array
    {
        $linkedDocs = $p->linkedDocuments ?? collect();
        $invoiced = 0.0;
        $creditNotes = 0.0;
        $linkedBillsTotal = 0.0;
        $linkedInvoices = [];
        $linkedBills = [];

        foreach ($linkedDocs as $link) {
            $doc = $link->document;
            if (! $doc) {
                continue;
            }
            $total = (float) $doc->total;
            if ($link->role === 'invoice' || $doc->kind === 'invoice') {
                $invoiced += $total;
                $linkedInvoices[] = [
                    'link_id' => $link->id,
                    'document_id' => $doc->id,
                    'number' => $doc->number,
                    'kind' => $doc->kind,
                    'party_name' => $doc->party_name,
                    'date' => $doc->date,
                    'total' => round($total, 2),
                    'status' => $doc->status,
                ];
            } elseif ($link->role === 'credit_note' || $doc->kind === 'credit_note') {
                $creditNotes += abs($total);
                $linkedInvoices[] = [
                    'link_id' => $link->id,
                    'document_id' => $doc->id,
                    'number' => $doc->number,
                    'kind' => 'credit_note',
                    'party_name' => $doc->party_name,
                    'date' => $doc->date,
                    'total' => -round(abs($total), 2),
                    'status' => $doc->status,
                ];
            } elseif ($link->role === 'bill' || in_array($doc->kind, ['bill', 'purchase_invoice'], true)) {
                $linkedBillsTotal += $total;
                $linkedBills[] = [
                    'link_id' => $link->id,
                    'document_id' => $doc->id,
                    'number' => $doc->number,
                    'party_name' => $doc->party_name,
                    'date' => $doc->date,
                    'total' => round($total, 2),
                ];
            }
        }

        $netInvoicedRevenue = round($invoiced - $creditNotes, 2);
        $contractValue = round((float) $p->budget_revenue, 2);
        if ($contractValue <= 0 && $p->quote_id) {
            $q = TradeDocument::find($p->quote_id);
            if ($q) {
                $contractValue = round((float) $q->total, 2);
            }
        }
        $effectiveContract = max($contractValue, $netInvoicedRevenue);
        $uninvoicedRevenue = round(max(0, $effectiveContract - $netInvoicedRevenue), 2);

        $billingStatus = $netInvoicedRevenue <= 0
            ? 'uninvoiced'
            : ($uninvoicedRevenue > 0.01 ? 'partially_invoiced' : 'fully_invoiced');

        // Direct costs: sum project_costs (excluding any that mirror an already-linked bill) + linked supplier bills
        $linkedBillIds = collect($linkedBills)->pluck('document_id')->all();
        $categoryTotals = [];
        $manualCostsTotal = 0.0;

        foreach ($p->costs ?? [] as $c) {
            if ($c->trade_document_id && in_array($c->trade_document_id, $linkedBillIds, true)) {
                continue; // Avoid double counting
            }
            $amt = (float) $c->amount;
            $manualCostsTotal += $amt;
            $cat = $c->category ?: 'other';
            $categoryTotals[$cat] = round(($categoryTotals[$cat] ?? 0) + $amt, 2);
        }

        if ($linkedBillsTotal > 0) {
            $categoryTotals['supplier_bills'] = round(($categoryTotals['supplier_bills'] ?? 0) + $linkedBillsTotal, 2);
        }

        $totalDirectCost = round($manualCostsTotal + $linkedBillsTotal, 2);
        $directGrossProfit = round($netInvoicedRevenue - $totalDirectCost, 2);
        $projectedGrossProfit = round($effectiveContract - $totalDirectCost, 2);
        $revenueBasis = $netInvoicedRevenue > 0 ? $netInvoicedRevenue : $effectiveContract;
        $marginPct = $revenueBasis > 0
            ? round((($revenueBasis - $totalDirectCost) / $revenueBasis) * 100, 1)
            : 0.0;

        return [
            'contract_value' => $effectiveContract,
            'invoiced_revenue' => $netInvoicedRevenue,
            'uninvoiced_revenue' => $uninvoicedRevenue,
            'billing_status' => $billingStatus,
            'linked_invoices' => $linkedInvoices,
            'linked_bills' => $linkedBills,
            'direct_costs_by_category' => $categoryTotals,
            'total_direct_cost' => $totalDirectCost,
            'direct_gross_profit' => $directGrossProfit,
            'projected_gross_profit' => $projectedGrossProfit,
            'gross_margin_percent' => $marginPct,
        ];
    }

    public function linkDocument(User $user, int $projectId, array $input): ProjectDocument
    {
        abort_unless($user->canDo('projects.manage'), 403);
        $project = Project::findOrFail($projectId);

        $d = Validator::make($input, [
            'trade_document_id' => 'required|integer',
            'role' => 'nullable|in:invoice,credit_note,quote,bill',
            'notes' => 'nullable|string|max:255',
        ])->validate();

        $doc = TradeDocument::findOrFail((int) $d['trade_document_id']);
        $role = $d['role'] ?? match ($doc->kind) {
            'credit_note' => 'credit_note',
            'quote' => 'quote',
            'bill', 'purchase_invoice' => 'bill',
            default => 'invoice',
        };

        $link = ProjectDocument::updateOrCreate(
            ['project_id' => $project->id, 'trade_document_id' => $doc->id],
            ['role' => $role, 'notes' => $d['notes'] ?? null]
        );

        Audit::record('projects.document_linked', (string) $project->id, [
            'trade_document_id' => $doc->id,
            'role' => $role,
        ]);

        return $link;
    }

    public function unlinkDocument(User $user, int $linkId): void
    {
        abort_unless($user->canDo('projects.manage'), 403);
        ProjectDocument::findOrFail($linkId)->delete();
    }

    public function store(User $user, array $input): Project
    {
        abort_unless($user->canDo('projects.manage'), 403);

        $d = Validator::make($input, [
            'code' => 'nullable|string|max:40',
            'name' => 'required|string|max:200',
            'customer_id' => 'nullable|integer',
            'tender_id' => 'nullable|integer',
            'quote_id' => 'nullable|integer',
            'status' => 'nullable|in:planning,in_progress,on_hold,completed,cancelled',
            'start_date' => 'nullable|date_format:Y-m-d',
            'due_date' => 'nullable|date_format:Y-m-d',
            'currency' => 'nullable|string|size:3',
            'budget_revenue' => 'nullable|numeric|min:0',
            'budget_cost' => 'nullable|numeric|min:0',
            'manager_name' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:3000',
        ])->validate();

        $code = trim((string) ($d['code'] ?? ''));
        if ($code === '') {
            $next = (int) Project::max('id') + 1;
            $code = 'PRJ-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        }

        $project = Project::create([
            'code' => strtoupper($code),
            'name' => trim($d['name']),
            'customer_id' => $d['customer_id'] ?? null,
            'tender_id' => $d['tender_id'] ?? null,
            'quote_id' => $d['quote_id'] ?? null,
            'status' => $d['status'] ?? 'planning',
            'start_date' => $d['start_date'] ?? now()->toDateString(),
            'due_date' => $d['due_date'] ?? null,
            'currency' => strtoupper($d['currency'] ?? (Company::first()?->base_currency ?? 'USD')),
            'budget_revenue' => $d['budget_revenue'] ?? 0,
            'budget_cost' => $d['budget_cost'] ?? 0,
            'manager_name' => $d['manager_name'] ?? $user->name,
            'description' => $d['description'] ?? null,
        ]);

        Audit::record('projects.created', (string) $project->id, ['code' => $project->code]);

        return $project;
    }

    public function update(User $user, int $id, array $input): Project
    {
        abort_unless($user->canDo('projects.manage'), 403);
        $project = Project::findOrFail($id);

        $d = Validator::make($input, [
            'name' => 'sometimes|required|string|max:200',
            'status' => 'sometimes|in:planning,in_progress,on_hold,completed,cancelled',
            'start_date' => 'nullable|date_format:Y-m-d',
            'due_date' => 'nullable|date_format:Y-m-d',
            'budget_revenue' => 'nullable|numeric|min:0',
            'budget_cost' => 'nullable|numeric|min:0',
            'manager_name' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:3000',
        ])->validate();

        $project->fill($d)->save();
        Audit::record('projects.updated', (string) $project->id, ['status' => $project->status]);

        return $project;
    }

    public function addTask(User $user, int $projectId, array $input): ProjectTask
    {
        abort_unless($user->canDo('projects.manage'), 403);
        $project = Project::findOrFail($projectId);

        $d = Validator::make($input, [
            'title' => 'required|string|max:200',
            'status' => 'nullable|in:todo,in_progress,done',
            'due_date' => 'nullable|date_format:Y-m-d',
            'assigned_to' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
        ])->validate();

        return ProjectTask::create([
            'project_id' => $project->id,
            'title' => trim($d['title']),
            'status' => $d['status'] ?? 'todo',
            'due_date' => $d['due_date'] ?? null,
            'assigned_to' => $d['assigned_to'] ?? null,
            'notes' => $d['notes'] ?? null,
        ]);
    }

    public function updateTask(User $user, int $taskId, array $input): ProjectTask
    {
        abort_unless($user->canDo('projects.manage'), 403);
        $task = ProjectTask::findOrFail($taskId);

        $d = Validator::make($input, [
            'status' => 'required|in:todo,in_progress,done',
        ])->validate();

        $task->update($d);

        return $task;
    }

    public function addCost(User $user, int $projectId, array $input): ProjectCost
    {
        abort_unless($user->canDo('projects.manage'), 403);
        $project = Project::findOrFail($projectId);

        $d = Validator::make($input, [
            'cost_date' => 'required|date_format:Y-m-d',
            'category' => 'required|in:materials,labor,subcontractor,equipment,transport,other',
            'description' => 'required|string|max:255',
            'reference' => 'nullable|string|max:100',
            'amount' => 'required|numeric|gt:0',
            'post_to_accounting' => 'nullable|boolean',
            'expense_account_id' => 'nullable|integer',
            'payment_account_id' => 'nullable|integer',
        ])->validate();

        return DB::transaction(function () use ($user, $project, $d) {
            $journalId = null;

            if (! empty($d['post_to_accounting']) && ! empty($d['expense_account_id']) && ! empty($d['payment_account_id'])) {
                $expenseAcct = ChartAccount::findOrFail((int) $d['expense_account_id']);
                $payAcct = ChartAccount::findOrFail((int) $d['payment_account_id']);
                $branch = Branch::first();
                $l = app(AccountingLedger::class);
                $amt = PosMath::money((string) $d['amount']);

                $batch = $l->manual($user, [
                    'request_id' => (string) Str::uuid(),
                    'book' => AccountingAccess::book(),
                    'branch_id' => $branch?->id,
                    'date' => $d['cost_date'],
                    'reference' => ($d['reference'] ?? null) ?: ('JOB-'.$project->code),
                    'description' => "Project {$project->code} ({$d['category']}): ".trim($d['description']),
                    'cashflow' => $payAcct->is_cash ? 'operating' : 'none',
                    'lines' => [
                        $l->line($expenseAcct->id, $amt, '0'),
                        $l->line($payAcct->id, '0', $amt),
                    ],
                ]);
                $journalId = $batch->id;
            }

            $cost = ProjectCost::create([
                'project_id' => $project->id,
                'cost_date' => $d['cost_date'],
                'category' => $d['category'],
                'description' => trim($d['description']),
                'reference' => $d['reference'] ?? null,
                'amount' => $d['amount'],
                'recorded_by' => $user->id,
                'journal_entry_id' => $journalId,
            ]);

            Audit::record('projects.cost_recorded', (string) $cost->id, [
                'project_id' => $project->id,
                'amount' => $d['amount'],
                'journal_entry_id' => $journalId,
            ]);

            return $cost;
        });
    }

    public function deleteCost(User $user, int $costId): void
    {
        abort_unless($user->canDo('projects.manage'), 403);
        ProjectCost::findOrFail($costId)->delete();
    }
}
