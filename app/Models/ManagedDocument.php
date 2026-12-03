<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManagedDocument extends TenantRecord
{
    protected $hidden = ['file_contents', 'extracted_text'];

    protected $casts = [
        'confidence_score' => 'decimal:2',
        'subtotal' => 'decimal:4',
        'tax_amount' => 'decimal:4',
        'total_amount' => 'decimal:4',
        'document_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'extracted_data' => 'array',
        'processed_at' => 'datetime',
    ];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
