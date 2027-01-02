<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('razorpay:reconcile-payments')->everyTenMinutes();

// Send warranty expiry notifications daily at 9 AM
Schedule::command('warranty:alert')->dailyAt('09:00');
// Stock ageing, warranty expiry, creditor due and AMC renewal alerts for staff (each alert sent once).
Schedule::command('alerts:daily')->dailyAt('09:05')->withoutOverlapping();

// Alert CRM staff about service cases that exceeded their expected timeline (config/service_sla.php)
Schedule::command('service:overdue-alert')->hourly()->withoutOverlapping();

// Alert sales person + CRM staff about follow-ups that are due today or overdue
Schedule::command('followup:due-alert')->everyFifteenMinutes()->withoutOverlapping();
// Escalate open complaints past their resolution time (by priority).
Schedule::command('complaints:escalate')->everyThirtyMinutes()->withoutOverlapping();
// Customer App: AMC visit / renewal and credit payment reminders (each sent once).
Schedule::command('customers:reminders')->dailyAt('10:00')->withoutOverlapping();
// End-of-day stock value (opening / closing stock in the financial reports).
Schedule::command('stock:snapshot')->dailyAt('23:55')->withoutOverlapping();

// Automatic CRM reports (config/crm_reports.php): yesterday, last week, last month
Schedule::command('crm:report daily')->dailyAt('08:00');
Schedule::command('crm:report weekly')->weeklyOn(1, '08:30');   // Monday
Schedule::command('crm:report monthly')->monthlyOn(1, '09:00'); // 1st of the month

// Shared hosting does not provide a persistent Supervisor worker. This short-lived
// worker is invoked by the once-per-minute scheduler cron and drains the database
// queue without keeping the cron process alive indefinitely.
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping();
