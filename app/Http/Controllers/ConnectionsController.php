<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\NewVendors;
use Illuminate\Http\JsonResponse;

/** What this system is connected to. Says only whether a key is set, never the key. */
class ConnectionsController extends Controller
{
    public function __invoke(NewVendors $vendors): JsonResponse
    {
        $set = fn (string ...$keys) => collect($keys)->every(fn ($k) => trim((string) config("services.{$k}")) !== '');

        return response()->json([
            'new_vendors' => $vendors->setup(fresh: true),
            'others' => [
                ['name' => 'COD cash-outs', 'what' => 'Accounting sends each paid cash-out and its commission.', 'set' => $set('packrs.webhook_secret')],
                ['name' => 'WhatsApp', 'what' => 'Chats and templates through WhatChimp.', 'set' => $set('whatchimp.api_key')],
                ['name' => 'SMS', 'what' => 'Bulk and birthday messages through Aakash SMS.', 'set' => $set('aakashsms.auth_token')],
                ['name' => 'Email', 'what' => 'Campaigns through Brevo.', 'set' => $set('brevo.api_key')],
                ['name' => 'Facebook and Instagram ads', 'what' => 'A filled lead form becomes a lead.', 'set' => $set('meta_lead_ads.verify_token', 'meta_lead_ads.app_secret')],
                ['name' => 'TikTok ads', 'what' => 'A filled lead form becomes a lead.', 'set' => $set('tiktok_lead_ads.app_secret')],
                ['name' => 'Google ads', 'what' => 'A filled lead form becomes a lead.', 'set' => $set('google_lead_ads.key')],
                ['name' => 'Lead search', 'what' => 'Finds shops on Instagram, TikTok and Maps.',
                    'set' => config('services.scraper.provider') === 'apify' ? $set('apify.token') : $set('openclaw.base_url', 'openclaw.api_key')],
            ],
        ]);
    }
}
