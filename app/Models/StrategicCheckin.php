<?php

namespace App\Models;

class StrategicCheckin extends TenantRecord
{
    protected $casts = [
        'reported_value' => 'decimal:2',
        'action_due_date' => 'date:Y-m-d',
    ];
}
