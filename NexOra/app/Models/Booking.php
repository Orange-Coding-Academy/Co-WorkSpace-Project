<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'room_id',
        'membership_id',
        'start_date_time',
        'end_date_time',
        'total_price',
        'status',
        'payment_expires_at',
        'commission_rate',
        'platform_commission_amount',
        'workspace_net_amount'
    ];
    protected function casts(): array
    {
        return ['start_date_time' => 'datetime', 'end_date_time' => 'datetime', 'payment_expires_at' => 'datetime', 'total_price' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Pending bookings whose one-hour payment window has passed.
     */
    public function scopePaymentWindowPassed(Builder $query): Builder
    {
        return $query->where('status', 'pending')
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '<=', now());
    }

    /**
     * Mark unpaid pending bookings whose payment window passed as "expired".
     * Optionally limited to one user. Returns the number of updated rows.
     */
    public static function expireUnpaid(?int $userId = null): int
    {
        return static::query()
            ->paymentWindowPassed()
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', 'paid'))
            ->update(['status' => 'expired']);
    }

    /**
     * True when this booking is covered by a membership (no payment needed).
     */
    public function isCoveredByMembership(): bool
    {
        return !is_null($this->membership_id);
    }
}
