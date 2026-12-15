<?php

namespace App\Http\Controllers;

use App\Models\FiscalApiKey;
use App\Models\FiscalCurrencyMapping;
use App\Models\FiscalDay;
use App\Models\FiscalDevice;
use App\Models\FiscalReceipt;
use App\Models\FiscalTaxMapping;
use App\Models\TradeDocument;
use App\Services\Fiscal\FiscalisationService;
use App\Services\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FiscalisationController extends Controller
{
    public function __construct(
        private readonly FiscalisationService $service,
        private readonly \App\Services\Fiscal\FdmsCryptoService $crypto,
    ) {
    }

    public function data(Request $request): JsonResponse
    {
        $devices = FiscalDevice::with(['taxMappings', 'currencyMappings', 'apiKeys'])
            ->orderByDesc('id')
            ->get();

        $activeDeviceId = $request->integer('device_id') ?: $devices->first()?->id;
        $activeDevice = $devices->firstWhere('id', $activeDeviceId) ?: $devices->first();

        $fiscalDays = $activeDevice
            ? FiscalDay::where('fiscal_device_id', $activeDevice->id)->orderByDesc('fiscal_day_no')->limit(30)->get()
            : collect();

        $receipts = $activeDevice
            ? FiscalReceipt::where('fiscal_device_id', $activeDevice->id)->orderByDesc('receipt_global_no')->limit(60)->get()
            : collect();

        $liveCounters = ($activeDevice && $activeDevice->fiscal_day_status === 'FiscalDayOpened')
            ? $this->service->computeDayCounters($activeDevice, $activeDevice->current_fiscal_day_no)
            : [];

        // Optionally fetch recent Betterlink One invoices if TradeDocument table has rows for this tenant
        $unfiscalisedInvoices = [];
        try {
            $fiscalisedDocIds = FiscalReceipt::whereNotNull('trade_document_id')
                ->where('status', 'fiscalised')
                ->pluck('trade_document_id')
                ->all();

            $unfiscalisedInvoices = TradeDocument::current()
                ->whereIn('kind', ['invoice', 'credit_note'])
                ->whereNotIn('id', $fiscalisedDocIds)
                ->orderByDesc('id')
                ->limit(25)
                ->get(['id', 'number', 'kind', 'party_name', 'total', 'date', 'currency_snapshot'])
                ->map(fn ($d) => [
                    'id' => $d->id,
                    'number' => $d->number,
                    'type' => $d->kind,
                    'customer_name' => $d->party_name ?? 'Walk-in',
                    'currency' => is_array($d->currency_snapshot) ? ($d->currency_snapshot['currency'] ?? 'USD') : 'USD',
                    'total' => (float) $d->total,
                    'date' => $d->date,
                    'status' => 'issued',
                ]);
        } catch (\Throwable) {
            $unfiscalisedInvoices = [];
        }

        return response()->json([
            'devices' => $devices,
            'active_device' => $activeDevice,
            'fiscal_days' => $fiscalDays,
            'receipts' => $receipts,
            'live_counters' => $liveCounters,
            'unfiscalised_invoices' => $unfiscalisedInvoices,
            'supported_currencies' => FiscalisationService::SUPPORTED_CURRENCIES,
            'api_base_url' => url('/api/v1/fiscal'),
        ]);
    }

    public function registerDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'integer', 'min:1'],
            'serial_no' => ['required', 'string', 'max:60'],
            'activation_key' => ['nullable', 'string', 'max:20'],
            'model_name' => ['nullable', 'string', 'max:80'],
            'model_version' => ['nullable', 'string', 'max:30'],
            'environment' => ['required', 'in:simulator,test,production'],
            'operating_mode' => ['nullable', 'in:Online,Offline'],
            'key_algorithm' => ['nullable', 'in:ECC,RSA'],
            'taxpayer_name' => ['nullable', 'string', 'max:250'],
            'taxpayer_tin' => ['nullable', 'string', 'max:20'],
            'vat_number' => ['nullable', 'string', 'max:20'],
            'branch_name' => ['nullable', 'string', 'max:250'],
            'webhook_url' => ['nullable', 'url', 'max:500'],
            'auto_fiscalise_sales' => ['nullable', 'boolean'],
        ]);

        try {
            $device = $this->service->registerDevice((int) app(TenantContext::class)->id, $data);

            return response()->json(['device' => $device], 201);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function updateDevice(Request $request, int $id): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        $data = $request->validate([
            'webhook_url' => ['nullable', 'url', 'max:500'],
            'auto_fiscalise_sales' => ['nullable', 'boolean'],
            'operating_mode' => ['nullable', 'in:Online,Offline'],
        ]);

        $device->update($data);

        return response()->json(['device' => $device->fresh()]);
    }

    public function syncConfig(int $id): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        try {
            $device = $this->service->syncConfig($device);
            $ping = $this->service->ping($device);

            return response()->json(['device' => $device, 'ping' => $ping]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function renewCertificate(int $id): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        try {
            $device = $this->service->renewCertificate($device);

            return response()->json(['device' => $device]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function serverCertificate(int $id): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        try {
            return response()->json($this->service->fetchServerCertificate($device));
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function openDay(int $id): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        try {
            $day = $this->service->openDay($device);

            return response()->json(['fiscal_day' => $day, 'device' => $device->fresh()], 201);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function closeDay(int $id): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        try {
            $day = $this->service->closeDay($device);

            return response()->json(['fiscal_day' => $day, 'device' => $device->fresh()]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function submitReceipt(Request $request, int $id): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        $data = $request->validate([
            'receipt_type' => ['required', 'in:FiscalInvoice,CreditNote,DebitNote'],
            'invoice_no' => ['nullable', 'string', 'max:60'],
            'currency' => ['required', 'string', 'max:10'],
            'tax_inclusive' => ['nullable', 'boolean'],
            'print_form' => ['nullable', 'in:InvoiceA4,Receipt48'],
            'payment_method' => ['nullable', 'string', 'max:30'],
            'receipt_notes' => ['nullable', 'string', 'max:500'],
            'buyer_data' => ['nullable', 'array'],
            'credit_debit_note' => ['nullable', 'array'],
            'offline' => ['nullable', 'boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.name' => ['required', 'string', 'max:200'],
            'lines.*.hs_code' => ['required', 'string', 'max:12'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['required', 'numeric'],
            'lines.*.tax_code' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $receipt = $this->service->submitReceipt($device, $data);

            return response()->json(['receipt' => $receipt], 201);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function fiscaliseTradeDocument(Request $request, int $id, int $docId): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        $doc = TradeDocument::findOrFail($docId);
        $hsCode = $request->input('hs_code', '99000000');

        try {
            $receipt = $this->service->fiscaliseTradeDocument($device, $doc, $hsCode);

            return response()->json(['receipt' => $receipt], 201);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function receiptPdf(Request $request, int $id)
    {
        $receipt = FiscalReceipt::with('device')->findOrFail($id);
        $format = $request->query('format', $receipt->print_form ?: 'InvoiceA4');
        $view = $format === 'Receipt48' ? 'fiscal.receipt-48' : 'fiscal.invoice-a4';

        $qrImage = $receipt->qr_url ? $this->crypto->generateQrDataUri($receipt->qr_url) : null;

        $pdf = Pdf::loadView($view, [
            'receipt' => $receipt,
            'device' => $receipt->device,
            'qrImage' => $qrImage,
        ]);

        if ($format === 'Receipt48') {
            $pdf->setPaper([0, 0, 226.77, 650], 'portrait');
        } else {
            $pdf->setPaper('a4', 'portrait');
        }

        $filename = 'Fiscal-'.$receipt->invoice_no.'.pdf';

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function zReportPdf(Request $request, int $id)
    {
        $fiscalDay = FiscalDay::with('device')->findOrFail($id);
        $isXReport = $fiscalDay->status !== 'FiscalDayClosed';
        $counters = $fiscalDay->counters ?: $this->service->computeDayCounters($fiscalDay->device, $fiscalDay->fiscal_day_no);

        $pdf = Pdf::loadView('fiscal.z-report', [
            'fiscalDay' => $fiscalDay,
            'device' => $fiscalDay->device,
            'counters' => $counters,
            'isXReport' => $isXReport,
        ])->setPaper('a4', 'portrait');

        $prefix = $isXReport ? 'X-Report' : 'Z-Report';
        $filename = "{$prefix}-Device-{$fiscalDay->device->device_id}-Day-{$fiscalDay->fiscal_day_no}.pdf";

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function offlineFile(int $id): JsonResponse
    {
        $fiscalDay = FiscalDay::with('device')->findOrFail($id);
        $payload = $this->service->exportOfflineFile($fiscalDay->device, $fiscalDay->fiscal_day_no);

        return response()->json($payload);
    }

    public function submitOfflineFile(int $id): JsonResponse
    {
        $fiscalDay = FiscalDay::with('device')->findOrFail($id);
        try {
            $result = $this->service->submitOfflineFile($fiscalDay->device, $fiscalDay->fiscal_day_no);

            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function storeTaxMapping(Request $request, int $id): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        $data = $request->validate([
            'source_code' => ['required', 'string', 'max:50'],
            'tax_id' => ['required', 'integer', 'min:1'],
            'tax_code' => ['required', 'string', 'max:10'],
            'tax_name' => ['required', 'string', 'max:100'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_exempt' => ['nullable', 'boolean'],
        ]);

        $mapping = FiscalTaxMapping::updateOrCreate(
            ['fiscal_device_id' => $device->id, 'source_code' => strtoupper(trim($data['source_code']))],
            [
                'tenant_id' => $device->tenant_id,
                'tax_id' => $data['tax_id'],
                'tax_code' => $data['tax_code'],
                'tax_name' => $data['tax_name'],
                'tax_percent' => ! empty($data['is_exempt']) ? null : ($data['tax_percent'] ?? 0),
                'is_exempt' => (bool) ($data['is_exempt'] ?? false),
            ]
        );

        return response()->json(['mapping' => $mapping], 201);
    }

    public function deleteTaxMapping(int $id): JsonResponse
    {
        FiscalTaxMapping::findOrFail($id)->delete();

        return response()->json(['deleted' => true]);
    }

    public function storeCurrencyMapping(Request $request, int $id): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        $data = $request->validate([
            'source_currency' => ['required', 'string', 'max:20'],
            'zimra_currency' => ['required', 'string', 'max:10'],
        ]);

        $mapping = FiscalCurrencyMapping::updateOrCreate(
            ['fiscal_device_id' => $device->id, 'source_currency' => strtoupper(trim($data['source_currency']))],
            [
                'tenant_id' => $device->tenant_id,
                'zimra_currency' => strtoupper(trim($data['zimra_currency'])),
                'active' => true,
            ]
        );

        return response()->json(['mapping' => $mapping], 201);
    }

    public function deleteCurrencyMapping(int $id): JsonResponse
    {
        FiscalCurrencyMapping::findOrFail($id)->delete();

        return response()->json(['deleted' => true]);
    }

    public function createApiKey(Request $request, int $id): JsonResponse
    {
        $device = FiscalDevice::findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'app_name' => ['nullable', 'string', 'max:80'],
        ]);

        $created = $this->service->createApiKey($device, $data['name'], $data['app_name'] ?? 'CustomApp');

        return response()->json([
            'id' => $created['record']->id,
            'name' => $created['record']->name,
            'app_name' => $created['record']->app_name,
            'api_key' => $created['api_key'],
            'api_secret' => $created['api_secret'],
        ], 201);
    }

    public function revokeApiKey(int $id): JsonResponse
    {
        FiscalApiKey::findOrFail($id)->delete();

        return response()->json(['revoked' => true]);
    }
}
