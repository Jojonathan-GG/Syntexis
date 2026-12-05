<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('notifications:digest')->sundays()->at('18:00');
Schedule::command('billing:reconcile')->dailyAt('03:00');
Schedule::command('uploads:prune')->dailyAt('04:00');
Schedule::command('ai:digest')->dailyAt('06:00');
Schedule::command('ai:prune-usage')->weeklyOn(1, '03:00');
Schedule::command('dashboard:curate')->dailyAt('07:00');
