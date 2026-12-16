<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Services\Suite\TeamChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TeamChatController
{
    public function __construct(private readonly TeamChatService $service) {}

    public function data(Request $r)
    {
        return response()->json($this->service->workspaceData($r->user(), $r->integer('channel_id') ?: null));
    }

    public function createChannel(Request $r)
    {
        $data = $r->validate([
            'channel_type' => 'required|in:direct,group,trip_group,broadcast',
            'name' => 'required|string|max:160',
            'load_id' => 'nullable|integer',
            'user_ids' => 'nullable|array',
            'driver_ids' => 'nullable|array',
        ]);

        $ch = $this->service->createChannel($r->user()->tenant_id, $data, 'user', $r->user()->id, $r->user()->name);

        return response()->json([
            'channel' => $ch,
            'workspace' => $this->service->workspaceData($r->user(), $ch->id),
        ], 201);
    }

    public function addParticipant(Request $r, int $channelId)
    {
        $data = $r->validate([
            'participant_type' => 'required|in:user,transporter',
            'participant_id' => 'required|integer',
        ]);

        $part = $this->service->addParticipant($r->user()->tenant_id, $channelId, $data['participant_type'], (int) $data['participant_id']);

        return response()->json([
            'participant' => $part,
            'workspace' => $this->service->workspaceData($r->user(), $channelId),
        ], 201);
    }

    public function sendMessage(Request $r, int $channelId)
    {
        $data = $r->validate([
            'message_type' => 'nullable|in:text,file,image,video,audio,location,call_broadcast',
            'body' => 'nullable|string|max:4000',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'attachment' => 'nullable|file|max:25600', // Up to 25MB (photos, docs, short video, audio notes)
        ]);

        $msg = $this->service->sendMessage(
            $r->user()->tenant_id,
            $channelId,
            'user',
            $r->user()->id,
            $r->user()->name,
            $data,
            $r->file('attachment')
        );

        return response()->json([
            'message' => $msg,
            'workspace' => $this->service->workspaceData($r->user(), $channelId),
        ], 201);
    }

    public function downloadAttachment(Request $r, int $messageId)
    {
        $msg = ChatMessage::where('tenant_id', $r->user()->tenant_id)->findOrFail($messageId);
        abort_unless($msg->attachment_path && Storage::disk('local')->exists($msg->attachment_path), 404);

        return Storage::disk('local')->response($msg->attachment_path, $msg->attachment_name);
    }
}
