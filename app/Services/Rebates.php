<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Vendors' monthly rebates, which are kept in accounting and nowhere else. What
 * is set here is set there, so the two can't differ. The last answer is shown,
 * marked as old, while accounting can't be reached. Nothing can be set then.
 */
class Rebates
{
    private const LAST = 'rebates:last:';

    private const KEEP_DAYS = 7;

    /** @return array{int, array<string, mixed>} the status and the answer */
    public function month(?string $month): array
    {
        [$answer, $why] = $this->ask('GET', '', $month ? ['month' => $month] : []);
        if ($why === null) {
            // Under the month that was asked for too: without one, accounting picks it.
            foreach (array_unique([$month ?? '', (string) $answer->json('month')]) as $key) {
                Cache::put(self::LAST.$key, ['at' => now()->toIso8601String(), 'book' => $answer->json()], now()->addDays(self::KEEP_DAYS));
            }

            return [200, $answer->json() + ['old_since' => null, 'problem' => null]];
        }
        $had = Cache::get(self::LAST.($month ?? ''));

        return [200, ($had['book'] ?? ['on' => false, 'rows' => null]) + ['old_since' => $had['at'] ?? null, 'problem' => $why]];
    }

    /** @return array{int, array<string, mixed>} */
    public function set(string $path, array $data, ?string $month): array
    {
        [$answer, $why] = $this->ask('PUT', $path.($month ? "?month={$month}" : ''), $data);
        // 409: somebody was first, and the amounts as they are now come along.
        if ($why === null || ($answer?->status() === 409 && is_array($answer->json('setting')))) {
            return [$answer->status(), $answer->json() + ['old_since' => null, 'problem' => null]];
        }

        return [$answer?->status() === 422 ? 422 : 502, ['message' => $why]];
    }

    /** @return array{?Response, ?string} the answer, or why there is none to use */
    private function ask(string $method, string $path, array $data): array
    {
        [$url, $key] = VendorCareReader::link('rebates') ?? [null, null];
        if ($url === null) {
            return [null, "Accounting's address or key is not set on the server."];
        }
        try {
            $http = Http::timeout(20)->acceptJson()->withToken($key);
            $answer = $method === 'GET' ? $http->get($url, $data) : $http->put($url.$path, $data);
        } catch (\Throwable) {
            return [null, 'Accounting could not be reached.'];
        }

        return [$answer, $answer->successful() && is_array($answer->json('setting')) ? null : match ($answer->status()) {
            401, 403 => 'Accounting refused the key.',
            404 => "Accounting doesn't have vendor rebates yet.",
            422 => (string) ($answer->json('message') ?: 'Accounting refused this amount.'),
            default => "Accounting answered with an error ({$answer->status()}).",
        }];
    }
}
