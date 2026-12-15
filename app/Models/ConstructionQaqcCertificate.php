<?php

namespace App\Models;

class ConstructionQaqcCertificate extends TenantRecord
{
    protected $casts = [
        'inspection_date' => 'date:Y-m-d',
        'checklist_results' => 'array',
    ];
}
