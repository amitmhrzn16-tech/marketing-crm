<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Refused;

/**
 * The table a person exports from Meta Ads Manager, as the rows AdCheck takes.
 * The ads' names are text and never more than that.
 */
final class AdFile
{
    public const MOST_ROWS = 5000;

    /** A file of this many days or fewer is the last week, beside a longer one. */
    private const WEEK = 10;

    /** What Meta's "Result indicator" says, and what the ad aims for. The first that fits. */
    private const SAYS = ['messaging' => 'chats', 'call' => 'calls', 'lead' => 'leads', 'purchase' => 'site', 'offsite_conversion' => 'site', 'complete_registration' => 'site', 'link_click' => 'clicks', 'landing_page' => 'clicks', 'reach' => 'seen', 'impression' => 'seen', 'video' => 'seen', 'thruplay' => 'seen', 'recall' => 'seen'];

    private const COUNTS = [
        'chats' => ['messaging conversations started', 'messaging conversations started (7-day)', 'new messaging conversations'],
        'leads' => ['leads', 'meta leads', 'leads (form)', 'on-facebook leads'],
        'calls' => ['calls placed', 'messenger calls placed', 'estimated call confirmation clicks', 'call confirmation clicks'],
        'site' => ['purchases', 'website purchases'],
    ];

    /**
     * One or two files: a longer one, and its last 7 days.
     *
     * @param list<list<list<mixed>>> $tables each a table of cells
     * @return array{currency:string, from:?string, to:?string, week_from:?string, week_to:?string, ads:list<array>}
     */
    public static function read(array $tables): array
    {
        $files = array_map(self::table(...), $tables);
        usort($files, fn ($a, $b) => ($b['days'] ?? 99) <=> ($a['days'] ?? 99));
        [$long, $week] = [$files[0], $files[1] ?? null];
        if ($week !== null) {
            if ($week['currency'] !== $long['currency']) {
                throw new Refused('The two files are in different currencies.');
            }
            if ($week['days'] === null || $long['days'] === null || $week['days'] > self::WEEK || $long['days'] < $week['days'] + 7 || $week['to'] !== $long['to']) {
                throw new Refused('Two files need to end on the same day: one for the last 28 days and one for the last 7 days.');
            }
        }
        $ads = [];
        foreach ($long['ads'] as $key => $ad) {
            $ads[] = $ad + ['week' => $week === null ? null : ($week['ads'][$key]['long'] ?? ['spend' => 0.0, 'seen' => 0, 'reach' => 0, 'clicks' => 0, 'chats' => 0, 'leads' => 0, 'calls' => 0, 'site' => 0])];
        }

        return ['currency' => $long['currency'], 'from' => $long['from'], 'to' => $long['to'], 'week_from' => $week['from'] ?? null, 'week_to' => $week['to'] ?? null, 'ads' => $ads];
    }

    private static function table(array $rows): array
    {
        $at = null;
        foreach (array_slice($rows, 0, 15, true) as $i => $row) {
            $head = array_map(fn ($c) => mb_strtolower(trim((string) $c, " \t\n\r\0\x0B\u{FEFF}\u{A0}")), $row);
            $paid = array_values(array_filter($head, fn ($h) => str_starts_with($h, 'amount spent')))[0] ?? null;
            if ($paid !== null) {
                $at = $i;
                break;
            }
        }
        if ($at === null) {
            throw new Refused('No column "Amount spent" in this file. Export the table from Meta Ads Manager, with its language set to English.');
        }
        if (! in_array('ad name', $head, true)) {
            throw new Refused('This file has no single ads in it. In Ads Manager open the tab "Ads", then export again.');
        }
        $col = array_flip(array_filter($head));
        $currency = preg_match('/\(([a-z]{3})\)/', $paid, $m) ? strtoupper($m[1]) : null;
        [$ads, $from, $to] = [[], [], []];
        foreach (array_slice($rows, $at + 1, self::MOST_ROWS) as $row) {
            $cell = fn (string ...$names): string => trim((string) ($row[$col[array_values(array_filter($names, fn ($n) => isset($col[$n])))[0] ?? ''] ?? -1] ?? ''));
            $name = $cell('ad name');
            // The line with the totals has no ad in it.
            if ($name === '') {
                continue;
            }
            $currency ??= preg_match('/^[a-z]{3}$/i', $cell('currency')) ? strtoupper($cell('currency')) : null;
            $set = $cell('ad set name');
            $campaign = $cell('campaign name');
            $n = ['spend' => self::number($cell($paid)) ?? 0.0, 'seen' => self::whole($cell('impressions')), 'reach' => self::whole($cell('reach')), 'clicks' => isset($col['link clicks']) ? (self::whole($cell('link clicks')) ?? 0) : null];
            foreach (self::COUNTS as $what => $names) {
                $has = array_intersect($names, array_keys($col)) !== [];
                $n[$what] = $has ? (self::whole($cell(...$names)) ?? 0) : null;
            }
            $says = mb_strtolower($cell('result indicator', 'result type'));
            $aim = self::aim($says);
            if ($aim !== null && array_key_exists($aim, $n) && $n[$aim] === null) {
                $n[$aim] = self::whole($cell('results')) ?? 0;
            }
            $state = mb_strtolower($cell('ad delivery', 'delivery', 'ad set delivery'));
            $from[] = self::day($cell('reporting starts'));
            $to[] = self::day($cell('reporting ends'));
            $id = preg_match('/^\d{8,25}$/', $cell('ad id')) ? $cell('ad id') : '';
            $key = $id ?: mb_strtolower("{$campaign}|{$set}|{$name}");
            if (isset($ads[$key])) {
                // Split by day or place: the sums add up, the number of people doesn't.
                $so_far = $ads[$key]['long'];
                foreach ($n as $k => $v) {
                    $ads[$key]['long'][$k] = $k === 'reach' || ($v === null && $so_far[$k] === null) ? null : $so_far[$k] + $v;
                }
                $ads[$key]['aim'] ??= $aim;

                continue;
            }
            $ads[$key] = ['id' => $id ?: substr(sha1($key), 0, 16), 'name' => mb_substr($name, 0, 200), 'campaign' => mb_substr($campaign, 0, 200), 'set' => mb_substr($set, 0, 200),
                'on' => $state === '' ? null : str_starts_with($state, 'active') || str_contains($state, 'learning'), 'aim' => $aim, 'learning' => str_contains($state, 'learning limited') ? 'limited' : (str_contains($state, 'learning') ? 'learning' : null), 'long' => $n];
        }
        if ($ads === []) {
            throw new Refused('No ad in this file.');
        }
        $ads = self::aims($ads);
        $from = ($days = array_filter($from)) === [] ? null : min($days);
        $to = ($days = array_filter($to)) === [] ? null : max($days);

        return ['ads' => $ads, 'currency' => $currency ?? throw new Refused('The file doesn\'t say its currency. Keep the column "Amount spent" with the currency in its name.'), 'from' => $from, 'to' => $to,
            'days' => $from && $to ? (int) ((strtotime($to) - strtotime($from)) / 86400) + 1 : null];
    }

    /**
     * An ad that brought nothing has an empty "Result indicator": exactly the ads
     * that matter here. Its aim is that of its ad set, or its campaign, or of all.
     */
    private static function aims(array $ads): array
    {
        $known = array_filter($ads, fn ($a) => $a['aim'] !== null);
        $only = fn (array $of): ?string => count($u = array_unique(array_column($of, 'aim'))) === 1 ? reset($u) : null;
        foreach ($ads as &$ad) {
            $ad['aim'] ??= $only(array_filter($known, fn ($o) => $ad['set'] !== '' && $o['set'] === $ad['set'] && $o['campaign'] === $ad['campaign']))
                ?? $only(array_filter($known, fn ($o) => $o['campaign'] === $ad['campaign']))
                ?? array_key_first(array_filter(array_intersect_key($ad['long'], self::COUNTS)))
                ?? $only($known) ?? 'unknown';
            // Known from its neighbours, so what it brought is nothing, and not "we can't tell".
            if (array_key_exists($ad['aim'], self::COUNTS)) {
                $ad['long'][$ad['aim']] ??= 0;
            }
        }

        return $ads;
    }

    private static function aim(string $says): ?string
    {
        foreach (self::SAYS as $part => $aim) {
            if (str_contains($says, $part)) {
                return $aim;
            }
        }

        return $says === '' ? null : 'other';
    }

    private static function day(string $v): ?string
    {
        return preg_match('/^\d{4}-\d\d-\d\d/', $v, $m) ? $m[0] : null;
    }

    private static function whole(string $v): ?int
    {
        $n = self::number($v);

        return $n === null ? null : (int) round($n);
    }

    /** 1,234.50 and 1.234,50 and 1,23,456. null for an empty cell or a dash. */
    public static function number(string $v): ?float
    {
        $v = (string) preg_replace('/[^\d.,-]/u', '', $v);
        if (! preg_match('/\d/', $v)) {
            return null;
        }
        $comma = strrpos($v, ',');
        $dot = strrpos($v, '.');
        if ($comma !== false && ($dot !== false ? $comma > $dot : ! preg_match('/^-?\d{1,3}(,\d{2,3})*,\d{3}$/', $v))) {
            $v = str_replace(',', '.', str_replace('.', '', $v));
        }

        return (float) str_replace(',', '', $v);
    }

    /** A CSV as Ads Manager or Excel saves it: any of its marks between cells, with or without its first hidden letters. */
    public static function csv(string $text): array
    {
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-16');
        }
        $text = str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text;
        $line = strtok($text, "\n") ?: '';
        $by = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($by);
        $in = fopen('php://temp', 'r+');
        fwrite($in, $text);
        rewind($in);
        $rows = [];
        while (count($rows) < self::MOST_ROWS + 20 && ($row = fgetcsv($in, null, (string) array_key_first($by), '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($in);

        return $rows;
    }
}
