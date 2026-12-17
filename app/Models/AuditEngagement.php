<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AuditEngagement extends TenantRecord
{
    protected $guarded = [];

    protected $casts = [
        'independence_confirmed' => 'boolean',
    ];

    public function workingPapers(): HasMany
    {
        return $this->hasMany(AuditWorkingPaper::class, 'engagement_id');
    }

    public function pbcRequests(): HasMany
    {
        return $this->hasMany(AuditPbcRequest::class, 'engagement_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(AuditAdjustment::class, 'engagement_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(AuditFinding::class, 'engagement_id');
    }
}
