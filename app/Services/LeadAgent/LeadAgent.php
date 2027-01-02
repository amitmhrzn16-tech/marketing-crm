<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

/**
 * Writes the next answer in a shop's chat. It answers what it is asked. To who only says hello
 * it makes small talk, learns what the shop sells and who delivers for it, and talks about a
 * problem only once the shop named one. Then it offers one parcel to test, and asks where to pick it up. It has no way to send
 * anything: it takes words and gives words back.
 *
 * `state`: place (whatsapp, or site for the chat on the website, where a mobile is needed),
 * known (what the shop told), asked (the open question), taps (the buttons under it), about
 * (the problem's key), wants (it said yes), tries (how often a parcel was offered), cold (we
 * wrote first), stage, why, flags (what the team should see), lang, replies, missed, to, kg, greeted, did (small talk asked).
 */
final class LeadAgent
{
    public const START = ['place' => 'whatsapp', 'known' => [], 'asked' => null, 'taps' => [], 'about' => null, 'wants' => false, 'tries' => 0, 'cold' => false, 'stage' => 'asking', 'why' => null,
        'flags' => [], 'lang' => null, 'replies' => 0, 'missed' => 0, 'to' => [], 'kg' => null, 'greeted' => false, 'did' => []];

    /** The questions of the small talk, in their order. */
    private const SMALL = ['hello', 'goods', 'how', 'feel_own', 'feel_courier'];

    /** More kilos than this and a person gives the price. */
    private const MOST_KG = 30;

    /** A parcel is offered this often in one chat, and never twice in a row. */
    private const MOST_TRIES = 2;

    private array $state = self::START;

    private array $numbers = [];

    private array $taps = [];

    /** @var list<string> the questions this message answered */
    private array $took = [];

    public function __construct(private readonly array $sop, private readonly RateBook $rates) {}

    /** @return array{state:array, reply:?string, taps:list<string>, why:?string} `why` is set when nothing is written or a person has to answer */
    public function answer(array $state, string $text): array
    {
        $this->state = $state + self::START;
        $this->numbers = $this->taps = $this->took = [];
        if ($this->state['stage'] === 'stopped') {
            return $this->silent('Said STOP');
        }
        $r = new Reader($this->tapped($text));
        $hadPhone = isset($this->state['known']['phone']);
        if (! $hadPhone && $r->mobile() !== null) {
            $this->state['known']['phone'] = $r->mobile();
            $this->took[] = 'phone';
        }
        if ($r->triesToTrick()) {
            $this->flag('Tried to change its rules');
        }
        if ($r->isStop()) {
            $this->state['lang'] = $r->language() ?? $this->state['lang'];

            return $this->stop();
        }
        if ($this->state['stage'] === 'person') {
            if ($this->state['place'] === 'site' && ! $hadPhone && $r->mobile() !== null) {
                return $this->write([$this->line('got_phone')], $this->state['why']);
            }
            $r->forPerson([]) !== null && $this->flag((string) $r->forPerson([]));

            return $this->silent('A person answers this chat');
        }
        $this->state['lang'] = $r->language() ?? $this->state['lang'];
        if ($this->state['replies'] >= $this->sop['most_replies']) {
            return $this->person('The chat got long');
        }
        if ($r->asksIfAi()) {
            return $this->write([$this->line('ai'), $this->open()]);
        }

        if ($r->wantsToGo()) {
            return $this->state['cold'] ? $this->stop('Had enough of our first message') : $this->later();
        }
        if ($r->asksWhoWeAre()) {
            return $this->write([$this->line('who'), $this->state['cold'] ? $this->line('whence') : '', $this->open()]);
        }

        if ($r->asksWhyWeAsk() && $this->talks()) {
            return $this->write([$this->line('why_ask'), $this->open()]);
        }
        if ($r->asksHowItIs()) {
            return $this->write([$this->line('fine'), $this->open()]);
        }

        // What bothers it about delivery today is why it may like us. It is no complaint about us.
        $problem = $this->problemIn($r);
        $fact = $this->fact($r);
        $asksNumber = $fact !== null && preg_match('/\d{7}/', $fact['en']) === 1;
        $why = $r->forPerson($this->sop['hand_over']);
        if ($problem !== null && ! $r->blamesUs() && $r->kilos() === null
            && ($this->talks() || $problem['key'] === 'courier' && in_array($why, [null, 'A complaint'], true))) {
            return $this->pain($problem, $r);
        }
        // "New Baneshwor, near the bank" is where it is, and nothing about money.
        if ($why === 'Money or an account' && $this->state['asked'] === 'pickup' && ! $r->has('paisa,money,payment,refund,cod,account,khata,esewa,khalti,fonepay')) {
            $why = null;
        }
        // The same words about our own riders are a complaint.
        if ($why === null && $r->blamesUs() && $r->has(implode(',', array_map($this->wordsOf(...), ['late', 'silent', 'damage', 'return'])))) {
            $why = 'A complaint';
        }
        if ($why === 'Asks about a parcel on its way' && $this->state['place'] === 'site') {
            $this->state['known']['customer'] = 'Waits for a parcel';

            return $this->write([$this->line('track'), $this->personLine()]);
        }
        if ($why !== null && ! ($asksNumber && $why === 'Asks for a person') && ! ($why === 'Money or an account' && $fact !== null && $r->asksWhenCodIsPaid())) {
            return $this->person($why);
        }

        if ($this->state['asked'] === 'site_ask' && ($goes = $this->goes($r)) !== null) {
            return $goes;
        }
        $places = $this->rates->find($r->text);
        if ($fact === null && $r->asksHowLong()) {
            return $this->person('How long delivery takes');
        }
        $towns = array_filter($places, fn ($p) => $p['kind'] !== 'valley') !== [];
        $asked = $this->state['asked'];
        $asksPrice = $fact === null && ($r->asksPrice()
            || $asked === 'to' && ($places !== [] || $r->kilos() !== null || $r->number() !== null)
            // No word of a price, but there is nothing else it can mean.
            || $places !== [] && $r->kilos() !== null
            || $towns && $r->asksIfItGoesThere() && ! $r->tellsWhereItIs()
            || $r->kilos() !== null && $this->state['to'] !== [] && str_word_count($r->plain) <= 3
            || $asked === 'try' && $places !== [] && str_word_count($r->plain) <= 2
            || $towns && ($asked !== 'goods' && $this->talks() || in_array($asked, [null, 'to', 'try', 'site_ask'], true)) && $this->state['greeted'] && str_word_count($r->plain) <= 4);
        $this->learn($r, $asksPrice);
        if (! $asksPrice && ! $this->state['wants'] && $this->state['stage'] !== 'ready' && $r->wantsPickup()) {
            $this->state['wants'] = true;
            $this->state['stage'] = 'asking';
            // "Pickup from Lazimpat, please" says where too.
            if ($r->from() !== null && array_filter($places, fn ($p) => $p['kind'] !== 'valley') === []) {
                $this->state['known']['pickup'] ??= $r->from();
            }

            return $this->write([$this->open()]);
        }
        if ($asksPrice) {
            return $this->price($r, $places);
        }
        if ($asked === 'try' || $this->state['stage'] === 'later' && $r->isYes()) {
            if ($r->isYes()) {
                $this->state['wants'] = true;
                $this->state['stage'] = 'asking';

                return $this->write([$this->open()]);
            }
            if ($r->isNo()) {
                return $this->later();
            }
        }
        if ($fact !== null) {
            $phone = $this->sop['person']['phone'];
            // The fact itself does when it has the same number.
            $own = $asksNumber && $phone !== '' && ! str_contains($fact[$this->lang()], $phone) ? [$this->personLine()] : [];

            return $this->write([...($own ?: [$fact[$this->lang()]]), $this->open()], known: [$fact['en'], $fact['ne']]);
        }
        if ($asked === 'phone' && ! isset($this->state['known']['phone'])) {
            return $this->phone();
        }
        $question = $r->isQuestion() && ! $r->isGreeting() && $this->took === [] && ! $this->knows($r);
        if (! $question && ($this->talks() || $asked === null && ! $this->state['wants'] && $this->state['stage'] === 'asking' && $this->state['about'] === null)) {
            return $this->chat($r);
        }
        if ($this->took !== [] && in_array($asked, [null, 'try', 'site_ask'], true)) {
            return $this->write([$this->line('noted'), $this->open()]);
        }
        if ($this->took !== [] || $r->isGreeting() || $r->isThanks() || $r->isYes() || $r->isNo() || $r->plain === '' || preg_match('/^\d$/', $r->plain) === 1) {
            return $this->write([$this->open()]);
        }
        if ($asked === 'to') {
            return $this->missed($this->line('no_place'), 'A place the price list does not have');
        }
        // It told something the agent has no words for: that is kept for the team, and the talk goes on.
        if ($asked === 'try' && ! $r->isQuestion()) {
            $this->said($r);

            return $this->missed($this->line('noted'), 'Wrote things it has no answer for');
        }

        return $this->missed($this->line('again'), 'A question it has no answer for');
    }

    /** What it would write first to somebody who asked for a pickup on the website. */
    public function first(array $known, ?string $lang = null): array
    {
        $this->state = ['known' => array_filter($known, fn ($v) => filled($v)), 'lang' => $lang, 'wants' => true] + self::START;
        $this->numbers = $this->took = [];

        return $this->write([$this->line('site'), $this->ask('site_ask')]);
    }

    /** "1" is the first button, for who types instead of tapping. */
    private function tapped(string $text): string
    {
        $i = trim($text);

        return in_array($i, ['1', '2', '3'], true) ? $this->state['taps'][(int) $i - 1] ?? $text : $text;
    }

    private function problemIn(Reader $r): ?array
    {
        $courier = null;
        foreach ($this->sop['problems'] as $p) {
            if ($p['words'] !== '' && $r->has($p['words'])) {
                if ($p['key'] !== 'courier') {
                    $first ??= $p;
                } else {
                    $courier = $p;
                }
            }
        }

        // "Pathao, but it comes late": the courier says whose problem it is.
        $asked = $this->state['asked'];

        return match (true) {
            // "Phone covers" and "gift items" are what it sells and no trouble.
            $asked === 'goods' && $this->kind($r, true) !== null => null,
            $asked === 'cold' && $this->talk('happy', $r) => null,
            $this->talks() => $first ?? $courier,
            default => $courier,
        };
    }

    /** It was asked something of the small talk, or answers our first message. */
    private function talks(): bool
    {
        return $this->state['asked'] === 'cold' || in_array($this->state['asked'], self::SMALL, true);
    }

    private function part(string $key): array
    {
        return array_column($this->sop['talk'], null, 'key')[$key];
    }

    private function talk(string $key, Reader $r): bool
    {
        return $r->has($this->part($key)['words']);
    }

    /** What kind of goods it names: the key of the remark about them. */
    private function kind(Reader $r, bool $asked = false): ?string
    {
        // "Customers switch their phone off" is no phone shop.
        if (! $asked && str_word_count($r->plain) > 3 && ! $r->has('sell,selling,bechchu,bechchau,bechne,bikri,business,pasal,shop,store,online')) {
            return null;
        }
        foreach (['clothes', 'beauty', 'shoes', 'jewellery', 'food', 'gifts', 'gadgets'] as $key) {
            if ($this->talk($key, $r)) {
                return $key;
            }
        }

        return null;
    }

    /** A statement the small talk has an answer to. */
    private function knows(Reader $r): bool
    {
        return $this->kind($r) !== null || $this->talk('shop', $r) || $this->talk('joke', $r) || $this->talk('own', $r) || $this->talk('new', $r) || $this->talk('happy', $r);
    }

    private function said(Reader $r): void
    {
        $this->state['known']['said'] = mb_substr(implode(' / ', array_filter([$this->state['known']['said'] ?? null, $r->text])), 0, 250);
    }

    /** One remark to what it said, and the next question. */
    private function chat(Reader $r): array
    {
        $s = &$this->state;
        $asked = $s['asked'];
        $s['asked'] = null;
        $say = fn (string $key) => $this->part($key)[$this->lang()];
        $empty = $r->isGreeting() || $r->isThanks() || $r->isYes() || $r->isNo() || $r->onlyLaughs() || $r->plain === '' || preg_match('/^\d$/', $r->plain) === 1;
        if ($asked === 'cold') {
            if ($r->isGreeting()) {
                $s['asked'] = 'cold';

                return $this->write([$this->line('who'), $this->line('whence')]);
            }
            if ($r->isNo()) {
                return $this->stop('Said no to the first message');
            }
            if ($this->talk('happy', $r)) {
                return $this->happy();
            }
            if ($s['about'] !== 'none') {
                $empty || $this->said($r);
                $p = array_column($this->sop['problems'], null, 'key')[$s['about']];

                return $this->write([$this->line('haha'), $this->fill($p['answer'][$this->lang()]), $this->open()], known: [$p['answer']['en'], $p['answer']['ne']]);
            }
            $s['about'] = null;
            $asked = 'how';
        }
        if ($this->talk('joke', $r)) {
            return $this->write([$say('joke'), $this->open()]);
        }
        $kind = $this->kind($r, $asked === 'goods');
        if (! isset($s['known']['goods']) && ($kind !== null || $asked === 'goods' && ! $empty && $this->took === [])) {
            $s['known']['goods'] = mb_substr($r->text, 0, 120);
            // It told what it sells a question late, so the one that stands stays.
            $s['asked'] = $asked === 'how' ? 'how' : null;

            return $this->write([$say($kind ?? 'other'), $this->open()]);
        }
        if (in_array($asked, ['feel_own', 'feel_courier', 'how'], true) && $this->talk('happy', $r)) {
            return $this->happy();
        }
        if (! isset($s['known']['how']) && $this->talk('new', $r)) {
            $s['known']['how'] = 'Nobody yet, it is just starting';

            return $this->write([$say('new'), $this->open()]);
        }
        if (! isset($s['known']['how']) && $asked === 'how' && ($this->talk('own', $r) || preg_match('/^(ma|hami|i|me|we)$/', $r->plain) === 1)) {
            $s['known']['how'] = 'The shop itself';

            return $this->write([$say('own'), $this->open()]);
        }
        if ($asked !== 'goods' && $this->talk('shop', $r)) {
            $s['did'] = array_values(array_unique([...$s['did'], 'hello']));

            return $this->write([$say('shop'), $this->open()]);
        }
        // Somebody who wrote of itself isn't asked why it writes.
        if (! $empty && $this->took === []) {
            $this->said($r);
        }

        return $this->write([$s['greeted'] && ! $empty ? $this->line('noted') : '', $this->open()]);
    }

    private function happy(): array
    {
        $this->state['known']['how'] ??= 'Another courier, and it is happy with it';
        $this->state['stage'] = 'later';

        return $this->write([$this->part('happy')[$this->lang()]], 'Happy with its courier');
    }

    private function pain(array $p, Reader $r): array
    {
        // A courier alone is no problem yet: it is asked how that goes.
        if ($p['key'] === 'courier' && ! in_array('feel_courier', $this->state['did'], true) && ($this->talks() || $this->state['asked'] === null) && ! isset($this->state['known']['prices'])) {
            $this->flag('Uses another courier');
            $this->state['known']['how'] = 'Another courier';
            $this->state['asked'] = $this->state['about'] = null;
            if ($this->talk('happy', $r)) {
                return $this->happy();
            }
            $this->state['did'] = array_values(array_unique([...$this->state['did'], 'hello', 'goods', 'how']));

            return $this->write([$this->open()]);
        }
        $this->state['about'] = $p['key'];
        $this->state['known']['problem'] = $p['name'];
        if ($p['key'] === 'courier' || $r->has($this->wordsOf('courier'))) {
            $this->flag('Uses another courier');
        }
        $this->state['asked'] = null;

        return $this->write([$this->fill($p['answer'][$this->lang()]), $this->open()], known: [$p['answer']['en'], $p['answer']['ne']]);
    }

    private function wordsOf(string $key): string
    {
        foreach ($this->sop['problems'] as $p) {
            if ($p['key'] === $key) {
                return (string) $p['words'];
            }
        }

        return '';
    }

    /** Inside the valley, outside, or both. */
    private function goes(Reader $r): ?array
    {
        $in = $r->has('bhitra,vitra,inside,duitai,both');
        $out = $r->has('bahira,outside,duitai,both');
        if (! $in && ! $out) {
            return null;
        }
        $this->state['known']['goes'] = $in && $out ? 'Inside and outside the valley' : ($in ? 'Inside the valley' : 'Outside the valley');
        if ($in && ! $out) {
            return $this->write([$this->priceLine(['valley', 'VALLEY'], null), $this->open(true)]);
        }
        $this->state['asked'] = 'to';

        return $this->write([$this->fill($this->line('rates'))]);
    }

    private function learn(Reader $r, bool $asksPrice): void
    {
        $keep = function (string $key, ?string $value) {
            if (filled($value) && ! isset($this->state['known'][$key])) {
                $this->state['known'][$key] = mb_substr(trim((string) $value), 0, 120);
                $this->took[] = $key;
            }
        };
        $keep('shop', $r->shop());
        if (! $asksPrice || preg_match('/(din|day|daily|dinko)/u', $r->plain)) {
            $keep('per_day', $r->parcelsADay());
        }
        if ((int) preg_replace('/^\D*(\d+).*$/s', '$1', $this->state['known']['per_day'] ?? '0') >= 20) {
            $this->flag('Sends many parcels');
        }
        $asked = $this->state['asked'];
        // "Yes, yes" to "Where?" is no place.
        if ($asked === 'pickup' && ($r->isYes() || $r->isNo())) {
            return;
        }
        if (! in_array($asked, ['shop', 'pickup', 'per_day', 'goods'], true) || $asksPrice || $r->isGreeting() || isset($this->state['known'][$asked]) || $r->plain === '' || str_contains($r->text, '?') || $r->isThanks()) {
            return;
        }
        if ($asked === 'per_day') {
            $keep('per_day', $r->number() !== null ? (string) $r->number() : (preg_match('/\b(few|thorai|kahile kahi|kaile|ek dui|some|dherai|many|bharkhar|just start\w*|new|naya|chaina|xaina)\b/u', $r->plain) ? $r->text : null));

            return;
        }
        // "Nepal Tea House, Thamel, 12 parcels": the shop comes first.
        if ($asked === 'shop' && $this->took !== [] && ! in_array('shop', $this->took, true) && preg_match('/^([^,\d]{2,50}),/u', $r->text, $m) && ! (new Reader($m[1]))->isGreeting()) {
            $keep('shop', $m[1]);
        }
        if ($asked === 'shop' && $r->isAWish()) {
            return;
        }
        // "Kalanki, 9800000011": the number was taken already.
        $left = trim((string) preg_replace('/(?:\+?977[ \-]?)?9[678]\d(?:[ \-]?\d){7}/u', '', $r->text), " ,.;:\n-");
        // In the small talk it gets a remark for that.
        if ($asked === 'goods' && ! $this->state['wants']) {
            return;
        }
        // A bare question word is no answer.
        if (($this->took === [] || $asked === 'pickup') && $left !== '' && ! ($r->isQuestion() && $r->language() !== null && preg_match('/^(k|ke|kun|kasari|kina|kahile|what|how|when|why|which|who|can|do|does)\b/u', $r->plain))) {
            $keep($asked, $left);
        }
    }

    private function price(Reader $r, array $places): array
    {
        if ($r->namesSeveralWeights()) {
            return $this->person('Prices for several weights');
        }
        $kg = $r->kilos() ?? ($this->state['asked'] === 'to' ? $r->number() : null);
        // "Pokhara bata Kathmandu": the list has only prices from the valley.
        $written = array_column($places, 'as');
        $fromValley = false;
        foreach ($places as $i => $p) {
            $name = preg_quote(mb_strtolower($p['as']), '/');
            $from = preg_match("/(?:from {$name}|{$name} ?(?:bata|dekhi|देखि|बाट))(?![\\p{L}])/u", $r->plain) === 1;
            if ($from && $p['kind'] !== 'valley') {
                return $this->person('Sends from outside the valley');
            }
            if ($from) {
                $fromValley = true;
                unset($places[$i]);
            }
        }
        $places = array_values(array_unique(array_map(fn ($p) => [$p['kind'], $p['name']], $places), SORT_REGULAR));
        // In a pair of a valley place and a town, the valley is where it starts.
        if (count(array_filter($places, fn ($p) => $p[0] !== 'valley')) > 0) {
            $places = array_values(array_filter($places, fn ($p) => $p[0] !== 'valley'));
        }
        // "Our shop is in Bhaktapur, the price for Dolpa?": Bhaktapur is where it starts, not where the parcel goes.
        if ($places !== [] && $places[0][0] === 'valley' && $this->state['asked'] !== 'to' && ($r->tellsWhereItIs() && ! $fromValley || $r->namesAnotherPlace($written))) {
            if ($r->namesAnotherPlace($written)) {
                return $this->missed($this->line('no_place'), 'A place the price list does not have', 'to');
            }
            $places = [];
        }
        if ($places === [] && $kg !== null && $this->state['to'] !== []) {
            $places = $this->state['to'];
        }
        if ($kg !== null && ($kg <= 0 || $kg > self::MOST_KG)) {
            return $this->person('More than '.self::MOST_KG.' kilos');
        }
        if ($places === []) {
            $this->state['kg'] = $kg ?? $this->state['kg'];
            // It named some town that isn't in the list, or none at all.
            if ($r->namesAnotherPlace() || $this->state['asked'] === 'to' && ! $r->asksPrice() && $r->number() === null && preg_match('/\p{L}{4,}/u', (string) preg_replace('/\b(kilos?|grams?|kilograms?|hajur|jati|jasto|samma)\b/u', '', $r->plain))) {
                return $this->missed($this->line('no_place'), 'A place the price list does not have', 'to');
            }
            $this->state['asked'] = 'to';

            return $this->write([$this->fill($this->line('rates'))]);
        }
        foreach ($places as [$kind, $name]) {
            if ($kind === 'unsure') {
                return $this->person('The price to '.mb_convert_case($name, MB_CASE_TITLE));
            }
        }
        if (count($places) > 3) {
            return $this->person('Prices to many places');
        }
        if ($this->rates->count() === 0) {
            return $this->person('The price list could not be read');
        }
        $kg ??= $this->state['asked'] === 'to' ? $this->state['kg'] : null;
        $lines = array_map(fn ($p) => $this->priceLine($p, $kg), $places);
        $this->state['to'] = $places;
        $this->state['kg'] = $kg;
        $this->state['known']['prices'] = implode(', ', array_unique([...array_filter(explode(', ', $this->state['known']['prices'] ?? '')), ...array_map(fn ($p) => $p[0] === 'valley' ? 'Inside the valley' : mb_convert_case($p[1], MB_CASE_TITLE), $places)]));
        if ($this->talks() || in_array($this->state['asked'], ['to', 'site_ask'], true)) {
            $this->state['asked'] = null;
        }

        return $this->write([...$lines, $this->open(true)]);
    }

    private function priceLine(array $place, ?float $kg): string
    {
        [$kind, $name] = $place;
        $en = $this->lang() === 'en';
        $upTo = $kind === 'valley' ? $this->rates->valleyUpTo() : $this->rates->upTo($name);
        $weight = fn (float $x) => rtrim(rtrim(number_format($x, 2, '.', ''), '0'), '.');
        $size = $kg === null || $kg <= $upTo ? ($en ? 'up to '.$weight($upTo).' kg' : $weight($upTo).' kg samma') : $weight($kg).' kg';
        array_push($this->numbers, $upTo, $kg);
        if ($kind === 'valley') {
            $this->numbers[] = $p = $this->rates->valley($kg);

            return $en ? "Inside the valley, {$size}: Rs {$p}." : "Valley bhitra, {$size}: Rs {$p}.";
        }
        $p = $this->rates->outside($name, $kg);
        array_push($this->numbers, $p['branch'], $p['home']);
        $name = mb_convert_case($name, MB_CASE_TITLE);

        return $en ? "{$name}, {$size}: Rs {$p['branch']} to the branch, Rs {$p['home']} to the door." : "{$name}, {$size}: branch samma Rs {$p['branch']}, ghar samma Rs {$p['home']}.";
    }

    /** {rs}, {kg} and {places}, from the price list. */
    private function fill(string $text): string
    {
        array_push($this->numbers, $rs = $this->rates->valley(null), $kg = (int) $this->rates->valleyUpTo(), $places = $this->rates->count());

        return strtr($text, ['{rs}' => (string) $rs, '{kg}' => (string) $kg, '{places}' => $places === 0 ? ($this->lang() === 'en' ? 'many' : 'dherai') : (string) $places]);
    }

    private function fact(Reader $r): ?array
    {
        foreach ($this->sop['facts'] as $f) {
            if ($r->has((string) $f['words'])) {
                return $f;
            }
        }

        return null;
    }

    /** The one thing to ask next, or nothing. `$anew`: what was open is settled, so a parcel may be offered. */
    private function open(bool $anew = false): string
    {
        $s = &$this->state;
        if ($s['stage'] === 'ready' || $s['stage'] === 'later') {
            return '';
        }
        if ($s['wants']) {
            return $this->pickup();
        }
        if ($s['asked'] === 'try') {
            // It was asked already: the buttons stay, the question isn't repeated.
            $this->taps = Sop::TAPS['try'][$this->lang()];

            return '';
        }
        if ($this->talks()) {
            // It asked something of its own first. Its question was answered, and ours still stands.
            $this->taps = Sop::TAPS[$s['asked']][$this->lang()] ?? [];

            return '';
        }
        if (! $anew && $s['about'] === null && ! isset($s['known']['prices']) && ! isset($s['known']['customer']) && ($next = $this->next()) !== null) {
            return $this->ask($next);
        }
        if ($s['tries'] >= self::MOST_TRIES) {
            $s['asked'] = null;

            return '';
        }
        $s['tries']++;

        return $this->ask('try');
    }

    /** The next question of the small talk. None is asked twice. */
    private function next(): ?string
    {
        $k = $this->state['known'];
        $how = $k['how'] ?? '';
        foreach (['hello' => ! isset($k['goods']) && ! isset($k['shop']) && ! isset($k['said']) && ! isset($k['how']), 'goods' => ! isset($k['goods']), 'how' => ! isset($k['how']),
            'feel_own' => $how === 'The shop itself', 'feel_courier' => $how === 'Another courier'] as $key => $fits) {
            if ($fits && ! in_array($key, $this->state['did'], true)) {
                return $key;
            }
        }

        return null;
    }

    /** It said yes: only what the rider needs, one at a time. */
    private function pickup(): string
    {
        foreach ($this->sop['steps'] as $q) {
            if (($q['on'] ?? true) && ! isset($this->state['known'][$q['key']])) {
                $this->state['asked'] = $q['key'];

                return $q[$this->lang()];
            }
        }
        if ($this->state['place'] === 'site' && ! isset($this->state['known']['phone'])) {
            return $this->ask('phone');
        }
        $this->state['asked'] = null;
        $this->state['stage'] = 'ready';

        return $this->line($this->state['place'] === 'site' ? 'ready_call' : 'ready');
    }

    /** On the website nobody can write back, so without a number the talk ends with ours. */
    private function phone(): array
    {
        if ($this->state['missed'] === 0) {
            $done = $this->write([$this->line('phone')]);
            $done['state']['missed'] = 1;

            return $done;
        }
        $this->state['asked'] = null;
        $this->state['stage'] = 'ready';

        return $this->write([$this->line('ready_no_phone'), $this->personLine()], 'Said yes but left no number');
    }

    private function ask(string $what): string
    {
        $this->state['asked'] = $what;
        $this->taps = Sop::TAPS[$what][$this->lang()] ?? [];
        if (! in_array($what, self::SMALL, true)) {
            return $this->line($what);
        }
        $this->state['did'][] = $what;

        return $this->part($what)[$this->lang()];
    }

    private function later(): array
    {
        $this->state['stage'] = 'later';
        $this->state['asked'] = null;

        return $this->write([$this->line('later')], 'Not now');
    }

    private function missed(string $line, string $why, ?string $asked = null): array
    {
        $misses = $this->state['missed'] + 1;
        if ($misses >= 2) {
            return $this->person($why);
        }
        if ($asked !== null) {
            $this->state['asked'] = $asked;
        }
        $done = $this->write([$line, $this->state['asked'] === 'to' ? '' : $this->open()]);
        $done['state']['missed'] = $misses;

        return $done;
    }

    private function person(string $why): array
    {
        $this->state['stage'] = 'person';
        $this->state['asked'] = null;
        $this->flag($why);
        $site = $this->state['place'] === 'site';

        return $this->write([$this->line($site ? 'person_call' : 'person'), $site && ! isset($this->state['known']['phone']) ? $this->line('phone') : '', $this->personLine()], $why);
    }

    private function stop(string $why = 'Said STOP'): array
    {
        $this->state['stage'] = 'stopped';
        $this->state['asked'] = null;

        return $this->write([$this->line('stop')], $why);
    }

    private function flag(string $what): void
    {
        $this->state['flags'] = array_values(array_unique([...$this->state['flags'], $what]));
    }

    private function personLine(): string
    {
        ['name' => $name, 'phone' => $phone] = $this->sop['person'];

        return $phone === '' ? '' : strtr($this->line('person_is'), ['{who}' => $name !== '' ? $name : ($this->lang() === 'en' ? 'our team' : 'Hamro team'), '{phone}' => $phone]);
    }

    private function line(string $key): string
    {
        return Sop::LINES[$key][$this->lang()];
    }

    private function lang(): string
    {
        return $this->state['lang'] ?? 'ne';
    }

    private function silent(string $why): array
    {
        return ['state' => $this->state, 'reply' => null, 'taps' => [], 'why' => $why];
    }

    /** @param list<string> $lines @param list<string> $known texts of the page that may carry numbers */
    private function write(array $lines, ?string $why = null, array $known = []): array
    {
        $lines = array_values(array_filter($lines));
        if (! $this->state['greeted'] && $this->state['stage'] !== 'stopped') {
            array_unshift($lines, $this->sop['greeting'][$this->lang()]);
        }
        $this->state['greeted'] = true;
        $reply = implode("\n", $lines);
        if ($reply === '') {
            $this->state['taps'] = $this->taps;

            return ['taps' => $this->taps] + $this->silent('Nothing to add');
        }
        $texts = [$this->sop['greeting'], ...array_column($this->sop['steps'], $this->lang()), ...$known, $this->sop['person']['phone'], $this->sop['person']['name']];
        $wrong = self::check($reply, $this->numbers, array_merge(...array_map(fn ($t) => (array) $t, $texts)));
        if ($wrong !== null) {
            $this->state['stage'] = 'person';
            $this->flag($wrong);

            return $this->silent($wrong);
        }
        $this->state['replies']++;
        $this->state['missed'] = 0;
        $this->state['taps'] = $this->taps;
        $this->state['why'] = $why ?? ($this->state['stage'] === 'ready' ? 'Ready for a pickup' : null);

        return ['state' => $this->state, 'reply' => $reply, 'taps' => $this->taps, 'why' => $this->state['why']];
    }

    /** The last look at every answer: each number in it has to come from the price list or the page. */
    public static function check(string $reply, array $numbers, array $texts): ?string
    {
        $may = array_map(fn ($n) => (float) $n, array_filter($numbers, fn ($n) => $n !== null));
        foreach ($texts as $t) {
            preg_match_all('/\d+(?:\.\d+)?/', (string) $t, $m);
            array_push($may, ...array_map(floatval(...), $m[0]));
        }
        preg_match_all('/\d+(?:\.\d+)?/', str_replace(',', '', $reply), $m);
        foreach ($m[0] as $n) {
            if (! in_array((float) $n, $may, true)) {
                return "It was going to write {$n}, which isn't in the price list or on its page";
            }
        }
        if (preg_match('~https?://|www\.~i', $reply)) {
            return 'It was going to write a link';
        }

        return mb_strlen($reply) > 700 ? 'Its answer was too long' : Sop::wrong($reply);
    }
}
