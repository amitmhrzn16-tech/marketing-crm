<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'whatsapp' => [
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token'    => env('WHATSAPP_ACCESS_TOKEN'),
        'api_version'     => env('WHATSAPP_API_VERSION', 'v19.0'),
        'default_locale'  => env('WHATSAPP_DEFAULT_LOCALE', 'en_US'),
    ],

    'brevo' => [
        'api_key'    => env('BREVO_API_KEY'),
        'from_email' => env('BREVO_FROM_EMAIL'),
        'from_name'  => env('BREVO_FROM_NAME', 'CRM'),
        'sms_sender' => env('BREVO_SMS_SENDER'),
    ],

    'aakashsms' => [
        'auth_token' => env('AAKASHSMS_AUTH_TOKEN'),
        'base_url'   => env('AAKASHSMS_BASE_URL', 'https://sms.aakashsms.com'),
        'send_path'  => env('AAKASHSMS_SEND_PATH', 'sms/v3/send'),
    ],

    // Client birthday reminders on the dashboard + the promotional SMS that
    // goes out from there (aakashsms, falling back to Brevo when unset).
    'birthday' => [
        // How far ahead the dashboard panel looks for upcoming birthdays.
        'window_days' => (int) env('BIRTHDAY_WINDOW_DAYS', 7),
        // Default promotional SMS. Supports the usual {{placeholders}}
        // (see MessagePersonalizer) — e.g. {{first_name}}, {{name}}.
        'message' => env(
            'BIRTHDAY_SMS_TEMPLATE',
            'Happy Birthday, {{first_name}}! 🎂 From all of us at {{company}} — thank you for being with us. '
            . 'Enjoy {{offer}} on your next order today. Use code {{offer_code}}.'
        ),
        'offer'      => env('BIRTHDAY_SMS_OFFER', '10% off'),
        'offer_code' => env('BIRTHDAY_SMS_OFFER_CODE', 'BDAY10'),
        // When true, the scheduled crm:send-birthday-greetings command sends
        // today's greetings automatically. Off by default — the dashboard
        // button is the manual path.
        'auto_send' => (bool) env('BIRTHDAY_AUTO_SEND', false),
    ],

    'whatchimp' => [
        'api_key'            => env('WHATCHIMP_API_KEY'),
        'base_url'           => env('WHATCHIMP_BASE_URL', 'https://app.whatchimp.com/api/v1'),
        'send_path'          => env('WHATCHIMP_SEND_PATH', 'whatsapp/send'),
        'template_send_path' => env('WHATCHIMP_TEMPLATE_SEND_PATH', 'whatsapp/send/template'),
        'conversation_path'  => env('WHATCHIMP_CONVERSATION_PATH', 'whatsapp/get/conversation'),
        'status_path'        => env('WHATCHIMP_STATUS_PATH', 'whatsapp/get/message-status'),
        'trigger_bot_path'   => env('WHATCHIMP_TRIGGER_BOT_PATH', 'whatsapp/trigger-bot'),
        'from'               => env('WHATCHIMP_FROM'),
        'phone_number_id'    => env('WHATCHIMP_PHONE_NUMBER_ID'),
        'default_limit'      => env('WHATCHIMP_DEFAULT_LIMIT', 50),
    ],

    'openclaw' => [
        'base_url' => env('OPENCLAW_BASE_URL'),
        'api_key'  => env('OPENCLAW_API_KEY'),
    ],

    'apify' => [
        'url' => env('APIFY_URL', 'https://api.apify.com/v2'),
        // Used until an admin enters a key under Leads, Lead search.
        'token' => env('APIFY_TOKEN'),
        // Per-source actor IDs. Override via env if you swap actors.
        'actors' => [
            'instagram' => env('APIFY_ACTOR_INSTAGRAM', 'apify/instagram-scraper'),
            'tiktok'    => env('APIFY_ACTOR_TIKTOK',    'clockworks/tiktok-scraper'),
            'facebook'  => env('APIFY_ACTOR_FACEBOOK',  'apify/facebook-pages-scraper'),
            'maps'      => env('APIFY_ACTOR_MAPS',      'compass/crawler-google-places'),
            'linkedin'  => env('APIFY_ACTOR_LINKEDIN',  'bebity/linkedin-people-search-scraper'),
            // Leads > Shop scores: each shop's public numbers, and the comments under its posts.
            'tiktok_pages'       => env('APIFY_ACTOR_TIKTOK_PAGES',       'clockworks/tiktok-profile-scraper'),
            'tiktok_comments'    => env('APIFY_ACTOR_TIKTOK_COMMENTS',    'clockworks/tiktok-comments-scraper'),
            'instagram_comments' => env('APIFY_ACTOR_INSTAGRAM_COMMENTS', 'apify/instagram-comment-scraper'),
        ],
    ],

    'meta_lead_ads' => [
        'verify_token' => env('META_LEAD_VERIFY_TOKEN'),
        'app_secret'   => env('META_APP_SECRET'),
        'access_token' => env('META_PAGE_ACCESS_TOKEN'),
        'api_version'  => env('META_GRAPH_VERSION', 'v26.0'),
    ],

    // The campaigns on the page Ads. The token is typed on Connections.
    'meta_ads' => [
        'url' => env('META_GRAPH_URL', 'https://graph.facebook.com'),
        'api_version' => env('META_ADS_VERSION', 'v26.0'),
    ],

    // Posting videos on a Facebook Page and its Instagram account. The token is typed on Connections.
    'meta_posting' => [
        'url' => env('META_GRAPH_URL', 'https://graph.facebook.com'),
        'upload_url' => env('META_UPLOAD_URL', 'https://rupload.facebook.com'),
        'api_version' => env('META_POSTING_VERSION', 'v27.0'),
    ],

    // The public website, which knows where a customer's parcels are.
    'website' => [
        'url' => env('PACKRS_WEBSITE_URL', 'https://packrscourier.com.np'),
        // Signs the pickup requests it sends here. Empty: none is taken.
        'leads_secret' => env('WEBSITE_LEADS_SECRET'),
    ],

    'tiktok_lead_ads' => [
        'app_secret' => env('TIKTOK_APP_SECRET'),
    ],

    'google_lead_ads' => [
        // Shared secret you set on the Google Lead Form ("google_key" field).
        'key' => env('GOOGLE_LEAD_KEY'),
    ],

    'logistics' => [
        'base_url' => env('LOGISTICS_BASE_URL'),
        'api_key'  => env('LOGISTICS_API_KEY'),
    ],

    // Inbound webhook from the packrs-accounting system (COD cashout sync).
    'packrs' => [
        'webhook_secret' => env('PACKRS_WEBHOOK_SECRET'),
        // Each vendor's parcels and COD. The secret above opens it.
        'figures_url' => env('PACKRS_FIGURES_URL', 'https://accounts.packrscourier.com.np/api/marketing/vendor-figures'),
        // Vendors approved here, made there and in the DMS once accounting's own switch is on.
        'new_vendors_url' => env('PACKRS_NEW_VENDORS_URL', 'https://accounts.packrscourier.com.np/api/marketing/new-vendors'),
    ],

    'instagram' => [
        'user_id'      => env('IG_USER_ID'),
        'access_token' => env('META_PAGE_ACCESS_TOKEN'),
        'api_version'  => env('META_GRAPH_VERSION', 'v19.0'),
    ],

    // NPR cost per successful outgoing message, auto-charged as an expense
    // and auto-approved. Set to 0 to disable auto-expense for a channel.
    'message_rates' => [
        'sms'      => (float) env('RATE_SMS',      2),
        'email'    => (float) env('RATE_EMAIL',    0),
        'whatsapp' => (float) env('RATE_WHATSAPP', 0),
    ],


        // Outbound COD cashout sync to the marketing CRM webhook.
        // MARKETING_SYNC_SECRET must be set in .env (never committed).
        // MARKETING_SYNC_URL is documented in .env.example.
        'marketing_crm' => [
            'sync_url'    => env('MARKETING_SYNC_URL'),
            'sync_secret' => env('MARKETING_SYNC_SECRET'),
        ],

        // Outbound client -> accounting vendor sync. When a Client is
        // created/edited it is upserted into accounting's vendor directory at
        // ACCOUNTING_VENDORS_URL, authed with accounting's MARKETING_API_TOKEN
        // (here ACCOUNTING_API_TOKEN). Empty URL -> silent no-op.
        'accounting' => [
            'vendors_url' => env('ACCOUNTING_VENDORS_URL'),
            // Each vendor's parcels and COD, when it isn't beside vendors_url.
            // Without these, packrs.figures_url above is asked.
            'figures_url' => env('ACCOUNTING_FIGURES_URL'),
            // Vendors typed here, approved here, made there and in the DMS.
            // Without these, packrs.new_vendors_url above is asked.
            'new_vendors_url' => env('ACCOUNTING_NEW_VENDORS_URL'),
            'api_token'   => env('ACCOUNTING_API_TOKEN'),
        ],


        
    // Lets the master dashboard read GET /api/dashboard/snapshot. Empty = closed.
    'dashboard' => [
        'token' => env('DASHBOARD_TOKEN'),
    ],
];
