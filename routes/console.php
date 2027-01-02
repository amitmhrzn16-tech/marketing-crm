<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('crm:generate-todos')->dailyAt('23:50');

// Client birthday greetings. The command only sends when BIRTHDAY_AUTO_SEND
// is enabled — otherwise it just logs who has a birthday today and the
// greeting goes out manually from the dashboard panel.
Schedule::command('crm:send-birthday-greetings')->dailyAt('09:00');

Schedule::command('queue:work --queue=scrapers,default --stop-when-empty --max-time=290 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();

// Vendors an admin approved: hand them to accounting, and ask how far they are.
Schedule::command('crm:follow-new-vendors')->everyMinute()->withoutOverlapping(10)->runInBackground();

// Searches for shops that could become vendors. Off until an admin sets a limit and switches it on; it messages nobody.
Schedule::command('crm:search-leads')->everyMinute()->withoutOverlapping(10)->runInBackground();

// Shops' public Instagram and TikTok numbers and comments. Off until an admin switches it on; inside the same monthly limit.
Schedule::command('crm:read-shops')->everyMinute()->withoutOverlapping(10)->runInBackground();

// Shops' own websites that somebody asked to read, on Lead search. No cost, and nobody is messaged.
Schedule::command('crm:read-shop-sites')->everyMinute()->withoutOverlapping(10)->runInBackground();

// Talks on the website chat that went quiet: the team gets a report in Slack. Nobody else is sent anything.
Schedule::command('crm:report-site-chats')->everyMinute()->withoutOverlapping(10);

// How well new and changed leads suit a courier. Nothing is sent and nothing is paid.
Schedule::command('crm:score-leads')->everyMinute()->withoutOverlapping(10)->runInBackground();

// Vendors' parcels, COD and chat problems, for Vendors > Parcels and COD. Off until an admin switches them on.
Schedule::command('crm:read-vendor-care')->hourlyAt(20)->withoutOverlapping(50)->runInBackground();

// Outbound COD cashout sync to the marketing CRM.
// Runs every hour; batches of ≤200 rows, 14s timeout per request.
// Only rows with marketing_synced_at IS NULL or source_updated_at >
// marketing_synced_at are sent. marketing_synced_at is stamped only
// on a 2xx — errors leave the row unsynced for retry next run.
Schedule::command('crm:sync-cod-cashouts-marketing')
        ->hourly()
        ->withoutOverlapping(5)
        ->runInBackground();

// Approved videos that an admin posts now or at a time. Nothing goes out without that.
Schedule::command('crm:post-videos')->everyMinute()->withoutOverlapping(30)->runInBackground();

// Follow-ups to vendors that stopped or send less. Off until an admin picks Practice, which sends nothing; Live is a pick of its own.
Schedule::command('crm:follow-up-vendors')->everyThirtyMinutes()->withoutOverlapping(20)->runInBackground();

// News for the support system that it has not taken yet. Off until an admin connects it.
Schedule::command('crm:send-support-news')->everyMinute()->withoutOverlapping(10)->runInBackground();
