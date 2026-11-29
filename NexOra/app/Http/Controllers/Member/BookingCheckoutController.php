<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Membership;
use Illuminate\Support\Facades\Auth;

class BookingCheckoutController extends Controller
{
    public function index($id)
    {
        Booking::expireUnpaid(Auth::id());

        $booking = Booking::where('user_id', Auth::id())->findOrFail($id);

        // Expired / cancelled / confirmed bookings cannot be paid any more
        if ($booking->status !== 'pending') {
            $message = $booking->status === 'expired'
                ? 'This booking expired because it was not paid within 1 hour. Please book again.'
                : 'This booking does not need payment.';

            return redirect()
                ->route('member.bookings.show', $booking->id)
                ->with($booking->status === 'expired' ? 'error' : 'success', $message);
        }

        // Retrieve the room belonging to this booking
        $room = $booking->room;

        if (!$room) {
            abort(404);
        }

        // The member may have subscribed after creating this booking:
        // if an active membership covers it, confirm it without payment.
        $membership = Membership::coveringRoom(
            Auth::id(),
            $room,
            $booking->start_date_time,
            $booking->end_date_time
        );

        if ($membership) {
            $booking->update([
                'membership_id' => $membership->id,
                'total_price' => 0,
                'status' => 'confirmed',
                'payment_expires_at' => null,
            ]);

            return redirect()
                ->route('member.bookings.show', $booking->id)
                ->with('success', 'Your booking is confirmed. It is included in your membership, so no payment is needed.');
        }

        // Use the existing booking dates and saved total
        $start = $booking->start_date_time;
        $end = $booking->end_date_time;
        $hours = (strtotime($end) - strtotime($start)) / 3600;
        $total = $booking->total_price;

        return view('Member.bookings.checkout', compact(
            'booking',
            'room',
            'start',
            'end',
            'hours',
            'total'
        ));
    }
}
