<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

/** Runs the made-up chats through the agent and says what went otherwise than it should. Nothing is kept. */
final class Examples
{
    /** @return list<array> */
    public static function all(): array
    {
        return json_decode((string) file_get_contents(resource_path('agents/lead-chats.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array{chats:int, right:int, prices:int, wrong_prices:int, rows:list<array>} */
    public static function run(array $sop, RateBook $rates): array
    {
        $rows = [];
        $prices = $wrongPrices = 0;
        foreach (self::all() as $x) {
            $agent = new LeadAgent($sop, $rates);
            $state = ['place' => $x['place'] ?? 'whatsapp'] + (isset($x['after']) ? Opener::state($x['after'], 'Made-up shop') : LeadAgent::START);
            $talk = isset($x['after']) ? [['way' => 'note', 'text' => 'After our first message to it']] : [];
            foreach ($x['says'] as $say) {
                $a = $agent->answer($state, $say);
                $state = $a['state'];
                $talk[] = ['way' => 'in', 'text' => $say];
                $talk[] = $a['reply'] === null ? ['way' => 'note', 'text' => "Writes nothing. {$a['why']}."] : ['way' => 'out', 'text' => $a['reply']];
            }
            $out = implode("\n", array_column(array_filter($talk, fn ($t) => $t['way'] === 'out'), 'text'));
            preg_match_all('/Rs (\d+)/', $out, $m);
            $said = array_map(intval(...), $m[1]);
            // Worked out again from the list, apart from how the agent did it.
            $should = [];
            foreach ($x['price'] as [$place, $kg]) {
                array_push($should, ...($place === 'VALLEY' ? [$rates->valley($kg)] : array_values($rates->outside($place, $kg))));
            }
            $wrong = [];
            if ($said !== $should) {
                $wrong[] = 'Said Rs '.(implode(', ', $said) ?: 'nothing').' where the list says Rs '.(implode(', ', $should) ?: 'nothing');
                $wrongPrices++;
            }
            $prices += count($said);
            if ($state['stage'] !== $x['stage']) {
                $wrong[] = "Ended as {$state['stage']}, not {$x['stage']}";
            }
            foreach ($x['known'] ?? [] as $key => $value) {
                if (($state['known'][$key] ?? null) !== $value) {
                    $wrong[] = "Noted {$key} as ".json_encode($state['known'][$key] ?? null, JSON_UNESCAPED_UNICODE).", not {$value}";
                }
            }
            foreach ($x['has'] ?? [] as $words) {
                str_contains($out, $words) || $wrong[] = "Didn't say {$words}";
            }
            foreach ($x['not'] ?? [] as $words) {
                str_contains($out, $words) && $wrong[] = "Said {$words}";
            }
            $rows[] = ['name' => $x['name'], 'stage' => $state['stage'], 'why' => $state['why'], 'wrong' => $wrong, 'talk' => $talk];
        }

        return ['chats' => count($rows), 'right' => count(array_filter($rows, fn ($r) => $r['wrong'] === [])), 'prices' => $prices, 'wrong_prices' => $wrongPrices, 'rows' => $rows];
    }
}
