<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Link;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The Facebook and Instagram campaigns of one ad account.
 *
 * Reading is all it does until an admin allows changes. Then a campaign can be
 * paused, switched on and given another daily budget, up to the most the admin
 * set. It makes no ads and has nothing to do with how Meta is paid.
 */
class MetaAds
{
    private const KEPT = 'meta-ads:overview';

    private const KEPT_MINUTES = 5;

    /** Meta counts budgets in hundredths, except in these. */
    private const WHOLE = ['CLP', 'COP', 'CRC', 'HUF', 'IDR', 'ISK', 'JPY', 'KRW', 'PYG', 'TWD', 'VND'];

    /** What Meta calls what an ad brought, and which of the names goes first. */
    private const BROUGHT = [
        'leads' => ['lead', 'onsite_conversion.lead_grouped', 'leadgen.other'],
        'chats' => ['onsite_conversion.messaging_conversation_started_7d'],
        'link_clicks' => ['link_click'],
    ];

    /** Whose account is it? Refused when the token or the number isn't right. */
    public function account(string $token, string $id): array
    {
        $a = $this->ask($token, 'get', 'act_'.self::digits($id), ['fields' => 'name,currency,account_status,timezone_name']);

        return ['name' => (string) ($a['name'] ?? ''), 'currency' => (string) ($a['currency'] ?? 'USD'), 'active' => (int) ($a['account_status'] ?? 0) === 1, 'timezone' => $a['timezone_name'] ?? null];
    }

    /** @return array{account: array, campaigns: list<array>, read_at: string} */
    public function overview(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::KEPT);
        }

        return Cache::remember(self::KEPT, now()->addMinutes(self::KEPT_MINUTES), function () {
            [$token, $id] = $this->mine();
            $account = $this->account($token, $id);
            $act = 'act_'.self::digits($id);
            $money = fn ($minor) => is_numeric($minor) && $minor > 0 ? round($minor / self::part($account['currency']), 2) : null;
            $campaigns = $this->ask($token, 'get', "{$act}/campaigns", ['fields' => 'id,name,status,effective_status,objective,daily_budget,lifetime_budget', 'limit' => 100])['data'] ?? [];
            $sets = collect($this->ask($token, 'get', "{$act}/adsets", ['fields' => 'id,name,campaign_id,status,effective_status,daily_budget,lifetime_budget', 'limit' => 200])['data'] ?? [])->groupBy('campaign_id');
            $numbers = [];
            foreach (['last_7d', 'last_30d'] as $when) {
                $rows = $this->ask($token, 'get', "{$act}/insights", ['level' => 'campaign', 'fields' => 'campaign_id,spend,impressions,clicks,actions', 'date_preset' => $when, 'limit' => 200])['data'] ?? [];
                foreach ($rows as $row) {
                    $numbers[$row['campaign_id'] ?? ''][$when] = ['spend' => round((float) ($row['spend'] ?? 0), 2), 'seen' => (int) ($row['impressions'] ?? 0), 'clicks' => (int) ($row['clicks'] ?? 0)] + $this->brought($row['actions'] ?? []);
                }
            }
            $shape = fn (array $x) => ['id' => (string) $x['id'], 'name' => (string) ($x['name'] ?? ''), 'on' => ($x['status'] ?? '') === 'ACTIVE', 'state' => (string) ($x['effective_status'] ?? $x['status'] ?? ''),
                'daily' => $money($x['daily_budget'] ?? null), 'total' => $money($x['lifetime_budget'] ?? null)];

            $spent = fn (array $c) => ((array) $c['numbers'])['last_30d']['spend'] ?? 0;

            return ['account' => $account, 'read_at' => now()->toIso8601String(),
                'campaigns' => collect($campaigns)->reject(fn ($c) => in_array($c['effective_status'] ?? '', ['DELETED', 'ARCHIVED'], true))
                    ->map(fn (array $c) => $shape($c) + ['goal' => (string) ($c['objective'] ?? ''), 'numbers' => $numbers[$c['id']] ?? (object) [],
                        'sets' => collect($sets[$c['id']] ?? [])->reject(fn ($s) => in_array($s['effective_status'] ?? '', ['DELETED', 'ARCHIVED'], true))->map($shape)->values()->all()])
                    ->sortBy([fn ($a, $b) => $b['on'] <=> $a['on'], fn ($a, $b) => $spent($b) <=> $spent($a)])->values()->all()];
        });
    }

    /** Pause, switch on, or another daily budget, for a campaign or an ad set of this account. */
    public function change(string $id, ?bool $on, ?float $daily): void
    {
        $link = Link::named('meta_ads');
        $most = $link->setting('most_daily');
        $view = $this->overview(fresh: true);
        $of = null;
        foreach ($view['campaigns'] as $c) {
            foreach ([$c, ...$c['sets']] as $x) {
                $of = $x['id'] === $id ? [$x, $c] : $of;
            }
        }
        [$one, $campaign] = $of ?? throw new Refused('This is not in your ad account any more. Open the page again.');
        // Pausing only ever saves money, so it is always allowed.
        if ($on !== false || $daily !== null) {
            if (! $link->setting('may_change')) {
                throw new Refused('Changes are switched off in the ad settings.');
            }
            if ($most === null) {
                throw new Refused('Set the most a campaign may spend in a day first, in the ad settings.');
            }
        }
        if ($daily !== null && $one['daily'] === null) {
            throw new Refused('This one has no daily budget. Change it in Ads Manager.');
        }
        if ($daily !== null && $daily > (float) $most) {
            throw new Refused("That is more than the most a day you set, {$most} {$view['account']['currency']}.");
        }
        if ($on === true) {
            // What it could spend in a day once it is on: its own budget, or its ad sets' together.
            $running = array_filter($campaign['sets'], fn ($s) => $s['on'] || $s['id'] === $id);
            $day = $daily ?? $campaign['daily'] ?? array_sum(array_column($running, 'daily'));
            $total = $campaign['total'] ?? collect($running)->max('total');
            if ($total !== null || ! $day) {
                throw new Refused('It has a total budget and none for the day, so the most a day can\'t be checked. Switch it on in Ads Manager.');
            }
            if ($day > (float) $most) {
                throw new Refused("It could spend {$day} {$view['account']['currency']} a day, more than the {$most} you set.");
            }
        }
        [$token] = $this->mine();
        $this->ask($token, 'post', $id, array_filter([
            'status' => $on === null ? null : ($on ? 'ACTIVE' : 'PAUSED'),
            'daily_budget' => $daily === null ? null : (int) round($daily * self::part($view['account']['currency'])),
        ], fn ($v) => $v !== null));
        Cache::forget(self::KEPT);
    }

    private function brought(array $actions): array
    {
        $by = array_column($actions, 'value', 'action_type');

        return array_map(fn (array $names) => (int) (collect($names)->map(fn ($n) => $by[$n] ?? null)->first(fn ($v) => $v !== null) ?? 0), self::BROUGHT);
    }

    /** @return array{string, string} */
    private function mine(): array
    {
        $link = Link::named('meta_ads');
        if ($link->secret('access_token') === '' || (string) $link->setting('account_id') === '') {
            throw new Refused('Meta ads are not connected yet.');
        }

        return [$link->secret('access_token'), (string) $link->setting('account_id')];
    }

    public static function digits(string $id): string
    {
        return (string) preg_replace('/\D+/', '', $id);
    }

    private static function part(string $currency): int
    {
        return in_array($currency, self::WHOLE, true) ? 1 : 100;
    }

    private function ask(string $token, string $how, string $path, array $with): array
    {
        try {
            /** @var Response $r */
            $r = Http::baseUrl(rtrim((string) config('services.meta_ads.url'), '/').'/'.config('services.meta_ads.api_version'))
                ->withToken($token)->acceptJson()->timeout(25)->connectTimeout(5)->asForm()->{$how}($path, $with);
        } catch (ConnectionException) {
            throw new Refused('Meta could not be reached. Try again in a minute.');
        }
        if ($r->successful()) {
            return (array) $r->json();
        }
        $code = (int) $r->json('error.code');
        throw new Refused(match (true) {
            $code === 190 => 'Meta refused the token. It may have run out: make a new one.',
            in_array($code, [10, 200, 294], true) || ($code >= 200 && $code < 300) => 'The token may not do this. Give it the ad account, and the right permission.',
            in_array($code, [4, 17, 32, 613], true) || $code >= 80000 && $code < 80015 => 'Meta asks us to wait a while. Try again later.',
            $code === 100 && $how === 'get' => 'Meta doesn\'t know this ad account number, or the token can\'t see it.',
            default => 'Meta said no'.(($why = trim((string) ($r->json('error.error_user_msg') ?? $r->json('error.message')))) !== '' ? ': '.mb_substr($why, 0, 200) : '.'),
        });
    }
}
