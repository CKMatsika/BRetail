<?php

namespace App\Models;

class FreightTelemetryLog extends TenantRecord
{
    protected $casts = [
        'latitude' => 'decimal:6',
        'longitude' => 'decimal:6',
        'speed_kmh' => 'decimal:2',
        'ignition_on' => 'boolean',
        'odometer_km' => 'decimal:2',
        'previous_fuel_litres' => 'decimal:2',
        'current_fuel_litres' => 'decimal:2',
        'fuel_delta_litres' => 'decimal:2',
        'expected_refill_litres' => 'decimal:2',
        'recorded_at' => 'datetime',
    ];
}
