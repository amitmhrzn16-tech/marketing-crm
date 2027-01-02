<?php

declare(strict_types=1);

namespace App\Support;

/**
 * What a comment or a caption on a shop's public post says about delivery, by its words:
 * English, Nepali, and Nepali typed in English letters.
 *
 * `problem` is something that went wrong, `ask` is a customer who wants delivery to work.
 * Word rules, not a reader: it misses some and now and then sees one that isn't there.
 * Only the kind leaves this class. The words and who wrote them are not kept.
 */
final class DeliveryTalk
{
    /** kind => how a person calls it */
    public const PROBLEMS = [
        'late' => 'Parcel late or never came',
        'notice' => 'Shop warns of late delivery',
        'slow' => 'Valley delivery takes 2 days or more',
        'silent' => 'No answer about the parcel',
        'charge' => 'Delivery charge too high',
        'area' => "Doesn't deliver there",
        'damage' => 'Damaged or wrong item',
        'return' => 'Return or exchange trouble',
        'advance' => 'Payment wanted first',
    ];

    public const ASKS = [
        'where_to' => 'Do you deliver to my town?',
        'cod' => 'Is there cash on delivery?',
        'cost' => 'How much is delivery?',
        'time' => 'How long does it take?',
    ];

    private const THING = 'parcels?|package|orders?|delivery|deliver(?:ed|s)?|saman|samaan|product|item|पार्सल|सामान|डेलिभरी|अर्डर';

    /** Each group of words has to be there. */
    private const PROBLEM_RULES = [
        'late' => [
            [self::THING, '(?:not|never|haven\'?t|hasn\'?t|didn\'?t|still)\s+(?:\w+\s+){0,3}(?:come|came|receive\w*|arriv\w*|got|get|reach\w*|deliver\w*|waiting)|aa?yena|aa?ye?ko\s*(?:xaina|chh?aina|6aina)|aako\s*(?:xaina|chh?aina)|pugena|pugeko\s*(?:xaina|chh?aina)|aa?ipugena|आएन|आएको\s*छैन|पुगेन'],
            [self::THING, 'very\s+late|too\s+late|so\s+late|delay\w*|slow|dh?ilo|dhilaa?i|weeks?\s+(?:ago|bhayo|vayo)|hapta\s+(?:bhayo|vayo)|din\s+(?:bhayo|vayo|bhaisakyo|vaisakyo)|ढिलो|ढिला'],
        ],
        'silent' => [
            ['(?:no|not|never|don\'?t|doesn\'?t|didn\'?t)\s+(?:\w+\s+){0,2}(?:repl(?:y|ies|ying)|respon\w*|answer\w*)|reply\s+(?:nai\s+)?(?:gardainau|gardaina\w*|garena\w*|aa?yena|didaina\w*|dinu\s*bha\w*na)|(?:call|phone)\s+(?:nai\s+)?(?:uthaudaina\w*|uthayena\w*|uthaunu\s*(?:hunna|bhayena))|seen\s+(?:matra|garera)|रिप्लाई|फोन\s*उठ\S*'],
        ],
        'charge' => [
            ['(?:delivery|deliver|shipping|courier)\s*(?:ko\s+)?(?:charges?|cost|fee|price)?|डेलिभरी\s*चार्ज', 'expensive|too\s+(?:much|high)|so\s+(?:much|high)|mah?a?ng[ao]|dherai\s+(?:vayo|bhayo|mah?a?ngo|charge|lagyo|cha|xa)|costly|महँगो|धेरै'],
        ],
        'area' => [
            ['(?:no|not|don\'?t|doesn\'?t|only)\s+(?:\w+\s+){0,2}(?:deliver\w*|delivery)\s+(?:to|in|at|outside|inside)|deliver\w*\s+(?:not\s+available|unavailable|hudaina|hudeina|hunna|gardainau?|milena)|outside\s+(?:the\s+)?valley\s+(?:hudaina|hunna|no\b|not\b)|only\s+inside\s+(?:the\s+)?valley|valley\s+(?:bhitra|vitra)\s+matra'],
        ],
        'damage' => [
            [self::THING.'|size|color|colour', 'damag\w*|broken|broke|torn|fut[ey]\w*|phut[ey]\w*|chyat\w*|bigr\w*|lost|missing|haraa?y\w*|wrong|arkai|farak|different\s+(?:from|than|product|item|colou?r)|galat|फुट\S*|हराय\S*|अर्कै|गलत'],
        ],
        'return' => [
            ['return\w*|exchange\w*|refund\w*|firta|phirta|फिर्ता|साट्\S*', 'not|no|never|didn\'?t|don\'?t|won\'?t|still|when|kahile|gardaina\w*|garena\w*|didaina\w*|diyena\w*|hudaina|hunna|aa?yena|भएन|दिएन|छैन'],
        ],
        'advance' => [
            ['advance|prepay\w*|pre\s?-?paid|(?:pay|payment|paisa)\s+(?:first|pahila|pahile)|agadi\s+(?:paisa|payment)|no\s+(?:cod|cash\s+on\s+delivery)|(?:cod|cash\s+on\s+delivery)\s+(?:not\s+available|unavailable|chh?aina|xaina|hudaina|hunna)'],
        ],
    ];

    private const TOWNS = 'pokhara|biratnagar|butwal|chitwan|narayanga(?:dh|t)|bharatpur|dharan|itahari|birgunj|nepalgunj|dhanga(?:dh|r)i|hetauda|janakpur|bhairahawa|damak|birtamod?e?|jhapa|dang|surkhet|palpa|gorkha|baglung|lamjung|tanahun|banepa|dhulikhel|outside\s+(?:the\s+)?valley|ktm\s+bahira|bahira|पोखरा|विराटनगर|बुटवल|चितवन|धरान|झापा|बाहिर';

    private const ASK_RULES = [
        'cod' => [['\bcod\b|cash\s+on\s+delivery|क्यास\s*अन'], ['\?|available|cha|chh?a|xa|huncha|hunxa|hunchha|milcha|milxa|ho|do\s+you|is\s+there|छ|हुन्छ']],
        'cost' => [['(?:delivery|shipping|courier)\s*(?:ko\s+)?(?:charges?|cost|fee|price)|डेलिभरी\s*चार्ज'], ['\?|kati|how\s+much|ho|कति']],
        'time' => [['deliver\w*|delivery|order|parcel|aa?uncha|aa?unxa|पुग्छ'], ['how\s+long|how\s+many\s+days|kati\s+din|kahile\s+(?:samma\s+)?(?:aa?uncha|aa?unxa|pugcha|pugxa)|कति\s+दिन']],
        'where_to' => [['deliver\w*|delivery|pathau\w*|send|aa?uncha|aa?unxa|huncha|hunxa|milcha|milxa|cha|xa|डेलिभरी|पठा\S*'], [self::TOWNS.'|all\s+over\s+nepal|kaha\s+kaha|कहाँ']],
    ];

    /** @return array{problems: list<string>, asks: list<string>} */
    public static function of(?string $text): array
    {
        $text = mb_strtolower(trim((string) $text));
        // पोखरामा, साथीलाई: the ending is part of the word in Nepali.
        $text = preg_replace('/(?<=[\p{Devanagari}]{2})(?:मा|लाई|बाट)(?![\p{L}\p{M}])/u', '', $text) ?? $text;
        if ($text === '') {
            return ['problems' => [], 'asks' => []];
        }
        $fits = fn (array $words): bool => array_reduce($words, fn (bool $ok, string $w) => $ok && preg_match('/(?<![\p{L}\p{M}\p{N}])(?:'.$w.')(?![\p{L}\p{M}\p{N}])/u', $text) === 1, true);
        $problems = array_keys(array_filter(self::PROBLEM_RULES, fn (array $ways) => array_filter($ways, $fits) !== []));
        // Somebody whose parcel went wrong is not asking whether you deliver.
        $asks = $problems !== [] ? [] : array_keys(array_filter(self::ASK_RULES, fn (array $r) => preg_match('/'.$r[0][0].'/u', $text) === 1 && preg_match('/(?<![\p{L}\p{M}\p{N}])(?:'.str_replace('\?|', '', $r[1][0]).')(?![\p{L}\p{M}\p{N}])'.(str_starts_with($r[1][0], '\?|') ? '|\?' : '').'/u', $text) === 1));

        return ['problems' => $problems, 'asks' => $asks];
    }

    /**
     * What the shop itself says in a caption: only what it tells its customers is a limit.
     *
     * @return list<string>
     */
    public static function inCaption(?string $text): array
    {
        // A shop that writes "delivery may be late" warns of it: nobody complained.
        $says = array_map(fn ($k) => $k === 'late' ? 'notice' : $k, array_intersect(self::of($text)['problems'], ['late', 'area', 'advance']));
        // "Inside valley 1-2 days", "ktm bhitra 2 din": what the shop tells everybody to expect.
        $slow = '/(?<!outside )(?<!outside the )(?<!bahira )(?:inside\s+(?:the\s+)?valley|valley\s+bhitra|kathmandu|ktm|lalitpur|bhaktapur|valley)[^.\n]{0,40}?(?<!\d)(?:\d\s*(?:-|–|to|dekhi)\s*)?([2-9])\s*(?:working\s+|business\s+)?(?:days?|din)\b/u';
        if (preg_match($slow, mb_strtolower((string) $text))) {
            $says[] = 'slow';
        }

        return array_values($says);
    }

    /** @param array<string,int> $counts @return array<string,int> */
    public static function add(array $counts, array $kinds): array
    {
        foreach ($kinds as $k) {
            $counts[$k] = ($counts[$k] ?? 0) + 1;
        }

        return $counts;
    }
}
