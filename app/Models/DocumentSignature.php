<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentSignature extends TenantRecord
{
    protected $casts = ['signed_at' => 'datetime'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(TradeDocument::class, 'document_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
