<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VisitOutcome extends Model
{
    /** Pill colors the frontend knows how to render. */
    public const COLORS = ['emerald', 'sky', 'violet', 'amber', 'rose', 'slate'];

    protected $fillable = ['value', 'label', 'color', 'sort_order', 'is_active'];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active'  => 'boolean',
    ];
}
