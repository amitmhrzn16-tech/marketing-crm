<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientVisit;
use App\Models\DutySession;
use App\Models\LocationPing;
use App\Models\User;
use App\Models\VisitPhoto;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo data for the field tracking + reporting feature: field staff, geo-
 * pinned clients around Kathmandu, a week of duty trails, and visits with
 * notes/outcomes/photos. Safe to re-run — it wipes tracking data first.
 */
class FieldTrackingDemoSeeder extends Seeder
{
    private const OFFICE = [27.7008, 85.3330]; // New Baneshwor

    public function run(): void
    {
        mt_srand(42);

        // Fresh tracking slate (keeps users/clients created here reusable).
        VisitPhoto::all()->each(function (VisitPhoto $p) {
            if ($p->path) Storage::disk('public')->delete($p->path);
            $p->delete();
        });
        ClientVisit::query()->delete();
        LocationPing::query()->delete();
        DutySession::query()->delete();
        ClientActivity::whereIn('type', ['visit_checked_in', 'visit_checked_out', 'visit_photo_added'])->delete();

        $staff = collect([
            ['name' => 'Sally Sales',   'email' => 'sales@crm.test'],
            ['name' => 'Ram Thapa',     'email' => 'ram@crm.test'],
            ['name' => 'Sita Gurung',   'email' => 'sita@crm.test'],
            ['name' => 'Hari Shrestha', 'email' => 'hari@crm.test'],
        ])->map(fn ($u) => User::firstOrCreate(
            ['email' => $u['email']],
            ['name' => $u['name'], 'password' => bcrypt('password'), 'role' => UserRole::SalesMarketing, 'is_active' => true],
        ));

        $clientDefs = [
            ['Himalayan Java Thamel',    'Thamel, Kathmandu',        27.7154, 85.3123],
            ['Everest Electronics',      'New Road, Kathmandu',      27.7041, 85.3096],
            ['Boudha Handicrafts',       'Boudha, Kathmandu',        27.7215, 85.3620],
            ['Patan Organic Store',      'Mangal Bazaar, Lalitpur',  27.6727, 85.3255],
            ['Kupondole Fashion House',  'Kupondole, Lalitpur',      27.6862, 85.3160],
            ['Bhaktapur Juju Dhau',      'Durbar Square, Bhaktapur', 27.6722, 85.4280],
            ['Baneshwor Book Palace',    'Mid Baneshwor, Kathmandu', 27.6949, 85.3419],
            ['Chabahil Mobile Center',   'Chabahil, Kathmandu',      27.7178, 85.3467],
            ['Kalanki Auto Parts',       'Kalanki, Kathmandu',       27.6933, 85.2814],
            ['Maharajgunj Pharma',       'Maharajgunj, Kathmandu',   27.7360, 85.3300],
            ['Jawalakhel Pet Supplies',  'Jawalakhel, Lalitpur',     27.6730, 85.3130],
            ['Gongabu Wholesale Mart',   'Gongabu, Kathmandu',       27.7350, 85.3140],
        ];

        // Birthdays spread over the next ~3 months (relative to the seed run,
        // so the dashboard birthday panel always has something to show), with
        // varied ages so the "turning N" label differs per client.
        $birthdayInDays = [0, 2, 6, 13, 21, 27, 34, 41, 47, 59, 68, 82];
        $birthdayAges   = [41, 29, 35, 52, 24, 45, 47, 31, 33, 58, 38, 26];

        $clients = collect($clientDefs)->map(function ($c, $i) use ($staff, $birthdayInDays, $birthdayAges) {
            return Client::firstOrCreate(
                ['name' => $c[0]],
                [
                    'mobile'           => '98510' . str_pad((string) (10000 + $i), 5, '0'),
                    'address'          => $c[1],
                    'birthday'         => now()
                        ->addDays($birthdayInDays[$i % count($birthdayInDays)])
                        ->subYears($birthdayAges[$i % count($birthdayAges)])
                        ->toDateString(),
                    'status'           => ['New', 'In-Progress', 'Added'][$i % 3],
                    'assigned_user_id' => $staff[$i % $staff->count()]->id,
                    'latitude'         => $c[2],
                    'longitude'        => $c[3],
                    'geo_updated_at'   => now()->subDays(8),
                ],
            );
        });

        $notes = [
            'Owner interested in weekly pickups, wants a rate card by email.',
            'Shop was busy — spoke to the manager, left brochures.',
            'Comparing us against current courier; price is the sticking point.',
            'Signed up for COD trial, needs onboarding call.',
            'Asked about parcel insurance and same-day delivery zones.',
            'Follow-up on pending KYC documents.',
            'Happy with service, discussed increasing daily volume.',
        ];
        $outcomes = ['interested', 'follow_up', 'closed', 'not_available', 'interested', 'follow_up'];

        // ---- Past 7 days of duty + visits ---------------------------------
        foreach ($staff as $si => $u) {
            foreach (range(7, 1) as $daysAgo) {
                if (mt_rand(1, 10) <= 2) continue; // occasional day off

                $day   = Carbon::now()->subDays($daysAgo);
                $start = $day->copy()->setTime(9, mt_rand(15, 55));
                $end   = $day->copy()->setTime(16, mt_rand(30, 59));

                $todays = $clients->shuffle()->take(mt_rand(2, 4))->values();
                $session = DutySession::create([
                    'user_id'         => $u->id,
                    'started_at'      => $start,
                    'ended_at'        => $end,
                    'start_latitude'  => self::OFFICE[0],
                    'start_longitude' => self::OFFICE[1],
                    'end_latitude'    => self::OFFICE[0] + $this->noise(),
                    'end_longitude'   => self::OFFICE[1] + $this->noise(),
                ]);

                $this->walkAndVisit($u, $session, $todays, $start, $end, $notes, $outcomes, false);
            }
        }

        // ---- Today: everyone on duty, live-looking ------------------------
        foreach ($staff as $si => $u) {
            $start = Carbon::now()->subMinutes(mt_rand(90, 240));
            $session = DutySession::create([
                'user_id'         => $u->id,
                'started_at'      => $start,
                'start_latitude'  => self::OFFICE[0],
                'start_longitude' => self::OFFICE[1],
            ]);
            $todays = $clients->shuffle()->take(2)->values();
            // First staff member gets an OPEN visit (currently on site).
            $this->walkAndVisit($u, $session, $todays, $start, Carbon::now(), $notes, $outcomes, $si === 1);
        }

        $this->command?->info('Field tracking demo data seeded: ' . $staff->count() . ' staff, ' .
            $clients->count() . ' pinned clients, ' . DutySession::count() . ' duty sessions, ' .
            LocationPing::count() . ' pings, ' . ClientVisit::count() . ' visits, ' .
            VisitPhoto::count() . ' photos.');
    }

    /** Simulate a work window: breadcrumb trail between clients + visits. */
    private function walkAndVisit($user, $session, $clientsToday, Carbon $from, Carbon $to, array $notes, array $outcomes, bool $leaveLastOpen): void
    {
        $cursor = $from->copy();
        $pos = [self::OFFICE[0], self::OFFICE[1]];

        foreach ($clientsToday as $ci => $client) {
            $target = [(float) $client->latitude, (float) $client->longitude];

            // Travel leg: 5–8 pings, ~4 min apart, interpolated with noise.
            $steps = mt_rand(5, 8);
            for ($s = 1; $s <= $steps && $cursor->lt($to); $s++) {
                $t = $s / $steps;
                $cursor->addMinutes(mt_rand(3, 5));
                LocationPing::create([
                    'user_id'         => $user->id,
                    'duty_session_id' => $session->id,
                    'latitude'        => $pos[0] + ($target[0] - $pos[0]) * $t + $this->noise(),
                    'longitude'       => $pos[1] + ($target[1] - $pos[1]) * $t + $this->noise(),
                    'accuracy'        => mt_rand(5, 25),
                    'recorded_at'     => $cursor->copy(),
                ]);
            }
            $pos = $target;
            if ($cursor->gte($to)) break;

            $isLast   = $ci === $clientsToday->count() - 1;
            $checkin  = $cursor->copy();
            $checkout = $cursor->copy()->addMinutes(mt_rand(20, 50));
            $open     = $leaveLastOpen && $isLast;
            $outcome  = $outcomes[mt_rand(0, count($outcomes) - 1)];
            $followUp = mt_rand(1, 10) <= 4 ? Carbon::now()->addDays(mt_rand(1, 14))->toDateString() : null;

            $visit = ClientVisit::create([
                'client_id'              => $client->id,
                'user_id'                => $user->id,
                'duty_session_id'        => $session->id,
                'checkin_at'             => $checkin,
                'checkout_at'            => $open ? null : $checkout,
                'checkin_latitude'       => $target[0] + $this->noise(),
                'checkin_longitude'      => $target[1] + $this->noise(),
                'checkout_latitude'      => $open ? null : $target[0] + $this->noise(),
                'checkout_longitude'     => $open ? null : $target[1] + $this->noise(),
                'distance_from_client_m' => mt_rand(5, 120),
                'notes'                  => $notes[mt_rand(0, count($notes) - 1)],
                'outcome'                => $open ? null : $outcome,
                'next_follow_up_at'      => $open ? null : $followUp,
            ]);

            ClientActivity::create([
                'client_id' => $client->id, 'user_id' => $user->id,
                'type' => 'visit_checked_in', 'to_value' => 'Checked in on site',
                'meta' => ['visit_id' => $visit->id], 'created_at' => $checkin,
            ]);
            if (! $open) {
                ClientActivity::create([
                    'client_id' => $client->id, 'user_id' => $user->id,
                    'type' => 'visit_checked_out', 'to_value' => $outcome,
                    'meta' => ['visit_id' => $visit->id], 'created_at' => $checkout,
                ]);
            }

            if (mt_rand(1, 10) <= 4) {
                $this->attachPhoto($visit, $user);
            }

            // Dwell pings during the visit.
            if (! $open) {
                $cursor = $checkout->copy();
                LocationPing::create([
                    'user_id' => $user->id, 'duty_session_id' => $session->id,
                    'latitude' => $target[0] + $this->noise(), 'longitude' => $target[1] + $this->noise(),
                    'accuracy' => mt_rand(5, 20), 'recorded_at' => $cursor->copy(),
                ]);
            }
        }
    }

    /** GD-generated placeholder photo so galleries have something to show. */
    private function attachPhoto(ClientVisit $visit, $user): void
    {
        $img = imagecreatetruecolor(480, 360);
        $bg  = imagecolorallocate($img, mt_rand(30, 90), mt_rand(90, 160), mt_rand(90, 140));
        imagefill($img, 0, 0, $bg);
        $fg = imagecolorallocate($img, 255, 255, 255);
        imagestring($img, 5, 20, 160, 'Visit #' . $visit->id . ' - ' . substr($visit->client->name, 0, 30), $fg);
        imagestring($img, 3, 20, 190, $visit->checkin_at->format('Y-m-d H:i'), $fg);

        $path = "visit-photos/{$visit->id}/site-photo.jpg";
        ob_start();
        imagejpeg($img, null, 82);
        $bytes = ob_get_clean();
        imagedestroy($img);
        Storage::disk('public')->put($path, $bytes);

        $photo = VisitPhoto::create([
            'client_visit_id' => $visit->id,
            'user_id'         => $user->id,
            'original_name'   => 'site-photo.jpg',
            'path'            => $path,
            'mime'            => 'image/jpeg',
            'size_bytes'      => strlen($bytes),
        ]);

        ClientActivity::create([
            'client_id' => $visit->client_id, 'user_id' => $user->id,
            'type' => 'visit_photo_added', 'to_value' => 'site-photo.jpg',
            'meta' => ['visit_id' => $visit->id, 'photo_id' => $photo->id],
            'created_at' => $visit->checkin_at,
        ]);
    }

    private function noise(): float
    {
        return mt_rand(-40, 40) / 100000; // ±0.0004° ≈ ±45 m
    }
}
