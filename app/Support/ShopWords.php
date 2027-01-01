<?php

declare(strict_types=1);

namespace App\Support;

/** One line on why a shop has its score, the same in Slack and on the page. */
final class ShopWords
{
    /** @param array<string,mixed> $facts from ShopMarks::of() */
    public static function why(array $facts): string
    {
        $problem = array_key_first($facts['problems'] ?? []);
        $ask = array_key_first($facts['asks'] ?? []);
        $n = fn (int $x, string $one, string $more) => $x === 1 ? "1 {$one}" : "{$x} {$more}";
        $parts = [
            match (true) {
                $problem !== null => DeliveryTalk::PROBLEMS[$problem].': '.$n($facts['problems'][$problem], 'mention', 'mentions'),
                $ask !== null => 'Customers ask "'.DeliveryTalk::ASKS[$ask].'": '.($facts['asks'][$ask] === 1 ? 'once' : $facts['asks'][$ask].' times'),
                ($facts['comments_read'] ?? null) === null => 'Comments not read yet',
                default => 'No delivery trouble in '.$n($facts['comments_read'], 'comment', 'comments'),
            },
            match (true) {
                ($d = $facts['days_since_post'] ?? null) === null => null,
                $d === 0 => 'posted today', $d === 1 => 'posted yesterday', default => "last post {$d} days ago",
            },
        ];

        return implode(', ', array_filter($parts)).'.';
    }
}
