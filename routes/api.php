<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Http\Controllers\AdminReportController;
use App\Http\Controllers\AdsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\BirthdayController;
use App\Http\Controllers\ClaudeController;
use App\Http\Controllers\ClaudeLinkController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientVisitController;
use App\Http\Controllers\ConnectionsController;
use App\Http\Controllers\ContentController;
use App\Http\Controllers\DutyController;
use App\Http\Controllers\FieldReportController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\VendorActivityController;
use App\Http\Controllers\VendorCareController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\VendorKycController;
use App\Http\Controllers\VendorListController;
use App\Http\Controllers\VisitOutcomeController;
use App\Http\Controllers\DashboardSnapshotController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\InstagramController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadWebhookController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MetricsController;
use App\Http\Controllers\PackrsCashoutWebhookController;
use App\Http\Controllers\ParcelController;
use App\Http\Controllers\RebateController;
use App\Http\Controllers\PartnerClientWebhookController;
use App\Http\Controllers\LeadSearchController;
use App\Http\Controllers\ScraperController;
use App\Http\Controllers\SiteChatController;
use App\Http\Controllers\ShopScoreController;
use App\Http\Controllers\SlackController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\StudioTaskController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\VideoMakerController;
use App\Http\Controllers\VideoPostController;
use App\Http\Controllers\LeadAgentController;
use App\Http\Controllers\WebsiteLeadController;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\KnowClaude;
use App\Http\Middleware\KnowVideoMaker;
use Illuminate\Support\Facades\Route;

/*
|----------------------------------------------------------------------------
| Public
|----------------------------------------------------------------------------
*/
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Master dashboard snapshot (bearer-token protected via DASHBOARD_TOKEN env)
Route::get('/dashboard/snapshot', DashboardSnapshotController::class);

/*
|----------------------------------------------------------------------------
| Public lead-form webhooks — authenticated by per-platform signature, not
| Sanctum, since ad providers can't carry a bearer token.
|----------------------------------------------------------------------------
*/
Route::get ('/webhooks/leads/meta',   [LeadWebhookController::class, 'metaVerify']);
Route::post('/webhooks/leads/meta',   [LeadWebhookController::class, 'meta']);
Route::post('/webhooks/leads/tiktok', [LeadWebhookController::class, 'tiktok']);
Route::post('/webhooks/leads/google', [LeadWebhookController::class, 'google']);
// The Packrs website's pickup requests. Signed with WEBSITE_LEADS_SECRET; sends nobody anything.
Route::post('/webhooks/leads/website', WebsiteLeadController::class)->middleware('throttle:300,1');
Route::post('/webhooks/leads/chat', SiteChatController::class)->middleware('throttle:600,1');

// Inbound COD cashout sync from packrs-accounting — authenticated by a
// shared Bearer secret (PACKRS_WEBHOOK_SECRET), idempotent batch upsert.
Route::post('/webhooks/packrs-cod-cashouts', [PackrsCashoutWebhookController::class, 'store']);

// Inbound vendor → client sync from packrs-accounting — same shared Bearer
// secret, upsert deduped by normalized phone.
Route::post('/webhooks/partner-clients', [PartnerClientWebhookController::class, 'store']);

// Claude's connector: one address, JSON-RPC over POST. Its key says whose it is.
Route::post('/mcp', ClaudeController::class)->middleware([KnowClaude::class, 'throttle:claude']);

// The studio computer takes video requests and sends the finished files. Its own key opens this and nothing else.
Route::middleware([KnowVideoMaker::class, 'throttle:900,1'])->prefix('video-maker')->group(function () {
    Route::post('/next',             [VideoMakerController::class, 'next']);
    Route::post('/tasks/next',          [StudioTaskController::class, 'next']);
    Route::post('/tasks/{task}/file',   [StudioTaskController::class, 'file'])->whereNumber('task');
    Route::post('/tasks/{task}/done',   [StudioTaskController::class, 'done'])->whereNumber('task');
    Route::post('/tasks/{task}/failed', [StudioTaskController::class, 'failed'])->whereNumber('task');
    Route::post('/tasks/{task}/picture', [StudioTaskController::class, 'picture'])->whereNumber('task');
    Route::post('/{video}/source',   [VideoMakerController::class, 'source'])->whereNumber('video');
    Route::post('/{video}/progress', [VideoMakerController::class, 'progress'])->whereNumber('video');
    Route::post('/{video}/piece',    [VideoMakerController::class, 'piece'])->whereNumber('video');
    Route::post('/{video}/done',     [VideoMakerController::class, 'done'])->whereNumber('video');
    Route::post('/{video}/failed',   [VideoMakerController::class, 'failed'])->whereNumber('video');
});

// A video plays from a signed address that ends by itself.
Route::get('/videos/{video}/watch', [VideoController::class, 'watch'])->middleware('signed:relative')->whereNumber('video')->name('videos.watch');
Route::get('/videos/{video}/covers/{cover}', [VideoController::class, 'coverFile'])->middleware('signed:relative')->whereNumber('video')->where('cover', '[a-z0-9]{12}')->name('videos.cover');

Route::middleware('auth:sanctum')->group(function () {

    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get ('/me', fn (\Illuminate\Http\Request $r) => $r->user());

    // Lightweight user list for assignee / created-by filter dropdowns.
    Route::get ('/users/assignees', [UserController::class, 'assignees']);

    // Expenses — visible to all authenticated users (own rows; admins see all)
    Route::get   ('/expenses',                      [ExpenseController::class, 'index']);
    Route::get   ('/expenses/summary',              [ExpenseController::class, 'summary']);
    Route::post  ('/expenses',                      [ExpenseController::class, 'store']);
    Route::patch ('/expenses/{expense}',            [ExpenseController::class, 'update']);
    Route::delete('/expenses/{expense}',            [ExpenseController::class, 'destroy']);
    Route::patch ('/expenses/{expense}/approve',    [ExpenseController::class, 'approve']);
    Route::patch ('/expenses/{expense}/reject',     [ExpenseController::class, 'reject']);

    /*
    |--------------------------------------------------------------------
    | ADMIN — targets, retention reports.
    |--------------------------------------------------------------------
    */
    Route::middleware(EnsureRole::class . ':' . UserRole::Admin->value)->group(function () {
        Route::get ('/admin/reports/retention', [AdminReportController::class, 'retentionVsRevenue']);
        Route::get ('/admin/reports/users',     [AdminReportController::class, 'userReport']);
        Route::get ('/admin/reports/growth',    [AdminReportController::class, 'growth']);
        Route::post('/admin/targets',           [AdminReportController::class, 'setTarget']);

        Route::get   ('/admin/connections', ConnectionsController::class);
        Route::patch ('/admin/connections/support', [ConnectionsController::class, 'news']);
        Route::put   ('/admin/connections/{name}',  [ConnectionsController::class, 'save'])->middleware('throttle:30,1');
        Route::delete('/admin/connections/{name}',  [ConnectionsController::class, 'forget']);
        Route::get   ('/admin/claude',              [ClaudeLinkController::class, 'index']);
        Route::post  ('/admin/claude',              [ClaudeLinkController::class, 'store']);
        Route::patch ('/admin/claude/{link}',       [ClaudeLinkController::class, 'update']);
        Route::delete('/admin/claude/{link}',       [ClaudeLinkController::class, 'destroy']);
        Route::post  ('/admin/video-maker',         [VideoController::class, 'makeKey'])->middleware('throttle:10,1');
        Route::delete('/admin/video-maker',         [VideoController::class, 'dropKey']);
        Route::get   ('/admin/ads',                 [AdsController::class, 'index']);
        Route::patch ('/admin/ads/settings',        [AdsController::class, 'settings']);
        Route::get   ('/admin/ads/check',           [AdsController::class, 'check']);
        Route::patch ('/admin/ads/check',           [AdsController::class, 'checkSettings']);
        Route::post  ('/admin/ads/check/file',      [AdsController::class, 'checkFile'])->middleware('throttle:20,1');
        Route::delete('/admin/ads/check/file',      [AdsController::class, 'dropFile']);
        Route::patch ('/admin/ads/{id}',            [AdsController::class, 'change'])->where('id', '\d{5,25}');
        Route::post('/admin/vendors/{client}/approve', [VendorController::class, 'approve']);
        Route::post('/admin/vendors/{client}/back',    [VendorController::class, 'sendBack']);
        Route::post('/admin/vendors/{client}/again',   [VendorController::class, 'again']);
        Route::post('/admin/vendors/{client}/kyc/check', [VendorKycController::class, 'check']);
        Route::post('/admin/vendors/{client}/kyc/back',  [VendorKycController::class, 'sendBack']);

        // Field-work: live staff map, day trails, per-staff & per-client reports.
        Route::get ('/admin/tracking/live',                 [TrackingController::class, 'live']);
        Route::get ('/admin/tracking/clients',              [TrackingController::class, 'clients']);
        Route::get ('/admin/tracking/users/{user}/trail',   [TrackingController::class, 'trail']);
        Route::get ('/admin/reports/field/staff',           [FieldReportController::class, 'staff']);
        Route::get ('/admin/reports/field/staff/export',    [FieldReportController::class, 'staffExport']);
        Route::get ('/admin/reports/field/staff/{user}',    [FieldReportController::class, 'staffDetail']);
        Route::get ('/admin/reports/field/clients',         [FieldReportController::class, 'clients']);
        Route::get ('/admin/reports/field/clients/export',  [FieldReportController::class, 'clientsExport']);

        Route::get   ('/admin/content/schedules',                       [ContentController::class, 'allSchedules']);
        Route::get   ('/admin/content/summary',                         [ContentController::class, 'contentSummary']);
        Route::patch ('/admin/content/schedules/{schedule}/approve',    [ContentController::class, 'approveSchedule']);
        Route::patch ('/admin/content/schedules/{schedule}/reject',     [ContentController::class, 'rejectSchedule']);
        Route::patch ('/admin/content/schedules/{schedule}/verify',     [ContentController::class, 'verifySchedule']);
        Route::patch ('/admin/content/schedules/{schedule}/unverify',   [ContentController::class, 'unverifySchedule']);

        Route::get   ('/admin/email-templates',              [EmailTemplateController::class, 'index']);
        Route::post  ('/admin/email-templates',              [EmailTemplateController::class, 'store']);
        Route::get   ('/admin/email-templates/overall-stats',[EmailTemplateController::class, 'overallStats']);
        Route::post  ('/admin/email-assets',                 [EmailTemplateController::class, 'uploadAsset']);
        Route::get   ('/admin/email-templates/{template}',   [EmailTemplateController::class, 'show']);
        Route::patch ('/admin/email-templates/{template}',   [EmailTemplateController::class, 'update']);
        Route::delete('/admin/email-templates/{template}',   [EmailTemplateController::class, 'destroy']);
        Route::get   ('/admin/email-templates/{template}/stats',       [EmailTemplateController::class, 'stats']);
        Route::post  ('/admin/email-templates/{template}/attachments', [EmailTemplateController::class, 'uploadAttachment']);
        Route::delete('/admin/email-templates/{template}/attachments/{attachment}', [EmailTemplateController::class, 'deleteAttachment']);

        // Searches for shops through Apify: the key, the month's limit and the schedule.
        Route::patch ('/admin/lead-search',              [LeadSearchController::class, 'settings']);
        Route::put   ('/admin/lead-search/key',          [LeadSearchController::class, 'key']);
        Route::delete('/admin/lead-search/key',          [LeadSearchController::class, 'forget']);
        Route::post  ('/admin/lead-searches',            [LeadSearchController::class, 'store']);
        Route::patch ('/admin/lead-searches/{search}',   [LeadSearchController::class, 'update']);
        Route::delete('/admin/lead-searches/{search}',   [LeadSearchController::class, 'destroy']);

        // Shops' public numbers and comments: the weekly switch, and the best ones to Slack.
        Route::patch ('/admin/shop-scores',          [ShopScoreController::class, 'settings']);
        Route::post  ('/admin/shop-scores/tell',     [ShopScoreController::class, 'tell'])->middleware('throttle:6,1');

        Route::get   ('/admin/vendor-care',        [VendorCareController::class, 'current']);
        Route::patch ('/admin/vendor-care',        [VendorCareController::class, 'update']);

        Route::patch ('/admin/vendor-activity',    [VendorActivityController::class, 'update']);

        // Vendors the DMS has and marketing hasn't: listed here by themselves once an admin saw who they are. Nobody is messaged.
        Route::get   ('/admin/vendor-list',        [VendorListController::class, 'index']);
        Route::patch ('/admin/vendor-list',        [VendorListController::class, 'update']);
        Route::post  ('/admin/vendor-list',        [VendorListController::class, 'store']);
        Route::post  ('/admin/vendor-list/settle', [VendorListController::class, 'settle']);

        // Vendors' monthly rebates. Kept in accounting; set here or there, and the same in both.
        Route::get   ('/admin/rebates',            [RebateController::class, 'index']);
        Route::put   ('/admin/rebates/amounts',    [RebateController::class, 'amounts'])->middleware('throttle:30,1');
        Route::put   ('/admin/rebates/vendors',    [RebateController::class, 'vendors'])->middleware('throttle:60,1');
        Route::put   ('/admin/rebates/vendor',     [RebateController::class, 'vendor'])->middleware('throttle:60,1');

        // The Lead agent: its SOP page, its switch and its practice. Nothing here sends a message.
        Route::get   ('/admin/agents/lead',                 [LeadAgentController::class, 'index']);
        Route::put   ('/admin/agents/lead',                 [LeadAgentController::class, 'save']);
        Route::patch ('/admin/agents/lead',                 [LeadAgentController::class, 'mode']);
        Route::patch ('/admin/agents/lead/site-chat',       [LeadAgentController::class, 'siteChat']);
        Route::post  ('/admin/agents/lead/website-link',   [LeadAgentController::class, 'websiteLink'])->middleware('throttle:10,1');
        Route::post  ('/admin/agents/lead/opener',         [LeadAgentController::class, 'opener'])->middleware('throttle:60,1');
        Route::post  ('/admin/agents/lead/practice',        [LeadAgentController::class, 'practise'])->middleware('throttle:60,1');
        Route::delete('/admin/agents/lead/practice/{case}', [LeadAgentController::class, 'clear']);
        Route::post  ('/admin/agents/lead/examples',        [LeadAgentController::class, 'examples'])->middleware('throttle:20,1');
        Route::put   ('/admin/agents/cases/{case}/stop',    [LeadAgentController::class, 'stop']);

        Route::patch ('/admin/follow-ups',         [FollowUpController::class, 'update']);

        Route::get   ('/admin/slack',              [SlackController::class, 'index']);
        Route::patch ('/admin/slack/{channel}',    [SlackController::class, 'update']);
        Route::post  ('/admin/slack/{channel}/test', [SlackController::class, 'test']);

        // Visit-outcome dataset management (Settings → Visit outcomes).
        Route::post  ('/admin/visit-outcomes',           [VisitOutcomeController::class, 'store']);
        Route::patch ('/admin/visit-outcomes/{outcome}', [VisitOutcomeController::class, 'update']);
        Route::delete('/admin/visit-outcomes/{outcome}', [VisitOutcomeController::class, 'destroy']);

        Route::get   ('/admin/users',              [UserController::class, 'index']);
        Route::get   ('/admin/users/permissions',  [UserController::class, 'permissionsCatalog']);
        Route::post  ('/admin/users',              [UserController::class, 'store']);
        Route::patch ('/admin/users/{user}',       [UserController::class, 'update']);
        Route::delete('/admin/users/{user}',       [UserController::class, 'destroy']);
    });

    /*
    |--------------------------------------------------------------------
    | SALES / MARKETING — lead pipeline, scraper, quick chat, parcel sync.
    |--------------------------------------------------------------------
    */
    Route::middleware(EnsureRole::class . ':' . UserRole::Admin->value . ',' . UserRole::SalesMarketing->value)
        ->group(function () {
            Route::get   ('/leads',                  [LeadController::class, 'index']);
            Route::post  ('/leads',                  [LeadController::class, 'store']);
            Route::post  ('/leads/import',           [LeadController::class, 'import']);
            Route::get   ('/leads/import/sample',    [LeadController::class, 'importSample']);
            Route::get   ('/leads/found/check',      [\App\Http\Controllers\FoundLeadsController::class, 'show']);
            Route::post  ('/leads/found/check',      [\App\Http\Controllers\FoundLeadsController::class, 'fix']);
            Route::get   ('/leads/ids',              [LeadController::class, 'ids']);
            Route::post  ('/leads/delete',           [LeadController::class, 'deleteMany'])->middleware(EnsureRole::class.':'.UserRole::Admin->value);
            Route::get   ('/leads/{lead}',           [LeadController::class, 'show']);
            Route::patch ('/leads/{lead}',           [LeadController::class, 'update']);
            Route::post  ('/leads/{lead}/parcels/sync', [LeadController::class, 'syncParcels']);
            Route::post  ('/leads/{lead}/whatsapp',     [LeadController::class, 'quickChat']);
            Route::post  ('/leads/{lead}/convert-to-client', [LeadController::class, 'convertToClient']);

            // Comments
            Route::get   ('/leads/{lead}/comments',                  [LeadController::class, 'comments']);
            Route::post  ('/leads/{lead}/comments',                  [LeadController::class, 'addComment']);
            Route::delete('/leads/{lead}/comments/{comment}',        [LeadController::class, 'deleteComment']);

            // Activities (read-only audit trail)
            Route::get   ('/leads/{lead}/activities',                [LeadController::class, 'activities']);

            // Attachments
            Route::get   ('/leads/{lead}/attachments',               [LeadController::class, 'attachments']);
            Route::get   ('/leads/{lead}/attachments/{attachment}',  [LeadController::class, 'downloadAttachment']);
            Route::post  ('/leads/{lead}/attachments',               [LeadController::class, 'uploadAttachment']);
            Route::delete('/leads/{lead}/attachments/{attachment}',  [LeadController::class, 'deleteAttachment']);

            Route::get   ('/messages',                     [MessageController::class, 'index']);
            Route::get   ('/leads/{lead}/messages/whatsapp', [MessageController::class, 'thread']);
            Route::post  ('/leads/{lead}/messages/whatsapp', [MessageController::class, 'sendWhatsApp']);
            Route::post  ('/messages/bulk',                [MessageController::class, 'sendBulk']);
            Route::post  ('/messages/bulk-adhoc',          [MessageController::class, 'sendAdhoc']);
            Route::get   ('/messages/omni',                [MessageController::class, 'omniInbox']);
            Route::get   ('/messages/usage',               [MessageController::class, 'perUserUsage']);
            Route::get   ('/clients/{client}/messages',                [MessageController::class, 'clientThread']);
            Route::post  ('/clients/{client}/messages/sync-whatchimp', [MessageController::class, 'syncWhatchimp']);
            Route::post  ('/clients/{client}/trigger-bot',             [MessageController::class, 'triggerBot']);
            Route::post  ('/messages/{message}/refresh-status',        [MessageController::class, 'refreshMessageStatus']);

            // Where a customer's parcels are, from the Packrs website, and a word to the support team.
            Route::post  ('/parcels/find',            [ParcelController::class, 'find'])->middleware('throttle:20,1');
            Route::post  ('/support/notes',           [ParcelController::class, 'tell'])->middleware('throttle:20,1');

            // Vendors: typed once here, approved by an admin, made in accounting and the DMS.
            Route::get   ('/vendors',                 [VendorController::class, 'index']);
            Route::get   ('/vendors/path',            [VendorController::class, 'path']);
            Route::get   ('/vendors/setup',           [VendorController::class, 'setup']);
            Route::post  ('/vendors/check',           [VendorController::class, 'check'])->middleware('throttle:60,1');
            Route::post  ('/vendors',                 [VendorController::class, 'store']);
            Route::get   ('/vendors/{client}',        [VendorController::class, 'show']);
            Route::patch ('/vendors/{client}',        [VendorController::class, 'update']);
            Route::post  ('/vendors/{client}/kyc',    [VendorKycController::class, 'store']);
            Route::get   ('/vendors/{client}/kyc/document', [VendorKycController::class, 'document']);

            // Each vendor's parcels and COD from accounting, and the problems its chats mention.
            Route::get   ('/vendor-care',                 [VendorCareController::class, 'index']);
            Route::get   ('/vendor-care/{client}',        [VendorCareController::class, 'show']);
            Route::post  ('/vendor-care/settle',          [VendorCareController::class, 'settle']);

            // Who of them would be written, who agreed to it, and who said stop.
            Route::get   ('/follow-ups',                  [FollowUpController::class, 'index']);
            Route::post  ('/follow-ups/agreed',           [FollowUpController::class, 'agreed']);
            Route::post  ('/follow-ups/stop',             [FollowUpController::class, 'stop']);

            // Vendors that stopped sending, and those that send less than before.
            Route::get   ('/vendor-activity',             [VendorActivityController::class, 'index']);
            Route::get   ('/vendor-activity/summary',     [VendorActivityController::class, 'short']);
            Route::get   ('/vendor-activity/download',    [VendorActivityController::class, 'download']);

            Route::get   ('/clients',          [ClientController::class, 'index']);
            Route::post  ('/clients',          [ClientController::class, 'store']);
            Route::post  ('/clients/import',   [ClientController::class, 'import']);
            Route::get   ('/clients/{client}', [ClientController::class, 'show']);
            Route::patch ('/clients/{client}', [ClientController::class, 'update']);
            Route::delete('/clients/{client}', [ClientController::class, 'destroy']);

            Route::get   ('/clients/{client}/comments',           [ClientController::class, 'comments']);
            Route::post  ('/clients/{client}/comments',           [ClientController::class, 'addComment']);
            Route::delete('/clients/{client}/comments/{comment}', [ClientController::class, 'deleteComment']);
            Route::get   ('/clients/{client}/activities',         [ClientController::class, 'activities']);

            Route::get   ('/clients/{client}/attachments',                [ClientController::class, 'attachments']);
            Route::get   ('/clients/{client}/attachments/{attachment}',   [ClientController::class, 'downloadAttachment']);
            Route::post  ('/clients/{client}/attachments',                [ClientController::class, 'uploadAttachment']);
            Route::delete('/clients/{client}/attachments/{attachment}',   [ClientController::class, 'deleteAttachment']);

            Route::post  ('/clients/{client}/triggers/{trigger}/run',     [ClientController::class, 'runTrigger']);

            // Birthday reminders (dashboard panel + notification bell) and the
            // promotional SMS sent from them via aakashsms.
            Route::get   ('/birthdays',                [BirthdayController::class, 'index']);
            Route::post  ('/birthdays/send',           [BirthdayController::class, 'sendToday']);
            Route::post  ('/birthdays/{client}/send',  [BirthdayController::class, 'send']);

            // Duty tracking — manual on/off toggle + GPS breadcrumb pings.
            Route::get   ('/duty/current', [DutyController::class, 'current']);
            Route::post  ('/duty/start',   [DutyController::class, 'start']);
            Route::post  ('/duty/ping',    [DutyController::class, 'ping']);
            Route::post  ('/duty/end',     [DutyController::class, 'end']);

            // Client visits — GPS-verified check-in/out, photos, own history.
            Route::get   ('/visit-outcomes',                [VisitOutcomeController::class, 'index']);
            Route::get   ('/visits/active',                 [ClientVisitController::class, 'active']);
            Route::get   ('/visits/mine',                   [ClientVisitController::class, 'mine']);
            Route::get   ('/my/field-report',               [FieldReportController::class, 'me']);
            Route::post  ('/clients/{client}/visits',       [ClientVisitController::class, 'checkin']);
            Route::get   ('/clients/{client}/visits',       [ClientVisitController::class, 'forClient']);
            Route::post  ('/visits/{visit}/checkout',       [ClientVisitController::class, 'checkout']);
            Route::post  ('/visits/{visit}/photos',         [ClientVisitController::class, 'uploadPhoto']);
            Route::get   ('/visits/{visit}/photos/{photo}', [ClientVisitController::class, 'photo']);
            Route::delete('/visits/{visit}/photos/{photo}', [ClientVisitController::class, 'deletePhoto']);

            Route::post  ('/scrape',      [ScraperController::class, 'dispatch']);
            Route::post  ('/scrape/sites', [ScraperController::class, 'sites'])->middleware('throttle:20,1');
            Route::get   ('/scrape/jobs', [ScraperController::class, 'jobs']);
            Route::get   ('/lead-searches', [LeadSearchController::class, 'index']);
            Route::get   ('/shop-scores',                  [ShopScoreController::class, 'index']);
            Route::post  ('/shop-scores/read',             [ShopScoreController::class, 'read'])->middleware('throttle:20,1');
            Route::post  ('/shop-scores/{lead}/written',   [ShopScoreController::class, 'written']);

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
            Route::get   ('/content/calendar',                      [ContentController::class, 'calendar']);
            Route::post  ('/content/schedules',                     [ContentController::class, 'storeSchedule']);
            Route::post  ('/content/schedules/import',              [ContentController::class, 'importSchedules']);

            // Review comments — both creators (own post) and admins (any).
            Route::get   ('/content/schedules/{schedule}/comments',                     [ContentController::class, 'comments']);
            Route::post  ('/content/schedules/{schedule}/comments',                     [ContentController::class, 'addComment']);
            Route::delete('/content/schedules/{schedule}/comments/{comment}',           [ContentController::class, 'deleteComment']);

            Route::get   ('/integrations/instagram/profile',        [InstagramController::class, 'profile']);
            Route::post  ('/integrations/instagram/sync',           [InstagramController::class, 'syncMedia']);
            Route::get   ('/integrations/instagram/dashboard',      [InstagramController::class, 'dashboard']);
            Route::post  ('/integrations/instagram/own',            [InstagramController::class, 'setOwnHandle']);
            Route::post  ('/integrations/instagram/competitors',    [InstagramController::class, 'addCompetitor']);
            Route::delete('/integrations/instagram/competitors/{profile}', [InstagramController::class, 'removeCompetitor']);
            Route::patch ('/content/schedules/{schedule}',          [ContentController::class, 'updateSchedule']);
            Route::delete('/content/schedules/{schedule}',          [ContentController::class, 'destroySchedule']);
            Route::post  ('/content/schedules/{schedule}/clone',    [ContentController::class, 'cloneToPlatforms']);
            Route::post  ('/content/schedules/{schedule}/metrics/sync', [MetricsController::class, 'sync']);

            // Videos: asked for here, made by the studio computer.
            Route::get   ('/studio-tasks',               [StudioTaskController::class, 'index']);
            Route::post  ('/studio-tasks',               [StudioTaskController::class, 'store'])->middleware('throttle:20,1');
            Route::post  ('/studio-tasks/{task}/piece',  [StudioTaskController::class, 'piece'])->middleware('throttle:900,1');
            Route::post  ('/studio-tasks/{task}/again',  [StudioTaskController::class, 'again']);
            Route::delete('/studio-tasks/{task}',        [StudioTaskController::class, 'destroy']);
            Route::get   ('/videos',                  [VideoController::class, 'index']);
            Route::post  ('/videos',                  [VideoController::class, 'store'])->middleware('throttle:30,1');
            Route::get   ('/videos/to-check',         [VideoController::class, 'toCheck']);
            Route::post  ('/videos/{video}/notes',    [VideoController::class, 'note']);
            Route::delete('/videos/{video}/notes/{note}', [VideoController::class, 'dropNote']);
            Route::post  ('/videos/{video}/upload',   [VideoController::class, 'upload'])->middleware('throttle:900,1');
            Route::post  ('/videos/{video}/cover',    [VideoController::class, 'chooseCover']);
            Route::post  ('/videos/{video}/score',    [VideoController::class, 'score']);
            Route::post  ('/videos/{video}/approve',  [VideoController::class, 'approve']);
            Route::post  ('/videos/{video}/change',   [VideoController::class, 'change']);
            Route::post  ('/videos/{video}/again',    [VideoController::class, 'again']);
            Route::post  ('/videos/{video}/calendar', [VideoController::class, 'calendar']);
            Route::post  ('/videos/{video}/posts',    [VideoPostController::class, 'store'])->middleware('throttle:30,1');
            Route::delete('/videos/{video}/posts/{post}', [VideoPostController::class, 'stop']);
            Route::delete('/videos/{video}',          [VideoController::class, 'destroy']);

            Route::get  ('/content/todos',      [ContentController::class, 'todos']);
            Route::post ('/content/todos/{todo}/toggle', [ContentController::class, 'toggleTodo']);

            Route::get   ('/media',                    [ContentController::class, 'mediaIndex']);
            Route::post  ('/media',                    [MediaController::class,  'upload']);
            Route::delete('/media/{media}',            [MediaController::class,  'destroy']);
        });
});
