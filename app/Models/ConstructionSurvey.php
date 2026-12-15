<?php

namespace App\Models;

class ConstructionSurvey extends TenantRecord
{
    protected $casts = ['survey_date' => 'date:Y-m-d'];
}
