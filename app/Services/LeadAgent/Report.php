<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

/** What a finished talk comes to, for the team: who it is, what it wanted, and what to watch out for. */
final class Report
{
    /** Flags that can't wait, and good signs. Every other one is worth knowing. */
    private const SERIOUS = ['A complaint', 'Money or an account', 'Tried to change its rules', 'Said yes but left no number'];

    private const GOOD = ['Sends many parcels'];

    /**
     * @param list<array{way:string, text:string}> $messages
     * @return array{title:string, heat:string, serious:list<string>, flags:list<string>, good:list<string>, facts:list<array{0:string, 1:string}>, summary:string, talk:string, next:string, lead:bool}
     */
    public static function of(array $state, array $messages): array
    {
        $s = $state + LeadAgent::START;
        $k = $s['known'];
        $all = $s['flags'];
        if ($s['why'] === 'Said yes but left no number') {
            $all[] = $s['why'];
        }
        if ($s['place'] === 'site' && ! isset($k['phone']) && ! isset($k['customer']) && ! in_array('Said yes but left no number', $all, true)) {
            $all[] = 'Left no number';
        }
        $all = array_values(array_unique($all));
        $serious = array_values(array_intersect($all, self::SERIOUS));
        $good = array_values(array_intersect($all, self::GOOD));
        $wants = (bool) $s['wants'];
        $heat = match (true) {
            $s['stage'] === 'stopped' => 'Said STOP',
            $serious !== [] => 'Look at this first',
            $wants => 'Hot',
            isset($k['customer']) => 'A customer, not a shop',
            isset($k['prices']) || isset($k['problem']) || isset($k['how']) || isset($k['said']) => 'Warm',
            $s['stage'] === 'person' => 'Waits for a person',
            default => 'Cold',
        };
        $who = $k['shop'] ?? $k['phone'] ?? 'A visitor';

        return [
            'title' => ($s['place'] === 'site' ? 'Website chat' : 'Chat').": {$who}", 'heat' => $heat,
            'serious' => $serious, 'flags' => array_values(array_diff($all, $serious, $good)), 'good' => $good,
            'facts' => array_values(array_filter(array_map(fn ($x) => isset($k[$x[0]]) ? [$x[1], (string) $k[$x[0]]] : null,
                [['phone', 'Mobile'], ['shop', 'Shop'], ['pickup', 'Pickup place'], ['per_day', 'Parcels a day'], ['goods', 'Sells'], ['how', 'Who delivers now'], ['problem', 'Problem'], ['goes', 'Sends'], ['prices', 'Asked the price to'], ['said', 'Also wrote']]))),
            'summary' => self::summary($s, $k, $wants), 'talk' => self::talk($messages),
            'next' => match (true) {
                $s['stage'] === 'stopped' => "Don't write to this shop again.",
                in_array('A complaint', $serious, true) => 'Call today and sort out the complaint.',
                in_array('Money or an account', $serious, true) => 'Check the money question, then call. Change no account from a chat.',
                $wants && isset($k['phone']) => 'Call to arrange the first pickup.',
                isset($k['phone']) => 'Call and answer what is open.',
                $s['place'] === 'site' => 'No number, so there is nothing to call. Watch for the same shop again.',
                default => 'Answer in the chat.',
            },
            // Somebody who only looked for a parcel needs nobody.
            'lead' => ! (isset($k['customer']) && $all === [] && ! $wants),
        ];
    }

    private static function summary(array $s, array $k, bool $wants): string
    {
        $lines = [];
        if (isset($k['customer'])) {
            $lines[] = 'Asked where a parcel is, and got the way to track it.';
        }
        if (isset($k['problem'])) {
            $lines[] = 'Its trouble with delivery: '.rtrim((string) $k['problem'], '.').'.';
        }
        if (isset($k['how']) && ! isset($k['problem'])) {
            $lines[] = "Who delivers now: {$k['how']}.";
        }
        if (isset($k['prices'])) {
            $lines[] = "Got the price to {$k['prices']}.";
        }
        $lines[] = match (true) {
            $s['stage'] === 'stopped' => 'Asked us not to write again.',
            $s['stage'] === 'person' => "The agent stopped and left it to a person: {$s['why']}.",
            $wants => 'Said yes to testing us with one parcel.',
            $s['stage'] === 'later' => 'Said not now.',
            $s['tries'] > 0 => "Didn't answer whether it wants to test one parcel.",
            default => 'Left before saying what it wants.',
        };

        return implode(' ', $lines);
    }

    private static function talk(array $messages): string
    {
        $lines = [];
        foreach ($messages as $m) {
            if ($m['way'] !== 'note') {
                // A card or account number somebody typed stays out of Slack.
                $lines[] = ($m['way'] === 'in' ? 'Shop: ' : 'Agent: ').preg_replace('/(?<!\d)\d(?:[ \-]?\d){11,18}(?!\d)/', '[long number]', str_replace("\n", ' ', $m['text']));
            }
        }

        return implode("\n", $lines);
    }
}
