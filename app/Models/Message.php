<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $fillable = [
        'lead_id', 'client_id', 'user_id', 'channel', 'direction',
        'to_addr', 'from_addr', 'template', 'template_id', 'body',
        'status', 'error', 'meta',
        'sent_at', 'delivered_at', 'opened_at', 'clicked_at', 'bounced_at',
    ];

    protected $casts = [
        'meta'         => 'array',
        'sent_at'      => 'datetime',
        'delivered_at' => 'datetime',
        'opened_at'    => 'datetime',
        'clicked_at'   => 'datetime',
        'bounced_at'   => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
