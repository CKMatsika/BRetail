<?php

namespace App\Services\Suite;

use App\Models\AccountingPeriod;
use App\Models\ChartAccount;
use App\Models\Company;
use App\Models\JournalBatch;
use App\Models\JournalLine;
use App\Models\ReLandlordDisbursement;
use App\Models\ReLease;
use App\Models\ReMaintenanceTicket;
use App\Models\ReProperty;
use App\Models\ReRentInvoice;
use App\Models\ReStandSale;
use App\Models\ReUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RealEstateService
{
    public function portalSlug(int $tenantId): string
    {
        $company = Company::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
        if (! $company) {
            return 'portal-'.$tenantId;
        }
        if (empty($company->mfi_portal_slug)) {
            $slug = Str::slug($company->name ?: 'property').'-'.$tenantId;
            $company->update(['mfi_portal_slug' => $slug]);

            return $slug;
        }

        return $company->mfi_portal_slug;
    }

    public function dashboard(User $u): array
    {
        $tid = $u->tenant_id;
        $slug = $this->portalSlug($tid);
        $tenantAppUrl = url("/tenant-app/{$slug}");

        $properties = ReProperty::where('tenant_id', $tid)->with('units')->orderByDesc('id')->get();
        $units = ReUnit::where('tenant_id', $tid)->orderBy('unit_code')->get();
        $leases = ReLease::where('tenant_id', $tid)->with(['property:id,name', 'unit:id,unit_code'])->orderByDesc('id')->get();
        $invoices = ReRentInvoice::where('tenant_id', $tid)->orderByDesc('id')->limit(150)->get();
        $disbursements = ReLandlordDisbursement::where('tenant_id', $tid)->orderByDesc('id')->limit(80)->get();
        $tickets = ReMaintenanceTicket::where('tenant_id', $tid)->orderByDesc('id')->limit(80)->get();
        $standSales = ReStandSale::where('tenant_id', $tid)->orderByDesc('id')->limit(80)->get();

        $totalUnits = $units->count();
        $occupiedUnits = $units->where('occupancy_status', 'occupied')->count();
        $occupancyPct = $totalUnits > 0 ? round(($occupiedUnits / $totalUnits) * 100, 1) : 0.0;
        $monthlyRoll = (float) $leases->where('status', 'active')->sum(fn ($l) => (float) $l->monthly_rent_usd + (float) $l->monthly_levy_usd);
        $rentArrears = (float) $invoices->sum(fn ($i) => max(0.0, (float) $i->total_usd - (float) $i->paid_usd));
        $trustDeposits = (float) $leases->where('status', 'active')->sum('deposit_held_usd');

        return [
            'portal_slug' => $slug,
            'tenant_app_url' => $tenantAppUrl,
            'summary' => [
                'properties_count' => $properties->count(),
                'units_count' => $totalUnits,
                'occupancy_pct' => $occupancyPct,
                'monthly_rent_roll_usd' => round($monthlyRoll, 2),
                'rent_arrears_usd' => round($rentArrears, 2),
                'trust_deposits_usd' => round($trustDeposits, 2),
                'open_tickets' => $tickets->whereIn('status', ['open', 'in_progress'])->count(),
                'stand_sales_value_usd' => round((float) $standSales->sum('sale_price_usd'), 2),
            ],
            'properties' => $properties->values(),
            'units' => $units->values(),
            'leases' => $leases->values(),
            'invoices' => $invoices->values(),
            'disbursements' => $disbursements->values(),
            'tickets' => $tickets->values(),
            'stand_sales' => $standSales->values(),
            'permissions' => [
                'can_manage' => $u->canDo('property.manage'),
            ],
        ];
    }

    public function saveProperty(User $u, array $data): ReProperty
    {
        $code = 'PROP-'.str_pad((string) (ReProperty::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);

        return ReProperty::create([
            'tenant_id' => $u->tenant_id,
            'property_code' => $code,
            'name' => $data['name'],
            'property_type' => $data['property_type'] ?? 'commercial',
            'address' => $data['address'] ?? null,
            'landlord_name' => $data['landlord_name'] ?? null,
            'landlord_bank_details' => $data['landlord_bank_details'] ?? null,
            'commission_percent' => (float) ($data['commission_percent'] ?? 10.0),
            'total_gla_sqm' => (float) ($data['total_gla_sqm'] ?? 0),
            'market_valuation_usd' => (float) ($data['market_valuation_usd'] ?? 0),
            'municipal_account' => $data['municipal_account'] ?? null,
        ]);
    }

    public function saveUnit(User $u, array $data): ReUnit
    {
        $prop = ReProperty::where('tenant_id', $u->tenant_id)->findOrFail((int) $data['property_id']);

        return ReUnit::create([
            'tenant_id' => $u->tenant_id,
            'property_id' => $prop->id,
            'unit_code' => $data['unit_code'],
            'unit_type' => $data['unit_type'] ?? 'shop_office',
            'area_sqm' => (float) ($data['area_sqm'] ?? 0),
            'monthly_rent_usd' => (float) ($data['monthly_rent_usd'] ?? 0),
            'monthly_levy_usd' => (float) ($data['monthly_levy_usd'] ?? 0),
            'zesa_meter' => $data['zesa_meter'] ?? null,
            'occupancy_status' => 'vacant',
        ]);
    }

    public function createLease(User $u, array $data): ReLease
    {
        $unit = ReUnit::where('tenant_id', $u->tenant_id)->findOrFail((int) $data['unit_id']);
        $code = 'LSE-'.date('Y').'-'.str_pad((string) (ReLease::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);
        $pin = trim((string) ($data['portal_pin'] ?? '1234'));

        $lease = ReLease::create([
            'tenant_id' => $u->tenant_id,
            'property_id' => $unit->property_id,
            'unit_id' => $unit->id,
            'lease_number' => $code,
            'tenant_name' => $data['tenant_name'],
            'tenant_phone' => trim($data['tenant_phone']),
            'tenant_email' => $data['tenant_email'] ?? null,
            'portal_pin_hash' => Hash::make($pin),
            'portal_token' => 'tnt_'.Str::random(36),
            'start_date' => $data['start_date'] ?? now()->toDateString(),
            'end_date' => $data['end_date'] ?? now()->addYear()->toDateString(),
            'monthly_rent_usd' => (float) ($data['monthly_rent_usd'] ?? $unit->monthly_rent_usd),
            'monthly_levy_usd' => (float) ($data['monthly_levy_usd'] ?? $unit->monthly_levy_usd),
            'deposit_held_usd' => (float) ($data['deposit_held_usd'] ?? 0),
            'escalation_percent' => (float) ($data['escalation_percent'] ?? 5.0),
            'status' => 'active',
        ]);

        $unit->update(['occupancy_status' => 'occupied']);

        return $lease;
    }

    public function generateRentRoll(User $u, string $billingMonth): array
    {
        $leases = ReLease::where('tenant_id', $u->tenant_id)->where('status', 'active')->get();
        $created = [];

        foreach ($leases as $lease) {
            $exists = ReRentInvoice::where('tenant_id', $u->tenant_id)
                ->where('lease_id', $lease->id)
                ->where('billing_month', $billingMonth)
                ->exists();
            if ($exists) {
                continue;
            }

            $total = round((float) $lease->monthly_rent_usd + (float) $lease->monthly_levy_usd, 2);
            $invNum = 'RNT-'.str_replace('-', '', $billingMonth).'-'.str_pad((string) (ReRentInvoice::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);

            $journalNo = $this->postGl($u, 're_rent_invoice', "Rent Invoice {$invNum} ({$lease->tenant_name} · {$billingMonth})", $total, 'asset', 'income');

            $created[] = ReRentInvoice::create([
                'tenant_id' => $u->tenant_id,
                'lease_id' => $lease->id,
                'property_id' => $lease->property_id,
                'invoice_number' => $invNum,
                'billing_month' => $billingMonth,
                'due_date' => $billingMonth.'-05',
                'rent_amount_usd' => (float) $lease->monthly_rent_usd,
                'levy_amount_usd' => (float) $lease->monthly_levy_usd,
                'total_usd' => $total,
                'paid_usd' => 0,
                'status' => 'unpaid',
                'journal_number' => $journalNo,
            ]);
        }

        return ['generated_count' => count($created), 'invoices' => $created];
    }

    public function recordRentPayment(?User $u, int $tenantId, int $invoiceId, float $amountUsd, string $ref = 'BANK-EFT'): ReRentInvoice
    {
        $inv = ReRentInvoice::withoutGlobalScopes()->where('tenant_id', $tenantId)->findOrFail($invoiceId);
        $newPaid = round((float) $inv->paid_usd + $amountUsd, 2);
        $status = $newPaid >= (float) $inv->total_usd ? 'paid' : 'partial';

        $inv->update([
            'paid_usd' => $newPaid,
            'payment_ref' => $ref,
            'status' => $status,
        ]);

        if ($u) {
            $this->postGl($u, 're_rent_receipt', "Rent Receipt {$inv->invoice_number} ({$ref})", $amountUsd, 'cash', 'asset');
        }

        return $inv->fresh();
    }

    public function generateLandlordDisbursement(User $u, int $propertyId, string $periodMonth): ReLandlordDisbursement
    {
        $prop = ReProperty::where('tenant_id', $u->tenant_id)->findOrFail($propertyId);
        $gross = round((float) ReRentInvoice::where('tenant_id', $u->tenant_id)
            ->where('property_id', $prop->id)
            ->where('billing_month', $periodMonth)
            ->sum('paid_usd'), 2);

        $comm = round($gross * ((float) $prop->commission_percent / 100), 2);
        $commVat = round($comm * 0.15, 2);
        $maint = round((float) ReMaintenanceTicket::where('tenant_id', $u->tenant_id)
            ->where('property_id', $prop->id)
            ->where('charge_to', 'landlord')
            ->where('status', 'resolved')
            ->sum('cost_usd'), 2);
        $netPayout = max(0.0, round($gross - $comm - $commVat - $maint, 2));

        $stmtNo = 'EACZ-'.str_replace('-', '', $periodMonth).'-'.str_pad((string) (ReLandlordDisbursement::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);
        $journalNo = $comm > 0 ? $this->postGl($u, 're_eacz_commission', "EACZ Agency Commission {$stmtNo} ({$prop->name})", $comm, 'cash', 'income') : null;

        return ReLandlordDisbursement::create([
            'tenant_id' => $u->tenant_id,
            'property_id' => $prop->id,
            'statement_number' => $stmtNo,
            'period_month' => $periodMonth,
            'gross_rent_collected_usd' => $gross,
            'agency_commission_usd' => $comm,
            'commission_vat_usd' => $commVat,
            'maintenance_deductions_usd' => $maint,
            'net_landlord_payout_usd' => $netPayout,
            'status' => 'approved',
            'journal_number' => $journalNo,
        ]);
    }

    public function saveTicket(int $tenantId, array $data): ReMaintenanceTicket
    {
        $code = 'MNT-'.str_pad((string) (ReMaintenanceTicket::withoutGlobalScopes()->where('tenant_id', $tenantId)->count() + 1), 4, '0', STR_PAD_LEFT);

        return ReMaintenanceTicket::create([
            'tenant_id' => $tenantId,
            'property_id' => (int) $data['property_id'],
            'lease_id' => ! empty($data['lease_id']) ? (int) $data['lease_id'] : null,
            'ticket_number' => $code,
            'reported_by' => $data['reported_by'] ?? 'Tenant',
            'category' => $data['category'] ?? 'plumbing',
            'description' => $data['description'],
            'charge_to' => $data['charge_to'] ?? 'landlord',
            'cost_usd' => (float) ($data['cost_usd'] ?? 0),
            'status' => $data['status'] ?? 'open',
        ]);
    }

    public function saveStandSale(User $u, array $data): ReStandSale
    {
        $code = 'STD-'.date('Y').'-'.str_pad((string) (ReStandSale::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);

        return ReStandSale::create([
            'tenant_id' => $u->tenant_id,
            'property_id' => (int) $data['property_id'],
            'sale_number' => $code,
            'stand_or_unit_ref' => $data['stand_or_unit_ref'],
            'area_sqm' => (float) ($data['area_sqm'] ?? 0),
            'buyer_name' => $data['buyer_name'],
            'buyer_phone' => $data['buyer_phone'] ?? null,
            'sale_price_usd' => (float) $data['sale_price_usd'],
            'deposit_paid_usd' => (float) ($data['deposit_paid_usd'] ?? 0),
            'instalments_paid_usd' => (float) ($data['instalments_paid_usd'] ?? 0),
            'tenure_months' => (int) ($data['tenure_months'] ?? 24),
            'title_stage' => $data['title_stage'] ?? 'agreement_of_sale',
        ]);
    }

    private function postGl(User $u, string $sourceType, string $desc, float $amount, string $drKind, string $crKind): ?string
    {
        if ($amount <= 0) {
            return null;
        }
        $periodId = (int) AccountingPeriod::where('tenant_id', $u->tenant_id)->where('locked', false)->orderByDesc('id')->value('id');
        if ($periodId <= 0) {
            return null;
        }
        $accounts = ChartAccount::where('tenant_id', $u->tenant_id)->get();
        $drAcc = $drKind === 'cash' ? $accounts->firstWhere('is_cash', true) : $accounts->firstWhere('type', $drKind);
        $crAcc = $accounts->firstWhere('type', $crKind);
        if (! $drAcc || ! $crAcc || $drAcc->id === $crAcc->id) {
            return null;
        }

        $branchId = (int) DB::table('branches')->where('tenant_id', $u->tenant_id)->value('id');
        $seq = (int) (JournalBatch::where('tenant_id', $u->tenant_id)->max('sequence') ?? 0) + 1;
        $srcId = $sourceType.'-'.Str::uuid();

        $batch = JournalBatch::create([
            'tenant_id' => $u->tenant_id,
            'branch_id' => $branchId,
            'period_id' => $periodId,
            'actor_id' => $u->id,
            'sequence' => $seq,
            'book' => 'live',
            'currency' => 'USD',
            'number' => 'RE-'.date('Y').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'date' => now()->toDateString(),
            'status' => 'posted',
            'source_type' => $sourceType,
            'source_id' => $srcId,
            'payload_hash' => hash('sha256', $srcId),
            'reference' => strtoupper($sourceType),
            'description' => $desc,
            'cashflow' => $drKind === 'cash' ? 'operating' : 'none',
            'created_at' => now(),
            'posted_at' => now(),
        ]);

        JournalLine::create(['tenant_id' => $u->tenant_id, 'batch_id' => $batch->id, 'account_id' => $drAcc->id, 'debit' => $amount, 'credit' => 0]);
        JournalLine::create(['tenant_id' => $u->tenant_id, 'batch_id' => $batch->id, 'account_id' => $crAcc->id, 'debit' => 0, 'credit' => $amount]);

        return $batch->number;
    }
}
