<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Room;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Demo activity for every member so each role has something to look at:
 *   - Member:  bookings in every state, memberships, payments, reviews
 *   - Manager: bookings / revenue / reviews / subscribers on their workspaces
 *   - Admin:   everything above across the platform
 *
 * Run AFTER NexoraSpacesSeeder:
 *   php artisan db:seed --class=NexoraDemoDataSeeder
 *
 * Users are never deleted or changed. Running it again first removes the
 * demo rows it created before, so it is safe to re-run.
 */
class NexoraDemoDataSeeder extends Seeder
{
    /** [room_id => [Y-m-d H => true]] to avoid overlapping bookings. */
    private array $taken = [];

    private const REVIEWS = [
        5 => [
            'Quiet, bright and very well equipped. The Wi-Fi was fast all day.',
            'Great place for our team meeting — the screen and whiteboard worked perfectly.',
            'Friendly staff and a really comfortable space. Will book again.',
        ],
        4 => [
            'Very good room for the price. Coffee could be a bit better.',
            'Clean and modern. Parking was a little hard to find.',
            'Nice atmosphere and good location, booking was easy.',
        ],
        3 => [
            'Good space overall, but it got a bit noisy in the afternoon.',
        ],
    ];

    public function run(): void
    {
        $rooms = Room::with('workspace')
            ->where('is_active', true)
            ->whereHas('workspace', fn ($q) => $q->where('is_active', true)->where('approval_status', 'approved'))
            ->orderBy('id')
            ->get();

        if ($rooms->isEmpty()) {
            $this->command?->error('No rooms found. Run: php artisan db:seed --class=NexoraSpacesSeeder');
            return;
        }

        $this->removePreviousDemoData();
        $this->loadTakenSlots();

        $members = $this->members();
        $plans = MembershipPlan::where('is_active', true)->orderBy('id')->get();

        foreach ($members as $i => $member) {
            $membership = $this->seedMemberships($member, $plans, $i);
            $this->seedBookings($member, $rooms, $membership, $i);
            $this->seedReviews($member, $i);

            $this->command?->info("✓ Demo data for {$member->name} ({$member->email})");
        }

        $this->saveCreatedIds();

        $this->command?->info('Done: ' . count($members) . ' members now have bookings, memberships, payments and reviews.');
    }

    /** Existing members; creates 3 demo members only if the database has none. */
    private function members(): array
    {
        $members = User::where('role', 'member')->orderBy('id')->get()->all();

        if (!empty($members)) {
            return $members;
        }

        foreach ([['Lina Haddad', 'lina'], ['Omar Saleh', 'omar'], ['Sara Nasser', 'sara']] as [$name, $slug]) {
            $members[] = User::create([
                'name' => $name,
                'email' => "{$slug}@nexora.test",
                'password' => Hash::make('password'),
                'role' => 'member',
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
        }

        $this->command?->warn('No members found — created lina@, omar@ and sara@nexora.test (password: password).');

        return $members;
    }

    /** IDs of the rows created by this seeder (saved so a re-run can remove them). */
    private array $created = ['bookings' => [], 'memberships' => [], 'reviews' => []];

    private function idsFile(): string
    {
        return storage_path('app/nexora-demo-ids.json');
    }

    /** Remove what a previous run of this seeder created (never touches users). */
    private function removePreviousDemoData(): void
    {
        $previous = File::exists($this->idsFile())
            ? (json_decode(File::get($this->idsFile()), true) ?: [])
            : [];

        Payment::where('provider', 'demo')->delete();
        Booking::whereIn('id', $previous['bookings'] ?? [])->delete();
        Review::whereIn('id', $previous['reviews'] ?? [])->delete();
        Membership::whereIn('id', $previous['memberships'] ?? [])->delete();
    }

    private function saveCreatedIds(): void
    {
        File::ensureDirectoryExists(dirname($this->idsFile()));
        File::put($this->idsFile(), json_encode($this->created));
    }

    private function loadTakenSlots(): void
    {
        Booking::whereIn('status', ['pending', 'confirmed', 'completed'])
            ->get(['room_id', 'start_date_time', 'end_date_time'])
            ->each(function ($b) {
                for ($t = $b->start_date_time->copy(); $t < $b->end_date_time; $t->addHour()) {
                    $this->taken[$b->room_id][$t->format('Y-m-d H')] = true;
                }
            });
    }

    /** Find a free slot for $hours hours in $room on day $dayOffset (from today). */
    private function slot(Room $room, int $dayOffset, int $hour, int $hours): Carbon
    {
        for ($try = 0; $try < 40; $try++) {
            $start = today()->addDays($dayOffset + intdiv($try, 8))->setTime(9 + (($hour - 9 + $try) % 9), 0);
            $free = true;

            for ($h = 0; $h < $hours; $h++) {
                if (isset($this->taken[$room->id][$start->copy()->addHours($h)->format('Y-m-d H')])) {
                    $free = false;
                    break;
                }
            }

            if ($free) {
                for ($h = 0; $h < $hours; $h++) {
                    $this->taken[$room->id][$start->copy()->addHours($h)->format('Y-m-d H')] = true;
                }

                return $start;
            }
        }

        return today()->addDays($dayOffset)->setTime($hour, 0);
    }

    /** One active membership for most members, plus an older expired one. */
    private function seedMemberships(User $member, $plans, int $i): ?Membership
    {
        if ($plans->isEmpty()) {
            return null;
        }

        // Expired membership (ended last month) — shows in history
        $oldPlan = $plans[($i + 2) % $plans->count()];
        $oldStart = today()->subDays(40 + $i);
        $old = Membership::create([
            'user_id' => $member->id,
            'plan_id' => $oldPlan->id,
            'start_date' => $oldStart,
            'end_date' => $oldStart->copy()->addDays($oldPlan->duration_days),
            'status' => 'expired',
        ]);
        $this->created['memberships'][] = $old->id;
        $this->payment($member, null, $old, $oldPlan->price, $oldStart->copy()->setTime(10, 15));

        // Every third member has no active membership (so they pay per booking)
        if ($i % 3 === 2) {
            return null;
        }

        $plan = $plans[$i % $plans->count()];
        $start = today()->subDays(3 + $i % 4);
        $active = Membership::create([
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'start_date' => $start,
            'end_date' => $start->copy()->addDays($plan->duration_days),
            'status' => 'active',
        ]);
        $this->created['memberships'][] = $active->id;
        $this->payment($member, null, $active, $plan->price, $start->copy()->setTime(11, 30));

        return $active->load('plan');
    }

    private function seedBookings(User $member, $rooms, ?Membership $membership, int $i): void
    {
        $count = $rooms->count();
        $pick = fn (int $n) => $rooms[($i * 3 + $n) % $count];

        // Past, paid and completed (feeds revenue charts)
        foreach ([[-28, 9, 2], [-19, 13, 3], [-11, 10, 1], [-5, 14, 2], [-2, 11, 4]] as $n => [$day, $hour, $hours]) {
            $room = $pick($n);
            $start = $this->slot($room, $day, $hour, $hours);
            $booking = $this->booking($member, $room, $start, $hours, 'completed', $start->copy()->subDays(2 + $n));
            $this->payment($member, $booking, null, $booking->total_price, $booking->created_at->copy()->addMinutes(12));
        }

        // Upcoming, paid and confirmed
        foreach ([[2, 10, 2], [6, 15, 1]] as $n => [$day, $hour, $hours]) {
            $room = $pick($n + 5);
            $start = $this->slot($room, $day, $hour, $hours);
            $booking = $this->booking($member, $room, $start, $hours, 'confirmed', now()->subDays(1 + $n));
            $this->payment($member, $booking, null, $booking->total_price, $booking->created_at->copy()->addMinutes(9));
        }

        // Upcoming, included in the active membership (no payment)
        if ($membership) {
            $room = $rooms->firstWhere('workspace_id', $membership->plan->workspace_id) ?? $pick(7);
            $start = $this->slot($room, 3 + $i % 3, 9 + $i % 5, 3);
            $this->booking($member, $room, $start, 3, 'confirmed', now()->subHours(20), $membership);
        }

        // Pending: still inside the 1-hour payment window
        $room = $pick(8);
        $start = $this->slot($room, 4, 12, 2);
        $this->booking($member, $room, $start, 2, 'pending', now()->subMinutes(15));

        // Expired: never paid within 1 hour
        $room = $pick(9);
        $start = $this->slot($room, 5, 16, 1);
        $this->booking($member, $room, $start, 1, 'expired', now()->subDays(1)->subHours(3));

        // Cancelled by the member
        $room = $pick(10);
        $start = $this->slot($room, 8, 10, 2);
        $this->booking($member, $room, $start, 2, 'cancelled', now()->subDays(2));
    }

    private function booking(User $member, Room $room, Carbon $start, int $hours, string $status, Carbon $createdAt, ?Membership $membership = null): Booking
    {
        $total = $membership ? 0 : round($room->hourly_price * $hours, 2);
        $rate = (float) ($room->workspace->commission_rate ?? 10);
        $paid = in_array($status, ['completed', 'confirmed'], true) && !$membership;

        $booking = new Booking([
            'user_id' => $member->id,
            'room_id' => $room->id,
            'membership_id' => $membership?->id,
            'start_date_time' => $start,
            'end_date_time' => $start->copy()->addHours($hours),
            'total_price' => $total,
            'status' => $status,
            'payment_expires_at' => match ($status) {
                'pending' => $createdAt->copy()->addHour(),
                'expired', 'cancelled' => $createdAt->copy()->addHour(),
                default => null,
            },
            'commission_rate' => $paid ? $rate : null,
            'platform_commission_amount' => $paid ? round($total * $rate / 100, 3) : null,
            'workspace_net_amount' => $paid ? round($total - $total * $rate / 100, 3) : null,
        ]);
        $booking->created_at = $createdAt;
        $booking->updated_at = $createdAt;
        $booking->save();
        $this->created['bookings'][] = $booking->id;

        return $booking;
    }

    private function payment(User $member, ?Booking $booking, ?Membership $membership, $amount, Carbon $paidAt): Payment
    {
        $payment = new Payment([
            'user_id' => $member->id,
            'booking_id' => $booking?->id,
            'membership_id' => $membership?->id,
            'provider' => 'demo',
            'stripe_checkout_session_id' => 'cs_demo_' . Str::lower(Str::random(24)),
            'stripe_payment_intent_id' => 'pi_demo_' . Str::lower(Str::random(24)),
            'amount' => $amount,
            'currency' => 'JOD',
            'status' => 'paid',
            'paid_at' => $paidAt,
            'provider_response' => ['demo' => true],
        ]);
        $payment->created_at = $paidAt;
        $payment->updated_at = $paidAt;
        $payment->save();

        return $payment;
    }

    /** Reviews on workspaces the member actually used. */
    private function seedReviews(User $member, int $i): void
    {
        $workspaceIds = Booking::where('user_id', $member->id)
            ->where('status', 'completed')
            ->with('room')
            ->get()
            ->pluck('room.workspace_id')
            ->filter()
            ->unique()
            ->values()
            ->take(2);

        foreach ($workspaceIds as $n => $workspaceId) {
            $rating = [5, 4, 5, 3, 4][($i + $n) % 5];
            $texts = self::REVIEWS[$rating];

            $review = new Review([
                'user_id' => $member->id,
                'workspace_id' => $workspaceId,
                'rating' => $rating,
                'comment' => $texts[($i + $n) % count($texts)],
                'is_visible' => ($i + $n) % 4 !== 3, // a few stay hidden for the admin to moderate
            ]);
            $review->created_at = now()->subDays(1 + $i + $n);
            $review->updated_at = $review->created_at;
            $review->save();
            $this->created['reviews'][] = $review->id;
        }
    }
}
