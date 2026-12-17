<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AmMandate extends TenantRecord
{
    protected $table = 'am_mandates';

    protected $guarded = [];

    public function holdings(): HasMany
    {
        return $this->hasMany(AmHolding::class, 'mandate_id');
    }

    public function billings(): HasMany
    {
        return $this->hasMany(AmFeeBilling::class, 'mandate_id');
    }
}
