<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The systems with a setup on Connections: what each needs, where the code
 * looks for it, and how a person gets it. `config` is what a saved value
 * stands in for.
 */
final class Systems
{
    public const ALL = [
        'support' => [
            'title' => 'Support system',
            'what' => 'Tells your support team about new vendors and vendors\' problems.',
            'check' => true,
            'fields' => [
                'address' => ['label' => 'Its address', 'hint' => 'https://…', 'url' => true],
                'key' => ['label' => 'Its key for marketing', 'secret' => true],
            ],
            'steps' => ['In the support system, make a key for marketing.', 'Paste its address and that key here. A test notice goes out to check them.'],
        ],
        'meta_ads' => [
            'title' => 'Meta ads',
            'what' => 'Shows your Facebook and Instagram campaigns on the page Ads, with what they spend and bring.',
            'check' => true,
            'fields' => [
                'account_id' => ['label' => 'Ad account number', 'hint' => 'Only the digits', 'pattern' => '/^(act_)?\d{5,20}$/'],
                'access_token' => ['label' => 'Access token', 'secret' => true],
            ],
            'steps' => [
                'In Meta Business Settings, open Users, System users, and add one.',
                'Give it your ad account: "View performance" to look, "Manage campaigns" to change budgets here.',
                'Press Generate token, with ads_read, and ads_management for changes.',
                'The ad account number is in Ads Manager\'s address, after act=.',
            ],
        ],
        'meta_posting' => [
            'title' => 'Facebook and Instagram posting',
            'what' => 'Posts approved videos on your Facebook Page and the Instagram account linked to it, now or at a time you choose.',
            'care' => 'Nothing goes out by itself. An admin presses "Post it" on the page Videos for each video.',
            'check' => true,
            'fields' => [
                'page_id' => ['label' => 'Facebook Page number', 'hint' => 'Only the digits', 'pattern' => '/^\d{5,25}$/'],
                'access_token' => ['label' => 'Access token', 'secret' => true],
            ],
            'steps' => [
                'Make your Instagram account a Business or Creator account, and link it to your Facebook Page.',
                'In Meta Business Settings, open Users, System users, and add one. Give it your app, your Page with "Content", and your Instagram account.',
                'Press Generate token, with pages_show_list, pages_read_engagement, pages_manage_posts, instagram_basic, instagram_content_publish and business_management.',
                'The Page number is in Business Settings, under Accounts, Pages.',
            ],
        ],
        'meta_leads' => [
            'title' => 'Facebook and Instagram lead forms',
            'what' => 'A filled lead form becomes a lead.',
            'address' => '/api/webhooks/leads/meta',
            'fields' => [
                'verify_token' => ['label' => 'Verify token', 'hint' => 'Any words you choose', 'secret' => true, 'config' => ['services.meta_lead_ads.verify_token']],
                'app_secret' => ['label' => 'App secret', 'secret' => true, 'config' => ['services.meta_lead_ads.app_secret']],
                'access_token' => ['label' => 'Page access token', 'secret' => true, 'config' => ['services.meta_lead_ads.access_token', 'services.instagram.access_token']],
            ],
            'steps' => [
                'In your Meta app, open Webhooks, choose Page, and subscribe to leadgen.',
                'Give it the address below and the verify token you typed here.',
                'The app secret is under App settings, Basic. The page token needs leads_retrieval.',
            ],
        ],
        'whatchimp' => [
            'title' => 'WhatsApp through WhatChimp',
            'what' => 'Chats and templates.',
            'care' => 'With the key in, messages and automations that use WhatsApp can really go out.',
            'fields' => [
                'api_key' => ['label' => 'API key', 'secret' => true, 'config' => ['services.whatchimp.api_key']],
                'phone_number_id' => ['label' => 'Phone number ID', 'config' => ['services.whatchimp.phone_number_id'], 'pattern' => '/^\d{5,25}$/'],
            ],
            'steps' => ['Both are in WhatChimp, under its developer or API settings.'],
        ],
        'aakashsms' => [
            'title' => 'SMS through Aakash',
            'what' => 'Bulk and birthday messages.',
            'care' => 'With the key in, SMS can really go out, and each one costs.',
            'fields' => ['auth_token' => ['label' => 'Auth token', 'secret' => true, 'config' => ['services.aakashsms.auth_token']]],
            'steps' => ['The auth token is in your Aakash SMS account, under its API settings.'],
        ],
        'brevo' => [
            'title' => 'Email through Brevo',
            'what' => 'Campaigns and templates.',
            'check' => true,
            'care' => 'With the key in, emails can really go out.',
            'fields' => [
                'api_key' => ['label' => 'API key', 'secret' => true, 'config' => ['services.brevo.api_key']],
                'from_email' => ['label' => 'Sent from', 'hint' => 'An address Brevo knows', 'email' => true, 'config' => ['services.brevo.from_email']],
                'from_name' => ['label' => 'Name shown', 'config' => ['services.brevo.from_name'], 'optional' => true],
            ],
            'steps' => ['In Brevo, open SMTP & API, then API keys.', 'The sender address has to be confirmed under Senders first.'],
        ],
        'tiktok' => [
            'title' => 'TikTok lead forms',
            'what' => 'A filled lead form becomes a lead.',
            'address' => '/api/webhooks/leads/tiktok',
            'fields' => ['app_secret' => ['label' => 'App secret', 'secret' => true, 'config' => ['services.tiktok_lead_ads.app_secret']]],
            'steps' => ['In your TikTok developer app, copy the secret, and give it the address below for new leads.'],
        ],
        'google' => [
            'title' => 'Google lead forms',
            'what' => 'A filled lead form becomes a lead.',
            'address' => '/api/webhooks/leads/google',
            'fields' => ['key' => ['label' => 'Webhook key', 'hint' => 'Any words you choose', 'secret' => true, 'config' => ['services.google_lead_ads.key']]],
            'steps' => ['In Google Ads, open the lead form, then Export leads, Webhook.', 'Give it the address below and the same key.'],
        ],
    ];
}
