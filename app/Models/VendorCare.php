<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The switches for vendors' figures and chat problems, and when each was last read. One row. */
class VendorCare extends Model
{
    protected $table = 'vendor_care';

    protected $guarded = ['id'];

    protected $casts = [
        'figures_on' => 'boolean', 'chats_on' => 'boolean', 'sales_see_cod' => 'boolean',
        'figures_from' => 'date:Y-m-d', 'figures_to' => 'date:Y-m-d', 'figures_read_at' => 'datetime', 'chats_read_at' => 'datetime',
        'groups_read_at' => 'datetime', 'activity_to' => 'date:Y-m-d', 'activity_read_at' => 'datetime', 'groups_without_a_vendor' => 'array',
        'list_on' => 'boolean', 'listed_at' => 'datetime',
    ];

    public static function row(): self
    {
        return self::query()->orderBy('id')->first() ?? self::create()->refresh();
    }
}
