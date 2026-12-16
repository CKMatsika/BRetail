<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\TradeDocument;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

class ProductIntelligenceService
{
    public function profileForTenant(int $tenantId): array
    {
        $industry = (string) (Company::where('tenant_id', $tenantId)->value('industry') ?: 'default');
        $profiles = config('inventory_profiles.profiles', []);
        $profile = $profiles[$industry] ?? $profiles['default'] ?? [
            'label' => 'Standard Enterprise Product Profile',
            'badge' => 'Product Intelligence',
            'comparator_label' => 'Compare Products',
            'features' => ['product_dossier' => true, 'variety_comparator' => true, 'distributor_ranking' => true],
            'fields' => [],
        ];

        return ['industry' => $industry, ...$profile];
    }

    public function dossier(User $user, int $productId): array
    {
        $tenantId = $user->tenant_id;
        $product = Product::where('tenant_id', $tenantId)->with('variants')->findOrFail($productId);
        $variantIds = $product->variants->pluck('id')->map(fn ($id) => (int) $id)->all();
        $variantSet = array_flip($variantIds);
        $profile = $this->profileForTenant($tenantId);

        // 1. Live Stock by Depot / Warehouse
        $warehouses = Warehouse::where('tenant_id', $tenantId)->pluck('name', 'id');
        $balances = empty($variantIds)
            ? collect()
            : StockBalance::where('tenant_id', $tenantId)
                ->whereIn('variant_id', $variantIds)
                ->get();

        $stockByDepot = $balances->groupBy('warehouse_id')->map(fn ($rows, $whId) => [
            'warehouse_id' => (int) $whId,
            'warehouse_name' => $warehouses[$whId] ?? 'Depot #'.$whId,
            'quantity' => round((float) $rows->sum('quantity'), 2),
            'value' => round((float) $rows->sum('value'), 2),
        ])->values();
        $totalOnHand = round((float) $stockByDepot->sum('quantity'), 2);

        // 2. Total Produced from Manufacturing completed orders
        $producedQty = 0.0;
        if (! empty($variantIds)) {
            $producedQty = (float) DB::table('production_orders as po')
                ->join('production_recipes as pr', 'pr.id', '=', 'po.recipe_id')
                ->where('po.tenant_id', $tenantId)
                ->where('po.status', 'completed')
                ->whereIn('pr.output_variant_id', $variantIds)
                ->sum('po.quantity');
        }
        $producedQty = round($producedQty, 2);

        // 3. Sold Qty, Revenue & Top 5 Distributors (combining B2B Sales Invoices + POS Sales)
        $soldQty = 0.0;
        $soldRevenue = 0.0;
        $distributorTotals = [];

        if (! empty($variantIds)) {
            // POS Sales
            $posRows = DB::table('pos_sale_items as psi')
                ->join('pos_sales as ps', 'ps.id', '=', 'psi.sale_id')
                ->where('psi.tenant_id', $tenantId)
                ->whereIn('psi.variant_id', $variantIds)
                ->select('ps.customer_name', 'psi.quantity', 'psi.total')
                ->get();

            foreach ($posRows as $r) {
                $qty = (float) $r->quantity;
                $rev = (float) $r->total;
                $soldQty += $qty;
                $soldRevenue += $rev;
                $party = trim((string) ($r->customer_name ?: 'Walk-in / Retail Counter'));
                $distributorTotals[$party] ??= ['name' => $party, 'quantity' => 0.0, 'revenue' => 0.0, 'orders' => 0];
                $distributorTotals[$party]['quantity'] += $qty;
                $distributorTotals[$party]['revenue'] += $rev;
                $distributorTotals[$party]['orders']++;
            }

            // B2B Trade Invoices (JSON items)
            $invoices = TradeDocument::where('tenant_id', $tenantId)
                ->where('kind', 'invoice')
                ->get(['id', 'party_name', 'items']);

            foreach ($invoices as $inv) {
                $items = is_array($inv->items) ? $inv->items : (json_decode((string) $inv->items, true) ?: []);
                $matchedOrder = false;
                foreach ($items as $line) {
                    $vId = (int) ($line['variant_id'] ?? 0);
                    if (! isset($variantSet[$vId])) {
                        continue;
                    }
                    $qty = (float) ($line['quantity'] ?? 0);
                    $rev = (float) ($line['total'] ?? ($qty * (float) ($line['unit_price'] ?? 0)));
                    $soldQty += $qty;
                    $soldRevenue += $rev;
                    $party = trim((string) ($inv->party_name ?: 'Direct B2B Client'));
                    $distributorTotals[$party] ??= ['name' => $party, 'quantity' => 0.0, 'revenue' => 0.0, 'orders' => 0];
                    $distributorTotals[$party]['quantity'] += $qty;
                    $distributorTotals[$party]['revenue'] += $rev;
                    if (! $matchedOrder) {
                        $distributorTotals[$party]['orders']++;
                        $matchedOrder = true;
                    }
                }
            }
        }

        $soldQty = round($soldQty, 2);
        $soldRevenue = round($soldRevenue, 2);

        $topDistributors = collect($distributorTotals)
            ->sortByDesc('revenue')
            ->take(5)
            ->map(fn ($d) => [
                'name' => $d['name'],
                'quantity' => round($d['quantity'], 2),
                'revenue' => round($d['revenue'], 2),
                'orders' => $d['orders'],
            ])
            ->values();

        $totalAvailable = $producedQty + $totalOnHand;
        $sellThroughPct = ($soldQty + $totalOnHand) > 0
            ? round(($soldQty / ($soldQty + $totalOnHand)) * 100, 1)
            : 0.0;

        return [
            'profile' => $profile,
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand,
                'unit' => $product->unit,
                'description' => $product->description,
                'active' => $product->active,
                'image_url' => $product->image_path ? "/inventory/products/{$product->id}/image?v=".md5($product->image_path) : null,
                'attributes' => $product->attributes ?? [],
                'technical_specs' => $product->technical_specs ?? [],
                'variants' => $product->variants->map(fn ($v) => [
                    'id' => $v->id,
                    'sku' => $v->sku,
                    'name' => $v->name,
                    'selling_price' => (float) $v->selling_price,
                    'cost_price' => (float) $v->cost_price,
                ])->values(),
            ],
            'metrics' => [
                'produced_qty' => $producedQty,
                'sold_qty' => $soldQty,
                'sold_revenue' => $soldRevenue,
                'on_hand_qty' => $totalOnHand,
                'sell_through_percent' => $sellThroughPct,
                'total_available_reference' => round($totalAvailable, 2),
            ],
            'stock_by_depot' => $stockByDepot,
            'top_distributors' => $topDistributors,
        ];
    }

    public function compare(User $user, array $productIds): array
    {
        $ids = collect($productIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->take(4)
            ->values()
            ->all();

        $profile = $this->profileForTenant($user->tenant_id);
        $items = [];
        foreach ($ids as $id) {
            $d = $this->dossier($user, $id);
            $items[] = [
                'id' => $d['product']['id'],
                'name' => $d['product']['name'],
                'brand' => $d['product']['brand'],
                'unit' => $d['product']['unit'],
                'image_url' => $d['product']['image_url'],
                'skus' => collect($d['product']['variants'])->pluck('sku')->implode(', '),
                'technical_specs' => $d['product']['technical_specs'],
                'metrics' => $d['metrics'],
                'top_distributor' => $d['top_distributors']->first(),
            ];
        }

        return [
            'profile' => $profile,
            'items' => $items,
        ];
    }
}
