<?php

namespace App\Models;

class MfiBorrower extends TenantRecord
{
    protected $hidden = ['portal_pin_hash', 'portal_token'];

    protected $casts = [
        'monthly_net_income' => 'decimal:2',
        'is_pep' => 'boolean',
    ];
}
