<?php

namespace App\Services\Fiscal;

use App\Models\FiscalDevice;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class FdmsClient
{
    public const TEST_BASE_URL = 'https://fdmsapitest.zimra.co.zw';
    public const PROD_BASE_URL = 'https://fdmsapi.zimra.co.zw';

    public function __construct(private readonly FdmsCryptoService $crypto)
    {
    }

    public function baseUrl(string $environment): string
    {
        return $environment === 'production' ? self::PROD_BASE_URL : self::TEST_BASE_URL;
    }

    public function verifyTaxpayerInformation(FiscalDevice $device): array
    {
        if ($device->environment === 'simulator') {
            return [
                'operationID' => 'SIM-'.strtoupper(Str::random(12)),
                'taxPayerName' => $device->taxpayer_name ?: 'Simulated Zimbabwe Taxpayer (Pvt) Ltd',
                'taxPayerTIN' => $device->taxpayer_tin ?: '2000123456',
                'vatNumber' => $device->vat_number ?: '100123456',
                'deviceBranchName' => $device->branch_name ?: 'Head Office',
                'deviceBranchAddress' => $device->branch_address ?: [
                    'province' => 'Harare',
                    'city' => 'Harare',
                    'street' => 'Samora Machel Ave',
                    'houseNo' => '100',
                ],
                'deviceBranchContacts' => $device->branch_contacts ?: [
                    'phoneNo' => '+263242000000',
                    'email' => 'accounts@example.co.zw',
                ],
            ];
        }

        return $this->publicPost($device, "/Public/v1/{$device->device_id}/VerifyTaxpayerInformation", [
            'activationKey' => $device->activation_key,
            'deviceSerialNo' => $device->serial_no,
        ]);
    }

    public function registerDevice(FiscalDevice $device, string $csrPem): array
    {
        if ($device->environment === 'simulator') {
            $privateKeyPem = Crypt::decryptString($device->private_key_encrypted);
            $certPem = $this->crypto->generateSimulatorCertificate($csrPem, $privateKeyPem, 365);

            return [
                'operationID' => 'SIM-REG-'.strtoupper(Str::random(10)),
                'certificate' => $certPem,
            ];
        }

        return $this->publicPost($device, "/Public/v1/{$device->device_id}/RegisterDevice", [
            'activationKey' => $device->activation_key,
            'certificateRequest' => $csrPem,
        ]);
    }

    public function getServerCertificate(FiscalDevice $device, ?string $thumbprint = null): array
    {
        if ($device->environment === 'simulator') {
            return [
                'operationID' => 'SIM-SRV-'.strtoupper(Str::random(10)),
                'certificate' => [$device->certificate_pem ?: ''],
                'certificateValidTill' => now()->addYears(2)->toIso8601String(),
            ];
        }

        $query = $thumbprint ? '?thumbprint='.urlencode($thumbprint) : '';
        $response = Http::withHeaders($this->headers($device))
            ->timeout(30)
            ->get($this->baseUrl($device->environment)."/Public/v1/GetServerCertificate{$query}");

        if (! $response->successful()) {
            throw new RuntimeException('ZIMRA FDMS error ('.$response->status().'): '.$response->body());
        }

        return $response->json() ?? [];
    }

    public function issueCertificate(FiscalDevice $device, string $csrPem): array
    {
        if ($device->environment === 'simulator') {
            $privateKeyPem = Crypt::decryptString($device->private_key_encrypted);
            $certPem = $this->crypto->generateSimulatorCertificate($csrPem, $privateKeyPem, 365);

            return [
                'operationID' => 'SIM-REN-'.strtoupper(Str::random(10)),
                'certificate' => $certPem,
            ];
        }

        return $this->mtlsPost($device, "/Device/v1/{$device->device_id}/IssueCertificate", [
            'certificateRequest' => $csrPem,
        ]);
    }

    public function submitFile(FiscalDevice $device, array $filePayload): array
    {
        if ($device->environment === 'simulator') {
            return [
                'operationID' => 'SIM-FILE-'.strtoupper(Str::random(10)),
            ];
        }

        return $this->mtlsPost($device, "/Device/v1/{$device->device_id}/SubmitFile", $filePayload);
    }

    public function getFileStatus(FiscalDevice $device, string $operationId): array
    {
        if ($device->environment === 'simulator') {
            return [
                'operationID' => $operationId,
                'fileProcessingStatus' => 'FileProcessingIsSuccessful',
                'fileProcessingErrorIDs' => [],
            ];
        }

        return $this->mtlsGet($device, "/Device/v1/{$device->device_id}/GetFileStatus?operationID=".urlencode($operationId));
    }

    public function getConfig(FiscalDevice $device): array
    {
        if ($device->environment === 'simulator') {
            return [
                'operationID' => 'SIM-CFG-'.strtoupper(Str::random(10)),
                'taxPayerName' => $device->taxpayer_name ?: 'Simulated Zimbabwe Taxpayer (Pvt) Ltd',
                'taxPayerTIN' => $device->taxpayer_tin ?: '2000123456',
                'vatNumber' => $device->vat_number ?: '100123456',
                'deviceSerialNo' => $device->serial_no,
                'deviceBranchName' => $device->branch_name ?: 'Head Office',
                'deviceBranchAddress' => $device->branch_address ?: [
                    'province' => 'Harare',
                    'city' => 'Harare',
                    'street' => 'Samora Machel Ave',
                    'houseNo' => '100',
                ],
                'deviceBranchContacts' => $device->branch_contacts ?: [
                    'phoneNo' => '+263242000000',
                    'email' => 'accounts@example.co.zw',
                ],
                'deviceOperatingMode' => $device->operating_mode ?: 'Online',
                'taxPayerDayMaxHrs' => 24,
                'applicableTaxes' => [
                    ['taxID' => 1, 'taxCode' => 'A', 'taxName' => 'Standard Rated VAT 15%', 'taxPercent' => 15.00],
                    ['taxID' => 2, 'taxCode' => 'B', 'taxName' => 'Zero Rated 0%', 'taxPercent' => 0.00],
                    ['taxID' => 3, 'taxCode' => 'C', 'taxName' => 'Exempt', 'taxPercent' => null],
                ],
                'certificateValidTill' => now()->addYear()->toIso8601String(),
                'qrUrl' => 'https://fdmstest.zimra.co.zw',
                'taxpayerDayEndNotificationHrs' => 2,
            ];
        }

        return $this->mtlsGet($device, "/Device/v1/{$device->device_id}/GetConfig");
    }

    public function getStatus(FiscalDevice $device): array
    {
        if ($device->environment === 'simulator') {
            return [
                'operationID' => 'SIM-STS-'.strtoupper(Str::random(10)),
                'fiscalDayStatus' => $device->fiscal_day_status,
                'lastFiscalDayNo' => $device->current_fiscal_day_no,
                'lastReceiptGlobalNo' => $device->last_receipt_global_no,
            ];
        }

        return $this->mtlsGet($device, "/Device/v1/{$device->device_id}/GetStatus");
    }

    public function ping(FiscalDevice $device): array
    {
        if ($device->environment === 'simulator') {
            return [
                'operationID' => 'SIM-PNG-'.strtoupper(Str::random(10)),
                'reportingFrequency' => 5,
            ];
        }

        return $this->mtlsPost($device, "/Device/v1/{$device->device_id}/Ping", []);
    }

    public function openDay(FiscalDevice $device, int $fiscalDayNo, string $fiscalDayOpenedIso): array
    {
        if ($device->environment === 'simulator') {
            return [
                'operationID' => 'SIM-OPN-'.strtoupper(Str::random(10)),
                'fiscalDayNo' => $fiscalDayNo,
            ];
        }

        return $this->mtlsPost($device, "/Device/v1/{$device->device_id}/OpenDay", [
            'fiscalDayNo' => $fiscalDayNo,
            'fiscalDayOpened' => $fiscalDayOpenedIso,
        ]);
    }

    public function submitReceipt(FiscalDevice $device, array $receiptPayload): array
    {
        if ($device->environment === 'simulator') {
            $serverHash = base64_encode(hash('sha256', json_encode($receiptPayload).'|SIM-SERVER', true));

            return [
                'operationID' => 'SIM-RCP-'.strtoupper(Str::random(10)),
                'receiptID' => random_int(10000000, 99999999),
                'serverDate' => now()->format('Y-m-d\TH:i:s'),
                'receiptServerSignature' => [
                    'hash' => $serverHash,
                    'signature' => base64_encode(hash_hmac('sha256', $serverHash, 'zimra-simulator-key', true)),
                    'certificateThumbprint' => strtoupper(substr(sha1($device->certificate_pem ?: 'sim'), 0, 40)),
                ],
                'validationColor' => 'Green',
            ];
        }

        return $this->mtlsPost($device, "/Device/v1/{$device->device_id}/SubmitReceipt", [
            'receipt' => $receiptPayload,
        ]);
    }

    public function closeDay(FiscalDevice $device, array $closePayload): array
    {
        if ($device->environment === 'simulator') {
            $serverHash = base64_encode(hash('sha256', json_encode($closePayload).'|SIM-CLOSE', true));

            return [
                'operationID' => 'SIM-CLS-'.strtoupper(Str::random(10)),
                'fiscalDayStatus' => 'FiscalDayClosed',
                'fiscalDayServerSignature' => [
                    'hash' => $serverHash,
                    'signature' => base64_encode(hash_hmac('sha256', $serverHash, 'zimra-simulator-key', true)),
                ],
            ];
        }

        return $this->mtlsPost($device, "/Device/v1/{$device->device_id}/CloseDay", $closePayload);
    }

    private function headers(FiscalDevice $device): array
    {
        return [
            'DeviceModelName' => $device->model_name ?: 'BetterlinkOne-VFD',
            'DeviceModelVersionNo' => $device->model_version ?: '1.0',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    private function publicPost(FiscalDevice $device, string $path, array $payload): array
    {
        $response = Http::withHeaders($this->headers($device))
            ->timeout(30)
            ->post($this->baseUrl($device->environment).$path, $payload);

        if (! $response->successful()) {
            throw new RuntimeException('ZIMRA FDMS error ('.$response->status().'): '.$response->body());
        }

        return $response->json() ?? [];
    }

    private function mtlsGet(FiscalDevice $device, string $path): array
    {
        return $this->withClientCert($device, function (string $certPath, string $keyPath) use ($device, $path) {
            $response = Http::withHeaders($this->headers($device))
                ->withOptions(['cert' => $certPath, 'ssl_key' => $keyPath])
                ->timeout(30)
                ->get($this->baseUrl($device->environment).$path);

            if (! $response->successful()) {
                throw new RuntimeException('ZIMRA FDMS error ('.$response->status().'): '.$response->body());
            }

            return $response->json() ?? [];
        });
    }

    private function mtlsPost(FiscalDevice $device, string $path, array $payload): array
    {
        return $this->withClientCert($device, function (string $certPath, string $keyPath) use ($device, $path, $payload) {
            $response = Http::withHeaders($this->headers($device))
                ->withOptions(['cert' => $certPath, 'ssl_key' => $keyPath])
                ->timeout(30)
                ->post($this->baseUrl($device->environment).$path, $payload);

            if (! $response->successful()) {
                throw new RuntimeException('ZIMRA FDMS error ('.$response->status().'): '.$response->body());
            }

            return $response->json() ?? [];
        });
    }

    private function withClientCert(FiscalDevice $device, callable $callback): array
    {
        if (! $device->certificate_pem || ! $device->private_key_encrypted) {
            throw new RuntimeException('Fiscal device is not registered or missing mTLS certificate.');
        }

        $certFile = tempnam(sys_get_temp_dir(), 'vfd_cert_');
        $keyFile = tempnam(sys_get_temp_dir(), 'vfd_key_');

        try {
            file_put_contents($certFile, $device->certificate_pem);
            file_put_contents($keyFile, Crypt::decryptString($device->private_key_encrypted));

            return $callback($certFile, $keyFile);
        } finally {
            @unlink($certFile);
            @unlink($keyFile);
        }
    }
}
