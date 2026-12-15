<?php

namespace App\Models;

class LegalTrustReconciliation extends TenantRecord
{
    protected $casts = [
        'statement_date' => 'date:Y-m-d',
        'bank_statement_balance' => 'decimal:2',
        'deposits_in_transit' => 'decimal:2',
        'unpresented_payments' => 'decimal:2',
        'adjusted_bank_balance' => 'decimal:2',
        'trust_cashbook_balance' => 'decimal:2',
        'client_subledger_total' => 'decimal:2',
        'variance_bank_vs_cashbook' => 'decimal:2',
        'variance_cashbook_vs_clients' => 'decimal:2',
        'is_balanced' => 'boolean',
        'zero_negative_ledgers' => 'boolean',
        'certified_at' => 'datetime',
    ];
}
