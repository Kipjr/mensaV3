<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();
        
        // Remove all expired sign ins that past the 15 minutes
        $schedule->command('users:deleteunconfirmed')
            ->everyFiveMinutes();

        // Generate the weekly Mensa three weeks ahead (Monday is the default weekly slot).
        $schedule->command('mensa:autocreate')
            ->weeklyOn((int) config('mensa.autocreate_weekday', 1), '00:05')
            ->withoutOverlapping()
            ->evenInMaintenanceMode();

        // Close registrations and archive cancellations after their configured visibility period.
        $schedule->command('mensa:process-lifecycle')
            ->everyMinute()
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
