<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Company;
use App\Models\MfiBorrower;
use App\Models\MfiLoan;
use App\Models\MfiLoanProduct;
use App\Models\MfiLoanSchedule;
use App\Models\MfiRepayment;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\Suite\MicrofinanceService;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MfiBorrowerPortalController
{
    public function __construct(private readonly MicrofinanceService $service) {}

    private function resolveMfiCompany(string $slug): Company
    {
        $company = Company::withoutGlobalScopes()
            ->where('mfi_portal_slug', $slug)
            ->firstOrFail();

        $enabled = TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('key', 'microfinance_lending')
            ->where('enabled', true)
            ->exists();

        abort_unless($enabled, 404, 'Microfinance Borrower App is not enabled for this organisation.');

        app(TenantContext::class)->id = $company->tenant_id;

        return $company;
    }

    private function systemUser(int $tenantId): User
    {
        return User::where('tenant_id', $tenantId)
            ->where('active', true)
            ->orderBy('id')
            ->firstOrFail();
    }

    private function authenticateBorrower(Request $r, int $tenantId): MfiBorrower
    {
        $token = trim((string) ($r->header('X-Borrower-Token') ?: $r->query('token', '')));
        abort_if($token === '', 401, 'Please sign in with your Phone / National ID and PIN.');

        $borrower = MfiBorrower::where('tenant_id', $tenantId)
            ->where('portal_token', $token)
            ->first();

        abort_unless($borrower !== null, 401, 'Session expired. Please sign in again.');

        return $borrower;
    }

    public function show(string $slug)
    {
        $company = $this->resolveMfiCompany($slug);
        $products = MfiLoanProduct::where('tenant_id', $company->tenant_id)
            ->where('active', true)
            ->orderBy('id')
            ->get();
        $branches = Branch::where('tenant_id', $company->tenant_id)
            ->where('active', true)
            ->get(['id', 'name', 'code']);

        return view('microfinance.borrower-app', [
            'company' => $company,
            'slug' => $slug,
            'products' => $products,
            'branches' => $branches,
        ]);
    }

    public function manifest(string $slug)
    {
        $company = $this->resolveMfiCompany($slug);

        return response()->json([
            'name' => $company->name.' — Client Loan App',
            'short_name' => Str::limit($company->name, 16, ''),
            'start_url' => '/mfi-app/'.$slug,
            'scope' => '/mfi-app/'.$slug,
            'display' => 'standalone',
            'background_color' => '#0a2e25',
            'theme_color' => '#0d5c46',
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ])->header('Content-Type', 'application/manifest+json');
    }

    public function apply(Request $r, string $slug)
    {
        $company = $this->resolveMfiCompany($slug);
        $data = $r->validate([
            'branch_id' => 'nullable|integer',
            'full_name' => 'required|string|max:160',
            'national_id' => 'required|string|max:64',
            'phone' => 'required|string|max:40',
            'pin' => 'required|string|min:4|max:6',
            'gender' => 'nullable|in:male,female,corporate,unspecified',
            'ec_number' => 'nullable|string|max:40',
            'employer_name' => 'nullable|string|max:160',
            'monthly_net_income' => 'nullable|numeric|min:0',
            'payout_channel' => 'nullable|string|max:32',
            'payout_account' => 'nullable|string|max:120',
            'product_id' => 'required|integer',
            'principal_amount' => 'required|numeric|min:1',
            'tenure_months' => 'required|integer|min:1|max:120',
            'purpose' => 'nullable|string|max:500',
        ]);

        $sysUser = $this->systemUser($company->tenant_id);
        $borrower = MfiBorrower::where('tenant_id', $company->tenant_id)
            ->where(function ($q) use ($data) {
                $q->where('national_id', trim($data['national_id']))
                    ->orWhere('phone', trim($data['phone']));
            })
            ->first();

        if (! $borrower) {
            $borrower = $this->service->saveBorrower($sysUser, [
                'branch_id' => $data['branch_id'] ?? null,
                'full_name' => $data['full_name'],
                'gender' => $data['gender'] ?? 'unspecified',
                'national_id' => $data['national_id'],
                'phone' => $data['phone'],
                'ec_number' => $data['ec_number'] ?? null,
                'employer_name' => $data['employer_name'] ?? null,
                'monthly_net_income' => $data['monthly_net_income'] ?? 0,
                'payout_channel' => $data['payout_channel'] ?? 'ecocash',
                'payout_account' => $data['payout_account'] ?? $data['phone'],
                'kyc_status' => 'pending',
            ]);
        }

        $token = Str::random(60);
        $borrower->update([
            'portal_pin_hash' => Hash::make($data['pin']),
            'portal_token' => $token,
        ]);

        $loan = $this->service->createLoan($sysUser, [
            'branch_id' => $data['branch_id'] ?? $borrower->branch_id,
            'borrower_id' => $borrower->id,
            'product_id' => $data['product_id'],
            'principal_amount' => $data['principal_amount'],
            'tenure_months' => $data['tenure_months'],
            'purpose' => $data['purpose'] ?? 'Mobile App Self-Application',
            'override_dti' => true, // Flagged for Credit Committee review
        ]);

        return response()->json([
            'token' => $token,
            'borrower' => $borrower->only('id', 'borrower_code', 'full_name', 'phone', 'national_id', 'kyc_status'),
            'loan' => $loan,
            'message' => "Application {$loan->loan_number} submitted! Track approval status right here.",
        ], 201);
    }

    public function login(Request $r, string $slug)
    {
        $company = $this->resolveMfiCompany($slug);
        $data = $r->validate([
            'identifier' => 'required|string|max:80',
            'pin' => 'required|string|min:4|max:6',
        ]);

        $id = trim($data['identifier']);
        $borrower = MfiBorrower::where('tenant_id', $company->tenant_id)
            ->where(function ($q) use ($id) {
                $q->where('phone', $id)
                    ->orWhere('national_id', $id)
                    ->orWhere('borrower_code', strtoupper($id));
            })
            ->first();

        if (! $borrower || ! $borrower->portal_pin_hash || ! Hash::check($data['pin'], $borrower->portal_pin_hash)) {
            return response()->json(['message' => 'Invalid Phone / National ID or PIN.'], 422);
        }

        $token = Str::random(60);
        $borrower->update(['portal_token' => $token]);

        return response()->json([
            'token' => $token,
            'borrower' => $borrower->only('id', 'borrower_code', 'full_name', 'phone', 'national_id', 'kyc_status'),
        ]);
    }

    public function me(Request $r, string $slug)
    {
        $company = $this->resolveMfiCompany($slug);
        $borrower = $this->authenticateBorrower($r, $company->tenant_id);

        $loans = MfiLoan::where('tenant_id', $company->tenant_id)
            ->where('borrower_id', $borrower->id)
            ->orderByDesc('id')
            ->get();

        $loanIds = $loans->pluck('id')->all();
        $schedules = empty($loanIds)
            ? collect()
            : MfiLoanSchedule::where('tenant_id', $company->tenant_id)
                ->whereIn('loan_id', $loanIds)
                ->orderBy('instalment_no')
                ->get()
                ->groupBy('loan_id');

        $repayments = empty($loanIds)
            ? collect()
            : MfiRepayment::where('tenant_id', $company->tenant_id)
                ->whereIn('loan_id', $loanIds)
                ->orderByDesc('id')
                ->limit(50)
                ->get();

        return response()->json([
            'borrower' => $borrower->only('id', 'borrower_code', 'full_name', 'phone', 'national_id', 'ec_number', 'kyc_status'),
            'loans' => $loans->map(function (MfiLoan $l) use ($schedules) {
                $sched = $schedules->get($l->id, collect());
                $nextDue = $sched->firstWhere('status', '!=', 'paid');

                return [
                    'id' => $l->id,
                    'loan_number' => $l->loan_number,
                    'currency' => $l->currency,
                    'principal_amount' => (float) $l->principal_amount,
                    'total_repayable' => (float) $l->total_repayable,
                    'monthly_instalment' => (float) $l->monthly_instalment,
                    'outstanding_balance' => (float) $l->outstanding_balance,
                    'status' => $l->status,
                    'application_date' => $l->application_date?->format('Y-m-d'),
                    'disbursement_date' => $l->disbursement_date?->format('Y-m-d'),
                    'next_due_date' => $nextDue?->due_date?->format('Y-m-d'),
                    'next_due_amount' => $nextDue ? (float) $nextDue->total_due : 0.0,
                    'schedule' => $sched->map(fn (MfiLoanSchedule $s) => [
                        'instalment_no' => $s->instalment_no,
                        'due_date' => $s->due_date?->format('Y-m-d'),
                        'total_due' => (float) $s->total_due,
                        'status' => $s->status,
                    ])->values(),
                ];
            })->values(),
            'repayments' => $repayments->map(fn (MfiRepayment $p) => [
                'receipt_number' => $p->receipt_number,
                'payment_date' => $p->payment_date?->format('Y-m-d'),
                'currency' => $p->currency,
                'amount' => (float) $p->amount,
                'channel' => $p->channel,
                'reference' => $p->reference,
            ])->values(),
        ]);
    }

    public function repay(Request $r, string $slug)
    {
        $company = $this->resolveMfiCompany($slug);
        $borrower = $this->authenticateBorrower($r, $company->tenant_id);

        $data = $r->validate([
            'loan_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.5',
            'channel' => 'required|in:ecocash,innbucks,bank_transfer',
            'reference' => 'required|string|max:80',
        ]);

        $loan = MfiLoan::where('tenant_id', $company->tenant_id)
            ->where('borrower_id', $borrower->id)
            ->findOrFail((int) $data['loan_id']);

        $sysUser = $this->systemUser($company->tenant_id);
        $repayment = $this->service->recordRepayment($sysUser, [
            'loan_id' => $loan->id,
            'payment_date' => now()->format('Y-m-d'),
            'amount' => $data['amount'],
            'channel' => $data['channel'],
            'reference' => $data['reference'],
            'notes' => 'Client Mobile App Repayment',
        ]);

        return response()->json([
            'repayment' => $repayment,
            'message' => "Payment {$repayment->receipt_number} received! Your balance has been updated.",
        ], 201);
    }
}
