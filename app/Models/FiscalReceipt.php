<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FiscalReceipt extends TenantRecord
{
    protected $fillable = [
        'tenant_id', 'fiscal_device_id', 'fiscal_day_id', 'fiscal_day_no',
        'trade_document_id', 'external_ref', 'receipt_type', 'invoice_no',
        'receipt_counter', 'receipt_global_no', 'receipt_date', 'currency',
        'tax_inclusive', 'buyer_data', 'lines', 'taxes', 'payments',
        'receipt_total', 'receipt_notes', 'credit_debit_note', 'print_form',
        'device_hash', 'device_signature', 'previous_receipt_hash',
        'fdms_receipt_id', 'fdms_operation_id', 'server_signature',
        'qr_url', 'qr_data', 'verification_code', 'status', 'validation_color',
        'error_message', 'raw_response',
    ];

    protected $casts = [
        'fiscal_day_no' => 'integer',
        'receipt_counter' => 'integer',
        'receipt_global_no' => 'integer',
        'receipt_date' => 'datetime',
        'tax_inclusive' => 'boolean',
        'buyer_data' => 'array',
        'lines' => 'array',
        'taxes' => 'array',
        'payments' => 'array',
        'receipt_total' => 'float',
        'credit_debit_note' => 'array',
        'server_signature' => 'array',
        'raw_response' => 'array',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(FiscalDevice::class, 'fiscal_device_id');
    }

    public function fiscalDay(): BelongsTo
    {
        return $this->belongsTo(FiscalDay::class, 'fiscal_day_id');
    }

    public function tradeDocument(): BelongsTo
    {
        return $this->belongsTo(TradeDocument::class, 'trade_document_id');
    }
}
