<?php

/**
 * @file
 * When Laravel's console commands run, for a cron line that runs "php artisan schedule:run" every minute.
 */

use Illuminate\Support\Facades\Schedule;

// What each sitting day was about, redone nightly for the last two weeks as proof Hansard is replaced.
Schedule::command('debates:day-phrases')->dailyAt('05:00')->withoutOverlapping();

// Last month's themes, on the 1st.
Schedule::command('debates:themes')->monthlyOn(1, '06:00')->withoutOverlapping();
