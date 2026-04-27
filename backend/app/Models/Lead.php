<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LeadStatus;
use App\Enums\ParcelSyncMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'email', 'phone',
        'source', 'source_handle', 'scrape_keyword', 'raw_scraped_payload',
        'status', 'assigned_to',
        'parcel_sync_mode', 'total_parcels', 'revenue_earned', 'retention_cost',
        'logistics_external_id', 'parcel_last_synced_at', 'parcel_last_sync_error',
        'converted_at', 'notes',
    ];

    protected $casts = [
        'status'                => LeadStatus::class,
        'parcel_sync_mode'      => ParcelSyncMode::class,
        'raw_scraped_payload'   => 'array',
        'total_parcels'         => 'integer',
        'revenue_earned'        => 'decimal:2',
        'retention_cost'        => 'decimal:2',
        'parcel_last_synced_at' => 'datetime',
        'converted_at'          => 'datetime',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function getProfitMarginAttribute(): float
    {
        if ((float) $this->revenue_earned == 0) {
            return 0;
        }

        return (((float) $this->revenue_earned - (float) $this->retention_cost)
            / (float) $this->revenue_earned) * 100;
    }

    public function getRetentionRatioAttribute(): float
    {
        if ((float) $this->revenue_earned == 0) {
            return 0;
        }

        return ((float) $this->retention_cost / (float) $this->revenue_earned) * 100;
    }
}
