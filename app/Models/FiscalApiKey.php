<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FiscalApiKey extends TenantRecord
{
    protected $fillable = [
        'tenant_id', 'fiscal_device_id', 'name', 'app_name',
        'api_key', 'api_secret_encrypted', 'active', 'last_used_at',
    ];

    protected $hidden = [
        'api_secret_encrypted',
    ];

    protected $casts = [
        'active' => 'boolean',
        'last_used_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(FiscalDevice::class, 'fiscal_device_id');
    }
}
