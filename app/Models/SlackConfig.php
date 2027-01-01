<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SlackConfig extends Model
{
    protected $table        = 'slack_configs';
    protected $primaryKey   = 'channel';
    public    $incrementing = false;
    protected $keyType      = 'string';

    protected $fillable = ['channel', 'enabled', 'webhook_url', 'events'];

    protected $casts = [
        'enabled' => 'boolean',
        'events'  => 'array',
    ];

    /** Where it posts. The best shops go to the marketing and sales channel unless they have an address of their own. */
    public function address(): ?string
    {
        return $this->webhook_url ?: ($this->channel === 'shops' ? (self::find('marketing')?->webhook_url ?: null) : null);
    }
}
