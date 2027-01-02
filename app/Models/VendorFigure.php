<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\PhoneNormalizer;
use App\Support\ShopName;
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
        return ShopName::key($name);
    }

    /**
     * Which client here is this vendor? What was settled about it comes first, then the number, then a name only one client has.
     * A number can't join two shops when the vendor's name points at another client: a person settles that.
     *
     * @return callable(string, ?string): ?int
     */
    public static function finder(): callable
    {
        $clients = Client::query()->get(['id', 'name', 'phone_normalized', 'added_from']);
        $byPhone = $clients->whereNotNull('phone_normalized')->pluck('id', 'phone_normalized');
        $byName = $clients->groupBy(fn (Client $c) => self::key($c->name))->filter(fn ($same) => $same->count() === 1)->map(fn ($same) => $same->first()->id);

        $settled = VendorLink::query()->whereNotNull('client_id')->pluck('client_id', 'name_key');
        $listed = $clients->where('added_from', 'dms')->pluck('id')->flip();
        $parts = null;

        return function (string $name, ?string $phone) use ($clients, $byPhone, $byName, $settled, $listed, &$parts): ?int {
            $key = self::key($name);
            if (isset($settled[$key])) {
                return $settled[$key];
            }
            $id = $byPhone[PhoneNormalizer::canonical($phone) ?? '-'] ?? null;
            if ($id !== null && $listed->has($id)) {
                $parts ??= $clients->mapWithKeys(fn (Client $c) => [$c->id => ShopName::parts($c->name)])->all();
                $own = ShopName::parts($name);
                $close = array_keys(array_filter($parts, fn (array $p) => ShopName::close($own, $p)));
                if ($close !== [] && ! in_array($id, $close, true)) {
                    return null;
                }
            }

            return $id ?? $byName[$key] ?? null;
        };
    }
}
