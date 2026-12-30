<?php

namespace App\Services;

use App\Services\Ai\MistralClient;

final class AiGuideService
{
    /**
     * Master Betterlink One page & feature directory used both for instant contextual briefs
     * and for grounding AI navigation answers with real clickable links.
     *
     * @return array<string, array<string, mixed>>
     */
    public function directory(): array
    {
        return [
            'overview' => [
                'title' => 'Executive Overview',
                'href' => '/dashboard',
                'summary' => 'Your live command centre showing real-time Cash & Bank, Net Profit YTD, Debtors (AR), Creditors (AP), and clickable Live Action Reminders.',
                'highlights' => [
                    'Click any KPI card (Debtors, Creditors, Cash & Bank) to jump directly to the underlying ledger or open invoices.',
                    'Use Live Action Reminders to jump straight to overdue invoices or unallocated customer credits.',
                    'Press Ctrl+K anywhere to search modules, customers, suppliers, or quick-create documents.',
                ],
                'quick_prompts' => [
                    'How do I create a direct invoice without a quote?',
                    'Where do I see my ZIMRA VAT threshold?',
                    'How do I allocate a customer overpayment?',
                ],
                'keywords' => ['dashboard', 'overview', 'home', 'kpi', 'reminders', 'summary'],
            ],
            'sales' => [
                'title' => 'Customers & Sales (Revenue & Receivables)',
                'href' => '/sales',
                'summary' => 'Dedicated Revenue & Receivables workspace for Customers, Quotations, Invoices, Customer Receipts, Credit Returns, and Debtors Ageing.',
                'highlights' => [
                    'Invoices tab: Click "+ Create Direct Invoice (No Quote)" to bill directly, or click "..." on any row to open Customer GL, Statement (PDF), Paynow, or Credit Return.',
                    'Quotations tab: Create/revise quotes, convert to invoice, or Archive declined quotes via the "..." menu (view archived quotes in the status filter).',
                    'Customer Receipts tab: Record advance payments or allocate unallocated overpayment credits to open invoices.',
                    'Debtors Ageing tab: View overdue customer buckets and click "+ Allocate Opening Customer Balance".',
                ],
                'quick_prompts' => [
                    'Where do I print a customer statement or open Customer GL?',
                    'How do I archive an old quotation?',
                    'How do I allocate a customer overpayment to another invoice?',
                ],
                'keywords' => ['sales', 'customer', 'invoice', 'quote', 'quotation', 'archive', 'debtor', 'debtors', 'statement', 'receipt', 'overpayment', 'credit note', 'return', 'paynow', 'receivable', 'ar', 'aging', 'ageing'],
            ],
            'purchasing' => [
                'title' => 'Procurement & Payables',
                'href' => '/purchasing',
                'summary' => 'Dedicated Procurement & Payables workspace for Suppliers, Purchase Orders, Goods Received (GRVs), Supplier Bills, Payments, and Creditors Ageing.',
                'highlights' => [
                    'Purchase Orders tab: Click "+ New Purchase Order", approve drafts, and click "Receive goods" to create a GRV.',
                    'Goods Received tab: Click "+ Direct GRV (No PO)" to receive stock without a PO (configurable in Company Settings).',
                    'Supplier Invoices tab: Match bills to GRVs or post Direct Supplier Invoices straight to Expense/COGS, and open Supplier GL / Statement (PDF) from "...".',
                    'Creditors Ageing tab: Review overdue payables and click "+ Allocate Opening Supplier Balance".',
                ],
                'quick_prompts' => [
                    'How do I receive stock without a Purchase Order (Direct GRV)?',
                    'Where do I view a Supplier Statement or Creditor GL?',
                    'Where do I allocate an opening supplier balance?',
                ],
                'keywords' => ['procurement', 'purchasing', 'supplier', 'vendor', 'purchase order', 'po', 'grv', 'goods received', 'bill', 'creditor', 'creditors', 'payable', 'ap', 'supplier statement'],
            ],
            'accounting' => [
                'title' => 'Accounting & Finance (CFO Hub)',
                'href' => '/accounting',
                'summary' => 'Full double-entry General Ledger with CFO Overview, 30/60/90-day Cashflow Forecast, Budgets vs Actuals, Smart Bank Rules, Journals, and Financial Statements.',
                'highlights' => [
                    'Raise manual or correctional journals directly from the Journals tab.',
                    'Reconcile bank feeds using Smart Bank Rules and AI transaction categorization.',
                    'Review Comparative P&L, Balance Sheet, Trial Balance, and Cashflow projections.',
                ],
                'quick_prompts' => [
                    'How do I raise a correctional journal entry?',
                    'Where do I see my 30/60/90 day cashflow forecast?',
                    'How do I reconcile bank statements?',
                ],
                'keywords' => ['accounting', 'finance', 'journal', 'ledger', 'gl', 'bank', 'reconcile', 'cashflow', 'budget', 'trial balance', 'p&l', 'balance sheet', 'cfo'],
            ],
            'statutories' => [
                'title' => 'Tax & Statutories (ZIMRA, NSSA, ZIMDEF)',
                'href' => '/statutories',
                'summary' => 'Zimbabwe statutory compliance hub managing VAT working files & returns, ZIMRA USD $25,000 VAT Registration Threshold Monitor, PAYE, NSSA, SDF, ZIMDEF, QPDs, and Special Initial Allowance (SIA).',
                'highlights' => [
                    'Overview tab displays the live ZIMRA USD $25,000 rolling 12-month VAT Registration Threshold Monitor.',
                    'Create and edit VAT working files before locking final ZIMRA submission returns.',
                    'Track quarterly QPDs (10%/25%/30%/35%) and fixed-asset Special Initial Allowance schedules.',
                ],
                'quick_prompts' => [
                    'How does the ZIMRA $25,000 VAT threshold monitor work?',
                    'Where do I prepare a VAT working file?',
                    'How do I calculate Quarterly QPDs and SIA?',
                ],
                'keywords' => ['tax', 'vat', 'zimra', 'threshold', 'paye', 'nssa', 'zimdef', 'sdf', 'qpd', 'sia', 'statutories', 'statutory', 'fiscal'],
            ],
            'crm' => [
                'title' => 'CRM & Sales Pipeline',
                'href' => '/crm',
                'summary' => 'Kanban deal pipeline seamlessly synced with Customers & Sales — convert leads into customers, create quotations directly, and get AI follow-up coaching.',
                'highlights' => [
                    'Drag or move deals across stages; won deals sync automatically when quotations are invoiced.',
                    'Use AI Follow-Up Coach to draft WhatsApp/email outreach for stalled deals.',
                ],
                'quick_prompts' => [
                    'How do I convert a CRM lead into a sales quotation?',
                    'How does CRM sync with Customers & Sales?',
                ],
                'keywords' => ['crm', 'lead', 'leads', 'deal', 'pipeline', 'kanban', 'prospect', 'follow up'],
            ],
            'inventory' => [
                'title' => 'Inventory & Warehousing',
                'href' => '/inventory',
                'summary' => 'Multi-warehouse stock control with product/service catalog, stock adjustments, inter-warehouse transfers, and industry-specific attributes.',
                'highlights' => [
                    'Create stocked products or services with SKU, tax class, and selling prices.',
                    'Track live stock levels across branches and warehouses.',
                ],
                'quick_prompts' => [
                    'How do I add a new product or service?',
                    'How do I transfer stock between warehouses?',
                ],
                'keywords' => ['inventory', 'stock', 'product', 'warehouse', 'sku', 'transfer', 'catalog'],
            ],
            'pos' => [
                'title' => 'Point of Sale (POS)',
                'href' => '/pos',
                'summary' => 'Fast counter checkout supporting USD & ZiG multi-currency tenders, receipt printing, shift closures, and automatic GL & VAT threshold tracking.',
                'highlights' => [
                    'Scan or search products, apply discounts, and accept cash, card, EcoCash, or split payments.',
                    'POS sales automatically feed into your General Ledger and ZIMRA VAT Threshold Monitor.',
                ],
                'quick_prompts' => [
                    'How do POS sales sync with Accounting and VAT?',
                ],
                'keywords' => ['pos', 'point of sale', 'cashier', 'till', 'checkout', 'counter', 'shift'],
            ],
            'company' => [
                'title' => 'Company Settings & Divisions',
                'href' => '/company',
                'summary' => 'Configure company profile, logo, TIN/VAT number, organisational Divisions, and Commercial Document Controls (Direct Invoice & Direct GRV policies).',
                'highlights' => [
                    'Toggle "Allow Direct Customer Invoices without a Quotation" and "Allow Direct GRV without a PO" under Commercial Document Controls.',
                    'Create and manage Organisational Divisions (Company → Divisions → Branches → Warehouses).',
                    'Upload your company logo used on all PDFs and Statements.',
                ],
                'quick_prompts' => [
                    'Where do I enable or disable Direct Invoices without Quotes?',
                    'How do I add a new Division to my company?',
                ],
                'keywords' => ['company', 'settings', 'logo', 'division', 'divisions', 'policy', 'direct invoice', 'direct grv', 'tin', 'vat number', 'branch'],
            ],
            'modules' => [
                'title' => 'Modules & Industry Packs',
                'href' => '/modules',
                'summary' => 'Enable or disable Betterlink One modules tailored to your industry — Finance, Construction, Legal Practice, MFI, Logistics, Real Estate, Agriculture, and more.',
                'highlights' => [
                    'Turn industry-specific suites on or off at any time without cluttering your sidebar.',
                ],
                'quick_prompts' => [
                    'How do I enable Construction, Legal, or Logistics modules?',
                ],
                'keywords' => ['modules', 'enable', 'disable', 'industry', 'addon', 'activate'],
            ],
            'reports' => [
                'title' => 'Reports & Analytics',
                'href' => '/reports',
                'summary' => 'Central reporting suite for Financial Statements, Debtors & Creditors Ageing, Stock Valuation, VAT Schedules, and Management Analytics.',
                'highlights' => [
                    'Filter by date range, branch, or division and export clean printable reports.',
                ],
                'quick_prompts' => [
                    'Where can I view Debtors & Creditors Ageing reports?',
                ],
                'keywords' => ['reports', 'analytics', 'financial statements', 'export', 'pdf'],
            ],
            'tenders' => [
                'title' => 'Tender Management & AI Analysis',
                'href' => '/tenders',
                'summary' => 'Track PRAZ & corporate tenders, upload RFPs/BOQs, run AI compliance checks, and manage bid submissions.',
                'highlights' => [
                    'Track bid deadlines, bond requirements, and document checklists.',
                ],
                'quick_prompts' => [
                    'How do I run an AI tender compliance analysis?',
                ],
                'keywords' => ['tender', 'tenders', 'praz', 'rfp', 'bid', 'bidding'],
            ],
            'hr' => [
                'title' => 'HR & Payroll',
                'href' => '/hr',
                'summary' => 'Manage employees, leave, attendance, and Zimbabwean payroll (PAYE, NSSA, AIDS Levy, ZIMDEF) linked directly to Accounting and Statutories.',
                'highlights' => [
                    'Run monthly payroll and auto-post salary journals and statutory liabilities.',
                ],
                'quick_prompts' => [
                    'How does Payroll link to PAYE and NSSA in Statutories?',
                ],
                'keywords' => ['hr', 'payroll', 'salary', 'staff', 'employee', 'leave', 'payslip'],
            ],
            'farm_estate' => [
                'title' => 'Farm & Agricultural Estate',
                'href' => '/farm_estate',
                'summary' => 'Manage farm blocks/paddocks, seasonal crops, livestock & poultry herds, store-to-field input costing, harvest yields, and live TIMB Tobacco & Fertiliser integration.',
                'highlights' => [
                    'Register blocks/fields with hectarage & irrigation type, then run crop seasons with Cost-per-Ha tracking.',
                    'Track cattle, dairy, broilers, layers, pigs & vaccination schedules.',
                    'Syncs directly with Tobacco TIMB and Fertiliser Plant modules.',
                ],
                'quick_prompts' => [
                    'How do I log seed or fertiliser issued to a farm block?',
                    'Where do I track livestock herds and vaccinations?',
                ],
                'keywords' => ['farm', 'estate', 'crop', 'livestock', 'poultry', 'cattle', 'harvest', 'hectare', 'agriculture'],
            ],
            'medical_practice' => [
                'title' => 'Medical, Dental & Wound Care Practice',
                'href' => '/medical_practice',
                'summary' => 'Patient EMR, Dental & Wound Care procedures with camera healing photos, Mobile Kit-Bag consumables, Medical Aid + Cash split billing, and the Installable Mobile House-Call App.',
                'highlights' => [
                    'Copy or open the Mobile House-Call App (PWA) link at the top to use on a phone during house calls.',
                    'Record wound dimensions, snap progress photos, log dressings used, and split-bill Medical Aid (CIMAS/PSMAS/First Mutual) + patient co-pay.',
                ],
                'quick_prompts' => [
                    'How do I open the Mobile House-Call App on my phone?',
                    'How do I split-bill Medical Aid and patient co-payment?',
                ],
                'keywords' => ['medical', 'clinic', 'dental', 'surgery', 'wound', 'house call', 'patient', 'medical aid', 'cimas', 'psmas'],
            ],
            'school_sis' => [
                'title' => 'School SIS, Admissions & Boarding',
                'href' => '/school_sis',
                'summary' => 'Complete Student Information System: enrol students & guardians, review admissions applications, track boarding hostel beds, and mark daily attendance.',
                'highlights' => [
                    'Convert approved applicants to active students in one click from Admissions Pipeline.',
                    'Track day scholars vs boarders, BEAM/scholarship funding, and hostel bed occupancy.',
                ],
                'quick_prompts' => [
                    'How do I enrol a new student or boarder?',
                    'Where do I enter exam marks and print report cards?',
                ],
                'keywords' => ['school', 'student', 'admission', 'boarding', 'hostel', 'attendance', 'education', 'college', 'beam'],
            ],
            'school_academics' => [
                'title' => 'School Academics, Exams & Report Cards',
                'href' => '/school_academics',
                'summary' => 'Manage classes/streams, ZIMSEC/HEXCO/Cambridge subjects, exam sessions, automated A–U grading & points, and printable Student Performance Report PDFs.',
                'highlights' => [
                    'Enter marks to auto-calculate ZIMSEC grades & points.',
                    'Click PDF Report on any graded row to print an official student report card.',
                ],
                'quick_prompts' => [
                    'How do I print a student PDF report card?',
                ],
                'keywords' => ['exam', 'marks', 'grade', 'zimsec', 'report card', 'curriculum', 'subject', 'class', 'academics'],
            ],
            'water_catchment' => [
                'title' => 'ICWRMS Water Catchment Management',
                'href' => '/water_catchment',
                'summary' => 'Integrated Catchment & Water Resources Management for ZINWA & Catchment Councils: water bodies, water balance, boreholes & drillers, 3-tier permits with QR certificates, metered billing, enforcement, and Field Officer PWA.',
                'highlights' => [
                    'Process water use & drilling permits through Tier 1 → Tier 2 → Tier 3 approval and print QR-verifiable certificates.',
                    'Auto-flag borehole siting below 30m latrine / 50m fuel buffers and over-abstraction meter readings.',
                    'Open the Field Officer Mobile App link for offline-ready meter readings with GPS stamps.',
                ],
                'quick_prompts' => [
                    'How does the 3-tier water permit approval work?',
                    'Where do I open the ICWRMS Field Officer App?',
                ],
                'keywords' => ['water', 'catchment', 'zinwa', 'icwrms', 'dam', 'river', 'borehole', 'driller', 'permit', 'meter', 'wetland'],
            ],
        ];
    }

    /**
     * Quick deep-link shortcuts for common specific user intents.
     *
     * @return array<int, array{keywords: array<int, string>, label: string, href: string, tip: string}>
     */
    private function actionLinks(): array
    {
        return [
            [
                'keywords' => ['direct invoice', 'without quote', 'without quotation', 'no quote', 'invoice'],
                'label' => 'Open Invoices (+ Create Direct Invoice)',
                'href' => '/sales?tab=invoices',
                'tip' => 'Go to Customers & Sales → Invoices and click "+ Create Direct Invoice (No Quote)". You can also toggle this policy in Company Settings.',
            ],
            [
                'keywords' => ['archive', 'old quote', 'cancel quote', 'quotation'],
                'label' => 'Open Quotations',
                'href' => '/sales?tab=quotes',
                'tip' => 'Go to Customers & Sales → Quotations, click the "..." menu on any open quotation, and select "Archive quotation". Filter by "Archived quotations" to view or restore them.',
            ],
            [
                'keywords' => ['statement', 'customer gl', 'debtor gl', 'debtor statement', 'pdf'],
                'label' => 'Open Invoices (Customer GL & Statement)',
                'href' => '/sales?tab=invoices',
                'tip' => 'On Customers & Sales → Invoices, click the "..." button on any row and select "Customer General Ledger (GL)" or "Customer Statement (PDF Print)".',
            ],
            [
                'keywords' => ['overpayment', 'unallocated', 'allocate credit', 'advance receipt'],
                'label' => 'Open Customer Receipts (Allocate Credits)',
                'href' => '/sales?tab=customer_receipts',
                'tip' => 'Go to Customers & Sales → Customer receipts (or open the Customer GL modal) to allocate unallocated overpayment credits to any open invoice.',
            ],
            [
                'keywords' => ['debtor aging', 'debtors ageing', 'opening customer'],
                'label' => 'Open Debtors Ageing',
                'href' => '/sales?tab=debtors_aging',
                'tip' => 'Go to Customers & Sales → Debtors ageing to review overdue customer buckets or click "+ Allocate Opening Customer Balance".',
            ],
            [
                'keywords' => ['direct grv', 'without po', 'no po', 'receive goods', 'grv'],
                'label' => 'Open Goods Received (+ Direct GRV)',
                'href' => '/purchasing?tab=receipts',
                'tip' => 'Go to Procurement → Goods received and click "+ Direct GRV (No PO)" to receive stock directly without a Purchase Order.',
            ],
            [
                'keywords' => ['creditor', 'supplier statement', 'supplier gl', 'supplier bill', 'payable'],
                'label' => 'Open Supplier Invoices (Creditor GL & Statement)',
                'href' => '/purchasing?tab=bills',
                'tip' => 'Go to Procurement → Supplier invoices and click "..." on any bill to view Supplier General Ledger (GL) or Supplier Statement (PDF Print).',
            ],
            [
                'keywords' => ['creditor aging', 'creditors ageing', 'opening supplier'],
                'label' => 'Open Creditors Ageing',
                'href' => '/purchasing?tab=creditors_aging',
                'tip' => 'Go to Procurement → Creditors ageing to view overdue supplier payables or click "+ Allocate Opening Supplier Balance".',
            ],
            [
                'keywords' => ['vat', 'threshold', '25000', '25,000', 'zimra', 'qpd', 'paye', 'nssa', 'zimdef', 'sia'],
                'label' => 'Open Tax & Statutories',
                'href' => '/statutories',
                'tip' => 'Open Tax & Statutories from the sidebar to see the live ZIMRA USD $25,000 VAT Registration Threshold Monitor, VAT working files, PAYE, NSSA, QPDs, and SIA.',
            ],
            [
                'keywords' => ['journal', 'correctional', 'trial balance', 'cashflow', 'bank rule', 'reconcile'],
                'label' => 'Open Accounting & Finance',
                'href' => '/accounting',
                'tip' => 'Open Accounting & Finance to post correctional journals, run bank reconciliations, review budgets, and view 30/60/90-day cashflow forecasts.',
            ],
            [
                'keywords' => ['division', 'divisions', 'reallocate', 'historical', 'company setting', 'policy', 'logo'],
                'label' => 'Open Company Settings (Divisions & Reallocation)',
                'href' => '/company',
                'tip' => 'Open Company Settings → Organisational Divisions → "Reallocate Historical Transactions" tab to bulk-assign past invoices, receipts, bills, POS sales, and journals to Divisions without restarting them.',
            ],
            [
                'keywords' => ['crm', 'lead', 'deal', 'pipeline'],
                'label' => 'Open CRM & Pipeline',
                'href' => '/crm',
                'tip' => 'Open CRM & Pipeline to manage leads in Kanban view, create quotations directly from deals, and use the AI Follow-Up Coach.',
            ],
        ];
    }

    /**
     * Return a contextual page brief for the currently open section.
     */
    public function pageBrief(string $section): array
    {
        $dir = $this->directory();
        $key = strtolower(trim($section));
        if (isset($dir[$key])) {
            return ['section' => $key, ...$dir[$key]];
        }

        $label = ucwords(str_replace(['_', '-'], ' ', $key ?: 'workspace'));

        return [
            'section' => $key,
            'title' => $label,
            'href' => '/'.$key,
            'summary' => "You are viewing the {$label} module in Betterlink One. Ask me anything below to find features, workflows, or jump directly to another screen.",
            'highlights' => [
                'Use the top underline tabs to switch views without scrolling.',
                'Action forms open in slide-over drawers or modals so you never lose your place.',
                'Ask the AI Guide below to navigate directly to any feature in Betterlink One.',
            ],
            'quick_prompts' => [
                'Where do I create a direct invoice without a quote?',
                'Where do I see Debtors & Creditors Ageing?',
                'Where is the ZIMRA VAT threshold monitor?',
            ],
        ];
    }

    /**
     * Answer a user's navigation / how-to question with grounded clickable links.
     *
     * @param  array<int, string>  $enabledModules
     * @return array{answer: string, actions: array<int, array{label: string, href: string}>, source: string}
     */
    public function ask(string $question, string $currentSection, array $enabledModules = []): array
    {
        $q = strtolower(trim($question));
        $matchedActions = [];
        $matchedTips = [];

        foreach ($this->actionLinks() as $item) {
            foreach ($item['keywords'] as $kw) {
                if (str_contains($q, $kw)) {
                    $matchedActions[$item['href']] = ['label' => $item['label'], 'href' => $item['href']];
                    $matchedTips[] = $item['tip'];
                    break;
                }
            }
        }

        foreach ($this->directory() as $key => $entry) {
            foreach ($entry['keywords'] ?? [] as $kw) {
                if (str_contains($q, $kw)) {
                    if (! isset($matchedActions[$entry['href']])) {
                        $matchedActions[$entry['href']] = ['label' => 'Go to '.$entry['title'], 'href' => $entry['href']];
                    }
                    if (empty($matchedTips)) {
                        $matchedTips[] = $entry['summary'];
                    }
                    break;
                }
            }
        }

        $actions = array_slice(array_values($matchedActions), 0, 3);
        if (empty($actions)) {
            $actions = [
                ['label' => 'Customers & Sales', 'href' => '/sales'],
                ['label' => 'Procurement', 'href' => '/purchasing'],
                ['label' => 'Accounting & Finance', 'href' => '/accounting'],
            ];
        }

        $mistral = app(MistralClient::class);
        if ($mistral->shouldUseAsPrimary()) {
            $catalogLines = [];
            foreach ($this->directory() as $key => $entry) {
                $catalogLines[] = "- {$entry['title']} ({$entry['href']}): {$entry['summary']}";
            }
            foreach ($this->actionLinks() as $act) {
                $catalogLines[] = "- {$act['label']} ({$act['href']}): {$act['tip']}";
            }

            $system = 'You are the Betterlink One ERP AI Tour Guide. Answer concisely in 2-4 sentences with exact step-by-step instructions. '
                .'Return ONLY valid JSON: {"answer": "...", "actions": [{"label": "...", "href": "/..."}]}. '
                .'Only use href values from the provided catalog.';

            $prompt = "Current page: {$currentSection}\n"
                ."User question: {$question}\n\n"
                ."Betterlink One Navigation Catalog:\n".implode("\n", $catalogLines);

            $ai = $mistral->chatJson($prompt, $system, [], 8);
            if (is_array($ai) && ! empty($ai['answer'])) {
                $aiActions = [];
                foreach ($ai['actions'] ?? [] as $a) {
                    if (is_array($a) && ! empty($a['label']) && ! empty($a['href']) && str_starts_with((string) $a['href'], '/')) {
                        $aiActions[] = ['label' => (string) $a['label'], 'href' => (string) $a['href']];
                    }
                }

                return [
                    'answer' => (string) $ai['answer'],
                    'actions' => ! empty($aiActions) ? array_slice($aiActions, 0, 3) : $actions,
                    'source' => 'ai',
                ];
            }
        }

        $fallbackAnswer = ! empty($matchedTips)
            ? implode(' ', array_slice(array_unique($matchedTips), 0, 2))
            : 'Here are the main workspaces in Betterlink One. You can also press Ctrl+K anywhere to jump to any module, or click a shortcut below.';

        return [
            'answer' => $fallbackAnswer,
            'actions' => $actions,
            'source' => 'guide',
        ];
    }

    /**
     * Public onboarding & registration assistant for prospective users setting up their workspace.
     *
     * @return array{answer: string, source: string}
     */
    public function askOnboarding(string $question, int $step = 0, ?string $selectedIndustry = null): array
    {
        $q = strtolower(trim($question));

        $mistral = app(MistralClient::class);
        if ($mistral->shouldUseAsPrimary()) {
            $system = 'You are the Betterlink One ERP Onboarding Assistant helping a new organisation register. '
                .'Answer warmly and clearly in 2-4 short sentences. Mention exact field tips where helpful. '
                .'Return ONLY valid JSON: {"answer": "..."}. '
                .'Key facts: Betterlink One supports USD, ZWG, and ZAR multi-currency; industry selection auto-recommends the right modules (Construction, Microfinance, Law Firm, Accounting & Audit, Real Estate, Asset Management, Farming & Estates, Medical/Dental/Wound Care, Logistics & Fuel, Manufacturing, Retail); users can add Divisions, branches, and extra modules anytime later in Company Settings or Modules; financial year start is MM-DD (e.g. 01-01 for Jan 1); ZIMRA VAT standard rate is 15.5% and VAT registration threshold is USD $25,000/12 months.';

            $prompt = "Onboarding step index: {$step} (0=Owner Account, 1=Company & Industry, 2=Branch, Tax & Modules)\n"
                ."Currently selected industry: ".($selectedIndustry ?: 'not chosen yet')."\n"
                ."User question: {$question}";

            $ai = $mistral->chatJson($prompt, $system, [], 7);
            if (is_array($ai) && ! empty($ai['answer'])) {
                return ['answer' => (string) $ai['answer'], 'source' => 'ai'];
            }
        }

        if (str_contains($q, 'industry') || str_contains($q, 'which') || str_contains($q, 'sector') || str_contains($q, 'module')) {
            return [
                'answer' => 'Choose the industry closest to your core business (e.g., Construction, Farming & Estate, Medical/Dental/Wound Care, Law Firm, Microfinance, Real Estate, Logistics, Audit Firm, or General Retail). Betterlink One automatically recommends the best modules for that industry, and you can turn any extra module on or off anytime later under Modules.',
                'source' => 'guide',
            ];
        }
        if (str_contains($q, 'currency') || str_contains($q, 'usd') || str_contains($q, 'zwg') || str_contains($q, 'zig')) {
            return [
                'answer' => 'Set your primary reporting currency (most Zimbabwean organisations choose USD) as Base Currency, and tick any additional currencies you trade in (such as ZWG or ZAR). You can post multi-currency invoices, receipts, and bank accounts immediately after setup.',
                'source' => 'guide',
            ];
        }
        if (str_contains($q, 'division') || str_contains($q, 'branch') || str_contains($q, 'later')) {
            return [
                'answer' => 'Start with your primary branch and warehouse during registration. Once inside your workspace, go to Company Settings to add Organisational Divisions, extra branches, and even reallocate historical transactions across Divisions.',
                'source' => 'guide',
            ];
        }
        if (str_contains($q, 'vat') || str_contains($q, 'tax') || str_contains($q, 'zimra') || str_contains($q, 'financial year')) {
            return [
                'answer' => 'Enter your Financial Year Start as MM-DD (e.g. 01-01 for January 1) and your VAT rate (15.5% in Zimbabwe). If you are not yet VAT-registered, Betterlink One will automatically track your rolling 12-month sales and alert you as you approach the ZIMRA USD $25,000 VAT threshold.',
                'source' => 'guide',
            ];
        }

        return [
            'answer' => 'Fill in your owner details, select your industry so Betterlink One auto-configures the right modules, and enter your main branch & base currency. Everything — including Divisions, extra modules, logo, and tax settings — can be customized anytime after you sign in.',
            'source' => 'guide',
        ];
    }
}
