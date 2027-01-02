<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ContactStop;
use App\Models\FollowUp;
use App\Models\FollowUpSetting;
use App\Models\VendorActivity;
use App\Models\VendorCare;
use App\Models\VendorConsent;
use App\Models\VendorFigure;
use App\Support\FollowUpPlan;
use App\Support\VendorTrend;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Follow-ups to vendors that stopped or send less.
 *
 * This decides who and when. It never talks to WhatChimp: accounting sends, by the
 * same way out as every other message to vendors, so "stop" and the day's limit
 * hold for all of them and nobody hears the same thing from two systems. Nobody is
 * written without an agreement noted here.
 */
class FollowUps
{
    /** When messages may go, on Nepal's clock. Accounting holds to the same. */
    private const OPEN = [10, 18];

    /** Parcels read longer ago than this say nothing about today. */
    private const FRESH_HOURS = 30;

    private const SETUP_MINUTES = 15;

    public static function today(): Carbon
    {
        return now(config('services.packrs.timezone', 'Asia/Kathmandu'))->startOfDay();
    }

    /**
     * Every vendor worth following up, with what is due and what stands in the way.
     *
     * state: ready | wait (a message went, the next has its day) | ask (no agreement) | stop | number (none in the DMS) | rest
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function vendors(FollowUpSetting $s): Collection
    {
        $trend = VendorTrend::of(VendorCare::row());
        $today = self::today();
        $consents = VendorConsent::query()->with('notedBy:id,name')->get()->keyBy('name_key');
        $stopped = array_flip(array_map(fn ($n) => VendorFigure::key((string) $n), (array) ($s->setup['stopped'] ?? [])));
        // A number that said stop to the Lead agent or on the website meant all of us.
        $numbers = ContactStop::query()->pluck('phone')->flip();
        $had = FollowUp::query()->where('status', $s->mode === FollowUpSetting::LIVE ? '!=' : '=', FollowUp::PRACTICE)->where('round', '>=', $today->copy()->subDays(FollowUpPlan::REST_DAYS * 2)->toDateString())
            ->orderByDesc('round')->orderByDesc('step')->get()->groupBy('name_key');

        return VendorActivity::query()->get()->map(function (VendorActivity $v) use ($s, $trend, $today, $consents, $stopped, $numbers, $had) {
            $is = $trend->read($v) + ['ever' => $v->ever];
            $reason = FollowUpPlan::reason($is, $s->least_parcels, $s->stopped_within);
            if ($reason === null) {
                return null;
            }
            $before = ($had[$v->name_key] ?? collect())->map(fn (FollowUp $f) => ['reason' => $f->reason, 'round' => $f->round->toDateString(), 'step' => $f->step])->values()->all();
            $due = FollowUpPlan::due($is, $before, $today, $s->least_parcels, $s->stopped_within);
            $consent = $consents[$v->name_key] ?? null;

            return [
                'name_key' => $v->name_key, 'name' => $v->name, 'client_id' => $v->client_id, 'phone' => $v->phone, 'reason' => $reason, 'days' => $is['days'], 'change' => $is['change'],
                'month' => $v->month, 'before' => $v->before, 'ever' => $v->ever, 'last_parcel_on' => $v->last_parcel_on?->toDateString(), 'charges_ever' => $v->charges_ever,
                'due' => $due, 'had' => count($before),
                'agreed' => $consent && ! $consent->stopped_at ? ['how' => $consent->how, 'on' => $consent->agreed_on->toDateString(), 'by' => $consent->notedBy?->name] : null,
                'state' => match (true) {
                    isset($stopped[$v->name_key]) || isset($numbers[$v->phone ?? '']) || $consent?->stopped_at !== null => 'stop',
                    $v->phone === null => 'number',
                    $consent === null => 'ask',
                    $due !== null => 'ready',
                    default => $before !== [] && isset(array_keys(FollowUpPlan::STEPS[$reason])[$before[0]['step']]) && $before[0]['reason'] === $reason ? 'wait' : 'rest',
                },
            ];
        })->filter()
            // The most to lose first: what it used to send in a month.
            ->sortByDesc(fn (array $v) => $v['reason'] === 'falling' ? $v['before'] - $v['month'] : max($v['before'], $v['ever'] / 12))->values();
    }

    /** Every half hour. Off: nothing. Practice: writes down what would go. Live: has it sent. @return int how many */
    public function run(FollowUpSetting $s): int
    {
        if ($s->mode === FollowUpSetting::OFF) {
            return 0;
        }
        $this->refresh($s);
        $this->results();
        $this->cameBack();

        $hour = now(config('services.packrs.timezone', 'Asia/Kathmandu'))->hour;
        $care = VendorCare::row();
        $problem = match (true) {
            $care->activity_read_at === null || $care->activity_read_at->lt(now()->subHours(self::FRESH_HOURS)) => 'The vendors\' parcels were not read in the last day, so nobody is followed up.',
            $s->mode === FollowUpSetting::LIVE && ($s->setup['mode'] ?? null) !== 'live' => 'Messages to vendors are not on Live in accounting, so nothing goes out.',
            $s->mode === FollowUpSetting::LIVE && ($s->setup['problems'] ?? []) !== [] => $s->setup['problems'][0],
            default => null,
        };
        if ($problem !== null || $hour < self::OPEN[0] || $hour >= self::OPEN[1]) {
            // A problem with the way to accounting is the more useful one.
            $s->update(['problem' => $s->problem ?? $problem, 'ran_at' => now()]);

            return 0;
        }

        $n = 0;
        foreach ($this->vendors($s)->where('state', 'ready')->take($this->room($s)) as $v) {
            if (! $this->one($s, $v)) {
                break;
            }
            $n++;
        }
        $s->update(['ran_at' => now()]);

        return $n;
    }

    /** How many more may go today: the day's limit, and what the month's money still buys. */
    public function room(FollowUpSetting $s): int
    {
        $practice = $s->mode !== FollowUpSetting::LIVE;
        $mine = fn () => FollowUp::query()->where('status', $practice ? '=' : '!=', FollowUp::PRACTICE);
        $today = self::today();
        $left = $s->day_limit - $mine()->where('created_at', '>=', $today->copy()->utc())->count();
        if ($s->month_limit !== null && $s->message_cost > 0) {
            $left = min($left, (int) floor(($s->month_limit - $this->spent($practice)) / $s->message_cost));
        }

        return max(0, $left);
    }

    /** What this month's messages cost. One still unanswered counts as sent. */
    public function spent(bool $practice = false): float
    {
        return (float) FollowUp::query()->whereIn('status', $practice ? [FollowUp::PRACTICE] : [FollowUp::ASKED, ...FollowUp::WENT])
            ->where('created_at', '>=', self::today()->startOfMonth()->utc())->sum('cost');
    }

    /** @return bool may the next one be tried? */
    private function one(FollowUpSetting $s, array $v): bool
    {
        $live = $s->mode === FollowUpSetting::LIVE;
        try {
            $f = FollowUp::create(['ref' => (string) Str::uuid(), 'name_key' => $v['name_key'], 'name' => $v['name'], 'status' => $live ? FollowUp::ASKED : FollowUp::PRACTICE,
                'cost' => $s->message_cost, 'month_then' => $v['month'], 'last_then' => $v['last_parcel_on']] + $v['due']);
        } catch (UniqueConstraintViolationException) {
            return true;
        }
        if (! $live) {
            return true;
        }
        try {
            $answer = $this->ask('post', '', ['ref' => $f->ref, 'vendor' => $v['name'], 'template' => $f->template, 'agreed_on' => $v['agreed']['on'], 'agreed_how' => $v['agreed']['how']]);
        } catch (RuntimeException $e) {
            // It may have gone. results() asks accounting by the ref, and never sends again.
            $s->update(['problem' => $e->getMessage()]);

            return false;
        }
        if ($answer['status'] === 'later') {
            $f->delete();
            $s->update(['problem' => $answer['note'] ?? null]);

            return false;
        }
        $this->take($f, $answer);

        return true;
    }

    /** What became of those that went in the last three days. One accounting never heard of didn't go. */
    private function results(): void
    {
        $open = FollowUp::query()->whereIn('status', [FollowUp::ASKED, 'sent', 'delivered'])->where('created_at', '>=', now()->subDays(3))->limit(200)->get();
        if ($open->isEmpty()) {
            return;
        }
        try {
            $results = (array) ($this->ask('post', '/results', ['refs' => $open->pluck('ref')->all()])['results'] ?? []);
        } catch (RuntimeException) {
            return;
        }
        foreach ($open as $f) {
            if (isset($results[$f->ref])) {
                $this->take($f, $results[$f->ref]);
            } elseif ($f->status === FollowUp::ASKED && $f->created_at->lt(now()->subHour())) {
                $f->update(['status' => 'failed', 'note' => 'Accounting never got it.', 'cost' => 0]);
            }
        }
    }

    private function take(FollowUp $f, array $answer): void
    {
        $status = in_array($answer['status'] ?? '', [...FollowUp::WENT, 'held', 'skipped', 'failed'], true) ? $answer['status'] : 'failed';
        // Only one that arrived is charged, and nobody is asked again about one that didn't.
        $f->update(['status' => $status, 'note' => isset($answer['note']) ? mb_substr((string) $answer['note'], 0, 250) : null, 'cost' => in_array($status, FollowUp::WENT, true) ? $f->cost : 0]);
    }

    /** A vendor that stopped and sent again, or one that fell and sends a fifth more than it did then. */
    private function cameBack(): void
    {
        $now = VendorActivity::query()->get()->keyBy('name_key');
        FollowUp::query()->whereIn('status', FollowUp::WENT)->whereNull('came_back_on')->where('created_at', '>=', now()->subDays(FollowUpPlan::REST_DAYS))->get()
            ->each(function (FollowUp $f) use ($now) {
                $v = $now[$f->name_key] ?? null;
                $wrote = $f->created_at->copy()->setTimezone(self::today()->timezone)->toDateString();
                $last = $v?->last_parcel_on?->toDateString();
                if ($last !== null && $last >= $wrote && ($f->reason === 'stopped' || $v->month >= max(1, $f->month_then) * 1.2)) {
                    $f->update(['came_back_on' => $last]);
                }
            });
    }

    /** Accounting's mode, the words, and who said stop. What it said before stays when it doesn't answer. */
    public function refresh(FollowUpSetting $s, bool $now = false): void
    {
        if (! $now && $s->setup_at?->gt(now()->subMinutes(self::SETUP_MINUTES))) {
            return;
        }
        try {
            $s->update(['setup' => $this->ask('get'), 'setup_at' => now(), 'problem' => null]);
        } catch (RuntimeException $e) {
            $s->update(['problem' => $e->getMessage()]);
        }
    }

    /**
     * What keeping vendors costs this month, from what was measured and what an admin typed.
     * A part nobody typed is null, never nothing.
     *
     * @return array<string, mixed>
     */
    public function costs(FollowUpSetting $s): array
    {
        $from = self::today()->startOfMonth()->utc();
        $went = FollowUp::query()->whereIn('status', FollowUp::WENT)->where('created_at', '>=', $from)->get(['name_key', 'came_back_on', 'cost']);
        $vendors = $went->unique('name_key')->count();
        $back = $went->whereNotNull('came_back_on')->unique('name_key')->count();
        $messages = round((float) $went->sum('cost'), 2);
        $staff = $s->staff_hour_cost !== null && $s->staff_minutes !== null ? round($vendors * $s->staff_minutes / 60 * $s->staff_hour_cost, 2) : null;
        $book = Cache::get('rebates:last:'.self::today()->format('Y-m'))['book'] ?? null;
        $rebates = ($book['on'] ?? false) ? round((float) collect($book['rows'] ?? [])->sum(fn ($r) => (float) ($r['rebate'] ?? 0)), 2) : null;
        $all = $messages + (float) $s->plan_cost + (float) $staff;

        return ['messages' => $messages, 'plan' => $s->plan_cost, 'staff' => $staff, 'rebates' => $rebates, 'vendors' => $vendors, 'came_back' => $back,
            // Rebates go to vendors that stay anyway, so they are not put on those followed up.
            'each_followed' => $vendors > 0 ? round($all / $vendors, 2) : null, 'each_back' => $back > 0 ? round($all / $back, 2) : null];
    }

    /** @return array<string, mixed> */
    private function ask(string $method, string $path = '', array $data = []): array
    {
        [$url, $key] = VendorCareReader::link('follow-ups') ?? throw new RuntimeException("Accounting's address or key is not set on the server.");
        try {
            $answer = Http::timeout(40)->acceptJson()->withToken($key)->{$method}($url.$path, $data);
        } catch (\Throwable) {
            throw new RuntimeException('Accounting could not be reached.');
        }
        if (! $answer->successful() || ! is_array($answer->json())) {
            throw new RuntimeException(match ($answer->status()) {
                401, 403 => 'Accounting refused the key.',
                404 => "Accounting can't send follow-ups yet.",
                422 => (string) ($answer->json('message') ?: 'Accounting refused it.'),
                default => "Accounting answered with an error ({$answer->status()}).",
            });
        }

        return $answer->json();
    }
}
