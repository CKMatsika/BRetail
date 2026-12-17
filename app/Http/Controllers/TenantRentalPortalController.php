<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\ReLease;
use App\Models\ReMaintenanceTicket;
use App\Models\ReRentInvoice;
use App\Models\TenantModule;
use App\Services\Suite\RealEstateService;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TenantRentalPortalController
{
    public function __construct(private readonly RealEstateService $service) {}

    private function resolveCompany(string $slug): Company
    {
        $company = Company::withoutGlobalScopes()
            ->where('mfi_portal_slug', $slug)
            ->firstOrFail();

        $enabled = TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('key', 'real_estate_property')
            ->where('enabled', true)
            ->exists();

        abort_unless($enabled, 404, 'Tenant Rental App is not enabled for this organisation.');
        app(TenantContext::class)->id = $company->tenant_id;

        return $company;
    }

    private function authenticateTenant(Request $r, int $tenantId): ReLease
    {
        $token = trim((string) ($r->header('X-Tenant-Token') ?: $r->query('token', '')));
        abort_if($token === '', 401, 'Please sign in with your Phone and PIN.');

        $lease = ReLease::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('portal_token', $token)
            ->with(['property:id,name,address', 'unit:id,unit_code,zesa_meter'])
            ->first();

        abort_unless($lease !== null, 401, 'Session expired. Please sign in again.');

        return $lease;
    }

    public function show(string $slug)
    {
        $company = $this->resolveCompany($slug);

        return view('real-estate.tenant-app', [
            'company' => $company,
            'slug' => $slug,
        ]);
    }

    public function manifest(string $slug)
    {
        $company = $this->resolveCompany($slug);

        return response()->json([
            'name' => "{$company->name} Tenant Portal",
            'short_name' => 'Tenant App',
            'start_url' => "/tenant-app/{$slug}",
            'display' => 'standalone',
            'background_color' => '#f8faf9',
            'theme_color' => '#0d5c46',
            'icons' => [
                ['src' => '/icons/betterlink-one-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
            ],
        ]);
    }

    public function login(Request $r, string $slug)
    {
        $company = $this->resolveCompany($slug);
        $data = $r->validate([
            'phone' => 'required|string|max:40',
            'pin' => 'required|string|min:4|max:6',
        ]);

        $lease = ReLease::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('tenant_phone', trim($data['phone']))
            ->orderByDesc('id')
            ->first();

        if (! $lease || ! $lease->portal_pin_hash || ! Hash::check($data['pin'], $lease->portal_pin_hash)) {
            return response()->json(['message' => 'Invalid phone number or PIN.'], 422);
        }

        $token = 'tnt_'.Str::random(40);
        $lease->update(['portal_token' => $token]);

        return response()->json([
            'token' => $token,
            'tenant_name' => $lease->tenant_name,
            'lease_number' => $lease->lease_number,
        ]);
    }

    public function me(Request $r, string $slug)
    {
        $company = $this->resolveCompany($slug);
        $lease = $this->authenticateTenant($r, $company->tenant_id);

        $invoices = ReRentInvoice::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('lease_id', $lease->id)
            ->orderByDesc('id')
            ->get();

        $tickets = ReMaintenanceTicket::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('lease_id', $lease->id)
            ->orderByDesc('id')
            ->get();

        $totalBilled = (float) $invoices->sum('total_usd');
        $totalPaid = (float) $invoices->sum('paid_usd');
        $balanceDue = round(max(0.0, $totalBilled - $totalPaid), 2);

        return response()->json([
            'lease' => $lease,
            'balance_due_usd' => $balanceDue,
            'total_paid_usd' => round($totalPaid, 2),
            'invoices' => $invoices->values(),
            'receipts' => $invoices->filter(fn ($i) => (float) $i->paid_usd > 0)->values(),
            'tickets' => $tickets->values(),
        ]);
    }

    public function pay(Request $r, string $slug)
    {
        $company = $this->resolveCompany($slug);
        $lease = $this->authenticateTenant($r, $company->tenant_id);
        $data = $r->validate([
            'invoice_id' => 'required|integer',
            'amount_usd' => 'required|numeric|min:0.01',
            'payment_ref' => 'nullable|string|max:100',
        ]);

        $inv = ReRentInvoice::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('lease_id', $lease->id)
            ->findOrFail((int) $data['invoice_id']);

        $updated = $this->service->recordRentPayment(
            null,
            $company->tenant_id,
            $inv->id,
            (float) $data['amount_usd'],
            $data['payment_ref'] ?: 'ECOCASH-TENANT-APP'
        );

        return response()->json([
            'message' => 'Payment recorded! Your receipt is now available.',
            'invoice' => $updated,
        ]);
    }

    public function createTicket(Request $r, string $slug)
    {
        $company = $this->resolveCompany($slug);
        $lease = $this->authenticateTenant($r, $company->tenant_id);
        $data = $r->validate([
            'category' => 'nullable|string|max:40',
            'description' => 'required|string|max:500',
        ]);

        $ticket = $this->service->saveTicket($company->tenant_id, [
            'property_id' => $lease->property_id,
            'lease_id' => $lease->id,
            'reported_by' => $lease->tenant_name,
            'category' => $data['category'] ?? 'plumbing',
            'description' => $data['description'],
            'charge_to' => 'landlord',
            'status' => 'open',
        ]);

        return response()->json([
            'message' => 'Maintenance request submitted to property management!',
            'ticket' => $ticket,
        ], 201);
    }
}
