<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Models\CrmActivity;
use App\Models\CrmLead;
use App\Models\User;
use App\Services\Audit;
use App\Services\Customers;
use Illuminate\Support\Facades\Validator;

final class CrmService
{
    public function list(User $user): array
    {
        abort_unless($user->canDo('crm.view'), 403);

        $leads = CrmLead::with(['owner:id,name', 'customer:id,name', 'activities.user:id,name'])
            ->latest('id')
            ->get();

        $open = $leads->whereNotIn('stage', ['won', 'lost']);
        $won = $leads->where('stage', 'won');

        return [
            'leads' => $leads,
            'stats' => [
                'open_deals' => $open->count(),
                'pipeline_value' => round((float) $open->sum('expected_value'), 2),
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

    public function convertToCustomer(User $user, int $leadId): array
    {
        abort_unless($user->canDo('crm.manage'), 403);
        $lead = CrmLead::findOrFail($leadId);

        if ($lead->customer_id) {
            return ['lead' => $lead, 'message' => 'Lead is already linked to a customer in Sales.'];
        }

        $customer = app(Customers::class)->save($user, [
            'name' => $lead->company_name,
            'email' => $lead->email,
            'phone' => $lead->phone,
        ]);

        $lead->update([
            'customer_id' => $customer->id,
            'stage' => in_array($lead->stage, ['new', 'contacted'], true) ? 'qualified' : $lead->stage,
        ]);

        Audit::record('crm.lead_converted', (string) $lead->id, ['customer_id' => $customer->id]);

        return ['lead' => $lead->fresh('customer'), 'customer' => $customer, 'message' => "Converted {$lead->company_name} into a Sales customer."];
    }

    public function delete(User $user, int $id): void
    {
        abort_unless($user->canDo('crm.manage'), 403);
        CrmLead::findOrFail($id)->delete();
    }
}
