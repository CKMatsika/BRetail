<?php

namespace App\Services\Suite;

use App\Models\AccountMapping;
use App\Models\AssetFuelLog;
use App\Models\AssetMaintenanceLog;
use App\Models\AssetTrackingPing;
use App\Models\AssetTyre;
use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\FixedAsset;
use App\Models\TradeDocument;
use App\Models\User;
use App\Services\AccountingAccess;
use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\PosMath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FixedAssetService
{
    public function list(User $user): array
    {
        abort_unless($user->canDo('assets.view'), 403);

        $today = now()->toDateString();
        $soon = now()->addDays(30)->toDateString();

        $assets = FixedAsset::with([
            'branch:id,name',
            'maintenanceLogs',
            'fuelLogs',
            'tyres',
            'trackingPings' => fn ($q) => $q->limit(20),
        ])
            ->latest('id')
            ->get()
            ->map(function (FixedAsset $a) use ($today, $soon) {
                if (! $a->tracking_token) {
                    $a->forceFill(['tracking_token' => Str::random(32)])->save();
                }

                $cost = (float) $a->purchase_cost;
                $salvage = (float) $a->salvage_value;
                $accum = (float) $a->accumulated_depreciation;
                $nbv = max($salvage, $cost - $accum);
                $monthlyDep = $a->useful_life_months > 0 ? round(max(0, $cost - $salvage) / $a->useful_life_months, 2) : 0;
                $currentOdo = (int) $a->current_odometer;

                $alerts = [];
                if ($a->insurance_expiry) {
                    $exp = $a->insurance_expiry->toDateString();
                    if ($exp < $today) {
                        $alerts[] = 'Insurance expired';
                    } elseif ($exp <= $soon) {
                        $alerts[] = 'Insurance expiring soon';
                    }
                }
                if ($a->license_expiry) {
                    $exp = $a->license_expiry->toDateString();
                    if ($exp < $today) {
                        $alerts[] = 'License expired';
                    } elseif ($exp <= $soon) {
                        $alerts[] = 'License expiring soon';
                    }
                }

                // Last service & next service alerts
                $lastService = $a->maintenanceLogs->firstWhere('service_type', 'service')
                    ?? $a->maintenanceLogs->first();
                if ($lastService?->next_service_date) {
                    $nsd = $lastService->next_service_date->toDateString();
                    if ($nsd < $today) {
                        $alerts[] = 'Service overdue';
                    } elseif ($nsd <= $soon) {
                        $alerts[] = 'Service due soon';
                    }
                }
                if ($lastService?->next_service_odometer && $currentOdo > 0) {
                    $remainingKm = $lastService->next_service_odometer - $currentOdo;
                    if ($remainingKm <= 0) {
                        $alerts[] = 'Service overdue (km)';
                    } elseif ($remainingKm <= 500) {
                        $alerts[] = "Service due in {$remainingKm} km";
                    }
                }

                // Compute tyre mileage done since fitting
                $tyres = $a->tyres->map(function (AssetTyre $t) use ($currentOdo) {
                    $endOdo = $t->status === 'fitted'
                        ? max($currentOdo, (int) $t->fitted_odometer)
                        : (int) ($t->removed_odometer ?? max($currentOdo, (int) $t->fitted_odometer));
                    $kmDone = max(0, $endOdo - (int) $t->fitted_odometer);

                    return [
                        ...$t->toArray(),
                        'km_done' => $kmDone,
                    ];
                })->values();

                $fuelTotal = round((float) $a->fuelLogs->sum('total_cost'), 2);
                $fuelLitres = round((float) $a->fuelLogs->sum('litres'), 2);
                $tyresTotal = round((float) $a->tyres->sum('cost'), 2);
                $serviceTotal = round((float) $a->maintenanceLogs->sum('cost'), 2);

                return [
                    ...$a->toArray(),
                    'tyres' => $tyres,
                    'net_book_value' => round($nbv, 2),
                    'monthly_depreciation' => $monthlyDep,
                    'alerts' => $alerts,
                    'tracking_url' => url("/portal/fleet/track/{$a->tracking_token}"),
                    'fleet_totals' => [
                        'fuel_cost' => $fuelTotal,
                        'fuel_litres' => $fuelLitres,
                        'tyres_cost' => $tyresTotal,
                        'service_cost' => $serviceTotal,
                        'total_running_cost' => round($fuelTotal + $tyresTotal + $serviceTotal, 2),
                    ],
                    'service_summary' => $lastService ? [
                        'last_service_date' => $lastService->service_date?->toDateString(),
                        'last_service_cost' => (float) $lastService->cost,
                        'last_service_vendor' => $lastService->vendor,
                        'next_service_date' => $lastService->next_service_date?->toDateString(),
                        'next_service_odometer' => $lastService->next_service_odometer,
                        'km_to_next_service' => ($lastService->next_service_odometer && $currentOdo > 0)
                            ? ($lastService->next_service_odometer - $currentOdo)
                            : null,
                    ] : null,
                ];
            });

        $expenseAccounts = ChartAccount::where('active', true)
            ->whereIn('type', ['expense', 'cost_of_sales'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type']);

        $paymentAccounts = ChartAccount::where('active', true)
            ->where(function ($q) {
                $q->where('is_cash', true)->orWhere('type', 'asset')->orWhere('type', 'liability');
            })
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_cash', 'type']);

        $supplierBills = TradeDocument::current()
            ->whereIn('kind', ['bill', 'purchase_invoice'])
            ->latest('id')
            ->limit(60)
            ->get(['id', 'number', 'party_name', 'date', 'total', 'currency']);

        return [
            'assets' => $assets,
            'stats' => [
                'active_count' => $assets->where('status', 'active')->count(),
                'total_cost' => round((float) $assets->sum('purchase_cost'), 2),
                'total_nbv' => round((float) $assets->sum('net_book_value'), 2),
                'expiring_alerts' => $assets->filter(fn ($a) => count($a['alerts']) > 0)->count(),
                'total_running_cost' => round((float) $assets->sum(fn ($a) => $a['fleet_totals']['total_running_cost']), 2),
            ],
            'currency' => Company::first()?->base_currency ?? 'USD',
            'lookups' => [
                'branches' => Branch::orderBy('name')->get(['id', 'name']),
                'today' => AccountingLedger::today(),
                'expense_accounts' => $expenseAccounts,
                'payment_accounts' => $paymentAccounts,
                'supplier_bills' => $supplierBills,
                'telemetry_webhook_url' => url('/api/v1/fleet/telemetry'),
            ],
        ];
    }

    public function store(User $user, array $input): FixedAsset
    {
        abort_unless($user->canDo('assets.manage'), 403);

        $d = Validator::make($input, [
            'asset_tag' => 'nullable|string|max:40',
            'name' => 'required|string|max:180',
            'category' => 'required|in:vehicle,machinery,equipment,it_hardware,furniture,building',
            'registration_number' => 'nullable|string|max:80',
            'serial_number' => 'nullable|string|max:120',
            'branch_id' => 'required|integer',
            'purchase_date' => 'required|date_format:Y-m-d',
            'purchase_cost' => 'required|numeric|gt:0',
            'salvage_value' => 'nullable|numeric|min:0',
            'useful_life_months' => 'required|integer|min:1|max:600',
            'insurance_expiry' => 'nullable|date_format:Y-m-d',
            'license_expiry' => 'nullable|date_format:Y-m-d',
            'assigned_to' => 'nullable|string|max:120',
            'current_odometer' => 'nullable|integer|min:0',
            'driver_name' => 'nullable|string|max:120',
            'driver_phone' => 'nullable|string|max:40',
            'tracker_imei' => 'nullable|string|max:60',
            'default_expense_account_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:2000',
        ])->validate();

        Branch::findOrFail((int) $d['branch_id']);
        $tag = trim((string) ($d['asset_tag'] ?? ''));
        if ($tag === '') {
            $next = (int) FixedAsset::max('id') + 1;
            $tag = 'AST-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        }

        $asset = FixedAsset::create([
            'asset_tag' => strtoupper($tag),
            'name' => trim($d['name']),
            'category' => $d['category'],
            'registration_number' => $d['registration_number'] ?? null,
            'serial_number' => $d['serial_number'] ?? null,
            'branch_id' => (int) $d['branch_id'],
            'purchase_date' => $d['purchase_date'],
            'purchase_cost' => $d['purchase_cost'],
            'salvage_value' => $d['salvage_value'] ?? 0,
            'useful_life_months' => (int) $d['useful_life_months'],
            'accumulated_depreciation' => 0,
            'currency' => Company::first()?->base_currency ?? 'USD',
            'status' => 'active',
            'insurance_expiry' => $d['insurance_expiry'] ?? null,
            'license_expiry' => $d['license_expiry'] ?? null,
            'assigned_to' => $d['assigned_to'] ?? ($d['driver_name'] ?? null),
            'current_odometer' => (int) ($d['current_odometer'] ?? 0),
            'driver_name' => $d['driver_name'] ?? null,
            'driver_phone' => $d['driver_phone'] ?? null,
            'tracker_imei' => $d['tracker_imei'] ?? null,
            'tracking_token' => Str::random(32),
            'default_expense_account_id' => $d['default_expense_account_id'] ?? null,
            'notes' => $d['notes'] ?? null,
        ]);

        Audit::record('assets.created', (string) $asset->id, ['tag' => $asset->asset_tag]);

        return $asset;
    }

    public function updateAsset(User $user, int $assetId, array $input): FixedAsset
    {
        abort_unless($user->canDo('assets.manage'), 403);
        $asset = FixedAsset::findOrFail($assetId);

        $d = Validator::make($input, [
            'current_odometer' => 'nullable|integer|min:0',
            'driver_name' => 'nullable|string|max:120',
            'driver_phone' => 'nullable|string|max:40',
            'tracker_imei' => 'nullable|string|max:60',
            'default_expense_account_id' => 'nullable|integer',
            'insurance_expiry' => 'nullable|date_format:Y-m-d',
            'license_expiry' => 'nullable|date_format:Y-m-d',
            'status' => 'nullable|in:active,in_repair,disposed',
        ])->validate();

        $asset->fill($d)->save();

        return $asset->fresh();
    }

    public function addMaintenance(User $user, int $assetId, array $input): AssetMaintenanceLog
    {
        abort_unless($user->canDo('assets.manage'), 403);
        $asset = FixedAsset::findOrFail($assetId);

        $d = Validator::make($input, [
            'service_date' => 'required|date_format:Y-m-d',
            'service_type' => 'required|in:service,repair,inspection,insurance_renewal,license_renewal',
            'vendor' => 'nullable|string|max:160',
            'odometer_reading' => 'nullable|string|max:60',
            'cost' => 'nullable|numeric|min:0',
            'next_service_date' => 'nullable|date_format:Y-m-d',
            'next_service_odometer' => 'nullable|integer|min:0',
            'parts_used' => 'nullable|array',
            'parts_used.*.part_name' => 'required_with:parts_used|string|max:120',
            'parts_used.*.brand' => 'nullable|string|max:100',
            'parts_used.*.part_number' => 'nullable|string|max:80',
            'parts_used.*.quantity' => 'nullable|numeric|gt:0',
            'parts_used.*.unit_cost' => 'nullable|numeric|min:0',
            'post_to_accounting' => 'nullable|boolean',
            'expense_account_id' => 'nullable|integer',
            'payment_account_id' => 'nullable|integer',
            'trade_document_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:1500',
        ])->validate();

        return DB::transaction(function () use ($user, $asset, $d) {
            $cost = (float) ($d['cost'] ?? 0);
            $journalId = null;

            // Single-entry: only post to GL if NOT already captured via a linked supplier bill
            if (empty($d['trade_document_id']) && ! empty($d['post_to_accounting']) && $cost > 0) {
                $journalId = $this->postAssetExpenseJournal(
                    $user,
                    $asset,
                    $d['service_date'],
                    $cost,
                    $d['expense_account_id'] ?? $asset->default_expense_account_id,
                    $d['payment_account_id'] ?? null,
                    'MNT-'.$asset->asset_tag,
                    "Asset {$asset->asset_tag} ({$asset->name}) — {$d['service_type']}".(! empty($d['vendor']) ? " ({$d['vendor']})" : ''),
                    'repairs_maintenance',
                    '6410',
                    'Repairs & maintenance'
                );
            }

            $log = AssetMaintenanceLog::create([
                'asset_id' => $asset->id,
                'service_date' => $d['service_date'],
                'service_type' => $d['service_type'],
                'vendor' => $d['vendor'] ?? null,
                'odometer_reading' => $d['odometer_reading'] ?? null,
                'cost' => $cost,
                'next_service_date' => $d['next_service_date'] ?? null,
                'next_service_odometer' => $d['next_service_odometer'] ?? null,
                'parts_used' => $d['parts_used'] ?? null,
                'expense_account_id' => $d['expense_account_id'] ?? null,
                'payment_account_id' => $d['payment_account_id'] ?? null,
                'journal_entry_id' => $journalId,
                'trade_document_id' => $d['trade_document_id'] ?? null,
                'notes' => $d['notes'] ?? null,
            ]);

            // Update vehicle odometer if reading is numeric & higher
            $odoNum = (int) preg_replace('/\D/', '', (string) ($d['odometer_reading'] ?? ''));
            if ($odoNum > (int) $asset->current_odometer) {
                $asset->update(['current_odometer' => $odoNum]);
            }

            return $log;
        });
    }

    public function addFuel(User $user, int $assetId, array $input): AssetFuelLog
    {
        abort_unless($user->canDo('assets.manage'), 403);
        $asset = FixedAsset::findOrFail($assetId);

        $d = Validator::make($input, [
            'fill_date' => 'required|date_format:Y-m-d',
            'litres' => 'required|numeric|gt:0',
            'price_per_litre' => 'nullable|numeric|min:0',
            'total_cost' => 'required|numeric|gt:0',
            'odometer' => 'nullable|integer|min:0',
            'station' => 'nullable|string|max:160',
            'driver_name' => 'nullable|string|max:120',
            'payment_method' => 'nullable|string|max:40',
            'reference' => 'nullable|string|max:80',
            'post_to_accounting' => 'nullable|boolean',
            'expense_account_id' => 'nullable|integer',
            'payment_account_id' => 'nullable|integer',
            'trade_document_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:1000',
        ])->validate();

        return DB::transaction(function () use ($user, $asset, $d) {
            $cost = (float) $d['total_cost'];
            $litres = (float) $d['litres'];
            $ppl = isset($d['price_per_litre']) && (float) $d['price_per_litre'] > 0
                ? (float) $d['price_per_litre']
                : round($cost / max(0.01, $litres), 2);

            $journalId = null;
            if (empty($d['trade_document_id']) && ! empty($d['post_to_accounting']) && $cost > 0) {
                $journalId = $this->postAssetExpenseJournal(
                    $user,
                    $asset,
                    $d['fill_date'],
                    $cost,
                    $d['expense_account_id'] ?? $asset->default_expense_account_id,
                    $d['payment_account_id'] ?? null,
                    ($d['reference'] ?? null) ?: ('FUEL-'.$asset->asset_tag),
                    "Fuel {$litres}L for {$asset->asset_tag} ({$asset->registration_number})".(! empty($d['station']) ? " @ {$d['station']}" : ''),
                    'fuel_expense',
                    '6420',
                    'Fuel & oil expense'
                );
            }

            $fuel = AssetFuelLog::create([
                'asset_id' => $asset->id,
                'fill_date' => $d['fill_date'],
                'litres' => $litres,
                'price_per_litre' => $ppl,
                'total_cost' => $cost,
                'odometer' => $d['odometer'] ?? null,
                'station' => $d['station'] ?? null,
                'driver_name' => $d['driver_name'] ?? $asset->driver_name,
                'payment_method' => $d['payment_method'] ?? 'cash',
                'reference' => $d['reference'] ?? null,
                'expense_account_id' => $d['expense_account_id'] ?? null,
                'payment_account_id' => $d['payment_account_id'] ?? null,
                'journal_entry_id' => $journalId,
                'trade_document_id' => $d['trade_document_id'] ?? null,
                'notes' => $d['notes'] ?? null,
            ]);

            if (! empty($d['odometer']) && (int) $d['odometer'] > (int) $asset->current_odometer) {
                $asset->update(['current_odometer' => (int) $d['odometer']]);
            }

            return $fuel;
        });
    }

    public function addTyre(User $user, int $assetId, array $input): AssetTyre
    {
        abort_unless($user->canDo('assets.manage'), 403);
        $asset = FixedAsset::findOrFail($assetId);

        $d = Validator::make($input, [
            'position' => 'required|string|max:40',
            'tyre_number' => 'required|string|max:80',
            'brand' => 'required|string|max:100',
            'size' => 'nullable|string|max:60',
            'fitted_date' => 'required|date_format:Y-m-d',
            'fitted_odometer' => 'required|integer|min:0',
            'cost' => 'nullable|numeric|min:0',
            'post_to_accounting' => 'nullable|boolean',
            'expense_account_id' => 'nullable|integer',
            'payment_account_id' => 'nullable|integer',
            'trade_document_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:1000',
        ])->validate();

        return DB::transaction(function () use ($user, $asset, $d) {
            $cost = (float) ($d['cost'] ?? 0);
            $journalId = null;

            if (empty($d['trade_document_id']) && ! empty($d['post_to_accounting']) && $cost > 0) {
                $journalId = $this->postAssetExpenseJournal(
                    $user,
                    $asset,
                    $d['fitted_date'],
                    $cost,
                    $d['expense_account_id'] ?? $asset->default_expense_account_id,
                    $d['payment_account_id'] ?? null,
                    'TYRE-'.$asset->asset_tag,
                    "Tyre {$d['brand']} ({$d['tyre_number']}) fitted [{$d['position']}] on {$asset->asset_tag}",
                    'repairs_maintenance',
                    '6410',
                    'Repairs & maintenance'
                );
            }

            $tyre = AssetTyre::create([
                'asset_id' => $asset->id,
                'position' => trim($d['position']),
                'tyre_number' => trim($d['tyre_number']),
                'brand' => trim($d['brand']),
                'size' => $d['size'] ?? null,
                'fitted_date' => $d['fitted_date'],
                'fitted_odometer' => (int) $d['fitted_odometer'],
                'cost' => $cost,
                'status' => 'fitted',
                'expense_account_id' => $d['expense_account_id'] ?? null,
                'payment_account_id' => $d['payment_account_id'] ?? null,
                'journal_entry_id' => $journalId,
                'trade_document_id' => $d['trade_document_id'] ?? null,
                'notes' => $d['notes'] ?? null,
            ]);

            if ((int) $d['fitted_odometer'] > (int) $asset->current_odometer) {
                $asset->update(['current_odometer' => (int) $d['fitted_odometer']]);
            }

            return $tyre;
        });
    }

    public function updateTyre(User $user, int $tyreId, array $input): AssetTyre
    {
        abort_unless($user->canDo('assets.manage'), 403);
        $tyre = AssetTyre::findOrFail($tyreId);

        $d = Validator::make($input, [
            'status' => 'required|in:fitted,rotated,replaced,damaged',
            'position' => 'nullable|string|max:40',
            'removed_date' => 'nullable|date_format:Y-m-d',
            'removed_odometer' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:1000',
        ])->validate();

        $tyre->fill($d)->save();

        return $tyre->fresh();
    }

    public function recordTrackingPing(FixedAsset $asset, array $data, string $source = 'driver_phone'): AssetTrackingPing
    {
        $ctx = app(\App\Services\TenantContext::class);
        $prevTenant = $ctx->id;
        $ctx->id = $asset->tenant_id;

        try {
            $ping = AssetTrackingPing::create([
                'tenant_id' => $asset->tenant_id,
                'asset_id' => $asset->id,
                'source' => $source,
                'latitude' => (float) $data['latitude'],
                'longitude' => (float) $data['longitude'],
                'speed_kmh' => isset($data['speed_kmh']) ? (float) $data['speed_kmh'] : null,
                'heading' => isset($data['heading']) ? (int) $data['heading'] : null,
                'odometer' => isset($data['odometer']) ? (int) $data['odometer'] : null,
                'ignition' => array_key_exists('ignition', $data) ? (bool) $data['ignition'] : null,
                'driver_phone' => $data['driver_phone'] ?? $asset->driver_phone,
                'notes' => $data['notes'] ?? null,
                'recorded_at' => isset($data['recorded_at']) ? now()->parse($data['recorded_at']) : now(),
            ]);

            $updates = [
                'last_latitude' => (float) $data['latitude'],
                'last_longitude' => (float) $data['longitude'],
                'last_speed_kmh' => isset($data['speed_kmh']) ? (float) $data['speed_kmh'] : $asset->last_speed_kmh,
                'last_tracked_at' => $ping->recorded_at,
            ];
            if (! empty($data['odometer']) && (int) $data['odometer'] > (int) $asset->current_odometer) {
                $updates['current_odometer'] = (int) $data['odometer'];
            }
            FixedAsset::withoutGlobalScopes()->where('id', $asset->id)->update($updates);

            return $ping;
        } finally {
            $ctx->id = $prevTenant;
        }
    }

    public function buildMaintenanceReport(User $user, int $assetId, ?string $from = null, ?string $to = null): array
    {
        abort_unless($user->canDo('assets.view'), 403);
        $asset = FixedAsset::with(['branch:id,name'])->findOrFail($assetId);

        $fuelQ = AssetFuelLog::where('asset_id', $asset->id)->orderByDesc('fill_date');
        $tyreQ = AssetTyre::where('asset_id', $asset->id)->orderByDesc('fitted_date');
        $maintQ = AssetMaintenanceLog::where('asset_id', $asset->id)->orderByDesc('service_date');

        if ($from) {
            $fuelQ->where('fill_date', '>=', $from);
            $tyreQ->where('fitted_date', '>=', $from);
            $maintQ->where('service_date', '>=', $from);
        }
        if ($to) {
            $fuelQ->where('fill_date', '<=', $to);
            $tyreQ->where('fitted_date', '<=', $to);
            $maintQ->where('service_date', '<=', $to);
        }

        $fuelLogs = $fuelQ->get();
        $tyres = $tyreQ->get()->map(function (AssetTyre $t) use ($asset) {
            $endOdo = $t->status === 'fitted'
                ? max((int) $asset->current_odometer, (int) $t->fitted_odometer)
                : (int) ($t->removed_odometer ?? max((int) $asset->current_odometer, (int) $t->fitted_odometer));

            return [...$t->toArray(), 'km_done' => max(0, $endOdo - (int) $t->fitted_odometer)];
        });
        $maintenanceLogs = $maintQ->get();

        $fuelTotal = round((float) $fuelLogs->sum('total_cost'), 2);
        $fuelLitres = round((float) $fuelLogs->sum('litres'), 2);
        $tyresTotal = round((float) $tyres->sum('cost'), 2);
        $serviceTotal = round((float) $maintenanceLogs->sum('cost'), 2);
        $grandTotal = round($fuelTotal + $tyresTotal + $serviceTotal, 2);

        return [
            'company' => Company::first(),
            'asset' => $asset,
            'from' => $from,
            'to' => $to,
            'fuel_logs' => $fuelLogs,
            'tyres' => $tyres,
            'maintenance_logs' => $maintenanceLogs,
            'totals' => [
                'fuel_cost' => $fuelTotal,
                'fuel_litres' => $fuelLitres,
                'tyres_cost' => $tyresTotal,
                'service_cost' => $serviceTotal,
                'grand_total' => $grandTotal,
            ],
        ];
    }

    public function postMonthlyDepreciation(User $user, int $assetId): array
    {
        abort_unless($user->canDo('assets.manage'), 403);

        return DB::transaction(function () use ($user, $assetId) {
            $asset = FixedAsset::lockForUpdate()->findOrFail($assetId);
            if ($asset->status !== 'active') {
                throw ValidationException::withMessages(['asset' => 'Only active assets can be depreciated.']);
            }

            $depreciable = max(0, (float) $asset->purchase_cost - (float) $asset->salvage_value);
            $remaining = max(0, $depreciable - (float) $asset->accumulated_depreciation);
            if ($remaining <= 0.009) {
                throw ValidationException::withMessages(['asset' => 'This asset is already fully depreciated.']);
            }

            $monthly = round(min($remaining, $depreciable / max(1, (int) $asset->useful_life_months)), 2);
            $amountStr = PosMath::money((string) $monthly);

            $depExpense = $this->ensureAccount('depreciation_expense', '6500', 'Depreciation expense', 'expense', 'Operating expenses');
            $accumDep = $this->ensureAccount('accumulated_depreciation', '1690', 'Accumulated depreciation', 'asset', 'Non-current assets');

            $l = app(AccountingLedger::class);
            $today = AccountingLedger::today();

            $batch = $l->manual($user, [
                'request_id' => (string) Str::uuid(),
                'book' => AccountingAccess::book(),
                'branch_id' => $asset->branch_id,
                'date' => $today,
                'reference' => 'DEP-'.$asset->asset_tag,
                'description' => "Monthly depreciation for {$asset->asset_tag} ({$asset->name})",
                'cashflow' => 'none',
                'lines' => [
                    $l->line($depExpense->id, $amountStr, '0'),
                    $l->line($accumDep->id, '0', $amountStr),
                ],
            ]);

            $asset->update([
                'accumulated_depreciation' => round((float) $asset->accumulated_depreciation + $monthly, 2),
                'last_depreciated_on' => $today,
            ]);

            Audit::record('assets.depreciated', (string) $asset->id, ['journal_id' => $batch->id, 'amount' => $amountStr]);

            return [
                'journal' => $batch,
                'message' => "Posted {$asset->currency} {$amountStr} depreciation for {$asset->asset_tag} (Journal {$batch->number}).",
            ];
        });
    }

    private function postAssetExpenseJournal(
        User $user,
        FixedAsset $asset,
        string $date,
        float $amount,
        ?int $expenseAccountId,
        ?int $paymentAccountId,
        string $reference,
        string $description,
        string $defaultRole,
        string $defaultCode,
        string $defaultName
    ): int {
        $expenseAcct = $expenseAccountId
            ? ChartAccount::findOrFail($expenseAccountId)
            : $this->ensureAccount($defaultRole, $defaultCode, $defaultName, 'expense', 'Operating expenses');

        $payAcct = $paymentAccountId
            ? ChartAccount::findOrFail($paymentAccountId)
            : (ChartAccount::where('is_cash', true)->where('active', true)->first()
                ?? $this->ensureAccount('cash', '1000', 'Cash on hand', 'asset', 'Current assets'));

        $l = app(AccountingLedger::class);
        $amtStr = PosMath::money((string) $amount);

        $batch = $l->manual($user, [
            'request_id' => (string) Str::uuid(),
            'book' => AccountingAccess::book(),
            'branch_id' => $asset->branch_id,
            'date' => $date,
            'reference' => $reference,
            'description' => $description,
            'cashflow' => $payAcct->is_cash ? 'operating' : 'none',
            'lines' => [
                $l->line($expenseAcct->id, $amtStr, '0'),
                $l->line($payAcct->id, '0', $amtStr),
            ],
        ]);

        return $batch->id;
    }

    private function ensureAccount(string $role, string $defaultCode, string $name, string $type, string $group): ChartAccount
    {
        if (AccountMapping::where('role', $role)->exists()) {
            return app(AccountingLedger::class)->account($role);
        }
        $code = $defaultCode;
        while (ChartAccount::where('code', $code)->exists()) {
            $code .= 'D';
        }
        $a = ChartAccount::create([
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'report_group' => $group,
            'is_cash' => $role === 'cash',
            'active' => true,
        ]);
        AccountMapping::create(['role' => $role, 'account_id' => $a->id]);

        return $a;
    }
}
