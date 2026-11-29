<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class Membership extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'plan_id', 'start_date', 'end_date', 'status'];
    protected function casts(): array { return ['start_date' => 'date', 'end_date' => 'date']; }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function plan(): BelongsTo { return $this->belongsTo(MembershipPlan::class, 'plan_id'); }
    public function payments(): HasMany { return $this->hasMany(Payment::class); }
    public function bookings(): HasMany { return $this->hasMany(Booking::class); }

    /**
     * Active membership of $userId that gives access to $room for the whole
     * period between $start and $end. Plans belong to a workspace, so a
     * membership covers every room inside that workspace.
     */
    public static function coveringRoom(int $userId, Room $room, CarbonInterface $start, CarbonInterface $end): ?self
    {
        return static::query()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->whereDate('start_date', '<=', $start->toDateString())
            ->whereDate('end_date', '>=', $end->toDateString())
            ->whereHas('plan', fn (Builder $q) => $q->where('workspace_id', $room->workspace_id))
            ->orderByDesc('end_date')
            ->first();
    }

    /**
     * Active (not yet ended) membership of $userId for the room's workspace,
     * regardless of a specific date. Used to show a hint on the room page.
     */
    public static function activeForRoom(int $userId, Room $room): ?self
    {
        return static::query()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->whereDate('end_date', '>=', now()->toDateString())
            ->whereHas('plan', fn (Builder $q) => $q->where('workspace_id', $room->workspace_id))
            ->with('plan')
            ->orderByDesc('end_date')
            ->first();
    }
}
