<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FiscalDay extends TenantRecord
{
    protected $fillable = [
        'tenant_id', 'fiscal_device_id', 'fiscal_day_no', 'status',
        'opened_at', 'closed_at', 'reconciliation_mode', 'counters',
        'device_signature', 'server_signature', 'receipt_count', 'closing_error_code',
    ];

    protected $casts = [
        'fiscal_day_no' => 'integer',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'counters' => 'array',
        'device_signature' => 'array',
        'server_signature' => 'array',
        'receipt_count' => 'integer',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(FiscalDevice::class, 'fiscal_device_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(FiscalReceipt::class, 'fiscal_day_id');
    }
}
