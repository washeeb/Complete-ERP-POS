<?php

namespace Modules\Restaurant\Console;

use App\Support\Words;
use Illuminate\Console\Command;
use Modules\Restaurant\Domain\ReservationService;

class ReservationRemindersCommand extends Command
{
    protected $signature = 'erp:reservation-reminders';

    protected $description = 'Queue SMS reminders for restaurant bookings that start soon (sent by erp:relay)';

    public function handle(ReservationService $bookings): int
    {
        $this->info(Words::count($bookings->queueReminders(), 'reminder').' queued.');

        return self::SUCCESS;
    }
}
