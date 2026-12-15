<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\VatWorkingFile;
use App\Services\Suite\StatutoriesService;
use Illuminate\Http\Request;

class StatutoriesController
{
    public function data(Request $request, StatutoriesService $service)
    {
        $year = $request->integer('tax_year') ?: (int) now()->year;

        return response()->json($service->dashboard($request->user(), $year));
    }

    public function updateProfile(Request $request, StatutoriesService $service)
    {
        $data = $request->validate([
            'sector' => 'sometimes|string|max:40',
            'tin_number' => 'nullable|string|max:60',
            'vat_number' => 'nullable|string|max:60',
            'bp_number' => 'nullable|string|max:60',
            'nssa_number' => 'nullable|string|max:60',
            'zimdef_number' => 'nullable|string|max:60',
            'sdf_number' => 'nullable|string|max:60',
            'nec_name' => 'nullable|string|max:120',
            'vat_registered' => 'sometimes|boolean',
            'vat_category' => 'sometimes|string|max:24',
            'vat_rate' => 'sometimes|numeric|min:0|max:50',
            'corporate_tax_rate' => 'sometimes|numeric|min:0|max:60',
            'aids_levy_rate' => 'sometimes|numeric|min:0|max:20',
            'zimdef_rate' => 'sometimes|numeric|min:0|max:10',
            'sdf_rate' => 'sometimes|numeric|min:0|max:10',
            'wcif_rate' => 'sometimes|numeric|min:0|max:20',
            'nec_rate' => 'sometimes|numeric|min:0|max:20',
            'pmv_cost_cap' => 'sometimes|numeric|min:0',
            'fiscal_year_start_month' => 'sometimes|integer|min:1|max:12',
        ]);

        $profile = $service->updateProfile($request->user(), $data);

        return response()->json(['profile' => $profile, 'message' => 'Statutory profile updated.']);
    }

    public function createVatWorkingFile(Request $request, StatutoriesService $service)
    {
        $data = $request->validate([
            'period_label' => 'nullable|string|max:30',
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'currency' => 'nullable|string|max:8',
            'vat_rate' => 'nullable|numeric|min:0|max:50',
            'import_vat' => 'nullable|numeric|min:0',
            'exempt_sales' => 'nullable|numeric|min:0',
            'adjustments' => 'nullable|array',
            'notes' => 'nullable|string|max:2000',
        ]);

        $file = $service->createVatWorkingFile($request->user(), $data);

        return response()->json(['working_file' => $file, 'message' => 'VAT working file created from live transactions.'], 201);
    }

    public function updateVatWorkingFile(Request $request, int $id, StatutoriesService $service)
    {
        $data = $request->validate([
            'status' => 'sometimes|in:draft,in_review,finalized,submitted,paid',
            'vat_rate' => 'sometimes|numeric|min:0|max:50',
            'import_vat' => 'sometimes|numeric|min:0',
            'exempt_sales' => 'sometimes|numeric|min:0',
            'transactions_snapshot' => 'sometimes|array',
            'adjustments' => 'sometimes|array',
            'refresh_transactions' => 'sometimes|boolean',
            'zimra_receipt_number' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:2000',
        ]);

        $file = $service->updateVatWorkingFile($request->user(), $id, $data);

        return response()->json(['working_file' => $file, 'message' => 'VAT working file updated.']);
    }

    public function vatAiOpinion(Request $request, int $id, StatutoriesService $service)
    {
        $file = $service->generateVatAiOpinion($request->user(), $id);

        return response()->json(['working_file' => $file, 'message' => 'AI statutory & cashflow opinion generated.']);
    }

    public function vatReturnView(Request $request, int $id, StatutoriesService $service)
    {
        abort_unless($request->user()->canDo('statutories.view'), 403);
        $file = VatWorkingFile::where('tenant_id', $request->user()->tenant_id)->findOrFail($id);
        $profile = $service->getOrCreateProfile($request->user());
        $company = Company::where('tenant_id', $request->user()->tenant_id)->first();

        return view('statutories.vat7-return', [
            'file' => $file,
            'profile' => $profile,
            'company' => $company,
        ]);
    }

    public function generatePayroll(Request $request, StatutoriesService $service)
    {
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $filings = $service->generatePayrollStatutories($request->user(), $data['month']);

        return response()->json(['filings' => $filings, 'message' => "Payroll statutories (PAYE, NSSA, ZIMDEF, SDF) calculated for {$data['month']}."]);
    }

    public function calculateQpds(Request $request, StatutoriesService $service)
    {
        $data = $request->validate([
            'tax_year' => 'required|integer|min:2020|max:2040',
            'estimated_annual_profit' => 'nullable|numeric',
            'non_deductible_addbacks' => 'nullable|numeric|min:0',
            'other_tax_deductions' => 'nullable|numeric|min:0',
            'assessed_loss_bf' => 'nullable|numeric|min:0',
        ]);

        $filings = $service->calculateQpdSchedule($request->user(), (int) $data['tax_year'], $data);

        return response()->json(['filings' => $filings, 'message' => "QPD 1–4 and Final ITF 12C schedule calculated for {$data['tax_year']}."]);
    }

    public function updateFiling(Request $request, int $id, StatutoriesService $service)
    {
        $data = $request->validate([
            'status' => 'sometimes|in:draft,reviewed,submitted,paid',
            'penalties_interest' => 'sometimes|numeric|min:0',
            'amount_paid' => 'sometimes|numeric|min:0',
            'reference_number' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:2000',
        ]);

        $filing = $service->updateFiling($request->user(), $id, $data);

        return response()->json(['filing' => $filing, 'message' => 'Statutory filing updated.']);
    }

    public function syncSiaAssets(Request $request, StatutoriesService $service)
    {
        $result = $service->syncFixedAssetsToSia($request->user());

        return response()->json([...$result, 'message' => "Synced {$result['synced']} fixed asset(s) into the ZIMRA 4th Schedule SIA register."]);
    }

    public function storeSia(Request $request, StatutoriesService $service)
    {
        $data = $request->validate([
            'asset_name' => 'required|string|max:160',
            'asset_tag' => 'nullable|string|max:60',
            'tax_class' => 'required|string|max:40',
            'date_brought_into_use' => 'required|date',
            'acquisition_cost' => 'required|numeric|min:0',
            'tax_cost_base' => 'nullable|numeric|min:0',
            'allowance_method' => 'nullable|string|max:32',
            'annual_rate_percent' => 'nullable|numeric|min:0|max:100',
            'first_tax_year' => 'nullable|integer|min:2000|max:2040',
            'prior_claimed_allowance' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $row = $service->saveCapitalAllowance($request->user(), $data);

        return response()->json(['allowance' => $row, 'message' => 'Capital allowance asset added to SIA schedule.'], 201);
    }

    public function updateSia(Request $request, int $id, StatutoriesService $service)
    {
        $data = $request->validate([
            'asset_name' => 'required|string|max:160',
            'asset_tag' => 'nullable|string|max:60',
            'tax_class' => 'required|string|max:40',
            'date_brought_into_use' => 'required|date',
            'acquisition_cost' => 'required|numeric|min:0',
            'tax_cost_base' => 'nullable|numeric|min:0',
            'allowance_method' => 'nullable|string|max:32',
            'annual_rate_percent' => 'nullable|numeric|min:0|max:100',
            'first_tax_year' => 'nullable|integer|min:2000|max:2040',
            'prior_claimed_allowance' => 'nullable|numeric|min:0',
            'disposed_on' => 'nullable|date',
            'disposal_proceeds' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $row = $service->saveCapitalAllowance($request->user(), $data, $id);

        return response()->json(['allowance' => $row, 'message' => 'Capital allowance asset updated.']);
    }
}
