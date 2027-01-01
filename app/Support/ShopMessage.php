<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The first message to a shop, in Nepali typed in English letters with English beside it.
 *
 * Written from fixed lines: what its customers say with a small joke, what Packrs does about it,
 * and a question that a single number answers.
 * It states only what was checked: Rs 100 up to 3 kg inside the valley, and most valley parcels
 * the same day. It promises no COD day, no
 * pickup time and no discount. A person reads it, changes it and presses Send.
 */
final class ShopMessage
{
    /** What was seen, with a small joke at the parcel's expense and never at the shop's, then what Packrs does. [ne, en] each. */
    private const LINES = [
        'late' => [['Comment ma customer haru parcel lai crush ko reply jastai kuriraheko dekhe.', 'In the comments, customers are waiting for parcels like a reply from their crush.'], self::FAST, ['Crush ko reply chai hamro haat ma chaina.', "The crush's reply is out of our hands."]],
        'notice' => [["'Delivery dhilo huna sakcha' bhanne line padhda mausam ko khabar jasto lagyo.", "Your line 'delivery may be late' read like a weather report."], self::FAST, ['Hamro mausam chai prayah safa huncha.', 'Our weather is mostly clear.']],
        'slow' => [['Valley ko delivery lai 2 din wa badi lekheko dekhe. Parcel bich ma hotel basna gako ho ki?', 'You write two days or more for valley delivery. Does the parcel stop at a hotel on the way?'], self::FAST, ['Hamro parcel lai hotel ko bani chaina.', 'Our parcels have no hotel habit.']],
        'time' => [["Customer haru 'kati din ma aaucha?' bhanera sodhiraheko dekhe. Momo order gare jastai hatar rahecha.", "Customers keep asking 'how many days?' They are as impatient as if they had ordered momo."], self::FAST, ['Momo jati chito ta hoina, tara najikai cha.', 'Not as fast as momo, but close.']],
        'silent' => [["Comment ma customer haru 'mero parcel kata pugyo?' bhanera khojiraheko dekhe. Parcel le ghost gareko jasto cha.", "In the comments, customers ask 'where is my parcel?' It looks like the parcel ghosted them."], self::SEE, ['Ghosting banda.', 'No more ghosting.']],
        'charge' => [['Delivery charge dekhera kehi customer jhaskeko dekhe.', 'The delivery charge gave some customers a little fright.'], self::PRICE, ['Calculator jhikna pardaina.', 'No calculator needed.']],
        'cost' => [["Comment ma eutai prashna dohoriraheko dekhe: 'delivery charge kati?' Loksewa ma pani yati dohorindaina.", "One question keeps coming back in the comments: 'how much is delivery?' Even the Loksewa exam repeats itself less."], self::PRICE, ['Uttar post mai lekhdinus, full marks.', 'Write the answer in your post, full marks.']],
        'area' => [['Kehi thau ma delivery napugne dekhe. Customer ko man ta pugisakyo, parcel matra baki cha.', "Delivery doesn't reach some places. The customer's heart is already there, only the parcel is missing."], self::WIDE, ['Man ra parcel sangai pugos.', 'May the heart and the parcel arrive together.']],
        'where_to' => [["Customer haru 'hamro thau ma delivery huncha?' bhanera sodheko dekhe. Tapai ko fan ta tadha tadha samma rahecha.", "Customers ask 'do you deliver to my town?' You have fans far and wide."], self::WIDE, ['Fan haru lai kuraunu bhayena ni.', "Fans shouldn't be kept waiting."]],
        'advance' => [['Customer le pahila payment garnu parne dekhe. Naya customer lai tyo pahilo date mai bihe ko kura jasto lagcha.', 'Customers have to pay first. To a new customer that feels like talking marriage on the first date.'], self::COD, ['Bihe ko kura pachi garda huncha.', 'The marriage talk can wait.']],
        'cod' => [["Customer haru 'COD huncha?' bhanera sodheko dekhe. Saman haat ma naparesamma paisa dina hamro pani man lagdaina.", "Customers ask 'is there cash on delivery?' We don't like paying before it's in our hands either."], self::COD, ['Customer pani khusi, tapai pani khusi.', 'The customer is happy, and so are you.']],
        'damage' => [['Kehi customer ko ma bigreko wa arkai saman pugeko dekhe. Surprise ta birthday ma matra ramro huncha.', 'Some customers got a damaged or wrong item. Surprises are only nice on birthdays.'], self::PEOPLE, ['Lukamari chaina.', 'No hide and seek.']],
        'return' => [['Kehi customer lai return wa exchange garna garo bhayeko dekhe. Saman firta garna breakup bhanda garo hunu bhayena ni.', "Some customers had a hard time with a return or exchange. Sending an item back shouldn't be harder than a breakup."], self::PEOPLE, ['Breakup ko sallah chai didainau.', "We don't give breakup advice, though."]],
    ];

    private const FAST = ['Packrs ma valley bhitra dherai jaso parcel usai din pugcha, 3 kg samma Rs 100.', 'With Packrs most parcels inside the valley arrive the same day, at Rs 100 up to 3 kg.'];

    private const PRICE = ['Packrs ma valley bhari 3 kg samma eutai rate, Rs 100.', 'Packrs has one rate across the valley, Rs 100 up to 3 kg.'];

    private const SEE = ['Packrs ko website ma customer le mobile number halera parcel kaha pugyo aafai herna milcha.', 'On the Packrs website customers can enter their mobile number and see where the parcel is.'];

    private const WIDE = ['Packrs le valley bhari puryaucha, ra bahira dherai thau ma partner courier bata.', 'Packrs delivers across the valley, and to many places outside through a partner courier.'];

    private const COD = ['Valley ma Packrs ko rider le paisa dhoka mai uthaucha.', 'In the valley the Packrs rider collects the money at the door.'];

    private const PEOPLE = ['Packrs ma parcel lai kehi bhayo bhane support team sanga sidhai kura garna milcha.', 'If something happens to a parcel, you can talk to the Packrs support team directly.'];

    /** Nothing was read about delivery yet. */
    private const NONE = [['Saman herda herdai wallet le malai ghurera heryo.', 'While I looked at your things, my wallet gave me an angry look.'], self::FAST, ['Wallet ko risk chai tapai ko page ko ho.', 'The risk to wallets is all your page.']];

    /** A number is the easiest answer there is, and 3 is a friendly no. */
    private const ASK = ["Euta parcel dinus na, hamro interview samjhera. Number matra pathaunus:\n1. La, euta pathauchu\n2. Pahila rate dekhau\n3. Ma ta seen matra garchu", "Give us one parcel and call it our job interview. Just send a number:\n1. OK, I'll send one\n2. Show me the rates first\n3. I'm only leaving you on seen"];

    private const SITES = ['instagram' => 'Instagram', 'tiktok' => 'TikTok'];

    /**
     * @param array<string,int> $problems most first
     * @param array<string,int> $asks most first
     * @return array{ne:string, en:string, about:?string}
     */
    public static function for(string $shop, array $problems, array $asks, ?string $site = null): array
    {
        $about = array_key_first($problems) ?? array_key_first($asks);
        [$seen, $does, $wink] = self::LINES[$about ?? ''] ?? self::NONE;
        $shop = trim(preg_replace('/\s+/u', ' ', $shop) ?? '');
        $shop = $shop === '' || $shop === 'Unknown' ? null : mb_substr($shop, 0, 60);
        $site = self::SITES[$site] ?? 'online shop';

        $ne = ['Namaste '.($shop ?? 'hajur').'! Ma Packrs Courier bata.', "Tapai ko {$site} herdai thiye. {$seen[0]}", "{$does[0]} {$wink[0]}", self::ASK[0]];
        $en = [($shop ? "Hello {$shop}!" : 'Hello!')." I'm from Packrs Courier.", "I was looking at your {$site}. {$seen[1]}", "{$does[1]} {$wink[1]}", self::ASK[1]];

        return ['ne' => implode("\n\n", $ne), 'en' => implode("\n\n", $en), 'about' => $about];
    }

    /** Opens WhatsApp with the words filled in. Somebody still has to press Send. */
    public static function link(?string $phone, string $text): ?string
    {
        $mobile = PhoneNormalizer::canonical($phone);

        return $mobile === null ? null : "https://wa.me/977{$mobile}?text=".rawurlencode($text);
    }
}
