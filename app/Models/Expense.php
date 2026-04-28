<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    protected $fillable = [
        'user_id', 'client_id', 'message_id',
        'category', 'source',
        'quantity', 'unit_amount', 'amount',
        'description',
        'status', 'approved_by', 'approved_at', 'rejection_reason',
        'incurred_on', 'meta',
    ];

    protected $casts = [
        'quantity'    => 'integer',
        'unit_amount' => 'decimal:2',
        'amount'      => 'decimal:2',
        'meta'        => 'array',
        'approved_at' => 'datetime',
        'incurred_on' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
