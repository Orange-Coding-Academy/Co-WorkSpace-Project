<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Membership;
use Illuminate\Console\Command;

class ExpireUnpaidBookings extends Command
{
    protected $signature = 'bookings:expire-unpaid';

    protected $description = 'Mark unpaid bookings older than their 1-hour payment window as expired, and end finished memberships';

    public function handle(): int
    {
        $bookings = Booking::expireUnpaid();

        $memberships = Membership::where('status', 'active')
            ->whereDate('end_date', '<', now()->toDateString())
            ->update(['status' => 'expired']);

        $this->info("Expired bookings: {$bookings} | Expired memberships: {$memberships}");

        return Command::SUCCESS;
    }
}
