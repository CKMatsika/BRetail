<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Models\CrmActivity;
use App\Models\CrmLead;
use App\Models\User;
use App\Services\Ai\MistralClient;
use App\Services\Audit;
use App\Services\Customers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

final class CrmService
{
    public const STAGE_PROBABILITY = [
        'new' => 10,
        'contacted' => 20,
        'qualified' => 40,
        'proposal' => 65,
        'won' => 100,
        'lost' => 0,
    ];

    public function list(User $user): array
    {
        abort_unless($user->canDo('crm.view'), 403);

        $leads = CrmLead::with(['owner:id,name', 'customer:id,name', 'activities.user:id,name'])
            ->latest('id')
            ->get();

        // Pull live Sales metrics (Quotes, Invoices, Outstanding) per linked customer_id
        $customerIds = $leads->pluck('customer_id')->filter()->unique()->values()->all();
        $salesMap = [];
        if (! empty($customerIds) && Schema::hasTable('trade_documents')) {
            $docs = DB::table('trade_documents')
                ->where('tenant_id', $user->tenant_id)
                ->whereIn('customer_id', $customerIds)
                ->whereIn('kind', ['quote', 'invoice', 'opening_receivable'])
                ->get(['id', 'customer_id', 'kind', 'total']);

            $allocs = Schema::hasTable('trade_allocations')
                ? DB::table('trade_allocations')
                    ->where('tenant_id', $user->tenant_id)
                    ->whereIn('target_id', $docs->pluck('id')->all())
                    ->groupBy('target_id')
                    ->selectRaw('target_id, SUM(amount) as paid')
                    ->pluck('paid', 'target_id')
                : collect();

            foreach ($docs as $d) {
                $cid = (int) $d->customer_id;
                $salesMap[$cid] ??= ['quotes_count' => 0, 'invoices_count' => 0, 'invoiced_total' => 0.0, 'outstanding_total' => 0.0];
                if ($d->kind === 'quote') {
                    $salesMap[$cid]['quotes_count']++;
                } else {
                    $salesMap[$cid]['invoices_count']++;
                    $salesMap[$cid]['invoiced_total'] += (float) $d->total;
                    $salesMap[$cid]['outstanding_total'] += max(0.0, (float) $d->total - (float) ($allocs[$d->id] ?? 0));
                }
            }
        }

        $enriched = $leads->map(function (CrmLead $l) use ($salesMap) {
            $prob = self::STAGE_PROBABILITY[$l->stage] ?? 20;
            $val = (float) $l->expected_value;
            $metrics = $l->customer_id ? ($salesMap[(int) $l->customer_id] ?? null) : null;

            return [
                ...$l->toArray(),
                'probability' => $prob,
                'weighted_value' => round($val * ($prob / 100), 2),
                'sales_metrics' => $metrics ? [
                    'quotes_count' => $metrics['quotes_count'],
                    'invoices_count' => $metrics['invoices_count'],
                    'invoiced_total' => round($metrics['invoiced_total'], 2),
                    'outstanding_total' => round($metrics['outstanding_total'], 2),
                ] : null,
            ];
        })->values();

        $open = $enriched->whereNotIn('stage', ['won', 'lost']);
        $won = $enriched->where('stage', 'won');

        return [
            'leads' => $enriched,
            'stats' => [
                'open_deals' => $open->count(),
                'pipeline_value' => round((float) $open->sum('expected_value'), 2),
                'weighted_pipeline' => round((float) $open->sum('weighted_value'), 2),
                'won_deals' => $won->count(),
                'won_value' => round((float) $won->sum('expected_value'), 2),
            ],
            'currency' => Company::first()?->base_currency ?? 'USD',
        ];
    }

    public function store(User $user, array $input): CrmLead
    {
        abort_unless($user->canDo('crm.manage'), 403);

        $d = Validator::make($input, [
            'company_name' => 'required|string|max:180',
            'contact_name' => 'nullable|string|max:140',
            'email' => 'nullable|email|max:180',
            'phone' => 'nullable|string|max:60',
            'source' => 'nullable|string|max:60',
            'stage' => 'nullable|in:new,contacted,qualified,proposal,won,lost',
            'expected_value' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|size:3',
            'expected_close_date' => 'nullable|date_format:Y-m-d',
            'next_follow_up' => 'nullable|date_format:Y-m-d',
            'notes' => 'nullable|string|max:3000',
        ])->validate();

        $lead = CrmLead::create([
            'owner_id' => $user->id,
            'company_name' => trim($d['company_name']),
            'contact_name' => $d['contact_name'] ?? null,
            'email' => $d['email'] ?? null,
            'phone' => $d['phone'] ?? null,
            'source' => $d['source'] ?? 'inbound',
            'stage' => $d['stage'] ?? 'new',
            'expected_value' => $d['expected_value'] ?? 0,
            'currency' => strtoupper($d['currency'] ?? (Company::first()?->base_currency ?? 'USD')),
            'expected_close_date' => $d['expected_close_date'] ?? null,
            'next_follow_up' => $d['next_follow_up'] ?? null,
            'notes' => $d['notes'] ?? null,
        ]);

        Audit::record('crm.lead_created', (string) $lead->id, ['company' => $lead->company_name]);

        return $lead;
    }

    public function update(User $user, int $id, array $input): CrmLead
    {
        abort_unless($user->canDo('crm.manage'), 403);
        $lead = CrmLead::findOrFail($id);

        $d = Validator::make($input, [
            'company_name' => 'sometimes|required|string|max:180',
            'contact_name' => 'nullable|string|max:140',
            'email' => 'nullable|email|max:180',
            'phone' => 'nullable|string|max:60',
            'stage' => 'sometimes|in:new,contacted,qualified,proposal,won,lost',
            'expected_value' => 'nullable|numeric|min:0',
            'expected_close_date' => 'nullable|date_format:Y-m-d',
            'next_follow_up' => 'nullable|date_format:Y-m-d',
            'notes' => 'nullable|string|max:3000',
        ])->validate();

        $lead->fill($d)->save();
        Audit::record('crm.lead_updated', (string) $lead->id, ['stage' => $lead->stage]);

        return $lead;
    }

    public function addActivity(User $user, int $leadId, array $input): CrmActivity
    {
        abort_unless($user->canDo('crm.manage'), 403);
        $lead = CrmLead::findOrFail($leadId);

        $d = Validator::make($input, [
            'type' => 'required|in:call,email,meeting,whatsapp,note',
            'subject' => 'required|string|max:200',
            'notes' => 'nullable|string|max:2000',
        ])->validate();

        return CrmActivity::create([
            'lead_id' => $lead->id,
            'user_id' => $user->id,
            'type' => $d['type'],
            'subject' => trim($d['subject']),
            'notes' => $d['notes'] ?? null,
            'completed_at' => now(),
        ]);
    }

    public function convertToCustomer(User $user, int $leadId, bool $forQuote = false): array
    {
        abort_unless($user->canDo('crm.manage'), 403);
        $lead = CrmLead::findOrFail($leadId);

        if ($lead->customer_id) {
            if ($forQuote && in_array($lead->stage, ['new', 'contacted', 'qualified'], true)) {
                $lead->update(['stage' => 'proposal']);
            }

            return [
                'lead' => $lead->fresh('customer'),
                'customer_id' => $lead->customer_id,
                'quote_url' => "/sales?tab=quotes&customer_id={$lead->customer_id}",
                'invoices_url' => "/sales?tab=invoices&customer_id={$lead->customer_id}",
                'message' => 'Lead is linked to Sales customer — ready for quotation.',
            ];
        }

        $customer = app(Customers::class)->save($user, [
            'name' => $lead->company_name,
            'email' => $lead->email,
            'phone' => $lead->phone,
        ]);

        $lead->update([
            'customer_id' => $customer->id,
            'stage' => $forQuote ? 'proposal' : (in_array($lead->stage, ['new', 'contacted'], true) ? 'qualified' : $lead->stage),
        ]);

        Audit::record('crm.lead_converted', (string) $lead->id, ['customer_id' => $customer->id]);

        return [
            'lead' => $lead->fresh('customer'),
            'customer' => $customer,
            'customer_id' => $customer->id,
            'quote_url' => "/sales?tab=quotes&customer_id={$customer->id}",
            'invoices_url' => "/sales?tab=invoices&customer_id={$customer->id}",
            'message' => "Converted {$lead->company_name} into a Sales customer.",
        ];
    }

    public function aiFollowUp(User $user, int $leadId): array
    {
        abort_unless($user->canDo('crm.view'), 403);
        $lead = CrmLead::with('activities')->findOrFail($leadId);
        $companyName = Company::first()?->name ?? 'Our Team';
        $ai = app(MistralClient::class);

        $context = [
            'company' => $lead->company_name,
            'contact' => $lead->contact_name,
            'stage' => $lead->stage,
            'expected_value' => (float) $lead->expected_value,
            'currency' => $lead->currency,
            'notes' => $lead->notes,
            'recent_activities' => $lead->activities->take(5)->pluck('subject')->all(),
        ];

        if ($ai->isConfigured()) {
            $res = $ai->chatJson(
                "Draft a high-converting B2B follow-up for this deal from {$companyName}. Return JSON with keys: next_best_action (string), email_subject (string), email_body (string), whatsapp_message (string). Deal: ".json_encode($context),
                'You are a top B2B Enterprise Sales Director in Zimbabwe & Southern Africa.'
            );
            if (is_array($res) && ! empty($res['whatsapp_message'])) {
                return ['source' => 'mistral_ai', ...$res];
            }
        }

        $contact = $lead->contact_name ?: $lead->company_name;

        return [
            'source' => 'deterministic_sales_coach',
            'next_best_action' => $lead->customer_id
                ? 'Send a formal Quotation in Customers & Sales and schedule a 15-minute review call.'
                : 'Convert lead to a Sales Customer and send an initial tailored Quotation.',
            'email_subject' => "Follow-up on Proposal — {$lead->company_name}",
            'email_body' => "Hi {$contact},\n\nThank you for your time discussing your requirements with {$companyName}. We have prepared the next steps for your {$lead->currency} ".number_format((float) $lead->expected_value, 2)." requirement and would love to walk you through our formal quotation this week.\n\nPlease let us know a convenient time for a brief call.\n\nBest regards,\n{$user->name}\n{$companyName}",
            'whatsapp_message' => "Hi {$contact}, checking in from {$companyName} regarding our discussion for {$lead->company_name}. Ready to share your formal quotation whenever you have 5 minutes!",
        ];
    }

    public function delete(User $user, int $id): void
    {
        abort_unless($user->canDo('crm.manage'), 403);
        CrmLead::findOrFail($id)->delete();
    }
}
