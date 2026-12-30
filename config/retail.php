<?php

return [
    'roles' => [
        'System Administrator' => ['*'], 'Business Owner' => ['*'],
        'General Manager' => ['dashboard.view', 'branches.view', 'branches.create', 'branches.edit', 'company.view', 'users.view'],
        'Branch Manager' => ['dashboard.view', 'branches.view', 'branches.edit'],
        'Accountant' => ['dashboard.view', 'branches.view', 'company.view'],
        'Inventory Manager' => ['dashboard.view', 'branches.view'], 'Purchasing Officer' => ['dashboard.view', 'branches.view'],
        'Cashier' => ['dashboard.view'], 'Sales Assistant' => ['dashboard.view'],
        'HR Officer' => ['dashboard.view', 'users.view'], 'Payroll Officer' => ['dashboard.view'],
        'Auditor' => ['dashboard.view', 'branches.view', 'company.view', 'users.view', 'modules.view', 'audit.view'],
    ],
    'company_wide_roles' => ['System Administrator', 'Business Owner', 'General Manager', 'Accountant', 'Auditor', 'HR Officer'],
    'templates' => [
        'microfinance' => [
            'label' => 'Microfinance & Credit Institution (RBZ)',
            'tagline' => 'Multi-branch loan origination, KYC, SSB/payroll deductions, collateral, PAR aging, RBZ provisioning & GL.',
            'statutory_sector' => 'ict_services',
            'attributes' => ['Loan Product', 'Branch', 'Currency'],
            'recommended_modules' => [
                'microfinance_lending', 'microfinance_portfolio', 'accounting', 'currencies',
                'documents', 'signatures', 'compliance', 'hr', 'payroll', 'statutories',
                'strategy', 'reports',
            ],
        ],
        'law_firm' => [
            'label' => 'Law Firm & Legal Practice',
            'tagline' => 'Matters, Conflict Checks, Court Diary, Time Billing, LSZ Trust Accounting & Betterlink Legal AI Vault.',
            'statutory_sector' => 'ict_services',
            'attributes' => ['Practice Area', 'Jurisdiction', 'Tariff'],
            'recommended_modules' => [
                'legal_practice', 'legal_ai', 'accounting', 'documents', 'signatures',
                'crm', 'hr', 'payroll', 'statutories', 'compliance', 'reports', 'currencies',
            ],
        ],
        'accounting_audit_firm' => [
            'label' => 'Accounting, Tax & External Audit Firm (PAAB / ICAZ)',
            'tagline' => 'Multi-client practice desk, ZIMRA statutory radar, ISA 320 materiality, working papers, PBC requests, AI 100% GL forensics & read-only auditor portal.',
            'statutory_sector' => 'ict_services',
            'attributes' => ['Engagement Type', 'Standard', 'Billing Unit'],
            'recommended_modules' => [
                'accounting_audit_practice', 'internal_audit', 'accounting', 'statutories', 'documents',
                'corporate_governance', 'signatures', 'crm', 'recurring', 'hr', 'payroll', 'strategy', 'reports',
            ],
        ],
        'real_estate_property' => [
            'label' => 'Real Estate, Property Management & Developments (EACZ)',
            'tagline' => 'Properties & units, lease roll, EACZ landlord trust disbursements, QR-code Tenant Mobile PWA, maintenance & stand/unit instalment sales.',
            'statutory_sector' => 'real_estate',
            'attributes' => ['Property Type', 'GLA m2', 'Stand / Unit'],
            'recommended_modules' => [
                'real_estate_property', 'construction_qs', 'construction_pm', 'accounting', 'currencies',
                'documents', 'signatures', 'crm', 'statutories', 'compliance', 'hr', 'payroll', 'reports',
            ],
        ],
        'asset_management' => [
            'label' => 'Asset Management, Investment Funds & Wealth (SECZ / IPEC)',
            'tagline' => 'Client mandates & unit trusts, ZSE/VFEX/Money Market/Property holdings, live NAV, IPEC prescribed asset compliance & automated AUM fee billing.',
            'statutory_sector' => 'financial_services',
            'attributes' => ['Asset Class', 'Mandate', 'Currency'],
            'recommended_modules' => [
                'asset_management', 'accounting', 'currencies', 'corporate_governance', 'internal_audit',
                'documents', 'signatures', 'statutories', 'compliance', 'strategy', 'hr', 'payroll', 'reports',
            ],
        ],
        'farm_estate' => [
            'label' => 'Farming & Agricultural Estate (Small-Scale to Commercial)',
            'tagline' => 'Land blocks & irrigation, seasonal crop budgets, livestock/dairy/poultry herds, store-to-field input costing, harvest yields & TIMB/agro integration.',
            'statutory_sector' => 'agriculture',
            'attributes' => ['Crop / Enterprise', 'Season', 'Grade', 'Unit'],
            'recommended_modules' => [
                'farm_estate', 'agri_tobacco', 'inventory', 'sales', 'purchasing', 'accounting',
                'currencies', 'assets', 'hr', 'payroll', 'statutories', 'reports',
            ],
        ],
        'medical_practice' => [
            'label' => 'Medical Practice, Dental Clinic, Surgery & Mobile Wound Care',
            'tagline' => 'Patient EMR, dental & wound care tracking with serial healing photos, mobile kit-bag consumables auto-deduction, Medical Aid + Co-pay split billing & Mobile House-Call App.',
            'statutory_sector' => 'healthcare',
            'attributes' => ['Specialty', 'Sterile Pack / Batch', 'Expiry Date', 'Unit'],
            'recommended_modules' => [
                'medical_practice', 'inventory', 'sales', 'purchasing', 'accounting',
                'currencies', 'crm', 'documents', 'hr', 'payroll', 'statutories', 'reports',
            ],
        ],
        'education' => [
            'label' => 'Educational Institution (School, College & University)',
            'tagline' => 'Admissions, Students & Guardians, Boarding Hostels, Attendance, Classes, ZIMSEC Curriculum, Exams, Report Cards, Fees & GL, Payroll & Tuckshop POS.',
            'statutory_sector' => 'education',
            'attributes' => ['Level / Form', 'Term', 'Subject', 'Uniform / Book'],
            'recommended_modules' => [
                'school_sis', 'school_academics', 'sales', 'accounting', 'currencies',
                'inventory', 'pos', 'purchasing', 'hr', 'payroll', 'assets', 'documents',
                'statutories', 'reports',
            ],
        ],
        'water_catchment' => [
            'label' => 'Water Catchment Authority & Utility (ICWRMS / ZINWA)',
            'tagline' => 'Rivers, dams, gauging & water balance, borehole & driller registry, 3-tier permit approval with QR certificates, metered billing, enforcement & Field Officer PWA.',
            'statutory_sector' => 'public_utility',
            'attributes' => ['Sub-Catchment', 'Permit Class', 'Aquifer / Dam', 'Unit (ML)'],
            'recommended_modules' => [
                'water_catchment', 'sales', 'accounting', 'currencies', 'purchasing',
                'assets', 'compliance', 'documents', 'signatures', 'hr', 'payroll',
                'tenders', 'statutories', 'reports',
            ],
        ],
        'construction' => [
            'label' => 'Construction & Civil Engineering',
            'tagline' => 'Surveys, BOQs, Measured Work & IPCs, Site Stores, Gantt Charts, Delays, QA/QC, SHEQ/HIRA & Handovers.',
            'statutory_sector' => 'construction',
            'attributes' => ['Trade', 'Specification', 'Unit', 'Grade'],
            'recommended_modules' => [
                'accounting', 'inventory', 'purchasing', 'projects', 'manufacturing',
                'construction_qs', 'construction_site', 'construction_pm',
                'assets', 'tenders', 'compliance', 'documents', 'signatures',
                'hr', 'payroll', 'statutories', 'reports', 'currencies', 'backoffice',
            ],
        ],
        'general' => [
            'label' => 'General Retail & Wholesale',
            'tagline' => 'POS counter sales, inventory control, purchasing, loyalty, accounting & ZIMRA fiscalisation.',
            'statutory_sector' => 'retail',
            'attributes' => ['Brand', 'Unit'],
            'recommended_modules' => [
                'inventory', 'pos', 'sales', 'purchasing', 'accounting',
                'backoffice', 'loyalty', 'fiscalisation', 'statutories', 'reports', 'currencies',
            ],
        ],
        'manufacturing' => [
            'label' => 'Manufacturing & Industrial',
            'tagline' => 'Bills of materials, production orders, raw material stores, costing, accounting & statutories.',
            'statutory_sector' => 'manufacturing',
            'attributes' => ['Grade', 'Batch', 'Unit', 'Specification'],
            'recommended_modules' => [
                'inventory', 'manufacturing', 'purchasing', 'sales', 'accounting',
                'assets', 'hr', 'payroll', 'statutories', 'compliance', 'reports', 'currencies',
            ],
        ],
        'transport_logistics' => [
            'label' => 'Transport, 3PL Warehousing & Direct Load Exchange',
            'tagline' => 'Verified transporter registry, InDrive-style load bidding app, POD settlement, 3PL warehousing, fleet GPS & GL.',
            'statutory_sector' => 'transport_logistics',
            'attributes' => ['Fleet Class', 'Capacity', 'Unit'],
            'recommended_modules' => [
                'logistics_freight', 'assets', 'projects', 'accounting', 'sales', 'purchasing',
                'hr', 'payroll', 'statutories', 'compliance', 'documents', 'strategy', 'reports', 'currencies',
            ],
        ],
        'fuel_station' => [
            'label' => 'Fuel Service Station, Kiosk & Fitment Centre',
            'tagline' => 'Underground tank wet-stock dipping, pump shift totalizers, attendant cash-up, Kiosk POS, tyre/alignment bay & ZIMRA VFD.',
            'statutory_sector' => 'retail',
            'attributes' => ['Fuel Grade', 'Tyre Size', 'Brand', 'Unit'],
            'recommended_modules' => [
                'fuel_forecourt', 'pos', 'inventory', 'servicedesk', 'sales', 'purchasing',
                'accounting', 'currencies', 'fiscalisation', 'statutories', 'compliance', 'hr', 'payroll', 'reports',
            ],
        ],
        'mining' => [
            'label' => 'Mining & Quarrying',
            'tagline' => 'Plant & fleet, site stores, capital redemption (SIA 100%), SHEQ, payroll & procurement.',
            'statutory_sector' => 'mining',
            'attributes' => ['Grade', 'Site', 'Unit'],
            'recommended_modules' => [
                'inventory', 'purchasing', 'assets', 'projects', 'construction_site', 'construction_pm',
                'accounting', 'hr', 'payroll', 'statutories', 'compliance', 'documents', 'reports', 'currencies',
            ],
        ],
        'tobacco_contract' => [
            'label' => 'Tobacco Contract Growing Merchant (TIMB)',
            'tagline' => 'TIMB grower registry, seasonal input packages, depot issues, agronomy visits, bale grading, stop-order recovery & RBZ split.',
            'statutory_sector' => 'agriculture',
            'attributes' => ['Season', 'TIMB Grade', 'District', 'Unit'],
            'recommended_modules' => [
                'agri_tobacco', 'inventory', 'accounting', 'currencies', 'assets',
                'compliance', 'documents', 'signatures', 'hr', 'payroll', 'statutories', 'strategy', 'reports',
            ],
        ],
        'fertiliser_plant' => [
            'label' => 'Fertiliser Manufacturing & Agro-Inputs (Plant to Farmer)',
            'tagline' => 'Import landed costing, blending BOMs, N-P-K-S batch CoA, weighbridge dispatch, soil tests, fleet & agro-dealer sales.',
            'statutory_sector' => 'manufacturing',
            'attributes' => ['Blend / Formula', 'N-P-K-S', 'Bag Size', 'Batch'],
            'recommended_modules' => [
                'agri_fertiliser', 'manufacturing', 'inventory', 'purchasing', 'sales',
                'accounting', 'currencies', 'assets', 'tenders', 'compliance', 'documents',
                'hr', 'payroll', 'statutories', 'strategy', 'reports',
            ],
        ],
        'seed_company' => [
            'label' => 'Seed Company & Variety Distribution (Seed Co / K2)',
            'tagline' => 'Seed agronomy dossiers (yield, Natural Regions I–V, water regime, germination %), production batches, depot stock & top distributors.',
            'statutory_sector' => 'agriculture',
            'attributes' => ['Pack Size', 'Variety', 'Lot Number'],
            'recommended_modules' => [
                'inventory', 'manufacturing', 'sales', 'purchasing', 'accounting', 'currencies',
                'assets', 'tenders', 'crm', 'compliance', 'documents', 'hr', 'payroll', 'statutories', 'strategy', 'reports',
            ],
        ],
        'agro_chemicals' => [
            'label' => 'Agro-Chemicals & Crop Protection',
            'tagline' => 'Active ingredients, Zimbabwe toxicity colour bands, PHI intervals, batch expiry, depot distribution & agro-dealer sales.',
            'statutory_sector' => 'manufacturing',
            'attributes' => ['Pack Size', 'Formulation', 'Batch'],
            'recommended_modules' => [
                'inventory', 'manufacturing', 'sales', 'purchasing', 'accounting', 'currencies',
                'assets', 'tenders', 'crm', 'compliance', 'documents', 'hr', 'payroll', 'statutories', 'strategy', 'reports',
            ],
        ],
        'stockfeeds' => [
            'label' => 'Stockfeeds & Animal Nutrition Manufacturing',
            'tagline' => 'Feed formulations, crude protein/energy specs, mill batches, multi-depot distribution, POS & agro-dealer credit.',
            'statutory_sector' => 'manufacturing',
            'attributes' => ['Bag Size', 'Feed Form', 'Mill Batch'],
            'recommended_modules' => [
                'inventory', 'manufacturing', 'sales', 'pos', 'purchasing', 'accounting', 'currencies',
                'assets', 'crm', 'compliance', 'hr', 'payroll', 'statutories', 'strategy', 'reports',
            ],
        ],
        'agriculture' => [
            'label' => 'Agriculture & Agro-Processing',
            'tagline' => 'Farm inputs, stock control, fleet/machinery, seasonal payroll, accounting & ZIMRA SIA.',
            'statutory_sector' => 'agriculture',
            'attributes' => ['Variety', 'Season', 'Grade', 'Unit'],
            'recommended_modules' => [
                'inventory', 'purchasing', 'sales', 'assets', 'manufacturing',
                'accounting', 'hr', 'payroll', 'statutories', 'reports', 'currencies',
            ],
        ],
        'ict_services' => [
            'label' => 'ICT, Software & Professional Services',
            'tagline' => 'Projects, tenders, recurring billing, CRM, service desk, e-signatures, payroll & ZIMRA.',
            'statutory_sector' => 'ict_services',
            'attributes' => ['Service Tier', 'SLA', 'Unit'],
            'recommended_modules' => [
                'projects', 'crm', 'tenders', 'compliance', 'documents', 'signatures',
                'recurring', 'servicedesk', 'accounting', 'sales', 'hr', 'payroll', 'statutories', 'reports',
            ],
        ],
        'hospitality' => [
            'label' => 'Hospitality & Tourism',
            'tagline' => 'POS, inventory & recipes, accounting, payroll, loyalty & fiscalisation.',
            'statutory_sector' => 'hospitality',
            'attributes' => ['Category', 'Unit'],
            'recommended_modules' => [
                'inventory', 'pos', 'sales', 'purchasing', 'accounting',
                'hr', 'payroll', 'loyalty', 'fiscalisation', 'statutories', 'reports', 'currencies',
            ],
        ],
        'ngo_public' => [
            'label' => 'NGO, Education & Public Sector',
            'tagline' => 'Projects & grants, procurement, compliance vault, document management, HR & payroll.',
            'statutory_sector' => 'ngo_public',
            'attributes' => ['Programme', 'Grant Code', 'Unit'],
            'recommended_modules' => [
                'projects', 'purchasing', 'accounting', 'assets', 'compliance',
                'documents', 'signatures', 'hr', 'payroll', 'statutories', 'reports',
            ],
        ],
        'apparel' => [
            'label' => 'Apparel, Fashion & Lifestyle Retail',
            'tagline' => 'Size/colour variants, POS, loyalty, multi-branch retail & fiscalisation.',
            'statutory_sector' => 'retail',
            'attributes' => ['Size', 'Colour', 'Brand', 'Age group', 'Season'],
            'recommended_modules' => [
                'inventory', 'pos', 'sales', 'purchasing', 'accounting',
                'loyalty', 'fiscalisation', 'statutories', 'reports',
            ],
        ],
        'electronics' => [
            'label' => 'Electronics, Computers & Hardware',
            'tagline' => 'Serialised stock, warranty service desk, POS, B2B sales, tenders & fiscalisation.',
            'statutory_sector' => 'retail',
            'attributes' => ['Brand', 'Model', 'Processor', 'RAM', 'Storage', 'Warranty months', 'Serial number'],
            'recommended_modules' => [
                'inventory', 'pos', 'sales', 'purchasing', 'servicedesk',
                'tenders', 'accounting', 'fiscalisation', 'statutories', 'reports',
            ],
        ],
    ],
];
