<?php

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CompanyLogoController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LoyaltyController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\TradeController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? redirect(auth()->user()->isPlatformStaff() ? '/platform/organizations' : '/dashboard')
    : \Inertia\Inertia::render('Landing', [
        'whatsappNumber' => preg_replace('/\D+/', '', (string) config('services.betterlink.whatsapp', '')),
        'contactEmails' => config('services.betterlink.contact_recipients', [
            'sales@betterlinkone.com',
            'support@betterlinkone.com',
            'clemence@betterlinkone.com',
        ]),
    ]));

Route::post('/contact', [\App\Http\Controllers\PublicContactController::class, 'store'])->middleware('throttle:10,1');

Route::get('/sitemap.xml', function () {
    $base = rtrim((string) config('app.url', 'https://betterlinkone.com'), '/');
    $today = now()->format('Y-m-d');
    $urls = [
        ['loc' => $base.'/', 'priority' => '1.0', 'changefreq' => 'weekly'],
        ['loc' => $base.'/register', 'priority' => '0.9', 'changefreq' => 'monthly'],
        ['loc' => $base.'/login', 'priority' => '0.7', 'changefreq' => 'monthly'],
        ['loc' => $base.'/register?industry=construction', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => $base.'/register?industry=microfinance', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => $base.'/register?industry=law_firm', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => $base.'/register?industry=tobacco_contract', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => $base.'/register?industry=seed_company', 'priority' => '0.8', 'changefreq' => 'monthly'],
    ];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
    foreach ($urls as $u) {
        $xml .= "  <url>\n";
        $xml .= '    <loc>'.e($u['loc'])."</loc>\n";
        $xml .= "    <lastmod>{$today}</lastmod>\n";
        $xml .= "    <changefreq>{$u['changefreq']}</changefreq>\n";
        $xml .= "    <priority>{$u['priority']}</priority>\n";
        $xml .= "  </url>\n";
    }
    $xml .= '</urlset>';

    return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
});
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'loginPage'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/register', [AuthController::class, 'registerPage']);
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:registration');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth');
Route::get('/subscription', [\App\Http\Controllers\SubscriptionStatusController::class, 'show'])->middleware('auth');
Route::get('/portal/document/{id}', [TradeController::class, 'publicDocument'])->name('portal.document.public');
Route::get('/portal/document/{id}/download', [TradeController::class, 'downloadPublicDocument'])->name('portal.document.download');
Route::post('/portal/document/{id}/paynow', [\App\Http\Controllers\PaynowController::class, 'initiate'])->name('portal.paynow.initiate');
Route::post('/portal/paynow/webhook', [\App\Http\Controllers\PaynowController::class, 'webhook'])->name('portal.paynow.webhook');
Route::get('/portal/paynow/check/{ref}', [\App\Http\Controllers\PaynowController::class, 'checkStatus'])->name('portal.paynow.check');
Route::get('/portal/paynow/mock-checkout', [\App\Http\Controllers\PaynowController::class, 'mockCheckout'])->name('portal.paynow.mock-checkout');
Route::post('/portal/paynow/mock-complete', [\App\Http\Controllers\PaynowController::class, 'mockComplete'])->name('portal.paynow.mock-complete');
Route::get('/portal/documents/mobile-capture', [\App\Http\Controllers\DocumentManagementController::class, 'mobileCaptureForm'])->name('portal.documents.mobile-capture');
Route::post('/portal/documents/mobile-capture', [\App\Http\Controllers\DocumentManagementController::class, 'mobileCaptureStore'])->name('portal.documents.mobile-capture.store');
Route::get('/portal/sign/{token}', [\App\Http\Controllers\SignatureController::class, 'publicShow'])->name('portal.sign.show');
Route::post('/portal/sign/{token}', [\App\Http\Controllers\SignatureController::class, 'publicSubmit'])->name('portal.sign.submit');
Route::get('/portal/fleet/track/{token}', [\App\Http\Controllers\FixedAssetController::class, 'publicTrackerPage'])->name('portal.fleet.track');
Route::post('/portal/fleet/track/{token}', [\App\Http\Controllers\FixedAssetController::class, 'publicTrackerPing'])->name('portal.fleet.ping');

// White-label Multi-Tenant Microfinance Client Mobile App (Installable PWA + API)
Route::controller(\App\Http\Controllers\MfiBorrowerPortalController::class)->prefix('mfi-app/{slug}')->group(function () {
    Route::get('/', 'show');
    Route::get('/manifest.json', 'manifest');
    Route::post('/apply', 'apply')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::post('/login', 'login')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::get('/me', 'me');
    Route::post('/repay', 'repay')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
});

// White-label Multi-Tenant Transporter Direct Load Exchange Mobile App (Installable PWA + API)
Route::controller(\App\Http\Controllers\FreightTransporterPortalController::class)->prefix('freight-app/{slug}')->group(function () {
    Route::get('/', 'show');
    Route::get('/manifest.json', 'manifest');
    Route::post('/register', 'register')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::post('/login', 'login')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::get('/board', 'board');
    Route::post('/bid', 'bid')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::post('/trips/{loadId}', 'updateTrip')->whereNumber('loadId')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::post('/telemetry', 'telemetryWebhook')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::get('/chat', 'chatData');
    Route::post('/chat/direct', 'chatStartDirect')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::post('/chat/{channelId}/messages', 'chatSendMessage')->whereNumber('channelId')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::get('/chat/messages/{messageId}/attachment', 'chatAttachment')->whereNumber('messageId');
});

// Read-Only External Auditor Portal (Time-Limited Token Access — Zero Edit)
Route::get('/auditor-portal/{token}', [\App\Http\Controllers\ExternalAuditorPortalController::class, 'show']);

// White-label Multi-Tenant Property Tenant Rental App (QR-Scannable Installable PWA)
Route::controller(\App\Http\Controllers\TenantRentalPortalController::class)->prefix('tenant-app/{slug}')->group(function () {
    Route::get('/', 'show');
    Route::get('/manifest.json', 'manifest');
    Route::post('/login', 'login')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::get('/me', 'me');
    Route::post('/pay', 'pay')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::post('/tickets', 'createTicket')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
});

Route::middleware(['auth', 'platform'])->prefix('platform')->group(function () {
    Route::get('/organizations', [\App\Http\Controllers\PlatformOrganizationController::class, 'index']);
    Route::patch('/organizations/{tenantId}/subscription', [\App\Http\Controllers\PlatformOrganizationController::class, 'updateSubscription']);
});
Route::middleware(['auth', 'tenant'])->group(base_path('routes/inventory.php'));
Route::middleware(['auth', 'tenant'])->group(base_path('routes/pos.php'));
Route::middleware(['auth', 'tenant'])->group(base_path('routes/accounting.php'));
Route::middleware(['auth', 'tenant'])->group(base_path('routes/trade.php'));
Route::post('/ai-guide/onboarding-ask', [\App\Http\Controllers\AiGuideController::class, 'onboardingAsk'])->middleware('throttle:30,1');
Route::middleware(['auth', 'tenant'])->prefix('ai-guide')->controller(\App\Http\Controllers\AiGuideController::class)->group(function () {
    Route::get('/brief', 'brief');
    Route::post('/ask', 'ask');
});
foreach (['purchasing', 'sales', 'backoffice'] as $section) {
    Route::get('/'.$section, [TradeController::class, 'page'])->defaults('section', $section)->middleware(['auth', 'tenant', 'module:'.$section, 'module:accounting', 'module:inventory']);
}
Route::get('/accounting', [AccountingController::class, 'page'])->middleware(['auth', 'tenant', 'module:accounting']);
Route::middleware(['auth', 'tenant', 'module:loyalty'])->controller(LoyaltyController::class)->group(function () {
    Route::get('/loyalty', 'page');
    Route::patch('/loyalty/program', 'program');
    Route::post('/loyalty/promotions', 'promotion');
    Route::patch('/loyalty/promotions/{id}', 'promotion');
    Route::post('/loyalty/customers/{id}/enroll', 'enroll');
    Route::post('/loyalty/customers/{id}/withdraw', 'withdraw');
});
Route::middleware(['auth', 'tenant', 'module:pos', 'module:inventory'])->controller(PosController::class)->group(function () {
    Route::get('/pos', 'page');
    Route::get('/pos/sales/{id}/receipt', 'receipt');
    Route::get('/pos/returns/{id}/receipt', 'returnReceipt');
});
Route::get('/inventory', [InventoryController::class, 'page'])->middleware(['auth', 'tenant', 'module:inventory']);
Route::middleware(['auth', 'tenant', 'module:manufacturing', 'module:inventory'])->controller(\App\Http\Controllers\ManufacturingController::class)->group(function () {
    Route::get('/manufacturing', 'page');
    Route::post('/manufacturing/recipes', 'recipe');
    Route::patch('/manufacturing/recipes/{id}', 'recipe');
    Route::post('/manufacturing/orders', 'order');
    Route::post('/manufacturing/orders/{id}/complete', 'complete');
    Route::post('/manufacturing/orders/{id}/cancel', 'cancel');
});
Route::middleware(['auth', 'tenant'])->controller(WorkspaceController::class)->group(function () {
    Route::post('/company/logo', [CompanyLogoController::class, 'store'])->middleware('module:administration');
    Route::get('/company/logo', [CompanyLogoController::class, 'show']);
    foreach (['dashboard' => 'dashboard', 'branches' => 'branches', 'team' => 'access', 'company' => 'administration', 'modules' => 'administration', 'audit' => 'administration', 'tenders' => 'tenders', 'compliance' => 'compliance', 'documents' => 'documents', 'projects' => 'projects', 'crm' => 'crm', 'signatures' => 'signatures', 'recurring' => 'recurring', 'servicedesk' => 'servicedesk', 'assets' => 'assets', 'campaigns' => 'campaigns', 'fiscalisation' => 'fiscalisation', 'statutories' => 'statutories', 'construction_qs' => 'construction_qs', 'construction_site' => 'construction_site', 'construction_pm' => 'construction_pm', 'legal_practice' => 'legal_practice', 'legal_ai' => 'legal_ai', 'corporate_governance' => 'corporate_governance', 'strategy' => 'strategy', 'microfinance_lending' => 'microfinance_lending', 'microfinance_portfolio' => 'microfinance_portfolio', 'agri_tobacco' => 'agri_tobacco', 'agri_fertiliser' => 'agri_fertiliser', 'logistics_freight' => 'logistics_freight', 'fuel_forecourt' => 'fuel_forecourt', 'accounting_audit_practice' => 'accounting_audit_practice', 'internal_audit' => 'internal_audit', 'real_estate_property' => 'real_estate_property', 'asset_management' => 'asset_management'] as $section => $module) {
        Route::get('/'.$section, 'page')->defaults('section', $section)->middleware('module:'.$module);
    }
    Route::post('/branches', 'storeBranch')->middleware('module:branches');
    Route::patch('/branches/{id}', 'updateBranch')->middleware('module:branches');
    Route::post('/team', 'storeUser')->middleware('module:access');
    Route::patch('/team/{id}', 'updateUser')->middleware('module:access');
    Route::patch('/modules/{key}', 'module')->middleware('module:administration');
    Route::post('/modules/apply-preset', 'applyIndustryPreset')->middleware('module:administration');
    Route::patch('/company', 'company')->middleware('module:administration');
});

Route::middleware(['auth', 'tenant', 'module:compliance'])->controller(\App\Http\Controllers\ComplianceController::class)->group(function () {
    Route::get('/compliance/data', 'data');
    Route::post('/compliance/store', 'store');
    Route::post('/compliance/mark-na', 'markNotApplicable');
    Route::get('/compliance/download/{id}', 'download');
    Route::get('/compliance/preview/{id}', 'preview');
    Route::get('/compliance/history/{id}', 'history');
});

Route::middleware(['auth', 'tenant', 'module:statutories'])->controller(\App\Http\Controllers\StatutoriesController::class)->group(function () {
    Route::get('/statutories/data', 'data');
    Route::put('/statutories/profile', 'updateProfile');
    Route::post('/statutories/vat-working-files', 'createVatWorkingFile');
    Route::patch('/statutories/vat-working-files/{id}', 'updateVatWorkingFile')->whereNumber('id');
    Route::post('/statutories/vat-working-files/{id}/ai-opinion', 'vatAiOpinion')->whereNumber('id');
    Route::get('/statutories/vat-working-files/{id}/return', 'vatReturnView')->whereNumber('id');
    Route::post('/statutories/payroll/generate', 'generatePayroll');
    Route::post('/statutories/qpds/calculate', 'calculateQpds');
    Route::patch('/statutories/filings/{id}', 'updateFiling')->whereNumber('id');
    Route::post('/statutories/sia/sync-assets', 'syncSiaAssets');
    Route::post('/statutories/sia', 'storeSia');
    Route::patch('/statutories/sia/{id}', 'updateSia')->whereNumber('id');
});

Route::middleware(['auth', 'tenant'])->controller(\App\Http\Controllers\ConstructionController::class)->group(function () {
    Route::get('/construction/qs/data', 'qsData')->middleware('module:construction_qs');
    Route::post('/construction/units', 'storeUnit')->middleware('module:construction_qs');
    Route::post('/construction/surveys', 'storeSurvey')->middleware('module:construction_qs');
    Route::post('/construction/boq-items', 'storeBoqItem')->middleware('module:construction_qs');
    Route::post('/construction/ipcs', 'storeIpc')->middleware('module:construction_qs');
    Route::patch('/construction/ipcs/{id}/status', 'updateIpcStatus')->whereNumber('id')->middleware('module:construction_qs');
    Route::get('/construction/ipcs/{id}/certificate', 'ipcCertificateView')->whereNumber('id')->middleware('module:construction_qs');

    Route::get('/construction/site/data', 'siteData')->middleware('module:construction_site');
    Route::patch('/construction/warehouses/{id}/tag', 'tagWarehouse')->whereNumber('id')->middleware('module:construction_site');
    Route::post('/construction/site-issues', 'storeSiteIssue')->middleware('module:construction_site');

    Route::get('/construction/pm/data', 'pmData')->middleware('module:construction_pm');
    Route::post('/construction/gantt-tasks', 'storeGanttTask')->middleware('module:construction_pm');
    Route::patch('/construction/gantt-tasks/{id}', 'updateGanttTask')->whereNumber('id')->middleware('module:construction_pm');
    Route::post('/construction/risks', 'storeRisk')->middleware('module:construction_pm');
    Route::post('/construction/qaqc', 'storeQaqc')->middleware('module:construction_pm');
    Route::post('/construction/sheq', 'storeSheq')->middleware('module:construction_pm');
    Route::post('/construction/handovers', 'storeHandover')->middleware('module:construction_pm');
    Route::get('/construction/handovers/{id}/certificate', 'handoverCertificateView')->whereNumber('id')->middleware('module:construction_pm');
    Route::post('/construction/ai-advisory', 'aiAdvisory')->middleware('module:construction_pm');
});

Route::middleware(['auth', 'tenant'])->controller(\App\Http\Controllers\LegalController::class)->group(function () {
    Route::get('/legal/practice/data', 'practiceData')->middleware('module:legal_practice');
    Route::get('/legal/conflict-check', 'conflictCheck')->middleware('module:legal_practice');
    Route::post('/legal/matters', 'storeMatter')->middleware('module:legal_practice');
    Route::patch('/legal/matters/{id}', 'updateMatter')->whereNumber('id')->middleware('module:legal_practice');
    Route::delete('/legal/matters/{id}', 'destroyMatter')->whereNumber('id')->middleware('module:legal_practice');
    Route::post('/legal/court-dates', 'storeCourtDate')->middleware('module:legal_practice');
    Route::patch('/legal/court-dates/{id}', 'updateCourtDate')->whereNumber('id')->middleware('module:legal_practice');
    Route::patch('/legal/court-dates/{id}/status', 'updateCourtDate')->whereNumber('id')->middleware('module:legal_practice');
    Route::delete('/legal/court-dates/{id}', 'destroyCourtDate')->whereNumber('id')->middleware('module:legal_practice');
    Route::post('/legal/time-entries', 'storeTimeEntry')->middleware('module:legal_practice');
    Route::patch('/legal/time-entries/{id}', 'updateTimeEntry')->whereNumber('id')->middleware('module:legal_practice');
    Route::delete('/legal/time-entries/{id}', 'destroyTimeEntry')->whereNumber('id')->middleware('module:legal_practice');
    Route::post('/legal/matters/{id}/bill-wip', 'billMatterWip')->whereNumber('id')->middleware('module:legal_practice');
    Route::post('/legal/matters/{id}/statement-delivered', 'markStatementDelivered')->whereNumber('id')->middleware('module:legal_practice');
    Route::post('/legal/trust-transactions', 'storeTrustTransaction')->middleware('module:legal_practice');
    Route::post('/legal/trust-transactions/{id}/approve', 'approveTrustTransaction')->whereNumber('id')->middleware('module:legal_practice');
    Route::post('/legal/trust-transactions/{id}/reject', 'rejectTrustTransaction')->whereNumber('id')->middleware('module:legal_practice');
    Route::post('/legal/trust-reconciliations', 'saveTrustReconciliation')->middleware('module:legal_practice');
    Route::post('/legal/tariff-calculate', 'calculateTariff')->middleware('module:legal_practice');
    Route::get('/legal/audit-pack', 'auditPackView')->middleware('module:legal_practice');
    Route::get('/legal/matters/{id}/statement', 'matterStatementView')->whereNumber('id')->middleware('module:legal_practice');

    Route::get('/legal/ai/data', 'aiData')->middleware('module:legal_ai');
    Route::post('/legal/ai/vault', 'uploadVaultDocument')->middleware('module:legal_ai');
    Route::delete('/legal/ai/vault/{id}', 'destroyVaultDocument')->whereNumber('id')->middleware('module:legal_ai');
    Route::post('/legal/ai/vault/{id}/review', 'reviewVaultDocument')->whereNumber('id')->middleware('module:legal_ai');
    Route::post('/legal/ai/drafts', 'generateDraft')->middleware('module:legal_ai');
    Route::patch('/legal/ai/drafts/{id}', 'updateDraft')->whereNumber('id')->middleware('module:legal_ai');
    Route::patch('/legal/ai/drafts/{id}/status', 'updateDraft')->whereNumber('id')->middleware('module:legal_ai');
    Route::delete('/legal/ai/drafts/{id}', 'destroyDraft')->whereNumber('id')->middleware('module:legal_ai');
});

Route::middleware(['auth', 'tenant', 'module:corporate_governance'])->controller(\App\Http\Controllers\CorporateGovernanceController::class)->group(function () {
    Route::get('/governance/data', 'data');
    Route::post('/governance/registers', 'saveRegister');
    Route::patch('/governance/registers/{id}', 'saveRegister')->whereNumber('id');
    Route::delete('/governance/registers/{id}', 'deleteRegister')->whereNumber('id');
    Route::post('/governance/meetings', 'saveMeeting');
    Route::patch('/governance/meetings/{id}', 'saveMeeting')->whereNumber('id');
    Route::delete('/governance/meetings/{id}', 'deleteMeeting')->whereNumber('id');
    Route::post('/governance/contracts', 'saveContract');
    Route::patch('/governance/contracts/{id}', 'saveContract')->whereNumber('id');
    Route::delete('/governance/contracts/{id}', 'deleteContract')->whereNumber('id');
    Route::post('/governance/briefs', 'saveBrief');
    Route::patch('/governance/briefs/{id}', 'saveBrief')->whereNumber('id');
    Route::delete('/governance/briefs/{id}', 'deleteBrief')->whereNumber('id');
});

Route::middleware(['auth', 'tenant', 'module:strategy'])->controller(\App\Http\Controllers\StrategyController::class)->group(function () {
    Route::get('/strategy/data', 'data');
    Route::post('/strategy/plans', 'savePlan');
    Route::patch('/strategy/plans/{id}', 'savePlan')->whereNumber('id');
    Route::delete('/strategy/plans/{id}', 'deletePlan')->whereNumber('id');
    Route::post('/strategy/plans/{id}/approve', 'approvePlan')->whereNumber('id');
    Route::post('/strategy/plans/{id}/ai-brief', 'aiBrief')->whereNumber('id');
    Route::get('/strategy/plans/{id}/board-scorecard', 'boardScorecardView')->whereNumber('id');
    Route::post('/strategy/pillars', 'savePillar');
    Route::patch('/strategy/pillars/{id}', 'savePillar')->whereNumber('id');
    Route::delete('/strategy/pillars/{id}', 'deletePillar')->whereNumber('id');
    Route::post('/strategy/kpis', 'saveKpi');
    Route::patch('/strategy/kpis/{id}', 'saveKpi')->whereNumber('id');
    Route::delete('/strategy/kpis/{id}', 'deleteKpi')->whereNumber('id');
    Route::post('/strategy/checkins', 'recordCheckin');
});

Route::middleware(['auth', 'tenant'])->controller(\App\Http\Controllers\MicrofinanceController::class)->group(function () {
    Route::get('/mfi/lending/data', 'lendingData')->middleware('module:microfinance_lending');
    Route::post('/mfi/products', 'saveProduct')->middleware('module:microfinance_lending');
    Route::patch('/mfi/products/{id}', 'saveProduct')->whereNumber('id')->middleware('module:microfinance_lending');
    Route::post('/mfi/borrowers', 'saveBorrower')->middleware('module:microfinance_lending');
    Route::patch('/mfi/borrowers/{id}', 'saveBorrower')->whereNumber('id')->middleware('module:microfinance_lending');
    Route::post('/mfi/loans', 'createLoan')->middleware('module:microfinance_lending');
    Route::post('/mfi/loans/{id}/approve', 'approveLoan')->whereNumber('id')->middleware('module:microfinance_lending');
    Route::post('/mfi/loans/{id}/disburse', 'disburseLoan')->whereNumber('id')->middleware('module:microfinance_lending');
    Route::post('/mfi/repayments', 'recordRepayment')->middleware('module:microfinance_lending');
    Route::post('/mfi/ssb-batch', 'processSsbBatch')->middleware('module:microfinance_lending');
    Route::post('/mfi/collaterals', 'saveCollateral')->middleware('module:microfinance_lending');

    Route::get('/mfi/portfolio/data', 'portfolioData')->middleware('module:microfinance_portfolio');
    Route::post('/mfi/portfolio/post-provision', 'postRbzProvision')->middleware('module:microfinance_portfolio');
    Route::get('/mfi/portfolio/rbz-return', 'rbzReturnView')->middleware('module:microfinance_portfolio');
});

Route::middleware(['auth', 'tenant'])->controller(\App\Http\Controllers\AgricultureController::class)->group(function () {
    Route::get('/agri/tobacco/data', 'tobaccoData')->middleware('module:agri_tobacco');
    Route::post('/agri/tobacco/growers', 'saveGrower')->middleware('module:agri_tobacco');
    Route::post('/agri/tobacco/inputs', 'issueInput')->middleware('module:agri_tobacco');
    Route::post('/agri/tobacco/visits', 'recordAgronomyVisit')->middleware('module:agri_tobacco');
    Route::post('/agri/tobacco/bales', 'recordBaleSale')->middleware('module:agri_tobacco');
    Route::get('/agri/tobacco/timb-return', 'timbReturnView')->middleware('module:agri_tobacco');

    Route::get('/agri/fertiliser/data', 'fertiliserData')->middleware('module:agri_fertiliser');
    Route::post('/agri/fertiliser/landed-costs', 'saveLandedCost')->middleware('module:agri_fertiliser');
    Route::post('/agri/fertiliser/batch-coas', 'saveBatchCoa')->middleware('module:agri_fertiliser');
    Route::get('/agri/fertiliser/batch-coas/{id}/print', 'batchCoaView')->whereNumber('id')->middleware('module:agri_fertiliser');
    Route::post('/agri/fertiliser/dispatches', 'saveDispatch')->middleware('module:agri_fertiliser');
    Route::post('/agri/fertiliser/soil-tests', 'saveSoilTest')->middleware('module:agri_fertiliser');
});

Route::middleware(['auth', 'tenant'])->controller(\App\Http\Controllers\TeamChatController::class)->prefix('chat')->group(function () {
    Route::get('/data', 'data');
    Route::post('/channels', 'createChannel');
    Route::post('/channels/{channelId}/participants', 'addParticipant')->whereNumber('channelId');
    Route::post('/channels/{channelId}/messages', 'sendMessage')->whereNumber('channelId');
    Route::get('/messages/{messageId}/attachment', 'downloadAttachment')->whereNumber('messageId');
});

Route::middleware(['auth', 'tenant'])->controller(\App\Http\Controllers\LogisticsFuelController::class)->group(function () {
    Route::get('/freight/data', 'freightData')->middleware('module:logistics_freight');
    Route::post('/freight/transporters', 'saveTransporter')->middleware('module:logistics_freight');
    Route::post('/freight/transporters/{id}/verify', 'verifyTransporter')->whereNumber('id')->middleware('module:logistics_freight');
    Route::post('/freight/loads', 'createLoad')->middleware('module:logistics_freight');
    Route::post('/freight/bids/{bidId}/award', 'awardBid')->whereNumber('bidId')->middleware('module:logistics_freight');
    Route::post('/freight/loads/{id}/fulfilment', 'updateLoadFulfilment')->whereNumber('id')->middleware('module:logistics_freight');
    Route::post('/freight/storage', 'saveStorageBooking')->middleware('module:logistics_freight');
    Route::post('/freight/clearing', 'saveClearingRecord')->middleware('module:logistics_freight');
    Route::post('/freight/settlements', 'saveSettlementItem')->middleware('module:logistics_freight');
    Route::get('/freight/payouts/export-csv', 'exportPayoutCsv')->middleware('module:logistics_freight');
    Route::post('/freight/trip-expenses', 'saveTripExpense')->middleware('module:logistics_freight');
    Route::post('/freight/telemetry', 'ingestTelemetry')->middleware('module:logistics_freight');
    Route::get('/freight/pnl', 'freightPnl')->middleware('module:logistics_freight');
    Route::get('/freight/pnl/print', 'freightPnlView')->middleware('module:logistics_freight');

    Route::get('/fuel/data', 'fuelData')->middleware('module:fuel_forecourt');
    Route::post('/fuel/tanks', 'saveTank')->middleware('module:fuel_forecourt');
    Route::post('/fuel/deliveries', 'recordDelivery')->middleware('module:fuel_forecourt');
    Route::post('/fuel/shifts', 'recordShift')->middleware('module:fuel_forecourt');
    Route::post('/fuel/dips', 'recordDip')->middleware('module:fuel_forecourt');
    Route::post('/fuel/fleets', 'saveFleetAccount')->middleware('module:fuel_forecourt');
});

Route::middleware(['auth', 'tenant'])->controller(\App\Http\Controllers\AuditPracticeController::class)->group(function () {
    Route::get('/audit-practice/data', 'practiceData')->middleware('module:accounting_audit_practice');
    Route::post('/audit-practice/clients', 'saveClient')->middleware('module:accounting_audit_practice');
    Route::post('/audit-practice/engagements', 'createEngagement');
    Route::post('/audit-practice/working-papers', 'saveWorkingPaper');
    Route::post('/audit-practice/pbc', 'savePbc')->middleware('module:accounting_audit_practice');
    Route::post('/audit-practice/pbc/{id}', 'updatePbc')->whereNumber('id')->middleware('module:accounting_audit_practice');
    Route::post('/audit-practice/adjustments', 'saveAdjustment')->middleware('module:accounting_audit_practice');
    Route::post('/audit-practice/findings', 'saveFinding');
    Route::post('/audit-practice/findings/{id}', 'updateFinding')->whereNumber('id');
    Route::post('/audit-practice/engagements/{engagementId}/ai-management-letter', 'draftManagementLetter')->whereNumber('engagementId')->middleware('module:accounting_audit_practice');
    Route::get('/internal-audit/data', 'internalData')->middleware('module:internal_audit');
    Route::get('/accounting/ai-audit-scan', 'runAiForensicScan');
    Route::post('/accounting/auditor-pass', 'issueAuditorPass');
    Route::post('/accounting/auditor-pass/{id}/revoke', 'revokeAuditorPass')->whereNumber('id');
});

Route::middleware(['auth', 'tenant'])->controller(\App\Http\Controllers\CommandCenterController::class)->prefix('command-center')->group(function () {
    Route::get('/search', 'search');
    Route::get('/reminders', 'reminders');
});

Route::middleware(['auth', 'tenant'])->controller(\App\Http\Controllers\DivisionController::class)->group(function () {
    Route::get('/divisions', 'index');
    Route::post('/divisions', 'store');
    Route::patch('/divisions/{id}', 'update')->whereNumber('id');
    Route::post('/divisions/branches/{branchId}/assign', 'assignBranch')->whereNumber('branchId');
});

Route::middleware(['auth', 'tenant', 'module:real_estate_property'])->controller(\App\Http\Controllers\RealEstateController::class)->prefix('real-estate')->group(function () {
    Route::get('/data', 'data');
    Route::post('/properties', 'saveProperty');
    Route::post('/units', 'saveUnit');
    Route::post('/leases', 'createLease');
    Route::post('/rent-roll', 'generateRentRoll');
    Route::post('/invoices/{invoiceId}/pay', 'recordPayment')->whereNumber('invoiceId');
    Route::post('/disbursements', 'generateDisbursement');
    Route::post('/tickets', 'saveTicket');
    Route::post('/stand-sales', 'saveStandSale');
});

Route::middleware(['auth', 'tenant', 'module:asset_management'])->controller(\App\Http\Controllers\AssetManagementController::class)->prefix('asset-management')->group(function () {
    Route::get('/data', 'data');
    Route::post('/mandates', 'saveMandate');
    Route::post('/holdings', 'saveHolding');
    Route::post('/bill-fee', 'billFee');
    Route::get('/ai-commentary', 'aiCommentary');
});

Route::middleware(['auth', 'tenant', 'module:documents'])->controller(\App\Http\Controllers\DocumentManagementController::class)->group(function () {
    Route::get('/documents/data', 'data');
    Route::post('/documents/upload', 'upload');
    Route::get('/documents/{id}/preview', 'preview')->whereNumber('id');
    Route::get('/documents/{id}/download', 'download')->whereNumber('id');
    Route::patch('/documents/{id}', 'update')->whereNumber('id');
    Route::post('/documents/{id}/process', 'process')->whereNumber('id');
    Route::post('/documents/{id}/reject', 'reject')->whereNumber('id');
    Route::delete('/documents/{id}', 'destroy')->whereNumber('id');
});

Route::middleware(['auth', 'tenant', 'module:projects'])->controller(\App\Http\Controllers\ProjectController::class)->group(function () {
    Route::get('/projects/data', 'data');
    Route::post('/projects', 'store');
    Route::patch('/projects/{id}', 'update')->whereNumber('id');
    Route::post('/projects/{id}/tasks', 'addTask')->whereNumber('id');
    Route::patch('/projects/tasks/{taskId}', 'updateTask')->whereNumber('taskId');
    Route::post('/projects/{id}/costs', 'addCost')->whereNumber('id');
    Route::delete('/projects/costs/{costId}', 'deleteCost')->whereNumber('costId');
    Route::post('/projects/{id}/documents', 'linkDocument')->whereNumber('id');
    Route::delete('/projects/documents/{linkId}', 'unlinkDocument')->whereNumber('linkId');
    Route::get('/projects/{id}/pnl-pdf', 'pnlPdf')->whereNumber('id');
});

Route::middleware(['auth', 'tenant', 'module:crm'])->controller(\App\Http\Controllers\CrmController::class)->group(function () {
    Route::get('/crm/data', 'data');
    Route::post('/crm/leads', 'store');
    Route::patch('/crm/leads/{id}', 'update')->whereNumber('id');
    Route::post('/crm/leads/{id}/activities', 'addActivity')->whereNumber('id');
    Route::post('/crm/leads/{id}/convert-customer', 'convertCustomer')->whereNumber('id');
    Route::post('/crm/leads/{id}/ai-followup', 'aiFollowUp')->whereNumber('id');
    Route::delete('/crm/leads/{id}', 'destroy')->whereNumber('id');
});

Route::middleware(['auth', 'tenant', 'module:signatures'])->controller(\App\Http\Controllers\SignatureController::class)->group(function () {
    Route::get('/signatures/data', 'data');
    Route::post('/signatures', 'store');
});

Route::middleware(['auth', 'tenant', 'module:recurring'])->controller(\App\Http\Controllers\RecurringBillingController::class)->group(function () {
    Route::get('/recurring/data', 'data');
    Route::post('/recurring', 'store');
    Route::patch('/recurring/{id}/status', 'updateStatus')->whereNumber('id');
    Route::post('/recurring/{id}/run-now', 'runNow')->whereNumber('id');
    Route::delete('/recurring/{id}', 'destroy')->whereNumber('id');
});

Route::middleware(['auth', 'tenant', 'module:servicedesk'])->controller(\App\Http\Controllers\ServiceDeskController::class)->group(function () {
    Route::get('/servicedesk/data', 'data');
    Route::post('/servicedesk/tickets', 'store');
    Route::patch('/servicedesk/tickets/{id}/status', 'updateStatus')->whereNumber('id');
    Route::post('/servicedesk/tickets/{id}/logs', 'addLog')->whereNumber('id');
});

Route::middleware(['auth', 'tenant', 'module:assets'])->controller(\App\Http\Controllers\FixedAssetController::class)->group(function () {
    Route::get('/assets/data', 'data');
    Route::post('/assets', 'store');
    Route::patch('/assets/{id}', 'update')->whereNumber('id');
    Route::post('/assets/{id}/maintenance', 'addMaintenance')->whereNumber('id');
    Route::post('/assets/{id}/fuel', 'addFuel')->whereNumber('id');
    Route::post('/assets/{id}/tyres', 'addTyre')->whereNumber('id');
    Route::patch('/assets/tyres/{tyreId}', 'updateTyre')->whereNumber('tyreId');
    Route::get('/assets/{id}/report-pdf', 'maintenanceReportPdf')->whereNumber('id');
    Route::post('/assets/{id}/depreciate', 'depreciate')->whereNumber('id');
    Route::get('/assets/intelligence', 'intelligence');
    Route::post('/assets/intelligence/ai-advisory', 'aiAdvisory');
    Route::post('/assets/bonuses/calculate', 'calculateBonuses');
    Route::post('/assets/bonuses/{bonusId}/sync-payroll', 'syncBonusToPayroll')->whereNumber('bonusId');
});

Route::middleware(['auth', 'tenant', 'module:campaigns'])->controller(\App\Http\Controllers\CampaignController::class)->group(function () {
    Route::get('/campaigns/data', 'data');
    Route::post('/campaigns', 'store');
    Route::post('/campaigns/{id}/dispatch', 'dispatch')->whereNumber('id');
    Route::delete('/campaigns/{id}', 'destroy')->whereNumber('id');
});

Route::middleware(['auth', 'tenant', 'module:fiscalisation'])->controller(\App\Http\Controllers\FiscalisationController::class)->group(function () {
    Route::get('/fiscalisation/data', 'data');
    Route::post('/fiscalisation/devices', 'registerDevice');
    Route::patch('/fiscalisation/devices/{id}', 'updateDevice')->whereNumber('id');
    Route::post('/fiscalisation/devices/{id}/sync', 'syncConfig')->whereNumber('id');
    Route::post('/fiscalisation/devices/{id}/renew-certificate', 'renewCertificate')->whereNumber('id');
    Route::get('/fiscalisation/devices/{id}/server-certificate', 'serverCertificate')->whereNumber('id');
    Route::post('/fiscalisation/devices/{id}/open-day', 'openDay')->whereNumber('id');
    Route::post('/fiscalisation/devices/{id}/close-day', 'closeDay')->whereNumber('id');
    Route::post('/fiscalisation/devices/{id}/receipts', 'submitReceipt')->whereNumber('id');
    Route::post('/fiscalisation/devices/{id}/fiscalise-trade/{docId}', 'fiscaliseTradeDocument')->whereNumber('id')->whereNumber('docId');
    Route::get('/fiscalisation/receipts/{id}/pdf', 'receiptPdf')->whereNumber('id');
    Route::get('/fiscalisation/days/{id}/z-report', 'zReportPdf')->whereNumber('id');
    Route::get('/fiscalisation/days/{id}/offline-file', 'offlineFile')->whereNumber('id');
    Route::post('/fiscalisation/days/{id}/submit-offline', 'submitOfflineFile')->whereNumber('id');
    Route::post('/fiscalisation/devices/{id}/tax-mappings', 'storeTaxMapping')->whereNumber('id');
    Route::delete('/fiscalisation/tax-mappings/{id}', 'deleteTaxMapping')->whereNumber('id');
    Route::post('/fiscalisation/devices/{id}/currency-mappings', 'storeCurrencyMapping')->whereNumber('id');
    Route::delete('/fiscalisation/currency-mappings/{id}', 'deleteCurrencyMapping')->whereNumber('id');
    Route::post('/fiscalisation/devices/{id}/api-keys', 'createApiKey')->whereNumber('id');
    Route::delete('/fiscalisation/api-keys/{id}', 'revokeApiKey')->whereNumber('id');
});

Route::middleware(['auth', 'tenant', 'module:tenders'])->controller(\App\Http\Controllers\TenderController::class)->group(function () {
    Route::get('/tenders/data', 'data');
    Route::get('/tenders/{id}', 'show')->whereNumber('id');
    Route::post('/tenders', 'store');
    Route::match(['put', 'patch'], '/tenders/{id}', 'update')->whereNumber('id');
    Route::match(['put', 'patch'], '/tenders/{id}/status', 'updateStatus')->whereNumber('id');
    Route::post('/tenders/{id}/documents', 'uploadDocument')->whereNumber('id');
    Route::get('/tenders/documents/{documentId}/download', 'downloadDocument')->whereNumber('documentId');
    Route::get('/tenders/documents/{documentId}/preview', 'previewDocument')->whereNumber('documentId');
    Route::delete('/tenders/documents/{documentId}', 'deleteDocument')->whereNumber('documentId');
});

Route::middleware(['auth', 'tenant', 'module:tenders'])->controller(\App\Http\Controllers\TenderAnalysisController::class)->group(function () {
    Route::get('/tenders/{tenderId}/analysis', 'getAnalysis')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/analysis/run', 'runAnalysis')->whereNumber('tenderId');
    Route::patch('/tenders/requirements/{requirementId}', 'updateRequirement')->whereNumber('requirementId');
    Route::post('/tenders/{tenderId}/requirements', 'addRequirement')->whereNumber('tenderId');
    Route::delete('/tenders/requirements/{requirementId}', 'deleteRequirement')->whereNumber('requirementId');
});

Route::middleware(['auth', 'tenant', 'module:tenders'])->controller(\App\Http\Controllers\TenderTechnicalSpecController::class)->group(function () {
    Route::get('/tenders/{tenderId}/technical-specs', 'index')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/technical-specs/generate', 'generate')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/technical-specs/bulk-import', 'bulkImport')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/technical-specs', 'store')->whereNumber('tenderId');
    Route::patch('/tenders/technical-specs/{specId}', 'update')->whereNumber('specId');
    Route::delete('/tenders/technical-specs/{specId}', 'destroy')->whereNumber('specId');
    Route::get('/tenders/{tenderId}/technical-specs/export', 'export')->whereNumber('tenderId');
});

Route::middleware(['auth', 'tenant', 'module:tenders'])->controller(\App\Http\Controllers\TenderGapAnalysisController::class)->group(function () {
    Route::get('/tenders/{tenderId}/gap-analysis', 'show')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/gap-analysis/evaluate', 'evaluate')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/gap-analysis/override', 'recordOverride')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/gap-analysis/action-item', 'updateActionItem')->whereNumber('tenderId');
    Route::get('/tenders/{tenderId}/gap-analysis/export', 'exportCsv')->whereNumber('tenderId');
});

Route::middleware(['auth', 'tenant', 'module:tenders'])->controller(\App\Http\Controllers\TenderMilestoneController::class)->group(function () {
    Route::get('/tenders/{tenderId}/milestones', 'index')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/milestones', 'store')->whereNumber('tenderId');
    Route::patch('/tenders/milestones/{milestoneId}', 'update')->whereNumber('milestoneId');
    Route::delete('/tenders/milestones/{milestoneId}', 'destroy')->whereNumber('milestoneId');
    Route::post('/tenders/{tenderId}/milestones/generate-defaults', 'generateDefaults')->whereNumber('tenderId');

    Route::post('/tenders/{tenderId}/clarifications', 'storeClarification')->whereNumber('tenderId');
    Route::patch('/tenders/clarifications/{clarificationId}', 'updateClarification')->whereNumber('clarificationId');

    Route::get('/tenders/alerts', 'getAlerts');
    Route::post('/tenders/alerts/{alertId}/read', 'markAlertRead')->whereNumber('alertId');
    Route::post('/tenders/alerts/read-all', 'markAllAlertsRead');
    Route::post('/tenders/alerts/dispatch-now', 'dispatchAlerts');
});

Route::middleware(['auth', 'tenant', 'module:tenders'])->controller(\App\Http\Controllers\BidStudioController::class)->group(function () {
    Route::get('/tenders/{tenderId}/bid-proposal', 'show')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/bid-proposal/generate-all', 'generateAll')->whereNumber('tenderId');
    Route::post('/tenders/bid-proposal/sections/{sectionId}/regenerate', 'regenerateSection')->whereNumber('sectionId');
    Route::patch('/tenders/bid-proposal/sections/{sectionId}', 'updateSection')->whereNumber('sectionId');
    Route::patch('/tenders/bid-proposal/documents/{docId}', 'updateDocument')->whereNumber('docId');
    Route::patch('/tenders/{tenderId}/bid-proposal/status', 'updateStatus')->whereNumber('tenderId');
    Route::get('/tenders/{tenderId}/bid-proposal/export-html', 'exportHtml')->whereNumber('tenderId');
    Route::get('/tenders/{tenderId}/bid-proposal/export-doc', 'exportDoc')->whereNumber('tenderId');
});

Route::middleware(['auth', 'tenant', 'module:tenders'])->controller(\App\Http\Controllers\TenderPricingController::class)->group(function () {
    Route::get('/tenders/{tenderId}/pricing', 'show')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/pricing/items', 'storeItem')->whereNumber('tenderId');
    Route::patch('/tenders/pricing/items/{itemId}', 'updateItem')->whereNumber('itemId');
    Route::delete('/tenders/pricing/items/{itemId}', 'destroyItem')->whereNumber('itemId');
    Route::patch('/tenders/{tenderId}/pricing/settings', 'updateSettings')->whereNumber('tenderId');
    Route::get('/tenders/{tenderId}/pricing/items/{itemId}/inventory-sources', 'inventorySources')->whereNumber('tenderId')->whereNumber('itemId');
    Route::post('/tenders/{tenderId}/pricing/items/{itemId}/web-sources', 'webSources')->whereNumber('tenderId')->whereNumber('itemId');
    Route::post('/tenders/{tenderId}/pricing/supplier-quotes', 'uploadSupplierQuote')->whereNumber('tenderId');
    Route::patch('/tenders/{tenderId}/pricing/sources/{sourceId}', 'reviewSource')->whereNumber('tenderId')->whereNumber('sourceId');
    Route::post('/tenders/{tenderId}/pricing/approve', 'approve')->whereNumber('tenderId');
    Route::get('/tenders/{tenderId}/pricing/export-csv', 'exportCsv')->whereNumber('tenderId');
});

Route::middleware(['auth', 'tenant', 'module:tenders'])->controller(\App\Http\Controllers\TenderSubmissionController::class)->group(function () {
    Route::get('/tenders/{tenderId}/submissions', 'show')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/approvals', 'recordApproval')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/submissions', 'recordSubmission')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/opening-minutes', 'recordOpening')->whereNumber('tenderId');
});

Route::middleware(['auth', 'tenant', 'module:tenders'])->controller(\App\Http\Controllers\TenderAnalyticsController::class)->group(function () {
    Route::get('/tenders/analytics/dashboard', 'dashboard');
    Route::get('/tenders/{tenderId}/outcome', 'showOutcome')->whereNumber('tenderId');
    Route::post('/tenders/{tenderId}/outcome', 'recordOutcome')->whereNumber('tenderId');
    Route::get('/tenders/{tenderId}/audit-export', 'exportAuditCsv')->whereNumber('tenderId');
});

Route::middleware(['auth','tenant'])->group(base_path('routes/international.php'));
Route::middleware(['auth','tenant'])->group(base_path('routes/hr.php'));
Route::get('/currencies', [\App\Http\Controllers\InternationalController::class,'page'])->middleware(['auth','tenant','module:currencies','module:accounting','module:inventory']);
Route::get('/payroll', [\App\Http\Controllers\PayrollController::class, 'page'])->middleware(['auth','tenant','module:payroll']);
Route::get('/devices', [WorkspaceController::class, 'page'])->defaults('section', 'devices')->middleware(['auth', 'tenant', 'module:access']);
Route::middleware(['auth', 'tenant', 'module:reports'])->controller(ReportsController::class)->group(function () {
    Route::get('/reports', 'page');
    Route::get('/reports/export', 'export');
});
Route::middleware(['auth', 'tenant', 'module:access'])->group(function () {
    Route::post('/devices', [\App\Http\Controllers\DeviceController::class, 'enroll']);
    Route::post('/devices/{id}/revoke', [\App\Http\Controllers\DeviceController::class, 'revoke']);
});
Route::middleware(['auth','tenant','module:payroll'])->group(function () {
    Route::post('/payroll/rules', [\App\Http\Controllers\PayrollController::class, 'storeRule']);
    Route::post('/payroll/heads', [\App\Http\Controllers\PayrollController::class, 'storeHead']);
    Route::post('/payroll/medical-aid-providers', [\App\Http\Controllers\PayrollController::class, 'storeMedicalAidProvider']);
    Route::patch('/payroll/rules/{id}/approve', [\App\Http\Controllers\PayrollController::class, 'approveRule']);
    Route::post('/payroll/employees/{employeeId}/compensation', [\App\Http\Controllers\PayrollController::class, 'storeCompensation']);
    Route::post('/payroll/runs', [\App\Http\Controllers\PayrollController::class, 'storeRun']);
    Route::patch('/payroll/runs/{id}/approve', [\App\Http\Controllers\PayrollController::class, 'approveRun']);
    Route::post('/payroll/runs/{id}/post', [\App\Http\Controllers\PayrollController::class, 'postRun']);
    Route::post('/payroll/runs/{id}/reverse', [\App\Http\Controllers\PayrollController::class, 'reverseRun']);
    Route::post('/payroll/runs/{id}/settle', [\App\Http\Controllers\PayrollController::class, 'settleRun']);
    Route::get('/payroll/runs/{id}/register', [\App\Http\Controllers\PayrollController::class, 'exportRegister']);
    Route::get('/payroll/ytd', [\App\Http\Controllers\PayrollController::class, 'exportYearToDate']);
    Route::get('/payroll/returns/monthly', [\App\Http\Controllers\PayrollController::class, 'exportMonthlyReturn']);
    Route::get('/payroll/runs/{runId}/lines/{lineId}/payslip', [\App\Http\Controllers\PayrollController::class, 'payslip']);
    Route::post('/payroll/runs/{runId}/lines/{lineId}/payslip/email', [\App\Http\Controllers\PayrollController::class, 'emailPayslip']);
});


// Farm & Agricultural Estates
Route::get('/farm_estate', [WorkspaceController::class, 'page'])->defaults('section', 'farm_estate')->middleware(['auth', 'tenant', 'module:farm_estate']);
Route::middleware(['auth', 'tenant', 'module:farm_estate'])->prefix('farm-estate')->controller(\App\Http\Controllers\FarmEstateController::class)->group(function () {
    Route::get('/overview', 'overview');
    Route::post('/blocks', 'storeBlock');
    Route::post('/seasons', 'storeSeason');
    Route::post('/herds', 'storeHerd');
    Route::post('/operations', 'storeOperation');
});

// Medical, Dental, Surgery & Mobile Wound Care Practice
Route::get('/medical_practice', [WorkspaceController::class, 'page'])->defaults('section', 'medical_practice')->middleware(['auth', 'tenant', 'module:medical_practice']);
Route::middleware(['auth', 'tenant', 'module:medical_practice'])->prefix('medical-practice')->controller(\App\Http\Controllers\MedicalPracticeController::class)->group(function () {
    Route::get('/overview', 'overview');
    Route::post('/patients', 'storePatient');
    Route::post('/appointments', 'storeAppointment');
    Route::post('/encounters', 'storeEncounter');
    Route::patch('/encounters/{id}/claim', 'updateClaimStatus')->whereNumber('id');
});

// Installable Mobile Clinician House-Call App (PWA)
Route::prefix('clinic-app/{slug}')->controller(\App\Http\Controllers\ClinicMobileAppController::class)->group(function () {
    Route::get('/', 'show');
    Route::get('/bootstrap', 'bootstrap');
    Route::post('/patients', 'createPatient')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::post('/house-call', 'recordHouseCall')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
});

// Historical Transaction Division Reallocation
Route::middleware(['auth', 'tenant'])->prefix('company/divisions')->controller(\App\Http\Controllers\DivisionReallocationController::class)->group(function () {
    Route::get('/transactions', 'transactions');
    Route::post('/reallocate', 'reallocate');
});

// Education Suite (School / College / University — Native Betterlink One)
Route::get('/school_sis', [WorkspaceController::class, 'page'])->defaults('section', 'school_sis')->middleware(['auth', 'tenant', 'module:school_sis']);
Route::get('/school_academics', [WorkspaceController::class, 'page'])->defaults('section', 'school_academics')->middleware(['auth', 'tenant', 'module:school_academics']);
Route::middleware(['auth', 'tenant'])->prefix('education')->controller(\App\Http\Controllers\EducationController::class)->group(function () {
    Route::get('/sis/overview', 'sisOverview')->middleware('module:school_sis');
    Route::get('/academics/overview', 'academicsOverview')->middleware('module:school_academics');
    Route::post('/students', 'storeStudent')->middleware('module:school_sis');
    Route::post('/admissions', 'storeAdmission')->middleware('module:school_sis');
    Route::post('/admissions/{id}/enroll', 'enrollAdmission')->whereNumber('id')->middleware('module:school_sis');
    Route::post('/hostels', 'storeHostel')->middleware('module:school_sis');
    Route::post('/attendance', 'markAttendance')->middleware('module:school_sis');
    Route::post('/classes', 'storeClass')->middleware('module:school_academics');
    Route::post('/subjects', 'storeSubject')->middleware('module:school_academics');
    Route::post('/exams', 'storeExam')->middleware('module:school_academics');
    Route::post('/results', 'storeResult')->middleware('module:school_academics');
    Route::get('/report-card/{examId}/{studentId}', 'reportCard')->whereNumber('examId')->whereNumber('studentId')->middleware('module:school_academics');
    // Phase 2: School Fees, BEAM Grants, AI Statement Matcher & Timetable Generator
    Route::get('/fees/overview', 'feesOverview')->middleware('module:school_sis');
    Route::post('/fees/structures', 'storeFeeStructure')->middleware('module:school_sis');
    Route::post('/fees/generate-invoices', 'generateTermInvoices')->middleware('module:school_sis');
    Route::post('/fees/payments', 'recordFeePayment')->middleware('module:school_sis');
    Route::post('/fees/match-statement', 'matchBankStatement')->middleware('module:school_sis');
    Route::get('/timetable/overview', 'timetableOverview')->middleware('module:school_academics');
    Route::post('/timetable/generate', 'generateTimetable')->middleware('module:school_academics');
    Route::post('/timetable/slots', 'storeTimetableSlot')->middleware('module:school_academics');
    // Phase 3: Exam Candidates, Welfare/Exeat, Library, Transport, Reminders & MoPSE CSV
    Route::post('/candidates', 'registerCandidate')->middleware('module:school_academics');
    Route::post('/welfare', 'storeWelfareLog')->middleware('module:school_sis');
    Route::post('/welfare/{id}/close', 'closeWelfareLog')->whereNumber('id')->middleware('module:school_sis');
    Route::post('/library/books', 'storeBook')->middleware('module:school_sis');
    Route::post('/library/issue', 'issueBook')->middleware('module:school_sis');
    Route::post('/library/loans/{id}/return', 'returnBook')->whereNumber('id')->middleware('module:school_sis');
    Route::post('/transport/routes', 'storeRoute')->middleware('module:school_sis');
    Route::post('/transport/assign', 'assignRoute')->middleware('module:school_sis');
    Route::get('/fees/reminders', 'feeReminders')->middleware('module:school_sis');
    Route::get('/reports/mopse-csv', 'mopseCsv')->middleware('module:school_sis');
});

// Parent / Student Mobile PWA (/school-app/{slug})
Route::prefix('school-app/{slug}')->controller(\App\Http\Controllers\EducationController::class)->group(function () {
    Route::get('/', 'parentApp');
    Route::post('/lookup', 'parentLookup')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
});

// Integrated Catchment & Water Resources Management System (ICWRMS)
Route::get('/water_catchment', [WorkspaceController::class, 'page'])->defaults('section', 'water_catchment')->middleware(['auth', 'tenant', 'module:water_catchment']);
Route::middleware(['auth', 'tenant', 'module:water_catchment'])->prefix('water-catchment')->controller(\App\Http\Controllers\WaterCatchmentController::class)->group(function () {
    Route::get('/overview', 'overview');
    Route::post('/bodies', 'storeWaterBody');
    Route::post('/gauging', 'recordGauging');
    Route::post('/drillers', 'storeDriller');
    Route::post('/boreholes', 'storeBorehole');
    Route::post('/permits', 'storePermit');
    Route::post('/permits/{id}/decide', 'decidePermit')->whereNumber('id');
    Route::post('/permits/{id}/renew', 'renewPermit')->whereNumber('id');
    Route::post('/permits/{id}/transfer', 'transferPermit')->whereNumber('id');
    Route::get('/permits/{id}/certificate', 'permitCertificate')->whereNumber('id');
    Route::post('/meters', 'recordMeter');
    Route::post('/meters/bill-to-gl', 'billMetersToGl');
    Route::post('/quality-samples', 'storeQualitySample');
    Route::post('/wetlands', 'storeWetland');
    Route::get('/reports/executive-csv', 'executiveCsv');
    Route::post('/compliance', 'storeComplianceCase');
});

// Public QR Permit Verification, Stakeholder Portal, Field Officer PWA & IoT Telemetry API
Route::get('/water/verify/{token}', [\App\Http\Controllers\WaterCatchmentController::class, 'verifyPermit']);
Route::get('/water-portal/{slug}', [\App\Http\Controllers\WaterCatchmentController::class, 'stakeholderPortal']);
Route::post('/water-portal/{slug}/apply', [\App\Http\Controllers\WaterCatchmentController::class, 'publicApplyPermit'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
Route::prefix('water-app/{slug}')->controller(\App\Http\Controllers\WaterCatchmentController::class)->group(function () {
    Route::get('/', 'fieldApp');
    Route::get('/bootstrap', 'fieldBootstrap');
    Route::post('/meter', 'fieldMeterSubmit')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
    Route::post('/telemetry', 'ingestTelemetry')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);
});
