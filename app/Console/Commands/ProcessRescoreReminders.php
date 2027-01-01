<?php

namespace App\Console\Commands;

use App\Services\PostRescoreReminderService;
use Illuminate\Console\Command;

class ProcessRescoreReminders extends Command
{
    protected $signature = 'app:process-rescore-reminders';

    protected $description = 'Send due post rescore reminder FCM notifications';

    public function handle(PostRescoreReminderService $reminderService): int
    {
        $sent = $reminderService->processDueReminders();

        $this->info("Rescore reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
