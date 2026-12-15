<?php

namespace App\Models;

class StrategicPlan extends TenantRecord
{
    protected $casts = [
        'period_start' => 'date:Y-m-d',
        'period_end' => 'date:Y-m-d',
        'approved_at' => 'datetime',
    ];
}
