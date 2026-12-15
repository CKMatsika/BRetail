<?php

namespace App\Models;

class StatutoryProfile extends TenantRecord
{
    protected $casts = [
        'vat_registered' => 'boolean',
        'vat_rate' => 'decimal:2',
        'corporate_tax_rate' => 'decimal:2',
        'aids_levy_rate' => 'decimal:2',
        'zimdef_rate' => 'decimal:2',
        'sdf_rate' => 'decimal:2',
        'wcif_rate' => 'decimal:2',
        'nec_rate' => 'decimal:2',
        'pmv_cost_cap' => 'decimal:2',
        'fiscal_year_start_month' => 'integer',
    ];
}
