<?php

namespace App\Models;

class ConstructionHandover extends TenantRecord
{
    protected $casts = [
        'handover_date' => 'date:Y-m-d',
        'dlp_end_date' => 'date:Y-m-d',
        'dlp_months' => 'integer',
        'retention_release_amount' => 'decimal:2',
        'snag_items' => 'array',
    ];
}
