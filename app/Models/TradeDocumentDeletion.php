<?php

namespace App\Models;

class TradeDocumentDeletion extends TenantRecord
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
