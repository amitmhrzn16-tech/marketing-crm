<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

/**
 * The Lead agent's SOP page as it starts: what it asks, what it knows, and when a person
 * takes over. An admin changes it on the page. Each text is in English and in Nepali
 * written in our letters; `words` are what a lead writes, with commas between them.
 */
final class Sop
{
    public static function first(): array
    {
        return [
            'greeting' => [
                'en' => 'Hello! This is the AI assistant of Packrs Courier.',
                'ne' => 'Namaste hajur! Ma Packrs Courier ko AI sahayogi ho.',
            ],
            'steps' => [
                ['key' => 'shop', 'on' => true, 'en' => "What is your shop's name?", 'ne' => 'Hajur ko shop ko naam k ho?'],
                ['key' => 'pickup', 'on' => true, 'en' => 'Where should we pick up your parcels?', 'ne' => 'Parcel kaha bata pickup garne ho?'],
                ['key' => 'per_day', 'on' => true, 'en' => 'About how many parcels do you send in a day?', 'ne' => 'Din ma kati wota jati parcel huncha?'],
                ['key' => 'goods', 'on' => true, 'en' => 'What do you sell?', 'ne' => 'K saman bechnu huncha?'],
            ],
            'facts' => [
                ['name' => 'COD', 'words' => 'cod, cash on delivery', 'en' => 'We pay your COD within 48 hours.', 'ne' => 'COD ko paisa 48 ghanta bhitra aaucha hajur.'],
                ['name' => 'Pickup time', 'words' => 'kati baje, kun time, what time, pickup time, kahile aaunu, when will you pick', 'en' => 'Our rider comes within a two-hour window.', 'ne' => 'Rider 2 ghanta ko window bhitra aaunu huncha.'],
                ['name' => 'Where we deliver', 'words' => 'kaha kaha, where do you deliver, delivery area, all nepal, nepal bhari', 'en' => 'Inside the valley and to many towns outside. Write the town and I will check it.', 'ne' => 'Valley bhitra ra bahira dherai thau ma. Thau ko naam lekhnus, ma herchu.'],
                ['name' => 'Office phone', 'words' => 'phone number, contact number, office number, number dinus, number pathaunus, your number', 'en' => 'You can call us on 9802375593.', 'ne' => '9802375593 ma call garna saknuhuncha hajur.'],
            ],
            'hand_over' => [
                ['why' => 'Sends abroad', 'words' => 'abroad, bidesh, international, usa, america, australia, japan, korea, dubai, qatar, india, uk, canada'],
                ['why' => 'Uses another courier', 'words' => 'pathao, ncm, nepal can move, upaya, aramex, arko courier, another courier, other courier'],
            ],
            'valley' => ['base' => 100, 'up_to_kg' => 3, 'extra_kg' => 50],
            'person' => ['name' => '', 'phone' => '9802375593'],
            'hours' => ['always' => true, 'from' => '08:00', 'to' => '20:00'],
            'most_replies' => 20,
        ];
    }

    /** What the program writes itself. @var array<string, array{en:string, ne:string}> */
    public const LINES = [
        'site' => ['en' => 'Thank you for your pickup request on our website.', 'ne' => 'Website ma pickup request pathaunu bhayeko ma dhanyabaad.'],
        'ask_to' => ['en' => 'Where to, and how many kilos? I will tell you the price.', 'ne' => 'Kun thau samma, ra kati kilo ho? Ma price bhanchu.'],
        'no_place' => ['en' => 'I did not find that town in our price list. Please write only its name.', 'ne' => 'Tyo thau price list ma bhetina. Thau ko naam matra lekhnus na.'],
        'again' => ['en' => 'I did not understand that.', 'ne' => 'Maile yo kura bujhina hajur.'],
        'ready' => ['en' => 'Thank you! Our team will write to you here to arrange the pickup.', 'ne' => 'Dhanyabaad hajur! Pickup milauna hamro team le yahi lekhnu huncha.'],
        'person' => ['en' => 'Our team will answer this here.', 'ne' => 'Yo kura ma hamro team le yahi reply garnu huncha.'],
        'person_is' => ['en' => 'You can also reach {who} on {phone}.', 'ne' => '{who} lai {phone} ma pani call garna saknuhuncha.'],
        'ai' => ['en' => 'Yes, I am an AI assistant of Packrs. Write "person" and our team takes over.', 'ne' => 'Ho hajur, ma Packrs ko AI sahayogi ho. Manche sanga kura garna "person" lekhnus.'],
        'stop' => ['en' => 'All right, we will not write to you again.', 'ne' => 'Huncha hajur, aba hami message gardainau.'],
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
