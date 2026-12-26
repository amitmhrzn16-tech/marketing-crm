<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VendorState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** One vendor's KYC, COD days and bank. */
class VendorDetail extends Model
{
    /** Days a new vendor's KYC may take, from the day it was added to an admin's check. */
    public const KYC_DAYS = 7;

    public const TO_CHECK = 'to check';

    public const BACK = 'back';

    public const CHECKED = 'checked';

    protected $fillable = ['client_id', 'cod_days', 'bank', 'kyc', 'kyc_state', 'kyc_due_on', 'kyc_note', 'kyc_file', 'kyc_file_type',
        'kyc_by', 'kyc_checked_by', 'kyc_checked_at', 'kyc_sent'];

    protected $casts = ['cod_days' => 'array', 'bank' => 'encrypted:array', 'kyc' => 'encrypted:array', 'kyc_due_on' => 'date', 'kyc_checked_at' => 'datetime'];

    /** Shown only where somebody may see them, field by field. */
    protected $hidden = ['bank', 'kyc', 'kyc_file'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function typist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kyc_by');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kyc_checked_by');
    }

    /** New vendors whose KYC no admin has checked yet, and any that waits to be checked. */
    public function scopeKycOpen(Builder $q): void
    {
        $q->where(fn ($w) => $w->where('kyc_state', self::TO_CHECK)
            ->orWhere('kyc_sent', VendorState::Person->value)
            ->orWhere(fn ($n) => $n->whereNotNull('kyc_due_on')->where(fn ($s) => $s->whereNull('kyc_state')->orWhere('kyc_state', self::BACK))));
    }

    /** What an admin has to look at now, or somebody in sales: late, sent back or to check. */
    public function scopeKycNow(Builder $q, bool $admin): void
    {
        $q->kycOpen()->where(fn ($w) => $w->where('kyc_state', $admin ? self::TO_CHECK : self::BACK)
            ->orWhere(fn ($l) => $l->whereDate('kyc_due_on', '<', self::today()->toDateString())->where(fn ($s) => $s->whereNull('kyc_state')->orWhere('kyc_state', '!=', self::CHECKED)))
            ->when($admin, fn ($a) => $a->orWhere('kyc_sent', VendorState::Person->value)));
    }

    /** Bank and KYC are for an admin, and for who added the vendor or typed the KYC. */
    public function isOpenTo(User $user): bool
    {
        return $user->role->value === 'admin' || in_array($user->id, [$this->kyc_by, $this->client->created_by], true);
    }

    public static function today(): Carbon
    {
        return now(config('services.packrs.timezone', 'Asia/Kathmandu'))->startOfDay();
    }

    /** Days until it is due, below zero when it is late. */
    public function kycDaysLeft(): ?int
    {
        $today = self::today();

        return $this->kyc_due_on ? (int) $today->diffInDays($this->kyc_due_on->shiftTimezone($today->timezone)->startOfDay(), false) : null;
    }
}
