<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Lead;

/**
 * How well a shop suits a courier, out of 100, from what a search or an import brought.
 *
 * Delivers beyond its city 25, cash on delivery 20, size 20, a phone number 20, goods that are
 * easy to send 15. What isn't known gets a low middle mark, never a zero, and `known` says how
 * much of it was seen: a score with little behind it is a shop to look at, not a sure one.
 */
final class LeadFit
{
    private const WIDE = "/(all over|across|throughout|anywhere in|whole|entire|all|within)\s+(of\s+)?nepal|nation\s?wide|country\s?wide|deliver\w*\s+(to\s+)?nepal|all[- ]nepal|allovernepal|77 districts|inside and outside (the )?valley|outside (the )?valley/i";

    private const NO_COD = "/(no|not|don'?t|without)\b[^.]{0,25}(cash on delivery|\bcod\b)|(cash on delivery|\bcod\b)[^.]{0,20}(not available|unavailable)/i";

    private const HARD = '/plant|achar|food|cake|appliance|furniture|\brent|rental|bouquet|flower|hardware|grocery/i';

    private const EASY = '/cloth|fashion|wear|kurt|saree|sari\b|lehenga|dress|boutique|shoe|sneaker|heel|bag|watch|glass|jewel|cosmetic|beauty|skincare|perfume|attar|wig|hair|kid|baby|thrift|vintage|jacket|hood|shirt|print|jersey|pashmina|dhaka|lens|nail|top|co-ord|plus size|lingerie|nighti|pajama|maternity|gym set|accessor|apparel|leather|wallet|belt|ethnic|bridal|cholo|garment|tee|embroid|optical|swim|sleep|crochet|ladies|women|collection|soap|shawl|sets?\b|suit|skirt/i';

    /** @return array{score:int, facts:array<string,mixed>} */
    public function of(Lead $lead): array
    {
        $raw = (array) $lead->raw_scraped_payload;
        $bio = (string) $lead->bio;
        $site = (array) $lead->site_facts;
        $delivery = $this->text($raw['delivery'] ?? null) ?: $bio;
        $goods = $this->text($raw['category'] ?? $raw['businessCategoryName'] ?? $raw['categoryName'] ?? null) ?: trim($lead->name.' '.$lead->scrape_keyword);
        $cod = in_array($raw['cod'] ?? null, ['yes', 'limited', 'no'], true) ? $raw['cod'] : (self::cod($bio) ?? $site['cod'] ?? null);
        $followers = $this->number($raw['followers'] ?? $raw['followersCount'] ?? $raw['authorMeta']['fans'] ?? null);
        $products = $this->number($raw['products'] ?? $site['products'] ?? null);
        $reach = self::reach($delivery);
        $reach = $reach === 'nepal' ? $reach : ($site['delivery'] ?? $reach);
        $phone = filled($lead->phone);

        $points = [
            'delivery' => ['nepal' => 25, 'some' => 12][$reach] ?? 5,
            'cod' => ['yes' => 20, 'limited' => 12, 'no' => 4][$cod] ?? 8,
            'size' => max($this->step($followers, [50000 => 20, 10000 => 16, 3000 => 12, 500 => 7]), $this->step($products, [500 => 16, 100 => 12, 20 => 7])) ?: 6,
            'phone' => $phone ? 20 : 8,
            'goods' => match (true) {
                preg_match(self::HARD, $goods) === 1 => 3,
                preg_match(self::EASY, $goods) === 1 => 15,
                $goods !== '' => 10,
                default => 8,
            },
        ];

        return ['score' => array_sum($points), 'facts' => [
            'points' => $points, 'delivery' => $reach, 'cod' => $cod, 'followers' => $followers ?: null, 'products' => $products ?: null,
            'known' => (int) ($reach !== null) + (int) ($cod !== null) + (int) ($followers || $products) + (int) $phone,
        ]];
    }

    /** A whole site that says both usually means: not everywhere. */
    public static function cod(string $text, bool $site = false): ?string
    {
        return match (true) {
            preg_match(self::NO_COD, $text) === 1 => $site ? 'limited' : 'no',
            preg_match('/cash on delivery|\bcod\b/i', $text) === 1 => 'yes',
            default => null,
        };
    }

    public static function reach(string $text): ?string
    {
        return match (true) {
            preg_match(self::WIDE, $text) === 1 => 'nepal',
            preg_match('/deliver|courier|ship/i', $text) === 1 => 'some',
            default => null,
        };
    }

    /** Leads that are new or changed since they were scored. No events: a score starts no automation. */
    public function scoreDue(int $most = 1000): int
    {
        $due = Lead::query()->where(fn ($q) => $q->whereNull('fit_at')->orWhereColumn('updated_at', '>', 'fit_at'))->orderBy('id')->limit($most)->get();
        foreach ($due as $lead) {
            $fit = $this->of($lead);
            Lead::query()->whereKey($lead->id)->toBase()->update(['fit_score' => $fit['score'], 'fit_facts' => json_encode($fit['facts']), 'fit_at' => now()]);
        }

        return $due->count();
    }

    /** @param array<int,int> $steps from the highest down */
    private function step(int $n, array $steps): int
    {
        if ($n <= 0) {
            return 0;
        }
        foreach ($steps as $from => $points) {
            if ($n >= $from) {
                return $points;
            }
        }

        return 3;
    }

    private function text(mixed $v): string
    {
        return is_string($v) ? trim($v) : '';
    }

    private function number(mixed $v): int
    {
        return is_numeric($v) ? max(0, (int) $v) : 0;
    }
}
