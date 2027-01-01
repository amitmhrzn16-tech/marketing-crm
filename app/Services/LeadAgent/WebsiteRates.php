<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** The price list as the website shows it now. An old copy serves for two days, then there is no price. */
final class WebsiteRates
{
    private const KEY = 'lead-agent.rates';

    /** @return array{rows:list<array>, at:?string, problem:?string} */
    public static function rows(): array
    {
        $kept = Cache::get(self::KEY);
        $age = $kept ? Carbon::parse($kept['at'])->diffInHours(now()) : null;
        if ($age !== null && $age < 6 || Cache::has(self::KEY.'.failed')) {
            return self::usable($kept, $age);
        }
        $rows = rescue(fn () => Http::acceptJson()->timeout(10)->get(rtrim((string) config('services.website.url'), '/').'/api/v1/rates')->throw()->json(), null, false);
        if (! is_array($rows) || RateBook::read(self::slim($rows), ['base' => 0, 'up_to_kg' => 0, 'extra_kg' => 0])->count() === 0) {
            // Not asked again for a while, so a slow website doesn't slow every answer.
            Cache::put(self::KEY.'.failed', true, now()->addMinutes(5));

            return self::usable($kept, $age);
        }
        $kept = ['rows' => self::slim($rows), 'at' => now()->toIso8601String()];
        Cache::put(self::KEY, $kept, now()->addDays(2));

        return $kept + ['problem' => null];
    }

    public static function book(array $sop): RateBook
    {
        return RateBook::read(self::rows()['rows'], $sop['valley']);
    }

    private static function usable(?array $kept, int|float|null $age): array
    {
        if ($kept === null || $age >= 48) {
            return ['rows' => [], 'at' => null, 'problem' => "The website's price list can't be read now, so a person gives the prices outside the valley."];
        }

        return $kept + ['problem' => null];
    }

    /** Only what a price needs, without the branches' phone numbers. */
    private static function slim(array $rows): array
    {
        return array_values(array_map(fn ($r) => array_intersect_key($r, array_flip(['to_location', 'service_type', 'base_rate', 'base_kg_limit', 'additional_kg_mode', 'active'])), array_filter($rows, 'is_array')));
    }
}
