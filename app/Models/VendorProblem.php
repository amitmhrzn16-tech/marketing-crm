<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A problem a vendor mentioned in a chat: its kind and day. */
class VendorProblem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['said_at' => 'datetime', 'settled_at' => 'datetime'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
