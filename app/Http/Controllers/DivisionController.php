<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Division;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DivisionController
{
    public function index(Request $r)
    {
        abort_unless($r->user()->canDo('branches.view') || $r->user()->canDo('accounting.view') || $r->user()->canDo('company.configure'), 403);
        $tid = $r->user()->tenant_id;

        return response()->json([
            'divisions' => Division::where('tenant_id', $tid)->with('branches:id,division_id,name,code,active')->orderBy('name')->get(),
            'branches' => Branch::where('tenant_id', $tid)->orderBy('name')->get(['id', 'division_id', 'name', 'code', 'address', 'active']),
        ]);
    }

    public function store(Request $r)
    {
        abort_unless($r->user()->canDo('branches.manage') || $r->user()->canDo('company.configure'), 403);
        $data = $r->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:24',
            'trading_name' => 'nullable|string|max:160',
            'industry_focus' => 'nullable|string|max:60',
            'head_name' => 'nullable|string|max:120',
            'invoice_prefix' => 'nullable|string|max:20',
        ]);

        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        if ($code === '') {
            $code = strtoupper(Str::slug($data['name'], '') ?: 'DIV');
            $code = substr($code, 0, 8).'-'.(Division::where('tenant_id', $r->user()->tenant_id)->count() + 1);
        }

        $div = Division::create([
            'tenant_id' => $r->user()->tenant_id,
            'code' => $code,
            'name' => $data['name'],
            'trading_name' => $data['trading_name'] ?? $data['name'],
            'industry_focus' => $data['industry_focus'] ?? null,
            'head_name' => $data['head_name'] ?? null,
            'invoice_prefix' => ! empty($data['invoice_prefix']) ? strtoupper(trim($data['invoice_prefix'])) : null,
            'active' => true,
        ]);

        Audit::record('division.created', (string) $div->id, ['code' => $div->code, 'name' => $div->name]);

        return response()->json([
            'division' => $div->load('branches:id,division_id,name,code,active'),
            'divisions' => Division::where('tenant_id', $r->user()->tenant_id)->with('branches:id,division_id,name,code,active')->orderBy('name')->get(),
            'branches' => Branch::where('tenant_id', $r->user()->tenant_id)->orderBy('name')->get(['id', 'division_id', 'name', 'code', 'address', 'active']),
        ], 201);
    }

    public function update(Request $r, int $id)
    {
        abort_unless($r->user()->canDo('branches.manage') || $r->user()->canDo('company.configure'), 403);
        $div = Division::where('tenant_id', $r->user()->tenant_id)->findOrFail($id);
        $data = $r->validate([
            'name' => 'sometimes|required|string|max:120',
            'trading_name' => 'nullable|string|max:160',
            'industry_focus' => 'nullable|string|max:60',
            'head_name' => 'nullable|string|max:120',
            'invoice_prefix' => 'nullable|string|max:20',
            'active' => 'nullable|boolean',
        ]);
        $div->update($data);

        return response()->json(['division' => $div->fresh('branches:id,division_id,name,code,active')]);
    }

    public function assignBranch(Request $r, int $branchId)
    {
        abort_unless($r->user()->canDo('branches.manage') || $r->user()->canDo('company.configure'), 403);
        $branch = Branch::where('tenant_id', $r->user()->tenant_id)->findOrFail($branchId);
        $data = $r->validate(['division_id' => 'nullable|integer']);

        $divId = ! empty($data['division_id']) ? (int) $data['division_id'] : null;
        if ($divId !== null) {
            Division::where('tenant_id', $r->user()->tenant_id)->findOrFail($divId);
        }

        $branch->update(['division_id' => $divId]);
        Audit::record('branch.division_assigned', (string) $branch->id, ['division_id' => $divId]);

        return response()->json([
            'branch' => $branch->fresh(),
            'divisions' => Division::where('tenant_id', $r->user()->tenant_id)->with('branches:id,division_id,name,code,active')->orderBy('name')->get(),
            'branches' => Branch::where('tenant_id', $r->user()->tenant_id)->orderBy('name')->get(['id', 'division_id', 'name', 'code', 'address', 'active']),
        ]);
    }
}
