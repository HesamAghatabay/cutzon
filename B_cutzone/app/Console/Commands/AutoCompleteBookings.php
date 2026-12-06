<?php

namespace App\Console\Commands;

use App\Services\BookingService;
use Illuminate\Console\Command;

class AutoCompleteBookings extends Command
{
    protected $signature = 'bookings:auto-complete';

    protected $description = 'Complete confirmed bookings whose no-show window has closed.';

    public function handle(BookingService $bookings): int
    {
        $count = $bookings->autoCompleteOverdue();

        $this->info("Completed {$count} booking(s).");

        return self::SUCCESS;
    }
}
