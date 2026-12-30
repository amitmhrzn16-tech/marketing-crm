<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** A search for shops that comes round by itself. */
class LeadSearch extends Model
{
    public const EVERY = ['day', 'week', 'month'];

    /** Places and business accounts anybody can see without signing in. */
    public const SOURCES = ['maps', 'instagram'];

    protected $guarded = ['id'];

    protected $casts = ['on' => 'boolean', 'next_at' => 'datetime', 'count' => 'integer', 'wants' => 'array'];

    /** The next morning it comes round, at 10 in Nepal. */
    public function after(Carbon $now): Carbon
    {
        $at = $now->copy()->setTimezone('Asia/Kathmandu')->setTime(10, 0);
        $at = match ($this->every) {
            'day' => $at->addDay(), 'month' => $at->addMonthNoOverflow(), default => $at->addWeek(),
        };

        return $at->setTimezone(config('app.timezone'));
    }
}
