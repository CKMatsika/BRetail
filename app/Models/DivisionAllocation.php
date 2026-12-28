<?php

namespace App\Models;

class DivisionAllocation extends TenantRecord
{
    protected $fillable = [
        'tenant_id',
        'entity_type',
        'entity_id',
        'division_id',
        'actor_id',
        'reason',
    ];

    public function division()
    {
        return $this->belongsTo(Division::class, 'division_id');
    }
}
