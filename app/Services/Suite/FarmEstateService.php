<?php

namespace App\Services\Suite;

use App\Models\ProductVariant;
use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class FarmEstateService
{
    private function tenantId(): int
    {
        return app(TenantContext::class)->requireId();
    }

    public function overview(): array
    {
        $tid = $this->tenantId();

        $blocks = DB::table('farm_blocks')->where('tenant_id', $tid)->orderBy('code')->get();
        $seasons = DB::table('farm_crop_seasons')->where('tenant_id', $tid)->orderByDesc('id')->get();
        $herds = DB::table('farm_livestock_herds')->where('tenant_id', $tid)->orderByDesc('id')->get();
        $operations = DB::table('farm_operations')->where('tenant_id', $tid)->orderByDesc('operation_date')->orderByDesc('id')->limit(100)->get();

        $totalHectares = round((float) $blocks->sum('hectares'), 2);
        $plantedHectares = round((float) $seasons->whereIn('status', ['growing', 'harvesting'])->sum('planted_hectares'), 2);
        $totalCropCost = round((float) $seasons->sum('actual_cost_usd'), 2);
        $totalCropRevenue = round((float) $seasons->sum('revenue_usd'), 2);
        $totalLivestock = (int) $herds->sum('current_count');
        $totalLivestockCost = round((float) $herds->sum('feed_cost_usd') + (float) $herds->sum('vet_cost_usd'), 2);
        $totalLivestockRevenue = round((float) $herds->sum('revenue_usd'), 2);

        // Live integration snapshot with existing Betterlink Agriculture modules (Tobacco TIMB + Fertiliser Plant)
        $agroIntegration = [
            'tobacco_growers' => Schema::hasTable('tobacco_growers') ? DB::table('tobacco_growers')->where('tenant_id', $tid)->count() : 0,
            'tobacco_bales_delivered' => Schema::hasTable('tobacco_floor_deliveries') ? (int) DB::table('tobacco_floor_deliveries')->where('tenant_id', $tid)->sum('bales_delivered') : 0,
            'fertiliser_batches' => Schema::hasTable('fertiliser_batches') ? DB::table('fertiliser_batches')->where('tenant_id', $tid)->count() : 0,
            'soil_recommendations' => Schema::hasTable('fertiliser_soil_recommendations') ? DB::table('fertiliser_soil_recommendations')->where('tenant_id', $tid)->count() : 0,
        ];

        $variants = ProductVariant::with('product:id,name,item_type')
            ->where('active', true)
            ->orderBy('sku')
            ->limit(200)
            ->get(['id', 'product_id', 'name', 'sku', 'selling_price']);

        return [
            'kpis' => [
                'total_hectares' => $totalHectares,
                'planted_hectares' => $plantedHectares,
                'active_seasons' => $seasons->whereIn('status', ['growing', 'harvesting'])->count(),
                'total_livestock' => $totalLivestock,
                'total_cost_usd' => round($totalCropCost + $totalLivestockCost, 2),
                'total_revenue_usd' => round($totalCropRevenue + $totalLivestockRevenue, 2),
                'net_margin_usd' => round(($totalCropRevenue + $totalLivestockRevenue) - ($totalCropCost + $totalLivestockCost), 2),
                'cost_per_ha' => $plantedHectares > 0 ? round($totalCropCost / $plantedHectares, 2) : 0,
            ],
            'blocks' => $blocks,
            'seasons' => $seasons,
            'herds' => $herds,
            'operations' => $operations,
            'agro_integration' => $agroIntegration,
            'variants' => $variants,
        ];
    }

    public function createBlock(array $input): object
    {
        $tid = $this->tenantId();
        $id = DB::table('farm_blocks')->insertGetId([
            'tenant_id' => $tid,
            'branch_id' => $input['branch_id'] ?? null,
            'code' => strtoupper(trim($input['code'])),
            'name' => trim($input['name']),
            'hectares' => (float) ($input['hectares'] ?? 0),
            'soil_type' => $input['soil_type'] ?? null,
            'irrigation_type' => $input['irrigation_type'] ?? 'dryland',
            'enterprise_type' => $input['enterprise_type'] ?? 'crop',
            'status' => 'active',
            'notes' => $input['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Audit::record('farm.block_created', (string) $id, ['code' => $input['code']]);

        return DB::table('farm_blocks')->where('id', $id)->first();
    }

    public function createSeason(array $input): object
    {
        $tid = $this->tenantId();
        $id = DB::table('farm_crop_seasons')->insertGetId([
            'tenant_id' => $tid,
            'block_id' => (int) $input['block_id'],
            'season_name' => trim($input['season_name']),
            'crop_name' => trim($input['crop_name']),
            'variety' => $input['variety'] ?? null,
            'planted_hectares' => (float) ($input['planted_hectares'] ?? 0),
            'planting_date' => $input['planting_date'] ?? AccountingLedger::today(),
            'expected_harvest_date' => $input['expected_harvest_date'] ?? null,
            'budget_usd' => (float) ($input['budget_usd'] ?? 0),
            'expected_yield_tons' => (float) ($input['expected_yield_tons'] ?? 0),
            'status' => 'growing',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Audit::record('farm.season_created', (string) $id, ['crop' => $input['crop_name']]);

        return DB::table('farm_crop_seasons')->where('id', $id)->first();
    }

    public function createHerd(array $input): object
    {
        $tid = $this->tenantId();
        $initial = (int) ($input['initial_count'] ?? 0);
        $id = DB::table('farm_livestock_herds')->insertGetId([
            'tenant_id' => $tid,
            'branch_id' => $input['branch_id'] ?? null,
            'herd_code' => strtoupper(trim($input['herd_code'])),
            'species' => $input['species'],
            'breed' => $input['breed'] ?? null,
            'initial_count' => $initial,
            'current_count' => $initial,
            'next_vaccination_date' => $input['next_vaccination_date'] ?? null,
            'next_dipping_date' => $input['next_dipping_date'] ?? null,
            'status' => 'active',
            'notes' => $input['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Audit::record('farm.herd_created', (string) $id, ['species' => $input['species']]);

        return DB::table('farm_livestock_herds')->where('id', $id)->first();
    }

    public function logOperation(array $input): object
    {
        $tid = $this->tenantId();
        $qty = (float) ($input['quantity'] ?? 0);
        $unitCost = (float) ($input['unit_cost_usd'] ?? 0);
        $totalCost = isset($input['total_cost_usd']) && $input['total_cost_usd'] !== ''
            ? (float) $input['total_cost_usd']
            : round($qty * $unitCost, 2);
        $yieldQty = (float) ($input['yield_qty'] ?? 0);
        $revenue = (float) ($input['revenue_usd'] ?? 0);

        $itemLabel = $input['item_label'] ?? null;
        if (! empty($input['variant_id']) && ! $itemLabel) {
            $v = ProductVariant::with('product:id,name')->find((int) $input['variant_id']);
            if ($v) {
                $itemLabel = trim(($v->product?->name ?? '').' / '.$v->name.' ('.$v->sku.')');
            }
        }

        return DB::transaction(function () use ($tid, $input, $qty, $unitCost, $totalCost, $yieldQty, $revenue, $itemLabel) {
            $id = DB::table('farm_operations')->insertGetId([
                'tenant_id' => $tid,
                'block_id' => ! empty($input['block_id']) ? (int) $input['block_id'] : null,
                'crop_season_id' => ! empty($input['crop_season_id']) ? (int) $input['crop_season_id'] : null,
                'herd_id' => ! empty($input['herd_id']) ? (int) $input['herd_id'] : null,
                'operation_date' => $input['operation_date'] ?? AccountingLedger::today(),
                'operation_type' => $input['operation_type'],
                'variant_id' => ! empty($input['variant_id']) ? (int) $input['variant_id'] : null,
                'item_label' => $itemLabel,
                'quantity' => $qty,
                'unit_cost_usd' => $unitCost,
                'total_cost_usd' => $totalCost,
                'yield_qty' => $yieldQty,
                'yield_unit' => $input['yield_unit'] ?? null,
                'revenue_usd' => $revenue,
                'notes' => $input['notes'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (! empty($input['crop_season_id'])) {
                $season = DB::table('farm_crop_seasons')->where('tenant_id', $tid)->where('id', (int) $input['crop_season_id'])->first();
                if ($season) {
                    DB::table('farm_crop_seasons')->where('id', $season->id)->update([
                        'actual_cost_usd' => round((float) $season->actual_cost_usd + $totalCost, 2),
                        'actual_yield_tons' => round((float) $season->actual_yield_tons + ($input['operation_type'] === 'harvest' ? $yieldQty : 0), 2),
                        'revenue_usd' => round((float) $season->revenue_usd + $revenue, 2),
                        'status' => $input['operation_type'] === 'harvest' ? 'harvested' : $season->status,
                        'updated_at' => now(),
                    ]);
                }
            }

            if (! empty($input['herd_id'])) {
                $herd = DB::table('farm_livestock_herds')->where('tenant_id', $tid)->where('id', (int) $input['herd_id'])->first();
                if ($herd) {
                    $isVet = in_array($input['operation_type'], ['vaccination', 'dipping', 'veterinary'], true);
                    $mortalityDelta = $input['operation_type'] === 'mortality' ? (int) $qty : 0;
                    $birthDelta = $input['operation_type'] === 'birth' ? (int) $qty : 0;
                    DB::table('farm_livestock_herds')->where('id', $herd->id)->update([
                        'feed_cost_usd' => round((float) $herd->feed_cost_usd + ($isVet ? 0 : $totalCost), 2),
                        'vet_cost_usd' => round((float) $herd->vet_cost_usd + ($isVet ? $totalCost : 0), 2),
                        'revenue_usd' => round((float) $herd->revenue_usd + $revenue, 2),
                        'mortality_count' => (int) $herd->mortality_count + $mortalityDelta,
                        'births_count' => (int) $herd->births_count + $birthDelta,
                        'current_count' => max(0, (int) $herd->current_count + $birthDelta - $mortalityDelta),
                        'updated_at' => now(),
                    ]);
                }
            }

            Audit::record('farm.operation_logged', (string) $id, ['type' => $input['operation_type'], 'cost' => $totalCost]);

            return DB::table('farm_operations')->where('id', $id)->first();
        });
    }
}
