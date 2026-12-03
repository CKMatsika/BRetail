<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetFuelLog extends TenantRecord
{
    protected $casts = [
        'fill_date' => 'date:Y-m-d',
        'litres' => 'decimal:2',
        'price_per_litre' => 'decimal:2',
        'total_cost' => 'decimal:2',
        'odometer' => 'integer',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'asset_id');
    }
}
