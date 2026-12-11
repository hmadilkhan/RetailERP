<?php

namespace App\Console;

use App\Jobs\Crm\SendDailyFollowupRemindersJob;
use App\Jobs\RefreshQuickBooksTokenJob;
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
        Commands\TestCommand::class,
        Commands\DateWiseStockCommand::class,
        Commands\WebsiteScheduleCommand::class,
        Commands\GenerateDailyUsageCommand::class,
        Commands\GenerateMonthlyFbrReportCommand::class,
        Commands\GenerateMonthlyBillingInvoicesCommand::class,
        Commands\GeneratePreviousDueInvoicesCommand::class,
        Commands\RepairBillingInvoiceCarryForwardCommand::class,
        Commands\EnforceBillingOverdueCommand::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
		// $schedule->command('test:run')->everyMinute();
        // First: schedule:run runs events one after another, so anything
        // listed before this delays the website open / close minute.
        $schedule->command('app:website-schedule-command')->everyMinute();
        $schedule->command('app:website-product-schedule')->everyMinute(); // website item / deal timing
		$schedule->command('app:date-wise-stock-command')->dailyAt("12:00");
        $schedule->command('usage:generate-daily')->dailyAt("06:00");
        // $schedule->command('fbr:generate-monthly')->monthlyOn(1, '06:00');
        $schedule->command('billing:generate-monthly')->monthlyOn(1, '01:00');
        $schedule->command('billing:enforce-overdue')->dailyAt('02:00');
        // POS Date Review: naye POS bills / shifts ki ghalat machine date ka note — alag process (baaqi minute wale kaam na ruken)
        $schedule->command('pos-date:scan')->everyMinute()->withoutOverlapping(10)->runInBackground();
        $schedule->command('accounting:post')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('accounting:depreciation')->monthlyOn(1, '03:00')->withoutOverlapping(); // Phase 3.3
        $schedule->job(new RefreshQuickBooksTokenJob())->everyThirtyMinutes();
        $schedule->job(new \App\Jobs\SyncQuickBooksCustomersJob)->dailyAt("11:00");
        $schedule->job(new \App\Jobs\SyncQuickBooksItemsJob)->dailyAt("12:00");
        $schedule->job(new \App\Jobs\SyncQuickBooksInvoiceJob)->dailyAt("13:00");
        $schedule->command('quickbooks:sync-journals')->everyThirtyMinutes()->withoutOverlapping(); // Phase 3.6
        $schedule->call(fn () => app(SendDailyFollowupRemindersJob::class)->handle(app(\App\Services\Crm\LeadNotificationService::class)))->dailyAt('08:00');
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
