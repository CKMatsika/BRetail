<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReLease extends TenantRecord
{
    protected $table = 're_leases';

    protected $guarded = [];

    protected $hidden = ['portal_pin_hash', 'portal_token'];

    public function property(): BelongsTo
    {
        return $this->belongsTo(ReProperty::class, 'property_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ReUnit::class, 'unit_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(ReRentInvoice::class, 'lease_id');
    }
}
