<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\DeliveryTalk;
use App\Support\ShopMarks;
use App\Support\ShopMessage;
use App\Support\ShopWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Comments, shops and numbers are made up. */
class ShopScoreTest extends TestCase
{
    private const NOW = 1798761600; // 1 January 2027, 00:00 UTC

    public static function comments(): array
    {
        return [
            ['parcel ajhai aayena didi', ['late'], []], ['Order gareko 2 hapta bhayo', ['late'], []], ["I still haven't received my order", ['late'], []], ['मेरो पार्सल अझै आएन', ['late'], []],
            ['reply nai gardainau ta', ['silent'], []], ['phone uthaudaina', ['silent'], []], ['delivery charge dherai mahango', ['charge'], []], ['Pokhara ma delivery hudaina', ['area'], []],
            ['product phuteko aayo', ['damage'], []], ['exchange gardaina rahecha', ['return'], []], ['COD chaina?', ['advance'], []],
            ['Pokhara ma delivery huncha?', [], ['where_to']], ['पोखरामा डेलिभरी हुन्छ?', [], ['where_to']], ['COD available?', [], ['cod']], ['delivery charge kati ho', [], ['cost']], ['kati din ma delivery huncha', [], ['time']],
            ['So beautiful 😍', [], []], ['Price kati ho', [], []], ['received today, thank you!', [], []], ['fast delivery, loved it', [], []], ['Is this available in black?', [], []], ['return gift ko lagi ramro', [], []], ['', [], []],
        ];
    }

    #[DataProvider('comments')]
    public function test_a_comment_is_known_by_its_words(string $text, array $problems, array $asks): void
    {
        $this->assertSame(['problems' => $problems, 'asks' => $asks], DeliveryTalk::of($text));
    }

    public function test_a_caption_says_what_the_shop_tells_everybody_not_what_a_customer_suffered(): void
    {
        $this->assertSame(['slow'], DeliveryTalk::inCaption('Inside valley 1-2 days, outside 3-5 days'));
        $this->assertSame([], DeliveryTalk::inCaption('Outside valley 3-4 days'));
        $this->assertSame([], DeliveryTalk::inCaption('Delivery all over Nepal, COD available'));
        $this->assertSame(['notice'], DeliveryTalk::inCaption('Due to Tihar, delivery may be delayed'));
        $this->assertSame(['advance'], DeliveryTalk::inCaption('No COD. Full payment first'));
    }

    public function test_usual_is_the_middle_post_and_hidden_likes_are_not_zero(): void
    {
        $post = fn (?int $views, ?int $likes, int $days) => ['url' => 'x', 'at' => gmdate('Y-m-d\TH:i:s\Z', self::NOW - $days * 86400), 'likes' => $likes, 'comments' => 10, 'views' => $views];
        $s = ShopMarks::summary([$post(1000, 50, 2), $post(900000, 40, 9), $post(2000, 60, 45)], 5000, self::NOW);
        $this->assertSame([2000, 50, 3.0, 2], [$s['usual_views'], $s['usual_likes'], $s['react'], $s['posts_30']]);
        $this->assertSame('2026-12-30 00:00:00', $s['last_post_at']);

        $hidden = ShopMarks::summary([$post(null, null, 1)], 5000, self::NOW);
        $this->assertNull($hidden['usual_likes']);
        $this->assertNull($hidden['react']);
        // No views shown: out of the followers.
        $this->assertSame(1.2, ShopMarks::summary([$post(null, 50, 1)], 5000, self::NOW)['react']);
    }

    private function page(array $more = []): array
    {
        return $more + ['usual_views' => 12000, 'usual_likes' => 700, 'react' => 6.5, 'last_post_at' => '2026-12-30 08:00:00', 'problems' => [], 'asks' => [], 'comments_read' => null];
    }

    public function test_a_busy_shop_with_delivery_trouble_comes_first(): void
    {
        $best = ShopMarks::of(85, [$this->page(['problems' => ['late' => 4, 'silent' => 2], 'comments_read' => 45])], true, self::NOW);
        $this->assertSame(['fit' => 34, 'videos' => 23, 'posting' => 15, 'trouble' => 20], $best['facts']['points']);
        $this->assertSame([92, 'best', 4], [$best['score'], $best['band'], $best['facts']['known']]);
        $this->assertSame('Parcel late or never came: 4 mentions, posted yesterday.', ShopWords::why($best['facts']));

        // The same shop, content customers.
        $this->assertSame(75, ShopMarks::of(85, [$this->page(['comments_read' => 45])], true, self::NOW)['score']);
    }

    public function test_a_shop_that_stopped_posting_stays_low_and_an_unread_one_is_not_zero(): void
    {
        $silent = ShopMarks::of(100, [$this->page(['last_post_at' => '2026-08-01 00:00:00', 'problems' => ['late' => 9], 'comments_read' => 45])], true, self::NOW);
        $this->assertSame([40, 'later', true], [$silent['score'], $silent['band'], $silent['facts']['silent']]);
        $this->assertSame(34, ShopMarks::of(null, [], false, self::NOW)['score']);
    }

    public function test_every_kind_has_its_message_and_none_promises_what_packrs_does_not_keep(): void
    {
        foreach (array_keys(DeliveryTalk::PROBLEMS + DeliveryTalk::ASKS) as $kind) {
            $m = ShopMessage::for('Felt & Fern', [$kind => 2], [], 'tiktok');
            $this->assertSame($kind, $m['about']);
            $this->assertStringContainsString('Tapai ko TikTok herdai thiye.', $m['ne'], $kind);
            $this->assertStringContainsString('I was looking at your TikTok.', $m['en'], $kind);
            $this->assertDoesNotMatchRegularExpression('/48|2 ghanta|two-hour|discount|chhut|free|guarantee|sabai parcel usai din|all parcels/i', $m['ne'].$m['en'], $kind);
            $this->assertStringContainsString('Ma Packrs Courier bata.', $m['ne']);
            $this->assertStringEndsWith('3. Ma ta seen matra garchu', $m['ne']);
            $this->assertLessThan(75, str_word_count($m['ne']), $kind);
        }
        $this->assertStringStartsWith('Namaste hajur! Ma Packrs Courier bata.', ShopMessage::for('Unknown', [], [])['ne']);
    }

    public function test_the_link_opens_whatsapp_for_a_mobile_only(): void
    {
        $this->assertSame('https://wa.me/9779800000021?text=Namaste%20hajur%0A%26', ShopMessage::link('+977 980-0000021', "Namaste hajur\n&"));
        $this->assertNull(ShopMessage::link('01-4000000', 'x'));
    }
}
