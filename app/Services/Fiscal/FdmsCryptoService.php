<?php

namespace App\Services\Fiscal;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

class FdmsCryptoService
{
    public const COUNTER_TYPE_ORDER = [
        'SaleByTax' => 0,
        'SaleTaxByTax' => 1,
        'CreditNoteByTax' => 2,
        'CreditNoteTaxByTax' => 3,
        'DebitNoteByTax' => 4,
        'DebitNoteTaxByTax' => 5,
        'BalanceByMoneyType' => 6,
    ];

    public const MONEY_TYPE_ORDER = [
        'Cash' => 0,
        'Card' => 1,
        'MobileWallet' => 2,
        'Coupon' => 3,
        'Credit' => 4,
        'BankTransfer' => 5,
        'Other' => 6,
    ];

    /**
     * Generate a key pair (ECC prime256v1 or RSA 2048) and a ZIMRA-compliant PKCS#10 CSR.
     *
     * Subject CN format (FDMS v7.2 Section 4.4): ZIMRA-{deviceSerialNo}-{10digitZeroPaddedDeviceId}
     */
    public function generateKeyAndCsr(int $deviceId, string $serialNo, string $algorithm = 'ECC'): array
    {
        $configPath = $this->resolveOpenSslConfig();
        $keyConfig = strtoupper($algorithm) === 'RSA'
            ? [
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ]
            : [
                'private_key_type' => OPENSSL_KEYTYPE_EC,
                'curve_name' => 'prime256v1',
            ];

        if ($configPath) {
            $keyConfig['config'] = $configPath;
        }

        $keyResource = @openssl_pkey_new($keyConfig);
        if (! $keyResource) {
            // Fallback to RSA if EC curve isn't supported in the local OpenSSL build
            $keyConfig = [
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ];
            if ($configPath) {
                $keyConfig['config'] = $configPath;
            }
            $keyResource = @openssl_pkey_new($keyConfig);
        }

        if (! $keyResource) {
            throw new RuntimeException('Unable to generate OpenSSL keypair: '.(openssl_error_string() ?: 'unknown error'));
        }

        $privateKeyPem = '';
        if (! openssl_pkey_export($keyResource, $privateKeyPem, null, $configPath ? ['config' => $configPath] : [])) {
            throw new RuntimeException('Unable to export private key: '.(openssl_error_string() ?: 'unknown error'));
        }

        $cn = sprintf('ZIMRA-%s-%010d', $serialNo, $deviceId);
        $dn = [
            'countryName' => 'ZW',
            'stateOrProvinceName' => 'Zimbabwe',
            'organizationName' => 'Zimbabwe Revenue Authority',
            'commonName' => $cn,
        ];

        $csrOptions = ['digest_alg' => 'sha256'];
        if ($configPath) {
            $csrOptions['config'] = $configPath;
        }

        $csrResource = @openssl_csr_new($dn, $keyResource, $csrOptions);
        if (! $csrResource) {
            throw new RuntimeException('Unable to generate CSR: '.(openssl_error_string() ?: 'unknown error'));
        }

        $csrPem = '';
        if (! openssl_csr_export($csrResource, $csrPem)) {
            throw new RuntimeException('Unable to export CSR: '.(openssl_error_string() ?: 'unknown error'));
        }

        return [
            'cn' => $cn,
            'private_key_pem' => $privateKeyPem,
            'private_key_encrypted' => Crypt::encryptString($privateKeyPem),
            'csr_pem' => $csrPem,
        ];
    }

    /**
     * Generate a self-signed certificate from a CSR for local Simulator mode.
     */
    public function generateSimulatorCertificate(string $csrPem, string $privateKeyPem, int $days = 365): string
    {
        $configPath = $this->resolveOpenSslConfig();
        $options = ['digest_alg' => 'sha256'];
        if ($configPath) {
            $options['config'] = $configPath;
        }

        $certResource = @openssl_csr_sign($csrPem, null, $privateKeyPem, $days, $options);
        if (! $certResource) {
            throw new RuntimeException('Unable to sign simulator certificate: '.(openssl_error_string() ?: 'unknown error'));
        }

        $certPem = '';
        openssl_x509_export($certResource, $certPem);

        return $certPem;
    }

    /**
     * Build the exact ZIMRA FDMS v7.2 Section 13.2.1 receipt hash input string.
     *
     * Format:
     *   deviceID || UPPER(receiptType) || UPPER(receiptCurrency) || receiptGlobalNo
     *   || receiptDate(YYYY-MM-DDTHH:mm:ss) || receiptTotal(cents)
     *   || receiptTaxes(sorted by taxID asc, taxCode asc)
     *   || previousReceiptHash (omitted for first receipt of fiscal day)
     */
    public function buildReceiptSignatureString(
        int $deviceId,
        string $receiptType,
        string $receiptCurrency,
        int $receiptGlobalNo,
        CarbonInterface|string $receiptDate,
        float $receiptTotal,
        array $receiptTaxes,
        ?string $previousReceiptHash = null
    ): string {
        $dateStr = $receiptDate instanceof CarbonInterface
            ? $receiptDate->format('Y-m-d\TH:i:s')
            : $receiptDate;

        $totalCents = (int) round($receiptTotal * 100);

        $sortedTaxes = $receiptTaxes;
        usort($sortedTaxes, function (array $a, array $b) {
            $idCmp = ((int) ($a['taxID'] ?? 0)) <=> ((int) ($b['taxID'] ?? 0));
            if ($idCmp !== 0) {
                return $idCmp;
            }

            return strcmp((string) ($a['taxCode'] ?? ''), (string) ($b['taxCode'] ?? ''));
        });

        $taxParts = [];
        foreach ($sortedTaxes as $tax) {
            $taxCode = (string) ($tax['taxCode'] ?? '');
            $taxPercent = array_key_exists('taxPercent', $tax) && $tax['taxPercent'] !== null && $tax['taxPercent'] !== ''
                ? number_format((float) $tax['taxPercent'], 2, '.', '')
                : '';
            $taxAmountCents = (int) round(((float) ($tax['taxAmount'] ?? 0)) * 100);
            $salesAmountCents = (int) round(((float) ($tax['salesAmountWithTax'] ?? 0)) * 100);

            $taxParts[] = $taxCode.$taxPercent.$taxAmountCents.$salesAmountCents;
        }

        $concatenated = $deviceId
            .strtoupper($receiptType)
            .strtoupper($receiptCurrency)
            .$receiptGlobalNo
            .$dateStr
            .$totalCents
            .implode('', $taxParts)
            .($previousReceiptHash ?? '');

        return $concatenated;
    }

    /**
     * Sign a receipt according to ZIMRA FDMS v7.2 Section 13.2.1.
     */
    public function signReceipt(string $signatureString, string $privateKeyEncrypted): array
    {
        $hashBase64 = base64_encode(hash('sha256', $signatureString, true));
        $privateKeyPem = Crypt::decryptString($privateKeyEncrypted);

        $rawSignature = '';
        if (! openssl_sign($signatureString, $rawSignature, $privateKeyPem, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Failed to sign receipt: '.(openssl_error_string() ?: 'unknown error'));
        }

        return [
            'hash' => $hashBase64,
            'signature' => base64_encode($rawSignature),
        ];
    }

    /**
     * Build the exact ZIMRA FDMS v7.2 Section 13.3.1 fiscal day report hash input string.
     *
     * Format:
     *   deviceID || fiscalDayNo || fiscalDayDate(YYYY-MM-DD) || concatenatedNonZeroCounters
     */
    public function buildFiscalDaySignatureString(
        int $deviceId,
        int $fiscalDayNo,
        CarbonInterface|string $fiscalDayOpened,
        array $counters
    ): string {
        $dateStr = $fiscalDayOpened instanceof CarbonInterface
            ? $fiscalDayOpened->format('Y-m-d')
            : substr($fiscalDayOpened, 0, 10);

        // Exclude zero-value counters
        $nonZero = array_values(array_filter(
            $counters,
            fn (array $c) => (int) round(((float) ($c['fiscalCounterValue'] ?? 0)) * 100) !== 0
        ));

        usort($nonZero, function (array $a, array $b) {
            $typeA = self::COUNTER_TYPE_ORDER[$a['fiscalCounterType'] ?? ''] ?? 99;
            $typeB = self::COUNTER_TYPE_ORDER[$b['fiscalCounterType'] ?? ''] ?? 99;
            if ($typeA !== $typeB) {
                return $typeA <=> $typeB;
            }

            $curCmp = strcmp(strtoupper((string) ($a['fiscalCounterCurrency'] ?? '')), strtoupper((string) ($b['fiscalCounterCurrency'] ?? '')));
            if ($curCmp !== 0) {
                return $curCmp;
            }

            if (($a['fiscalCounterType'] ?? '') === 'BalanceByMoneyType') {
                $mA = self::MONEY_TYPE_ORDER[$a['fiscalCounterMoneyType'] ?? ''] ?? 99;
                $mB = self::MONEY_TYPE_ORDER[$b['fiscalCounterMoneyType'] ?? ''] ?? 99;

                return $mA <=> $mB;
            }

            return ((int) ($a['fiscalCounterTaxID'] ?? 0)) <=> ((int) ($b['fiscalCounterTaxID'] ?? 0));
        });

        $parts = [];
        foreach ($nonZero as $c) {
            $type = strtoupper((string) $c['fiscalCounterType']);
            $currency = strtoupper((string) $c['fiscalCounterCurrency']);
            $valueCents = (int) round(((float) $c['fiscalCounterValue']) * 100);

            if (($c['fiscalCounterType'] ?? '') === 'BalanceByMoneyType') {
                $qualifier = strtoupper((string) ($c['fiscalCounterMoneyType'] ?? 'OTHER'));
            } else {
                $qualifier = array_key_exists('fiscalCounterTaxPercent', $c) && $c['fiscalCounterTaxPercent'] !== null && $c['fiscalCounterTaxPercent'] !== ''
                    ? number_format((float) $c['fiscalCounterTaxPercent'], 2, '.', '')
                    : '';
            }

            $parts[] = $type.$currency.$qualifier.$valueCents;
        }

        return $deviceId.$fiscalDayNo.$dateStr.implode('', $parts);
    }

    /**
     * Sign a fiscal day close payload according to ZIMRA FDMS v7.2 Section 13.3.1.
     */
    public function signFiscalDay(string $signatureString, string $privateKeyEncrypted): array
    {
        $hashBase64 = base64_encode(hash('sha256', $signatureString, true));
        $privateKeyPem = Crypt::decryptString($privateKeyEncrypted);

        $rawSignature = '';
        if (! openssl_sign($signatureString, $rawSignature, $privateKeyPem, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Failed to sign fiscal day: '.(openssl_error_string() ?: 'unknown error'));
        }

        return [
            'hash' => $hashBase64,
            'signature' => base64_encode($rawSignature),
        ];
    }

    /**
     * Build ZIMRA FDMS v7.2 Section 11 QR Code URL and 16-char verification code.
     *
     * QR format: {qrUrl}/{10-digit deviceID}{ddMMyyyy}{10-digit receiptGlobalNo}{16-char uppercase MD5 of deviceSignature}
     */
    public function buildQrAndVerificationCode(
        string $baseQrUrl,
        int $deviceId,
        CarbonInterface $receiptDate,
        int $receiptGlobalNo,
        string $deviceSignatureBase64
    ): array {
        $sigBytes = base64_decode($deviceSignatureBase64, true);
        if ($sigBytes === false) {
            $sigBytes = $deviceSignatureBase64;
        }
        $md5Hex16 = strtoupper(substr(md5($sigBytes), 0, 16));
        $verificationCode = implode('-', str_split($md5Hex16, 4));

        $qrPayload = sprintf(
            '%010d%s%010d%s',
            $deviceId,
            $receiptDate->format('dmY'),
            $receiptGlobalNo,
            $md5Hex16
        );

        $fullUrl = rtrim($baseQrUrl, '/').'/'.$qrPayload;

        return [
            'qr_url' => $fullUrl,
            'qr_data' => $qrPayload,
            'verification_code' => $verificationCode,
        ];
    }

    /**
     * Render a real, ISO/IEC 18004 scannable 2D QR code as a base64 SVG data URI
     * for offline rendering in DomPDF and browser previews.
     */
    public function generateQrDataUri(string $qrUrl): string
    {
        $options = new \chillerlan\QRCode\QROptions([
            'outputInterface' => \chillerlan\QRCode\Output\QRMarkupSVG::class,
            'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
            'scale' => 5,
            'outputBase64' => true,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ]);

        return (new \chillerlan\QRCode\QRCode($options))->render($qrUrl);
    }

    /**
     * Locate a valid openssl.cnf on Windows/Linux if PHP's default is unset.
     */
    private function resolveOpenSslConfig(): ?string
    {
        $env = getenv('OPENSSL_CONF');
        if ($env && is_file($env)) {
            return $env;
        }

        $candidates = [
            dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf',
            'C:\\php84\\extras\\ssl\\openssl.cnf',
            'C:\\php\\extras\\ssl\\openssl.cnf',
            '/etc/ssl/openssl.cnf',
            '/usr/lib/ssl/openssl.cnf',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
