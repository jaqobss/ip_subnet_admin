<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Download and process DB-IP data daily at 2 AM
        $schedule->command('ip:process-dbip --download')
            ->dailyAt('02:00')
            ->withoutOverlapping()
            ->runInBackground();

        // Process IP-API data every 6 hours
        $schedule->command('ip:process-ipapi')
            ->everySixHours()
            ->withoutOverlapping()
            ->runInBackground();

        // Check DNSBL status every 12 hours
        $schedule->command('ip:process-dnsbl')
            ->twiceDaily(6, 18)
            ->withoutOverlapping()
            ->runInBackground();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
