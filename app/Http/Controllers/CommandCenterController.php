<?php

namespace App\Http\Controllers;

use App\Services\Suite\AccountingIntelligenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CommandCenterController
{
    public function search(Request $r)
    {
        $u = $r->user();
        $tid = $u->tenant_id;
        $q = trim((string) $r->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%'.strtolower($q).'%';
        $results = [];

        // 1. Customers
        if (Schema::hasTable('pos_customers') && ($u->canDo('sales.view') || $u->canDo('pos.view'))) {
            $custs = DB::table('pos_customers')
                ->where('tenant_id', $tid)
                ->where(function ($w) use ($like) {
                    $w->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$like]);
                })
                ->limit(6)
                ->get(['id', 'name', 'phone', 'email']);
            foreach ($custs as $c) {
                $results[] = [
                    'type' => 'Customer',
                    'title' => $c->name,
                    'subtitle' => trim(($c->phone ?? '').' · '.($c->email ?? ''), ' ·'),
                    'url' => '/sales',
                ];
            }
        }

        // 2. Suppliers
        if (Schema::hasTable('suppliers') && $u->canDo('purchasing.view')) {
            $sups = DB::table('suppliers')
                ->where('tenant_id', $tid)
                ->whereRaw('LOWER(name) LIKE ?', [$like])
                ->limit(5)
                ->get(['id', 'name', 'phone']);
            foreach ($sups as $s) {
                $results[] = [
                    'type' => 'Supplier',
                    'title' => $s->name,
                    'subtitle' => $s->phone ?: 'Supplier',
                    'url' => '/purchasing',
                ];
            }
        }

        // 3. Invoices, Quotes, Bills & Receipts
        if (Schema::hasTable('trade_documents') && ($u->canDo('sales.view') || $u->canDo('purchasing.view'))) {
            $docs = DB::table('trade_documents')
                ->where('tenant_id', $tid)
                ->where(function ($w) use ($like) {
                    $w->whereRaw('LOWER(number) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(party_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(reference, \'\')) LIKE ?', [$like]);
                })
                ->orderByDesc('id')
                ->limit(8)
                ->get(['id', 'kind', 'number', 'party_name', 'total', 'date']);
            foreach ($docs as $d) {
                $isPurchase = in_array($d->kind, ['bill', 'receipt', 'supplier_payment', 'opening_payable'], true);
                $results[] = [
                    'type' => strtoupper(str_replace('_', ' ', $d->kind)),
                    'title' => "{$d->number} — {$d->party_name}",
                    'subtitle' => "{$d->date} · Total: ".number_format((float) $d->total, 2),
                    'url' => $isPurchase ? '/purchasing' : '/sales',
                ];
            }
        }

        // 4. Fixed Assets & Fleet Vehicles
        if (Schema::hasTable('fixed_assets') && $u->canDo('assets.view')) {
            $assets = DB::table('fixed_assets')
                ->where('tenant_id', $tid)
                ->where(function ($w) use ($like) {
                    $w->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(asset_tag, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(registration_number, \'\')) LIKE ?', [$like]);
                })
                ->limit(5)
                ->get(['id', 'name', 'asset_tag', 'registration_number']);
            foreach ($assets as $a) {
                $results[] = [
                    'type' => 'Asset / Fleet',
                    'title' => $a->name,
                    'subtitle' => trim(($a->asset_tag ?? '').' '.($a->registration_number ?? '')),
                    'url' => '/assets',
                ];
            }
        }

        // 5. Projects
        if (Schema::hasTable('projects') && $u->canDo('projects.view')) {
            $projs = DB::table('projects')
                ->where('tenant_id', $tid)
                ->where(function ($w) use ($like) {
                    $w->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(code, \'\')) LIKE ?', [$like]);
                })
                ->limit(5)
                ->get(['id', 'code', 'name', 'status']);
            foreach ($projs as $p) {
                $results[] = [
                    'type' => 'Project',
                    'title' => "{$p->code} · {$p->name}",
                    'subtitle' => strtoupper((string) $p->status),
                    'url' => '/projects',
                ];
            }
        }

        // 6. Real Estate Leases / Tenants
        if (Schema::hasTable('re_leases') && $u->canDo('property.view')) {
            $leases = DB::table('re_leases')
                ->where('tenant_id', $tid)
                ->where(function ($w) use ($like) {
                    $w->whereRaw('LOWER(tenant_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(lease_number) LIKE ?', [$like]);
                })
                ->limit(5)
                ->get(['id', 'lease_number', 'tenant_name', 'monthly_rent_usd']);
            foreach ($leases as $l) {
                $results[] = [
                    'type' => 'Lease / Tenant',
                    'title' => "{$l->lease_number} · {$l->tenant_name}",
                    'subtitle' => 'Rent: $'.number_format((float) $l->monthly_rent_usd, 2).'/mo',
                    'url' => '/real_estate_property',
                ];
            }
        }

        return response()->json(['results' => array_slice($results, 0, 20)]);
    }

    public function reminders(Request $r)
    {
        $u = $r->user();
        $tid = $u->tenant_id;
        $today = now()->toDateString();
        $reminders = [];

        // 1. Overdue Customer Invoices
        if (Schema::hasTable('trade_documents') && $u->canDo('sales.view')) {
            $allocs = Schema::hasTable('trade_allocations')
                ? DB::table('trade_allocations')
                    ->where('tenant_id', $tid)
                    ->groupBy('target_id')
                    ->selectRaw('target_id, SUM(amount) as paid')
                    ->pluck('paid', 'target_id')
                : collect();

            $openInvoices = DB::table('trade_documents')
                ->where('tenant_id', $tid)
                ->whereIn('kind', ['invoice', 'opening_receivable'])
                ->get(['id', 'total', 'due_on']);

            $overdueCount = 0;
            $overdueTotal = 0.0;
            foreach ($openInvoices as $inv) {
                $due = round((float) $inv->total - (float) ($allocs[$inv->id] ?? 0), 2);
                if ($due > 0.01 && $inv->due_on && $inv->due_on < $today) {
                    $overdueCount++;
                    $overdueTotal += $due;
                }
            }
            if ($overdueCount > 0) {
                $reminders[] = [
                    'id' => 'overdue_invoices',
                    'severity' => 'urgent',
                    'count' => $overdueCount,
                    'label' => 'Overdue Customer Invoices',
                    'detail' => '$'.number_format($overdueTotal, 2).' past due date',
                    'url' => '/sales?tab=invoices&status=overdue',
                ];
            }

            // 2. Unallocated Customer Overpayments / Credits
            $recAllocs = Schema::hasTable('trade_allocations')
                ? DB::table('trade_allocations')
                    ->where('tenant_id', $tid)
                    ->groupBy('document_id')
                    ->selectRaw('document_id, SUM(amount) as used')
                    ->pluck('used', 'document_id')
                : collect();

            $receipts = DB::table('trade_documents')
                ->where('tenant_id', $tid)
                ->where('kind', 'customer_receipt')
                ->get(['id', 'total']);

            $unallocCount = 0;
            $unallocTotal = 0.0;
            foreach ($receipts as $rec) {
                $rem = round((float) $rec->total - (float) ($recAllocs[$rec->id] ?? 0), 2);
                if ($rem > 0.01) {
                    $unallocCount++;
                    $unallocTotal += $rem;
                }
            }
            if ($unallocCount > 0) {
                $reminders[] = [
                    'id' => 'unallocated_credits',
                    'severity' => 'warning',
                    'count' => $unallocCount,
                    'label' => 'Unallocated Customer Credits',
                    'detail' => '$'.number_format($unallocTotal, 2).' ready to allocate to invoices',
                    'url' => '/sales?tab=customer_receipts',
                ];
            }
        }

        // 3. Purchase Orders Awaiting Approval
        if (Schema::hasTable('purchase_orders') && $u->canDo('purchasing.view')) {
            $pendingPos = DB::table('purchase_orders')
                ->where('tenant_id', $tid)
                ->where('status', 'draft')
                ->count();
            if ($pendingPos > 0) {
                $reminders[] = [
                    'id' => 'pending_pos',
                    'severity' => 'warning',
                    'count' => $pendingPos,
                    'label' => 'Purchase Orders Awaiting Approval',
                    'detail' => 'Review & approve draft POs',
                    'url' => '/purchasing?tab=orders',
                ];
            }
        }

        // 4. ZIMRA Statutory Filings Pending / Due
        if (Schema::hasTable('statutory_filings') && $u->canDo('statutories.view')) {
            $pendingTax = DB::table('statutory_filings')
                ->where('tenant_id', $tid)
                ->whereIn('status', ['draft', 'pending'])
                ->count();
            if ($pendingTax > 0) {
                $reminders[] = [
                    'id' => 'pending_statutories',
                    'severity' => 'urgent',
                    'count' => $pendingTax,
                    'label' => 'ZIMRA Statutory Filings Pending',
                    'detail' => 'VAT, PAYE, NSSA or QPD returns awaiting submission',
                    'url' => '/statutories',
                ];
            }
        }

        // 5. Open High/Critical Internal Audit Findings
        if (Schema::hasTable('audit_findings') && $u->canDo('internal_audit.view')) {
            $openFindings = DB::table('audit_findings')
                ->where('tenant_id', $tid)
                ->whereIn('severity', ['critical', 'high'])
                ->where('status', '!=', 'remediated')
                ->count();
            if ($openFindings > 0) {
                $reminders[] = [
                    'id' => 'audit_findings',
                    'severity' => 'urgent',
                    'count' => $openFindings,
                    'label' => 'High/Critical Audit Findings Open',
                    'detail' => 'Require management remediation',
                    'url' => '/internal_audit',
                ];
            }
        }

        // 6. Open Property Maintenance Tickets
        if (Schema::hasTable('re_maintenance_tickets') && $u->canDo('property.view')) {
            $openTickets = DB::table('re_maintenance_tickets')
                ->where('tenant_id', $tid)
                ->whereIn('status', ['open', 'in_progress'])
                ->count();
            if ($openTickets > 0) {
                $reminders[] = [
                    'id' => 'property_tickets',
                    'severity' => 'warning',
                    'count' => $openTickets,
                    'label' => 'Open Property Maintenance Tickets',
                    'detail' => 'Submitted by tenants or inspectors',
                    'url' => '/real_estate_property',
                ];
            }
        }

        // Role-Aware Executive Financial Snapshot (when accounting is enabled)
        $financeKpis = null;
        if ($u->canDo('accounting.view') && Schema::hasTable('chart_accounts')) {
            try {
                $ov = app(AccountingIntelligenceService::class)->overview($u);
                $financeKpis = [
                    'total_cash_usd' => $ov['kpis']['total_cash_usd'] ?? 0,
                    'net_profit_ytd_usd' => $ov['kpis']['net_profit_ytd_usd'] ?? 0,
                    'ar_owed_usd' => $ov['kpis']['ar_owed_usd'] ?? 0,
                    'ap_owed_usd' => $ov['kpis']['ap_owed_usd'] ?? 0,
                    'net_margin_pct' => $ov['ratios']['net_margin_pct'] ?? 0,
                ];
            } catch (\Throwable) {
                $financeKpis = null;
            }
        }

        return response()->json([
            'reminders' => $reminders,
            'finance_kpis' => $financeKpis,
        ]);
    }
}
