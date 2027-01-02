<?php

declare(strict_types=1);

namespace App\Support;

/**
 * How good a lead a shop is, out of 100, from its courier fit and its public posts:
 *
 *   fit 40 (LeadFit's own score), videos 25 (how many usually watch 13, how many react 12),
 *   posting now 15, delivery trouble Packrs could fix 20.
 *
 * What wasn't read gets a low middle mark and `known` says how much was. A shop silent for
 * 90 days stays at 40 at most. The steps are a start: change them once calls show who says yes.
 */
final class ShopMarks
{
    public const BEST = 70;

    public const GOOD = 50;

    public const SILENT_DAYS = 90;

    public const MOST_SILENT = 40;

    /**
     * One page's numbers from its last posts.
     *
     * @param list<array{url:string, at:?string, likes:?int, comments:?int, views:?int}> $posts newest first
     * @return array{usual_views:?int, usual_likes:?int, usual_comments:?int, react:?float, last_post_at:?string, posts_30:int}
     */
    public static function summary(array $posts, ?int $followers, int $now): array
    {
        $times = array_filter(array_map(fn ($p) => $p['at'] ? strtotime($p['at']) : false, $posts));
        $views = self::middle(array_column($posts, 'views'));
        $likes = self::middle(array_column($posts, 'likes'));
        $comments = self::middle(array_column($posts, 'comments'));
        // Hidden likes are not zero likes.
        $touched = $likes === null ? null : $likes + ($comments ?? 0);

        return [
            'usual_views' => $views, 'usual_likes' => $likes, 'usual_comments' => $comments,
            'react' => $touched === null ? null : ($views ? round($touched / $views * 100, 2) : ($followers ? round($touched / $followers * 100, 2) : null)),
            'last_post_at' => $times ? gmdate('Y-m-d H:i:s', max($times)) : null,
            'posts_30' => count(array_filter($times, fn ($t) => $t >= $now - 30 * 86400)),
        ];
    }

    /**
     * @param list<array{usual_views:?int, usual_likes:?int, react:?float, last_post_at:?string, problems:array<string,int>, asks:array<string,int>, comments_read:?int}> $pages
     * @return array{score:int, band:string, facts:array<string,mixed>}
     */
    public static function of(?int $fit, array $pages, bool $phone, int $now): array
    {
        $problems = $asks = [];
        $read = null;
        foreach ($pages as $p) {
            foreach ($p['problems'] as $k => $n) {
                $problems[$k] = ($problems[$k] ?? 0) + $n;
            }
            foreach ($p['asks'] as $k => $n) {
                $asks[$k] = ($asks[$k] ?? 0) + $n;
            }
            $read = $p['comments_read'] === null ? $read : ($read ?? 0) + $p['comments_read'];
        }
        arsort($problems);
        arsort($asks);
        $last = array_filter(array_map(fn ($p) => $p['last_post_at'] ? strtotime($p['last_post_at'].' UTC') : null, $pages));
        $days = $last ? max(0, intdiv($now - max($last), 86400)) : null;

        $points = [
            'fit' => (int) round(($fit ?? 40) * 0.4),
            'videos' => $pages ? max(array_map(fn ($p) => self::watched($p) + self::react($p), $pages)) : 8,
            'posting' => match (true) {
                $days === null => 5, $days <= 7 => 15, $days <= 14 => 12, $days <= 30 => 8, $days <= self::SILENT_DAYS => 3, default => 0,
            },
            'trouble' => self::trouble(array_sum($problems), array_sum($asks), $read),
        ];
        $score = array_sum($points);
        $silent = $days !== null && $days > self::SILENT_DAYS;
        if ($silent) {
            $score = min($score, self::MOST_SILENT);
        }

        return ['score' => $score, 'band' => self::band($score), 'facts' => [
            'points' => $points, 'problems' => $problems, 'asks' => $asks, 'comments_read' => $read, 'days_since_post' => $days, 'silent' => $silent,
            'known' => (int) ($fit !== null) + (int) ($pages !== []) + (int) ($read !== null) + (int) $phone,
        ]];
    }

    public static function band(int $score): string
    {
        return $score >= self::BEST ? 'best' : ($score >= self::GOOD ? 'good' : 'later');
    }

    /** Views where the page shows them, likes where it doesn't. */
    private static function watched(array $p): int
    {
        return match (true) {
            $p['usual_views'] !== null => self::step($p['usual_views'], [50000 => 13, 10000 => 11, 3000 => 8, 500 => 5, 1 => 2]),
            $p['usual_likes'] !== null => self::step($p['usual_likes'], [2000 => 13, 500 => 11, 150 => 8, 30 => 5, 1 => 2]),
            default => 4,
        };
    }

    private static function react(array $p): int
    {
        return match (true) {
            $p['react'] === null => 4,
            $p['usual_views'] !== null => self::step($p['react'], [6 => 12, 3 => 9, 1 => 5, 0 => 2]),
            // Out of followers, not views: far fewer.
            default => self::step($p['react'] * 10, [30 => 12, 10 => 9, 3 => 5, 0 => 2]),
        };
    }

    private static function trouble(int $problems, int $asks, ?int $read): int
    {
        return match (true) {
            $problems >= 6 => 20, $problems >= 3 => 15, $problems >= 1 => 10,
            $asks >= 3 => 8, $asks >= 1 => 6,
            $read === null => 5,
            default => 3,
        };
    }

    /** @param array<int,int> $steps from the highest down */
    private static function step(int|float $n, array $steps): int
    {
        foreach ($steps as $from => $points) {
            if ($n >= $from) {
                return $points;
            }
        }

        return 0;
    }

    private static function middle(array $numbers): ?int
    {
        $n = array_values(array_filter($numbers, fn ($x) => $x !== null));
        if ($n === []) {
            return null;
        }
        sort($n);
        $half = intdiv(count($n), 2);

        return (int) round(count($n) % 2 ? $n[$half] : ($n[$half - 1] + $n[$half]) / 2);
    }
}
