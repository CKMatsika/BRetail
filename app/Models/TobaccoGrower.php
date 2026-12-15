<?php

namespace App\Models;

class TobaccoGrower extends TenantRecord
{
    protected $casts = [
        'contracted_hectares' => 'decimal:2',
        'timb_min_package_per_ha' => 'decimal:2',
        'interest_rate_seasonal' => 'decimal:2',
        'alp_compliant' => 'boolean',
        'woodlot_compliant' => 'boolean',
    ];
}
