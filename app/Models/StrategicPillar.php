<?php

namespace App\Models;

class StrategicPillar extends TenantRecord
{
    protected $casts = ['weight_percent' => 'decimal:2'];
}
