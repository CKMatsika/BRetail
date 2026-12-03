<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FiscalCurrencyMapping extends TenantRecord
{
    protected $fillable = [
        'tenant_id', 'fiscal_device_id', 'source_currency', 'zimra_currency', 'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(FiscalDevice::class, 'fiscal_device_id');
    }
}
