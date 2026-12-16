<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_channels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('channel_type', 24)->default('group'); // direct, group, trip_group, broadcast
            $t->string('name', 160);
            $t->unsignedBigInteger('load_id')->nullable(); // Optional link to FreightLoad for Trip Group Chats
            $t->string('conference_room_id', 80)->nullable(); // Unique encrypted Jitsi room slug
            $t->boolean('call_active')->default(false);
            $t->unsignedBigInteger('created_by_user_id')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'channel_type']);
        });

        Schema::create('chat_participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('channel_id');
            $t->string('participant_type', 24)->default('user'); // user (management/staff), transporter (driver/fleet)
            $t->unsignedBigInteger('participant_id');
            $t->string('display_name', 120);
            $t->string('role_label', 40)->default('Member'); // Manager, Driver, Dispatcher
            $t->timestamps();
            $t->unique(['channel_id', 'participant_type', 'participant_id'], 'chat_part_unique');
        });

        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('channel_id');
            $t->string('sender_type', 24)->default('user'); // user, transporter
            $t->unsignedBigInteger('sender_id');
            $t->string('sender_name', 120);
            $t->string('message_type', 24)->default('text'); // text, file, image, video, audio, location, call_broadcast
            $t->text('body')->nullable();
            $t->string('attachment_path', 255)->nullable();
            $t->string('attachment_name', 180)->nullable();
            $t->string('attachment_mime', 100)->nullable();
            $t->decimal('latitude', 10, 6)->nullable();
            $t->decimal('longitude', 10, 6)->nullable();
            $t->string('call_url', 255)->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'channel_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_participants');
        Schema::dropIfExists('chat_channels');
    }
};
