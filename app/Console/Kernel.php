<?php

namespace App\Console;

use App\Models\MailControl;
use App\Jobs\TestJob;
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
        Commands\MissedPunchOut::class,
        Commands\MissedPunchOutMail::class,
        Commands\PendingLeaveNotification::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Database backups. GitHub's scheduled workflow drops most of its runs,
        // so the server checks every 30 minutes as well; --if-due makes this a
        // no-op (a few GitHub API reads) once the current 06:00/18:00 slot is
        // in the dumps repo. In the background so a dump never delays the
        // punch-out jobs. Skipped while backups are switched off.
        $schedule->command('backup:run --if-due')
            ->cron('10,40 * * * *')
            ->when(fn () => (bool) config('dump-github.enabled'))
            ->withoutOverlapping(60)
            ->runInBackground()
            ->appendOutputTo(storage_path('logs/backup.log'));

        // Mail cron job set to check daily status of cron job and queue
        $schedule->command('send:mail')->dailyAt('16:00'); //dailyAt('16:00')

        $schedule->command('no:punchInLeave')
            ->dailyAt('23:50')
            ->appendOutputTo(storage_path('logs/scheduler.log'));

        if (self::mailFlagOn('Pending Leave Request')) {
            $schedule->command('leave:pending')->dailyAt('21:00');
        }

        if (self::mailFlagOn('Missed Punch Out Full Functionality')) {
            $schedule->command('punchOut:missed')
                ->dailyAt('23:20')
                ->appendOutputTo(storage_path('logs/scheduler.log'));

            if (self::mailFlagOn('Missed Punch Out Mail')) {
                $schedule->command('missedPunchOut:mail')
                    ->dailyAt('23:40')
                    ->appendOutputTo(storage_path('logs/scheduler.log'));
            }
        }

        // Morning Leave Mail Schedule
        // $schedule->command('leave:mail')->dailyAt('10:00'); //dailyAt('10:00')
        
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

    private static function mailFlagOn($name)
    {
        return MailControl::where('name', $name)->value('send_mail') == '1';
    }
}
