<?php

namespace App\Models;

class ConstructionUnit extends TenantRecord
{
    protected $casts = ['dlp_ends_on' => 'date:Y-m-d'];
}
