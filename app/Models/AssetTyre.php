<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetTyre extends TenantRecord
{
    protected $casts = [
        'fitted_date' => 'date:Y-m-d',
        'removed_date' => 'date:Y-m-d',
        'fitted_odometer' => 'integer',
        'removed_odometer' => 'integer',
        'cost' => 'decimal:2',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'asset_id');
    }
}
