<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ContentStatus;
use App\Enums\LeadStatus;
use App\Enums\ParcelSyncMode;
use App\Enums\TriggerAction;
use App\Enums\TriggerEvent;
use App\Enums\UserRole;
use App\Models\AutomationTrigger;
use App\Models\ContentSchedule;
use App\Models\DailyTarget;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $admin   = User::firstOrCreate(['email' => 'admin@crm.test'],   ['name' => 'Root Admin',       'password' => bcrypt('password'), 'role' => UserRole::Admin]);
        $sales   = User::firstOrCreate(['email' => 'sales@crm.test'],   ['name' => 'Sally Sales',      'password' => bcrypt('password'), 'role' => UserRole::SalesMarketing]);
        $creator = User::firstOrCreate(['email' => 'creator@crm.test'], ['name' => 'Vid Creator',      'password' => bcrypt('password'), 'role' => UserRole::ContentCreator]);

        // Demo leads
        $leads = [
            ['Acme LLC',       'hi@acme.test',    '9779810000001', 'instagram', LeadStatus::Converted,  120, 2450.00,  400.00],
            ['Blue Bean Cafe', 'hello@bbc.test',  '9779810000002', 'tiktok',    LeadStatus::Qualified,   20,  350.00,   75.00],
            ['Crimson Co',     'c@crimson.test',  '9779810000003', 'maps',      LeadStatus::Contacted,    0,    0.00,   25.00],
            ['Dune Dashers',   'hey@dune.test',   '9779810000004', 'facebook',  LeadStatus::New,          0,    0.00,    0.00],
            ['Echo Emporium',  'sales@echo.test', '9779810000005', 'instagram', LeadStatus::Converted,   88, 1780.00,  900.00],
        ];

        foreach ($leads as [$name, $email, $phone, $src, $status, $parcels, $rev, $cost]) {
            Lead::firstOrCreate(
                ['email' => $email],
                [
                    'name'            => $name,
                    'phone'           => $phone,
                    'source'          => $src,
                    'status'          => $status,
                    'assigned_to'     => $sales->id,
                    'parcel_sync_mode'=> ParcelSyncMode::Manual,
                    'total_parcels'   => $parcels,
                    'revenue_earned'  => $rev,
                    'retention_cost'  => $cost,
                    'converted_at'    => $status === LeadStatus::Converted ? now()->subDays(rand(1, 20)) : null,
                ],
            );
        }

        // Admin-set target for tomorrow on Instagram
        DailyTarget::firstOrCreate(
            ['creator_id' => $creator->id, 'target_date' => now()->addDay()->toDateString(), 'platform' => 'instagram'],
            ['set_by' => $admin->id, 'target_reach' => 10000, 'target_posts' => 2, 'target_conversions' => 5],
        );

        // Schedule a couple of posts
        ContentSchedule::firstOrCreate(
            ['creator_id' => $creator->id, 'scheduled_date' => now()->addDay()->toDateString(), 'platform' => 'instagram', 'title' => 'Product drop reel'],
            ['caption' => 'New drop 🚀', 'hashtags' => ['#drop','#new'], 'status' => ContentStatus::Scheduled],
        );
        ContentSchedule::firstOrCreate(
            ['creator_id' => $creator->id, 'scheduled_date' => now()->addDay()->toDateString(), 'platform' => 'tiktok', 'title' => 'BTS packing'],
            ['caption' => 'Behind the scenes', 'status' => ContentStatus::Planned],
        );

        // The canonical example automation from the spec
        AutomationTrigger::firstOrCreate(
            ['name' => 'Welcome converts on WhatsApp'],
            [
                'created_by'     => $admin->id,
                'is_active'      => true,
                'event'          => TriggerEvent::LeadStatusChanged,
                'condition'      => ['to_status' => 'converted'],
                'action'         => TriggerAction::SendWhatsApp,
                'action_payload' => ['template' => 'welcome_convert', 'params' => ['{{name}}']],
                'delay_minutes'  => 0,
            ],
        );
    }
}
