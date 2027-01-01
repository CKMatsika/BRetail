<?php

use App\Http\Controllers\AccountingController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:accounting')->prefix('accounting')->controller(AccountingController::class)->group(function () {
    Route::get('/data', 'index');
    Route::get('/reports', 'reports');
    Route::get('/export', 'export');
    Route::get('/statements/{id}', 'statement');
    Route::post('/{action}/{id?}', 'action')->where('action', 'setup|activate|accounts|mappings|periods|lock|unlock|journals|reverse|cashbook|cashbook-correct|cashbook-reverse|quick-supplier|purchases|banks|statements|match|unmatch|close|cancel');
});

Route::middleware('module:accounting')->prefix('accounting/intelligence')->controller(\App\Http\Controllers\AccountingIntelligenceController::class)->group(function () {
    Route::get('/overview', 'overview');
    Route::get('/divisions', 'divisions');
    Route::post('/budgets', 'saveBudget');
    Route::post('/bank-rules', 'saveBankRule');
    Route::delete('/bank-rules/{id}', 'deleteBankRule')->whereNumber('id');
    Route::post('/watchlist/toggle', 'toggleWatchlist');
    Route::post('/ai-categorize', 'aiSuggestCategory');
    Route::get('/ai-cfo-narrative', 'aiCfoNarrative');
    Route::post('/aaje/{adjustmentId}/post', 'postAcceptedAaje')->whereNumber('adjustmentId');
});
