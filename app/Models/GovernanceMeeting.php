<?php

namespace App\Models;

class GovernanceMeeting extends TenantRecord
{
    protected $casts = [
        'meeting_date' => 'date:Y-m-d',
        'quorum_met' => 'boolean',
        'resolutions' => 'array',
    ];
}
