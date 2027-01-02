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

    private const KEPT_ADS = 'meta-ads:single-ads';

    /** Pages of a long list that are read, 200 lines each. */
    private const MOST_PAGES = 5;

    /** Meta counts budgets in hundredths, except in these. */
    private const WHOLE = ['CLP', 'COP', 'CRC', 'HUF', 'IDR', 'ISK', 'JPY', 'KRW', 'PYG', 'TWD', 'VND'];

    /** What Meta calls what an ad brought, and which of the names goes first. */
    private const BROUGHT = [
        'leads' => ['lead', 'onsite_conversion.lead_grouped', 'leadgen.other'],
        'chats' => ['onsite_conversion.messaging_conversation_started_7d'],
        'link_clicks' => ['link_click'],
    ];

    /** The same for the check of single ads, by what an ad aims for. */
    private const RESULTS = [
        'chats' => self::BROUGHT['chats'], 'leads' => self::BROUGHT['leads'],
        'calls' => ['click_to_call_native_call_placed', 'click_to_call_call_confirm'],
        'site' => ['omni_purchase', 'purchase', 'offsite_conversion.fb_pixel_purchase', 'lead', 'complete_registration'],
    ];

    /** What Meta is told to look for, and what the ad aims for. What isn't here is a reaction. */
    private const AIMS = [
        'CONVERSATIONS' => 'chats', 'MESSAGING_PURCHASE_CONVERSION' => 'chats', 'MESSAGING_DEEP_CONVERSATION_AND_FOLLOW' => 'chats', 'MESSAGING_APPOINTMENT_CONVERSION' => 'chats',
        'LEAD_GENERATION' => 'leads', 'QUALITY_LEAD' => 'leads', 'QUALITY_CALL' => 'calls', 'MEANINGFUL_CALL_ATTEMPT' => 'calls', 'OFFSITE_CONVERSIONS' => 'site', 'VALUE' => 'site',
        'LINK_CLICKS' => 'clicks', 'LANDING_PAGE_VIEWS' => 'clicks', 'REACH' => 'seen', 'IMPRESSIONS' => 'seen', 'THRUPLAY' => 'seen', 'AD_RECALL_LIFT' => 'seen',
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

    /**
     * Every ad that spent in the last 28 days, with its last 7, for AdCheck. Reads only.
     *
     * @return array{currency:string, account:string, from:?string, to:?string, week_from:?string, week_to:?string, read_at:string, ads:list<array>}
     */
    public function ads(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::KEPT_ADS);
        }

        return Cache::remember(self::KEPT_ADS, now()->addMinutes(self::KEPT_MINUTES * 3), function () {
            [$token, $id] = $this->mine();
            $account = $this->account($token, $id);
            $act = 'act_'.self::digits($id);
            $numbers = $days = [];
            foreach (['last_28d' => 'long', 'last_7d' => 'week'] as $when => $part) {
                foreach ($this->all($token, "{$act}/insights", ['level' => 'ad', 'fields' => 'ad_id,ad_name,adset_name,campaign_name,spend,impressions,reach,inline_link_clicks,actions', 'date_preset' => $when]) as $row) {
                    $days[$part] ??= [$row['date_start'] ?? null, $row['date_stop'] ?? null];
                    $numbers[$row['ad_id'] ?? ''][$part] = ['row' => $row, 'n' => ['spend' => (float) ($row['spend'] ?? 0), 'seen' => (int) ($row['impressions'] ?? 0), 'reach' => (int) ($row['reach'] ?? 0), 'clicks' => (int) ($row['inline_link_clicks'] ?? 0)] + $this->brought($row['actions'] ?? [], self::RESULTS)];
                }
            }
            $about = array_column($this->all($token, "{$act}/ads", ['fields' => 'id,effective_status,adset{optimization_goal,destination_type,learning_stage_info}']), null, 'id');
            $ads = [];
            foreach ($numbers as $ad => $parts) {
                if (! isset($parts['long'])) {
                    continue;
                }
                $row = $parts['long']['row'];
                $set = $about[$ad]['adset'] ?? [];
                $learning = $set['learning_stage_info']['status'] ?? null;
                $ads[] = ['id' => (string) $ad, 'name' => (string) ($row['ad_name'] ?? ''), 'campaign' => (string) ($row['campaign_name'] ?? ''), 'set' => (string) ($row['adset_name'] ?? ''),
                    // An ad that was deleted since isn't in the list any more.
                    'on' => in_array($about[$ad]['effective_status'] ?? '', ['ACTIVE', 'WITH_ISSUES', 'IN_PROCESS', 'PENDING_REVIEW'], true),
                    'aim' => self::aimOf((string) ($set['optimization_goal'] ?? ''), (string) ($set['destination_type'] ?? '')), 'learning' => ['FAIL' => 'limited', 'LEARNING' => 'learning'][$learning] ?? null,
                    'long' => $parts['long']['n'], 'week' => $parts['week']['n'] ?? array_fill_keys(array_keys($parts['long']['n']), 0)];
            }

            return ['currency' => $account['currency'], 'account' => $account['name'], 'from' => $days['long'][0] ?? null, 'to' => $days['long'][1] ?? null,
                'week_from' => $days['week'][0] ?? null, 'week_to' => $days['week'][1] ?? null, 'read_at' => now()->toIso8601String(), 'ads' => $ads];
        });
    }

    /** An ad that opens a chat aims for chats, also when Meta only looks for people who tap. */
    private static function aimOf(string $goal, string $to): string
    {
        $aim = self::AIMS[$goal] ?? ($goal === '' ? 'unknown' : 'other');

        return in_array($aim, ['clicks', 'other', 'unknown'], true) && preg_match('/MESSENGER|WHATSAPP|INSTAGRAM_DIRECT/', $to) ? 'chats' : $aim;
    }

    /** A list that Meta gives in pages. */
    private function all(string $token, string $path, array $with): array
    {
        $rows = [];
        $after = null;
        for ($page = 0; $page < self::MOST_PAGES; $page++) {
            $got = $this->ask($token, 'get', $path, array_filter(['limit' => 200, 'after' => $after] + $with));
            array_push($rows, ...($got['data'] ?? []));
            $after = isset($got['paging']['next']) ? ($got['paging']['cursors']['after'] ?? null) : null;
            if ($after === null) {
                break;
            }
        }

        return $rows;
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

    private function brought(array $actions, array $kinds = self::BROUGHT): array
    {
        $by = array_column($actions, 'value', 'action_type');

        return array_map(fn (array $names) => (int) (collect($names)->map(fn ($n) => $by[$n] ?? null)->first(fn ($v) => $v !== null) ?? 0), $kinds);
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
