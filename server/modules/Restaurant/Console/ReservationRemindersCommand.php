<?php

namespace Modules\Restaurant\Console;

use Illuminate\Console\Command;
use Modules\Restaurant\Domain\ReservationService;

class ReservationRemindersCommand extends Command
{
    protected $signature = 'erp:reservation-reminders';

    protected $description = 'Queue SMS reminders for restaurant bookings that start soon (sent by erp:relay)';

    public function handle(ReservationService $bookings): int
    {
        $this->info($bookings->queueReminders().' reminder(s) queued.');

        return self::SUCCESS;
    }
}
