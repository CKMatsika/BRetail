<?php

namespace App\Models;

class FreightTransporter extends TenantRecord
{
    protected $hidden = ['portal_pin_hash', 'portal_token'];

    protected $casts = [
        'git_expiry_date' => 'date:Y-m-d',
        'rating' => 'decimal:2',
    ];
}
