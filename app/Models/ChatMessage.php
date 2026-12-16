<?php

namespace App\Models;

class ChatMessage extends TenantRecord
{
    protected $casts = [
        'latitude' => 'decimal:6',
        'longitude' => 'decimal:6',
    ];
}
