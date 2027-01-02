<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use App\Models\Message;
use App\Models\VendorActivity;
use App\Models\VendorCare;
use App\Models\VendorFigure;
use App\Models\VendorProblem;
use App\Support\PhoneNormalizer;
use App\Support\ProblemWords;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads each vendor's parcels and COD from accounting, and the problems its
 * WhatsApp chats mention. Both are off until an admin switches them on, and
 * both only read: nothing is sent to a vendor, accounting or the DMS.
 */
class VendorCareReader
{
    /** Conversations asked of WhatChimp in one run. The longest unread go first. */
    private const CHATS_A_RUN = 40;

    private const ASK_AGAIN_MINUTES = 10;

    /** Older messages than this are history, not a problem to settle. */
    public const DAYS_BACK = 30;

    public function __construct(private readonly WhatchimpChats $chats, private readonly WhatchimpService $whatchimp) {}

    /**
     * Where to ask, and with which key. Accounting's own key and address if the
     * server has them. If not, the secret accounting already sends its cash-outs
     * with, and only to accounting's own address. Its other answers for
     * marketing stand beside the figures.
     *
     * @return ?array{string, string}
     */
    public static function link(string $what = 'vendor-figures'): ?array
    {
        $get = fn (string $key) => trim((string) config("services.{$key}"));
        $beside = fn (string $url) => str_ends_with($url, '/vendor-figures') ? substr($url, 0, -strlen('vendor-figures')).$what : ($what === 'vendor-figures' ? $url : '');
        $vendors = rtrim($get('accounting.vendors_url'), '/');
        $url = $beside(rtrim($get('accounting.figures_url'), '/') ?: (str_ends_with($vendors, '/vendors') ? substr($vendors, 0, -strlen('/vendors')).'/vendor-figures' : ''));
        if ($url !== '' && $get('accounting.api_token') !== '') {
            return [$url, $get('accounting.api_token')];
        }
        $url = $beside(rtrim($get('packrs.figures_url'), '/'));

        return $get('packrs.webhook_secret') !== '' && $url !== '' ? [$url, $get('packrs.webhook_secret')] : null;
    }

    /** Whoever opens a page has it asked for again, once their own answer is out: no waiting for the timed check. */
    public function askSoon(VendorCare $care): void
    {
        if (($care->figures_on || $care->chats_on) && Cache::add('vendor-care-asked', true, now()->addMinutes(self::ASK_AGAIN_MINUTES))) {
            $done = false; // the app may outlive one answer
            app()->terminating(function () use (&$done) {
                if (! $done) {
                    $done = true;
                    $this->figures(VendorCare::row());
                    $this->activity(VendorCare::row());
                }
            });
        }
    }

    /** When every vendor last sent a parcel. What was read before stays when this fails. */
    public function activity(VendorCare $care): void
    {
        if (! $care->figures_on) {
            return;
        }
        try {
            [$url, $key] = self::link('vendor-activity') ?? throw new RuntimeException("Accounting's address or key is not set on the server.");
            try {
                $answer = Http::timeout(30)->acceptJson()->withToken($key)->get($url);
            } catch (\Throwable) {
                throw new RuntimeException('Accounting could not be reached.');
            }
            if (! $answer->successful() || ! is_array($answer->json('vendors'))) {
                throw new RuntimeException(match ($answer->status()) {
                    401, 403 => 'Accounting refused the key.',
                    404 => "Accounting doesn't say yet when vendors last sent a parcel.",
                    default => "Accounting answered with an error ({$answer->status()}).",
                });
            }
            if ($answer->json('read_at') === null || $answer->json('vendors') === []) {
                $care->update(['activity_problem' => $answer->json('problem') ?: 'Accounting is reading the DMS for the first time. It is read from 8 AM to 10 PM, and the vendors show within an hour of that.']);

                return;
            }
            $this->keepActivity($answer->json('vendors'));
            $vendors = true;
            $care->update(['activity_to' => $answer->json('to'), 'activity_problem' => $answer->json('problem'),
                'activity_read_at' => Carbon::parse($answer->json('live_at') ?? $answer->json('read_at'))->setTimezone(config('app.timezone'))]);
        } catch (RuntimeException $e) {
            $care->update(['activity_problem' => $e->getMessage()]);
        }
        if (isset($vendors)) {
            app(VendorLister::class)->run($care->refresh());
        }
    }

    private function keepActivity(array $vendors): void
    {
        $find = VendorFigure::finder();
        $rows = [];
        foreach ($vendors as $v) {
            $key = VendorFigure::key((string) ($v['name'] ?? ''));
            if ($key !== '' && ! isset($rows[$key])) {
                $count = fn (string $k) => max(0, (int) ($v[$k] ?? 0));
                $rows[$key] = ['name_key' => $key, 'name' => mb_substr((string) $v['name'], 0, 255), 'phone' => PhoneNormalizer::canonical($v['phone'] ?? null), 'client_id' => $find((string) $v['name'], $v['phone'] ?? null),
                    'last_parcel_on' => $v['last_parcel_on'] ?? null, 'week' => $count('week'), 'month' => $count('month'), 'before' => $count('before'), 'ever' => $count('ever'),
                    'charges_ever' => (float) ($v['charges_ever'] ?? 0), 'created_at' => now(), 'updated_at' => now()];
            }
        }
        DB::transaction(function () use ($rows) {
            foreach (array_chunk(array_values($rows), 200) as $some) {
                VendorActivity::upsert($some, ['name_key'], ['name', 'phone', 'client_id', 'last_parcel_on', 'week', 'month', 'before', 'ever', 'charges_ever', 'updated_at']);
            }
            VendorActivity::query()->pluck('name_key', 'id')->reject(fn ($key) => isset($rows[$key]))->keys()->chunk(200)->each(fn ($ids) => VendorActivity::whereKey($ids)->delete());
        });
    }

    public function figures(VendorCare $care): void
    {
        try {
            [$url, $key] = self::link() ?? throw new RuntimeException("Accounting's address or key is not set on the server.");
            try {
                // The groups are read only while this asks for them.
                $answer = Http::timeout(30)->acceptJson()->withToken($key)->get($url, $care->chats_on ? ['problems' => 1] : []);
            } catch (\Throwable) {
                throw new RuntimeException('Accounting could not be reached.');
            }
            if (! $answer->successful() || ! is_array($answer->json('vendors'))) {
                throw new RuntimeException(match ($answer->status()) {
                    401, 403 => 'Accounting refused the key.',
                    404 => "Accounting doesn't offer the figures yet.",
                    default => "Accounting answered with an error ({$answer->status()}).",
                });
            }
            if ($care->chats_on) {
                $this->groups($care, (array) $answer->json('groups', []));
            }
            if (! $care->figures_on) {
                return;
            }
            if ($answer->json('read_at') === null) {
                // It reads the DMS only after the first ask.
                $care->update(['figures_problem' => $answer->json('problem') ?: 'Accounting is reading the DMS for the first time. The figures come within the hour.']);

                return;
            }
            $this->keep($answer->json('vendors'));
            $care->update(['figures_from' => $answer->json('from'), 'figures_to' => $answer->json('to'), 'figures_read_at' => Carbon::parse($answer->json('read_at'))->setTimezone(config('app.timezone')), 'figures_problem' => $answer->json('problem')]);
        } catch (RuntimeException $e) {
            $care->update(['figures_problem' => $e->getMessage()]);
        }
    }

    /** What the reader on the Mac found in the vendors' groups. One settled here stays settled. */
    private function groups(VendorCare $care, array $groups): void
    {
        foreach ((array) ($groups['list'] ?? []) as $g) {
            if (! isset($g['id'], $g['vendor'], $g['said_at']) || ! isset(ProblemWords::KINDS[$g['kind'] ?? ''])) {
                continue;
            }
            VendorProblem::updateOrCreate(['outside_id' => mb_substr((string) $g['id'], 0, 60)], [
                'name_key' => VendorFigure::key((string) $g['vendor']), 'kind' => $g['kind'], 'times' => max(1, min(999, (int) ($g['times'] ?? 1))),
                'said_at' => Carbon::parse($g['said_at'])->setTimezone(config('app.timezone')),
                'parcels' => array_slice(array_values(array_filter((array) ($g['parcels'] ?? []), fn ($n) => is_string($n) && preg_match('/^[A-Z0-9]{8}$/', $n))), 0, 5) ?: null,
            ]);
        }
        $care->update([
            'groups_read_at' => isset($groups['read_at']) ? Carbon::parse($groups['read_at'])->setTimezone(config('app.timezone')) : $care->groups_read_at,
            'groups_without_a_vendor' => array_slice(array_map('strval', (array) ($groups['groups_without_a_vendor'] ?? [])), 0, 100),
        ]);
    }

    private function keep(array $vendors): void
    {
        $find = VendorFigure::finder();
        DB::transaction(function () use ($vendors, $find) {
            $kept = [];
            foreach ($vendors as $v) {
                $key = VendorFigure::key((string) ($v['name'] ?? ''));
                if ($key === '' || isset($kept[$key])) {
                    continue;
                }
                $kept[$key] = true;
                VendorFigure::updateOrCreate(['name_key' => $key], [
                    'name' => mb_substr((string) $v['name'], 0, 255), 'phone' => PhoneNormalizer::canonical($v['phone'] ?? null), 'client_id' => $find((string) $v['name'], $v['phone'] ?? null),
                    'parcels' => (int) ($v['parcels'] ?? 0), 'cancelled' => (int) ($v['cancelled'] ?? 0), 'on_the_way' => (int) ($v['on_the_way'] ?? 0),
                    'late' => isset($v['late']) ? (int) $v['late'] : null,
                    'cod_paid' => (float) ($v['cod_paid'] ?? 0), 'cod_on_the_way' => (float) ($v['cod_on_the_way'] ?? 0), 'cod_delivered' => (float) ($v['cod_delivered'] ?? 0),
                    'charges_due' => (float) ($v['charges_due'] ?? 0), 'last_parcel_on' => $v['last_parcel_on'] ?? null,
                ]);
            }
            // Accounting's list is every vendor of the month. One that left it has no figures any more.
            if ($kept !== []) {
                VendorFigure::query()->whereNotIn('name_key', array_map('strval', array_keys($kept)))->delete();
            }
        });
    }

    public function chats(VendorCare $care): void
    {
        $problem = null;
        if (! $this->whatchimp->isConfigured()) {
            $problem = 'WhatChimp has no key yet, so only chats already here are read.';
        } else {
            $due = Client::query()->whereNotNull('phone_normalized')->where(fn ($q) => $q->whereNull('chat_read_at')->orWhere('chat_read_at', '<=', now()->subHours(6)))
                ->withExists('messages')->orderBy('chat_read_at')->orderByDesc('id')->limit(self::CHATS_A_RUN)->get();
            // Vendors that were just listed may never have written. Silence says something only from one that did, or when nobody here has a chat.
            $telling = $due->contains(fn (Client $c) => (bool) $c->messages_exists) || ! Message::query()->where('channel', 'whatsapp')->where('meta->provider', 'whatchimp')->exists();
            $none = 0;
            foreach ($due as $client) {
                try {
                    $this->chats->import($client);
                } catch (NoConversation $e) {
                    // Most vendors never wrote there. All of them saying so is more likely a wrong key.
                    if (++$none === $due->count() && $none > 4 && $telling) {
                        $problem = 'WhatChimp showed no chat for any vendor. It says: '.mb_substr($e->getMessage(), 0, 200);
                    }
                } catch (\Throwable) {
                    $problem = 'WhatChimp did not answer. It is asked again in an hour.';
                    break;
                }
                DB::table('clients')->where('id', $client->id)->update(['chat_read_at' => now()]);
            }
        }
        $this->sort($care);
        $care->update(['chats_read_at' => now(), 'chats_problem' => $problem]);
    }

    /** Every message once, in the order it came in. */
    private function sort(VendorCare $care): void
    {
        Message::query()->where('id', '>', $care->last_message_id)->where('channel', 'whatsapp')->where('direction', 'in')->whereNotNull('client_id')
            ->chunkById(500, function ($messages) use ($care) {
                foreach ($messages as $m) {
                    $at = $m->sent_at ?? $m->created_at;
                    foreach ($at->gte(now()->subDays(self::DAYS_BACK)) ? ProblemWords::in($m->body) : [] as $kind) {
                        VendorProblem::firstOrCreate(['message_id' => $m->id, 'kind' => $kind], ['client_id' => $m->client_id, 'said_at' => $at]);
                    }
                }
                $care->update(['last_message_id' => $messages->last()->id]);
            });
    }
}
