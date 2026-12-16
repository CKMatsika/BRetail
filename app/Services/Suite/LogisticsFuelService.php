<?php

namespace App\Services\Suite;

use App\Models\Branch;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\FreightClearingRecord;
use App\Models\FreightLoad;
use App\Models\FreightLoadBid;
use App\Models\FreightSettlementItem;
use App\Models\FreightStorageBooking;
use App\Models\FreightTelemetryLog;
use App\Models\FreightTransporter;
use App\Models\FreightTripExpense;
use App\Models\FuelDelivery;
use App\Models\FuelFleetAccount;
use App\Models\FuelShift;
use App\Models\FuelTank;
use App\Models\FuelTankDip;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\Audit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LogisticsFuelService
{
    public const CARGO_CATEGORIES = [
        'fuel_bulk' => 'Bulk Fuel Tanker (Diesel / Petrol)',
        'agri_inputs' => 'Fertiliser & Agro-Inputs',
        'tobacco_bales' => 'Tobacco Bales (Contract / Floor)',
        'grain_maize' => 'Grain / Maize / Soyabeans (Agribusiness)',
        'construction' => 'Construction Materials / Cement / Steel',
        'mining_chrome' => 'Mining Ore / Chrome / Lithium',
        'general_3pl' => 'General 3PL / FMCG Cargo',
    ];

    // =========================================================================
    // LOGISTICS, 3PL WAREHOUSING & DIRECT LOAD EXCHANGE
    // =========================================================================

    public function freightDashboard(User $user): array
    {
        $tenantId = $user->tenant_id;
        $company = Company::where('tenant_id', $tenantId)->first();
        $slug = $company?->mfi_portal_slug ?: (Str::slug($company?->name ?: 'freight').'-'.$tenantId);
        if ($company && ! $company->mfi_portal_slug) {
            $company->update(['mfi_portal_slug' => $slug]);
        }

        $transporters = FreightTransporter::where('tenant_id', $tenantId)->orderByDesc('id')->get();
        $transporterMap = $transporters->keyBy('id');

        $loads = FreightLoad::where('tenant_id', $tenantId)->orderByDesc('id')->limit(150)->get();
        $loadIds = $loads->pluck('id')->all();
        $bidsByLoad = empty($loadIds)
            ? collect()
            : FreightLoadBid::where('tenant_id', $tenantId)->whereIn('load_id', $loadIds)->orderBy('bid_amount_usd')->get()->groupBy('load_id');
        $clearings = empty($loadIds)
            ? collect()
            : FreightClearingRecord::where('tenant_id', $tenantId)->whereIn('load_id', $loadIds)->orderByDesc('id')->get();
        $settlements = empty($loadIds)
            ? collect()
            : FreightSettlementItem::where('tenant_id', $tenantId)->whereIn('load_id', $loadIds)->orderByDesc('id')->get();
        $tripExpenses = empty($loadIds)
            ? collect()
            : FreightTripExpense::where('tenant_id', $tenantId)->whereIn('load_id', $loadIds)->orderByDesc('id')->get();
        $telemetryLogs = FreightTelemetryLog::where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();

        $clearByLoad = $clearings->groupBy('load_id');
        $settleByLoad = $settlements->groupBy('load_id');
        $expByLoad = $tripExpenses->groupBy('load_id');

        $enrichedLoads = $loads->map(function (FreightLoad $l) use ($bidsByLoad, $transporterMap, $clearByLoad, $settleByLoad, $expByLoad) {
            $bids = $bidsByLoad->get($l->id, collect())->map(fn (FreightLoadBid $b) => [
                ...$b->toArray(),
                'transporter_name' => $transporterMap[$b->transporter_id]?->company_name ?? 'Transporter #'.$b->transporter_id,
                'git_valid' => $transporterMap[$b->transporter_id]?->git_expiry_date?->isFuture() ?? false,
            ])->values();

            $lClear = $clearByLoad->get($l->id, collect());
            $lSettle = $settleByLoad->get($l->id, collect());
            $lExp = $expByLoad->get($l->id, collect());

            $baseRate = (float) ($l->agreed_rate_usd ?: $l->target_rate_usd);
            $demurrage = round((float) $lClear->sum('total_demurrage_usd') + (float) $lSettle->where('entry_type', 'demurrage_credit')->sum('amount_usd'), 2);
            $cashAdvances = round((float) $lSettle->where('entry_type', 'loading_advance_cash')->sum('amount_usd'), 2);
            $fuelAdvances = round((float) $lSettle->where('entry_type', 'fuel_advance_voucher')->sum('amount_usd'), 2);
            $claims = round((float) $lSettle->where('entry_type', 'short_delivery_claim')->sum('amount_usd'), 2);
            $podPaid = round((float) $lSettle->where('entry_type', 'pod_balance_payout')->sum('amount_usd'), 2);
            $netPodBalance = max(0.0, round($baseRate + $demurrage - $cashAdvances - $fuelAdvances - $claims - $podPaid, 2));

            return [
                ...$l->toArray(),
                'awarded_transporter_name' => $l->awarded_transporter_id ? ($transporterMap[$l->awarded_transporter_id]?->company_name ?? '—') : null,
                'bid_count' => $bids->count(),
                'lowest_bid_usd' => $bids->min('bid_amount_usd'),
                'bids' => $bids,
                'demurrage_usd' => $demurrage,
                'cash_advances_usd' => $cashAdvances,
                'fuel_advances_usd' => $fuelAdvances,
                'claims_usd' => $claims,
                'pod_paid_usd' => $podPaid,
                'net_pod_balance_usd' => $netPodBalance,
                'trip_expenses_usd' => round((float) $lExp->sum('amount_usd'), 2),
                'zimra_detained' => $lClear->contains('zimra_condemned_detained', true),
            ];
        })->values();

        $storage = FreightStorageBooking::where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();
        $loadMap = $loads->keyBy('id');

        return [
            'portal_slug' => $slug,
            'transporter_app_url' => url('/freight-app/'.$slug),
            'telemetry_webhook_url' => url('/freight-app/'.$slug.'/telemetry'),
            'summary' => [
                'verified_transporters' => $transporters->where('verification_status', 'verified')->count(),
                'pending_transporters' => $transporters->where('verification_status', 'pending')->count(),
                'open_loads' => $enrichedLoads->where('status', 'open_for_bids')->count(),
                'in_transit_loads' => $enrichedLoads->whereIn('status', ['awarded', 'loading', 'in_transit'])->count(),
                'delivered_loads' => $enrichedLoads->where('status', 'delivered')->count(),
                'total_freight_spend_usd' => round((float) $enrichedLoads->where('status', 'delivered')->sum('agreed_rate_usd'), 2),
                'active_3pl_storage' => $storage->where('status', 'stored')->count(),
                'total_demurrage_usd' => round((float) $clearings->sum('total_demurrage_usd'), 2),
                'zimra_detained_loads' => $clearings->where('zimra_condemned_detained', true)->count(),
                'total_pod_payable_usd' => round((float) $enrichedLoads->whereIn('status', ['awarded', 'loading', 'in_transit', 'delivered'])->sum('net_pod_balance_usd'), 2),
                'fuel_theft_alerts' => $telemetryLogs->where('severity', 'critical')->count(),
            ],
            'transporters' => $transporters,
            'loads' => $enrichedLoads,
            'storage_bookings' => $storage,
            'clearing_records' => $clearings->map(fn (FreightClearingRecord $c) => [
                ...$c->toArray(),
                'load_number' => $loadMap[$c->load_id]?->load_number ?? 'Load #'.$c->load_id,
            ])->values(),
            'settlement_items' => $settlements->map(fn (FreightSettlementItem $s) => [
                ...$s->toArray(),
                'load_number' => $loadMap[$s->load_id]?->load_number ?? 'Load #'.$s->load_id,
                'transporter_name' => $s->transporter_id ? ($transporterMap[$s->transporter_id]?->company_name ?? '—') : '—',
            ])->values(),
            'trip_expenses' => $tripExpenses->map(fn (FreightTripExpense $e) => [
                ...$e->toArray(),
                'load_number' => $loadMap[$e->load_id]?->load_number ?? 'Load #'.$e->load_id,
            ])->values(),
            'telemetry_logs' => $telemetryLogs,
            'options' => [
                'cargo_categories' => self::CARGO_CATEGORIES,
            ],
            'permissions' => [
                'can_manage' => $user->canDo('freight.manage'),
            ],
        ];
    }

    public function saveTransporter(User $user, array $data): FreightTransporter
    {
        $seq = FreightTransporter::where('tenant_id', $user->tenant_id)->count() + 1;
        $code = 'TRN-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        return FreightTransporter::create([
            'tenant_id' => $user->tenant_id,
            'transporter_code' => $code,
            'company_name' => $data['company_name'],
            'contact_name' => $data['contact_name'],
            'phone' => trim($data['phone']),
            'email' => $data['email'] ?? null,
            'zimra_tin' => $data['zimra_tin'] ?? null,
            'git_policy_number' => $data['git_policy_number'] ?? null,
            'git_expiry_date' => $data['git_expiry_date'] ?? null,
            'zera_hazmat_permit' => $data['zera_hazmat_permit'] ?? null,
            'bank_name' => $data['bank_name'] ?? null,
            'bank_account_number' => $data['bank_account_number'] ?? null,
            'ecocash_merchant_number' => $data['ecocash_merchant_number'] ?? null,
            'fleet_types' => $data['fleet_types'] ?? '30MT Flatbed, Tri-Axle Link',
            'truck_count' => (int) ($data['truck_count'] ?? 1),
            'verification_status' => $data['verification_status'] ?? 'verified',
            'portal_pin_hash' => ! empty($data['pin']) ? Hash::make($data['pin']) : null,
        ]);
    }

    public function verifyTransporter(User $user, int $id, string $status): FreightTransporter
    {
        $t = FreightTransporter::where('tenant_id', $user->tenant_id)->findOrFail($id);
        $t->update(['verification_status' => in_array($status, ['pending', 'verified', 'suspended'], true) ? $status : 'verified']);

        return $t;
    }

    public function createLoad(User $user, array $data): FreightLoad
    {
        $seq = FreightLoad::where('tenant_id', $user->tenant_id)->count() + 1;
        $loadNo = 'LD-'.now()->format('Ym').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        return FreightLoad::create([
            'tenant_id' => $user->tenant_id,
            'branch_id' => ! empty($data['branch_id']) ? (int) $data['branch_id'] : (int) Branch::where('tenant_id', $user->tenant_id)->value('id'),
            'load_number' => $loadNo,
            'cargo_category' => $data['cargo_category'] ?? 'agri_inputs',
            'cargo_description' => $data['cargo_description'],
            'origin' => $data['origin'],
            'destination' => $data['destination'],
            'required_truck_type' => $data['required_truck_type'] ?? '30MT Flatbed',
            'quantity' => (float) ($data['quantity'] ?? 30),
            'unit' => $data['unit'] ?? 'MT',
            'loading_date' => $data['loading_date'] ?? now()->format('Y-m-d'),
            'currency' => strtoupper($data['currency'] ?? 'USD'),
            'target_rate_usd' => (float) $data['target_rate_usd'],
            'status' => 'open_for_bids',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function submitBid(int $tenantId, FreightTransporter $transporter, array $data): FreightLoadBid
    {
        if ($transporter->verification_status !== 'verified') {
            throw ValidationException::withMessages(['transporter' => 'Your transporter account must be verified before bidding on loads.']);
        }
        $load = FreightLoad::where('tenant_id', $tenantId)->findOrFail((int) $data['load_id']);
        if ($load->status !== 'open_for_bids') {
            throw ValidationException::withMessages(['load_id' => 'This load is no longer open for bidding.']);
        }

        $acceptTarget = (bool) ($data['accept_target_rate'] ?? false);
        $bidAmount = $acceptTarget ? (float) $load->target_rate_usd : round((float) $data['bid_amount_usd'], 2);

        return FreightLoadBid::create([
            'tenant_id' => $tenantId,
            'load_id' => $load->id,
            'transporter_id' => $transporter->id,
            'bid_amount_usd' => $bidAmount,
            'truck_reg' => strtoupper(trim($data['truck_reg'])),
            'driver_name' => $data['driver_name'],
            'driver_phone' => $data['driver_phone'] ?? $transporter->phone,
            'accepted_target_rate' => $acceptTarget,
            'status' => 'submitted',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function awardBid(User $user, int $bidId): FreightLoad
    {
        return DB::transaction(function () use ($user, $bidId) {
            $bid = FreightLoadBid::where('tenant_id', $user->tenant_id)->findOrFail($bidId);
            $load = FreightLoad::where('tenant_id', $user->tenant_id)->findOrFail($bid->load_id);

            FreightLoadBid::where('tenant_id', $user->tenant_id)
                ->where('load_id', $load->id)
                ->where('id', '!=', $bid->id)
                ->update(['status' => 'rejected']);

            $bid->update(['status' => 'awarded']);
            $load->update([
                'status' => 'awarded',
                'awarded_transporter_id' => $bid->transporter_id,
                'agreed_rate_usd' => $bid->bid_amount_usd,
                'assigned_truck_reg' => $bid->truck_reg,
                'assigned_driver_name' => $bid->driver_name,
            ]);

            Audit::record('freight.load.awarded', (string) $load->id, [
                'load_number' => $load->load_number,
                'agreed_rate_usd' => (float) $bid->bid_amount_usd,
            ]);

            return $load->fresh();
        });
    }

    public function updateLoadFulfilment(User $user, int $loadId, array $data): FreightLoad
    {
        $load = FreightLoad::where('tenant_id', $user->tenant_id)->findOrFail($loadId);
        $newStatus = $data['status'] ?? $load->status;

        $updates = [
            'status' => $newStatus,
            'loaded_quantity' => array_key_exists('loaded_quantity', $data) ? (float) $data['loaded_quantity'] : $load->loaded_quantity,
            'delivered_quantity' => array_key_exists('delivered_quantity', $data) ? (float) $data['delivered_quantity'] : $load->delivered_quantity,
            'pod_reference' => $data['pod_reference'] ?? $load->pod_reference,
        ];

        if ($newStatus === 'delivered' && ! $load->delivered_at) {
            $updates['delivered_at'] = now();
            $amount = (float) ($load->agreed_rate_usd ?: $load->target_rate_usd);
            if ($this->isLiveAccountingEnabled($user->tenant_id) && $amount > 0 && ! $load->journal_batch_id) {
                $freightExp = $this->ensureAccount($user->tenant_id, '5210', 'Freight & Haulage Expense', 'expense', false);
                $transPayable = $this->ensureAccount($user->tenant_id, '2170', 'Transporters Payable', 'liability', false);
                $batch = app(AccountingLedger::class)->system($user, [
                    'book' => 'live',
                    'branch_id' => (int) ($load->branch_id ?: Branch::where('tenant_id', $user->tenant_id)->value('id')),
                    'date' => now()->format('Y-m-d'),
                    'source_type' => 'freight_pod',
                    'source_id' => 'load-'.$load->id,
                    'reference' => $load->pod_reference ?: $load->load_number,
                    'description' => "Freight POD Settlement {$load->load_number} ({$load->origin} -> {$load->destination})",
                    'cashflow' => 'operating',
                    'lines' => [
                        ['account_id' => $freightExp->id, 'debit' => number_format($amount, 2, '.', ''), 'credit' => '0.00'],
                        ['account_id' => $transPayable->id, 'debit' => '0.00', 'credit' => number_format($amount, 2, '.', '')],
                    ],
                ]);
                $updates['journal_batch_id'] = $batch->id;
            }
        }

        $load->update($updates);

        return $load->fresh();
    }

    public function saveStorageBooking(User $user, array $data): FreightStorageBooking
    {
        $seq = FreightStorageBooking::where('tenant_id', $user->tenant_id)->count() + 1;
        $num = '3PL-'.now()->format('Ym').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        $in = Carbon::parse($data['check_in_date'] ?? now());
        $out = ! empty($data['check_out_date']) ? Carbon::parse($data['check_out_date']) : null;
        $days = $out ? max(1, (int) $in->diffInDays($out)) : 1;
        $qty = (float) $data['quantity'];
        $rate = (float) ($data['rate_per_unit_day_usd'] ?? 0.50);

        return FreightStorageBooking::create([
            'tenant_id' => $user->tenant_id,
            'branch_id' => (int) Branch::where('tenant_id', $user->tenant_id)->value('id'),
            'booking_number' => $num,
            'client_name' => $data['client_name'],
            'cargo_description' => $data['cargo_description'],
            'quantity' => $qty,
            'unit' => $data['unit'] ?? 'MT',
            'check_in_date' => $in->format('Y-m-d'),
            'check_out_date' => $out?->format('Y-m-d'),
            'rate_per_unit_day_usd' => $rate,
            'total_charge_usd' => round($qty * $rate * $days, 2),
            'status' => $out ? 'released' : 'stored',
        ]);
    }

    public function saveClearingRecord(User $user, array $data): FreightClearingRecord
    {
        $load = FreightLoad::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['load_id']);
        $arr = ! empty($data['border_arrival_date']) ? Carbon::parse($data['border_arrival_date']) : null;
        $exit = ! empty($data['border_exit_date']) ? Carbon::parse($data['border_exit_date']) : ($arr ? now() : null);
        $freeDays = (int) ($data['free_standing_days'] ?? 2);
        $rateDay = (float) ($data['demurrage_rate_per_day_usd'] ?? 250);
        $billableDays = 0;
        if ($arr && $exit && $exit->gt($arr)) {
            $billableDays = max(0, (int) $arr->diffInDays($exit) - $freeDays);
        }
        $demurrage = round($billableDays * $rateDay, 2);
        $stage = $data['paperwork_stage'] ?? 'docs_sent';
        $detained = ! empty($data['zimra_condemned_detained']) || $stage === 'condemned_detained';

        return FreightClearingRecord::create([
            'tenant_id' => $user->tenant_id,
            'load_id' => $load->id,
            'border_post' => $data['border_post'] ?? 'Beitbridge',
            'clearing_agency_name' => $data['clearing_agency_name'],
            'agent_contact' => $data['agent_contact'] ?? null,
            'asycuda_entry_number' => $data['asycuda_entry_number'] ?? null,
            'paperwork_stage' => $stage,
            'zimra_physical_inspection' => ! empty($data['zimra_physical_inspection']) || $stage === 'zimra_inspection',
            'zimra_condemned_detained' => $detained,
            'zimra_duty_usd' => (float) ($data['zimra_duty_usd'] ?? 0),
            'zimra_import_vat_usd' => (float) ($data['zimra_import_vat_usd'] ?? 0),
            'clearing_agency_fee_usd' => (float) ($data['clearing_agency_fee_usd'] ?? 0),
            'border_arrival_date' => $arr?->format('Y-m-d'),
            'border_exit_date' => ! empty($data['border_exit_date']) ? Carbon::parse($data['border_exit_date'])->format('Y-m-d') : null,
            'free_standing_days' => $freeDays,
            'demurrage_rate_per_day_usd' => $rateDay,
            'billable_demurrage_days' => $billableDays,
            'total_demurrage_usd' => $demurrage,
            'inspection_notes' => $data['inspection_notes'] ?? null,
        ]);
    }

    public function saveSettlementItem(User $user, array $data): FreightSettlementItem
    {
        $load = FreightLoad::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['load_id']);
        $amount = round((float) $data['amount_usd'], 2);
        $entryType = $data['entry_type'];
        $entryDate = $data['entry_date'] ?? now()->format('Y-m-d');
        $journalId = null;

        if ($this->isLiveAccountingEnabled($user->tenant_id) && $amount > 0 && in_array($entryType, ['loading_advance_cash', 'fuel_advance_voucher', 'pod_balance_payout'], true)) {
            $transPayable = $this->ensureAccount($user->tenant_id, '2170', 'Transporters Payable', 'liability', false);
            $creditAcc = $entryType === 'fuel_advance_voucher'
                ? $this->ensureAccount($user->tenant_id, '1160', 'Corporate Fleet Fuel Advances', 'asset', false)
                : (ChartAccount::where('tenant_id', $user->tenant_id)->where('is_cash', true)->first() ?? $this->ensureAccount($user->tenant_id, '1010', 'Cash & Bank', 'asset', true));

            $batch = app(AccountingLedger::class)->system($user, [
                'book' => 'live',
                'branch_id' => (int) ($load->branch_id ?: Branch::where('tenant_id', $user->tenant_id)->value('id')),
                'date' => $entryDate,
                'source_type' => 'freight_settlement',
                'source_id' => 'stl-'.Str::uuid(),
                'reference' => $data['payout_reference'] ?? ($load->load_number.'-'.strtoupper($entryType)),
                'description' => "Transporter {$entryType} for {$load->load_number}",
                'cashflow' => 'operating',
                'lines' => [
                    ['account_id' => $transPayable->id, 'debit' => number_format($amount, 2, '.', ''), 'credit' => '0.00'],
                    ['account_id' => $creditAcc->id, 'debit' => '0.00', 'credit' => number_format($amount, 2, '.', '')],
                ],
            ]);
            $journalId = $batch->id;
        }

        return FreightSettlementItem::create([
            'tenant_id' => $user->tenant_id,
            'load_id' => $load->id,
            'transporter_id' => $load->awarded_transporter_id,
            'entry_type' => $entryType,
            'entry_date' => $entryDate,
            'amount_usd' => $amount,
            'fuel_litres' => ! empty($data['fuel_litres']) ? (float) $data['fuel_litres'] : null,
            'payment_channel' => $data['payment_channel'] ?? ($entryType === 'fuel_advance_voucher' ? 'fuel_station_voucher' : 'bank_eft'),
            'payout_reference' => $data['payout_reference'] ?? null,
            'status' => $data['status'] ?? 'paid',
            'journal_batch_id' => $journalId,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function exportPayoutCsv(User $user): string
    {
        $board = $this->freightDashboard($user);
        $transporters = collect($board['transporters'])->keyBy('id');
        $lines = ['Load Number,Transporter Company,Bank Name,Bank Account,EcoCash Merchant,Agreed Rate USD,Demurrage USD,Cash Advances USD,Fuel Advances USD,Claims USD,Net POD Balance Payable USD'];
        foreach ($board['loads'] as $l) {
            if (($l['net_pod_balance_usd'] ?? 0) <= 0 || ! $l['awarded_transporter_id']) {
                continue;
            }
            $t = $transporters->get($l['awarded_transporter_id']);
            $lines[] = implode(',', [
                $l['load_number'],
                '"'.str_replace('"', '""', (string) ($t['company_name'] ?? '')).'"',
                '"'.str_replace('"', '""', (string) ($t['bank_name'] ?? '')).'"',
                '"'.str_replace('"', '""', (string) ($t['bank_account_number'] ?? '')).'"',
                '"'.str_replace('"', '""', (string) ($t['ecocash_merchant_number'] ?? '')).'"',
                $l['agreed_rate_usd'] ?? $l['target_rate_usd'],
                $l['demurrage_usd'] ?? 0,
                $l['cash_advances_usd'] ?? 0,
                $l['fuel_advances_usd'] ?? 0,
                $l['claims_usd'] ?? 0,
                $l['net_pod_balance_usd'],
            ]);
        }

        return implode("\n", $lines)."\n";
    }

    public function saveTripExpense(User $user, array $data): FreightTripExpense
    {
        $load = FreightLoad::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['load_id']);

        return FreightTripExpense::create([
            'tenant_id' => $user->tenant_id,
            'load_id' => $load->id,
            'expense_date' => $data['expense_date'] ?? now()->format('Y-m-d'),
            'category' => $data['category'] ?? 'driver_allowance',
            'description' => $data['description'],
            'amount_usd' => round((float) $data['amount_usd'], 2),
            'paid_to' => $data['paid_to'] ?? null,
            'receipt_ref' => $data['receipt_ref'] ?? null,
        ]);
    }

    public function ingestTelemetryPing(int $tenantId, array $data): FreightTelemetryLog
    {
        $truckReg = strtoupper(trim($data['truck_reg']));
        $prevFuel = (float) ($data['previous_fuel_litres'] ?? 0);
        $currFuel = (float) $data['current_fuel_litres'];
        $delta = round($currFuel - $prevFuel, 2);
        $speed = (float) ($data['speed_kmh'] ?? 0);
        $ignition = array_key_exists('ignition_on', $data) ? (bool) $data['ignition_on'] : true;
        $expectedRefill = isset($data['expected_refill_litres']) && (float) $data['expected_refill_litres'] > 0
            ? (float) $data['expected_refill_litres']
            : null;
        $kmTravelled = (float) ($data['km_travelled'] ?? 0);

        $alertType = 'normal';
        $severity = 'info';
        $message = 'Normal telemetry reading.';

        if (! empty($data['tank_cap_opened'])) {
            $alertType = 'tank_cap_tamper';
            $severity = 'critical';
            $message = "CRITICAL: Fuel tank cap tamper sensor triggered on {$truckReg}.";
        } elseif ($delta <= -15.0 && ($speed < 5.0 || ! $ignition)) {
            $alertType = 'siphon_suspected';
            $severity = 'critical';
            $message = "CRITICAL SIPHON ALERT: {$truckReg} lost ".abs($delta).'L while stationary / ignition off!';
        } elseif ($expectedRefill !== null && $delta < ($expectedRefill * 0.90)) {
            $short = round($expectedRefill - max(0, $delta), 1);
            $alertType = 'refill_mismatch';
            $severity = 'critical';
            $message = "CRITICAL REFILL MISMATCH: Voucher/receipt was {$expectedRefill}L, tank probe only received ".max(0, $delta)."L ({$short}L unaccounted!).";
        } elseif ($kmTravelled > 20 && $delta < 0 && ((abs($delta) / $kmTravelled) * 100) > 50.0) {
            $lPer100 = round((abs($delta) / $kmTravelled) * 100, 1);
            $alertType = 'excessive_burn';
            $severity = 'warning';
            $message = "ABNORMAL BURN / RETURN-LINE TAP: {$truckReg} burned {$lPer100}L/100km over {$kmTravelled}km.";
        }

        return FreightTelemetryLog::create([
            'tenant_id' => $tenantId,
            'load_id' => ! empty($data['load_id']) ? (int) $data['load_id'] : null,
            'truck_reg' => $truckReg,
            'tracker_vendor' => $data['tracker_vendor'] ?? 'teltonika',
            'latitude' => isset($data['latitude']) ? (float) $data['latitude'] : null,
            'longitude' => isset($data['longitude']) ? (float) $data['longitude'] : null,
            'speed_kmh' => $speed,
            'ignition_on' => $ignition,
            'odometer_km' => (float) ($data['odometer_km'] ?? 0),
            'previous_fuel_litres' => $prevFuel,
            'current_fuel_litres' => $currFuel,
            'fuel_delta_litres' => $delta,
            'expected_refill_litres' => $expectedRefill,
            'alert_type' => $alertType,
            'severity' => $severity,
            'alert_message' => $message,
            'recorded_at' => now(),
        ]);
    }

    // =========================================================================
    // FUEL SERVICE STATION & FORECOURT RETAIL
    // =========================================================================

    public function fuelDashboard(User $user): array
    {
        $tenantId = $user->tenant_id;
        $tanks = FuelTank::where('tenant_id', $tenantId)->orderBy('id')->get();
        $tankMap = $tanks->keyBy('id');
        $deliveries = FuelDelivery::where('tenant_id', $tenantId)->orderByDesc('id')->limit(80)->get();
        $shifts = FuelShift::where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();
        $dips = FuelTankDip::where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();
        $fleets = FuelFleetAccount::where('tenant_id', $tenantId)->orderByDesc('id')->get();

        return [
            'summary' => [
                'total_wet_stock_litres' => round((float) $tanks->sum('current_book_litres'), 2),
                'total_litres_sold' => round((float) $shifts->sum('litres_sold'), 2),
                'total_forecourt_sales_usd' => round((float) $shifts->sum('expected_sales_usd'), 2),
                'total_shift_variance_usd' => round((float) $shifts->sum('variance_usd'), 2),
                'dip_alerts_count' => $dips->where('alert_triggered', true)->count(),
                'active_fleet_accounts' => $fleets->where('status', 'active')->count(),
            ],
            'tanks' => $tanks,
            'deliveries' => $deliveries->map(fn (FuelDelivery $d) => [
                ...$d->toArray(),
                'tank_label' => ($tankMap[$d->tank_id]?->tank_code ?? '#').' — '.($tankMap[$d->tank_id]?->fuel_grade ?? ''),
            ])->values(),
            'shifts' => $shifts->map(fn (FuelShift $s) => [
                ...$s->toArray(),
                'fuel_grade' => $tankMap[$s->tank_id]?->fuel_grade ?? 'Fuel',
            ])->values(),
            'dips' => $dips->map(fn (FuelTankDip $dp) => [
                ...$dp->toArray(),
                'tank_label' => ($tankMap[$dp->tank_id]?->tank_code ?? '#').' — '.($tankMap[$dp->tank_id]?->fuel_grade ?? ''),
            ])->values(),
            'fleet_accounts' => $fleets,
            'permissions' => [
                'can_shift' => $user->canDo('fuel.shift'),
                'can_manage' => $user->canDo('fuel.manage'),
            ],
        ];
    }

    public function saveTank(User $user, array $data): FuelTank
    {
        return FuelTank::create([
            'tenant_id' => $user->tenant_id,
            'branch_id' => ! empty($data['branch_id']) ? (int) $data['branch_id'] : (int) Branch::where('tenant_id', $user->tenant_id)->value('id'),
            'tank_code' => strtoupper(trim($data['tank_code'])),
            'fuel_grade' => $data['fuel_grade'],
            'capacity_litres' => (float) ($data['capacity_litres'] ?? 45000),
            'current_book_litres' => (float) ($data['current_book_litres'] ?? 0),
            'pump_price_usd' => (float) ($data['pump_price_usd'] ?? 1.60),
            'cost_per_litre_usd' => (float) ($data['cost_per_litre_usd'] ?? 1.38),
            'active' => true,
        ]);
    }

    public function recordDelivery(User $user, array $data): FuelDelivery
    {
        return DB::transaction(function () use ($user, $data) {
            $tank = FuelTank::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['tank_id']);
            $litres = round((float) $data['litres_delivered'], 2);
            $unitCost = isset($data['unit_cost_usd']) ? (float) $data['unit_cost_usd'] : (float) $tank->cost_per_litre_usd;
            $total = round($litres * $unitCost, 2);

            $delivery = FuelDelivery::create([
                'tenant_id' => $user->tenant_id,
                'tank_id' => $tank->id,
                'delivery_date' => $data['delivery_date'] ?? now()->format('Y-m-d'),
                'waybill_number' => strtoupper(trim($data['waybill_number'])),
                'supplier_name' => $data['supplier_name'],
                'tanker_reg' => $data['tanker_reg'] ?? null,
                'litres_delivered' => $litres,
                'unit_cost_usd' => $unitCost,
                'total_cost_usd' => $total,
            ]);

            $tank->update([
                'current_book_litres' => round((float) $tank->current_book_litres + $litres, 2),
                'cost_per_litre_usd' => $unitCost,
            ]);

            return $delivery;
        });
    }

    public function recordShift(User $user, array $data): FuelShift
    {
        return DB::transaction(function () use ($user, $data) {
            $tank = FuelTank::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['tank_id']);
            $open = (float) $data['opening_meter'];
            $close = (float) $data['closing_meter'];
            if ($close < $open) {
                throw ValidationException::withMessages(['closing_meter' => 'Closing meter cannot be less than opening meter.']);
            }
            $litresSold = round($close - $open, 2);
            $price = isset($data['unit_price_usd']) ? (float) $data['unit_price_usd'] : (float) $tank->pump_price_usd;
            $expected = round($litresSold * $price, 2);
            $cash = round((float) ($data['cash_collected_usd'] ?? 0), 2);
            $card = round((float) ($data['card_ecocash_usd'] ?? 0), 2);
            $fleet = round((float) ($data['fleet_coupons_usd'] ?? 0), 2);
            $totalCollected = round($cash + $card + $fleet, 2);
            $variance = round($totalCollected - $expected, 2);
            $shiftDate = $data['shift_date'] ?? now()->format('Y-m-d');

            $journalId = null;
            if ($this->isLiveAccountingEnabled($user->tenant_id) && $totalCollected > 0) {
                $cashAcc = ChartAccount::where('tenant_id', $user->tenant_id)->where('is_cash', true)->first()
                    ?? $this->ensureAccount($user->tenant_id, '1010', 'Cash & Bank', 'asset', true);
                $fleetRec = $this->ensureAccount($user->tenant_id, '1160', 'Corporate Fleet Fuel Receivables', 'asset', false);
                $fuelSales = $this->ensureAccount($user->tenant_id, '4140', 'Forecourt Fuel Sales', 'revenue', false);

                $lines = [];
                $cashAndCard = round($cash + $card, 2);
                if ($cashAndCard > 0) {
                    $lines[] = ['account_id' => $cashAcc->id, 'debit' => number_format($cashAndCard, 2, '.', ''), 'credit' => '0.00'];
                }
                if ($fleet > 0) {
                    $lines[] = ['account_id' => $fleetRec->id, 'debit' => number_format($fleet, 2, '.', ''), 'credit' => '0.00'];
                }
                $lines[] = ['account_id' => $fuelSales->id, 'debit' => '0.00', 'credit' => number_format($totalCollected, 2, '.', '')];

                $batch = app(AccountingLedger::class)->system($user, [
                    'book' => 'live',
                    'branch_id' => (int) ($tank->branch_id ?: Branch::where('tenant_id', $user->tenant_id)->value('id')),
                    'date' => $shiftDate,
                    'source_type' => 'fuel_shift',
                    'source_id' => 'shift-'.now()->format('YmdHis').'-'.$tank->id,
                    'reference' => strtoupper($data['pump_nozzle']).'-'.$shiftDate,
                    'description' => "Forecourt Shift ({$data['shift_name']}) — {$data['pump_nozzle']} ({$litresSold}L)",
                    'cashflow' => 'operating',
                    'lines' => $lines,
                ]);
                $journalId = $batch->id;
            }

            $shift = FuelShift::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $tank->branch_id,
                'tank_id' => $tank->id,
                'shift_date' => $shiftDate,
                'shift_name' => $data['shift_name'] ?? 'Morning',
                'pump_nozzle' => $data['pump_nozzle'],
                'attendant_name' => $data['attendant_name'],
                'opening_meter' => $open,
                'closing_meter' => $close,
                'litres_sold' => $litresSold,
                'unit_price_usd' => $price,
                'expected_sales_usd' => $expected,
                'cash_collected_usd' => $cash,
                'card_ecocash_usd' => $card,
                'fleet_coupons_usd' => $fleet,
                'variance_usd' => $variance,
                'journal_batch_id' => $journalId,
            ]);

            $tank->update([
                'current_book_litres' => max(0.0, round((float) $tank->current_book_litres - $litresSold, 2)),
            ]);

            return $shift;
        });
    }

    public function recordDip(User $user, array $data): FuelTankDip
    {
        $tank = FuelTank::where('tenant_id', $user->tenant_id)->findOrFail((int) $data['tank_id']);
        $book = (float) $tank->current_book_litres;
        $physical = round((float) $data['physical_dip_litres'], 2);
        $varLitres = round($physical - $book, 2);
        $varPct = $book > 0 ? round(($varLitres / $book) * 100, 3) : 0.0;
        $alert = abs($varPct) > 0.5; // ZERA / audit wet-stock shrinkage tolerance

        $dip = FuelTankDip::create([
            'tenant_id' => $user->tenant_id,
            'tank_id' => $tank->id,
            'dip_date' => $data['dip_date'] ?? now()->format('Y-m-d'),
            'book_litres' => $book,
            'physical_dip_litres' => $physical,
            'variance_litres' => $varLitres,
            'variance_percent' => $varPct,
            'alert_triggered' => $alert,
            'recorded_by_name' => $user->name,
            'notes' => $data['notes'] ?? null,
        ]);

        if (! empty($data['sync_book_to_dip'])) {
            $tank->update(['current_book_litres' => $physical]);
        }

        return $dip;
    }

    public function saveFleetAccount(User $user, array $data): FuelFleetAccount
    {
        $seq = FuelFleetAccount::where('tenant_id', $user->tenant_id)->count() + 1;

        return FuelFleetAccount::create([
            'tenant_id' => $user->tenant_id,
            'account_code' => 'FLT-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'company_name' => $data['company_name'],
            'contact_phone' => $data['contact_phone'] ?? null,
            'credit_limit_usd' => (float) ($data['credit_limit_usd'] ?? 5000),
            'current_balance_usd' => (float) ($data['current_balance_usd'] ?? 0),
            'allowed_vehicles' => $data['allowed_vehicles'] ?? null,
            'status' => 'active',
        ]);
    }

    private function isLiveAccountingEnabled(int $tenantId): bool
    {
        return (bool) DB::table('accounting_settings')->where('tenant_id', $tenantId)->value('live_enabled');
    }

    private function ensureAccount(int $tenantId, string $code, string $name, string $type, bool $isCash): ChartAccount
    {
        $existing = ChartAccount::where('tenant_id', $tenantId)->where('code', $code)->first();
        if ($existing) {
            return $existing;
        }

        return ChartAccount::create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'report_group' => $type,
            'is_cash' => $isCash,
            'active' => true,
        ]);
    }
}
