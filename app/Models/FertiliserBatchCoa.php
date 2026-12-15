<?php

namespace App\Models;

class FertiliserBatchCoa extends TenantRecord
{
    protected $casts = [
        'production_date' => 'date:Y-m-d',
        'quantity_mt' => 'decimal:3',
        'target_n' => 'decimal:2',
        'target_p' => 'decimal:2',
        'target_k' => 'decimal:2',
        'target_s' => 'decimal:2',
        'actual_n' => 'decimal:2',
        'actual_p' => 'decimal:2',
        'actual_k' => 'decimal:2',
        'actual_s' => 'decimal:2',
        'moisture_percent' => 'decimal:2',
    ];
}
