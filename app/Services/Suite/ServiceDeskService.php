<?php

namespace App\Services\Suite;

use App\Models\PosCustomer;
use App\Models\ServiceTicket;
use App\Models\ServiceTicketLog;
use App\Models\TradeDocument;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\Validator;

final class ServiceDeskService
{
    public function list(User $user): array
    {
        abort_unless($user->canDo('servicedesk.view'), 403);

        $tickets = ServiceTicket::with(['customer:id,name,phone,email', 'invoice:id,number,date', 'logs.user:id,name'])
            ->latest('id')
            ->get();

        $today = now()->toDateString();

        return [
            'tickets' => $tickets,
            'stats' => [
                'open' => $tickets->whereIn('status', ['open', 'in_progress', 'awaiting_parts'])->count(),
                'warranty_claims' => $tickets->where('warranty_covered', true)->count(),
                'overdue_sla' => $tickets->filter(fn ($t) => in_array($t->status, ['open', 'in_progress', 'awaiting_parts'], true) && $t->sla_due_date && $t->sla_due_date->toDateString() < $today)->count(),
                'resolved' => $tickets->whereIn('status', ['resolved', 'closed'])->count(),
            ],
            'lookups' => [
                'customers' => PosCustomer::orderBy('name')->get(['id', 'name']),
                'invoices' => TradeDocument::current()->where('kind', 'invoice')->latest('id')->limit(80)->get(['id', 'number', 'party_name', 'date']),
            ],
        ];
    }

    public function store(User $user, array $input): ServiceTicket
    {
        abort_unless($user->canDo('servicedesk.manage'), 403);

        $d = Validator::make($input, [
            'customer_id' => 'nullable|integer',
            'invoice_id' => 'nullable|integer',
            'product_name' => 'nullable|string|max:180',
            'serial_number' => 'nullable|string|max:120',
            'subject' => 'required|string|max:200',
            'description' => 'nullable|string|max:3000',
            'category' => 'required|in:warranty,repair,maintenance,installation,support',
            'priority' => 'required|in:low,normal,high,urgent',
            'warranty_covered' => 'sometimes|boolean',
            'warranty_expires_on' => 'nullable|date_format:Y-m-d',
            'assigned_to' => 'nullable|string|max:120',
            'sla_due_date' => 'nullable|date_format:Y-m-d',
        ])->validate();

        $next = (int) ServiceTicket::max('id') + 1;
        $number = 'TKT-'.str_pad((string) $next, 5, '0', STR_PAD_LEFT);

        $ticket = ServiceTicket::create([
            'ticket_number' => $number,
            'customer_id' => $d['customer_id'] ?? null,
            'invoice_id' => $d['invoice_id'] ?? null,
            'product_name' => $d['product_name'] ?? null,
            'serial_number' => $d['serial_number'] ?? null,
            'subject' => trim($d['subject']),
            'description' => $d['description'] ?? null,
            'category' => $d['category'],
            'priority' => $d['priority'],
            'status' => 'open',
            'warranty_covered' => (bool) ($d['warranty_covered'] ?? ($d['category'] === 'warranty')),
            'warranty_expires_on' => $d['warranty_expires_on'] ?? null,
            'assigned_to' => $d['assigned_to'] ?? $user->name,
            'sla_due_date' => $d['sla_due_date'] ?? now()->addDays(2)->toDateString(),
            'created_by' => $user->id,
        ]);

        Audit::record('servicedesk.ticket_created', (string) $ticket->id, ['ticket_number' => $number]);

        return $ticket;
    }

    public function updateStatus(User $user, int $id, array $input): ServiceTicket
    {
        abort_unless($user->canDo('servicedesk.manage'), 403);
        $ticket = ServiceTicket::findOrFail($id);

        $d = Validator::make($input, [
            'status' => 'required|in:open,in_progress,awaiting_parts,resolved,closed',
            'resolution_notes' => 'nullable|string|max:2000',
        ])->validate();

        $ticket->update([
            'status' => $d['status'],
            'resolution_notes' => $d['resolution_notes'] ?? $ticket->resolution_notes,
            'resolved_at' => in_array($d['status'], ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()) : null,
        ]);

        Audit::record('servicedesk.ticket_updated', (string) $ticket->id, ['status' => $d['status']]);

        return $ticket;
    }

    public function addLog(User $user, int $ticketId, array $input): ServiceTicketLog
    {
        abort_unless($user->canDo('servicedesk.manage'), 403);
        $ticket = ServiceTicket::findOrFail($ticketId);

        $d = Validator::make($input, [
            'note' => 'required|string|max:2000',
            'hours_spent' => 'nullable|numeric|min:0',
            'parts_cost' => 'nullable|numeric|min:0',
        ])->validate();

        return ServiceTicketLog::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'note' => trim($d['note']),
            'hours_spent' => $d['hours_spent'] ?? 0,
            'parts_cost' => $d['parts_cost'] ?? 0,
        ]);
    }
}
