<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Reads what the ads spent and brought, and says which waste money, which are
 * getting tired and what to fix first. It changes no ad.
 *
 * An ad is judged against the most the admin would pay for one result, or else
 * against what the account's other ads with the same aim pay. An ad that could
 * still be unlucky is left alone: it needs the money of three results, and has
 * to bring so few that chance explains it one time in twenty.
 *
 * The ideas of comparing 7 days with 28, of judging waste by spend without a
 * result and of trusting no fixed market price come from claude-ads by Daniel
 * Agrici (MIT, docs/claude-ads-LICENSE.txt). The sums here are our own.
 */
final class AdCheck
{
    /** What an ad asks people to do: [one, many] of what it brings. */
    public const AIMS = [
        'chats' => ['chat', 'chats'], 'leads' => ['lead', 'leads'], 'calls' => ['call', 'calls'], 'site' => ['result on the website', 'results on the website'],
        'clicks' => ['click', 'clicks'], 'seen' => ['view', 'views'], 'other' => ['reaction', 'reactions'], 'unknown' => ['result', 'results'],
    ];

    /** These can bring a customer, so what one costs matters. */
    public const JUDGED = ['chats', 'leads', 'calls', 'site'];

    /** The money of this many results has to be spent before an ad is judged. */
    public const ENOUGH = 3;

    /** Times dearer than the other ads before it counts as waste. */
    private const DEARER = 1.3;

    /** Times the same person saw it, on average: in 7 days, and in the whole time. */
    public const OFTEN_WEEK = 2.0;

    public const OFTEN_LONG = 3.0;

    private const VERY_OFTEN = 3.0;

    /** Views needed on both sides before a week is compared with the weeks before. */
    private const VIEWS = 1000;

    /**
     * @param list<array{id:string, name:string, campaign:string, set:string, on:?bool, aim:string, learning:?string, long:array, week:?array}> $ads
     *        long and week: spend, seen, reach, clicks, chats, leads, calls, site. null where it isn't known.
     * @param array<string,float> $most the most for one result, by aim
     */
    public static function of(array $ads, array $most, string $currency): array
    {
        $money = fn (float $n): string => self::money($n, $currency);
        $ads = array_values(array_filter($ads, fn ($a) => ($a['long']['spend'] ?? 0) > 0));
        $spent = (float) array_sum(array_map(fn ($a) => $a['long']['spend'], $ads));
        $out = [];
        foreach ($ads as $i => $ad) {
            $others = array_filter($ads, fn ($o, $j) => $j !== $i && $o['aim'] === $ad['aim'], ARRAY_FILTER_USE_BOTH);
            $out[] = self::one($ad, $others, $most, $money);
        }
        usort($out, fn ($a, $b) => $b['spend'] <=> $a['spend']);

        $aims = [];
        foreach (array_keys(self::AIMS) as $aim) {
            $mine = array_filter($out, fn ($a) => $a['aim'] === $aim);
            if ($mine === []) {
                continue;
            }
            $sum = (float) array_sum(array_column($mine, 'spend'));
            $got = in_array($aim, ['seen', 'other', 'unknown'], true) ? null : self::total($mine, 'got');
            $aims[] = ['aim' => $aim, 'spend' => round($sum, 2), 'share' => $spent > 0 ? (int) round($sum / $spent * 100) : 0, 'got' => $got, 'each' => $got ? round($sum / $got, 2) : null, 'most' => $most[$aim] ?? null, 'ads' => count($mine)];
        }
        usort($aims, fn ($a, $b) => $b['spend'] <=> $a['spend']);
        $waste = (float) array_sum(array_column($out, 'waste'));
        $running = array_filter($out, fn ($a) => $a['on'] !== false);

        return [
            'currency' => $currency, 'spent' => round($spent, 2), 'waste' => round($waste, 2), 'waste_running' => round((float) array_sum(array_column($running, 'waste')), 2),
            'tired' => count(array_filter($running, fn ($a) => $a['mark'] === 'tired')), 'unjudged' => round((float) array_sum(array_column(array_filter($out, fn ($a) => in_array($a['mark'], ['early', 'unset'], true)), 'spend')), 2),
            'aims' => $aims, 'fixes' => [...self::adFixes($running, $money), ...self::wider($out, $running, $aims, $spent, $money)], 'ads' => $out,
            'compared' => array_filter($out, fn ($a) => $a['compared']) !== [],
        ];
    }

    /** One ad: what it cost a result, what that is held against, and its mark. */
    private static function one(array $ad, array $others, array $most, \Closure $money): array
    {
        $n = $ad['long'];
        $aim = $ad['aim'];
        [$one, $many] = self::AIMS[$aim];
        $got = self::got($ad, $n);
        $judged = in_array($aim, self::JUDGED, true) && $got !== null;
        $of = isset($most[$aim]) ? 'yours' : 'others';
        $yard = $judged ? ($most[$aim] ?? self::usual($others)) : null;
        $waste = 0.0;
        $why = [];
        $mark = match (true) {
            $aim === 'unknown' => 'unknown', ! $judged => 'not judged',
            // The others brought too little to hold it against. Then this one is what they are held against.
            $yard === null => $got >= 5 && $others !== [] ? 'good' : 'unset',
            $n['spend'] / $yard < self::ENOUGH => 'early', default => 'good',
        };
        if ($mark === 'good' && $yard !== null && self::lacks($n['spend'] / $yard, $got) && ($of === 'yours' || $n['spend'] >= self::DEARER * $got * $yard)) {
            $mark = $got === 0 ? 'nothing' : 'dear';
            $waste = $n['spend'] - $got * $yard;
            $held = $of === 'yours' ? "You set {$money($yard)} as the most for one {$one}." : "Your other ads pay about {$money($yard)} for one {$one}.";
            $why[] = $got === 0 ? "{$money($n['spend'])} spent and no {$one}. {$held}" : "{$money($n['spend'] / $got)} for one {$one}. {$held}";
        }

        $week = self::week($ad, $one, $money);
        $silent = $aim === 'chats' && $got !== null ? self::silent($n, $got, $others) : null;
        if ($ad['on'] !== false) {
            if ($week['mark'] !== null) {
                $mark = in_array($mark, ['nothing', 'dear'], true) ? $mark : $week['mark'];
                array_push($why, ...$week['why']);
            }
            if ($silent !== null) {
                $mark = in_array($mark, ['good', 'early', 'unset'], true) ? 'silent' : $mark;
                $why[] = $silent;
            }
        }

        return [
            'id' => $ad['id'], 'name' => $ad['name'], 'campaign' => $ad['campaign'], 'set' => $ad['set'], 'on' => $ad['on'], 'aim' => $aim, 'learning' => $ad['learning'],
            'spend' => round($n['spend'], 2), 'got' => $got, 'each' => $got ? round($n['spend'] / $got, 2) : null, 'yard' => $yard === null ? null : round($yard, 2), 'yard_of' => $yard === null ? null : $of,
            'week_spend' => isset($ad['week']) ? round($ad['week']['spend'], 2) : null, 'often' => $week['often'], 'click_rate' => ($n['seen'] ?? 0) > 0 && $n['clicks'] !== null ? round($n['clicks'] / $n['seen'] * 100, 2) : null,
            'compared' => $week['compared'], 'mark' => $mark, 'waste' => round($waste, 2), 'why' => $why, 'silent' => $silent !== null,
        ];
    }

    /** The last 7 days beside the weeks before them. */
    private static function week(array $ad, string $one, \Closure $money): array
    {
        $none = ['mark' => null, 'why' => [], 'often' => null, 'compared' => false];
        $w = $ad['week'] ?? null;
        $l = $ad['long'];
        if ($w === null) {
            return $none;
        }
        $perWeek = ($w['reach'] ?? 0) > 0 ? ($w['seen'] ?? 0) / $w['reach'] : null;
        $perLong = ($l['reach'] ?? 0) > 0 ? ($l['seen'] ?? 0) / $l['reach'] : null;
        $none['often'] = $perWeek === null ? null : round($perWeek, 1);
        $before = [];
        foreach (['spend', 'seen', 'clicks', $ad['aim']] as $k) {
            $before[$k] = isset($w[$k], $l[$k]) ? max(0, $l[$k] - $w[$k]) : null;
        }
        if (($w['seen'] ?? 0) < self::VIEWS || ($before['seen'] ?? 0) < self::VIEWS) {
            return $none;
        }
        $none['compared'] = true;
        $why = [];
        if (($before['clicks'] ?? 0) > 0 && $w['clicks'] !== null) {
            $hoped = $w['seen'] * $before['clicks'] / $before['seen'];
            $drop = 1 - $w['clicks'] / $hoped;
            if ($drop >= 0.2 && self::lacks($hoped, $w['clicks'])) {
                $why[] = round($drop * 100).'% fewer people tap it than in the weeks before.';
            }
        }
        $was = $before[$ad['aim']] ?? null;
        $now = $w[$ad['aim']] ?? null;
        if (in_array($ad['aim'], self::JUDGED, true) && $was >= 5 && $before['spend'] > 0 && $now !== null) {
            $price = $before['spend'] / $was;
            $hoped = $w['spend'] / $price;
            if ($now * 1.25 <= $hoped && self::lacks($hoped, $now)) {
                $why[] = $now === 0 ? "No {$one} in the last 7 days. One cost {$money($price)} before." : "One {$one} went from {$money($price)} to {$money($w['spend'] / $now)}.";
            }
        }
        $often = ($perWeek !== null && $perWeek >= self::OFTEN_WEEK) || ($perLong !== null && $perLong >= self::OFTEN_LONG);
        $times = $perWeek === null ? '' : 'The same person saw it '.number_format($perWeek, 1).' times in 7 days.';
        if ($why !== []) {
            return ['mark' => $often ? 'tired' : 'slipping', 'why' => $often ? [...$why, $times ?: 'The same people see it again and again.'] : $why] + $none;
        }

        return $perWeek !== null && $perWeek >= self::VERY_OFTEN ? ['mark' => 'often', 'why' => [$times.' It still works.']] + $none : $none;
    }

    /** Many tap a message ad and few write. Held against the other message ads. */
    private static function silent(array $n, int $got, array $others): ?string
    {
        $clicks = self::sum($others, 'clicks');
        $chats = self::sum($others, 'chats');
        if (! $clicks || $chats < 5 || ! $n['clicks']) {
            return null;
        }
        $usual = min(1, $chats / $clicks);
        $mine = $got / $n['clicks'];

        return $mine <= $usual / 2 && self::lacks($n['clicks'] * $usual, $got)
            ? 'Of 100 people who tap it, '.(round($mine * 100) ?: 'none').' write. In your other ads '.round($usual * 100).' do.' : null;
    }

    /** What to do about each running ad, the most money first. */
    private static function adFixes(array $running, \Closure $money): array
    {
        $do = [
            'nothing' => ['Stop or change', 'Pause it. Before it runs again, change the picture or the first line.'],
            'dear' => ['Too expensive', 'Move its money to the ad that brings them cheapest, or change one thing and test it.'],
            'tired' => ['Getting tired', 'Give it a new picture or video and a new first line. Keep the offer.'],
            'slipping' => ['Getting weaker', 'Not because people saw it too often. Look at who it is shown to and at the offer before the picture.'],
            'silent' => ['People tap but don\'t write', 'Make writing easy: a ready first message they only have to send, and the price in the ad.'],
            'often' => ['Seen very often', 'Get the next picture or video ready now.'],
        ];
        $rank = array_flip(array_keys($do));
        $todo = array_filter($running, fn ($a) => isset($do[$a['mark']]));
        // Wasted money first, by how much. Then the tired ones, by what they spend now.
        usort($todo, fn ($a, $b) => [$b['waste'], $rank[$a['mark']] >= 4, $b['week_spend'] ?? $b['spend']] <=> [$a['waste'], $rank[$b['mark']] >= 4, $a['week_spend'] ?? $a['spend']]);

        return array_map(fn ($a) => [
            'kind' => $a['mark'], 'title' => $do[$a['mark']][0], 'ad' => $a['name'], 'id' => $a['id'], 'why' => implode(' ', $a['why']),
            'do' => $a['silent'] && in_array($a['mark'], ['nothing', 'dear'], true) ? 'Pause it, or make writing easy: a ready first message they only have to send, and the price in the ad.' : $do[$a['mark']][1],
            'waste' => $a['waste'],
        ], array_values($todo));
    }

    /** What is wrong over more than one ad. */
    private static function wider(array $all, array $running, array $aims, float $spent, \Closure $money): array
    {
        $fixes = [];
        $say = function (string $kind, string $title, string $why, string $do) use (&$fixes) {
            $fixes[] = ['kind' => $kind, 'title' => $title, 'ad' => null, 'id' => null, 'why' => $why, 'do' => $do, 'waste' => 0.0];
        };
        $away = array_filter($aims, fn ($a) => in_array($a['aim'], ['clicks', 'seen', 'other'], true));
        $sum = (float) array_sum(array_column($away, 'spend'));
        if ($spent > 0 && $sum / $spent >= 0.2) {
            $say('aim', 'Money that asks for no chat or call', "{$money($sum)}, ".round($sum / $spent * 100).'% of it, went on ads that aim at taps, views or reactions. Meta then shows them to people who tap, not to people who write.', 'If shops should write or call, make the next ad with Messages, Leads or Calls as its aim.');
        }
        $stuck = array_unique(array_map(fn ($a) => $a['campaign'].' > '.$a['set'], array_filter($running, fn ($a) => $a['learning'] === 'limited')));
        if ($stuck !== []) {
            $say('learning', count($stuck) === 1 ? 'An ad set gets too few results to learn' : count($stuck).' ad sets get too few results to learn', implode(', ', array_slice($stuck, 0, 4)).(count($stuck) > 4 ? ' and others' : '').'. Meta calls this "learning limited".', count($stuck) === 1 ? 'Widen who sees it, or join it with another ad set.' : 'Join the small ones, so that one ad set gets all the results.');
        }
        $spend = array_map(fn ($a) => $a['week_spend'] ?? $a['spend'], $running);
        $now = (float) array_sum($spend);
        if (count(array_filter($spend)) === 1) {
            $say('one', 'Only one ad is running', 'When it gets tired, nothing else brings '.self::AIMS[$running[array_key_first(array_filter($spend))]['aim']][1].'.', 'Have a second idea ready: another picture and another first line, not another colour.');
        } elseif ($now > 0 && count($running) > 2 && max($spend) / $now >= 0.7) {
            $top = $running[array_search(max($spend), $spend, true)];
            $say('one', 'One ad carries nearly everything', "\"{$top['name']}\" takes ".round(max($spend) / $now * 100).'% of the money.', 'Have a second idea ready: another picture and another first line, not another colour.');
        }

        return $fixes;
    }

    /** What the other ads with this aim pay for one result, when they have brought enough to say. */
    private static function usual(array $others): ?float
    {
        $known = array_filter($others, fn ($o) => self::got($o, $o['long']) !== null);
        $got = (int) array_sum(array_map(fn ($o) => self::got($o, $o['long']), $known));

        return $got >= 5 ? array_sum(array_map(fn ($o) => $o['long']['spend'], $known)) / $got : null;
    }

    private static function got(array $ad, array $n): ?int
    {
        return isset($n[$ad['aim']]) ? (int) $n[$ad['aim']] : null;
    }

    /** So few that luck alone would do it one time in twenty at most. */
    public static function lacks(float $hoped, int $got): bool
    {
        return $hoped >= self::ENOUGH && ($hoped - $got) / sqrt($hoped) >= 1.64;
    }

    private static function sum(array $ads, string $key): int
    {
        return (int) array_sum(array_map(fn ($a) => $a['long'][$key] ?? 0, $ads));
    }

    /** null when any of them doesn't know: a part would look like the whole. */
    private static function total(array $rows, string $key): ?int
    {
        $all = array_column($rows, $key);

        return in_array(null, $all, true) ? null : (int) array_sum($all);
    }

    /** Rs 1,23,456, and $ 12.50 for what is small. */
    public static function money(float $n, string $currency): string
    {
        $whole = $n >= 100 || $currency === 'NPR' ? number_format($n, 0, '.', '') : number_format($n, 2, '.', '');
        [$big, $small] = explode('.', $whole) + [1 => null];
        $big = $currency === 'NPR' ? preg_replace('/(\d)(?=(\d\d)+\d$)/', '$1,', $big) : number_format((float) $big);

        return ($currency === 'NPR' ? 'Rs' : $currency).' '.$big.($small === null ? '' : ".{$small}");
    }
}
