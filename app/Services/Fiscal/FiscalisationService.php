<?php

namespace App\Services\Fiscal;

use App\Models\FiscalApiKey;
use App\Models\FiscalCurrencyMapping;
use App\Models\FiscalDay;
use App\Models\FiscalDevice;
use App\Models\FiscalReceipt;
use App\Models\FiscalTaxMapping;
use App\Models\TradeDocument;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class FiscalisationService
{
    public const SUPPORTED_CURRENCIES = ['USD', 'ZWG', 'ZWL', 'ZAR', 'GBP', 'EUR', 'BWP'];

    public function __construct(
        private readonly FdmsCryptoService $crypto,
        private readonly FdmsClient $client,
    ) {
    }

    /**
     * Create and register a Virtual Fiscal Device with ZIMRA FDMS (or Simulator).
     */
    public function registerDevice(int $tenantId, array $data): FiscalDevice
    {
        $deviceId = (int) $data['device_id'];
        $serialNo = trim((string) $data['serial_no']);
        $environment = in_array($data['environment'] ?? 'simulator', ['simulator', 'test', 'production'], true)
            ? $data['environment']
            : 'simulator';

        $keyBundle = $this->crypto->generateKeyAndCsr(
            $deviceId,
            $serialNo,
            $data['key_algorithm'] ?? 'ECC'
        );

        $device = FiscalDevice::updateOrCreate(
            ['tenant_id' => $tenantId, 'device_id' => $deviceId],
            [
                'branch_id' => $data['branch_id'] ?? null,
                'serial_no' => $serialNo,
                'activation_key' => $data['activation_key'] ?? 'SIMKEY01',
                'model_name' => $data['model_name'] ?? 'BetterlinkOne-VFD',
                'model_version' => $data['model_version'] ?? '1.0',
                'environment' => $environment,
                'operating_mode' => $data['operating_mode'] ?? 'Online',
                'key_algorithm' => $data['key_algorithm'] ?? 'ECC',
                'taxpayer_name' => $data['taxpayer_name'] ?? null,
                'taxpayer_tin' => $data['taxpayer_tin'] ?? null,
                'vat_number' => $data['vat_number'] ?? null,
                'branch_name' => $data['branch_name'] ?? null,
                'branch_address' => $data['branch_address'] ?? null,
                'branch_contacts' => $data['branch_contacts'] ?? null,
                'private_key_encrypted' => $keyBundle['private_key_encrypted'],
                'csr_pem' => $keyBundle['csr_pem'],
                'auto_fiscalise_sales' => (bool) ($data['auto_fiscalise_sales'] ?? false),
                'webhook_url' => $data['webhook_url'] ?? null,
                'webhook_secret' => $data['webhook_secret'] ?? Str::random(32),
                'status' => 'pending',
            ]
        );

        // Register device with FDMS / Simulator to obtain client certificate
        $reg = $this->client->registerDevice($device, $keyBundle['csr_pem']);
        $device->certificate_pem = $reg['certificate'] ?? null;
        $device->status = 'active';
        $device->save();

        // Sync taxpayer configuration & applicable taxes
        $this->syncConfig($device);

        // Seed default Zimbabwe tax & currency mappings if empty
        $this->seedDefaultMappings($device);

        return $device->fresh();
    }

    /**
     * Sync device configuration from FDMS (taxpayer details, QR URL, applicable taxes).
     */
    public function syncConfig(FiscalDevice $device): FiscalDevice
    {
        $cfg = $this->client->getConfig($device);

        $device->update([
            'taxpayer_name' => $cfg['taxPayerName'] ?? $device->taxpayer_name,
            'taxpayer_tin' => $cfg['taxPayerTIN'] ?? $device->taxpayer_tin,
            'vat_number' => $cfg['vatNumber'] ?? $device->vat_number,
            'branch_name' => $cfg['deviceBranchName'] ?? $device->branch_name,
            'branch_address' => $cfg['deviceBranchAddress'] ?? $device->branch_address,
            'branch_contacts' => $cfg['deviceBranchContacts'] ?? $device->branch_contacts,
            'operating_mode' => $cfg['deviceOperatingMode'] ?? $device->operating_mode,
            'applicable_taxes' => $cfg['applicableTaxes'] ?? $device->applicable_taxes,
            'certificate_valid_till' => isset($cfg['certificateValidTill']) ? now()->parse($cfg['certificateValidTill']) : $device->certificate_valid_till,
            'qr_url' => $cfg['qrUrl'] ?? ($device->environment === 'production' ? 'https://fdms.zimra.co.zw' : 'https://fdmstest.zimra.co.zw'),
            'last_ping_at' => now(),
        ]);

        return $device->fresh();
    }

    public function ping(FiscalDevice $device): array
    {
        $res = $this->client->ping($device);
        $device->update(['last_ping_at' => now()]);

        return $res;
    }

    /**
     * Renew device mTLS certificate via ZIMRA FDMS IssueCertificate (Section 4.5).
     */
    public function renewCertificate(FiscalDevice $device): FiscalDevice
    {
        if ($device->status !== 'active') {
            throw new RuntimeException('Device must be active to renew its certificate.');
        }

        $keyBundle = $this->crypto->generateKeyAndCsr(
            $device->device_id,
            $device->serial_no,
            $device->key_algorithm ?: 'ECC'
        );

        // IssueCertificate authenticates with the EXISTING client certificate
        $res = $this->client->issueCertificate($device, $keyBundle['csr_pem']);
        if (empty($res['certificate'])) {
            throw new RuntimeException('FDMS did not return a renewed certificate.');
        }

        $device->update([
            'private_key_encrypted' => $keyBundle['private_key_encrypted'],
            'csr_pem' => $keyBundle['csr_pem'],
            'certificate_pem' => $res['certificate'],
        ]);

        return $this->syncConfig($device->fresh());
    }

    /**
     * Fetch ZIMRA FDMS server certificate for server signature verification.
     */
    public function fetchServerCertificate(FiscalDevice $device, ?string $thumbprint = null): array
    {
        return $this->client->getServerCertificate($device, $thumbprint);
    }

    /**
     * Open a new fiscal day on FDMS.
     */
    public function openDay(FiscalDevice $device): FiscalDay
    {
        if ($device->status !== 'active') {
            throw new RuntimeException('Device must be active before opening a fiscal day.');
        }

        if ($device->fiscal_day_status === 'FiscalDayOpened') {
            throw new RuntimeException('Fiscal day #'.$device->current_fiscal_day_no.' is already open.');
        }

        return DB::transaction(function () use ($device) {
            $nextDayNo = $device->current_fiscal_day_no + 1;
            $openedAt = now();

            $res = $this->client->openDay($device, $nextDayNo, $openedAt->format('Y-m-d\TH:i:s'));
            $dayNo = (int) ($res['fiscalDayNo'] ?? $nextDayNo);

            $fiscalDay = FiscalDay::create([
                'tenant_id' => $device->tenant_id,
                'fiscal_device_id' => $device->id,
                'fiscal_day_no' => $dayNo,
                'status' => 'FiscalDayOpened',
                'opened_at' => $openedAt,
                'receipt_count' => 0,
            ]);

            $device->update([
                'current_fiscal_day_no' => $dayNo,
                'fiscal_day_status' => 'FiscalDayOpened',
                'fiscal_day_opened_at' => $openedAt,
                'last_receipt_counter' => 0,
                'last_receipt_hash' => null,
            ]);

            return $fiscalDay;
        });
    }

    /**
     * Submit a fiscal invoice, credit note, or debit note to ZIMRA FDMS.
     */
    public function submitReceipt(FiscalDevice $device, array $payload): FiscalReceipt
    {
        if ($device->status !== 'active') {
            throw new RuntimeException('Fiscal device is not active.');
        }

        if ($device->fiscal_day_status !== 'FiscalDayOpened') {
            throw new RuntimeException('No open fiscal day. Open a fiscal day before submitting receipts.');
        }

        $receiptType = $payload['receipt_type'] ?? 'FiscalInvoice';
        if (! in_array($receiptType, ['FiscalInvoice', 'CreditNote', 'DebitNote'], true)) {
            throw new InvalidArgumentException('Invalid receipt_type. Allowed: FiscalInvoice, CreditNote, DebitNote.');
        }

        // ZIMRA FDMS v7.2 mandatory CreditNote / DebitNote validation
        if (in_array($receiptType, ['CreditNote', 'DebitNote'], true)) {
            $cdn = $payload['credit_debit_note'] ?? null;
            $hasRef = is_array($cdn) && (
                ! empty($cdn['receiptID'])
                || (! empty($cdn['receiptGlobalNo']) && ! empty($cdn['fiscalDayNo']))
            );
            if (! $hasRef) {
                throw new InvalidArgumentException("{$receiptType} requires credit_debit_note referencing the original fiscalised invoice (receiptID or receiptGlobalNo + fiscalDayNo).");
            }
            if (trim((string) ($payload['receipt_notes'] ?? '')) === '') {
                throw new InvalidArgumentException("{$receiptType} requires receipt_notes specifying the reason for the adjustment.");
            }
        }

        $currency = $this->resolveCurrency($device, (string) ($payload['currency'] ?? 'USD'));
        $taxInclusive = array_key_exists('tax_inclusive', $payload) ? (bool) $payload['tax_inclusive'] : true;
        $rawLines = $payload['lines'] ?? [];
        if (empty($rawLines)) {
            throw new InvalidArgumentException('At least one line item is required.');
        }

        $isVatPayer = ! empty($device->vat_number);
        $normalizedLines = [];
        $taxBuckets = [];
        $computedTotal = 0.0;

        foreach ($rawLines as $idx => $line) {
            $name = trim((string) ($line['name'] ?? $line['description'] ?? 'Item '.($idx + 1)));
            $qty = (float) ($line['quantity'] ?? 1);
            $unitPrice = (float) ($line['unit_price'] ?? $line['price'] ?? 0);
            $lineTotal = isset($line['line_total']) ? (float) $line['line_total'] : round($qty * $unitPrice, 2);

            // Credit notes carry negative values in ZIMRA FDMS v7.2
            if ($receiptType === 'CreditNote' && $lineTotal > 0) {
                $lineTotal = -abs($lineTotal);
                $unitPrice = -abs($unitPrice);
            }

            $taxInfo = $this->resolveTax($device, $line);

            // Mandatory HSCode validation (ZIMRA mandatory since April 2025)
            $hsCode = preg_replace('/\D/', '', (string) ($line['hs_code'] ?? $line['receiptLineHSCode'] ?? ''));
            if (! in_array(strlen($hsCode), [4, 8], true)) {
                throw new InvalidArgumentException("Line '". $name ."' requires a valid 4-digit or 8-digit HSCode.");
            }
            if ($isVatPayer && ($taxInfo['is_exempt'] || (float) ($taxInfo['tax_percent'] ?? 0) === 0.0) && strlen($hsCode) !== 8) {
                throw new InvalidArgumentException("Line '". $name ."' is zero-rated/exempt for a VAT taxpayer and requires an 8-digit HSCode.");
            }

            // Compute tax & sales amount with tax
            $taxPct = $taxInfo['tax_percent'];
            if ($taxInfo['is_exempt'] || $taxPct === null || (float) $taxPct === 0.0) {
                $lineTaxAmount = 0.0;
                $lineSalesWithTax = round($lineTotal, 2);
            } elseif ($taxInclusive) {
                $lineSalesWithTax = round($lineTotal, 2);
                $lineTaxAmount = round($lineSalesWithTax * ($taxPct / (100 + $taxPct)), 2);
            } else {
                $lineTaxAmount = round($lineTotal * ($taxPct / 100), 2);
                $lineSalesWithTax = round($lineTotal + $lineTaxAmount, 2);
            }

            $computedTotal = round($computedTotal + $lineSalesWithTax, 2);

            $normalizedLines[] = [
                'receiptLineType' => $line['line_type'] ?? 'Sale',
                'receiptLineNo' => $idx + 1,
                'receiptLineHSCode' => $hsCode,
                'receiptLineName' => Str::limit($name, 200, ''),
                'receiptLinePrice' => round($unitPrice, 2),
                'receiptLineQuantity' => round($qty, 4),
                'receiptLineTotal' => round($lineTotal, 2),
                'taxCode' => $taxInfo['tax_code'],
                'taxPercent' => $taxInfo['is_exempt'] ? null : $taxPct,
                'taxID' => $taxInfo['tax_id'],
            ];

            $bucketKey = $taxInfo['tax_id'].'|'.$taxInfo['tax_code'];
            if (! isset($taxBuckets[$bucketKey])) {
                $taxBuckets[$bucketKey] = [
                    'taxCode' => $taxInfo['tax_code'],
                    'taxPercent' => $taxInfo['is_exempt'] ? null : $taxPct,
                    'taxID' => $taxInfo['tax_id'],
                    'taxAmount' => 0.0,
                    'salesAmountWithTax' => 0.0,
                ];
            }
            $taxBuckets[$bucketKey]['taxAmount'] = round($taxBuckets[$bucketKey]['taxAmount'] + $lineTaxAmount, 2);
            $taxBuckets[$bucketKey]['salesAmountWithTax'] = round($taxBuckets[$bucketKey]['salesAmountWithTax'] + $lineSalesWithTax, 2);
        }

        $receiptTaxes = array_values($taxBuckets);
        $receiptTotal = round($computedTotal, 2);

        $payments = $payload['payments'] ?? [
            ['moneyTypeCode' => $payload['payment_method'] ?? 'Cash', 'paymentAmount' => $receiptTotal],
        ];
        $normalizedPayments = array_map(function ($p) use ($receiptType, $receiptTotal) {
            $amt = round((float) ($p['paymentAmount'] ?? $p['amount'] ?? $receiptTotal), 2);
            if ($receiptType === 'CreditNote' && $amt > 0) {
                $amt = -abs($amt);
            }

            return [
                'moneyTypeCode' => $this->normalizeMoneyType((string) ($p['moneyTypeCode'] ?? $p['method'] ?? 'Cash')),
                'paymentAmount' => $amt,
            ];
        }, $payments);

        return DB::transaction(function () use (
            $device, $payload, $receiptType, $currency, $taxInclusive,
            $normalizedLines, $receiptTaxes, $normalizedPayments, $receiptTotal
        ) {
            // Lock device row for strict sequential counter & hash chain integrity
            $lockedDevice = FiscalDevice::withoutGlobalScopes()->where('id', $device->id)->lockForUpdate()->firstOrFail();

            $fiscalDay = FiscalDay::withoutGlobalScopes()
                ->where('fiscal_device_id', $lockedDevice->id)
                ->where('fiscal_day_no', $lockedDevice->current_fiscal_day_no)
                ->first();

            $receiptCounter = $lockedDevice->last_receipt_counter + 1;
            $receiptGlobalNo = $lockedDevice->last_receipt_global_no + 1;
            $previousHash = $receiptCounter === 1 ? null : $lockedDevice->last_receipt_hash;
            $receiptDate = isset($payload['receipt_date']) ? now()->parse($payload['receipt_date']) : now();
            $invoiceNo = trim((string) ($payload['invoice_no'] ?? ('VFD-'.$lockedDevice->current_fiscal_day_no.'-'.$receiptGlobalNo)));

            $sigString = $this->crypto->buildReceiptSignatureString(
                $lockedDevice->device_id,
                $receiptType,
                $currency,
                $receiptGlobalNo,
                $receiptDate,
                $receiptTotal,
                $receiptTaxes,
                $previousHash
            );

            $deviceSig = $this->crypto->signReceipt($sigString, $lockedDevice->private_key_encrypted);

            $fdmsReceipt = [
                'receiptType' => $receiptType,
                'receiptCurrency' => $currency,
                'receiptCounter' => $receiptCounter,
                'receiptGlobalNo' => $receiptGlobalNo,
                'invoiceNo' => $invoiceNo,
                'buyerData' => $payload['buyer_data'] ?? null,
                'receiptNotes' => $payload['receipt_notes'] ?? null,
                'receiptDate' => $receiptDate->format('Y-m-d\TH:i:s'),
                'creditDebitNote' => $payload['credit_debit_note'] ?? null,
                'receiptLinesTaxInclusive' => $taxInclusive,
                'receiptLines' => $normalizedLines,
                'receiptTaxes' => $receiptTaxes,
                'receiptPayments' => $normalizedPayments,
                'receiptTotal' => $receiptTotal,
                'receiptPrintForm' => $payload['print_form'] ?? 'InvoiceA4',
                'receiptDeviceSignature' => $deviceSig,
            ];

            $qr = $this->crypto->buildQrAndVerificationCode(
                $lockedDevice->qr_url ?: 'https://fdmstest.zimra.co.zw',
                $lockedDevice->device_id,
                $receiptDate,
                $receiptGlobalNo,
                $deviceSig['signature']
            );

            $isOffline = $lockedDevice->operating_mode === 'Offline' || ! empty($payload['offline']);
            $status = $isOffline ? 'offline_queued' : 'fiscalised';
            $errorMsg = null;
            $rawRes = null;
            $fdmsReceiptId = null;
            $fdmsOpId = null;
            $serverSig = null;
            $validationColor = $isOffline ? 'Grey' : 'Green';

            if (! $isOffline) {
                try {
                    $rawRes = $this->client->submitReceipt($lockedDevice, $fdmsReceipt);
                    $fdmsReceiptId = $rawRes['receiptID'] ?? null;
                    $fdmsOpId = $rawRes['operationID'] ?? null;
                    $serverSig = $rawRes['receiptServerSignature'] ?? null;
                    $validationColor = $rawRes['validationColor'] ?? 'Green';
                } catch (\Throwable $e) {
                    $status = 'failed';
                    $errorMsg = $e->getMessage();
                    $validationColor = 'Red';
                }
            }

            $receipt = FiscalReceipt::create([
                'tenant_id' => $lockedDevice->tenant_id,
                'fiscal_device_id' => $lockedDevice->id,
                'fiscal_day_id' => $fiscalDay?->id,
                'fiscal_day_no' => $lockedDevice->current_fiscal_day_no,
                'trade_document_id' => $payload['trade_document_id'] ?? null,
                'external_ref' => $payload['external_ref'] ?? null,
                'receipt_type' => $receiptType,
                'invoice_no' => $invoiceNo,
                'receipt_counter' => $receiptCounter,
                'receipt_global_no' => $receiptGlobalNo,
                'receipt_date' => $receiptDate,
                'currency' => $currency,
                'tax_inclusive' => $taxInclusive,
                'buyer_data' => $payload['buyer_data'] ?? null,
                'lines' => $normalizedLines,
                'taxes' => $receiptTaxes,
                'payments' => $normalizedPayments,
                'receipt_total' => $receiptTotal,
                'receipt_notes' => $payload['receipt_notes'] ?? null,
                'credit_debit_note' => $payload['credit_debit_note'] ?? null,
                'print_form' => $payload['print_form'] ?? 'InvoiceA4',
                'device_hash' => $deviceSig['hash'],
                'device_signature' => $deviceSig['signature'],
                'previous_receipt_hash' => $previousHash,
                'fdms_receipt_id' => $fdmsReceiptId,
                'fdms_operation_id' => $fdmsOpId,
                'server_signature' => $serverSig,
                'qr_url' => $qr['qr_url'],
                'qr_data' => $qr['qr_data'],
                'verification_code' => $qr['verification_code'],
                'status' => $status,
                'validation_color' => $validationColor,
                'error_message' => $errorMsg,
                'raw_response' => $rawRes,
            ]);

            if (in_array($status, ['fiscalised', 'offline_queued'], true)) {
                $lockedDevice->update([
                    'last_receipt_counter' => $receiptCounter,
                    'last_receipt_global_no' => $receiptGlobalNo,
                    'last_receipt_hash' => $deviceSig['hash'],
                ]);
                if ($fiscalDay) {
                    $fiscalDay->increment('receipt_count');
                }
                if ($status === 'fiscalised') {
                    $this->dispatchWebhook($lockedDevice, $receipt);
                }
            }

            return $receipt;
        });
    }

    /**
     * Compute ZIMRA FDMS v7.2 Section 6 fiscal day counters (for X-Report or CloseDay Z-Report).
     */
    public function computeDayCounters(FiscalDevice $device, int $fiscalDayNo): array
    {
        $receipts = FiscalReceipt::withoutGlobalScopes()
            ->where('fiscal_device_id', $device->id)
            ->where('fiscal_day_no', $fiscalDayNo)
            ->whereIn('status', ['fiscalised', 'offline_queued'])
            ->get();

        $buckets = [];

        foreach ($receipts as $r) {
            $cur = strtoupper($r->currency);
            $saleType = match ($r->receipt_type) {
                'CreditNote' => ['CreditNoteByTax', 'CreditNoteTaxByTax'],
                'DebitNote' => ['DebitNoteByTax', 'DebitNoteTaxByTax'],
                default => ['SaleByTax', 'SaleTaxByTax'],
            };

            foreach ($r->taxes ?? [] as $tax) {
                $taxId = (int) ($tax['taxID'] ?? 1);
                $taxPct = array_key_exists('taxPercent', $tax) ? $tax['taxPercent'] : null;
                $pctKey = $taxPct === null ? 'EXEMPT' : number_format((float) $taxPct, 2, '.', '');

                $k1 = $saleType[0].'|'.$cur.'|'.$taxId.'|'.$pctKey;
                if (! isset($buckets[$k1])) {
                    $buckets[$k1] = [
                        'fiscalCounterType' => $saleType[0],
                        'fiscalCounterCurrency' => $cur,
                        'fiscalCounterTaxID' => $taxId,
                        'fiscalCounterTaxPercent' => $taxPct === null ? null : (float) $taxPct,
                        'fiscalCounterValue' => 0.0,
                    ];
                }
                $buckets[$k1]['fiscalCounterValue'] = round($buckets[$k1]['fiscalCounterValue'] + (float) ($tax['salesAmountWithTax'] ?? 0), 2);

                $taxAmt = (float) ($tax['taxAmount'] ?? 0);
                if ($taxAmt != 0.0) {
                    $k2 = $saleType[1].'|'.$cur.'|'.$taxId.'|'.$pctKey;
                    if (! isset($buckets[$k2])) {
                        $buckets[$k2] = [
                            'fiscalCounterType' => $saleType[1],
                            'fiscalCounterCurrency' => $cur,
                            'fiscalCounterTaxID' => $taxId,
                            'fiscalCounterTaxPercent' => $taxPct === null ? null : (float) $taxPct,
                            'fiscalCounterValue' => 0.0,
                        ];
                    }
                    $buckets[$k2]['fiscalCounterValue'] = round($buckets[$k2]['fiscalCounterValue'] + $taxAmt, 2);
                }
            }

            foreach ($r->payments ?? [] as $pay) {
                $mt = $this->normalizeMoneyType((string) ($pay['moneyTypeCode'] ?? 'Cash'));
                $km = 'BalanceByMoneyType|'.$cur.'|'.$mt;
                if (! isset($buckets[$km])) {
                    $buckets[$km] = [
                        'fiscalCounterType' => 'BalanceByMoneyType',
                        'fiscalCounterCurrency' => $cur,
                        'fiscalCounterMoneyType' => $mt,
                        'fiscalCounterValue' => 0.0,
                    ];
                }
                $buckets[$km]['fiscalCounterValue'] = round($buckets[$km]['fiscalCounterValue'] + (float) ($pay['paymentAmount'] ?? 0), 2);
            }
        }

        return array_values(array_filter($buckets, fn ($c) => round($c['fiscalCounterValue'], 2) != 0.0));
    }

    /**
     * Close the current fiscal day and produce an official Z-Report.
     */
    public function closeDay(FiscalDevice $device): FiscalDay
    {
        if ($device->fiscal_day_status !== 'FiscalDayOpened') {
            throw new RuntimeException('No open fiscal day to close.');
        }

        return DB::transaction(function () use ($device) {
            $lockedDevice = FiscalDevice::withoutGlobalScopes()->where('id', $device->id)->lockForUpdate()->firstOrFail();

            $fiscalDay = FiscalDay::withoutGlobalScopes()
                ->where('fiscal_device_id', $lockedDevice->id)
                ->where('fiscal_day_no', $lockedDevice->current_fiscal_day_no)
                ->firstOrFail();

            $counters = $this->computeDayCounters($lockedDevice, $fiscalDay->fiscal_day_no);
            $sigString = $this->crypto->buildFiscalDaySignatureString(
                $lockedDevice->device_id,
                $fiscalDay->fiscal_day_no,
                $fiscalDay->opened_at,
                $counters
            );
            $daySig = $this->crypto->signFiscalDay($sigString, $lockedDevice->private_key_encrypted);

            $closePayload = [
                'fiscalDayNo' => $fiscalDay->fiscal_day_no,
                'fiscalDayCounters' => $counters,
                'fiscalDayDeviceSignature' => $daySig,
                'receiptCounter' => $lockedDevice->last_receipt_counter,
            ];

            $res = $this->client->closeDay($lockedDevice, $closePayload);
            $dayStatus = $res['fiscalDayStatus'] ?? 'FiscalDayCloseInitiated';
            $closingErrorCode = $res['fiscalDayClosingErrorCode'] ?? null;
            $serverSig = $res['fiscalDayServerSignature'] ?? null;

            // On live ZIMRA FDMS, CloseDay is asynchronous: poll GetStatus until finalized
            if ($dayStatus === 'FiscalDayCloseInitiated') {
                for ($attempt = 0; $attempt < 5; $attempt++) {
                    if ($lockedDevice->environment !== 'simulator') {
                        usleep(600_000);
                    }
                    $statusRes = $this->client->getStatus($lockedDevice);
                    $dayStatus = $statusRes['fiscalDayStatus'] ?? $dayStatus;
                    $closingErrorCode = $statusRes['fiscalDayClosingErrorCode'] ?? $closingErrorCode;
                    if (in_array($dayStatus, ['FiscalDayClosed', 'FiscalDayCloseFailed'], true)) {
                        break;
                    }
                }
            }

            $fiscalDay->update([
                'status' => $dayStatus,
                'closed_at' => $dayStatus === 'FiscalDayClosed' ? now() : null,
                'reconciliation_mode' => 'Auto',
                'counters' => $counters,
                'device_signature' => $daySig,
                'server_signature' => $serverSig,
                'closing_error_code' => $closingErrorCode,
            ]);

            $lockedDevice->update([
                'fiscal_day_status' => $dayStatus,
            ]);

            return $fiscalDay->fresh();
        });
    }

    /**
     * Export ZIMRA FDMS v7.2 Offline SubmitFile JSON payload for a fiscal day.
     */
    public function exportOfflineFile(FiscalDevice $device, int $fiscalDayNo): array
    {
        $fiscalDay = FiscalDay::withoutGlobalScopes()
            ->where('fiscal_device_id', $device->id)
            ->where('fiscal_day_no', $fiscalDayNo)
            ->firstOrFail();

        $receipts = FiscalReceipt::withoutGlobalScopes()
            ->where('fiscal_device_id', $device->id)
            ->where('fiscal_day_no', $fiscalDayNo)
            ->orderBy('receipt_counter')
            ->get();

        return [
            'header' => [
                'deviceId' => $device->device_id,
                'fiscalDayNo' => $fiscalDay->fiscal_day_no,
                'fiscalDayOpened' => $fiscalDay->opened_at?->format('Y-m-d\TH:i:s'),
                'fileSequence' => 1,
            ],
            'content' => [
                'receipts' => $receipts->map(fn (FiscalReceipt $r) => [
                    'receiptType' => $r->receipt_type,
                    'receiptCurrency' => $r->currency,
                    'receiptCounter' => $r->receipt_counter,
                    'receiptGlobalNo' => $r->receipt_global_no,
                    'invoiceNo' => $r->invoice_no,
                    'buyerData' => $r->buyer_data,
                    'receiptDate' => $r->receipt_date?->format('Y-m-d\TH:i:s'),
                    'receiptLinesTaxInclusive' => $r->tax_inclusive,
                    'receiptLines' => $r->lines,
                    'receiptTaxes' => $r->taxes,
                    'receiptPayments' => $r->payments,
                    'receiptTotal' => $r->receipt_total,
                    'receiptDeviceSignature' => [
                        'hash' => $r->device_hash,
                        'signature' => $r->device_signature,
                    ],
                ])->values()->all(),
            ],
            'footer' => [
                'fiscalDayCounters' => $fiscalDay->counters ?: $this->computeDayCounters($device, $fiscalDayNo),
                'fiscalDayDeviceSignature' => $fiscalDay->device_signature,
                'receiptCounter' => $receipts->count(),
                'fiscalDayClosed' => $fiscalDay->closed_at?->format('Y-m-d\TH:i:s'),
            ],
        ];
    }

    /**
     * Upload an offline batch file via ZIMRA FDMS SubmitFile & poll GetFileStatus.
     */
    public function submitOfflineFile(FiscalDevice $device, int $fiscalDayNo): array
    {
        $payload = $this->exportOfflineFile($device, $fiscalDayNo);
        $submitRes = $this->client->submitFile($device, $payload);
        $opId = (string) ($submitRes['operationID'] ?? '');

        $fileStatus = $opId ? $this->client->getFileStatus($device, $opId) : ['fileProcessingStatus' => 'Unknown'];
        $succeeded = ($fileStatus['fileProcessingStatus'] ?? '') === 'FileProcessingIsSuccessful';

        if ($succeeded) {
            FiscalReceipt::withoutGlobalScopes()
                ->where('fiscal_device_id', $device->id)
                ->where('fiscal_day_no', $fiscalDayNo)
                ->where('status', 'offline_queued')
                ->update([
                    'status' => 'fiscalised',
                    'validation_color' => 'Green',
                    'fdms_operation_id' => $opId,
                ]);
        }

        return [
            'operationID' => $opId,
            'fileStatus' => $fileStatus,
            'succeeded' => $succeeded,
        ];
    }

    /**
     * Fiscalise an existing Betterlink One TradeDocument (Invoice or Credit Note).
     */
    public function fiscaliseTradeDocument(FiscalDevice $device, TradeDocument $doc, string $defaultHsCode = '99000000'): FiscalReceipt
    {
        $existing = FiscalReceipt::withoutGlobalScopes()
            ->where('trade_document_id', $doc->id)
            ->where('status', 'fiscalised')
            ->first();

        if ($existing) {
            return $existing;
        }

        $doc->loadMissing(['lines', 'customer']);
        $receiptType = in_array($doc->type, ['credit_note', 'sales_return'], true) ? 'CreditNote' : 'FiscalInvoice';

        $lines = [];
        foreach ($doc->lines as $line) {
            $lines[] = [
                'name' => $line->description ?: ('Item #'.$line->id),
                'quantity' => (float) $line->quantity,
                'unit_price' => (float) $line->unit_price,
                'line_total' => (float) ($line->line_total ?: ($line->quantity * $line->unit_price)),
                'hs_code' => $defaultHsCode,
                'tax_code' => (float) ($line->tax_rate ?? 0) > 0 ? 'VAT15' : 'ZERO',
            ];
        }

        $buyerData = $doc->customer ? array_filter([
            'buyerRegisterName' => $doc->customer->name,
            'buyerTradeName' => $doc->customer->name,
            'buyerTIN' => $doc->customer->tax_id ?: null,
            'buyerContacts' => array_filter([
                'phoneNo' => $doc->customer->phone ?: null,
                'email' => $doc->customer->email ?: null,
            ]) ?: null,
        ]) : null;

        return $this->submitReceipt($device, [
            'trade_document_id' => $doc->id,
            'receipt_type' => $receiptType,
            'invoice_no' => $doc->number,
            'currency' => $doc->currency ?: 'USD',
            'tax_inclusive' => true,
            'buyer_data' => $buyerData,
            'lines' => $lines,
            'payments' => [
                ['moneyTypeCode' => 'Cash', 'paymentAmount' => (float) $doc->total],
            ],
            'receipt_notes' => $doc->notes,
            'print_form' => 'InvoiceA4',
        ]);
    }

    /**
     * Create a new API Key + Secret pair for external ERP/POS integration (Fiscal Harmony parity).
     */
    public function createApiKey(FiscalDevice $device, string $name, string $appName = 'CustomApp'): array
    {
        $apiKey = 'vfd_live_'.Str::random(32);
        $apiSecret = 'vfd_sec_'.Str::random(40);

        $record = FiscalApiKey::create([
            'tenant_id' => $device->tenant_id,
            'fiscal_device_id' => $device->id,
            'name' => $name,
            'app_name' => $appName,
            'api_key' => $apiKey,
            'api_secret_encrypted' => Crypt::encryptString($apiSecret),
            'active' => true,
        ]);

        return [
            'record' => $record,
            'api_key' => $apiKey,
            'api_secret' => $apiSecret, // Shown once at creation
        ];
    }

    public function seedDefaultMappings(FiscalDevice $device): void
    {
        if (FiscalTaxMapping::withoutGlobalScopes()->where('fiscal_device_id', $device->id)->count() === 0) {
            $defaults = [
                ['source_code' => 'VAT15', 'tax_id' => 1, 'tax_code' => 'A', 'tax_name' => 'Standard Rated VAT 15%', 'tax_percent' => 15.00, 'is_exempt' => false],
                ['source_code' => 'ZERO', 'tax_id' => 2, 'tax_code' => 'B', 'tax_name' => 'Zero Rated 0%', 'tax_percent' => 0.00, 'is_exempt' => false],
                ['source_code' => 'EXEMPT', 'tax_id' => 3, 'tax_code' => 'C', 'tax_name' => 'Exempt', 'tax_percent' => null, 'is_exempt' => true],
            ];
            foreach ($defaults as $row) {
                FiscalTaxMapping::create(array_merge($row, [
                    'tenant_id' => $device->tenant_id,
                    'fiscal_device_id' => $device->id,
                ]));
            }
        }

        if (FiscalCurrencyMapping::withoutGlobalScopes()->where('fiscal_device_id', $device->id)->count() === 0) {
            foreach (['USD' => 'USD', 'ZWG' => 'ZWG', 'ZAR' => 'ZAR'] as $src => $zimra) {
                FiscalCurrencyMapping::create([
                    'tenant_id' => $device->tenant_id,
                    'fiscal_device_id' => $device->id,
                    'source_currency' => $src,
                    'zimra_currency' => $zimra,
                    'active' => true,
                ]);
            }
        }
    }

    private function resolveCurrency(FiscalDevice $device, string $source): string
    {
        $upper = strtoupper(trim($source));
        $mapping = FiscalCurrencyMapping::withoutGlobalScopes()
            ->where('fiscal_device_id', $device->id)
            ->where('source_currency', $upper)
            ->where('active', true)
            ->first();

        return $mapping ? strtoupper($mapping->zimra_currency) : $upper;
    }

    private function resolveTax(FiscalDevice $device, array $line): array
    {
        $sourceCode = (string) ($line['tax_code'] ?? $line['taxCode'] ?? 'VAT15');
        $mapping = FiscalTaxMapping::withoutGlobalScopes()
            ->where('fiscal_device_id', $device->id)
            ->where(function ($q) use ($sourceCode) {
                $q->where('source_code', $sourceCode)->orWhere('tax_code', $sourceCode);
            })
            ->first();

        if ($mapping) {
            return [
                'tax_id' => $mapping->tax_id,
                'tax_code' => $mapping->tax_code,
                'tax_percent' => $mapping->is_exempt ? null : $mapping->tax_percent,
                'is_exempt' => $mapping->is_exempt,
            ];
        }

        $pct = array_key_exists('tax_percent', $line) ? $line['tax_percent'] : 15.0;

        return [
            'tax_id' => (int) ($line['tax_id'] ?? ($pct === null ? 3 : ((float) $pct === 0.0 ? 2 : 1))),
            'tax_code' => (string) ($line['tax_code'] ?? ($pct === null ? 'C' : ((float) $pct === 0.0 ? 'B' : 'A'))),
            'tax_percent' => $pct === null ? null : (float) $pct,
            'is_exempt' => $pct === null,
        ];
    }

    private function normalizeMoneyType(string $method): string
    {
        $map = [
            'cash' => 'Cash',
            'card' => 'Card',
            'mobile' => 'MobileWallet',
            'mobilewallet' => 'MobileWallet',
            'ecocash' => 'MobileWallet',
            'coupon' => 'Coupon',
            'credit' => 'Credit',
            'bank' => 'BankTransfer',
            'banktransfer' => 'BankTransfer',
            'eft' => 'BankTransfer',
        ];
        $key = strtolower(preg_replace('/[\s_-]+/', '', $method));

        return $map[$key] ?? 'Other';
    }

    private function dispatchWebhook(FiscalDevice $device, FiscalReceipt $receipt): void
    {
        if (! $device->webhook_url) {
            return;
        }

        try {
            $body = json_encode([
                'event' => 'fiscal.receipt.fiscalised',
                'device_id' => $device->device_id,
                'receipt_id' => $receipt->id,
                'invoice_no' => $receipt->invoice_no,
                'fiscal_day_no' => $receipt->fiscal_day_no,
                'receipt_global_no' => $receipt->receipt_global_no,
                'qr_url' => $receipt->qr_url,
                'verification_code' => $receipt->verification_code,
                'status' => $receipt->status,
            ]);
            $sig = hash_hmac('sha256', $body, (string) ($device->webhook_secret ?: ''));

            Http::timeout(5)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Fiscal-Signature' => $sig,
                ])
                ->withBody($body, 'application/json')
                ->post($device->webhook_url);
        } catch (\Throwable) {
            // Best-effort webhook delivery; never fail fiscalisation
        }
    }
}
