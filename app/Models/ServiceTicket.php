<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceTicket extends TenantRecord
{
    protected $casts = [
        'warranty_covered' => 'boolean',
        'warranty_expires_on' => 'date:Y-m-d',
        'sla_due_date' => 'date:Y-m-d',
        'resolved_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(PosCustomer::class, 'customer_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(TradeDocument::class, 'invoice_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ServiceTicketLog::class, 'ticket_id')->latest('id');
    }
}
