<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LeadStatus;
use App\Enums\ParcelSyncMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'email', 'phone',
        'source', 'source_handle', 'profile_url', 'bio', 'bio_link',
        'scrape_keyword', 'scrape_location', 'raw_scraped_payload',
        'location_label', 'city', 'country', 'latitude', 'longitude',
        'status', 'assigned_to', 'created_by',
        'parcel_sync_mode', 'total_parcels', 'revenue_earned', 'retention_cost',
        'logistics_external_id', 'parcel_last_synced_at', 'parcel_last_sync_error',
        'converted_at', 'notes',
    ];

    protected $casts = [
        'status'                => LeadStatus::class,
        'parcel_sync_mode'      => ParcelSyncMode::class,
        'raw_scraped_payload'   => 'array',
        'fit_facts'             => 'array',
        'fit_at'                => 'datetime',
        'site_wants'            => 'array',
        'site_facts'            => 'array',
        'site_asked_at'         => 'datetime',
        'site_read_at'          => 'datetime',
        'total_parcels'         => 'integer',
        'revenue_earned'        => 'decimal:2',
        'retention_cost'        => 'decimal:2',
        'latitude'              => 'decimal:7',
        'longitude'             => 'decimal:7',
        'parcel_last_synced_at' => 'datetime',
        'converted_at'          => 'datetime',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(LeadComment::class)->latest();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->latest('created_at');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(LeadAttachment::class)->latest();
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
