<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Division extends TenantRecord
{
    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'division_id');
    }
}
