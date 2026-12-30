<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Company;
use App\Models\DeviceEnrollment;
use App\Models\PosHold;
use App\Models\PosSession;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockCount;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit;
use App\Services\ModuleRegistry;
use App\Services\TradeLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class WorkspaceController
{
    private function permit(Request $r, string $permission): void
    {
        abort_unless($r->user()->canDo($permission), 403);
    }

    private function branches(Request $r)
    {
        $query = Branch::query();
        if (! $r->user()->role->company_wide) {
            $query->whereIn('id', $r->user()->branches()->pluck('branches.id'));
        }

        return $query;
    }

    public function page(Request $r, string $section = 'dashboard')
    {
        $permission = match ($section) {
            'team' => 'users.view','devices' => 'devices.manage','company' => 'company.view','modules' => 'modules.view','audit' => 'audit.view','tenders' => 'tenders.view','compliance' => 'compliance.view','documents' => 'documents.view','projects' => 'projects.view','crm' => 'crm.view','signatures' => 'signatures.view','recurring' => 'recurring.view','servicedesk' => 'servicedesk.view','assets' => 'assets.view','campaigns' => 'campaigns.view','statutories' => 'statutories.view','construction_qs' => 'construction.view','construction_site' => 'construction.view','construction_pm' => 'construction.view','legal_practice' => 'legal.view','legal_ai' => 'legal.view','corporate_governance' => 'governance.view','strategy' => 'strategy.view','microfinance_lending' => 'mfi.view','microfinance_portfolio' => 'mfi.view','agri_tobacco' => 'agri.view','agri_fertiliser' => 'agri.view','logistics_freight' => 'freight.view','fuel_forecourt' => 'fuel.view',default => "$section.view"
        };
        $this->permit($r, $permission);
        $company = Company::firstOrFail();
        $companyData = $r->user()->canDo('company.view') ? $company->toArray() : [...$company->only('name', 'industry', 'base_currency', 'accepted_currencies', 'logo_url'), 'settings' => []];
        $data = ['section' => $section, 'user' => $r->user()->only('id', 'name', 'email'), 'role' => $r->user()->role->name, 'permissions' => $r->user()->role->permissions, 'company' => $companyData, 'branches' => $this->branches($r)->with('warehouses')->get(), 'modules' => TenantModule::get()->map(fn ($m) => [...$m->toArray(), ...config("modules.$m->key")]), 'templates' => config('retail.templates')];
        if (in_array($section, ['compliance', 'tenders'], true) && $r->user()->canDo('compliance.view') && TenantModule::where('key', 'compliance')->where('enabled', true)->exists()) {
            $data['compliance'] = app(\App\Services\Compliance\ComplianceService::class)->list($r->user());
        }
        if ($section === 'tenders' && $r->user()->canDo('tenders.view')) {
            $data['tenders_data'] = app(\App\Services\Tender\TenderService::class)->list($r->user());
        }
        if ($section === 'documents' && $r->user()->canDo('documents.view')) {
            $data['documents_data'] = app(\App\Services\Documents\DocumentManagementService::class)->list($r->user());
        }
        if ($section === 'projects' && $r->user()->canDo('projects.view')) {
            $data['projects_data'] = app(\App\Services\Suite\ProjectService::class)->list($r->user());
        }
        if ($section === 'crm' && $r->user()->canDo('crm.view')) {
            $data['crm_data'] = app(\App\Services\Suite\CrmService::class)->list($r->user());
        }
        if ($section === 'signatures' && $r->user()->canDo('signatures.view')) {
            $data['signatures_data'] = app(\App\Services\Suite\SignatureService::class)->list($r->user());
        }
        if ($section === 'recurring' && $r->user()->canDo('recurring.view')) {
            $data['recurring_data'] = app(\App\Services\Suite\RecurringBillingService::class)->list($r->user());
        }
        if ($section === 'servicedesk' && $r->user()->canDo('servicedesk.view')) {
            $data['servicedesk_data'] = app(\App\Services\Suite\ServiceDeskService::class)->list($r->user());
        }
        if ($section === 'assets' && $r->user()->canDo('assets.view')) {
            $data['assets_data'] = app(\App\Services\Suite\FixedAssetService::class)->list($r->user());
        }
        if ($section === 'campaigns' && $r->user()->canDo('campaigns.view')) {
            $data['campaigns_data'] = app(\App\Services\Suite\CampaignService::class)->list($r->user());
        }
        if ($section === 'statutories' && $r->user()->canDo('statutories.view')) {
            $data['statutories_data'] = app(\App\Services\Suite\StatutoriesService::class)->dashboard($r->user());
        }
        if ($section === 'construction_qs' && $r->user()->canDo('construction.view')) {
            $data['construction_qs_data'] = app(\App\Services\Suite\ConstructionService::class)->qsDashboard($r->user());
        }
        if ($section === 'construction_site' && $r->user()->canDo('construction.view')) {
            $data['construction_site_data'] = app(\App\Services\Suite\ConstructionService::class)->siteDashboard($r->user());
        }
        if ($section === 'construction_pm' && $r->user()->canDo('construction.view')) {
            $data['construction_pm_data'] = app(\App\Services\Suite\ConstructionService::class)->pmDashboard($r->user());
        }
        if ($section === 'legal_practice' && $r->user()->canDo('legal.view')) {
            $data['legal_practice_data'] = app(\App\Services\Suite\LegalService::class)->practiceDashboard($r->user());
        }
        if ($section === 'legal_ai' && $r->user()->canDo('legal.view')) {
            $data['legal_ai_data'] = app(\App\Services\Suite\LegalService::class)->aiDashboard($r->user());
        }
        if ($section === 'corporate_governance' && $r->user()->canDo('governance.view')) {
            $data['governance_data'] = app(\App\Services\Suite\CorporateGovernanceService::class)->dashboard($r->user());
        }
        if ($section === 'strategy' && $r->user()->canDo('strategy.view')) {
            $data['strategy_data'] = app(\App\Services\Suite\StrategyService::class)->dashboard($r->user());
        }
        if ($section === 'microfinance_lending' && $r->user()->canDo('mfi.view')) {
            $data['mfi_lending_data'] = app(\App\Services\Suite\MicrofinanceService::class)->lendingDashboard($r->user());
        }
        if ($section === 'microfinance_portfolio' && $r->user()->canDo('mfi.view')) {
            $data['mfi_portfolio_data'] = app(\App\Services\Suite\MicrofinanceService::class)->portfolioDashboard($r->user());
        }
        if ($section === 'agri_tobacco' && $r->user()->canDo('agri.view')) {
            $data['tobacco_data'] = app(\App\Services\Suite\AgricultureService::class)->tobaccoDashboard($r->user());
        }
        if ($section === 'agri_fertiliser' && $r->user()->canDo('agri.view')) {
            $data['fertiliser_data'] = app(\App\Services\Suite\AgricultureService::class)->fertiliserDashboard($r->user());
        }
        if ($section === 'logistics_freight' && $r->user()->canDo('freight.view')) {
            $data['freight_data'] = app(\App\Services\Suite\LogisticsFuelService::class)->freightDashboard($r->user());
        }
        if ($section === 'fuel_forecourt' && $r->user()->canDo('fuel.view')) {
            $data['fuel_data'] = app(\App\Services\Suite\LogisticsFuelService::class)->fuelDashboard($r->user());
        }
        if ($section === 'accounting_audit_practice' && $r->user()->canDo('audit_practice.view')) {
            $data['audit_practice_data'] = app(\App\Services\Suite\AuditPracticeService::class)->practiceDashboard($r->user());
        }
        if ($section === 'internal_audit' && $r->user()->canDo('internal_audit.view')) {
            $data['internal_audit_data'] = app(\App\Services\Suite\AuditPracticeService::class)->internalAuditDashboard($r->user());
        }
        if ($section === 'real_estate_property' && $r->user()->canDo('property.view')) {
            $data['real_estate_data'] = app(\App\Services\Suite\RealEstateService::class)->dashboard($r->user());
        }
        if ($section === 'farm_estate') {
            $data['farm_estate_data'] = app(\App\Services\Suite\FarmEstateService::class)->overview();
        }
        if ($section === 'medical_practice') {
            $data['medical_practice_data'] = app(\App\Services\Suite\MedicalPracticeService::class)->overview();
        }
        if ($section === 'school_sis') {
            $data['school_sis_data'] = app(\App\Services\Suite\EducationService::class)->sisOverview();
        }
        if ($section === 'school_academics') {
            $data['school_academics_data'] = app(\App\Services\Suite\EducationService::class)->academicsOverview();
        }
        if ($section === 'water_catchment') {
            $data['water_catchment_data'] = app(\App\Services\Suite\WaterCatchmentService::class)->overview();
        }
        if ($section === 'asset_management' && $r->user()->canDo('asset_mgmt.view')) {
            $data['asset_mgmt_data'] = app(\App\Services\Suite\AssetManagementService::class)->dashboard($r->user());
        }
        if ($section === 'team') {
            $data['users'] = User::where('tenant_id', $r->user()->tenant_id)->with('role', 'branches')->get()->map(fn ($u) => [...$u->only('id', 'name', 'email', 'active'), 'role' => $u->role?->name, 'role_id' => $u->role_id, 'branch_ids' => $u->branches->pluck('id')]);
            $data['roles'] = Role::get(['id', 'name', 'permissions', 'company_wide']);
        }
        if ($section === 'devices') {
            $data['devices'] = DeviceEnrollment::with(['user:id,name', 'branch:id,name'])
                ->whereIn('branch_id', $this->branches($r)->select('id'))
                ->latest('id')->get()
                ->map(fn ($device) => [
                    'id' => $device->id, 'device_uuid' => $device->device_uuid, 'name' => $device->name,
                    'platform' => $device->platform, 'user' => $device->user?->name,
                    'branch' => $device->branch?->name, 'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                    'revoked_at' => $device->revoked_at?->toIso8601String(),
                ]);
        }
        if ($section === 'audit') {
            $data['events'] = AuditEvent::latest('id')->limit(100)->get();
        }

        return Inertia::render('Workspace', $data);
    }

    public function storeBranch(Request $r)
    {
        Gate::authorize('create', Branch::class);
        $data = $r->validate(['name' => 'required|string|max:120', 'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('branches')->where('tenant_id', $r->user()->tenant_id)], 'address' => 'nullable|string|max:255', 'warehouse_name' => 'required|string|max:120']);
        DB::transaction(function () use ($data) {
            $branch = Branch::create(collect($data)->except('warehouse_name')->all());
            Warehouse::create(['branch_id' => $branch->id, 'name' => $data['warehouse_name']]);
            Audit::record('branch.created', (string) $branch->id);
        });

        return back()->with('success', 'Branch and warehouse created.');
    }

    public function updateBranch(Request $r, string $id)
    {
        $branch = Branch::findOrFail($id);
        Gate::authorize('update', $branch);
        $data = $r->validate(['name' => 'required|string|max:120', 'address' => 'nullable|string|max:255', 'active' => 'required|boolean']);
        DB::transaction(function () use ($branch, $data) {
            Tenant::whereKey($branch->tenant_id)->lockForUpdate()->firstOrFail();
            if (! $data['active']) {
                app(TradeLedger::class)->assertBranchClosable($branch->id);
                $warehouseIds = Warehouse::where('branch_id', $branch->id)->pluck('id');
                if (PosSession::whereIn('warehouse_id', $warehouseIds)->where('status', 'open')->exists() || PosHold::whereIn('warehouse_id', $warehouseIds)->where('status', 'held')->exists() || StockCount::whereIn('warehouse_id', $warehouseIds)->where('status', 'draft')->exists()) {
                    throw ValidationException::withMessages(['active' => 'Close shifts, resolve held carts and finish or cancel stock counts before deactivating this branch.']);
                }
            }
            $branch->update($data);
            Audit::record('branch.updated', (string) $branch->id, $data);
        });

        return back()->with('success', 'Branch updated.');
    }

    public function storeUser(Request $r)
    {
        $this->permit($r, 'users.configure');
        $data = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:255|unique:users,email', 'password' => ['required', Password::min(12)->letters()->numbers()], 'role_id' => ['required', Rule::exists('roles', 'id')->where('tenant_id', $r->user()->tenant_id)], 'branch_ids' => 'required|array|min:1', 'branch_ids.*' => ['integer', 'distinct', Rule::exists('branches', 'id')->where('tenant_id', $r->user()->tenant_id)]]);
        DB::transaction(function () use ($data, $r) {
            $user = new User(collect($data)->only('name', 'email', 'password')->all());
            $user->tenant_id = $r->user()->tenant_id;
            $user->role_id = $data['role_id'];
            $user->save();
            foreach ($data['branch_ids'] as $id) {
                $user->branches()->attach($id, ['tenant_id' => $user->tenant_id]);
            }Audit::record('user.created', (string) $user->id, ['role_id' => $user->role_id, 'branch_ids' => $data['branch_ids']]);
        });

        return back()->with('success', 'Team member created.');
    }

    public function updateUser(Request $r, string $id)
    {
        $this->permit($r, 'users.configure');
        $user = User::where('tenant_id', $r->user()->tenant_id)->findOrFail($id);
        abort_if($user->id === $r->user()->id, 422, 'You cannot change your own access.');
        $data = $r->validate(['active' => 'required|boolean', 'role_id' => ['required', Rule::exists('roles', 'id')->where('tenant_id', $r->user()->tenant_id)], 'branch_ids' => 'required|array|min:1', 'branch_ids.*' => ['integer', 'distinct', Rule::exists('branches', 'id')->where('tenant_id', $r->user()->tenant_id)]]);
        DB::transaction(function () use ($data, $user) {
            Tenant::whereKey($user->tenant_id)->lockForUpdate()->firstOrFail();
            $user->active = $data['active'];
            $user->role_id = $data['role_id'];
            $user->save();
            $user->branches()->sync(collect($data['branch_ids'])->mapWithKeys(fn ($id) => [$id => ['tenant_id' => $user->tenant_id]])->all());
            if (! $user->active) {
                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }Audit::record('user.access_updated', (string) $user->id, $data);
        });

        return back()->with('success', 'Access updated.');
    }

    public function module(Request $r, string $key, ModuleRegistry $registry)
    {
        $this->permit($r, 'modules.configure');
        $data = $r->validate(['enabled' => 'required|boolean', 'preferred' => 'required|boolean']);
        $registry->configure($key, $data['enabled'], ['preferred' => $data['preferred']]);

        return back()->with('success', 'Module preference saved.');
    }

    public function applyIndustryPreset(Request $r)
    {
        $this->permit($r, 'modules.configure');
        $data = $r->validate([
            'industry' => ['required', Rule::in(array_keys(config('retail.templates')))],
        ]);
        $template = config('retail.templates.'.$data['industry']);
        $company = Company::firstOrFail();
        $company->update(['industry' => $data['industry']]);

        $allModules = config('modules');
        $toEnable = [];
        $addWithDeps = function (string $key) use (&$addWithDeps, &$toEnable, $allModules): void {
            if (isset($toEnable[$key]) || ! isset($allModules[$key])) {
                return;
            }
            $toEnable[$key] = true;
            foreach ($allModules[$key]['depends'] ?? [] as $dep) {
                $addWithDeps($dep);
            }
        };
        foreach ($template['recommended_modules'] ?? [] as $mKey) {
            $addWithDeps($mKey);
        }

        foreach (array_keys($toEnable) as $mKey) {
            TenantModule::updateOrCreate(
                ['key' => $mKey],
                ['enabled' => true, 'settings' => ['preferred' => true]]
            );
        }

        $statSector = $template['statutory_sector'] ?? null;
        if ($statSector && \Illuminate\Support\Facades\Schema::hasTable('statutory_profiles')) {
            $preset = \App\Services\Suite\StatutoriesService::SECTORS[$statSector] ?? null;
            if ($preset) {
                \App\Models\StatutoryProfile::updateOrCreate(
                    ['tenant_id' => $r->user()->tenant_id],
                    [
                        'sector' => $statSector,
                        'wcif_rate' => $preset['wcif'],
                        'corporate_tax_rate' => $preset['corp_tax'],
                        'nec_name' => $preset['nec_hint'] ?? null,
                    ]
                );
            }
        }

        Audit::record('company.industry_preset_applied', $data['industry'], ['enabled_count' => count($toEnable)]);

        return back()->with('success', 'Applied recommended modules for '.$template['label'].'. You can still enable or disable any individual module.');
    }

    public function company(Request $r)
    {
        $this->permit($r, 'company.configure');
        $data = $r->validate(['name' => 'required|string|max:160', 'settings.registration' => 'nullable|string|max:120', 'settings.tax_id' => 'nullable|string|max:120', 'settings.vat_number' => 'nullable|string|max:120', 'settings.alternative_phone' => 'nullable|string|max:40', 'settings.banking_details' => 'nullable|string|max:2000', 'settings.phone' => 'nullable|string|max:40', 'settings.contact_email' => 'nullable|email|max:255', 'settings.address' => 'nullable|string|max:255', 'settings.receipt_footer' => 'nullable|string|max:255', 'settings.invoice_prefix' => 'required|alpha_dash|max:20', 'settings.allow_direct_invoice_without_quote' => 'sometimes|boolean', 'settings.allow_direct_grv_without_po' => 'sometimes|boolean', 'settings.tax_rates' => 'sometimes|array|max:30', 'settings.tax_rates.*.id' => 'nullable|uuid|distinct', 'settings.tax_rates.*.name' => 'required|string|max:80', 'settings.tax_rates.*.rate' => 'required|numeric|between:0,100', 'settings.tax_rates.*.type' => 'required|in:standard,zero,exempt']);
        if (isset($data['settings']['tax_rates'])) {
            $data['settings']['tax_rates'] = array_values(array_map(fn ($tax) => [...$tax, 'id' => $tax['id'] ?? (string) \Illuminate\Support\Str::uuid(), 'rate' => in_array($tax['type'], ['zero', 'exempt'], true) ? 0 : $tax['rate']], $data['settings']['tax_rates']));
            $newIds = collect($data['settings']['tax_rates'])->pluck('id');
            $removedInUse = Product::whereNotIn('tax_class', ['standard', 'zero', 'exempt'])->whereNotIn('tax_class', $newIds)->exists();
            if ($removedInUse) {
                throw ValidationException::withMessages(['settings.tax_rates' => 'Reassign products using a tax profile before removing it.']);
            }
        }
        DB::transaction(function () use ($data) {
            $company = Company::firstOrFail();
            $company->update(['name' => $data['name'], 'settings' => array_merge($company->settings, $data['settings'])]);
            Audit::record('company.updated', (string) $company->id);
        });

        return back()->with('success', 'Company details saved.');
    }

    public function apiBranches(Request $r)
    {
        $this->permit($r, 'branches.view');

        return response()->json(['data' => $this->branches($r)->with('warehouses')->get()]);
    }

    public function apiBranch(Request $r, string $id)
    {
        $branch = Branch::findOrFail($id);
        Gate::authorize('view', $branch);

        return response()->json(['data' => $branch->load('warehouses')]);
    }
}
