<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One vendor's last month in the DMS, as accounting read it. */
class VendorFigure extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'cod_paid' => 'float', 'cod_on_the_way' => 'float', 'cod_delivered' => 'float', 'charges_due' => 'float', 'last_parcel_on' => 'date:Y-m-d',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** The name as both systems compare it: small letters, single spaces, no branch at the end. */
    public static function key(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace(['/\s*\([^()]*\)\s*$/u', '/\s+/u'], ['', ' '], trim($name))));
    }

    /**
     * Which client here is this vendor? The number decides. Without one, a name only one client has.
     *
     * @return callable(string, ?string): ?int
     */
    public static function finder(): callable
    {
        $clients = Client::query()->get(['id', 'name', 'phone_normalized']);
        $byPhone = $clients->whereNotNull('phone_normalized')->pluck('id', 'phone_normalized');
        $byName = $clients->groupBy(fn (Client $c) => self::key($c->name))->filter(fn ($same) => $same->count() === 1)->map(fn ($same) => $same->first()->id);

        return fn (string $name, ?string $phone): ?int => $byPhone[PhoneNormalizer::canonical($phone) ?? '-'] ?? $byName[self::key($name)] ?? null;
    }
}
