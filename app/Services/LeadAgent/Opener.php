<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

/**
 * The first message to a shop that never wrote to us: a cheeky line about its own delivery
 * problem and one easy question. What Packrs does about it comes once the shop answers.
 * A person sends it by hand.
 *
 * The problems and asks are counts by kind, as marketing finds them in the shop's own posts
 * and comments. With neither, it says nothing about the shop's delivery.
 */
final class Opener
{
    /** The easy question after the line about its page. */
    private const ASK = ['late' => 'cold_problem', 'charge' => 'cold_problem', 'silent' => 'cold_problem', 'damage' => 'cold_problem', 'return' => 'cold_problem',
        'slow' => 'cold_page', 'notice' => 'cold_page', 'area' => 'cold_page', 'advance' => 'cold_page', 'cod' => 'cold_ask', 'cost' => 'cold_ask', 'time' => 'cold_ask', 'where_to' => 'cold_ask'];

    private const SITES = ['instagram' => 'Instagram', 'tiktok' => 'TikTok', 'facebook' => 'Facebook'];

    /**
     * @param array<string, int> $problems most first
     * @param array<string, int> $asks most first
     * @return array{en:string, ne:string, about:string}
     */
    public static function for(array $sop, RateBook $rates, string $shop, array $problems, array $asks, ?string $site = null): array
    {
        $by = array_column($sop['problems'], null, 'key');
        $talk = array_column($sop['talk'], null, 'key');
        arsort($problems);
        arsort($asks);
        $about = 'none';
        foreach ([...array_keys(array_filter($problems)), ...array_keys(array_filter($asks))] as $key) {
            if (filled($by[$key]['hook']['ne'] ?? null)) {
                $about = $key;
                break;
            }
        }
        $shop = trim((string) preg_replace('/\s+/u', ' ', $shop));
        $shop = mb_strtolower($shop) === 'unknown' ? '' : mb_substr($shop, 0, 60);
        $out = ['about' => $about];
        foreach (['en' => ['Hello', 'online shop'], 'ne' => ['Namaste', 'online pasal']] as $lang => [$hi, $page]) {
            $fill = ['{shop}' => $shop, '{site}' => self::SITES[$site] ?? $page, '{rs}' => (string) $rates->valley(null), '{kg}' => (string) (int) $rates->valleyUpTo(),
                '{places}' => $rates->count() === 0 ? ($lang === 'en' ? 'many' : 'dherai') : (string) $rates->count()];
            $out[$lang] = implode("\n", array_filter([
                trim("{$hi} {$shop}").'! '.strtr($by[$about]['hook'][$lang] ?? '', $fill),
                $talk[self::ASK[$about] ?? 'cold_none'][$lang],
                Sop::LINES['hook_end'][$lang],
            ]));
        }

        return $out;
    }

    /** The chat as it stands once that message is out. */
    public static function state(string $about, string $shop, string $lang = 'ne'): array
    {
        return ['cold' => true, 'about' => $about, 'asked' => 'cold', 'did' => ['hello', 'goods', 'how'], 'lang' => $lang, 'known' => array_filter(['shop' => $shop])] + LeadAgent::START;
    }
}
