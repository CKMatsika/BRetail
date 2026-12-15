<?php

namespace App\Models;

class ConstructionRisk extends TenantRecord
{
    protected $casts = [
        'likelihood' => 'integer',
        'impact' => 'integer',
        'score' => 'integer',
        'cost_exposure' => 'decimal:2',
        'schedule_impact_days' => 'integer',
    ];
}
