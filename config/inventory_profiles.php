<?php

return [
    'profiles' => [
        'seed_company' => [
            'label' => 'Seed Company Agronomy & Variety Profile',
            'badge' => 'Seed & Variety Intelligence',
            'comparator_label' => 'Compare Seed Varieties',
            'features' => [
                'product_dossier' => true,
                'variety_comparator' => true,
                'distributor_ranking' => true,
                'germination_qc' => true,
            ],
            'fields' => [
                ['key' => 'crop_type', 'label' => 'Crop Type', 'type' => 'select', 'options' => ['Maize Hybrid', 'Soyabean', 'Winter Wheat', 'Sorghum', 'Sugar Beans', 'Groundnuts', 'Sunflower', 'Vegetable Seed']],
                ['key' => 'maturity_group', 'label' => 'Maturity Group', 'type' => 'select', 'options' => ['Ultra Early (<115d)', 'Very Early (115–125d)', 'Early (126–135d)', 'Medium (136–145d)', 'Late (>145d)']],
                ['key' => 'days_to_maturity', 'label' => 'Days to Maturity', 'type' => 'text', 'placeholder' => 'e.g. 137 days'],
                ['key' => 'yield_potential_tha', 'label' => 'Yield Potential (t/ha)', 'type' => 'text', 'placeholder' => 'e.g. 9 – 14 t/ha'],
                ['key' => 'natural_regions', 'label' => 'Zimbabwe Natural Regions', 'type' => 'text', 'placeholder' => 'e.g. Region IIa, IIb, III'],
                ['key' => 'water_regime', 'label' => 'Water Situation / Regime', 'type' => 'select', 'options' => ['Dryland / Rain-fed', 'Dryland & Supplementary Irrigation', 'Full Irrigation Recommended', 'Drought-Tolerant Low Rainfall']],
                ['key' => 'disease_tolerance', 'label' => 'Disease & Stress Tolerance', 'type' => 'text', 'placeholder' => 'e.g. High GLS, MSV & Cob Rot tolerance'],
                ['key' => 'seed_lot_number', 'label' => 'Seed Services Cert. Lot #', 'type' => 'text', 'placeholder' => 'e.g. ZW-SS-2026-0412'],
                ['key' => 'germination_percent', 'label' => 'Lab Germination (%)', 'type' => 'text', 'placeholder' => 'e.g. 96%'],
                ['key' => 'retest_date', 'label' => 'Germination Retest Date', 'type' => 'date', 'placeholder' => 'YYYY-MM-DD'],
            ],
        ],
        'agro_chemicals' => [
            'label' => 'Agro-Chemicals & Crop Protection Profile',
            'badge' => 'Crop Protection & Toxicity',
            'comparator_label' => 'Compare Formulations',
            'features' => [
                'product_dossier' => true,
                'variety_comparator' => true,
                'distributor_ranking' => true,
                'toxicity_band' => true,
            ],
            'fields' => [
                ['key' => 'active_ingredient', 'label' => 'Active Ingredient', 'type' => 'text', 'placeholder' => 'e.g. Atrazine 500 g/L SC'],
                ['key' => 'chemical_class', 'label' => 'Product Type', 'type' => 'select', 'options' => ['Herbicide', 'Insecticide', 'Fungicide', 'Nematicide', 'Acaricide', 'Adjuvant / Foliar']],
                ['key' => 'toxicity_band', 'label' => 'Zimbabwe Toxicity Band', 'type' => 'select', 'options' => ['Green (Caution)', 'Amber (Poison)', 'Red (Dangerous Poison)', 'Purple (Very Dangerous Poison)']],
                ['key' => 'target_pests', 'label' => 'Target Pests / Weeds / Diseases', 'type' => 'text', 'placeholder' => 'e.g. Fall Armyworm, Broadleaf weeds'],
                ['key' => 'target_crops', 'label' => 'Registered Crops', 'type' => 'text', 'placeholder' => 'e.g. Maize, Tobacco, Soyabeans'],
                ['key' => 'application_rate', 'label' => 'Application Rate', 'type' => 'text', 'placeholder' => 'e.g. 1.5 – 2.0 L/ha or 20ml / 15L'],
                ['key' => 'phi_days', 'label' => 'Pre-Harvest Interval (PHI)', 'type' => 'text', 'placeholder' => 'e.g. 14 days'],
                ['key' => 'batch_expiry', 'label' => 'Batch Expiry Date', 'type' => 'date', 'placeholder' => 'YYYY-MM-DD'],
            ],
        ],
        'stockfeeds' => [
            'label' => 'Stockfeeds & Animal Nutrition Profile',
            'badge' => 'Animal Nutrition & Feed Spec',
            'comparator_label' => 'Compare Feed Formulations',
            'features' => [
                'product_dossier' => true,
                'variety_comparator' => true,
                'distributor_ranking' => true,
            ],
            'fields' => [
                ['key' => 'species_stage', 'label' => 'Species & Growth Stage', 'type' => 'select', 'options' => ['Broiler Starter', 'Broiler Grower', 'Broiler Finisher', 'Layers Mash', 'Dairy 16% / 19%', 'Beef Pen Fattening', 'Pig Creep / Grower', 'Roadrunner / Free Range']],
                ['key' => 'crude_protein_pct', 'label' => 'Crude Protein (%)', 'type' => 'text', 'placeholder' => 'e.g. 21.5%'],
                ['key' => 'energy_mj_kg', 'label' => 'Metabolisable Energy', 'type' => 'text', 'placeholder' => 'e.g. 12.6 MJ/kg'],
                ['key' => 'crude_fibre_pct', 'label' => 'Crude Fibre (%)', 'type' => 'text', 'placeholder' => 'e.g. 4.5%'],
                ['key' => 'feeding_rate', 'label' => 'Recommended Feeding Rate', 'type' => 'text', 'placeholder' => 'e.g. 0.9 kg/bird (Day 1–14)'],
                ['key' => 'feed_form', 'label' => 'Feed Form', 'type' => 'select', 'options' => ['Crumble', 'Pellets', 'Mash', 'Concentrate']],
                ['key' => 'mill_batch', 'label' => 'Mill Batch / Lot #', 'type' => 'text', 'placeholder' => 'e.g. MILL-2612-08'],
                ['key' => 'shelf_life_expiry', 'label' => 'Best Before / Expiry', 'type' => 'date', 'placeholder' => 'YYYY-MM-DD'],
            ],
        ],
        'fertiliser_plant' => [
            'label' => 'Fertiliser Blend & Nutrient Profile',
            'badge' => 'N-P-K-S Blend Spec',
            'comparator_label' => 'Compare Fertiliser Blends',
            'features' => [
                'product_dossier' => true,
                'variety_comparator' => true,
                'distributor_ranking' => true,
            ],
            'fields' => [
                ['key' => 'npks_formula', 'label' => 'N-P-K-S Formula', 'type' => 'text', 'placeholder' => 'e.g. 6-15-12 + 7S'],
                ['key' => 'target_crops', 'label' => 'Recommended Crops', 'type' => 'text', 'placeholder' => 'e.g. Tobacco, Maize, Horticulture'],
                ['key' => 'application_rate', 'label' => 'Application Rate (kg/ha)', 'type' => 'text', 'placeholder' => 'e.g. 600 kg/ha basal'],
                ['key' => 'soil_ph_range', 'label' => 'Optimal Soil pH', 'type' => 'text', 'placeholder' => 'e.g. 5.5 – 6.5'],
                ['key' => 'coa_batch', 'label' => 'Latest CoA Batch #', 'type' => 'text', 'placeholder' => 'e.g. BCH-2612-01'],
            ],
        ],
        'default' => [
            'label' => 'Standard Enterprise Product Profile',
            'badge' => 'Product Intelligence',
            'comparator_label' => 'Compare Products',
            'features' => [
                'product_dossier' => true,
                'variety_comparator' => true,
                'distributor_ranking' => true,
            ],
            'fields' => [],
        ],
    ],
];
