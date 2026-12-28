<?php

use App\Http\Controllers\TradeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:accounting', 'module:inventory'])->prefix('trade')->controller(TradeController::class)->group(function () {
    Route::get('/data', 'index');
    Route::get('/customers/{id}', 'customer');
    Route::patch('/customers/{id}', 'updateCustomer');
    Route::delete('/customers/{id}', 'deleteCustomer');
    Route::delete('/quotes/{id}', 'deleteQuote')->whereNumber('id');
    Route::post('/quotes/{id}/archive', 'archiveQuote')->whereNumber('id');
    Route::post('/quotes/{id}/unarchive', 'unarchiveQuote')->whereNumber('id');
    Route::get('/history/{id}', 'history');
    Route::get('/documents/{id}/share-info', 'shareInfo')->whereNumber('id');
    Route::post('/documents/{id}/send-email', 'sendEmail')->whereNumber('id');
    Route::get('/print/{kind}/{id}', 'print')->where('kind', 'order|document');
    Route::get('/download/{kind}/{id}', 'download')->where('kind', 'order|document');
    Route::get('/statement/{role}/{partyId}', 'partyStatement')->where('role', 'customer|supplier')->whereNumber('partyId');
    Route::get('/statement/{role}/{partyId}/print', 'partyStatementPrint')->where('role', 'customer|supplier')->whereNumber('partyId');
    Route::post('/{action}/{id?}', 'action')->where('action', 'suppliers|orders|approve|cancel|receipts|direct-receipts|bills|direct-bills|customers|credits|quote-preview|quotes|invoices|direct-invoices|invoice-preview|invoice-edits|invoice-details|invoice-division|settlements|advance-receipts|allocate-receipt|returns|openings');
});
