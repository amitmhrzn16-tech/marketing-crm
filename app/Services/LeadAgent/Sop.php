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
        $p = fn (string $key, string $name, string $words, array $hook, array $answer) => ['key' => $key, 'name' => $name, 'words' => $words, 'hook' => ['en' => $hook[0], 'ne' => $hook[1]], 'answer' => ['en' => $answer[0], 'ne' => $answer[1]]];
        $fast = ['With Packrs, most parcels inside the valley arrive the same day.', 'Packrs ma valley bhitra ko dherai jaso parcel usai din pugcha.'];
        $price = ['Packrs has one price across the valley: Rs {rs} up to {kg} kg.', 'Packrs ma valley bhari eutai rate: {kg} kg samma Rs {rs}.'];
        $wide = ['Packrs has {places} places on its list. Write the town, and I will tell you the price.', 'Packrs ko list ma {places} thau cha. Thau ko naam lekhnus, rate ma bhanchu.'];
        $door = ['A Packrs rider collects the money at the door.', 'Packrs ko rider le paisa dhoka mai uthaucha.'];
        $t = fn (string $key, string $name, string $words, string $en, string $ne) => ['key' => $key, 'name' => $name, 'words' => $words, 'en' => $en, 'ne' => $ne];
        $people = ['If something goes wrong with a parcel, you can talk to a real person at Packrs.', 'Parcel ma kehi bhayo bhane Packrs ma sidhai manche sanga kura garna milcha.'];

        return [
            'greeting' => ['en' => "Hello! Packrs' AI assistant here 🙋", 'ne' => 'Namaste hajur! Packrs ko AI sahayogi yaha 🙋'],
            // The small talk before anything about delivery. A shop that writes may only be curious.
            'talk' => [
                $t('hello', 'Question: why it writes', '', 'What brings you here? Rates, a parcel, or just to cheer me up? 😄', 'Aaja k le yaha lyayo? Rate, parcel, ki malai hasauna? 😄'),
                $t('shop', 'It has a shop', 'pasal, shop, store, online business, business cha, page cha', 'Oh, the boss is here! 😎', 'Wah, sahuji nai aaunu bhayo! 😎'),
                $t('joke', 'Wants a joke', 'joke, hasau, hasauna, hasaunu, cheer me up, funny, make me laugh', 'I had a great delivery joke, but I sent it with another courier. It is still on the way 😄', 'Euta dami joke thiyo, tara arko courier bata pathaye. Aile samma bato mai cha 😄'),
                $t('goods', 'Question: what it sells', '', 'So what do you sell? I am curious, and it is allowed for an AI 😄', 'Ani k bechnu huncha? AI lai pani chaso lagcha ni 😄'),
                $t('clothes', 'Sells clothes', 'kurta, kurti, saree, sari, sadi, luga, kapada, clothes, clothing, dress, tshirt, t-shirt, t shirt, hoodie, fashion, jacket, pant, lehenga, sweater', 'Clothes! Then you know the customer who orders M and wanted L all along 😄', 'Kapada! M magaune ani pachi L chahiyo bhanne customer ta chinnu huncha hola 😄'),
                $t('beauty', 'Sells beauty products', 'cosmetics, cosmetic, makeup, skincare, skin care, lipstick, serum, perfume, cream, beauty', 'Beauty! A lipstick that arrives after the party is just a crayon 💄😄', 'Cosmetics! Party sakiyepachi pugeko lipstick ko k kaam ni 💄😄'),
                $t('shoes', 'Sells shoes', 'shoes, shoe, jutta, sneakers, sneaker, sandal, chappal, boots', 'Shoes! One late pair and somebody goes to a wedding in slippers 😄', 'Jutta! Dhilo pugyo bhane customer chappal mai bihe jancha 😄'),
                $t('jewellery', 'Sells jewellery', 'jewellery, jewelry, jhumka, earring, earrings, ring, necklace, gahana, bangles, chura', 'Jewellery! Tiny parcel, big drama 😄', 'Gahana! Sano parcel, thulo tension 😄'),
                $t('food', 'Sells food', 'food, achar, cake, tea, chiya, coffee, khane kura, khana, honey, maha, sweets, mithai, masala, snacks, momo', 'Food! I am an AI and now I am hungry 😋', 'Khane kura! AI bhayera pani bhok lagyo 😋'),
                $t('gifts', 'Sells gifts', 'gift, gifts, toy, toys, mug, mugs, decor, handicraft, candle, candles, flowers, books, stationery', 'Gifts! A birthday gift that comes a day late is just a parcel 😄', 'Gift! Birthday ko bholi palta pugeko gift ta parcel matra ho ni 😄'),
                $t('gadgets', 'Sells gadgets', 'electronics, mobile, phone, phones, charger, earbuds, headphone, gadget, gadgets, laptop, phone cover, accessories', 'Gadgets! Those customers follow a parcel like a cricket score 😄', 'Gadget! Yo customer haru le parcel lai cricket ko score jasto herchan 😄'),
                $t('other', 'Sells something else', '', 'Nice, a proper business! 😎', 'Dami ni sahuji! 😎'),
                $t('how', 'Question: who delivers now', '', 'And who runs around with your parcels now?', 'Ani aile parcel bokera ko daudincha?'),
                $t('own', 'Delivers itself', 'aafai, aafain, self, myself, i do it, do it myself, own rider, aafnai rider, my brother, my husband, my staff, our staff, bhai le, daju le, staff le', 'Owner, salesman and rider in one person! I hope you get three salaries 😄', 'Sahuji, salesman, rider, sabai eutai manche! Talab pani tin guna hola ni 😄'),
                $t('feel_own', 'Question to who delivers itself', '', 'Which part makes you want to switch off your phone?', 'Ani kun kaam le phone nai off garum jasto lagcha?'),
                $t('feel_courier', 'Question to who uses another courier', '', 'And how is that relationship going? 😄', 'Ani tyo sambandha kasto chaldai cha? 😄'),
                $t('new', 'Is just starting', 'just starting, just started, bharkhar, suru garna lageko, new shop, naya, not yet, chaina aile', 'Congratulations! 🎉 The first parcel is the scary one.', 'Badhai cha! 🎉 Pahilo parcel ma ta sabai ko mutu dhadkincha.'),
                $t('happy', 'Is happy with its courier', 'ramrai cha, ramro cha, ramrai chaldai cha, thikai cha, thik cha, all good, going well, happy, khusi chu, khusi, no problem', 'Lucky you, never let that one go! 😄 Keep our number for the day it gets sick.', 'Bhagyamani hunuhudo raicha, nachhodnu hai! 😄 Tyo courier birami pareko din hamilai samjhanu.'),
                $t('cold_problem', 'First message: after a complaint', '', 'Is it always like this, or was that one bad day? 😄', 'Yo sadhai ho, ki ek din ko kura matra? 😄'),
                $t('cold_page', 'First message: after a line on its page', '', 'How do your customers take it? 😄', 'Customer le k bhanchan yo dekhera? 😄'),
                $t('cold_ask', 'First message: after customers\' questions', '', 'How many times a day do you type that answer? 😄', 'Din ma kati choti lekhnu parcha yo reply? 😄'),
                $t('cold_none', 'First message: nothing about delivery', '', 'Who runs around with your parcels now? 😄', 'Aile parcel bokera ko daudincha? 😄'),
            ],
            // The keys are those marketing finds in a shop's posts and comments (DeliveryTalk).
            // `hook` opens the first message to that shop, `answer` is what Packrs does about it.
            'problems' => [
                $p('late', 'Parcels come late', 'dhilo, late, delay, slow, time ma pugdaina, aaudaina',
                    ['In the comments on your {site}, a customer is still watching the road for a parcel 👀 Lovely products, sleepy courier 😅', 'Tapai ko {site} ko comment ma customer parcel ko bato heri baseko dekhe 👀 Saman dami, courier chai ali alchi raicha 😅'], $fast),
                $p('charge', 'Delivery costs too much', 'mahango, mahanga, expensive, charge, high, costly, costs too much, dherai paisa',
                    ['Your products get ❤️, the delivery charge gets 😬. I saw it in the comments on your {site}.', 'Saman lai ❤️, delivery charge lai 😬. Tapai ko {site} ko comment ma estai dekhe.'], $price),
                $p('cod', 'Customers want cash on delivery', 'cod, cash on delivery, paisa atkincha, paisa atkyo, hisab',
                    ['Customers on your {site} ask for cash on delivery. An online shop without COD is like curry without salt 😄', 'Tapai ko {site} ma customer le COD khojeko dekhe. COD bina ko online pasal, nun bina ko tarkari 😄'],
                    [$door[0].' Our team will tell you the day it reaches you.', $door[1].' Tapai lai kahile aaucha, team le bhancha.']),
                $p('slow', 'The shop says 2 days or more in the valley', '',
                    ['Your {site} says two days or more for the valley. Even momo goes cold by then 🥟😄', 'Tapai ko {site} ma valley ko delivery 2 din wa badi lekheko dekhe. Tyati ma ta momo pani chisincha 🥟😄'], $fast),
                $p('notice', 'The shop warns of late delivery', '',
                    ['I saw the line "delivery may be late" on your {site} 👀 I think that line has earned its retirement 😄', 'Tapai ko {site} ma "delivery dhilo huna sakcha" bhanne line dekhe 👀 Tyo line lai retirement dine bela bhayo jasto cha 😄'], $fast),
                $p('time', 'Customers ask how long it takes', '',
                    ['"When will it come?" I saw that comment on your {site}. Customers\' patience is a limited edition 😄', '"Kahile aaucha?" bhanne comment tapai ko {site} ma dekhe. Customer ko dhairya ta limited edition raicha 😄'], $fast),
                $p('silent', 'No news about the parcel', 'kaha pugyo, tracking, khabar, uthaudaina, uthaudainan, never answer, phone ko phone, calls all day, phone aaeko aai, no update',
                    ['"Where is my parcel?" I saw that on your {site}. Your phone needs a holiday too 😅', '"Parcel kaha pugyo?" bhanne comment tapai ko {site} ma dekhe. Tapai ko phone lai pani bida chahiyo 😅'],
                    ["On Packrs' website customers see for themselves where their parcel is, with their mobile number.", 'Packrs ko website ma customer le aafno mobile number halera parcel kaha pugyo aafai herna milcha.']),
                $p('cost', 'Customers ask what delivery costs', '',
                    ['"How much is delivery?" I saw that comment on your {site}. Your thumbs must be tired of answering it 😄', '"Delivery charge kati ho?" bhanne comment tapai ko {site} ma dekhe. Reply lekhda lekhda haat dukhyo hola 😄'],
                    [$price[0].' Write it in the post and you are done.', $price[1].' Post mai lekhdinus, sakiyo.']),
                $p('time_own', 'Its day goes on deliveries', 'bike, scooter, time jancha, din bhari, din jancha, no time, traffic', ['', ''],
                    ['Then you sell, and let us sit in the traffic 🛵 A Packrs rider picks up and delivers.', 'Hajur bechnus, traffic ma hami baschau 🛵 Packrs ko rider le uthayera puryaidincha.']),
                $p('area', "Doesn't deliver everywhere", 'valley bahira, outside valley, pugdaina, sabai thau, out of valley',
                    ['Your {site} says delivery does not reach everywhere. Saying "no" to a customer hurts a little 🥲', 'Tapai ko {site} ma sabai thau delivery nahune dekhe. Customer lai "hudaina" bhanda man dukhcha ni 🥲'], $wide),
                $p('where_to', 'Customers ask if you deliver to their town', '',
                    ['"Do you deliver to my town?" I saw that on your {site}. You have fans all over Nepal 😎', '"Mero thau ma delivery huncha?" bhanne comment tapai ko {site} ma dekhe. Tapai ko fan ta Nepal bhari raicha 😎'], $wide),
                $p('advance', 'Payment wanted first', 'advance, pahila payment, pahila paisa',
                    ['Your {site} asks customers to pay first. Some of them probably run away with an empty cart 🏃', 'Tapai ko {site} ma pahila payment garnu parne dekhe. Kati customer ta cart chhodera bhagchan hola 🏃'], $door),
                $p('damage', 'Damaged or wrong item', 'bigriyo, bigreko, bigrera, futyo, phutyo, futera, phutera, futeko, phuteko, damage, damaged, broken, harayo, lost',
                    ['A comment on your {site} says a damaged or wrong item came. That parcel had a rough trip 😬', 'Tapai ko {site} ko comment ma saman bigreko wa arkai aayeko dekhe. Tyo parcel ko yatra garo bhayecha 😬'], $people),
                $p('return', 'Return or exchange trouble', 'return, exchange, rto, firta',
                    ['I saw return and exchange trouble in the comments on your {site}. That work eats even your tea break 😅', 'Tapai ko {site} ma return ra exchange ko comment dekhe. Yo kaam le chiya khane time pani khancha 😅'], $people),
                $p('none', 'Nothing about delivery on its page', '',
                    ['I looked at your {site} and my tea went cold ☕ Lovely products 😄', 'Tapai ko {site} herda herdai mero chiya chisiyo ☕ Saman dami cha 😄'], $fast),
                $p('courier', 'Has a courier already', 'pathao, ncm, nepal can move, upaya, aramex, arko courier, another courier, other courier, courier cha, already have',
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
        'try' => ['en' => 'Want to give us an exam with one parcel? 😄', 'ne' => 'Euta parcel le hamro exam linu huncha? 😄'],
        'hook_end' => ['en' => 'From Packrs courier 🛵 Not for you? Write "no" and we won\'t write again.', 'ne' => 'Packrs courier bata 🛵 Chahidaina bhane "hudaina" lekhnus, feri lekhdainau.'],
        'why_ask' => ['en' => "So I don't sell you something you don't need 😄", 'ne' => 'Nachahine kura nabechum bhanera sodheko ni 😄'],
        'fine' => ['en' => 'Battery full, mood good 🔋😄', 'ne' => 'Sanchai, battery full cha 🔋😄'],
        'haha' => ['en' => 'Ha ha, I can feel it 😄', 'ne' => 'Ha ha, bujhe 😄'],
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
        'hello' => ['en' => ['I have a shop', 'Show me rates', 'Tell me a joke'], 'ne' => ['Mero pasal cha', 'Rate herna', 'Joke sunau na']],
        'how' => ['en' => ['I do it myself', 'Another courier', 'Just starting'], 'ne' => ['Ma aafai', 'Arko courier', 'Bharkhar suru']],
        'feel_own' => ['en' => ['All day on the bike', 'Calls all day', 'Collecting COD'], 'ne' => ['Din bhari bike ma', 'Phone ko phone', 'COD ko hisab']],
        'feel_courier' => ['en' => ['They come late', 'It costs too much', 'All good'], 'ne' => ['Dhilo pugcha', 'Charge mahango', 'Ramrai cha']],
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
