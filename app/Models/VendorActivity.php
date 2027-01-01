<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** When one vendor last sent a parcel, and how many lately against before. */
class VendorActivity extends Model
{
    protected $table = 'vendor_activity';

    protected $guarded = ['id'];

    protected $casts = ['last_parcel_on' => 'date:Y-m-d', 'charges_ever' => 'float'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
