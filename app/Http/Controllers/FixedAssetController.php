<?php

namespace App\Http\Controllers;

use App\Models\FixedAsset;
use App\Services\Suite\FixedAssetService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class FixedAssetController
{
    public function data(Request $request, FixedAssetService $service)
    {
        return response()->json(['data' => $service->list($request->user())]);
    }

    public function store(Request $request, FixedAssetService $service)
    {
        $asset = $service->store($request->user(), $request->all());

        return response()->json([
            'message' => "Asset {$asset->asset_tag} registered.",
            'asset' => $asset,
            'data' => $service->list($request->user()),
        ]);
    }

    public function update(Request $request, string $id, FixedAssetService $service)
    {
        $asset = $service->updateAsset($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => "Asset {$asset->asset_tag} updated.",
            'asset' => $asset,
            'data' => $service->list($request->user()),
        ]);
    }

    public function addMaintenance(Request $request, string $id, FixedAssetService $service)
    {
        $log = $service->addMaintenance($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => 'Service / maintenance log recorded.',
            'log' => $log,
            'data' => $service->list($request->user()),
        ]);
    }

    public function addFuel(Request $request, string $id, FixedAssetService $service)
    {
        $fuel = $service->addFuel($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => 'Fuel log recorded.',
            'fuel' => $fuel,
            'data' => $service->list($request->user()),
        ]);
    }

    public function addTyre(Request $request, string $id, FixedAssetService $service)
    {
        $tyre = $service->addTyre($request->user(), (int) $id, $request->all());

        return response()->json([
            'message' => "Tyre {$tyre->tyre_number} fitted on {$tyre->position}.",
            'tyre' => $tyre,
            'data' => $service->list($request->user()),
        ]);
    }

    public function updateTyre(Request $request, string $tyreId, FixedAssetService $service)
    {
        $tyre = $service->updateTyre($request->user(), (int) $tyreId, $request->all());

        return response()->json([
            'message' => 'Tyre record updated.',
            'tyre' => $tyre,
            'data' => $service->list($request->user()),
        ]);
    }

    public function maintenanceReportPdf(Request $request, string $id, FixedAssetService $service)
    {
        $report = $service->buildMaintenanceReport(
            $request->user(),
            (int) $id,
            $request->query('from'),
            $request->query('to')
        );
        $pdf = Pdf::loadView('assets.maintenance-report', $report)->setPaper('a4', 'portrait');
        $filename = 'Asset-Report-'.$report['asset']->asset_tag.'.pdf';

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    public function depreciate(Request $request, string $id, FixedAssetService $service)
    {
        $result = $service->postMonthlyDepreciation($request->user(), (int) $id);

        return response()->json([
            ...$result,
            'data' => $service->list($request->user()),
        ]);
    }

    /**
     * Public mobile web page for drivers to share live GPS location via smartphone browser.
     */
    public function publicTrackerPage(string $token)
    {
        $asset = FixedAsset::withoutGlobalScopes()->where('tracking_token', $token)->firstOrFail();

        return view('assets.driver-tracker', ['asset' => $asset, 'token' => $token]);
    }

    /**
     * Public endpoint receiving GPS pings from the driver's smartphone browser.
     */
    public function publicTrackerPing(Request $request, string $token, FixedAssetService $service)
    {
        $asset = FixedAsset::withoutGlobalScopes()->where('tracking_token', $token)->firstOrFail();
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'speed_kmh' => ['nullable', 'numeric', 'min:0'],
            'heading' => ['nullable', 'integer', 'between:0,360'],
            'odometer' => ['nullable', 'integer', 'min:0'],
            'driver_phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $ping = $service->recordTrackingPing($asset, $data, 'driver_phone');

        return response()->json(['status' => 'ok', 'recorded_at' => $ping->recorded_at->toIso8601String()]);
    }

    /**
     * Public Telematics Webhook (Traccar / Teltonika / Concox / Hardware GPS trackers).
     * Accepts either { imei, lat, lon, speed, odometer, ignition } or { tracking_token, latitude, longitude }.
     */
    public function telemetryWebhook(Request $request, FixedAssetService $service)
    {
        $imei = $request->input('imei', $request->input('deviceId', $request->input('id')));
        $token = $request->input('tracking_token', $request->header('X-Fleet-Token'));

        $asset = null;
        if ($token) {
            $asset = FixedAsset::withoutGlobalScopes()->where('tracking_token', $token)->first();
        }
        if (! $asset && $imei) {
            $asset = FixedAsset::withoutGlobalScopes()->where('tracker_imei', (string) $imei)->first();
        }
        if (! $asset) {
            return response()->json(['error' => 'Unknown vehicle tracker IMEI or token.'], 404);
        }

        $lat = $request->input('latitude', $request->input('lat'));
        $lng = $request->input('longitude', $request->input('lon', $request->input('lng')));
        if ($lat === null || $lng === null) {
            return response()->json(['error' => 'latitude and longitude are required.'], 422);
        }

        $ping = $service->recordTrackingPing($asset, [
            'latitude' => (float) $lat,
            'longitude' => (float) $lng,
            'speed_kmh' => $request->input('speed_kmh', $request->input('speed')),
            'heading' => $request->input('heading', $request->input('bearing')),
            'odometer' => $request->input('odometer'),
            'ignition' => $request->has('ignition') ? (bool) $request->input('ignition') : null,
            'notes' => $request->input('notes', 'Telematics ping'),
        ], 'telematics');

        return response()->json([
            'status' => 'ok',
            'asset_tag' => $asset->asset_tag,
            'recorded_at' => $ping->recorded_at->toIso8601String(),
        ]);
    }

    public function intelligence(Request $r, \App\Services\Suite\FleetIntelligenceService $intel)
    {
        abort_unless($r->user()->canDo('assets.view'), 403);

        return response()->json($intel->analytics($r->user(), $r->query('from'), $r->query('to')));
    }

    public function aiAdvisory(Request $r, \App\Services\Suite\FleetIntelligenceService $intel)
    {
        abort_unless($r->user()->canDo('assets.view'), 403);

        return response()->json($intel->generateAiAdvisory($r->user(), $r->input('from'), $r->input('to')));
    }

    public function calculateBonuses(Request $r, \App\Services\Suite\FleetIntelligenceService $intel)
    {
        abort_unless($r->user()->canDo('assets.manage'), 403);
        $data = $r->validate([
            'period_label' => 'required|string|max:20',
            'bonus_per_trip_usd' => 'nullable|numeric|min:0',
            'fuel_saving_bonus_usd' => 'nullable|numeric|min:0',
            'target_l100km' => 'nullable|numeric|min:5|max:100',
            'theft_penalty_usd' => 'nullable|numeric|min:0',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $bonuses = $intel->calculateBonuses($r->user(), $data);

        return response()->json([
            'bonuses' => $bonuses,
            'analytics' => $intel->analytics($r->user(), $data['from'] ?? null, $data['to'] ?? null),
        ], 201);
    }

    public function syncBonusToPayroll(Request $r, int $bonusId, \App\Services\Suite\FleetIntelligenceService $intel)
    {
        abort_unless($r->user()->canDo('assets.manage'), 403);
        $bonus = $intel->syncBonusToPayroll($r->user(), $bonusId);

        return response()->json([
            'bonus' => $bonus,
            'analytics' => $intel->analytics($r->user()),
        ]);
    }
}
