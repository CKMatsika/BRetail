<?php

namespace App\Models;

class ExternalCounselBrief extends TenantRecord
{
    protected $casts = [
        'fee_budget' => 'decimal:2',
        'actual_billed' => 'decimal:2',
        'contingent_liability_provision' => 'decimal:2',
    ];
}
