<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Link;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The key the website signs its pickup requests and chat messages with. Made on the Lead agent's page, kept locked. */
final class WebsiteKey
{
    public static function get(): string
    {
        return Link::named('website')->secret('leads') ?: trim((string) config('services.website.leads_secret'));
    }

    /** A new key in a link for the website's admin. The one before stops working. */
    public static function make(): string
    {
        $key = Str::random(48);
        $link = Link::named('website');
        $link->secrets = ['leads' => $key] + ($link->secrets ?? []);
        $link->save();
        $address = url('/api/webhooks/leads/chat');

        return (app()->isProduction() ? (string) preg_replace('~^http:~', 'https:', $address) : $address)."?key={$key}";
    }

    public static function check(Request $request): void
    {
        $key = self::get();
        abort_if($key === '', 503, 'The website is not connected yet.');
        abort_unless(hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $key), (string) $request->header('X-Packrs-Signature')), 401, 'Wrong signature.');
    }
}
