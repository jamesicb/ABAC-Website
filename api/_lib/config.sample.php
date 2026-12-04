<?php
// Settings for "See your home with a new finish".
//
// Until the Gemini key and both Turnstile keys are filled in, the section on
// the home page says the preview is resting and offers the quote form.
//
// Copy this file to the folder ABOVE public_html, named exactly:
//   domains/absoluteacrylics.com/private/visualiser-config.php
// (hPanel > Files > File Manager: open domains/absoluteacrylics.com, make a
// folder called "private", upload this file there and fill in the values.)
// It must never go into public_html or the GitHub repo.
return [
    'enabled' => true,                 // false switches the feature off at once
    'allowed_origins' => ['https://absoluteacrylics.com', 'https://www.absoluteacrylics.com'],

    'provider' => 'gemini',
    'gemini' => [
        'api_key' => 'PASTE-YOUR-GEMINI-API-KEY-HERE',   // Google AI Studio, project with billing on
        'image_model' => 'gemini-3.1-flash-image',        // Nano Banana 2
        'check_model' => 'gemini-3.1-flash-lite',
        'api_style' => 'interactions',                    // or 'generate_content'
        'image_size' => '1K',
        'timeout' => 90,
        // US dollars, from https://ai.google.dev/gemini-api/docs/pricing
        'prices' => [
            'image_in_per_m' => 0.50, 'image_out_per_m' => 60.0, 'image_text_out_per_m' => 3.0,
            'check_in_per_m' => 0.25, 'check_out_per_m' => 1.50,
            'preview_estimate_usd' => 0.08, 'check_estimate_usd' => 0.002,
        ],
    ],
    'usd_to_eur' => 0.92,

    'mode' => 'crop',                  // 'crop' (edit the marked house only) or 'describe'
    'daily_previews' => 10,            // per visitor per day
    'daily_checks' => 40,
    'monthly_cap_eur' => 50.0,         // the feature rests for the rest of the month once reached
    'max_upload_bytes' => 6 * 1024 * 1024,

    // Cloudflare Turnstile (free): dash.cloudflare.com > Turnstile > Add site
    'turnstile_site_key' => 'PASTE-SITE-KEY',
    'turnstile_secret' => 'PASTE-SECRET-KEY',

    // hPanel > Databases > MySQL Databases: the database, user and password.
    // The tables are made automatically the first time the preview is used.
    'db' => [
        'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=u685553127_visualiser;charset=utf8mb4',
        'user' => 'u685553127_visualiser',
        'pass' => 'PASTE-DATABASE-PASSWORD',
    ],

    // Long random strings (any password generator). The test token lets the
    // test-jobs script skip the daily limit and Turnstile; keep it private.
    'hash_secret' => 'PASTE-A-LONG-RANDOM-STRING',
    'test_token' => 'PASTE-ANOTHER-LONG-RANDOM-STRING',
    'test_max_upload_bytes' => 20 * 1024 * 1024,
];
