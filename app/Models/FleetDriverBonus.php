<?php

namespace App\Models;

class FleetDriverBonus extends TenantRecord
{
    protected $casts = [
        'revenue_generated_usd' => 'decimal:2',
        'fuel_efficiency_l100km' => 'decimal:2',
        'performance_score' => 'decimal:1',
        'base_trip_bonus_usd' => 'decimal:2',
        'fuel_saving_bonus_usd' => 'decimal:2',
        'penalty_deduction_usd' => 'decimal:2',
        'net_bonus_usd' => 'decimal:2',
        'payroll_synced_at' => 'datetime',
    ];
}
