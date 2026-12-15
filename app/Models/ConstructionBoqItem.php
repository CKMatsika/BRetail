<?php

namespace App\Models;

class ConstructionBoqItem extends TenantRecord
{
    protected $casts = [
        'budget_qty' => 'decimal:4',
        'unit_rate' => 'decimal:2',
        'budget_amount' => 'decimal:2',
    ];
}
