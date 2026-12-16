<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\FreightLoad;
use App\Models\FreightTransporter;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\Onboarding;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeamChatTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): User
    {
        $owner = app(Onboarding::class)->register([
            'name' => 'Dispatch Manager',
            'email' => 'dispatch@zimfreight.co.zw',
            'password' => 'Password123!',
            'company_name' => 'Betterlink Haulage Pvt Ltd',
            'industry' => 'transport_logistics',
            'base_currency' => 'USD',
            'branch_name' => 'Harare HQ',
            'branch_code' => 'HRE',
            'warehouse_name' => 'Harare Yard',
        ]);

        DB::table('tenant_subscriptions')
            ->where('tenant_id', $owner->tenant_id)
            ->update(['status' => 'active']);

        app(TenantContext::class)->id = $owner->tenant_id;

        TenantModule::updateOrCreate(
            ['tenant_id' => $owner->tenant_id, 'key' => 'logistics_freight'],
            ['enabled' => true, 'settings' => ['preferred' => true]]
        );

        return $owner;
    }

    public function test_management_and_driver_trip_group_media_gps_conference_and_driver_to_driver_chat(): void
    {
        Storage::fake('local');
        $owner = $this->createOwner();
        $company = Company::where('tenant_id', $owner->tenant_id)->firstOrFail();
        $company->update(['mfi_portal_slug' => 'betterlink-haulage']);
        $slug = 'betterlink-haulage';

        // Register two verified drivers/transporters
        $driver1 = FreightTransporter::create([
            'tenant_id' => $owner->tenant_id,
            'transporter_code' => 'TRN-101',
            'company_name' => 'Zambezi Haulage',
            'contact_name' => 'Tawanda Moyo',
            'phone' => '+263771111111',
            'pin_hash' => Hash::make('1234'),
            'portal_token' => 'drv-token-1',
            'verification_status' => 'verified',
        ]);

        $driver2 = FreightTransporter::create([
            'tenant_id' => $owner->tenant_id,
            'transporter_code' => 'TRN-102',
            'company_name' => 'Limpopo Carriers',
            'contact_name' => 'Farai Ncube',
            'phone' => '+263772222222',
            'pin_hash' => Hash::make('5678'),
            'portal_token' => 'drv-token-2',
            'verification_status' => 'verified',
        ]);

        // Create an awarded load for Driver 1
        $load = FreightLoad::create([
            'tenant_id' => $owner->tenant_id,
            'load_number' => 'LD-2026-88',
            'client_name' => 'Delta Beverages',
            'cargo_category' => 'general_freight',
            'cargo_description' => '30MT Beverages',
            'origin' => 'Harare',
            'destination' => 'Bulawayo',
            'required_truck_type' => '30MT Flatbed',
            'quantity' => 30,
            'unit' => 'MT',
            'target_rate_usd' => 1100,
            'agreed_rate_usd' => 1100,
            'loading_date' => '2026-12-16',
            'awarded_transporter_id' => $driver1->id,
            'assigned_driver_name' => 'Tawanda Moyo',
            'status' => 'in_transit',
        ]);

        // 1. Management creates a Trip Group Chat linked to the load (auto-adds Driver 1)
        $createRes = $this->actingAs($owner)->postJson('/chat/channels', [
            'channel_type' => 'trip_group',
            'name' => 'Trip LD-2026-88: Harare -> Bulawayo',
            'load_id' => $load->id,
        ]);
        $createRes->assertStatus(201);
        $channelId = $createRes->json('channel.id');

        // 2. Management adds Driver 2 to the existing Trip Group
        $this->actingAs($owner)->postJson("/chat/channels/{$channelId}/participants", [
            'participant_type' => 'transporter',
            'participant_id' => $driver2->id,
        ])->assertStatus(201);

        // 3. Management sends a file attachment (PDF / Voice / Video supported) and downloads it
        $doc = UploadedFile::fake()->create('border-manifest.pdf', 120, 'application/pdf');
        $uploadRes = $this->actingAs($owner)->post("/chat/channels/{$channelId}/messages", [
            'body' => 'Attached manifest for Gweru weighbridge.',
            'attachment' => $doc,
        ], ['Accept' => 'application/json']);
        $uploadRes->assertStatus(201)
            ->assertJsonPath('message.message_type', 'file');
        $msgId = $uploadRes->json('message.id');

        $this->actingAs($owner)->get("/chat/messages/{$msgId}/attachment")->assertOk();

        // 4. Management starts a Video / Conference Broadcast Call
        $callRes = $this->actingAs($owner)->postJson("/chat/channels/{$channelId}/messages", [
            'message_type' => 'call_broadcast',
            'body' => 'Join route briefing call now.',
        ]);
        $callRes->assertStatus(201);
        $this->assertStringStartsWith('https://meet.jit.si/betterlinkone-', $callRes->json('message.call_url'));

        // 5. Driver 1 fetches chat in Driver Mobile App, sees the Trip Group, and pins GPS location
        $drvChat = $this->getJson("/freight-app/{$slug}/chat?channel_id={$channelId}", [
            'X-Transporter-Token' => 'drv-token-1',
        ]);
        $drvChat->assertOk()
            ->assertJsonPath('active_channel.id', $channelId)
            ->assertJsonPath('active_channel.call_active', true);

        // Driver 1 downloads the manifest attachment via mobile token
        $this->get("/freight-app/{$slug}/chat/messages/{$msgId}/attachment?token=drv-token-1")->assertOk();

        // Driver 1 sends a pinpoint GPS location
        $locRes = $this->postJson("/freight-app/{$slug}/chat/{$channelId}/messages", [
            'message_type' => 'location',
            'latitude' => -19.4500,
            'longitude' => 29.8167,
            'body' => 'Arrived at Gweru checkpoint',
        ], ['X-Transporter-Token' => 'drv-token-1']);
        $locRes->assertStatus(201)
            ->assertJsonPath('message.message_type', 'location');

        // 6. Driver 1 initiates a Driver-to-Driver Direct Chat with Driver 2
        $d2dRes = $this->postJson("/freight-app/{$slug}/chat/direct", [
            'peer_transporter_id' => $driver2->id,
        ], ['X-Transporter-Token' => 'drv-token-1']);
        $d2dRes->assertStatus(201)
            ->assertJsonPath('channel.channel_type', 'direct');
    }
}
