<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\PhoneNormalizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * A customer's parcels by mobile number, as packrscourier.com.np shows them on
 * its Track page: the shop and each step, never a name, an address or COD.
 */
class ParcelFinder
{
    private const FIELDS = ['shop', 'step', 'status', 'partner', 'since', 'booked_on', 'why', 'until', 'ncm_id', 'ncm_branch', 'ncm_status', 'ncm_on', 'ncm_phone'];

    private const STEP = ['step', 'status', 'at', 'why', 'until'];

    /** @return array{read_at: ?string, parcels: list<array>} */
    public function find(string $phone): array
    {
        $number = PhoneNormalizer::canonical($phone) ?? throw new Refused('Type a 10-digit mobile number that starts with 9.');
        try {
            // Posted, so that the number stays out of addresses and logs.
            $r = Http::timeout(12)->connectTimeout(4)->withoutRedirecting()->acceptJson()->asJson()->post(rtrim((string) config('services.website.url'), '/').'/api/v1/track/phone', ['phone' => $number]);
        } catch (ConnectionException) {
            throw new Refused('The Packrs website could not be reached. Try again in a minute.');
        }
        if (! $r->ok() || ! is_array($r->json('parcels'))) {
            throw new Refused(match ($r->status()) {
                404 => 'Tracking by mobile number is switched off on the Packrs website.',
                422 => 'The website did not take this number.',
                429 => 'Too many searches at once. Try again in a minute.',
                default => 'The Packrs website can\'t look up parcels right now.',
            });
        }
        $only = fn (mixed $from, array $names) => array_filter(array_intersect_key((array) $from, array_flip($names)), 'is_string');

        return ['read_at' => is_string($r->json('read_at')) ? $r->json('read_at') : null,
            'parcels' => array_map(fn ($p) => $only($p, self::FIELDS) + ['journey' => array_map(fn ($s) => $only($s, self::STEP), array_values((array) ($p['journey'] ?? [])))], array_values($r->json('parcels')))];
    }
}
