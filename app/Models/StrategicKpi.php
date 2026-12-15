<?php

namespace App\Models;

class StrategicKpi extends TenantRecord
{
    protected $casts = [
        'baseline_value' => 'decimal:2',
        'target_value' => 'decimal:2',
        'current_value' => 'decimal:2',
        'weight_percent' => 'decimal:2',
        'due_date' => 'date:Y-m-d',
    ];
}
