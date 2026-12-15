<?php

namespace App\Models;

class GovernanceRegister extends TenantRecord
{
    protected $casts = [
        'shareholding_count' => 'decimal:2',
        'shareholding_percent' => 'decimal:2',
        'appointed_on' => 'date:Y-m-d',
        'resigned_on' => 'date:Y-m-d',
    ];
}
