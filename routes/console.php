<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A new release gets a fresh PHP code cache (OFF unless RELOAD_PHP_ON_RELEASE=true).
Schedule::command('server:reload-php-on-release')->everyMinute()->withoutOverlapping();
Schedule::command('appointments:send-reminders')->everyFiveMinutes();
Schedule::command('coach:send-reminders')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('coach:assign-pending')->hourly()->withoutOverlapping();
Schedule::command('coach:end-lapsed')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('prescriptions:remind')->dailyAt('09:00');
// Doctor follow-ups: prompt the patient to book a few days before it is due (messages OFF until DOCTOR_FOLLOWUP_NOTIFY).
Schedule::command('followups:prompt')->dailyAt('09:00')->timezone('Africa/Johannesburg')->withoutOverlapping();
// Doctor authorisations that have ended are marked expired before the 09:30 repeat run.
Schedule::command('authorisations:expire')->dailyAt('08:00')->timezone('Africa/Johannesburg')->withoutOverlapping();
// Patients who left an order unpaid for a day get one reminder (OFF until OPS_ABANDONED_NOTIFY=true).
Schedule::command('checkouts:follow-up')->hourly()->withoutOverlapping();
// Prescriptions the pharmacy definitely did not get are sent again (never one the pharmacy may already have).
Schedule::command('integrations:retry')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('alerts:scan')->everyFiveMinutes()->withoutOverlapping();
// Repeats and payment retries run at 09:30 South African time (Craig's guide), not 03:00 server time.
Schedule::command('subscriptions:run-due')->dailyAt('09:30')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('analytics:snapshot')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('compliance:scan')->dailyAt('01:00')->withoutOverlapping();

// Charge-at-booking: free up slots whose payment hold expired (patient didn't complete PayFast).
Schedule::command('onboarding:release-expired-reservations')->everyFiveMinutes()->withoutOverlapping();

// AI assistant: refresh the knowledge index nightly, email admin the new unanswered questions, purge old data.
Schedule::command('assistant:reindex')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('assistant:send-digest')->dailyAt('08:00')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('assistant:purge')->weeklyOn(0, '04:00')->withoutOverlapping();
