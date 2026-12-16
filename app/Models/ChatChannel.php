<?php

namespace App\Models;

class ChatChannel extends TenantRecord
{
    protected $casts = [
        'call_active' => 'boolean',
    ];

    public function participants()
    {
        return $this->hasMany(ChatParticipant::class, 'channel_id');
    }

    public function messages()
    {
        return $this->hasMany(ChatMessage::class, 'channel_id');
    }
}
