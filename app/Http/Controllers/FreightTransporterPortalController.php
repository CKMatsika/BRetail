<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FreightLoad;
use App\Models\FreightLoadBid;
use App\Models\FreightTransporter;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\Suite\LogisticsFuelService;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class FreightTransporterPortalController
{
    public function __construct(private readonly LogisticsFuelService $service) {}

    private function resolveCompany(string $slug): Company
    {
        $company = Company::withoutGlobalScopes()
            ->where('mfi_portal_slug', $slug)
            ->firstOrFail();

        $enabled = TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('key', 'logistics_freight')
            ->where('enabled', true)
            ->exists();

        abort_unless($enabled, 404, 'Transporter Load Exchange App is not enabled for this organisation.');

        app(TenantContext::class)->id = $company->tenant_id;

        return $company;
    }

    private function authenticateTransporter(Request $r, int $tenantId): FreightTransporter
    {
        $token = trim((string) ($r->header('X-Transporter-Token') ?: $r->query('token', '')));
        abort_if($token === '', 401, 'Please sign in with your Phone and PIN.');

        $t = FreightTransporter::where('tenant_id', $tenantId)
            ->where('portal_token', $token)
            ->first();
        abort_unless($t !== null, 401, 'Session expired. Please sign in again.');

        return $t;
    }

    public function show(string $slug)
    {
        $company = $this->resolveCompany($slug);

        return view('logistics.freight-app', [
            'company' => $company,
            'slug' => $slug,
        ]);
    }

    public function manifest(string $slug)
    {
        $company = $this->resolveCompany($slug);

        return response()->json([
            'name' => $company->name.' — Transporter Load Exchange',
            'short_name' => Str::limit($company->name, 14, '').' Loads',
            'start_url' => '/freight-app/'.$slug,
            'scope' => '/freight-app/'.$slug,
            'display' => 'standalone',
            'background_color' => '#0a2e25',
            'theme_color' => '#0d5c46',
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ])->header('Content-Type', 'application/manifest+json');
    }

    public function register(Request $r, string $slug)
    {
        $company = $this->resolveCompany($slug);
        $data = $r->validate([
            'company_name' => 'required|string|max:160',
            'contact_name' => 'required|string|max:120',
            'phone' => 'required|string|max:40',
            'pin' => 'required|string|min:4|max:6',
            'zimra_tin' => 'nullable|string|max:40',
            'git_policy_number' => 'nullable|string|max:80',
            'git_expiry_date' => 'nullable|date',
            'zera_hazmat_permit' => 'nullable|string|max:80',
            'fleet_types' => 'nullable|string|max:200',
            'truck_count' => 'nullable|integer|min:1',
        ]);

        $sysUser = User::where('tenant_id', $company->tenant_id)->where('active', true)->orderBy('id')->firstOrFail();
        $transporter = $this->service->saveTransporter($sysUser, [
            ...$data,
            'verification_status' => 'pending',
        ]);

        $token = Str::random(60);
        $transporter->update(['portal_token' => $token]);

        return response()->json([
            'token' => $token,
            'transporter' => $transporter->only('id', 'transporter_code', 'company_name', 'phone', 'verification_status'),
            'message' => "Registered as {$transporter->transporter_code}! Once verified by {$company->name}, you can bid & accept loads.",
        ], 201);
    }

    public function login(Request $r, string $slug)
    {
        $company = $this->resolveCompany($slug);
        $data = $r->validate([
            'phone' => 'required|string|max:40',
            'pin' => 'required|string|min:4|max:6',
        ]);

        $t = FreightTransporter::where('tenant_id', $company->tenant_id)
            ->where('phone', trim($data['phone']))
            ->first();

        if (! $t || ! $t->portal_pin_hash || ! Hash::check($data['pin'], $t->portal_pin_hash)) {
            return response()->json(['message' => 'Invalid phone or PIN.'], 422);
        }

        $token = Str::random(60);
        $t->update(['portal_token' => $token]);

        return response()->json([
            'token' => $token,
            'transporter' => $t->only('id', 'transporter_code', 'company_name', 'phone', 'verification_status'),
        ]);
    }

    public function board(Request $r, string $slug)
    {
        $company = $this->resolveCompany($slug);
        $t = $this->authenticateTransporter($r, $company->tenant_id);

        $openLoads = FreightLoad::where('tenant_id', $company->tenant_id)
            ->where('status', 'open_for_bids')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $myLoads = FreightLoad::where('tenant_id', $company->tenant_id)
            ->where('awarded_transporter_id', $t->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $myBids = FreightLoadBid::where('tenant_id', $company->tenant_id)
            ->where('transporter_id', $t->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'transporter' => $t->only('id', 'transporter_code', 'company_name', 'phone', 'verification_status', 'fleet_types'),
            'open_loads' => $openLoads,
            'my_loads' => $myLoads,
            'my_bids' => $myBids,
        ]);
    }

    public function bid(Request $r, string $slug)
    {
        $company = $this->resolveCompany($slug);
        $t = $this->authenticateTransporter($r, $company->tenant_id);

        $data = $r->validate([
            'load_id' => 'required|integer',
            'accept_target_rate' => 'nullable|boolean',
            'bid_amount_usd' => 'nullable|numeric|min:1',
            'truck_reg' => 'required|string|max:40',
            'driver_name' => 'required|string|max:120',
            'driver_phone' => 'nullable|string|max:40',
            'notes' => 'nullable|string|max:500',
        ]);

        $bid = $this->service->submitBid($company->tenant_id, $t, $data);

        return response()->json([
            'bid' => $bid,
            'message' => $bid->accepted_target_rate
                ? "Target rate (\${$bid->bid_amount_usd}) accepted! Waiting for dispatcher confirmation."
                : "Counter-offer bid of \${$bid->bid_amount_usd} submitted!",
        ], 201);
    }

    public function updateTrip(Request $r, string $slug, int $loadId)
    {
        $company = $this->resolveCompany($slug);
        $t = $this->authenticateTransporter($r, $company->tenant_id);

        $load = FreightLoad::where('tenant_id', $company->tenant_id)
            ->where('awarded_transporter_id', $t->id)
            ->findOrFail($loadId);

        $data = $r->validate([
            'status' => 'required|in:loading,in_transit,delivered',
            'loaded_quantity' => 'nullable|numeric|min:0',
            'delivered_quantity' => 'nullable|numeric|min:0',
            'pod_reference' => 'nullable|string|max:80',
        ]);

        $sysUser = User::where('tenant_id', $company->tenant_id)->where('active', true)->orderBy('id')->firstOrFail();
        $updated = $this->service->updateLoadFulfilment($sysUser, $load->id, $data);

        return response()->json([
            'load' => $updated,
            'message' => "Trip {$updated->load_number} updated to ".strtoupper(str_replace('_', ' ', $updated->status)).'.',
        ]);
    }

    public function telemetryWebhook(Request $r, string $slug)
    {
        $company = $this->resolveCompany($slug);
        $data = $r->validate([
            'load_id' => 'nullable|integer',
            'truck_reg' => 'required|string|max:40',
            'tracker_vendor' => 'nullable|string|max:40',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'speed_kmh' => 'nullable|numeric|min:0',
            'ignition_on' => 'nullable|boolean',
            'odometer_km' => 'nullable|numeric|min:0',
            'km_travelled' => 'nullable|numeric|min:0',
            'previous_fuel_litres' => 'required|numeric|min:0',
            'current_fuel_litres' => 'required|numeric|min:0',
            'expected_refill_litres' => 'nullable|numeric|min:0',
            'tank_cap_opened' => 'nullable|boolean',
        ]);

        $log = $this->service->ingestTelemetryPing($company->tenant_id, $data);

        return response()->json(['telemetry' => $log], 201);
    }

    public function chatData(Request $r, string $slug, \App\Services\Suite\TeamChatService $chat)
    {
        $company = $this->resolveCompany($slug);
        $driver = $this->authenticateTransporter($r, $company->tenant_id);

        return response()->json($chat->driverChannels($company->tenant_id, $driver, $r->integer('channel_id') ?: null));
    }

    public function chatStartDirect(Request $r, string $slug, \App\Services\Suite\TeamChatService $chat)
    {
        $company = $this->resolveCompany($slug);
        $driver = $this->authenticateTransporter($r, $company->tenant_id);
        $data = $r->validate([
            'peer_driver_id' => 'nullable|integer',
            'name' => 'nullable|string|max:160',
        ]);

        $ch = $chat->createChannel(
            $company->tenant_id,
            [
                'channel_type' => 'direct',
                'name' => $data['name'] ?? ($driver->contact_name.' — Direct Chat'),
                'driver_ids' => ! empty($data['peer_driver_id']) ? [(int) $data['peer_driver_id']] : [],
            ],
            'transporter',
            $driver->id,
            "{$driver->contact_name} ({$driver->company_name})"
        );

        return response()->json([
            'channel' => $ch,
            'chat' => $chat->driverChannels($company->tenant_id, $driver, $ch->id),
        ], 201);
    }

    public function chatSendMessage(Request $r, string $slug, int $channelId, \App\Services\Suite\TeamChatService $chat)
    {
        $company = $this->resolveCompany($slug);
        $driver = $this->authenticateTransporter($r, $company->tenant_id);
        $data = $r->validate([
            'message_type' => 'nullable|in:text,file,image,video,audio,location,call_broadcast',
            'body' => 'nullable|string|max:4000',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'attachment' => 'nullable|file|max:25600',
        ]);

        $msg = $chat->sendMessage(
            $company->tenant_id,
            $channelId,
            'transporter',
            $driver->id,
            "{$driver->contact_name} ({$driver->company_name})",
            $data,
            $r->file('attachment')
        );

        return response()->json([
            'message' => $msg,
            'chat' => $chat->driverChannels($company->tenant_id, $driver, $channelId),
        ], 201);
    }

    public function chatAttachment(Request $r, string $slug, int $messageId)
    {
        $company = $this->resolveCompany($slug);
        $this->authenticateTransporter($r, $company->tenant_id);
        $msg = \App\Models\ChatMessage::where('tenant_id', $company->tenant_id)->findOrFail($messageId);
        abort_unless($msg->attachment_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($msg->attachment_path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($msg->attachment_path, $msg->attachment_name);
    }
}
