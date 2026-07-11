<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClientVisit extends Model
{
    protected $fillable = [
        'client_id', 'user_id', 'duty_session_id',
        'checkin_at', 'checkout_at',
        'checkin_latitude', 'checkin_longitude',
        'checkout_latitude', 'checkout_longitude',
        'distance_from_client_m', 'notes', 'outcome', 'next_follow_up_at',
    ];

    protected $casts = [
        'checkin_at'         => 'datetime',
        'checkout_at'        => 'datetime',
        'checkin_latitude'   => 'decimal:7',
        'checkin_longitude'  => 'decimal:7',
        'checkout_latitude'  => 'decimal:7',
        'checkout_longitude' => 'decimal:7',
        // outcome is a plain string slug validated against the admin-managed
        // visit_outcomes dataset (see VisitOutcomeController).
        'next_follow_up_at'  => 'date',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dutySession(): BelongsTo
    {
        return $this->belongsTo(DutySession::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(VisitPhoto::class)->latest();
    }

    /**
     * Straight-line (haversine) distance in meters between two coordinates.
     */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
