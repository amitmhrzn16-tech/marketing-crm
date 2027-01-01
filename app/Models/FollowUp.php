<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One message to one vendor that stopped or sends less, or on Practice, the one it would have got. */
class FollowUp extends Model
{
    public const PRACTICE = 'practice';

    /** Written before accounting is asked, so a crash can't send it twice. */
    public const ASKED = 'asked';

    /** Went out, as far as anybody knows. */
    public const WENT = ['sent', 'delivered', 'read'];

    protected $guarded = ['id'];

    protected $casts = ['round' => 'date:Y-m-d', 'last_then' => 'date:Y-m-d', 'came_back_on' => 'date:Y-m-d', 'cost' => 'float'];
}
