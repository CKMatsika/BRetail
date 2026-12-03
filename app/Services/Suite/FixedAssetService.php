<?php

namespace App\Services\Suite;

use App\Models\AccountMapping;
use App\Models\AssetMaintenanceLog;
use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\FixedAsset;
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

        $assets = FixedAsset::with(['branch:id,name', 'maintenanceLogs'])
            ->latest('id')
            ->get()
            ->map(function (FixedAsset $a) use ($today, $soon) {
                $cost = (float) $a->purchase_cost;
                $salvage = (float) $a->salvage_value;
                $accum = (float) $a->accumulated_depreciation;
                $nbv = max($salvage, $cost - $accum);
                $monthlyDep = $a->useful_life_months > 0 ? round(max(0, $cost - $salvage) / $a->useful_life_months, 2) : 0;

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

                return [
                    ...$a->toArray(),
                    'net_book_value' => round($nbv, 2),
                    'monthly_depreciation' => $monthlyDep,
                    'alerts' => $alerts,
                ];
            });

        return [
            'assets' => $assets,
            'stats' => [
                'active_count' => $assets->where('status', 'active')->count(),
                'total_cost' => round((float) $assets->sum('purchase_cost'), 2),
                'total_nbv' => round((float) $assets->sum('net_book_value'), 2),
                'expiring_alerts' => $assets->filter(fn ($a) => count($a['alerts']) > 0)->count(),
            ],
            'currency' => Company::first()?->base_currency ?? 'USD',
            'lookups' => [
                'branches' => Branch::orderBy('name')->get(['id', 'name']),
                'today' => AccountingLedger::today(),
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
            'assigned_to' => $d['assigned_to'] ?? null,
            'notes' => $d['notes'] ?? null,
        ]);

        Audit::record('assets.created', (string) $asset->id, ['tag' => $asset->asset_tag]);

        return $asset;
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
            'notes' => 'nullable|string|max:1500',
        ])->validate();

        return AssetMaintenanceLog::create([
            'asset_id' => $asset->id,
            ...$d,
            'cost' => $d['cost'] ?? 0,
        ]);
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
            'is_cash' => false,
            'active' => true,
        ]);
        AccountMapping::create(['role' => $role, 'account_id' => $a->id]);

        return $a;
    }
}
