<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Client;
use App\Models\ContentSchedule;
use App\Models\Lead;
use App\Models\Link;
use App\Models\VendorProblem;
use App\Observers\ClientObserver;
use App\Observers\ContentScheduleObserver;
use App\Observers\LeadObserver;
use App\Services\SupportNews;
use App\Support\ProblemWords;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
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
        VendorProblem::created(function (VendorProblem $p) {
            // The first reading brings a month of old ones: those are not news.
            if ($p->said_at?->lt(now()->subDays(2))) {
                return;
            }
            $name = $p->client?->name ?? mb_convert_case((string) $p->name_key, MB_CASE_TITLE);
            app(SupportNews::class)->happened('vendor.problem', "{$name}: ".ProblemWords::KINDS[$p->kind], 'Mentioned on WhatsApp'.($p->parcels ? ', about parcel '.implode(', ', $p->parcels) : '').'.',
                ['type' => 'vendor', 'id' => $p->client_id, 'name' => $name, 'phone' => $p->client?->mobile, 'parcel' => $p->parcels[0] ?? null, 'kind' => $p->kind], '/admin/vendor-care', mb_substr("problem:{$p->kind}:{$name}", 0, 120));
        });

        // Only for this app's own jobs, and never while the settings are cached: see Link::useSaved().
        Event::listen(function (CommandStarting $e) {
            if (str_starts_with((string) $e->command, 'crm:') || str_starts_with((string) $e->command, 'queue:work')) {
                Link::useSaved();
            }
        });
        RateLimiter::for('claude', fn ($request) => Limit::perMinute(120)->by((string) $request->attributes->get('claude_link')?->id));
    }
}
