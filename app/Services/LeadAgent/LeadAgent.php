<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

/**
 * Writes the next answer in a lead's chat, from the SOP page and the price list. It has no
 * way to send anything: it takes words and gives words back.
 *
 * `state`: known (the answers so far), asked (the open question), stage, lang, replies,
 * missed (in a row), to and kg (of the last price), greeted, why.
 */
final class LeadAgent
{
    public const START = ['known' => [], 'asked' => null, 'stage' => 'asking', 'lang' => null, 'replies' => 0, 'missed' => 0, 'to' => [], 'kg' => null, 'greeted' => false, 'why' => null];

    /** More kilos than this and a person gives the price. */
    private const MOST_KG = 30;

    private array $state = self::START;

    private array $numbers = [];

    public function __construct(private readonly array $sop, private readonly RateBook $rates) {}

    /** @return array{state:array, reply:?string, why:?string} `why` is set when nothing is written or a person has to answer */
    public function answer(array $state, string $text): array
    {
        $this->state = $state + self::START;
        $this->numbers = [];
        if ($this->state['stage'] === 'stopped') {
            return $this->silent('Said STOP');
        }
        if ($this->state['stage'] === 'person') {
            return $this->silent('A person answers this chat');
        }
        $r = new Reader($text);
        $this->state['lang'] = $r->language() ?? $this->state['lang'];
        if ($r->isStop()) {
            $this->state['stage'] = 'stopped';

            return $this->write([$this->line('stop')], 'Said STOP');
        }
        if ($this->state['replies'] >= $this->sop['most_replies']) {
            return $this->person('The chat got long');
        }
        if ($r->asksIfAi()) {
            return $this->write([$this->line('ai'), $this->open()]);
        }
        $fact = $this->fact($r);
        $asksNumber = $fact !== null && preg_match('/\d{7}/', $fact['en']) === 1;
        $why = $r->forPerson($this->sop['hand_over']);
        if ($why !== null && ! ($asksNumber && $why === 'Asks for a person') && ! ($why === 'Money or an account' && $fact !== null && $r->asksWhenCodIsPaid())) {
            return $this->person($why);
        }

        $places = $this->rates->find($r->text);
        if ($fact === null && $r->asksHowLong()) {
            return $this->person('How long delivery takes');
        }
        $towns = array_filter($places, fn ($p) => $p['kind'] !== 'valley') !== [];
        $asksPrice = $fact === null && ($r->asksPrice()
            || $this->state['asked'] === 'to' && ($places !== [] || $r->kilos() !== null || $r->number() !== null)
            // No word of a price, but there is nothing else it can mean.
            || $places !== [] && $r->kilos() !== null
            || $towns && $r->asksIfItGoesThere() && ! $r->tellsWhereItIs()
            || $towns && in_array($this->state['asked'], [null, 'to'], true) && $this->state['greeted'] && str_word_count($r->plain) <= 4);
        $this->learn($r, $asksPrice);
        if ($asksPrice) {
            return $this->price($r, $places);
        }
        if ($fact !== null) {
            $phone = $this->sop['person']['phone'];
            // The fact itself does when it has the same number.
            $own = $asksNumber && $phone !== '' && ! str_contains($fact[$this->lang()], $phone) ? [$this->personLine()] : [];

            return $this->write([...($own ?: [$fact[$this->lang()]]), $this->open()], known: [$fact['en'], $fact['ne']]);
        }
        if ($r->isGreeting() || $r->plain === '' && $r->text !== '') {
            return $this->write([$this->open()]);
        }
        if ($this->state['asked'] === 'to') {
            return $this->missed($this->line('no_place'), 'A place the price list does not have');
        }
        if ($this->took !== []) {
            return $this->write([$this->open()]);
        }
        if ($r->isThanks()) {
            return $this->write([$this->open()]);
        }
        // The first thing a lead writes may be anything: it gets the greeting and the first question.
        if (! $this->state['greeted'] && ! str_contains($r->text, '?')) {
            return $this->write([$this->open()]);
        }

        return $this->missed($this->line('again'), 'A question it has no answer for');
    }

    /** What it would write first to somebody who asked for a pickup on the website. */
    public function first(array $known, ?string $lang = null): array
    {
        $this->state = ['known' => array_filter($known, fn ($v) => filled($v)), 'lang' => $lang] + self::START;
        $this->numbers = [];

        return $this->write([$this->line('site'), $this->open()]);
    }

    /** @var list<string> the questions this message answered */
    private array $took = [];

    private function learn(Reader $r, bool $asksPrice): void
    {
        $this->took = [];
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
        $asked = $this->state['asked'];
        if ($asked === null || $asked === 'to' || $asksPrice || $r->isGreeting() || isset($this->state['known'][$asked]) || $r->plain === '' || str_contains($r->text, '?')) {
            return;
        }
        if ($r->isThanks()) {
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
        // A bare question word is no answer. "Hamro shop ko naam" was read above already.
        if ($this->took === [] && ! ($r->isQuestion() && $r->language() !== null && preg_match('/^(k|ke|kun|kasari|kina|kahile|what|how|when|why|which|who|can|do|does)\b/u', $r->plain))) {
            $keep($asked, $r->text);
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

            return $this->write([$this->line('ask_to')]);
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
        $this->state['asked'] = null;

        return $this->write([...$lines, $this->open()]);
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

    private function fact(Reader $r): ?array
    {
        foreach ($this->sop['facts'] as $f) {
            if ($r->has((string) $f['words'])) {
                return $f;
            }
        }

        return null;
    }

    /** The next open question, or the last word when all are answered. */
    private function open(): string
    {
        foreach ($this->sop['steps'] as $s) {
            if (($s['on'] ?? true) && ! isset($this->state['known'][$s['key']])) {
                $this->state['asked'] = $s['key'];

                return $s[$this->lang()];
            }
        }
        if (! isset($this->state['known']['prices'])) {
            $this->state['asked'] = 'to';

            return $this->line('ask_to');
        }
        $this->state['asked'] = null;
        if ($this->state['stage'] === 'ready') {
            return '';
        }
        $this->state['stage'] = 'ready';
        $this->state['why'] = 'Ready for a pickup';

        return $this->line('ready');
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

        return $this->write([$this->line('person'), $this->personLine()], $why);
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
        return ['state' => $this->state, 'reply' => null, 'why' => $why];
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
            return $this->silent('Nothing to add');
        }
        $texts = [$this->sop['greeting'], ...array_column($this->sop['steps'], $this->lang()), ...$known, $this->sop['person']['phone'], $this->sop['person']['name']];
        $wrong = self::check($reply, $this->numbers, array_merge(...array_map(fn ($t) => (array) $t, $texts)));
        if ($wrong !== null) {
            $this->state['stage'] = 'person';

            return $this->silent($wrong);
        }
        $this->state['replies']++;
        $this->state['missed'] = 0;
        $this->state['why'] = $why ?? ($this->state['stage'] === 'ready' ? 'Ready for a pickup' : null);

        return ['state' => $this->state, 'reply' => $reply, 'why' => $this->state['why']];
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
