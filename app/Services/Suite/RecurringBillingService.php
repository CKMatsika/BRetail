<?php

namespace App\Services\Suite;

use App\Mail\TradeDocumentMail;
use App\Models\Company;
use App\Models\PosCustomer;
use App\Models\ProductVariant;
use App\Models\RecurringSchedule;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\Audit;
use App\Services\InventoryAccess;
use App\Services\TradeDocuments;
use App\Services\TradeSales;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class RecurringBillingService
{
    public function list(User $user): array
    {
        abort_unless($user->canDo('recurring.view'), 403);

        $schedules = RecurringSchedule::with(['customer:id,name,email', 'warehouse:id,name'])
            ->latest('id')
            ->get()
            ->map(function (RecurringSchedule $s) {
                $amount = collect($s->items ?? [])->sum(fn ($i) => (float) ($i['quantity'] ?? 1) * (float) ($i['unit_price'] ?? 0));

                return [...$s->toArray(), 'estimated_total' => round($amount, 2)];
            });

        $active = $schedules->where('status', 'active');

        return [
            'schedules' => $schedules,
            'stats' => [
                'active' => $active->count(),
                'paused' => $schedules->where('status', 'paused')->count(),
                'monthly_recurring_value' => round((float) $active->sum('estimated_total'), 2),
            ],
            'currency' => Company::first()?->base_currency ?? 'USD',
            'lookups' => [
                'customers' => PosCustomer::orderBy('name')->get(['id', 'name', 'email']),
                'warehouses' => InventoryAccess::warehouses($user)->get(['id', 'name']),
                'variants' => ProductVariant::with('product:id,name')->where('active', true)->get(['id', 'product_id', 'name', 'sku', 'selling_price']),
                'today' => AccountingLedger::today(),
            ],
        ];
    }

    public function store(User $user, array $input): RecurringSchedule
    {
        abort_unless($user->canDo('recurring.manage'), 403);

        $d = Validator::make($input, [
            'name' => 'required|string|max:180',
            'customer_id' => 'required|integer',
            'warehouse_id' => 'required|integer',
            'frequency' => 'required|in:weekly,monthly,quarterly,annually',
            'interval_count' => 'nullable|integer|min:1|max:24',
            'next_run_date' => 'required|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:next_run_date',
            'auto_email' => 'sometimes|boolean',
            'variant_id' => 'required|integer',
            'quantity' => 'required|numeric|gt:0',
            'unit_price' => 'required|numeric|gte:0',
            'notes' => 'nullable|string|max:1500',
        ])->validate();

        PosCustomer::findOrFail((int) $d['customer_id']);
        InventoryAccess::warehouse($user, (int) $d['warehouse_id']);
        $variant = ProductVariant::with('product')->findOrFail((int) $d['variant_id']);

        $schedule = RecurringSchedule::create([
            'name' => trim($d['name']),
            'customer_id' => (int) $d['customer_id'],
            'warehouse_id' => (int) $d['warehouse_id'],
            'frequency' => $d['frequency'],
            'interval_count' => (int) ($d['interval_count'] ?? 1),
            'next_run_date' => $d['next_run_date'],
            'end_date' => $d['end_date'] ?? null,
            'currency' => Company::first()?->base_currency ?? 'USD',
            'auto_email' => (bool) ($d['auto_email'] ?? false),
            'status' => 'active',
            'items' => [[
                'variant_id' => $variant->id,
                'description' => $variant->product->name.' / '.$variant->name,
                'quantity' => (string) $d['quantity'],
                'unit_price' => number_format((float) $d['unit_price'], 2, '.', ''),
                'discount_percent' => '0',
            ]],
            'notes' => $d['notes'] ?? null,
            'created_by' => $user->id,
        ]);

        Audit::record('recurring.schedule_created', (string) $schedule->id, ['name' => $schedule->name]);

        return $schedule;
    }

    public function updateStatus(User $user, int $id, string $status): RecurringSchedule
    {
        abort_unless($user->canDo('recurring.manage'), 403);
        Validator::make(['status' => $status], ['status' => 'required|in:active,paused,completed'])->validate();

        $schedule = RecurringSchedule::findOrFail($id);
        $schedule->update(['status' => $status]);

        return $schedule;
    }

    public function runNow(User $user, int $id): array
    {
        abort_unless($user->canDo('recurring.manage'), 403);
        $schedule = RecurringSchedule::with('customer')->findOrFail($id);

        $today = AccountingLedger::today();
        $due = CarbonImmutable::parse($today)->addDays(14)->toDateString();

        $items = array_map(fn ($i) => [
            'variant_id' => (int) $i['variant_id'],
            'quantity' => (string) $i['quantity'],
            'unit_price' => (string) $i['unit_price'],
            'discount_percent' => (string) ($i['discount_percent'] ?? '0'),
        ], $schedule->items ?? []);

        $sales = app(TradeSales::class);
        $quote = $sales->quote($user, [
            'request_id' => (string) Str::uuid(),
            'warehouse_id' => $schedule->warehouse_id,
            'customer_id' => $schedule->customer_id,
            'date' => $today,
            'due_on' => $due,
            'reference' => 'REC: '.$schedule->name,
            'notes' => $schedule->notes ?: "Recurring billing cycle ({$schedule->frequency})",
            'items' => $items,
        ]);

        // Advance next_run_date
        $next = CarbonImmutable::parse($schedule->next_run_date);
        $interval = max(1, (int) $schedule->interval_count);
        $advanced = match ($schedule->frequency) {
            'weekly' => $next->addWeeks($interval),
            'quarterly' => $next->addMonths(3 * $interval),
            'annually' => $next->addYears($interval),
            default => $next->addMonths($interval),
        };

        $newStatus = ($schedule->end_date && $advanced->toDateString() > $schedule->end_date) ? 'completed' : $schedule->status;

        $schedule->update([
            'last_run_at' => now(),
            'last_document_id' => $quote->id,
            'next_run_date' => $advanced->toDateString(),
            'status' => $newStatus,
        ]);

        // Optional automatic email with Paynow link
        if ($schedule->auto_email && $schedule->customer?->email) {
            $company = Company::firstOrFail();
            $presented = app(TradeDocuments::class)->present($quote);
            $signedUrl = URL::temporarySignedRoute('portal.document.public', now()->addDays(60), ['id' => $quote->id]);
            Mail::to($schedule->customer->email)->send(new TradeDocumentMail(
                $quote,
                $company,
                "{$schedule->name} · {$presented['number']}",
                "Please find your scheduled recurring statement from {$company->name}. You may pay online via Paynow using the link below.",
                $signedUrl,
                $presented
            ));
        }

        Audit::record('recurring.cycle_generated', (string) $schedule->id, ['document_id' => $quote->id]);

        return [
            'document' => $quote,
            'message' => "Generated {$quote->number} for {$schedule->customer?->name} (next cycle: {$advanced->toDateString()}).",
        ];
    }

    public function delete(User $user, int $id): void
    {
        abort_unless($user->canDo('recurring.manage'), 403);
        RecurringSchedule::findOrFail($id)->delete();
    }
}
