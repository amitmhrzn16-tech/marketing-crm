<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the ad check goes by: the most to pay for one result, and the last file of ads that was read. One row. */
class AdCheckSetting extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['most' => 'array', 'file' => 'array', 'file_at' => 'datetime'];

    public static function row(): self
    {
        return self::query()->orderBy('id')->first() ?? self::create()->refresh();
    }

    /** @return array<string,float> the most for one result in this currency, by aim */
    public function mostIn(string $currency): array
    {
        return array_map('floatval', array_filter((array) ($this->most[$currency] ?? [])));
    }

    public function by(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'file_by');
    }
}
