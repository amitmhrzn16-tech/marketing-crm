<?php

declare(strict_types=1);

namespace App\Support;

/** Shops' names as people type them: "Sample Collections", "sample colllection" and "Sample.np" are likely one shop. */
final class ShopName
{
    /** Says what kind of shop it is, or where, not which one. */
    private const PLAIN = ['and', 'the', 'by', 'in', 'of', 'pvt', 'private', 'ltd', 'limited', 'company', 'co', 'nepal', 'np', 'ktm', 'kathmandu', 'official', 'oficial', 'online',
        'shop', 'shoping', 'store', 'mart', 'hub', 'house', 'colection', 'cloth', 'clothe', 'clothing', 'clo', 'wear', 'outfit', 'fashion', 'boutique', 'busines', 'cosmetic', 'acesory', 'acesorie',
        'footwear', 'studio', 'beauty', 'brand', 'readymade', 'ethnic', 'trading', 'trade', 'international'];

    /** As both systems compare it: small letters, single spaces, no branch at the end. */
    public static function key(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace(['/\s*\([^()]*\)\s*$/u', '/\s+/u'], ['', ' '], trim($name))));
    }

    /** The name without spaces and signs, and what is left of it without the plain words. @return array{string, string} */
    public static function parts(string $name): array
    {
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', (string) preg_replace("/[’']s\\b/u", 's', self::key($name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // A letter typed twice or thrice, and a plural, are the commonest slips.
        $words = array_map(fn (string $w) => mb_strlen($w) > 3 ? (string) preg_replace('/s$/u', '', (string) preg_replace('/(\p{L})\1+/u', '$1', $w)) : $w, $words);
        $own = array_values(array_filter($words, fn (string $w, int $i) => ! in_array($w, self::PLAIN, true) && ! ($i > 0 && preg_match('/^\d$/', $w)), ARRAY_FILTER_USE_BOTH));

        return [implode('', $words), implode('', $own)];
    }

    /**
     * Could these be one shop? For a person to settle, never to join two by itself.
     *
     * @param array{string, string} $a from parts()
     * @param array{string, string} $b
     */
    public static function close(array $a, array $b): bool
    {
        [$wholeA, $ownA] = $a;
        [$wholeB, $ownB] = $b;
        if ($wholeA === '' || $wholeB === '') {
            return false;
        }
        if ($wholeA === $wholeB || ($ownA !== '' && $ownA === $ownB && mb_strlen($ownA) > 3)) {
            return true;
        }
        $short = min(mb_strlen($ownA), mb_strlen($ownB));

        // One slip in a name long enough for it to say something.
        return $short >= 6 && strlen($ownA) < 100 && strlen($ownB) < 100 && levenshtein($ownA, $ownB) <= ($short >= 12 ? 2 : 1);
    }

    /** Names no shop has: the DMS's own blank, and what somebody typed to try something out. */
    public static function odd(string $name): bool
    {
        return preg_match('/^(vendor\s*#?\s*\d*|test\b.*|.*\btest|\d+|abc(d|de|ed)?|unknown|n\/?a|[^\p{L}]*)$/u', self::key($name)) === 1;
    }
}
