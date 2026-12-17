<?php

namespace App\Models;

class AuditorAccessPass extends TenantRecord
{
    protected $guarded = [];

    protected $casts = [
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];
}
