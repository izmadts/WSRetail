<?php

namespace App\Console\Commands;

use App\Services\ReorderReminderService;
use Illuminate\Console\Command;

class SyncReorderReminders extends Command
{
    protected $signature = 'orders:reorder-reminders';

    protected $description = 'Create repeat-order reminders for products with a course length, and close ones already reordered';

    public function handle(ReorderReminderService $service): int
    {
        $created = $service->sync();
        $this->info("{$created} new reminder(s).");

        return self::SUCCESS;
    }
}
