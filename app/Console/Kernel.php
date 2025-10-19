<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Data processing commands
        $schedule->command('ip:process-dbip')
            ->daily()
            ->at('02:00')
            ->withoutOverlapping()
            ->runInBackground();

        $schedule->command('ip:process-ipapi')
            ->everySixHours()
            ->withoutOverlapping()
            ->runInBackground();

        $schedule->command('ip:process-dnsbl')
            ->twiceDaily(6, 18)
            ->withoutOverlapping()
            ->runInBackground();

        // Cache management
        $schedule->command('cache:warmup --stats-only')
            ->hourly()
            ->withoutOverlapping();

        $schedule->command('cache:warmup')
            ->daily()
            ->at('01:00')
            ->withoutOverlapping();

        // System maintenance
        $schedule->command('system:health-check')
            ->everyFifteenMinutes()
            ->withoutOverlapping();

        // Log cleanup
        $schedule->command('log:clear')
            ->weekly()
            ->sundays()
            ->at('03:00');

        // Database optimization
        $schedule->command('db:optimize')
            ->weekly()
            ->sundays()
            ->at('04:00');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}