<?php

namespace App\Models;

class TradeDocumentArchive extends TenantRecord
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
