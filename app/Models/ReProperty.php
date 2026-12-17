<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class ReProperty extends TenantRecord
{
    protected $table = 're_properties';

    protected $guarded = [];

    public function units(): HasMany
    {
        return $this->hasMany(ReUnit::class, 'property_id');
    }

    public function leases(): HasMany
    {
        return $this->hasMany(ReLease::class, 'property_id');
    }
}
