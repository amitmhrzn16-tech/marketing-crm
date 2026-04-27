<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Client;
use App\Models\ContentSchedule;
use App\Models\Lead;
use App\Observers\ClientObserver;
use App\Observers\ContentScheduleObserver;
use App\Observers\LeadObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        Lead::observe(LeadObserver::class);
        Client::observe(ClientObserver::class);
        ContentSchedule::observe(ContentScheduleObserver::class);
    }
}
