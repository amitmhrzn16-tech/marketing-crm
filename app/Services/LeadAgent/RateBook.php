<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

/** The website's price list. A place it isn't sure of has no price, so a person gives it. */
final class RateBook
{
    /** Said for the valley. In the list these have a branch of their own, or stand for a town far away too. */
    private const VALLEY = ['KATHMANDU', 'KTM', 'LALITPUR', 'BHAKTAPUR', 'CHABAHIL', 'KALANKI', 'NEWROAD', 'NEW ROAD', 'KOTESHWOR', 'BANESHWOR', 'BANESHWAR', 'THAMEL', 'BALAJU', 'BOUDHA', 'JORPATI', 'KIRTIPUR', 'SATDOBATO', 'KAPAN', 'SWOYAMBHU', 'NAYA THIMI', 'THIMI', 'PUTALISADAK', 'RATNAPARK', 'JAWALAKHEL', 'PULCHOWK', 'KUPONDOLE', 'GONGABU', 'INSIDE VALLEY', 'INSIDE THE VALLEY', 'VALLEY BHITRA', 'VALLEY VITRA'];

    /** In the valley or at its edge, or a name two places share: a person says which price it is. */
    private const UNSURE = ['PATAN', 'GODAWARI', 'GAUSHALA', 'BASUNDHARA', 'MAHARAJGUNJ', 'BANSBARI', 'BUDHANILKANTHA', 'THANKOT', 'SANKHU', 'LUBHU', 'CHAPAGAUN', 'PHARPING', 'SUNDARIJAL', 'NAGARKOT', 'KAVRESTHALI', 'SURYABINAYAK', 'NAYA BUSPARK', 'GAIR BAZAR', 'KAMAL BAZAR', 'TATOPANI', 'KALYANPUR', 'NEPALTAR'];

    /** How people write some of them. */
    private const ALSO = ['POKHRA' => 'POKHARA', 'BIRGANJ' => 'BIRGUNJ', 'NEPALGANJ' => 'NEPALGUNJ', 'DHANGADI' => 'DHANGADHI', 'ITAHARY' => 'ITAHARI', 'BIRTAMODE' => 'BIRTAMOD', 'HETAUNDA' => 'HETAUDA', 'NARAYANGADH' => 'NARAYANGHAT', 'BHAIRAWA' => 'BHAIRAHAWA',
        'काठमाडौं' => 'KATHMANDU', 'काठमाण्डौ' => 'KATHMANDU', 'पोखरा' => 'POKHARA', 'बुटवल' => 'BUTWAL', 'विराटनगर' => 'BIRATNAGAR', 'धरान' => 'DHARAN', 'इटहरी' => 'ITAHARI', 'चितवन' => 'CHITWAN'];

    /** @var array<string, string> what is written => the list's own name */
    private array $names = [];

    /** @param array<string, array{branch:float, home:float, kg:float}> $rates */
    public function __construct(private readonly array $rates, private readonly array $valley)
    {
        // The website gives Chitwan and Dang their branch's price as well.
        foreach (['ILAM' => 'ILAM BAZAR', 'CHITWAN' => 'NARAYANGHAT', 'DANG' => 'GHORAHI'] as $as => $name) {
            if (isset($rates[$name])) {
                $this->names[$as] = $name;
            }
        }
        foreach (array_keys($rates) as $name) {
            $this->names[$name] = $name;
            $short = preg_replace('/ (BAZAR|BAZAAR)$/', '', (string) $name);
            if ($short !== $name && mb_strlen($short) >= 5 && ! isset($rates[$short])) {
                $this->names[$short] ??= $name;
            }
        }
    }

    /** The list as the website gives it. A place without both prices, or priced another way, is left out. */
    public static function read(array $rows, array $valley): self
    {
        $rates = [];
        foreach ($rows as $r) {
            $kind = ['express_branch' => 'branch', 'express_home' => 'home'][$r['service_type'] ?? ''] ?? null;
            if ($kind === null || ! ($r['active'] ?? true) || ($r['additional_kg_mode'] ?? '') !== 'base_multiply' || (float) ($r['base_rate'] ?? 0) <= 0 || (float) ($r['base_kg_limit'] ?? 0) <= 0) {
                continue;
            }
            $rates[mb_strtoupper(trim((string) $r['to_location']))][$kind] = (float) $r['base_rate'];
            $rates[mb_strtoupper(trim((string) $r['to_location']))]['kg'] = (float) $r['base_kg_limit'];
        }

        return new self(array_filter($rates, fn ($r) => isset($r['branch'], $r['home'])), $valley);
    }

    public function count(): int
    {
        return count($this->rates);
    }

    /**
     * The places a message names, longest name first, each word once.
     *
     * @return list<array{name:string, kind:string, at:int, as:string}> kind: valley, outside or unsure
     */
    public function find(string $text): array
    {
        $text = ' '.trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtoupper($text))).' ';
        foreach (self::ALSO as $as => $name) {
            $text = (string) preg_replace('/(?<= )'.$as.'(?=(मा|बाट|सम्म|को)? )/u', $name, $text);
        }
        $known = array_fill_keys(self::UNSURE, 'unsure') + array_fill_keys(self::VALLEY, 'valley') + array_fill_keys(array_keys($this->names), 'outside');
        uksort($known, fn ($a, $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));
        $found = [];
        foreach ($known as $name => $kind) {
            while (($at = mb_strpos($text, " {$name}")) !== false && preg_match('/^(| ?मा| ?बाट| ?सम्म| ?को) /u', mb_substr($text, $at + 1 + mb_strlen((string) $name), 6)) === 1) {
                $found[] = ['name' => $kind === 'outside' ? $this->names[$name] : (string) $name, 'kind' => $kind, 'at' => $at, 'as' => (string) $name];
                $text = mb_substr($text, 0, $at).' '.str_repeat('#', mb_strlen((string) $name)).mb_substr($text, $at + 1 + mb_strlen((string) $name));
            }
        }
        usort($found, fn ($a, $b) => $a['at'] <=> $b['at']);

        return $found;
    }

    /** Outside the valley every kilo that is started above the first ones costs the full price again, as on the website. @return array{branch:int, home:int} */
    public function outside(string $name, ?float $kg): array
    {
        $r = $this->rates[$name];
        $times = 1 + (int) ceil(max(0, ($kg ?? 0) - $r['kg']));

        return ['branch' => (int) round($r['branch'] * $times), 'home' => (int) round($r['home'] * $times)];
    }

    public function upTo(string $name): float
    {
        return $this->rates[$name]['kg'];
    }

    public function valley(?float $kg): int
    {
        return (int) ($this->valley['base'] + ceil(max(0, ($kg ?? 0) - $this->valley['up_to_kg'])) * $this->valley['extra_kg']);
    }

    public function valleyUpTo(): float
    {
        return (float) $this->valley['up_to_kg'];
    }
}
