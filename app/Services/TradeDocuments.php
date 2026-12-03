<?php

namespace App\Services;

use App\Models\TradeAllocation;
use App\Models\TradeDocument;
use App\Models\TradeDocumentDetail;

final class TradeDocuments
{
    public function present(TradeDocument $doc): array
    {
        $versions = $doc->versions();
        $root = end($versions);
        $details = TradeDocumentDetail::where('document_id', $doc->id)->latest('id')->first();
        $superseded = ! TradeDocument::current()->whereKey($doc->id)->exists();
        $customer = $doc->customer_id ? \App\Models\PosCustomer::withoutGlobalScopes()->find($doc->customer_id) : null;
        $supplier = $doc->supplier_id ? \App\Models\Supplier::withoutGlobalScopes()->find($doc->supplier_id) : null;
        $contactEmail = $customer?->email ?: $supplier?->email;
        $contactPhone = $customer?->phone ?: $supplier?->phone;
        $contactAddress = $customer?->address ?: $supplier?->address;

        $paidDocumentType = null;
        $paidDocumentNumber = null;
        $paidQuoteNumber = null;
        $isAdvancePayment = false;

        if (in_array($doc->kind, ['customer_receipt', 'supplier_payment'], true)) {
            if ($doc->parent_id) {
                $parent = TradeDocument::withoutGlobalScopes()->find($doc->parent_id);
                if ($parent) {
                    $paidDocumentNumber = $parent->display_number;
                    $paidDocumentType = match ($parent->kind) {
                        'invoice' => 'Invoice',
                        'quote' => 'Quotation',
                        'bill' => 'Supplier Invoice',
                        'opening_receivable', 'opening_payable' => 'Opening Balance',
                        default => ucwords(str_replace('_', ' ', $parent->kind)),
                    };
                    if ($parent->kind === 'quote') {
                        $paidQuoteNumber = $parent->display_number;
                        $isAdvancePayment = true;
                    } elseif ($parent->kind === 'invoice' && $parent->parent_id) {
                        $rootQuote = TradeDocument::withoutGlobalScopes()->find($parent->parent_id);
                        if ($rootQuote && $rootQuote->kind === 'quote') {
                            $paidQuoteNumber = $rootQuote->display_number;
                        }
                    }
                }
            } else {
                $isAdvancePayment = true;
            }
        }

        return [...$doc->toArray(), 'number' => $root->number, 'document_id' => $root->id,
            'version' => count($versions), 'superseded' => $superseded,
            'has_history' => count($versions) > 1 || (bool) $details,
            'reference' => $details?->reference ?? $doc->reference,
            'notes' => $details ? $details->notes : $doc->notes,
            'invoice_editable' => $doc->kind === 'invoice' && ! $superseded && ! TradeAllocation::where('target_id', $doc->id)->exists(),
            'customer_email' => $contactEmail,
            'customer_phone' => $contactPhone,
            'customer_address' => $contactAddress,
            'paid_document_type' => $paidDocumentType,
            'paid_document_number' => $paidDocumentNumber,
            'paid_quote_number' => $paidQuoteNumber,
            'is_advance_payment' => $isAdvancePayment,
            'signature' => \App\Models\DocumentSignature::withoutGlobalScopes()
                ->where('tenant_id', $doc->tenant_id)
                ->where('document_id', $doc->id)
                ->where('status', 'signed')
                ->latest('signed_at')
                ->first(['signer_name', 'signer_title', 'signature_type', 'signature_data', 'signed_at'])?->toArray(),
        ];
    }
}
