<?php

namespace App\Models;

class ConstructionSheqRecord extends TenantRecord
{
    protected $casts = [
        'record_date' => 'date:Y-m-d',
        'attendees_count' => 'integer',
        'nssa_reportable' => 'boolean',
    ];
}
