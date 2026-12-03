<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FiscalTaxMapping extends TenantRecord
{
    protected $fillable = [
        'tenant_id', 'fiscal_device_id', 'source_code', 'tax_id',
        'tax_code', 'tax_name', 'tax_percent', 'is_exempt',
    ];

    protected $casts = [
        'tax_id' => 'integer',
        'tax_percent' => 'float',
        'is_exempt' => 'boolean',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(FiscalDevice::class, 'fiscal_device_id');
    }
}
