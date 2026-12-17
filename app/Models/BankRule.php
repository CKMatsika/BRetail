<?php

namespace App\Models;

class BankRule extends TenantRecord
{
    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
    ];
}
