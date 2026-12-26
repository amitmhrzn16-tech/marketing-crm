<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A problem a vendor mentioned in a chat or its WhatsApp group: its kind and day. Group ones carry the vendor's name, not a client. */
class VendorProblem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['said_at' => 'datetime', 'settled_at' => 'datetime', 'parcels' => 'array'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
