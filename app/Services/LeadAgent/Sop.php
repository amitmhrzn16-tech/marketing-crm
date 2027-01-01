<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

/**
 * The Lead agent's SOP page as it starts: what it asks, what it knows, and when a person
 * takes over. An admin changes it on the page. Each text is in English and in Nepali
 * written in our letters; `words` are what a lead writes, with commas between them.
 * {shop}, {site}, {rs}, {kg} and {places} are filled in when it writes.
 */
final class Sop
{
    public static function first(): array
    {
        $p = fn (string $key, string $name, string $words, array $tap, array $hook, array $answer) => ['key' => $key, 'name' => $name, 'words' => $words, 'tap' => ['en' => $tap[0], 'ne' => $tap[1]],
            'hook' => ['en' => $hook[0], 'ne' => $hook[1]], 'answer' => ['en' => $answer[0], 'ne' => $answer[1]]];
        $fast = ['With Packrs, most parcels inside the valley arrive the same day.', 'Packrs ma valley bhitra ko dherai jaso parcel usai din pugcha.'];
        $price = ['Packrs has one price across the valley: Rs {rs} up to {kg} kg.', 'Packrs ma valley bhari eutai rate: {kg} kg samma Rs {rs}.'];
        $wide = ['Packrs has {places} places on its list. Write the town, and I will tell you the price.', 'Packrs ko list ma {places} thau cha. Thau ko naam lekhnus, rate ma bhanchu.'];
        $door = ['A Packrs rider collects the money at the door.', 'Packrs ko rider le paisa dhoka mai uthaucha.'];
        $people = ['If something goes wrong with a parcel, you can talk to a real person at Packrs.', 'Parcel ma kehi bhayo bhane Packrs ma sidhai manche sanga kura garna milcha.'];

        return [
            'greeting' => ['en' => "Hello! Packrs' AI assistant here 🙋", 'ne' => 'Namaste hajur! Packrs ko AI sahayogi yaha 🙋'],
            // The keys are those marketing finds in a shop's posts and comments (DeliveryTalk).
            // `hook` opens the first message to that shop, `answer` is what Packrs does about it.
            // The first three with a tap are the buttons.
            'problems' => [
                $p('late', 'Parcels come late', 'dhilo, late, delay, slow, time ma pugdaina, aaudaina', ['They come late', 'Dhilo pugcha'],
                    ['In the comments on your {site}, a customer is still watching the road for a parcel 👀 Lovely products, sleepy courier 😅', 'Tapai ko {site} ko comment ma customer parcel ko bato heri baseko dekhe 👀 Saman dami, courier chai ali alchi raicha 😅'], $fast),
                $p('charge', 'Delivery costs too much', 'mahango, mahanga, expensive, charge, high, costly, dherai paisa', ['It costs too much', 'Charge mahango'],
                    ['Your products get ❤️, the delivery charge gets 😬. I saw it in the comments on your {site}.', 'Saman lai ❤️, delivery charge lai 😬. Tapai ko {site} ko comment ma estai dekhe.'], $price),
                $p('cod', 'Customers want cash on delivery', 'cod, cash on delivery, paisa atkincha, paisa atkyo, hisab', ['COD worries', 'COD ko tension'],
                    ['Customers on your {site} ask for cash on delivery. An online shop without COD is like curry without salt 😄', 'Tapai ko {site} ma customer le COD khojeko dekhe. COD bina ko online pasal, nun bina ko tarkari 😄'],
                    [$door[0].' Our team will tell you the day it reaches you.', $door[1].' Tapai lai kahile aaucha, team le bhancha.']),
                $p('slow', 'The shop says 2 days or more in the valley', '', ['', ''],
                    ['Your {site} says two days or more for the valley. Even momo goes cold by then 🥟😄', 'Tapai ko {site} ma valley ko delivery 2 din wa badi lekheko dekhe. Tyati ma ta momo pani chisincha 🥟😄'], $fast),
                $p('notice', 'The shop warns of late delivery', '', ['', ''],
                    ['I saw the line "delivery may be late" on your {site} 👀 I think that line has earned its retirement 😄', 'Tapai ko {site} ma "delivery dhilo huna sakcha" bhanne line dekhe 👀 Tyo line lai retirement dine bela bhayo jasto cha 😄'], $fast),
                $p('time', 'Customers ask how long it takes', '', ['', ''],
                    ['"When will it come?" I saw that comment on your {site}. Customers\' patience is a limited edition 😄', '"Kahile aaucha?" bhanne comment tapai ko {site} ma dekhe. Customer ko dhairya ta limited edition raicha 😄'], $fast),
                $p('silent', 'No news about the parcel', 'kaha pugyo, tracking, khabar, uthaudaina, uthaudainan, never answer, no update', ['', ''],
                    ['"Where is my parcel?" I saw that on your {site}. Your phone needs a holiday too 😅', '"Parcel kaha pugyo?" bhanne comment tapai ko {site} ma dekhe. Tapai ko phone lai pani bida chahiyo 😅'],
                    ["On Packrs' website customers see for themselves where their parcel is, with their mobile number.", 'Packrs ko website ma customer le aafno mobile number halera parcel kaha pugyo aafai herna milcha.']),
                $p('cost', 'Customers ask what delivery costs', '', ['', ''],
                    ['"How much is delivery?" I saw that comment on your {site}. Your thumbs must be tired of answering it 😄', '"Delivery charge kati ho?" bhanne comment tapai ko {site} ma dekhe. Reply lekhda lekhda haat dukhyo hola 😄'],
                    [$price[0].' Write it in the post and you are done.', $price[1].' Post mai lekhdinus, sakiyo.']),
                $p('area', "Doesn't deliver everywhere", 'valley bahira, outside valley, pugdaina, sabai thau, out of valley', ['', ''],
                    ['Your {site} says delivery does not reach everywhere. Saying "no" to a customer hurts a little 🥲', 'Tapai ko {site} ma sabai thau delivery nahune dekhe. Customer lai "hudaina" bhanda man dukhcha ni 🥲'], $wide),
                $p('where_to', 'Customers ask if you deliver to their town', '', ['', ''],
                    ['"Do you deliver to my town?" I saw that on your {site}. You have fans all over Nepal 😎', '"Mero thau ma delivery huncha?" bhanne comment tapai ko {site} ma dekhe. Tapai ko fan ta Nepal bhari raicha 😎'], $wide),
                $p('advance', 'Payment wanted first', 'advance, pahila payment, pahila paisa', ['', ''],
                    ['Your {site} asks customers to pay first. Some of them probably run away with an empty cart 🏃', 'Tapai ko {site} ma pahila payment garnu parne dekhe. Kati customer ta cart chhodera bhagchan hola 🏃'], $door),
                $p('damage', 'Damaged or wrong item', 'bigriyo, bigreko, bigrera, futyo, phutyo, futera, phutera, futeko, phuteko, damage, damaged, broken, harayo, lost', ['', ''],
                    ['A comment on your {site} says a damaged or wrong item came. That parcel had a rough trip 😬', 'Tapai ko {site} ko comment ma saman bigreko wa arkai aayeko dekhe. Tyo parcel ko yatra garo bhayecha 😬'], $people),
                $p('return', 'Return or exchange trouble', 'return, exchange, rto, firta', ['', ''],
                    ['I saw return and exchange trouble in the comments on your {site}. That work eats even your tea break 😅', 'Tapai ko {site} ma return ra exchange ko comment dekhe. Yo kaam le chiya khane time pani khancha 😅'], $people),
                $p('none', 'Nothing about delivery on its page', '', ['', ''],
                    ['I looked at your {site} and my tea went cold ☕ Lovely products 😄', 'Tapai ko {site} herda herdai mero chiya chisiyo ☕ Saman dami cha 😄'], $fast),
                $p('courier', 'Has a courier already', 'pathao, ncm, nepal can move, upaya, aramex, arko courier, another courier, other courier, courier cha, already have', ['', ''],
                    ['', ''],
                    ['No need to break up with your courier 😄 Give us one parcel and compare for yourself.', 'Aile ko courier chhodna pardaina 😄 Euta parcel hamilai dinus, ani aafai compare garnus.']),
            ],
            // Asked only after the shop says yes to a parcel, and only those switched on.
            'steps' => [
                ['key' => 'pickup', 'on' => true, 'en' => 'Where do we pick it up? Just the area is fine.', 'ne' => 'Kaha bata uthaune? Tole ko naam matra bhaye pugcha.'],
                ['key' => 'shop', 'on' => false, 'en' => "What is your shop's name?", 'ne' => 'Pasal ko naam k ho?'],
                ['key' => 'per_day', 'on' => false, 'en' => 'About how many parcels do you send in a day?', 'ne' => 'Din ma kati wota jati parcel huncha?'],
                ['key' => 'goods', 'on' => false, 'en' => 'What do you sell?', 'ne' => 'K saman bechnu huncha?'],
            ],
            'facts' => [
                ['name' => 'COD', 'words' => 'cod, cash on delivery, paisa kahile, paisa kati din', 'en' => $door[0].' Our team will tell you the day it reaches you.', 'ne' => $door[1].' Tapai lai kahile aaucha, team le bhancha.'],
                ['name' => 'Same day', 'words' => 'same day, aajai, kati din, kati time, kati ghanta, how long, how many days, how fast, kahile pugcha, kahile pugxa, delivery time', 'en' => 'Most parcels inside the valley arrive the same day. For a place outside, our team will tell you the days.', 'ne' => 'Valley bhitra dherai jaso parcel usai din pugcha. Bahira ko lagi kati din, team le bhancha.'],
                ['name' => 'Where a parcel is', 'words' => 'track, tracking', 'en' => 'Customers can see where a parcel is on our website, with their mobile number.', 'ne' => 'Customer le hamro website ma mobile number halera parcel kaha pugyo herna milcha.'],
                ['name' => 'Office phone', 'words' => 'phone number, contact number, office number, number dinus, number pathaunus, your number', 'en' => 'You can call us on 9802375593.', 'ne' => '9802375593 ma call garna saknuhuncha hajur.'],
            ],
            'hand_over' => [
                ['why' => 'Sends abroad', 'words' => 'abroad, bidesh, international, usa, america, australia, japan, korea, dubai, qatar, india, uk, canada'],
                ['why' => 'Asks about a job', 'words' => 'job, jagir, vacancy, kaam chahiyo, kaam cha, rider banna, hiring'],
                ['why' => 'The pickup time', 'words' => 'kati baje, kun time, what time, pickup time, kahile aaunu, when will you pick'],
            ],
            'valley' => ['base' => 100, 'up_to_kg' => 3, 'extra_kg' => 50],
            'person' => ['name' => '', 'phone' => '9802375593'],
            'hours' => ['always' => true, 'from' => '08:00', 'to' => '20:00'],
            'most_replies' => 20,
        ];
    }

    /** What the program writes itself. @var array<string, array{en:string, ne:string}> */
    public const LINES = [
        'problem' => ['en' => 'One tap: what bothers you most about delivery?', 'ne' => 'Ek tap ma bhannus: delivery ma k le tauko dukhaucha?'],
        'try' => ['en' => 'Shall we test it with one parcel?', 'ne' => 'Euta parcel le test garne?'],
        'hook_end' => ['en' => "Shall we test it with one parcel? Just write \"yes\". If not, write \"no\" and we won't write again.", 'ne' => 'Euta parcel le test garne? "huncha" matra lekhnus. Chahidaina bhane "hudaina", feri lekhdainau.'],
        'noted' => ['en' => 'Got it 👍', 'ne' => 'Bujhe 👍'],
        'later' => ['en' => 'No problem 👍 Write "rate" whenever you need us.', 'ne' => 'Huncha hajur 👍 Chahiyeko bela "rate" matra lekhnus.'],
        'rates' => ['en' => 'Inside the valley it is Rs {rs} up to {kg} kg. For outside, write just the town.', 'ne' => 'Valley bhitra {kg} kg samma Rs {rs}. Bahira ko lagi thau ko naam matra lekhnus.'],
        'site' => ['en' => 'We got your pickup request 🙌 Our team will arrange the time with you here.', 'ne' => 'Tapai ko pickup request paiyo 🙌 Time hamro team le yahi milaucha.'],
        'site_ask' => ['en' => 'Where do most of your parcels go?', 'ne' => 'Dherai jaso parcel kata jancha?'],
        'no_place' => ['en' => 'I did not find that town in our price list. Please write only its name.', 'ne' => 'Tyo thau price list ma bhetina. Thau ko naam matra lekhnus na.'],
        'again' => ['en' => 'I did not get that, sorry 😅', 'ne' => 'Yo chai bujhina hajur 😅'],
        'phone' => ['en' => 'Your mobile number? Our team will call you about it.', 'ne' => 'Mobile number dinus na, hamro team le call garcha.'],
        'got_phone' => ['en' => 'Thank you 🙌 Our team will call you.', 'ne' => 'Dhanyabaad 🙌 Hamro team le call garcha.'],
        'ready_call' => ['en' => 'Done 🙌 Our team will call you to arrange the pickup.', 'ne' => 'La, bhayo 🙌 Pickup ko time milauna hamro team le call garcha.'],
        'ready_no_phone' => ['en' => 'All right 🙌 Call us whenever it suits you.', 'ne' => 'Huncha 🙌 Milne bela hamilai call garnus.'],
        'person_call' => ['en' => 'Our team will help you with this.', 'ne' => 'Yo kura ma hamro team le help garcha.'],
        'track' => ['en' => 'Press Track on this website and enter your mobile number to see where your parcel is.', 'ne' => 'Yo website ko Track ma mobile number halnus, parcel kaha cha dekhincha.'],
        'ready' => ['en' => 'Done 🙌 Our team will arrange the pickup with you here.', 'ne' => 'La, bhayo 🙌 Pickup ko time hamro team le yahi milaucha.'],
        'person' => ['en' => 'Our team will answer this here.', 'ne' => 'Yo kura ma hamro team le yahi reply garnu huncha.'],
        'person_is' => ['en' => 'You can also reach {who} on {phone}.', 'ne' => '{who} lai {phone} ma pani call garna saknuhuncha.'],
        'ai' => ['en' => 'Yes, I am an AI assistant of Packrs. Write "person" and our team takes over.', 'ne' => 'Ho hajur, ma Packrs ko AI sahayogi ho. Manche sanga kura garna "person" lekhnus.'],
        'who' => ['en' => 'Packrs is a courier in Kathmandu that delivers for online shops.', 'ne' => 'Packrs Kathmandu ko courier ho, online pasal ko parcel puryaucha.'],
        'whence' => ['en' => 'We found you on your shop\'s public page. Write "no" and we won\'t write again.', 'ne' => 'Tapai lai pasal ko public page ma bhetya ho. Chahidaina bhane "hudaina" lekhnus, feri lekhdainau.'],
        'stop' => ['en' => 'All right, we will not write to you again.', 'ne' => 'Huncha hajur, aba hami message gardainau.'],
    ];

    /** The buttons under a question. WhatsApp takes three at most, of 20 letters at most. */
    public const TAPS = [
        'try' => ['en' => ["Yes, let's try", 'Show me rates', 'Not now'], 'ne' => ['Huncha, try garau', 'Rate herna', 'Aile hoina']],
        'site_ask' => ['en' => ['Inside the valley', 'Outside the valley', 'Both'], 'ne' => ['Valley bhitra', 'Valley bahira', 'Duitai']],
    ];

    /** Words a text on the page may not promise. Returns what is wrong, or null. */
    public static function wrong(string $text): ?string
    {
        return match (true) {
            preg_match('/\b(discount|chhut|chut|offer price|half price|free (delivery|pickup))\b/iu', $text) === 1 => 'It may not promise a discount.',
            preg_match('/\b(guarantee|100 ?%)/iu', $text) === 1 => 'It may not guarantee anything.',
            preg_match('/\b(bank account|account number|esewa|khalti|fonepay|otp|password|pin)\b/iu', $text) === 1 => 'It may not write about accounts, wallets or passwords.',
            default => null,
        };
    }
}
