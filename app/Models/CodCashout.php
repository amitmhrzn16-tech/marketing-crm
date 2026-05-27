<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A COD cashout record mirrored from the packrs-accounting system.
 * Upserted by {@see \App\Http\Controllers\PackrsCashoutWebhookController}
 * on `packrs_id` (idempotency key).
 */
class CodCashout extends Model
{
    protected $fillable = [
        'packrs_id', 'client_id', 'company_id',
        'vendor_name', 'vendor_phone', 'vendor_email', 'vendor_type',
        'cashout_date',
        'collection_amount', 'cashout_amount', 'commission', 'total_charges',
        'payment_method', 'reference_no', 'status',
        'source_updated_at',
            'marketing_synced_at',
    ];

    protected $casts = [
        'cashout_date'      => 'date',
        'collection_amount' => 'decimal:2',
        'cashout_amount'    => 'decimal:2',
        'commission'        => 'decimal:2',
        'total_charges'     => 'decimal:2',
        'source_updated_at' => 'datetime',
            'marketing_synced_at' => 'datetime',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
