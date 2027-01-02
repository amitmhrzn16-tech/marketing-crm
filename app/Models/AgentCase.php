<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One lead's case, a talk on the website (visitor), or a practice chat of a user's own. */
class AgentCase extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['state' => 'array', 'agreed_at' => 'datetime', 'reported_at' => 'datetime'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AgentMessage::class)->orderBy('id');
    }

    public function say(string $way, string $text, ?string $outsideId = null): AgentMessage
    {
        return $this->messages()->create(['way' => $way, 'text' => $text, 'outside_id' => $outsideId, 'created_at' => now()]);
    }

    /** The number a STOP is kept under: a mobile's ten digits, or any other number's own. */
    public static function numberOf(?string $phone): ?string
    {
        return PhoneNormalizer::canonical($phone) ?? (substr(preg_replace('/\D+/', '', (string) $phone), 0, 20) ?: null);
    }
}
