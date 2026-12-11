<?php

namespace Modules\Pharmacy\Console;

use App\Support\Words;
use Illuminate\Console\Command;
use Modules\Pharmacy\Domain\RefillReminders;

/** Refill reminders: new ones from the latest sales, and those due today (Setup → Settings → Refill reminders). */
class RefillRemindersCommand extends Command
{
    protected $signature = 'erp:refill-reminders';

    protected $description = 'Make refill reminders from sales of daily medicines and send those due';

    public function handle(RefillReminders $reminders): int
    {
        $r = $reminders->run();
        $this->info(Words::count($r['made'], 'reminder').' made, '.Words::count($r['sent'], 'customer').' reminded.');

        return self::SUCCESS;
    }
}
