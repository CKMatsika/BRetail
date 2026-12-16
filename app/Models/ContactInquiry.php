<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactInquiry extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'recipients' => 'array',
        'emailed_at' => 'datetime',
    ];
}
