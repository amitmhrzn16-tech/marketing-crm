<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyTarget extends Model
{
    protected $fillable = [
        'creator_id', 'set_by', 'target_date', 'platform',
        'target_reach', 'target_posts', 'target_conversions', 'notes',
    ];

    protected $casts = [
        'target_date'        => 'date',
        'target_reach'       => 'integer',
        'target_posts'       => 'integer',
        'target_conversions' => 'integer',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'creator_id');
    }
}
