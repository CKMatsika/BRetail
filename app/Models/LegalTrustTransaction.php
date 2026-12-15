<?php

namespace App\Models;

class LegalTrustTransaction extends TenantRecord
{
    protected $casts = [
        'transaction_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        'running_balance' => 'decimal:2',
        'approved_at' => 'datetime',
    ];
}
