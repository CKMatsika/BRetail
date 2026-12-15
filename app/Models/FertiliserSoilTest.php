<?php

namespace App\Models;

class FertiliserSoilTest extends TenantRecord
{
    protected $casts = [
        'hectares' => 'decimal:2',
        'soil_ph' => 'decimal:2',
        'basal_kg_per_ha' => 'decimal:2',
        'top_dressing_kg_per_ha' => 'decimal:2',
        'lime_kg_per_ha' => 'decimal:2',
    ];
}
