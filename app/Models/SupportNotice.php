<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One piece of news for the support system, kept until it is taken. */
class SupportNotice extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['body' => 'array', 'next_at' => 'datetime', 'sent_at' => 'datetime'];
}
