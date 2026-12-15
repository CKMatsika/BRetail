<?php

namespace App\Models;

class LegalVaultDocument extends TenantRecord
{
    protected $casts = [
        'ai_review' => 'array',
        'reviewed_at' => 'datetime',
    ];
}
