<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Refused;
use App\Support\AdCheck;
use App\Support\AdFile;
use PHPUnit\Framework\TestCase;

/** Every ad and sum here is made up. */
class AdCheckTest extends TestCase
{
    private static function ad(string $name, array $long, ?array $week = null, array $more = []): array
    {
        $n = fn (array $x) => $x + ['spend' => 0.0, 'seen' => 0, 'reach' => 0, 'clicks' => 0, 'chats' => 0, 'leads' => 0, 'calls' => 0, 'site' => 0];

        return $more + ['id' => $name, 'name' => $name, 'campaign' => 'Shops', 'set' => 'Valley', 'on' => true, 'aim' => 'chats', 'learning' => null, 'long' => $n($long), 'week' => $week === null ? null : $n($week)];
    }

    private static function marks(array $check): array
    {
        return array_column($check['ads'], 'mark', 'name');
    }

    public function test_money_for_nothing_is_waste_only_when_it_is_no_bad_luck(): void
    {
        $good = self::ad('good', ['spend' => 3000, 'chats' => 30, 'clicks' => 300]);
        $c = AdCheck::of([$good, self::ad('none', ['spend' => 600, 'clicks' => 10]), self::ad('young', ['spend' => 250, 'clicks' => 10])], [], 'NPR');
        $this->assertSame(['good' => 'good', 'none' => 'nothing', 'young' => 'early'], self::marks($c));
        $this->assertSame(600.0, $c['waste']);
        $this->assertSame('Rs 600 spent and no chat. Your other ads pay about Rs 108 for one chat.', $c['fixes'][0]['why']);
        $this->assertSame(250.0, $c['unjudged']);
        // Ten for the money of fifteen can be luck. Ten for the money of thirty can't.
        $this->assertSame('good', self::marks(AdCheck::of([$good, self::ad('a', ['spend' => 1500, 'chats' => 10])], [], 'NPR'))['a']);
        $dear = AdCheck::of([$good, self::ad('a', ['spend' => 3000, 'chats' => 10])], [], 'NPR');
        $this->assertSame('dear', self::marks($dear)['a']);
        $this->assertSame(2000.0, $dear['waste']);
    }

    public function test_his_own_most_goes_before_the_other_ads(): void
    {
        $ads = [self::ad('only', ['spend' => 900, 'chats' => 2])];
        $this->assertSame(['only' => 'unset'], self::marks(AdCheck::of($ads, [], 'NPR')));
        $c = AdCheck::of($ads, ['chats' => 100.0], 'NPR');
        $this->assertSame(['only' => 'dear'], self::marks($c));
        $this->assertSame(700.0, $c['waste']);
        $this->assertStringContainsString('You set Rs 100 as the most for one chat.', $c['fixes'][0]['why']);
    }

    public function test_an_ad_is_only_held_against_ads_with_the_same_aim(): void
    {
        $c = AdCheck::of([self::ad('chat', ['spend' => 3000, 'chats' => 30]), self::ad('form', ['spend' => 900, 'leads' => 0], null, ['aim' => 'leads']), self::ad('boost', ['spend' => 2000, 'clicks' => 900], null, ['aim' => 'clicks'])], [], 'NPR');
        $this->assertSame(['chat' => 'unset', 'boost' => 'not judged', 'form' => 'unset'], self::marks($c));
        $this->assertSame(0.0, $c['waste']);
        $this->assertSame('aim', $c['fixes'][0]['kind']);
        $this->assertStringStartsWith('Rs 2,000, 34% of it', $c['fixes'][0]['why']);
    }

    public function test_a_tired_ad_falls_and_is_seen_by_the_same_people(): void
    {
        $long = ['spend' => 4000, 'seen' => 40000, 'reach' => 11000, 'clicks' => 700, 'chats' => 40];
        $week = ['spend' => 1000, 'seen' => 10000, 'reach' => 4000, 'clicks' => 100, 'chats' => 4];
        $c = AdCheck::of([self::ad('a', $long, $week)], ['chats' => 200.0], 'NPR');
        $this->assertSame('tired', $c['ads'][0]['mark']);
        $this->assertSame(1, $c['tired']);
        $this->assertSame('50% fewer people tap it than in the weeks before. One chat went from Rs 83 to Rs 250. The same person saw it 2.5 times in 7 days.', $c['fixes'][0]['why']);
        // The same fall, but hardly anybody saw it twice: a new picture wouldn't mend that.
        $this->assertSame('slipping', AdCheck::of([self::ad('a', ['reach' => 36000] + $long, ['reach' => 9500] + $week)], ['chats' => 200.0], 'NPR')['ads'][0]['mark']);
        // Switched off: it can't get tired. Too few views, or no week: nothing is said.
        $this->assertSame('good', AdCheck::of([self::ad('a', $long, $week, ['on' => false])], ['chats' => 200.0], 'NPR')['ads'][0]['mark']);
        $this->assertSame('good', AdCheck::of([self::ad('a', $long, ['seen' => 900] + $week)], ['chats' => 200.0], 'NPR')['ads'][0]['mark']);
        $none = AdCheck::of([self::ad('a', $long)], ['chats' => 200.0], 'NPR');
        $this->assertSame(['good', false], [$none['ads'][0]['mark'], $none['compared']]);
        // Steady, and seen three times: still good, and worth a warning.
        $this->assertSame('often', AdCheck::of([self::ad('a', $long, ['clicks' => 175, 'chats' => 10, 'reach' => 3000] + $week)], ['chats' => 200.0], 'NPR')['ads'][0]['mark']);
    }

    public function test_people_who_tap_and_do_not_write(): void
    {
        $c = AdCheck::of([self::ad('usual', ['spend' => 3000, 'chats' => 40, 'clicks' => 200]), self::ad('quiet', ['spend' => 700, 'chats' => 8, 'clicks' => 160])], [], 'NPR');
        $this->assertSame('silent', self::marks($c)['quiet']);
        $this->assertSame('Of 100 people who tap it, 5 write. In your other ads 20 do.', $c['fixes'][0]['why']);
    }

    public function test_the_account_as_a_whole(): void
    {
        $c = AdCheck::of([self::ad('big', ['spend' => 9000, 'chats' => 90], null, ['learning' => 'limited']), self::ad('b', ['spend' => 200, 'chats' => 2], null, ['learning' => 'limited', 'set' => 'Pokhara']), self::ad('c', ['spend' => 300, 'chats' => 3]), self::ad('old', ['spend' => 50], null, ['on' => false, 'learning' => 'limited', 'set' => 'Old'])], [], 'NPR');
        $this->assertSame(['learning', 'one'], array_column($c['fixes'], 'kind'));
        $this->assertSame('2 ad sets get too few results to learn', $c['fixes'][0]['title']);
        $this->assertStringContainsString('"big" takes 95%', $c['fixes'][1]['why']);
        $empty = AdCheck::of([], [], 'USD');
        $this->assertSame([0.0, 0.0, [], []], [$empty['spent'], $empty['waste'], $empty['fixes'], $empty['ads']]);
        $this->assertSame(['Rs 12,34,567', 'Rs 950', 'USD 12.50', 'USD 1,234,567'], [AdCheck::money(1234567, 'NPR'), AdCheck::money(950, 'NPR'), AdCheck::money(12.5, 'USD'), AdCheck::money(1234567, 'USD')]);
    }

    private const HEAD = 'Reporting starts,Reporting ends,Campaign name,Ad set name,Ad name,Ad delivery,Results,Result indicator,Cost per results,Amount spent (NPR),Impressions,Reach,Link clicks';

    private const CHAT = 'actions:onsite_conversion.messaging_conversation_started_7d';

    public function test_an_exported_table_is_read_also_for_ads_that_brought_nothing(): void
    {
        $csv = "\u{FEFF}".self::HEAD."\n2026-12-01,2026-12-28,,,,,,,,\"12,500.50\",1,1,1\n"
            .'2026-12-01,2026-12-28,Shops,Valley,"Momo, fast",active,30,'.self::CHAT.",100,\"3,000.50\",40000,11000,500\n"
            ."2026-12-01,2026-12-28,Shops,Valley,Silent one,inactive,,,,900,8000,6000,40\n"
            ."2026-12-01,2026-12-28,Boost,All,Boosted,learning limited,120,actions:link_click,5,600,9000,7000,120\n"
            ."2026-12-01,2026-12-28,Other,X,Nobody knows,active,—,,,100,900,800,3\n";
        $r = AdFile::read([AdFile::csv($csv)]);
        $this->assertSame(['NPR', '2026-12-01', '2026-12-28'], [$r['currency'], $r['from'], $r['to']]);
        $this->assertSame(['Momo, fast' => 'chats', 'Silent one' => 'chats', 'Boosted' => 'clicks', 'Nobody knows' => 'unknown'], array_column($r['ads'], 'aim', 'name'));
        $this->assertSame([3000.5, 40000, 11000, 500, 30], array_map(fn ($k) => $r['ads'][0]['long'][$k], ['spend', 'seen', 'reach', 'clicks', 'chats']));
        $this->assertSame([0, false], [$r['ads'][1]['long']['chats'], $r['ads'][1]['on']]);
        $this->assertSame(['limited', true, null], [$r['ads'][2]['learning'], $r['ads'][2]['on'], $r['ads'][2]['week']]);
        $c = AdCheck::of($r['ads'], [], 'NPR');
        $this->assertSame(['nothing', 'unknown'], [self::marks($c)['Silent one'], self::marks($c)['Nobody knows']]);
        $this->assertSame([900.0, 0.0], [$c['waste'], $c['waste_running']]);
    }

    public function test_two_files_are_put_side_by_side_by_their_days(): void
    {
        $row = fn (string $from, string $rest) => "{$from},2026-12-28,Shops,Valley,One,active,{$rest}\n";
        $long = AdFile::csv(self::HEAD."\n".$row('2026-12-01', '40,'.self::CHAT.',100,4000,40000,11000,700'));
        $week = AdFile::csv(self::HEAD."\n".$row('2026-12-22', '4,'.self::CHAT.',250,1000,10000,4000,100'));
        $r = AdFile::read([$week, $long]);
        $this->assertSame(['2026-12-01', '2026-12-22', 4000.0, 1000.0], [$r['from'], $r['week_from'], $r['ads'][0]['long']['spend'], $r['ads'][0]['week']['spend']]);
        $this->assertSame('tired', AdCheck::of($r['ads'], ['chats' => 200.0], 'NPR')['ads'][0]['mark']);
        $this->expectException(Refused::class);
        AdFile::read([$long, $long]);
    }

    public function test_rows_split_by_day_add_up_but_people_do_not(): void
    {
        $r = AdFile::read([AdFile::csv(self::HEAD."\n2026-12-01,2026-12-01,S,V,One,active,2,".self::CHAT.",50,100,1000,900,10\n2026-12-02,2026-12-02,S,V,One,active,,,,50,500,450,5\n")]);
        $this->assertSame([1, 150.0, 1500, null, 2], [count($r['ads']), $r['ads'][0]['long']['spend'], $r['ads'][0]['long']['seen'], $r['ads'][0]['long']['reach'], $r['ads'][0]['long']['chats']]);
    }

    public function test_a_wrong_file_says_what_to_do(): void
    {
        foreach (["a,b\n1,2\n" => 'Amount spent', "Campaign name,Amount spent (USD)\nX,5\n" => 'tab "Ads"', "Ad name,Amount spent\nX,5\n" => 'currency', "Ad name,Amount spent (USD)\n,5\n" => 'No ad'] as $csv => $says) {
            try {
                AdFile::read([AdFile::csv($csv)]);
                $this->fail($csv);
            } catch (Refused $e) {
                $this->assertStringContainsString($says, $e->getMessage());
            }
        }
        $this->assertSame([1234.5, 1234.5, 123456.0, 12.5, null, null], array_map(AdFile::number(...), ['1,234.50', '1.234,50', '1,23,456', '12,5', '—', '']));
        $this->assertSame([['Ad name', 'x']], AdFile::csv("Ad name;x\n"));
    }
}
