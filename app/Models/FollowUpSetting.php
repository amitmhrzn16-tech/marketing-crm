<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The switch, the limits and the prices of follow-ups to vendors. One row. */
class FollowUpSetting extends Model
{
    public const OFF = 'off';

    public const PRACTICE = 'practice';

    public const LIVE = 'live';

    protected $guarded = ['id'];

    protected $casts = ['setup' => 'array', 'setup_at' => 'datetime', 'ran_at' => 'datetime', 'message_cost' => 'float'];

    public static function row(): self
    {
        return self::query()->orderBy('id')->first() ?? self::create()->refresh();
    }
}
