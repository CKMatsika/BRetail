<?php

namespace App\Models;

class FreightTripExpense extends TenantRecord
{
    protected $casts = [
        'expense_date' => 'date:Y-m-d',
        'amount_usd' => 'decimal:2',
    ];
}
