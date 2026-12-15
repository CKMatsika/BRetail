<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\Suite\MicrofinanceService;
use Illuminate\Http\Request;

class MicrofinanceController
{
    public function __construct(private readonly MicrofinanceService $service) {}

    public function lendingData(Request $r)
    {
        abort_unless($r->user()->canDo('mfi.view'), 403);

        return response()->json($this->service->lendingDashboard($r->user(), $r->integer('branch_id') ?: null));
    }

    public function portfolioData(Request $r)
    {
        abort_unless($r->user()->canDo('mfi.view'), 403);

        return response()->json($this->service->portfolioDashboard($r->user(), $r->integer('branch_id') ?: null));
    }

    public function saveProduct(Request $r, ?int $id = null)
    {
        abort_unless($r->user()->canDo('mfi.manage'), 403);
        $data = $r->validate([
            'code' => 'required|string|max:32',
            'name' => 'required|string|max:160',
            'category' => 'nullable|string|max:32',
            'currency' => 'nullable|string|max:10',
            'interest_method' => 'nullable|in:flat,reducing_balance',
            'interest_rate_monthly' => 'required|numeric|min:0|max:100',
            'establishment_fee_percent' => 'nullable|numeric|min:0|max:50',
            'insurance_fee_percent' => 'nullable|numeric|min:0|max:20',
            'penalty_rate_monthly' => 'nullable|numeric|min:0|max:50',
            'min_amount' => 'nullable|numeric|min:1',
            'max_amount' => 'nullable|numeric|min:1',
            'min_tenure_months' => 'nullable|integer|min:1|max:120',
            'max_tenure_months' => 'nullable|integer|min:1|max:120',
            'max_dti_percent' => 'nullable|numeric|min:1|max:100',
            'requires_collateral' => 'nullable|boolean',
            'active' => 'nullable|boolean',
        ]);

        $product = $this->service->saveProduct($r->user(), $data, $id);

        return response()->json([
            'product' => $product,
            'dashboard' => $this->service->lendingDashboard($r->user()),
        ], $id ? 200 : 201);
    }

    public function saveBorrower(Request $r, ?int $id = null)
    {
        abort_unless($r->user()->canDo('mfi.originate'), 403);
        $data = $r->validate([
            'branch_id' => 'nullable|integer',
            'full_name' => 'required|string|max:160',
            'gender' => 'nullable|in:male,female,corporate,unspecified',
            'national_id' => 'required|string|max:64',
            'phone' => 'required|string|max:40',
            'email' => 'nullable|email|max:160',
            'borrower_type' => 'nullable|string|max:32',
            'ec_number' => 'nullable|string|max:40',
            'employer_name' => 'nullable|string|max:160',
            'sector' => 'nullable|string|max:40',
            'monthly_net_income' => 'nullable|numeric|min:0',
            'payout_channel' => 'nullable|string|max:32',
            'payout_account' => 'nullable|string|max:120',
            'next_of_kin_name' => 'nullable|string|max:120',
            'next_of_kin_phone' => 'nullable|string|max:40',
            'kyc_status' => 'nullable|in:pending,verified,flagged_pep,rejected',
            'is_pep' => 'nullable|boolean',
            'managed_document_id' => 'nullable|integer',
            'address' => 'nullable|string|max:500',
        ]);

        $borrower = $this->service->saveBorrower($r->user(), $data, $id);

        return response()->json([
            'borrower' => $borrower,
            'dashboard' => $this->service->lendingDashboard($r->user()),
        ], $id ? 200 : 201);
    }

    public function createLoan(Request $r)
    {
        abort_unless($r->user()->canDo('mfi.originate'), 403);
        $data = $r->validate([
            'branch_id' => 'nullable|integer',
            'borrower_id' => 'required|integer',
            'product_id' => 'required|integer',
            'principal_amount' => 'required|numeric|min:1',
            'tenure_months' => 'required|integer|min:1|max:120',
            'interest_method' => 'nullable|in:flat,reducing_balance',
            'interest_rate_monthly' => 'nullable|numeric|min:0|max:100',
            'application_date' => 'nullable|date',
            'first_repayment_date' => 'nullable|date',
            'purpose' => 'nullable|string|max:1000',
            'override_dti' => 'nullable|boolean',
        ]);

        $loan = $this->service->createLoan($r->user(), $data);

        return response()->json([
            'loan' => $loan,
            'dashboard' => $this->service->lendingDashboard($r->user()),
        ], 201);
    }

    public function approveLoan(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('mfi.approve'), 403);
        $data = $r->validate([
            'decision' => 'required|in:approved,rejected',
            'notes' => 'nullable|string|max:1000',
        ]);

        $loan = $this->service->approveLoan($r->user(), $id, $data['decision'], $data['notes'] ?? null);

        return response()->json([
            'loan' => $loan,
            'dashboard' => $this->service->lendingDashboard($r->user()),
        ]);
    }

    public function disburseLoan(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('mfi.approve'), 403);
        $data = $r->validate([
            'disbursement_date' => 'nullable|date',
            'disbursement_channel' => 'nullable|string|max:32',
            'disbursement_reference' => 'nullable|string|max:80',
        ]);

        $loan = $this->service->disburseLoan($r->user(), $id, $data);

        return response()->json([
            'loan' => $loan,
            'dashboard' => $this->service->lendingDashboard($r->user()),
        ]);
    }

    public function recordRepayment(Request $r)
    {
        abort_unless($r->user()->canDo('mfi.originate'), 403);
        $data = $r->validate([
            'loan_id' => 'required|integer',
            'payment_date' => 'nullable|date',
            'amount' => 'required|numeric|min:0.01',
            'channel' => 'nullable|string|max:32',
            'reference' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:1000',
        ]);

        $repayment = $this->service->recordRepayment($r->user(), $data);

        return response()->json([
            'repayment' => $repayment,
            'dashboard' => $this->service->lendingDashboard($r->user()),
        ], 201);
    }

    public function processSsbBatch(Request $r)
    {
        abort_unless($r->user()->canDo('mfi.manage'), 403);
        $data = $r->validate([
            'batch_code' => 'required|string|max:40',
            'payment_date' => 'nullable|date',
            'channel' => 'nullable|string|max:32',
            'items' => 'required|array|min:1',
            'items.*.ec_number' => 'nullable|string|max:40',
            'items.*.loan_number' => 'nullable|string|max:40',
            'items.*.amount' => 'required|numeric|min:0.01',
        ]);

        $result = $this->service->processSsbBatch($r->user(), $data);

        return response()->json([
            'batch' => $result,
            'dashboard' => $this->service->lendingDashboard($r->user()),
        ], 201);
    }

    public function saveCollateral(Request $r)
    {
        abort_unless($r->user()->canDo('mfi.originate'), 403);
        $data = $r->validate([
            'loan_id' => 'required|integer',
            'collateral_type' => 'required|string|max:40',
            'description' => 'required|string|max:255',
            'identifier' => 'nullable|string|max:120',
            'forced_sale_value' => 'required|numeric|min:0',
            'market_value' => 'nullable|numeric|min:0',
            'custody_status' => 'nullable|string|max:28',
            'notes' => 'nullable|string|max:1000',
        ]);

        $collateral = $this->service->saveCollateral($r->user(), $data);

        return response()->json([
            'collateral' => $collateral,
            'dashboard' => $this->service->lendingDashboard($r->user()),
        ], 201);
    }

    public function postRbzProvision(Request $r)
    {
        abort_unless($r->user()->canDo('mfi.manage'), 403);
        $result = $this->service->postRbzProvision($r->user());

        return response()->json([
            'result' => $result,
            'dashboard' => $this->service->portfolioDashboard($r->user()),
        ]);
    }

    public function rbzReturnView(Request $r)
    {
        abort_unless($r->user()->canDo('mfi.view'), 403);
        $portfolio = $this->service->portfolioDashboard($r->user(), $r->integer('branch_id') ?: null);
        $company = Company::where('tenant_id', $r->user()->tenant_id)->first();

        return view('microfinance.rbz-return', [
            'company' => $company,
            'portfolio' => $portfolio,
            'generatedAt' => now()->format('d M Y H:i'),
        ]);
    }
}
