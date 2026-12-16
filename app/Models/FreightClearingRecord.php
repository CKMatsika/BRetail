<?php

namespace App\Models;

class FreightClearingRecord extends TenantRecord
{
    protected $casts = [
        'zimra_physical_inspection' => 'boolean',
        'zimra_condemned_detained' => 'boolean',
        'zimra_duty_usd' => 'decimal:2',
        'zimra_import_vat_usd' => 'decimal:2',
        'clearing_agency_fee_usd' => 'decimal:2',
        'border_arrival_date' => 'date:Y-m-d',
        'border_exit_date' => 'date:Y-m-d',
        'demurrage_rate_per_day_usd' => 'decimal:2',
        'total_demurrage_usd' => 'decimal:2',
    ];
}
