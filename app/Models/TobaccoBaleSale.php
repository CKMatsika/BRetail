<?php

namespace App\Models;

class TobaccoBaleSale extends TenantRecord
{
    protected $casts = [
        'sale_date' => 'date:Y-m-d',
        'mass_kg' => 'decimal:2',
        'price_per_kg_usd' => 'decimal:4',
        'gross_proceeds_usd' => 'decimal:2',
        'timb_levy_usd' => 'decimal:2',
        'afforestation_levy_usd' => 'decimal:2',
        'trb_levy_usd' => 'decimal:2',
        'stop_order_recovery_usd' => 'decimal:2',
        'net_grower_payout_usd' => 'decimal:2',
        'rbz_usd_retention_percent' => 'decimal:2',
        'payout_usd_nostro' => 'decimal:2',
        'payout_zwg_equivalent_usd' => 'decimal:2',
    ];
}
