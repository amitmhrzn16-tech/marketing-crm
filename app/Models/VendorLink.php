<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was settled about one name in the DMS: which client here it is, or that it is none. */
class VendorLink extends Model
{
    public const LISTED = 'listed';

    public const SAME = 'same';

    public const OWN = 'own';

    public const OUT = 'out';

    protected $guarded = ['id'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Left out by a person, or its client was deleted: it isn't added again. */
    public function isOut(): bool
    {
        return $this->state === self::OUT || ($this->client_id === null && $this->state !== self::OWN);
    }
}
