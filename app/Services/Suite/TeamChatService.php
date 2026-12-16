<?php

namespace App\Services\Suite;

use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\FreightLoad;
use App\Models\FreightTransporter;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TeamChatService
{
    public function workspaceData(User $user, ?int $channelId = null): array
    {
        $tenantId = $user->tenant_id;

        $channels = ChatChannel::where('tenant_id', $tenantId)
            ->with('participants')
            ->orderByDesc('updated_at')
            ->get();

        $activeChannel = $channelId ? $channels->firstWhere('id', $channelId) : $channels->first();
        $messages = $activeChannel
            ? $this->formatMessages($activeChannel->messages()->orderBy('id')->limit(200)->get(), false)
            : [];

        $staff = User::where('tenant_id', $tenantId)->where('active', true)->get(['id', 'name', 'email']);
        $drivers = DB::getSchemaBuilder()->hasTable('freight_transporters')
            ? FreightTransporter::where('tenant_id', $tenantId)->orderBy('company_name')->get(['id', 'transporter_code', 'company_name', 'contact_name', 'phone', 'verification_status'])
            : collect();
        $loads = DB::getSchemaBuilder()->hasTable('freight_loads')
            ? FreightLoad::where('tenant_id', $tenantId)->orderByDesc('id')->limit(50)->get(['id', 'load_number', 'origin', 'destination', 'assigned_driver_name', 'awarded_transporter_id'])
            : collect();

        return [
            'channels' => $channels->map(fn (ChatChannel $c) => $this->formatChannel($c))->values(),
            'active_channel' => $activeChannel ? $this->formatChannel($activeChannel) : null,
            'messages' => $messages,
            'staff' => $staff,
            'drivers' => $drivers,
            'loads' => $loads,
        ];
    }

    public function driverChannels(int $tenantId, FreightTransporter $driver, ?int $channelId = null): array
    {
        $memberChannelIds = ChatParticipant::where('tenant_id', $tenantId)
            ->where('participant_type', 'transporter')
            ->where('participant_id', $driver->id)
            ->pluck('channel_id')
            ->all();

        $channels = ChatChannel::where('tenant_id', $tenantId)
            ->where(function ($q) use ($memberChannelIds) {
                $q->whereIn('id', $memberChannelIds)
                    ->orWhere('channel_type', 'broadcast');
            })
            ->with('participants')
            ->orderByDesc('updated_at')
            ->get();

        $active = $channelId ? $channels->firstWhere('id', $channelId) : $channels->first();
        $messages = $active
            ? $this->formatMessages($active->messages()->orderBy('id')->limit(150)->get(), true)
            : [];

        $peerDrivers = FreightTransporter::where('tenant_id', $tenantId)
            ->where('id', '!=', $driver->id)
            ->where('verification_status', 'verified')
            ->get(['id', 'transporter_code', 'company_name', 'contact_name', 'phone']);

        return [
            'channels' => $channels->map(fn (ChatChannel $c) => $this->formatChannel($c))->values(),
            'active_channel' => $active ? $this->formatChannel($active) : null,
            'messages' => $messages,
            'peer_drivers' => $peerDrivers,
        ];
    }

    public function createChannel(int $tenantId, array $data, string $creatorType, int $creatorId, string $creatorName): ChatChannel
    {
        return DB::transaction(function () use ($tenantId, $data, $creatorType, $creatorId, $creatorName) {
            $roomSlug = 'betterlinkone-'.$tenantId.'-'.strtolower(Str::random(10));
            $channel = ChatChannel::create([
                'tenant_id' => $tenantId,
                'channel_type' => $data['channel_type'] ?? 'group',
                'name' => $data['name'],
                'load_id' => ! empty($data['load_id']) ? (int) $data['load_id'] : null,
                'conference_room_id' => $roomSlug,
                'call_active' => false,
                'created_by_user_id' => $creatorType === 'user' ? $creatorId : null,
            ]);

            // Add creator as participant
            ChatParticipant::firstOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'channel_id' => $channel->id,
                    'participant_type' => $creatorType,
                    'participant_id' => $creatorId,
                ],
                [
                    'display_name' => $creatorName,
                    'role_label' => $creatorType === 'user' ? 'Manager' : 'Driver',
                ]
            );

            // Add selected staff users
            foreach ((array) ($data['user_ids'] ?? []) as $uid) {
                $u = User::where('tenant_id', $tenantId)->find((int) $uid);
                if ($u) {
                    $this->addParticipant($tenantId, $channel->id, 'user', $u->id);
                }
            }

            // Add selected drivers/transporters
            foreach ((array) ($data['driver_ids'] ?? []) as $did) {
                $this->addParticipant($tenantId, $channel->id, 'transporter', (int) $did);
            }

            // If trip group linked to a load, auto-add its awarded transporter
            if ($channel->load_id && DB::getSchemaBuilder()->hasTable('freight_loads')) {
                $load = FreightLoad::where('tenant_id', $tenantId)->find($channel->load_id);
                if ($load && $load->awarded_transporter_id) {
                    $this->addParticipant($tenantId, $channel->id, 'transporter', (int) $load->awarded_transporter_id);
                }
            }

            return $channel->fresh('participants');
        });
    }

    public function addParticipant(int $tenantId, int $channelId, string $type, int $participantId): ChatParticipant
    {
        $channel = ChatChannel::where('tenant_id', $tenantId)->findOrFail($channelId);
        $name = 'Member #'.$participantId;
        $role = 'Member';

        if ($type === 'user') {
            $u = User::where('tenant_id', $tenantId)->findOrFail($participantId);
            $name = $u->name;
            $role = 'Management / Staff';
        } else {
            $d = FreightTransporter::where('tenant_id', $tenantId)->findOrFail($participantId);
            $name = "{$d->contact_name} ({$d->company_name})";
            $role = 'Driver / Fleet';
        }

        return ChatParticipant::firstOrCreate(
            [
                'tenant_id' => $tenantId,
                'channel_id' => $channel->id,
                'participant_type' => $type,
                'participant_id' => $participantId,
            ],
            [
                'display_name' => $name,
                'role_label' => $role,
            ]
        );
    }

    public function sendMessage(
        int $tenantId,
        int $channelId,
        string $senderType,
        int $senderId,
        string $senderName,
        array $data,
        ?UploadedFile $file = null
    ): ChatMessage {
        $channel = ChatChannel::where('tenant_id', $tenantId)->findOrFail($channelId);
        $msgType = $data['message_type'] ?? 'text';
        $attachPath = null;
        $attachName = null;
        $attachMime = null;
        $callUrl = null;

        if ($file) {
            $attachPath = $file->store("tenants/{$tenantId}/chat/{$channel->id}", 'local');
            $attachName = $file->getClientOriginalName();
            $attachMime = (string) $file->getMimeType();
            if (str_starts_with($attachMime, 'image/')) {
                $msgType = 'image';
            } elseif (str_starts_with($attachMime, 'video/')) {
                $msgType = 'video';
            } elseif (str_starts_with($attachMime, 'audio/')) {
                $msgType = 'audio';
            } else {
                $msgType = 'file';
            }
        }

        if ($msgType === 'call_broadcast') {
            $room = $channel->conference_room_id ?: ('betterlinkone-'.$tenantId.'-'.strtolower(Str::random(10)));
            $channel->update(['conference_room_id' => $room, 'call_active' => true]);
            $callUrl = 'https://meet.jit.si/'.$room;
        }

        $msg = ChatMessage::create([
            'tenant_id' => $tenantId,
            'channel_id' => $channel->id,
            'sender_type' => $senderType,
            'sender_id' => $senderId,
            'sender_name' => $senderName,
            'message_type' => $msgType,
            'body' => $data['body'] ?? ($msgType === 'call_broadcast' ? 'Started a live Video / Conference Broadcast Call. Tap below to join!' : null),
            'attachment_path' => $attachPath,
            'attachment_name' => $attachName,
            'attachment_mime' => $attachMime,
            'latitude' => isset($data['latitude']) ? (float) $data['latitude'] : null,
            'longitude' => isset($data['longitude']) ? (float) $data['longitude'] : null,
            'call_url' => $callUrl,
        ]);

        $channel->touch();

        return $msg;
    }

    private function formatChannel(ChatChannel $c): array
    {
        return [
            'id' => $c->id,
            'channel_type' => $c->channel_type,
            'name' => $c->name,
            'load_id' => $c->load_id,
            'conference_room_id' => $c->conference_room_id,
            'conference_url' => $c->conference_room_id ? 'https://meet.jit.si/'.$c->conference_room_id : null,
            'call_active' => (bool) $c->call_active,
            'participants' => $c->participants->map(fn (ChatParticipant $p) => [
                'id' => $p->id,
                'participant_type' => $p->participant_type,
                'participant_id' => $p->participant_id,
                'display_name' => $p->display_name,
                'role_label' => $p->role_label,
            ])->values(),
        ];
    }

    private function formatMessages($messages, bool $forDriverApp): array
    {
        return $messages->map(fn (ChatMessage $m) => [
            'id' => $m->id,
            'channel_id' => $m->channel_id,
            'sender_type' => $m->sender_type,
            'sender_id' => $m->sender_id,
            'sender_name' => $m->sender_name,
            'message_type' => $m->message_type,
            'body' => $m->body,
            'attachment_name' => $m->attachment_name,
            'attachment_mime' => $m->attachment_mime,
            'attachment_url' => $m->attachment_path
                ? ($forDriverApp ? null : "/chat/messages/{$m->id}/attachment")
                : null,
            'has_attachment' => (bool) $m->attachment_path,
            'latitude' => $m->latitude ? (float) $m->latitude : null,
            'longitude' => $m->longitude ? (float) $m->longitude : null,
            'maps_url' => ($m->latitude && $m->longitude) ? "https://maps.google.com/?q={$m->latitude},{$m->longitude}" : null,
            'call_url' => $m->call_url,
            'created_at' => $m->created_at?->format('Y-m-d H:i'),
        ])->values()->all();
    }
}
