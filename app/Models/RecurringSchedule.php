<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecurringSchedule extends TenantRecord
{
    protected $casts = [
        'next_run_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'last_run_at' => 'datetime',
        'auto_email' => 'boolean',
        'items' => 'array',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(PosCustomer::class, 'customer_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
