<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstagramProfile extends Model
{
    public const KIND_OWN = 'own';
    public const KIND_COMPETITOR = 'competitor';

    protected $fillable = [
        'handle', 'kind',
        'full_name', 'biography', 'profile_pic_url', 'is_verified',
        'followers', 'follows', 'posts_count',
        'last_synced_at', 'last_error',
    ];

    protected $casts = [
        'is_verified'    => 'bool',
        'followers'      => 'int',
        'follows'        => 'int',
        'posts_count'    => 'int',
        'last_synced_at' => 'datetime',
    ];
}
