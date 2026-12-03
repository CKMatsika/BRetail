<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetMaintenanceLog extends TenantRecord
{
    protected $casts = [
        'service_date' => 'date:Y-m-d',
        'next_service_date' => 'date:Y-m-d',
        'cost' => 'decimal:2',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'asset_id');
    }
}
