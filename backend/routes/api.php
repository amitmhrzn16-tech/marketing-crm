<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Http\Controllers\AdminReportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\ContentController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MetricsController;
use App\Http\Controllers\ScraperController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

/*
|----------------------------------------------------------------------------
| Public
|----------------------------------------------------------------------------
*/
Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {

    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get ('/me', fn (\Illuminate\Http\Request $r) => $r->user());

    /*
    |--------------------------------------------------------------------
    | ADMIN — targets, retention reports.
    |--------------------------------------------------------------------
    */
    Route::middleware(EnsureRole::class . ':' . UserRole::Admin->value)->group(function () {
        Route::get ('/admin/reports/retention', [AdminReportController::class, 'retentionVsRevenue']);
        Route::post('/admin/targets',           [AdminReportController::class, 'setTarget']);
    });

    /*
    |--------------------------------------------------------------------
    | SALES / MARKETING — lead pipeline, scraper, quick chat, parcel sync.
    |--------------------------------------------------------------------
    */
    Route::middleware(EnsureRole::class . ':' . UserRole::Admin->value . ',' . UserRole::SalesMarketing->value)
        ->group(function () {
            Route::get   ('/leads',           [LeadController::class, 'index']);
            Route::post  ('/leads',           [LeadController::class, 'store']);
            Route::get   ('/leads/{lead}',    [LeadController::class, 'show']);
            Route::patch ('/leads/{lead}',    [LeadController::class, 'update']);
            Route::post  ('/leads/{lead}/parcels/sync', [LeadController::class, 'syncParcels']);
            Route::post  ('/leads/{lead}/whatsapp',     [LeadController::class, 'quickChat']);

            Route::post  ('/scrape',      [ScraperController::class, 'dispatch']);
            Route::get   ('/scrape/jobs', [ScraperController::class, 'jobs']);

            Route::get   ('/automations/options', [AutomationController::class, 'options']);
            Route::get   ('/automations',         [AutomationController::class, 'index']);
            Route::post  ('/automations',         [AutomationController::class, 'store']);
            Route::patch ('/automations/{trigger}', [AutomationController::class, 'update']);
            Route::delete('/automations/{trigger}', [AutomationController::class, 'destroy']);
        });

    /*
    |--------------------------------------------------------------------
    | CONTENT CREATOR — calendar, schedule, media, daily todos, metrics.
    |--------------------------------------------------------------------
    */
    Route::middleware(EnsureRole::class . ':' . UserRole::Admin->value . ',' . UserRole::ContentCreator->value)
        ->group(function () {
            Route::get  ('/content/calendar',   [ContentController::class, 'calendar']);
            Route::post ('/content/schedules',  [ContentController::class, 'storeSchedule']);
            Route::post ('/content/schedules/{schedule}/metrics/sync', [MetricsController::class, 'sync']);

            Route::get  ('/content/todos',      [ContentController::class, 'todos']);
            Route::post ('/content/todos/{todo}/toggle', [ContentController::class, 'toggleTodo']);

            Route::get   ('/media',                    [ContentController::class, 'mediaIndex']);
            Route::post  ('/media',                    [MediaController::class,  'upload']);
            Route::delete('/media/{media}',            [MediaController::class,  'destroy']);
        });
});
