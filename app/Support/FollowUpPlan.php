<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Which message is due for a vendor, from its parcels and what it was written
 * before. No database and no clock in here, so the practice run, the real one
 * and the tests can't differ.
 */
final class FollowUpPlan
{
    /** reason => [days after the round began => the message]. WhatsApp approved these by name; accounting has the words. */
    public const STEPS = [
        'stopped' => [0 => 'packrs_vendor_back', 7 => 'packrs_vendor_back', 21 => 'packrs_vendor_last'],
        'falling' => [0 => 'packrs_vendor_less', 10 => 'packrs_vendor_less'],
    ];

    /** After a round nobody hears from us about this for so many days. */
    public const REST_DAYS = 90;

    /**
     * @param  array{group: string, days: ?int, ever: int}  $vendor
     * @param  list<array{reason: string, round: string, step: int}>  $had  its earlier messages, newest first
     * @return ?array{reason: string, step: int, round: string, template: string}
     */
    public static function due(array $vendor, array $had, Carbon $today, int $leastParcels, int $stoppedWithin): ?array
    {
        $reason = self::reason($vendor, $leastParcels, $stoppedWithin);
        if ($reason === null) {
            return null;
        }
        $last = $had[0] ?? null;
        $steps = self::STEPS[$reason];
        $days = array_keys($steps);
        if ($last !== null) {
            $round = Carbon::parse($last['round'], $today->timezone);
            $age = (int) $round->diffInDays($today);
            $next = $last['step'] + 1;
            // The same trouble, still going: the next message of this round, once its day has come.
            if ($last['reason'] === $reason && isset($days[$next - 1])) {
                return $age >= $days[$next - 1] && $age < self::REST_DAYS ? self::message($reason, $next, $last['round'])
                    : ($age >= self::REST_DAYS ? self::message($reason, 1, $today->toDateString()) : null);
            }
            if ($age < self::REST_DAYS) {
                return null;
            }
        }

        return self::message($reason, 1, $today->toDateString());
    }

    /** Is this vendor one to follow up, whatever it was written before? */
    public static function reason(array $vendor, int $leastParcels, int $stoppedWithin): ?string
    {
        return match (true) {
            $vendor['ever'] < $leastParcels => null,
            $vendor['group'] === 'stopped' && $vendor['days'] !== null && $vendor['days'] <= $stoppedWithin => 'stopped',
            $vendor['group'] === 'falling' => 'falling',
            default => null,
        };
    }

    /** What a whole round costs at most, if the vendor never comes back. */
    public static function most(string $reason, float $cost): float
    {
        return round(count(self::STEPS[$reason]) * $cost, 2);
    }

    /** @return array{reason: string, step: int, round: string, template: string} */
    private static function message(string $reason, int $step, string $round): array
    {
        return ['reason' => $reason, 'step' => $step, 'round' => $round, 'template' => array_values(self::STEPS[$reason])[$step - 1]];
    }
}
