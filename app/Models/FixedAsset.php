<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedAsset extends TenantRecord
{
    protected $casts = [
        'purchase_date' => 'date:Y-m-d',
        'purchase_cost' => 'decimal:2',
        'salvage_value' => 'decimal:2',
        'accumulated_depreciation' => 'decimal:2',
        'insurance_expiry' => 'date:Y-m-d',
        'license_expiry' => 'date:Y-m-d',
        'last_depreciated_on' => 'date:Y-m-d',
        'current_odometer' => 'integer',
        'last_latitude' => 'float',
        'last_longitude' => 'float',
        'last_speed_kmh' => 'float',
        'last_tracked_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function maintenanceLogs(): HasMany
    {
        return $this->hasMany(AssetMaintenanceLog::class, 'asset_id')->latest('service_date');
    }

    public function fuelLogs(): HasMany
    {
        return $this->hasMany(AssetFuelLog::class, 'asset_id')->latest('fill_date');
    }

    public function tyres(): HasMany
    {
        return $this->hasMany(AssetTyre::class, 'asset_id')->latest('fitted_date');
    }

    public function trackingPings(): HasMany
    {
        return $this->hasMany(AssetTrackingPing::class, 'asset_id')->latest('recorded_at');
    }
}
