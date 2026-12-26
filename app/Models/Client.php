<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClientPriority;
use App\Enums\ClientStatus;
use App\Enums\VendorState;
use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Client extends Model
{
    protected $fillable = [
        'name', 'mobile', 'phone_normalized', 'email', 'address',
        'latitude', 'longitude', 'geo_updated_at',
        'website', 'facebook_url', 'instagram_url', 'linkedin_url', 'twitter_url',
        'remarks', 'business_type', 'birthday', 'birthday_greeted_on',
        'status', 'priority', 'assigned_user_id', 'created_by', 'onboarding_date',
        'total_sale_value', 'expected_annual_revenue', 'projected_sales',
        'pan_number', 'citizenship_id',
        'kyc_business_complete', 'kyc_personal_complete',
        'last_trigger_sent', 'last_trigger_type',
        'owner_first_name', 'owner_middle_name', 'owner_last_name', 'city', 'branch', 'other_phone', 'postal_code',
        'vendor_state', 'vendor_steps', 'vendor_note', 'vendor_approved_by', 'vendor_approved_at',
    ];

    protected $casts = [
        'status'                  => ClientStatus::class,
        'priority'                => ClientPriority::class,
        'onboarding_date'         => 'date',
        'birthday'                => 'date',
        'birthday_greeted_on'     => 'date',
        'total_sale_value'        => 'decimal:2',
        'expected_annual_revenue' => 'decimal:2',
        'projected_sales'         => 'decimal:2',
        'kyc_business_complete'   => 'boolean',
        'kyc_personal_complete'   => 'boolean',
        'last_trigger_sent'       => 'datetime',
        'latitude'                => 'decimal:7',
        'longitude'               => 'decimal:7',
        'geo_updated_at'          => 'datetime',
        'vendor_state'            => VendorState::class,
        'vendor_steps'            => 'array',
        'vendor_approved_at'      => 'datetime',
    ];

    public function comments(): HasMany
    {
        return $this->hasMany(ClientComment::class)->latest();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ClientActivity::class)->latest('created_at');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ClientAttachment::class)->latest();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->latest();
    }

    public function codCashouts(): HasMany
    {
        return $this->hasMany(CodCashout::class)->latest('cashout_date');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(ClientVisit::class)->latest('checkin_at');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function vendorApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_approved_by');
    }

    /** KYC, COD days and bank. */
    public function details(): HasOne
    {
        return $this->hasOne(VendorDetail::class);
    }

    /** Nobody has approved it yet, so it stays in marketing. */
    public function isHeld(): bool
    {
        return $this->vendor_state !== null && $this->vendor_state !== VendorState::Done;
    }

    protected static function booted(): void
    {
        static::creating(function (Client $c) {
            if (empty($c->onboarding_date)) {
                $c->onboarding_date = now()->toDateString();
            }
        });

        // Keep the canonical match key (used by the accounting sync) derived
        // from mobile on every write, so it never drifts.
        static::saving(function (Client $client) {
            if ($client->isDirty('mobile') || $client->phone_normalized === null) {
                $client->phone_normalized = PhoneNormalizer::canonical($client->mobile);
            }
        });
    }
}
