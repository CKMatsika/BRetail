<?php

namespace App\Models;

class LegalMatter extends TenantRecord
{
    protected $casts = [
        'hourly_rate' => 'decimal:2',
        'opened_on' => 'date:Y-m-d',
        'conflict_checked_at' => 'datetime',
        'last_statement_sent_at' => 'datetime',
        'is_confidential' => 'boolean',
        'ethical_wall_user_ids' => 'array',
    ];
}
