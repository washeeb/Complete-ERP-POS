<?php

namespace Modules\Services\Console;

use App\Support\Words;
use Illuminate\Console\Command;
use Modules\Services\Domain\AppointmentService;

class AppointmentRemindersCommand extends Command
{
    protected $signature = 'erp:appointment-reminders';

    protected $description = 'Queue SMS reminders for appointments that start soon (sent by erp:relay)';

    public function handle(AppointmentService $appointments): int
    {
        $this->info(Words::count($appointments->queueReminders(), 'reminder').' queued.');

        return self::SUCCESS;
    }
}
