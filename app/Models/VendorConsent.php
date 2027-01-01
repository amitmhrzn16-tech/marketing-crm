<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A vendor that agreed to get follow-ups: when, how, and who noted it. Stopped is kept, not deleted. */
class VendorConsent extends Model
{
    /** How a vendor may have agreed, as accounting knows them too. */
    public const HOW = ['phone', 'whatsapp', 'in person', 'form'];

    protected $guarded = ['id'];

    protected $casts = ['agreed_on' => 'date:Y-m-d', 'stopped_at' => 'datetime'];

    public function notedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'noted_by');
    }
}
