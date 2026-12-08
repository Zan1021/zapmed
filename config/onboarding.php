<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Charge-at-booking onboarding — feature flag
    |--------------------------------------------------------------------------
    | Which treatment slugs use the NEW onboarding journey (Assessment → Review
    | → Your details → Book → Pay, with the consultation fee charged at
    | confirmation). Any slug not listed keeps the existing BookAppointment flow.
    |
    | Every treatment that has a live question-bank manifest is enabled (all 18), each
    | verified end-to-end by tests/Feature/TreatmentJourneyWalkTest. A slug with no live
    | manifest would fall back to the legacy config questions, so add a slug here only
    | once its category is imported + published. Override per environment with
    | ONBOARDING_ENABLED_SLUGS=slug1,slug2 (or '*' for everything).
    */
    'enabled_slugs' => array_filter(
        array_map('trim', explode(',', (string) env('ONBOARDING_ENABLED_SLUGS', implode(',', [
            'acid-reflux-treatment', 'acne-treatment', 'anti-aging-treatment', 'bacterial-vaginosis-treatment',
            'birth-control', 'cold-sores-treatment', 'erectile-dysfunction-treatment', 'genital-herpes-101',
            'genital-warts-treatment', 'gp-consult', 'haemorrhoids-treatment', 'hair-loss-treatment',
            'menopause-management', 'premature-ejaculation-treatment', 'rosacea-treatment', 'sti-treatment',
            'uti-treatment', 'weight-loss',
        ]))))
    ),

    /*
    |--------------------------------------------------------------------------
    | "Find your care" opening step (Craig's weight-loss onboarding, 4 Dec 2026)
    |--------------------------------------------------------------------------
    | Slugs that open on a short welcome step (what happens, what it costs) before the first
    | question. Anything not listed starts straight on question 1.
    */
    'care_intro_slugs' => array_filter(
        array_map('trim', explode(',', (string) env('ONBOARDING_CARE_INTRO_SLUGS', 'weight-loss')))
    ),

    /*
    | Plan choice on the welcome step (Craig's "once-off or subscription"). The fee is ALWAYS taken from
    | here on the server, never from the page. Switch off with ONBOARDING_PLAN_CHOICE=false, which brings
    | back the single R700 starting consultation. Fees in cents.
    */
    'plans' => env('ONBOARDING_PLAN_CHOICE', true) ? [
        'weight-loss' => [
            'subscription' => [
                'label' => 'Subscription',
                'fee_cents' => 70000,
                'tag' => 'Starting consultation',
                'blurb' => '45-minute doctor consultation, health coach course, delivery and a three-month prescription if appropriate.',
                'extras' => [['Monthly subscription', 'R450'], ['Follow-up consultation', 'R300']],
            ],
            'once_off' => [
                'label' => 'Once-off',
                'fee_cents' => 80000,
                'tag' => 'First visit',
                'blurb' => 'Doctor consultation and a three-month prescription if appropriate. No monthly fee.',
                'extras' => [['Follow-up consultation', 'R300'], ['Delivery', 'R250']],
            ],
        ],
    ] : [],
    /*
    | Show the "What could treatment cost per month?" medicine cards on the welcome step.
    | OFF by default: naming prescription-only medicines with prices on a public page needs a
    | compliance check first (SA advertising rules for scheduled medicines). Prices are in cents.
    */
    'show_medicine_prices' => (bool) env('ONBOARDING_SHOW_MEDICINE_PRICES', false),

    'medicine_cards' => [
        [
            'name' => 'Wegovy',
            'pack' => '0.25 mg pen (1.5 ml)',
            'price_cents' => 132000,
            'maker' => 'Novo Nordisk',
            'intro' => 'Wegovy contains semaglutide. The once-weekly injection is used with a reduced-calorie diet and increased physical activity for weight management in eligible patients.',
            'results' => 'In a 68-week study of adults with obesity or overweight and a weight-related condition, average weight loss with semaglutide 2.4 mg was about 15%, compared with about 2.5% with placebo. These are study averages, not a prediction for an individual or results from the starting dose.',
            'url' => 'https://www.wegovy.com/content/dam/obesity/wegovy/images/pdf/Wegovy-Patient-Brochure.pdf',
        ],
        [
            'name' => 'Mounjaro',
            'pack' => '2.5 mg KwikPen',
            'price_cents' => 389500,
            'maker' => 'Eli Lilly',
            'intro' => 'Mounjaro contains tirzepatide, a once-weekly injection acting on GIP and GLP-1 receptors. Your doctor will discuss the locally approved uses and suitability for your health needs.',
            'results' => 'In the 72-week SURMOUNT-1 trial in adults without diabetes, tirzepatide produced average weight loss of 15.0% to 20.9% across 5-15 mg doses, compared with 3.1% with placebo, alongside diet and physical activity. These are study averages at maintenance doses, not expected results from the 2.5 mg starting dose.',
            'url' => 'https://investor.lilly.com/node/53976',
        ],
    ],

    /*
    | How long a chosen slot is held (reserved) while the patient completes
    | payment, before the reservation is swept and the slot released.
    */
    'reservation_minutes' => (int) env('ONBOARDING_RESERVATION_MINUTES', 15),

    /*
    | Fallback consultation fee in CENTS if neither the doctor profile nor the
    | treatment config supplies one. R450.00 = 45000. (Fee is always bound
    | server-side; never trusted from the client.)
    */
    'default_fee_cents' => (int) env('ONBOARDING_DEFAULT_FEE_CENTS', 45000),
];
