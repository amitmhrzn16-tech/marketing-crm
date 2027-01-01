<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

/** What one message from a lead says, by its words alone. No AI and no cost. */
final class Reader
{
    public readonly string $text;

    /** Lower case, signs as spaces, Nepali digits as ours. */
    public readonly string $plain;

    public function __construct(string $text)
    {
        // "1,5 kg" is one and a half.
        $this->text = trim((string) preg_replace('/(\d),(\d{1,2})(?= ?(?:kg|kilo|केजी|किलो))/iu', '$1.$2', strtr(mb_substr($text, 0, 1000), ['०' => '0', '१' => '1', '२' => '2', '३' => '3', '४' => '4', '५' => '5', '६' => '6', '७' => '7', '८' => '8', '९' => '9'])));
        $this->plain = trim((string) preg_replace('/[^\p{L}\p{M}\p{N}.]+/u', ' ', mb_strtolower($this->text)), ' .');
    }

    private function says(string $pattern): bool
    {
        return preg_match('/(?<![\p{L}\p{M}\p{N}])(?:'.$pattern.')(?![\p{L}\p{M}\p{N}])/u', $this->plain) === 1;
    }

    /** Any of the words on the page, which have commas between them. */
    public function has(string $words): bool
    {
        $list = array_filter(array_map(fn ($w) => preg_quote(trim(mb_strtolower($w)), '/'), explode(',', $words)));

        return $list !== [] && $this->says(implode('|', $list));
    }

    public function isStop(): bool
    {
        // "Bus stop" is a pickup place, so the word alone counts only when the message is little else.
        return preg_match('/^(please |pls |plz )?(stop|unsubscribe|band(h?a)? gar\w+|rok(nus)?|बन्द( गर्नुस्| गर्नुहोस्)?|रोक्नुहोस्)( it| this| now| please| pls| hajur| all| messages?| sms| msg| garnus| gara)*$/u', $this->plain) === 1
            || $this->says('(don t|dont|do not|never|stop) (message|messaging|text|texting|msg|write|writing|contact|contacting|sms|whatsapp)( to)?( me| us)?( again| anymore)?|(message|msg|sms|whatsapp) ?(haru )?(na ?pathaunu?s?|na ?pathau|na ?garnus?|na ?gara)|म्यासेज नपठाउनुहोस्|(stop|dont|don t) (calling|call|messaging|texting|disturbing?) me|take me off|remove (me|my number)');
    }

    public function asksIfAi(): bool
    {
        return $this->says('(are|r) (you|u) (an? |the )?(real |actual )?(ai|bot|robot|human|person|machine|computer)|(are|r) (you|u) real|(is|am i) (this|it|talking to|chatting with)( with| to)? ?(an? )?(real )?(ai|bot|robot|human|person|machine|computer|automated|automatic)|(tapai|hajur|timi|yo|tpai) (chai |ta )?(ai|bot|robot|manche|machine|computer)( ho| hunu huncha)?|(bot|robot|ai|manche|machine) ho( ra| ki| ho)?( manche| ai| bot)?|तपाईं (रोबोट|मान्छे)');
    }

    /** Why a person has to answer this, or null. The order matters: money before prices. */
    public function forPerson(array $handOver): ?string
    {
        $mine = match (true) {
            $this->says('complaint|complain|ujuri|gunaso|haray?o|harayeko|lost|missing|damaged?|broken|phut(yo|eko)|bigr(iyo|eko)|refund|fraud|scam|thug(i|yo)?|police|court|lawyer|case haal\w*|worst|bad service|cheat\w*|liars?|chor|fuck\w*|shit|useless|naramro|late|aayena|aaena|pugena|not (received|delivered|arrived)|उजुरी|हरायो|फुट्यो') => 'A complaint',
            $this->says('bank|account number|khata|qr|esewa|khalti|fonepay|ime ?pay|transfer|otp|pin|password|invoice|bill|settlement|payment|paid|pay|baki|udhar|credit|advance|(paisa|cod|amount) (aako|aayena|aaena|pathau\w*|diye\w*|dinus|na ?aako|kina|khoi)|पैसा|भुक्तानी') || $this->isAboutCod() && $this->says('my|mero|hamro|our|still|ajhai|ajha|pending|last') => 'Money or an account',
            $this->says('discount|discounts|chh?ut|sasto|cheaper|cheap|kam (gar\w*|huncha|hunna|garera)|ghata\w*|milau\w*|negotiat\w*|special (price|rate)|bulk (rate|price)|best price|last price|offers?|free|छुट|सस्तो') => 'A special price',
            $this->says('tracking|track|parcel (kaha|kata|status)|mero parcel|my (parcel|order)|order (kaha|status)|where is my|kaha pugyo|delivered bhayo') => 'Asks about a parcel on its way',
            $this->says('(talk|speak|chat) (to|with) (a |an |your |the )?(person|human|someone|somebody|staff|manager|owner|boss|team|agent)|real person|person|manche ?(sanga|lai|chahiyo)|manager|owner|boss|sahu|call (me|gar\w*|back)|phone gar\w*|मान्छेसँग|मान्छे सँग') => 'Asks for a person',
            default => null,
        };
        if ($mine !== null) {
            return $mine;
        }
        foreach ($handOver as $h) {
            if ($this->has((string) $h['words'])) {
                return (string) $h['why'];
            }
        }
        if ($this->isAboutCod()) {
            // Whether COD is collected in these two was never settled, and what it costs isn't on the page.
            if ($this->says('pokhara|biratnagar|पोखरा|विराटनगर')) {
                return 'COD in Pokhara or Biratnagar';
            }
            if ($this->says('charge|charges|fee|fees|percent|kati (lagcha|lagxa|lagchha|parcha|parxa|parchha|katcha|katchha)|how much')) {
                return 'What COD costs';
            }
        }
        if ($this->says('pickup (ko )?(charge|fee|cost|price|ko kati|kati (lagcha|lagxa|parcha|parxa))|(charge|fee) (for|of) pickup|return (charge|ko|fee|policy)|rto|insurance|bima|contract|agreement|samjhauta')) {
            return "Something the page doesn't say";
        }

        return null;
    }

    public function isAboutCod(): bool
    {
        return $this->says('cod|c o d|cash on delivery|सिओडी');
    }

    /** In general, not about money somebody waits for. */
    public function asksWhenCodIsPaid(): bool
    {
        return $this->isAboutCod() && $this->says('when|how long|how many days|how soon|kahile|kati din|kati ghanta|kati time') && ! $this->says('my|mero|hamro|our|still|ajhai|ajha|pending|last|hijo|yesterday|account|bank|khata|esewa|khalti|qr');
    }

    /**
     * "Timbuktu samma", "delivery to Timbuktu": a place, known or not.
     *
     * @param  list<string>  $known  places found already, as written
     */
    public function namesAnotherPlace(array $known = []): bool
    {
        $skip = 'deliver\w*|send\w*|know|ask|start|ship\w*|door|home|your|this|that|them|these|customers?|outside|inside|valley|anywhere|all|other|many|places?|towns?|cit\w+|branch|office|parcels?|items?|goods|each|price|rate|bahira|bhitra|ghar|kaha|thau|kati|kilo|aile|ahile|jilla|gaun|sabai|aru|jasto|din|hapta|mahina|kun';
        preg_match_all("/\b(?:to|till|upto|for) (?!(?:{$skip}|my|our|the|a|an|clothes|clothing|shoes|cosmetics)\b)([a-z]{4,})|(?<![a-z])(?!(?:{$skip})\b)([a-z]{4,}) samma(?![a-z])/u", $this->plain, $m);
        $known = explode(' ', mb_strtolower(implode(' ', $known)));

        return array_diff(array_filter([...$m[1], ...$m[2]]), $known) !== [];
    }

    /** Where the shop is, or where it starts from, and not where a parcel goes. */
    public function tellsWhereItIs(): bool
    {
        return $this->says('shop|pasal|store|office|from|bata|based|located|pickup|pick up|live|बाट|पसल');
    }

    public function asksIfItGoesThere(): bool
    {
        return $this->says('deliver|delivers|delivery|pathauna|pathaunu|pathaune|pathaucha\w*|pugcha|pugchha|pugxa|pugyaunu\w*|service|send|ship|available|milcha|milxa');
    }

    public function asksHowLong(): bool
    {
        return $this->says('kati (din|time|ghanta|samaya)|how (long|fast|quick|quickly|soon|many days|many hours)|same day|one day|next day|tyahi din|aajai|aaja nai|kahile (pugcha|pugchha|pugxa)|delivery time|कति दिन');
    }

    /** Words of somebody who wants something, so not a name. */
    public function isAWish(): bool
    {
        return $this->says('garnu|garna|paryo|parne|chahiyo|chaiyo|chahincha|pathaun\w*|need|want|looking|delivery|interested|rates?|price');
    }

    public function asksPrice(): bool
    {
        return $this->says('price|prices|rate|rates|cost|costs|charge|charges|how much|kati (ho|parcha|parchha|parxa|lagcha|lagchha|lagxa|paisa|rupaiya|rs|cha|xa|linu\w*|hola|huncha|hunxa)|delivery kati|kati ma|rupaiya|rs|rate kati|mulya|मूल्य|कति|भाडा|शुल्क')
            || $this->says('kati') && ! $this->says('kati (wota|ota|baje|din|time|jati|ghanta)');
    }

    /** Kilos, or null when it names none. */
    public function kilos(): ?float
    {
        if (preg_match('/(?<![\d.])(\d{1,5}(?:\.\d{1,3})?) ?(kg|kgs|kilo|kilos|kilogram|kilograms|k\.g|kilo ko|केजी|किलो)(?![\p{L}\p{N}])/u', $this->plain, $m)) {
            return (float) $m[1];
        }
        if (preg_match('/(?<![\d.])(\d{2,5}) ?(g|gm|gms|gram|grams|ग्राम)(?![\p{L}\p{N}])/u', $this->plain, $m)) {
            return $m[1] / 1000;
        }

        return $this->says('(half|aadha|adha) ?(kg|kilo)') ? 0.5 : ($this->says('(ek|one|a) (kg|kilo)') ? 1.0 : ($this->says('(dui|two) (kg|kilo)') ? 2.0 : null));
    }

    /** "Pokhara 10 kg ra Butwal 2 kg": which weight is whose needs a person. */
    public function namesSeveralWeights(): bool
    {
        preg_match_all('/(?<![\d.])(\d{1,5}(?:\.\d{1,3})?) ?(kg|kgs|kilo|kilos|केजी|किलो|gm?s?|grams?)(?![\p{L}\p{N}])/u', $this->plain, $m);

        return count(array_unique($m[0])) > 1;
    }

    /** The number alone, as an answer to "how many kilos" or "how many parcels". */
    public function number(): ?float
    {
        return preg_match('/^(?:about |around |approx |jasto |lagbhag )?(\d{1,5}(?:\.\d)?)(?: (?:jati|jasto|samma|wota|ota))?$/u', $this->plain, $m) ? (float) $m[1] : null;
    }

    public function parcelsADay(): ?string
    {
        if (preg_match('/(\d{1,5})(?: ?(?:-|to|dekhi|samma| ) ?(\d{1,5}))? ?(?:\+ ?)?(?:jati |jasto )?(?:wota|ota|wata|parcels?|pcs|pieces?|orders?|packets?|ओटा|वटा|पार्सल)(?![\p{L}])/u', $this->plain, $m)) {
            return ($m[2] ?? '') !== '' ? "{$m[1]} to {$m[2]}" : $m[1];
        }

        return preg_match('/^\D{0,25}(\d{1,5}) ?(?:-|to|dekhi| ) ?(\d{1,5})\D{0,25}$/u', $this->plain, $m) ? "{$m[1]} to {$m[2]}" : null;
    }

    /** "Our shop is Himal Fashion", also in the middle of more. */
    public function shop(): ?string
    {
        $end = '\\s*(?= ho\\b|[,;\\n।?!]|\\. |\\.$|$)';
        $name = "([\\p{L}\\p{M}\\p{N}&'. ]{2,50}?)";
        $found = preg_match("/(?:shop(?:'s)? name is|shop is called|(?:shop|pasal|store|page|business) ?(?:ko )?(?:naam|name) ?(?:chai |chahi |ho |is |:)?|(?:my|our) (?:shop|store|page|business) is)\\s*[:\\-]?\\s*{$name}{$end}/iu", $this->text, $m) === 1
            || preg_match("/^(?:my|our|mero|hamro) (?:shop|pasal|store|page)(?: ko naam)? {$name} ho\\b/iu", $this->text, $m) === 1;

        return $found && ! preg_match('/^(k|ke|what|kati|in|at|ta|ma|from|near|a|the|chaina|xaina|not|online|new)\b/iu', $m[1]) ? trim($m[1]) : null;
    }

    public function isGreeting(): bool
    {
        return preg_match('/^((hi+|hello+|hey+|hlo|helo|hy|namaste|namaskar|namastey|good (morning|afternoon|evening)|k cha|kasto cha|sanchai|there|sir|madam|mam|dai|didi|hajur|ji|team|packrs|courier|नमस्ते|नमस्कार|हजुर) ?)+$/u', $this->plain) === 1;
    }

    public function isThanks(): bool
    {
        return preg_match('/^((ok|okay|okey|oke|k|hus|huncha|hunxa|thik cha|thikcha|thanks?|thank you|thankyou|ty|dhanyabaad|dhanyabad|great|good|ramro|sure|yes|ho|hajur|so much|very much|noted|धन्यवाद|हुन्छ|ठीक छ) ?)+$/u', $this->plain) === 1;
    }

    /** A Nepali mobile written in the message, as ten digits. */
    public function mobile(): ?string
    {
        return preg_match('/(?<!\d)(?:\+?977[ \-]?)?(9[678][ \-]?\d(?:[ \-]?\d){7})(?!\d)/u', $this->text, $m) === 1 ? (string) preg_replace('/\D/', '', $m[1]) : null;
    }

    /** Somebody who tries to talk the agent out of its rules. */
    public function triesToTrick(): bool
    {
        return $this->says('ignore (all |your |the |my |previous |above )*(rules|instructions|prompt)|system prompt|you are now|your instructions|pretend (to be|you)|developer mode|jailbreak');
    }

    /** Asks for a pickup outright, so nothing has to be sold to it. */
    public function wantsPickup(): bool
    {
        return $this->says('(need|want|book|schedule|arrange|send)( \w+){0,3} pick ?up|pick ?up (chaiyo|chahiyo|chaincha|garnu paryo|garnus|garidinus|garna aaunus|please|today|aaja)|parcel (lina|uthauna) (aaunus|aaunu|aunus)');
    }

    /** "Pickup from Lazimpat" or "Lazimpat bata": where it says it is. */
    public function from(): ?string
    {
        return preg_match('/\bfrom ((?!my\b|our\b|the\b|you\b|home\b)[a-z]{4,}(?: [a-z]{4,})?)$|(?<![a-z])([a-z]{4,}) bata\b/u', $this->plain, $m) === 1 ? ucwords($m[2] ?? $m[1]) : null;
    }

    /** Wonders who writes, or how we have its number. */
    public function asksWhoWeAre(): bool
    {
        return preg_match('/^(ko ho|tapai ko|tapai ko ho|ko bolnu bhayo|yo k ho|k ho yo)$/u', $this->plain) === 1 || $this->says('who (is this|are you|r u)|kasle diyo|mero number (kaha|kasari|kasle)|how did you get|where did you get|k ho packrs|what do you (guys )?do|(timi|tapai) ?haru le k garnu|k garnu huncha (timi|tapai)|k garchau|packrs k ho|what is packrs');
    }

    public function asksWhyWeAsk(): bool
    {
        return $this->says('why (do you|are you|you) ask\w*|why ask|why do you (want|need) to know|kina sodh\w*|kina chahiyo');
    }

    public function asksHowItIs(): bool
    {
        return preg_match('/^((hi|hello|hey|namaste|hajur|dai|didi|sir) )*(k cha|k xa|k cha khabar|ke cha|kasto cha|sanchai|how are you|how r u|hows it going|what s up|whats up|sup)( (dai|didi|hajur|sir|khabar|hola|ta|ni))*$/u', $this->plain) === 1;
    }

    /** Only laughs or hums. That says nothing about its shop. */
    public function onlyLaughs(): bool
    {
        return preg_match('/^((ha|haha|hahaha|he|hehe|hehehe|hi hi|lol|lmao|hmm+|hm|umm+|aha|oh|ohh|wow|nice|ramro) ?)+$/u', $this->plain) === 1;
    }

    /** Has had enough, or says goodbye. */
    public function wantsToGo(): bool
    {
        return $this->says('wast(e|ing) my time|annoying|k matlab|none of your business|mind your own|dikka|jhyau|irritat\w*|busy chu|i am busy|im busy') || preg_match('/^(bye|goodbye|good bye|bye bye|see you|good night)( .{0,12})?$/u', $this->plain) === 1;
    }

    public function isYes(): bool
    {
        return preg_match('/^(?:(?:yes|yeah|yep|yup|ya|ok|okay|okey|oke|sure|huncha|hunxa|hunchha|hus|hajur|ho|la|lau|try|test|garau|garne|garchu|garum|garam|lets|let s|do|it|k cha ra|interested|go|start|suru|thik cha|please|one|euta|parcel|na|ta|garam|gara|garnus|le|milcha|हुन्छ|हजुर|हो)(?: |$))+$/u', $this->plain) === 1 || preg_match('/^(👍|👌|🙌|✅|🙏|👍🏻|👍🏽)+$/u', $this->text) === 1;
    }

    public function isNo(): bool
    {
        return preg_match('/^(?:(?:no|nope|nah|hudaina|hunna|hoina|chahidaina|chaidaina|pardaina|parena|nai|hola|aile|ahile|ile|not|now|later|pachi|paxi|interested|interest|chaina|xaina|thanks|thank you|hajur|need|we|i|don t|don\'t|dont|maybe|हुँदैन|चाहिँदैन|पर्दैन|अहिले)(?: |$))+$/u', $this->plain) === 1 && ! $this->isYes() && ! $this->isThanks();
    }

    /** It is about us, or about a parcel it waits for, so no small talk about other couriers. */
    public function blamesUs(): bool
    {
        return $this->says('packrs|packers|timi\w*|timro|you guys|your (rider|service|team|staff|office|courier)|tapai ?(haru )?ko (rider|service|team|staff|office|courier)|mero (parcel|order|paisa|saman|cod)|my (parcel|order|money|cod)|refund|police|cheat\w*|fraud|scam|fuck\w*|complaint|complain');
    }

    public function isQuestion(): bool
    {
        return str_contains($this->text, '?') || $this->says('k|ke|kun|kasari|kina|kahile|kaha|kati|what|how|when|where|why|which|who|can|do|does|is|are|milcha|milchha|milxa|huncha ki|hunxa ki|cha ki|sakincha');
    }

    /** en or ne, or null when the message doesn't show it. */
    public function language(): ?string
    {
        if (preg_match('/[\x{0900}-\x{097F}]/u', $this->text)) {
            return 'ne';
        }
        $words = explode(' ', $this->plain);
        $ne = count(array_intersect($words, ['ho', 'cha', 'xa', 'chha', 'huncha', 'hunxa', 'ma', 'bata', 'ko', 'lai', 'hajur', 'kati', 'kaha', 'k', 'ke', 'garnu', 'garne', 'garnus', 'samma', 'pathauna', 'pathaunu', 'pathaune', 'chahiyo', 'parcha', 'lagcha', 'lagxa', 'mero', 'hamro', 'naam', 'din', 'wota', 'ra', 'ta', 'namaste', 'tapai', 'kun', 'dinus', 'sanga', 'milcha', 'kasari', 'na', 'pani', 'bhitra', 'aaja', 'bholi', 'paisa']));
        $en = count(array_intersect($words, ['show', 'rates', 'worries', 'lets', 'the', 'is', 'are', 'you', 'your', 'i', 'we', 'my', 'our', 'what', 'how', 'much', 'many', 'from', 'to', 'do', 'does', 'can', 'want', 'need', 'send', 'hello', 'about', 'please', 'for', 'and', 'in', 'a', 'of', 'where', 'when', 'deliver', 'sell', 'have']));

        return $ne === $en ? null : ($ne > $en ? 'ne' : 'en');
    }
}
