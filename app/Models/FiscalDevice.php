<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FiscalDevice extends TenantRecord
{
    protected $fillable = [
        'tenant_id', 'branch_id', 'device_id', 'serial_no', 'activation_key',
        'model_name', 'model_version', 'environment', 'operating_mode', 'key_algorithm',
        'taxpayer_name', 'taxpayer_tin', 'vat_number', 'branch_name',
        'branch_address', 'branch_contacts', 'qr_url',
        'private_key_encrypted', 'csr_pem', 'certificate_pem', 'certificate_valid_till',
        'applicable_taxes', 'status', 'current_fiscal_day_no', 'fiscal_day_status',
        'fiscal_day_opened_at', 'last_receipt_global_no', 'last_receipt_counter',
        'last_receipt_hash', 'auto_fiscalise_sales', 'webhook_url', 'webhook_secret',
        'last_ping_at',
    ];

    protected $hidden = [
        'private_key_encrypted',
        'activation_key',
        'webhook_secret',
    ];

    protected $casts = [
        'device_id' => 'integer',
        'branch_address' => 'array',
        'branch_contacts' => 'array',
        'applicable_taxes' => 'array',
        'certificate_valid_till' => 'datetime',
        'fiscal_day_opened_at' => 'datetime',
        'last_ping_at' => 'datetime',
        'current_fiscal_day_no' => 'integer',
        'last_receipt_global_no' => 'integer',
        'last_receipt_counter' => 'integer',
        'auto_fiscalise_sales' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function fiscalDays(): HasMany
    {
        return $this->hasMany(FiscalDay::class)->orderByDesc('fiscal_day_no');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(FiscalReceipt::class)->orderByDesc('receipt_global_no');
    }

    public function taxMappings(): HasMany
    {
        return $this->hasMany(FiscalTaxMapping::class)->orderBy('tax_id');
    }

    public function currencyMappings(): HasMany
    {
        return $this->hasMany(FiscalCurrencyMapping::class)->orderBy('source_currency');
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(FiscalApiKey::class)->orderByDesc('id');
    }
}
