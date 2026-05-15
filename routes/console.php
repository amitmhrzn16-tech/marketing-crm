<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('crm:generate-todos')->dailyAt('23:50');

Schedule::command('queue:work --queue=scrapers,default --stop-when-empty --max-time=290 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();
