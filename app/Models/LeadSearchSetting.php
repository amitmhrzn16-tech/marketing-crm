<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Apify's key, the month's limit and the schedule's switch. One row. The key never leaves the server. */
class LeadSearchSetting extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['apify_key'];

    protected $casts = ['on' => 'boolean', 'shops_on' => 'boolean', 'apify_key' => 'encrypted', 'month_limit_usd' => 'float'];

    public static function row(): self
    {
        return self::query()->orderBy('id')->first() ?? self::create()->refresh();
    }

    /** The one typed on Lead search, or the server's own. */
    public static function key(): string
    {
        return trim((string) (self::query()->orderBy('id')->first()?->apify_key ?: config('services.apify.token')));
    }
}
