<?php

namespace App\Models;

class AuditFinding extends TenantRecord
{
    protected $guarded = [];

    protected $casts = [
        'is_repeat_finding' => 'boolean',
    ];
}
