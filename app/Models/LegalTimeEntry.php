<?php

namespace App\Models;

class LegalTimeEntry extends TenantRecord
{
    protected $casts = [
        'entry_date' => 'date:Y-m-d',
        'hours' => 'decimal:2',
        'rate' => 'decimal:2',
        'amount' => 'decimal:2',
        'billable' => 'boolean',
        'billed' => 'boolean',
    ];
}
