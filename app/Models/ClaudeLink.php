<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** One Claude connector. It sees what its owner sees, and only a hash of its key is kept. */
class ClaudeLink extends Model
{
    public const PREFIX = 'packrs_mkt_';

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected $casts = ['may_change' => 'boolean', 'last_used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{self, string} the key is seen this once */
    public static function issue(User $user, string $name): array
    {
        $key = self::PREFIX.Str::random(48);

        return [self::create(['user_id' => $user->id, 'name' => $name, 'token_hash' => hash('sha256', $key)]), $key];
    }

    public static function by(?string $key): ?self
    {
        return $key ? self::with('user')->firstWhere('token_hash', hash('sha256', trim($key))) : null;
    }
}
