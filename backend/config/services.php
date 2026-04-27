<?php

return [

    // --- WhatsApp Cloud API (Meta) -----------------------------------------
    'whatsapp' => [
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token'    => env('WHATSAPP_ACCESS_TOKEN'),
        'api_version'     => env('WHATSAPP_API_VERSION', 'v19.0'),
        'default_locale'  => env('WHATSAPP_DEFAULT_LOCALE', 'en_US'),
    ],

    // --- Brevo (transactional email + SMS) ---------------------------------
    'brevo' => [
        'api_key'    => env('BREVO_API_KEY'),
        'from_email' => env('BREVO_FROM_EMAIL'),
        'from_name'  => env('BREVO_FROM_NAME', 'CRM'),
        'sms_sender' => env('BREVO_SMS_SENDER'),
    ],

    // --- OpenClaw scraper (legacy / unused) --------------------------------
    'openclaw' => [
        'base_url' => env('OPENCLAW_BASE_URL'),
        'api_key'  => env('OPENCLAW_API_KEY'),
    ],

    // --- Apify scraper -----------------------------------------------------
    'apify' => [
        'token'           => env('APIFY_TOKEN'),
        'actor_tiktok'    => env('APIFY_ACTOR_TIKTOK',    'clockworks/tiktok-scraper'),
        'actor_instagram' => env('APIFY_ACTOR_INSTAGRAM', 'apify/instagram-scraper'),
        'actor_facebook'  => env('APIFY_ACTOR_FACEBOOK',  'apify/facebook-pages-scraper'),
        'actor_maps'      => env('APIFY_ACTOR_MAPS',      'compass/crawler-google-places'),
        'results_limit'   => (int) env('APIFY_RESULTS_LIMIT', 50),
        'run_timeout'     => (int) env('APIFY_RUN_TIMEOUT', 240),
    ],

    // --- External logistics API --------------------------------------------
    'logistics' => [
        'base_url' => env('LOGISTICS_BASE_URL'),
        'api_key'  => env('LOGISTICS_API_KEY'),
    ],

];
