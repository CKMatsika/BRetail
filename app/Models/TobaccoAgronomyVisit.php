<?php

namespace App\Models;

class TobaccoAgronomyVisit extends TenantRecord
{
    protected $casts = [
        'visit_date' => 'date:Y-m-d',
        'planted_hectares' => 'decimal:2',
        'estimated_yield_kg' => 'decimal:2',
        'alp_verified' => 'boolean',
        'woodlot_verified' => 'boolean',
    ];
}
