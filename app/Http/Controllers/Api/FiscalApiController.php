<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FiscalCurrencyMapping;
use App\Models\FiscalDay;
use App\Models\FiscalDevice;
use App\Models\FiscalReceipt;
use App\Models\FiscalTaxMapping;
use App\Services\Fiscal\FiscalisationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public Developer REST API for Standalone Virtual Fiscalisation (/api/v1/fiscal/*).
 * Designed with Fiscal Harmony API parity so external ERPs (Xero, QuickBooks, Sage, Odoo, Excel, Custom Apps)
 * can fiscalise invoices, credit notes, fetch QR/verification codes, and download Z-Reports.
 */
class FiscalApiController extends Controller
{
    public function __construct(
        private readonly FiscalisationService $service,
        private readonly \App\Services\Fiscal\FdmsCryptoService $crypto,
    ) {
    }

    private function device(Request $request): FiscalDevice
    {
        return $request->attributes->get('fiscal_device');
    }

    public function profile(Request $request): JsonResponse
    {
        $d = $this->device($request);

        return response()->json([
            'taxpayerName' => $d->taxpayer_name,
            'taxpayerTIN' => $d->taxpayer_tin,
            'vatNumber' => $d->vat_number,
            'branchName' => $d->branch_name,
            'branchAddress' => $d->branch_address,
            'branchContacts' => $d->branch_contacts,
            'environment' => $d->environment,
        ]);
    }

    public function deviceStatus(Request $request): JsonResponse
    {
        $d = $this->device($request)->fresh();

        return response()->json([
            'deviceId' => $d->device_id,
            'serialNo' => $d->serial_no,
            'modelName' => $d->model_name,
            'modelVersion' => $d->model_version,
            'status' => $d->status,
            'operatingMode' => $d->operating_mode,
            'fiscalDayNo' => $d->current_fiscal_day_no,
            'fiscalDayStatus' => $d->fiscal_day_status,
            'fiscalDayOpenedAt' => $d->fiscal_day_opened_at?->toIso8601String(),
            'lastReceiptGlobalNo' => $d->last_receipt_global_no,
            'lastReceiptCounter' => $d->last_receipt_counter,
            'certificateValidTill' => $d->certificate_valid_till?->toIso8601String(),
            'applicableTaxes' => $d->applicable_taxes,
        ]);
    }

    public function openDay(Request $request): JsonResponse
    {
        try {
            $day = $this->service->openDay($this->device($request));

            return response()->json([
                'fiscalDayNo' => $day->fiscal_day_no,
                'status' => $day->status,
                'openedAt' => $day->opened_at?->toIso8601String(),
            ], 201);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function closeDay(Request $request): JsonResponse
    {
        try {
            $day = $this->service->closeDay($this->device($request));

            return response()->json([
                'fiscalDayNo' => $day->fiscal_day_no,
                'status' => $day->status,
                'closedAt' => $day->closed_at?->toIso8601String(),
                'receiptCount' => $day->receipt_count,
                'counters' => $day->counters,
                'deviceSignature' => $day->device_signature,
                'serverSignature' => $day->server_signature,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function submitInvoice(Request $request): JsonResponse
    {
        return $this->handleSubmission($request, 'FiscalInvoice');
    }

    public function submitCreditNote(Request $request): JsonResponse
    {
        return $this->handleSubmission($request, 'CreditNote');
    }

    private function handleSubmission(Request $request, string $receiptType): JsonResponse
    {
        $device = $this->device($request);

        // Auto-open fiscal day if configured or requested when closed
        if ($device->fiscal_day_status !== 'FiscalDayOpened' && $request->boolean('autoOpenDay', false)) {
            $this->service->openDay($device);
            $device = $device->fresh();
        }

        // Accept both Fiscal Harmony camelCase and Betterlink One snake_case payloads
        $linesInput = $request->input('lines', $request->input('lineItems', []));
        $normalizedLines = [];
        foreach ($linesInput as $line) {
            $normalizedLines[] = [
                'name' => $line['name'] ?? $line['description'] ?? $line['itemName'] ?? 'Item',
                'hs_code' => $line['hs_code'] ?? $line['hsCode'] ?? $line['HSCode'] ?? '',
                'quantity' => $line['quantity'] ?? 1,
                'unit_price' => $line['unit_price'] ?? $line['unitPrice'] ?? $line['price'] ?? 0,
                'line_total' => $line['line_total'] ?? $line['lineTotal'] ?? null,
                'tax_code' => $line['tax_code'] ?? $line['taxCode'] ?? 'VAT15',
                'tax_percent' => $line['tax_percent'] ?? $line['taxPercent'] ?? null,
            ];
        }

        $buyer = $request->input('buyer_data', $request->input('buyerContact'));

        try {
            $receipt = $this->service->submitReceipt($device, [
                'receipt_type' => $receiptType,
                'invoice_no' => $request->input('invoice_no', $request->input('invoiceNumber')),
                'external_ref' => $request->input('external_ref', $request->input('reference')),
                'currency' => $request->input('currency', 'USD'),
                'tax_inclusive' => $request->boolean('tax_inclusive', $request->boolean('taxInclusive', true)),
                'print_form' => $request->input('print_form', $request->input('printForm', 'InvoiceA4')),
                'payment_method' => $request->input('payment_method', $request->input('paymentMethod', 'Cash')),
                'payments' => $request->input('payments'),
                'buyer_data' => is_array($buyer) ? $buyer : null,
                'credit_debit_note' => $request->input('credit_debit_note', $request->input('creditNoteRef')),
                'receipt_notes' => $request->input('receipt_notes', $request->input('notes')),
                'lines' => $normalizedLines,
            ]);

            return response()->json($this->formatReceiptResponse($receipt), 201);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function transactionStatus(Request $request, int $id): JsonResponse
    {
        $device = $this->device($request);
        $receipt = FiscalReceipt::where('fiscal_device_id', $device->id)->findOrFail($id);

        return response()->json($this->formatReceiptResponse($receipt));
    }

    public function transactionPdf(Request $request, int $id)
    {
        $device = $this->device($request);
        $receipt = FiscalReceipt::where('fiscal_device_id', $device->id)->findOrFail($id);
        $format = $request->query('format', $receipt->print_form ?: 'InvoiceA4');
        $view = $format === 'Receipt48' ? 'fiscal.receipt-48' : 'fiscal.invoice-a4';

        $qrImage = $receipt->qr_url ? $this->crypto->generateQrDataUri($receipt->qr_url) : null;

        $pdf = Pdf::loadView($view, ['receipt' => $receipt, 'device' => $device, 'qrImage' => $qrImage])
            ->setPaper($format === 'Receipt48' ? [0, 0, 226.77, 650] : 'a4', 'portrait');

        return $pdf->download('Fiscal-'.$receipt->invoice_no.'.pdf');
    }

    public function zReports(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $days = FiscalDay::where('fiscal_device_id', $device->id)
            ->orderByDesc('fiscal_day_no')
            ->paginate($request->integer('per_page', 20));

        return response()->json($days);
    }

    public function zReportShow(Request $request, int $fiscalDay): JsonResponse
    {
        $device = $this->device($request);
        $day = FiscalDay::where('fiscal_device_id', $device->id)
            ->where('fiscal_day_no', $fiscalDay)
            ->firstOrFail();

        $counters = $day->counters ?: $this->service->computeDayCounters($device, $day->fiscal_day_no);

        return response()->json([
            'fiscalDayNo' => $day->fiscal_day_no,
            'status' => $day->status,
            'openedAt' => $day->opened_at?->toIso8601String(),
            'closedAt' => $day->closed_at?->toIso8601String(),
            'receiptCount' => $day->receipt_count,
            'counters' => $counters,
            'deviceSignature' => $day->device_signature,
            'serverSignature' => $day->server_signature,
        ]);
    }

    public function zReportDownload(Request $request, int $fiscalDay)
    {
        $device = $this->device($request);
        $day = FiscalDay::where('fiscal_device_id', $device->id)
            ->where('fiscal_day_no', $fiscalDay)
            ->firstOrFail();

        $isXReport = $day->status !== 'FiscalDayClosed';
        $counters = $day->counters ?: $this->service->computeDayCounters($device, $day->fiscal_day_no);

        $pdf = Pdf::loadView('fiscal.z-report', [
            'fiscalDay' => $day,
            'device' => $device,
            'counters' => $counters,
            'isXReport' => $isXReport,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("Z-Report-Day-{$day->fiscal_day_no}.pdf");
    }

    public function taxMappings(Request $request): JsonResponse
    {
        return response()->json([
            'data' => FiscalTaxMapping::where('fiscal_device_id', $this->device($request)->id)->get(),
        ]);
    }

    public function upsertTaxMapping(Request $request): JsonResponse
    {
        $device = $this->device($request);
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

        return response()->json(['data' => $mapping], 201);
    }

    public function currencyMappings(Request $request): JsonResponse
    {
        return response()->json([
            'data' => FiscalCurrencyMapping::where('fiscal_device_id', $this->device($request)->id)->get(),
        ]);
    }

    public function upsertCurrencyMapping(Request $request): JsonResponse
    {
        $device = $this->device($request);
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

        return response()->json(['data' => $mapping], 201);
    }

    public function supportedCurrencies(): JsonResponse
    {
        return response()->json([
            'currencies' => FiscalisationService::SUPPORTED_CURRENCIES,
        ]);
    }

    private function formatReceiptResponse(FiscalReceipt $receipt): array
    {
        return [
            'id' => $receipt->id,
            'status' => $receipt->status,
            'validationColor' => $receipt->validation_color,
            'receiptType' => $receipt->receipt_type,
            'invoiceNumber' => $receipt->invoice_no,
            'fiscalDayNo' => $receipt->fiscal_day_no,
            'receiptCounter' => $receipt->receipt_counter,
            'receiptGlobalNo' => $receipt->receipt_global_no,
            'fdmsReceiptId' => $receipt->fdms_receipt_id,
            'currency' => $receipt->currency,
            'total' => $receipt->receipt_total,
            'qrUrl' => $receipt->qr_url,
            'qrData' => $receipt->qr_data,
            'verificationCode' => $receipt->verification_code,
            'deviceHash' => $receipt->device_hash,
            'errorMessage' => $receipt->error_message,
            'pdfUrl' => url("/api/v1/fiscal/transactions/{$receipt->id}/pdf"),
        ];
    }
}
