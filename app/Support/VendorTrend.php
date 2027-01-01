<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\VendorActivity;
use App\Models\VendorCare;
use Illuminate\Support\Carbon;

/** Which way a vendor is going, by the limits an admin sets. A vendor is in one group only. */
final class VendorTrend
{
    /** group => how a person calls it */
    public const GROUPS = [
        'stopped' => 'Stopped', 'falling' => 'Sending less', 'low' => 'Few parcels', 'steady' => 'Steady', 'growing' => 'Sending more', 'new' => 'New', 'never' => 'Never sent',
    ];

    /** Fewer than this in a stretch is too little to say that it went up or down. */
    private const ENOUGH = 10;

    /** And for a week. */
    private const ENOUGH_WEEK = 7;

    public function __construct(private readonly int $stoppedAfter, private readonly int $lowUnder, private readonly int $fallingBy, private readonly ?Carbon $to) {}

    public static function of(VendorCare $care): self
    {
        return new self($care->stopped_after, $care->low_under, $care->falling_by, $care->activity_to);
    }

    /** @return array{group: string, days: ?int, change: ?int, usual_week: int, slow_week: bool} */
    public function read(VendorActivity $v): array
    {
        $days = $v->last_parcel_on && $this->to ? max(0, (int) $v->last_parcel_on->diffInDays($this->to)) : null;
        $change = $v->before >= self::ENOUGH ? (int) round(($v->month - $v->before) / $v->before * 100) : null;
        // The 60 days without this week, for seven of them.
        $usual = (int) round(($v->month + $v->before - $v->week) / 53 * 7);
        $group = match (true) {
            $v->ever === 0 || $days === null => 'never',
            $days >= $this->stoppedAfter => 'stopped',
            // All it ever sent is from the last 30 days: nothing to hold it against.
            $v->before === 0 && $v->ever <= $v->month => 'new',
            $change !== null && $change <= -$this->fallingBy => 'falling',
            $v->month < $this->lowUnder => 'low',
            $change !== null && $change >= $this->fallingBy => 'growing',
            default => 'steady',
        };

        return ['group' => $group, 'days' => $days, 'change' => $change, 'usual_week' => $usual,
            // An early sign, before the month shows it.
            'slow_week' => ! in_array($group, ['stopped', 'never', 'new'], true) && $usual >= self::ENOUGH_WEEK && $v->week * 2 <= $usual];
    }
}
