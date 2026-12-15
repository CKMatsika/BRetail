<?php

namespace App\Models;

class ConstructionGanttTask extends TenantRecord
{
    protected $casts = [
        'planned_start' => 'date:Y-m-d',
        'planned_end' => 'date:Y-m-d',
        'actual_start' => 'date:Y-m-d',
        'actual_end' => 'date:Y-m-d',
        'progress_percent' => 'integer',
        'is_critical' => 'boolean',
        'eot_days_claimed' => 'integer',
    ];
}
