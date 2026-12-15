<?php

namespace App\Models;

class LegalCourtDate extends TenantRecord
{
    protected $casts = ['event_date' => 'date:Y-m-d'];
}
