<?php

namespace App\Services;

use App\Models\ConstructionBoqItem;
use App\Models\ConstructionQaqcCertificate;
use App\Models\ConstructionSiteIssue;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderLine;
use App\Models\ProductionRecipe;
use App\Models\ProductionRecipeLine;
use App\Models\ProductVariant;
use App\Models\ProjectCost;
use App\Models\StockBalance;
use App\Models\StockDocument;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Manufacturing
{
    public function saveRecipe(User $user, array $input, ?ProductionRecipe $recipe = null): ProductionRecipe
    {
        InventoryAccess::permit($user, 'manufacturing.manage');
        $d = validator($input, [
            'name' => 'required|string|max:160', 'output_variant_id' => 'required|integer',
            'batch_quantity' => ['required','numeric','gt:0','max:999999999'], 'active' => 'required|boolean',
            'lines' => 'required|array|min:1|max:100', 'lines.*.variant_id' => 'required|integer|distinct',
            'lines.*.quantity' => ['required','numeric','gt:0','max:999999999'],
            'lines.*.wastage_percent' => ['nullable','numeric','min:0','max:50'],
        ])->validate();
        $output = ProductVariant::with('product')->findOrFail($d['output_variant_id']);
        abort_unless($output->active && $output->product->active && $output->product->item_type === 'stock', 422, 'The finished item must be an active stock item.');
        abort_if(collect($d['lines'])->contains(fn ($line) => (int)$line['variant_id'] === (int)$output->id), 422, 'The finished item cannot also be a component.');
        foreach ($d['lines'] as $line) {
            $component = ProductVariant::with('product')->findOrFail($line['variant_id']);
            abort_unless($component->active && $component->product->active && $component->product->item_type === 'stock', 422, 'Recipe components must be active stock items.');
        }
        return DB::transaction(function () use ($d, $recipe) {
            if ($recipe) {
                if (ProductionOrder::where('recipe_id', $recipe->id)->whereIn('status', ['planned','completed'])->exists()) {
                    throw ValidationException::withMessages(['recipe' => 'This recipe has production history and cannot be edited. Create a new recipe revision instead.']);
                }
                $recipe->update(collect($d)->only('name','output_variant_id','batch_quantity','active')->all());
                $recipe->lines()->delete();
            } else {
                $recipe = ProductionRecipe::create(collect($d)->only('name','output_variant_id','batch_quantity','active')->all());
            }
            foreach ($d['lines'] as $line) ProductionRecipeLine::create(['recipe_id'=>$recipe->id,'variant_id'=>$line['variant_id'],'quantity'=>$line['quantity'],'wastage_percent'=>$line['wastage_percent'] ?? 0]);
            Audit::record('manufacturing.recipe_saved', (string)$recipe->id, ['output_variant_id'=>$recipe->output_variant_id]);
            return $recipe->load('lines');
        });
    }

    public function createOrder(User $user, array $input): ProductionOrder
    {
        InventoryAccess::permit($user, 'manufacturing.manage');
        $d = validator($input, [
            'recipe_id' => 'required|integer',
            'warehouse_id' => 'required|integer',
            'destination_warehouse_id' => 'nullable|integer',
            'project_id' => 'nullable|integer',
            'unit_id' => 'nullable|integer',
            'boq_item_id' => 'nullable|integer',
            'auto_issue_to_site' => 'nullable|boolean',
            'auto_create_qaqc' => 'nullable|boolean',
            'labor_cost' => 'nullable|numeric|min:0',
            'overhead_cost' => 'nullable|numeric|min:0',
            'specifications' => 'nullable|string|max:255',
            'quantity' => ['required','numeric','gt:0','max:999999999'],
            'notes' => 'nullable|string|max:2000',
        ])->validate();
        InventoryAccess::warehouse($user, (int)$d['warehouse_id']);
        if (! empty($d['destination_warehouse_id'])) {
            InventoryAccess::warehouse($user, (int)$d['destination_warehouse_id']);
        }
        $recipe = ProductionRecipe::with('lines')->where('active', true)->findOrFail($d['recipe_id']);
        abort_if($recipe->lines->isEmpty(), 422, 'The selected recipe has no components.');
        do { $reference = 'MO-'.now()->format('ymd').'-'.Str::upper(Str::random(6)); } while (ProductionOrder::where('reference',$reference)->exists());
        return ProductionOrder::create([
            'recipe_id' => $recipe->id,
            'warehouse_id' => $d['warehouse_id'],
            'destination_warehouse_id' => $d['destination_warehouse_id'] ?? null,
            'project_id' => $d['project_id'] ?? null,
            'unit_id' => $d['unit_id'] ?? null,
            'boq_item_id' => $d['boq_item_id'] ?? null,
            'auto_issue_to_site' => (bool) ($d['auto_issue_to_site'] ?? false),
            'auto_create_qaqc' => (bool) ($d['auto_create_qaqc'] ?? false),
            'labor_cost' => (float) ($d['labor_cost'] ?? 0),
            'overhead_cost' => (float) ($d['overhead_cost'] ?? 0),
            'specifications' => $d['specifications'] ?? null,
            'reference' => $reference,
            'quantity' => $d['quantity'],
            'status' => 'planned',
            'notes' => $d['notes'] ?? null,
            'created_by' => $user->id,
        ]);
    }

    public function complete(User $user, ProductionOrder $order): void
    {
        InventoryAccess::permit($user, 'manufacturing.produce');
        DB::transaction(function () use ($user, $order) {
            Tenant::whereKey(app(TenantContext::class)->requireId())->lockForUpdate()->firstOrFail();
            abort_unless(TenantModule::where('key','manufacturing')->where('enabled',true)->exists(),403,'Manufacturing is disabled.');
            $order = ProductionOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'planned', 422, 'Only planned production orders can be completed.');
            InventoryAccess::warehouse($user, $order->warehouse_id);
            $recipe = ProductionRecipe::with('lines')->findOrFail($order->recipe_id);
            $output = ProductVariant::with('product')->findOrFail($recipe->output_variant_id);
            $factor = BigDecimal::of($order->quantity)->dividedBy($recipe->batch_quantity, 6, RoundingMode::HalfUp);
            $total = BigDecimal::zero(); $movements = [];
            foreach ($recipe->lines as $line) {
                $wasteMultiplier = BigDecimal::one()->plus(BigDecimal::of($line->wastage_percent ?? 0)->dividedBy(100, 6, RoundingMode::HalfUp));
                $required = BigDecimal::of($line->quantity)->multipliedBy($factor)->multipliedBy($wasteMultiplier)->toScale(3, RoundingMode::Ceiling);
                $variant = ProductVariant::with('product')->findOrFail($line->variant_id);
                abort_unless($variant->active && $variant->product->active, 422, 'Inactive recipe component '.$variant->sku.' must be replaced.');
                $balance = StockBalance::where('warehouse_id',$order->warehouse_id)->where('variant_id',$variant->id)->lockForUpdate()->first();
                if (! $balance || BigDecimal::of($balance->quantity)->isLessThan($required)) {
                    throw ValidationException::withMessages(['stock'=>'Insufficient stock for component '.$variant->sku.'.']);
                }
                $unitCost = BigDecimal::of($balance->average_cost);
                $value = $required->multipliedBy($unitCost)->toScale(4,RoundingMode::HalfUp);
                $newQty = BigDecimal::of($balance->quantity)->minus($required);
                $newValue = BigDecimal::of($balance->value)->minus($value);
                if ($newValue->isNegative()) $newValue = BigDecimal::zero();
                $newValue = $newValue->toScale(4);
                if ($newQty->isZero()) $newValue = BigDecimal::zero();
                $balance->update(['quantity'=>(string)$newQty,'value'=>(string)$newValue,'average_cost'=>$newQty->isZero()?'0.0000':(string)$newValue->dividedBy($newQty,4,RoundingMode::HalfUp)]);
                $total = $total->plus($value);
                $movements[] = [$variant->id, $required->negated(), $unitCost, $value->negated()];
                ProductionOrderLine::create(['order_id'=>$order->id,'variant_id'=>$variant->id,'quantity'=>$required,'unit_cost'=>$unitCost,'value'=>$value]);
            }
            $laborCost = BigDecimal::of($order->labor_cost ?? 0);
            $overheadCost = BigDecimal::of($order->overhead_cost ?? 0);
            $totalCost = $total->plus($laborCost)->plus($overheadCost)->toScale(4, RoundingMode::HalfUp);
            $finishedCost = $totalCost->dividedBy(BigDecimal::of($order->quantity),4,RoundingMode::HalfUp);
            $destWarehouseId = (int) ($order->destination_warehouse_id ?: $order->warehouse_id);
            $outBalance = StockBalance::firstOrCreate(['warehouse_id'=>$destWarehouseId,'variant_id'=>$output->id],['quantity'=>'0.000','value'=>'0.0000','average_cost'=>'0.0000']);
            $outBalance = StockBalance::whereKey($outBalance->id)->lockForUpdate()->firstOrFail();
            $receivedValue = $totalCost;
            $newOutQty = BigDecimal::of($outBalance->quantity)->plus($order->quantity);
            $newOutValue = BigDecimal::of($outBalance->value)->plus($receivedValue);
            $outBalance->update(['quantity'=>(string)$newOutQty,'value'=>(string)$newOutValue,'average_cost'=>(string)$newOutValue->dividedBy($newOutQty,4,RoundingMode::HalfUp)]);
            $movements[] = [$output->id, BigDecimal::of($order->quantity), $finishedCost, $receivedValue];

            $issue = $this->document($user,$order,'production_issue','ISSUE',$movements, $order->warehouse_id);
            $receipt = $this->document($user,$order,'production_receipt','RECEIPT',array_slice($movements,-1), $destWarehouseId);
            $order->update(['status'=>'completed','completed_by'=>$user->id,'material_cost'=>(string)$total,'total_cost'=>(string)$totalCost,'completed_at'=>now()]);

            // Construction BOQ & Site Store Reconciliation Bridge
            if ($order->project_id && ($order->auto_issue_to_site || $order->boq_item_id)) {
                $boq = $order->boq_item_id ? ConstructionBoqItem::where('tenant_id', $user->tenant_id)->find($order->boq_item_id) : null;
                $movementType = ($order->auto_issue_to_site || $order->unit_id) ? 'site_to_unit' : 'main_to_site';
                $desc = trim($output->product->name.' · '.$output->name.($order->specifications ? " [{$order->specifications}]" : ''));
                $costFloat = round((float) (string) $totalCost, 2);
                $unitFloat = round((float) (string) $finishedCost, 2);

                ConstructionSiteIssue::create([
                    'tenant_id' => $user->tenant_id,
                    'project_id' => $order->project_id,
                    'unit_id' => $order->unit_id ?: $boq?->unit_id,
                    'boq_item_id' => $order->boq_item_id,
                    'source_warehouse_id' => $order->warehouse_id,
                    'site_warehouse_id' => $destWarehouseId,
                    'movement_type' => $movementType,
                    'product_variant_id' => $output->id,
                    'item_description' => $desc,
                    'unit_of_measure' => $boq?->unit_of_measure ?: 'unit',
                    'quantity' => (float) $order->quantity,
                    'unit_cost' => $unitFloat,
                    'total_cost' => $costFloat,
                    'issue_date' => now()->toDateString(),
                    'issued_by_name' => $user->name,
                    'received_by_name' => 'Factory Production Dispatch',
                    'reference' => $order->reference,
                    'notes' => 'Auto-reconciled from Manufacturing Order '.$order->reference,
                ]);

                if ($costFloat > 0) {
                    ProjectCost::create([
                        'tenant_id' => $user->tenant_id,
                        'project_id' => $order->project_id,
                        'category' => 'materials',
                        'description' => "Manufactured: {$desc} ({$order->quantity} × {$unitFloat}) [{$order->reference}]",
                        'amount' => $costFloat,
                        'cost_date' => now()->toDateString(),
                        'reference' => $order->reference,
                    ]);
                }
            }

            // Optional Factory QA/QC Inspection Certificate Gate before site installation
            if ($order->project_id && $order->auto_create_qaqc) {
                $seq = ConstructionQaqcCertificate::where('tenant_id', $user->tenant_id)->where('project_id', $order->project_id)->count() + 1;
                ConstructionQaqcCertificate::create([
                    'tenant_id' => $user->tenant_id,
                    'project_id' => $order->project_id,
                    'unit_id' => $order->unit_id,
                    'certificate_number' => sprintf('QAQC-MFG-%03d', $seq),
                    'stage_name' => "Factory QA/QC: {$output->product->name} ({$order->reference})",
                    'inspection_type' => 'material_test',
                    'inspection_date' => now()->toDateString(),
                    'inspector_name' => $user->name,
                    'result' => 'conditional',
                    'notes' => 'Auto-generated upon completion of Manufacturing Order '.$order->reference.'. Verify dimensions, finish & glazing before site installation.',
                ]);
            }

            Audit::record('manufacturing.order_completed',(string)$order->id,['issue_document'=>$issue->id,'receipt_document'=>$receipt->id,'material_cost'=>(string)$total,'total_cost'=>(string)$totalCost,'project_id'=>$order->project_id,'boq_item_id'=>$order->boq_item_id]);
        },3);
    }

    private function document(User $user, ProductionOrder $order, string $type, string $suffix, array $movements, ?int $warehouseId = null): StockDocument
    {
        $whId = $warehouseId ?: $order->warehouse_id;
        $doc = StockDocument::create(['request_id'=>(string)Str::uuid(),'payload_hash'=>hash('sha256',$order->id.'|'.$type),'type'=>$type,'warehouse_id'=>$whId,'actor_id'=>$user->id,'reference'=>$order->reference.'-'.$suffix,'reason'=>'Manufacturing order '.$order->reference,'created_at'=>now()]);
        foreach ($movements as [$variantId,$quantity,$unitCost,$value]) {
            if ($type === 'production_issue' && BigDecimal::of($quantity)->isPositive()) continue;
            StockMovement::create(['document_id'=>$doc->id,'variant_id'=>$variantId,'warehouse_id'=>$whId,'quantity'=>(string)$quantity,'unit_cost'=>(string)$unitCost,'value'=>(string)$value,'created_at'=>now()]);
        }
        return $doc;
    }

    public function cancel(User $user, ProductionOrder $order): void
    {
        InventoryAccess::warehouse($user, $order->warehouse_id);
        abort_unless($order->status === 'planned',422,'Only planned production orders can be cancelled.');
        $order->update(['status'=>'cancelled']);
        Audit::record('manufacturing.order_cancelled',(string)$order->id);
    }
}
