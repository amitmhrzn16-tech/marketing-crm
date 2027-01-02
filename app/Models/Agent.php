<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\LeadAgent\Sop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An agent's switch and its SOP page. */
class Agent extends Model
{
    /** For WhatsApp, the two there are. A test phone and live sending are not built. */
    public const MODES = ['off', 'practice'];

    protected $guarded = ['id'];

    protected $casts = ['sop' => 'array', 'version' => 'integer', 'site_chat' => 'boolean'];

    public static function lead(): self
    {
        return self::query()->firstOrCreate(['name' => 'lead'], ['mode' => 'practice', 'site_chat' => true, 'sop' => Sop::first(), 'version' => 1])->refresh();
    }

    public function changes(): HasMany
    {
        return $this->hasMany(AgentChange::class)->latest('id');
    }

    /** Keeps what it is now beside who made it so. */
    public function note(string $what, ?int $by): void
    {
        $this->changes()->create(['user_id' => $by, 'what' => $what, 'version' => $this->version, 'sop' => $this->sop, 'created_at' => now()]);
    }
}
