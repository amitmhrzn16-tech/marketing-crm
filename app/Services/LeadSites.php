<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use App\Models\Lead;
use App\Models\VendorFigure;
use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads shops' own websites for what somebody asked to know. No other service, no cost,
 * and nobody is messaged. Social pages are never read: those sites forbid it.
 */
final class LeadSites
{
    /** What can be asked for. The words are on the Lead search page. */
    public const WANTS = ['phone', 'email', 'social', 'cod', 'delivery', 'courier', 'products'];

    /** Addresses that are not a shop's own site. */
    private const NOT_OWN = ['instagram.com', 'facebook.com', 'fb.com', 'fb.me', 'tiktok.com', 'youtube.com', 'youtu.be', 'twitter.com', 'x.com', 'linkedin.com', 'linktr.ee', 'wa.me', 'whatsapp.com', 'google.com', 'goo.gl', 'maps.app.goo.gl', 'daraz.com.np', 'viber.com', 't.me', 'threads.net', 'pinterest.com', 'take.app', 'bio.link', 'bio.site', 'beacons.ai', 'linkin.bio', 'msha.ke', 'hamrobazaar.com'];

    private const COURIERS = ['Nepal Can Move' => '/nepal can move|\bNCM\b/', 'Pathao' => '/pathao/i', 'Upaya' => '/\bupaya\b/i', 'Namaste Courier' => '/namaste courier/i', 'Aramex' => '/aramex/i', 'DHL' => '/\bDHL\b/', 'Pick & Drop' => '/pick\s?(&|n|and)\s?drop/i', 'inDrive' => '/\bindrive\b/i', 'Sewa Express' => '/sewa express/i', 'Gaaubesi' => '/gaa?u\s?besi/i', 'Fardar' => '/fardar/i', 'Speedaf' => '/speedaf/i'];

    /** Placeholders in shop templates, and a courier's own desk. */
    private const NOT_THEIRS = ['9800000000', '9812345678', '9841234567', '9876543210', '9801234567'];

    public function __construct(private readonly WebPages $pages) {}

    /** The shop's own host, or null for a social page or no address. */
    public static function host(?string $url): ?string
    {
        $url = trim((string) $url);
        $host = strtolower((string) parse_url(preg_match('~^https?://~i', $url) ? $url : "https://{$url}", PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host);
        if (! str_contains($host, '.')) {
            return null;
        }
        foreach (self::NOT_OWN as $x) {
            if ($host === $x || str_ends_with($host, ".{$x}")) {
                return null;
            }
        }

        return $host;
    }

    /** Has this lead a shop's name, and not its web address or what every home page is called? */
    public static function named(Lead $lead): bool
    {
        $name = trim((string) $lead->name);

        // Only the website reader takes a page's title for a name: elsewhere "Buy Bags In Nepal" is a real shop.
        return $name !== '' && $name !== 'Unknown' && ! ($lead->source === 'website' && ($name === $lead->source_handle || self::plain($name)));
    }

    private static function plain(string $name): bool
    {
        return preg_match('/^(home ?page|home|index|welcome|shop|store|online (shop|store)|official (site|website|store)|(online shopping|best|buy|shop|send|order|top)\b.*\b(nepal|online|kathmandu)\b.*)$/iu', trim($name)) === 1;
    }

    /** Leads with a site of their own that nobody asked to read yet. */
    public static function unasked(): Builder
    {
        return Lead::query()->whereNull('site_asked_at')->whereNotNull('bio_link')->where('bio_link', '!=', '')
            ->where(function ($q) {
                foreach (self::NOT_OWN as $x) {
                    $q->where('bio_link', 'not like', "%//{$x}%")->where('bio_link', 'not like', "%//www.{$x}%")->where('bio_link', 'not like', "{$x}%")->where('bio_link', 'not like', "www.{$x}%");
                }
            });
    }

    /** @param array<int,string> $wants */
    public function askAll(array $wants): int
    {
        return self::unasked()->toBase()->update(['site_wants' => json_encode(array_values($wants)), 'site_asked_at' => now(), 'site_read_at' => null]);
    }

    /**
     * Sites somebody typed in. A shop that is here already is read again, not added twice.
     *
     * @param array<int,string> $sites
     * @param array<int,string> $wants
     * @return array{added:int, again:int, left_out:int}
     */
    public function ask(array $sites, array $wants, ?int $by = null): array
    {
        $n = ['added' => 0, 'again' => 0, 'left_out' => 0];
        $asked = ['site_wants' => array_values($wants), 'site_asked_at' => now(), 'site_read_at' => null];
        $seen = [];
        foreach ($sites as $site) {
            $host = self::host($site);
            if ($host === null) {
                $n['left_out']++;
                continue;
            }
            if (isset($seen[$host])) {
                continue;
            }
            $seen[$host] = true;
            $lead = Lead::query()->where(fn ($q) => $q->where(fn ($x) => $x->where('source', 'website')->where('source_handle', $host))
                ->orWhereIn('bio_link', ["https://{$host}", "https://{$host}/", "http://{$host}", "http://{$host}/", "https://www.{$host}", "https://www.{$host}/", "http://www.{$host}", "http://www.{$host}/", $host, "www.{$host}"]))->first();
            if ($lead) {
                Lead::withoutEvents(fn () => $lead->forceFill($asked)->save());
                $n['again']++;
                continue;
            }
            $url = preg_match('~^https?://~i', trim($site)) ? trim($site) : 'https://'.trim($site);
            Lead::withoutEvents(fn () => (new Lead(['name' => $host, 'source' => 'website', 'source_handle' => $host, 'profile_url' => $url, 'bio_link' => $url, 'status' => 'new', 'created_by' => $by]))->forceFill($asked)->save());
            $n['added']++;
        }

        return $n;
    }

    /** Read what waits, for about so many seconds. */
    public function readDue(int $seconds = 45): int
    {
        $until = microtime(true) + $seconds;
        $n = 0;
        while (microtime(true) < $until && ($lead = Lead::query()->whereNotNull('site_asked_at')->whereNull('site_read_at')->orderBy('site_asked_at')->orderBy('id')->first())) {
            // Marked before reading: a site that breaks the reader is not tried for ever.
            Lead::query()->whereKey($lead->id)->toBase()->update(['site_read_at' => now()]);
            try {
                $this->read($lead->refresh());
            } catch (\Throwable $e) {
                report($e);
                $this->keep($lead, ['trouble' => 'The site could not be read.']);
            }
            $n++;
        }

        return $n;
    }

    public function read(Lead $lead): void
    {
        $wants = array_values(array_intersect(self::WANTS, (array) $lead->site_wants)) ?: self::WANTS;
        $url = (string) $lead->bio_link;
        $url = preg_match('~^https?://~i', $url) ? $url : "https://{$url}";
        $home = self::host($url) === null ? null : $this->pages->get($url);
        if ($home === null || $home['body'] === '') {
            $this->keep($lead, ['trouble' => 'The site did not open, or asks not to be read.']);

            return;
        }

        $links = self::links($home);
        $text = [self::words($home['body'])];
        $all = $links;
        foreach ($this->pagesWorthReading($home['url'], $links) as $next) {
            if (($page = $this->pages->get($next)) !== null && $page['body'] !== '' && self::host($page['url']) === self::host($home['url'])) {
                $text[] = self::words($page['body']);
                $all = array_merge($all, self::links($page));
            }
        }
        $text = implode("\n", $text);
        $facts = ['read' => array_values($wants)];
        $fill = [];
        $wantsIt = fn (string $x) => in_array($x, $wants, true);

        if ($wantsIt('phone') && ($phone = self::phone($text, $all)) !== null) {
            $facts['phone'] = $phone;
            if (blank($lead->phone)) {
                $mobile = PhoneNormalizer::canonical($phone);
                if ($mobile !== null && (Client::query()->where('phone_normalized', $mobile)->exists() || VendorFigure::query()->where('phone', $mobile)->exists())) {
                    $facts['already'] = 'vendor';
                } elseif (Lead::query()->whereIn('phone', [$phone, "977{$phone}", "+977{$phone}"])->whereKeyNot($lead->id)->exists()) {
                    $facts['already'] = 'lead';
                } else {
                    $fill['phone'] = $phone;
                }
            }
        }
        if ($wantsIt('email') && ($email = self::email($text, $all)) !== null) {
            $facts['email'] = $email;
            if (blank($lead->email) && Lead::query()->where('email', $email)->whereKeyNot($lead->id)->doesntExist()) {
                $fill['email'] = $email;
            }
        }
        if ($wantsIt('social')) {
            foreach (['instagram', 'tiktok', 'facebook'] as $s) {
                foreach ($all as $href) {
                    if (preg_match("~^https?://(?:www\.|m\.)?{$s}\.com/(@?[\w.\-]{3,})/?(?:\?|$)~i", $href, $m) === 1 && preg_match('/^(sharer|share|p|reel|explore|tr|intent|profile\.php|shopify|wix)$/i', $m[1]) !== 1) {
                        $facts[$s] = "https://www.{$s}.com/{$m[1]}";
                        break;
                    }
                }
            }
        }
        if ($wantsIt('cod')) {
            $facts['cod'] = LeadFit::cod($text, true);
        }
        if ($wantsIt('delivery')) {
            $facts['delivery'] = LeadFit::reach($text);
        }
        if ($wantsIt('courier')) {
            $facts['couriers'] = array_keys(array_filter(self::COURIERS, fn ($like) => preg_match($like, $text) === 1));
        }
        if ($wantsIt('products') && str_contains($home['body'], 'cdn.shopify') && ($p = $this->pages->get(self::origin($home['url']).'/products.json?limit=250')) !== null) {
            $list = json_decode($p['body'], true)['products'] ?? null;
            $facts['products'] = is_array($list) ? count($list) : null;
        } elseif ($wantsIt('products') && stripos($home['body'], 'woocommerce') !== false) {
            $facts['products'] = $this->pages->get(self::origin($home['url']).'/wp-json/wc/store/v1/products?per_page=1')['total'] ?? null;
        }
        if (! self::named($lead) && ($name = self::name($home['body'])) !== null) {
            $fill['name'] = $name;
        }
        $this->keep($lead, array_filter($facts, fn ($v) => $v !== null && $v !== []), $fill);
    }

    private function keep(Lead $lead, array $facts, array $fill = []): void
    {
        Lead::withoutEvents(fn () => $lead->forceFill($fill + ['site_facts' => $facts, 'site_read_at' => now()])->save());
    }

    /** At most four: delivery first, then contact, questions, returns and about. @return array<int,string> */
    private function pagesWorthReading(string $home, array $links): array
    {
        $rank = ['/shipp|deliver/i', '/contact/i', '/faq/i', '/return|exchange|terms/i', '/about/i'];
        $found = [];
        foreach ($links as $href) {
            $path = (string) parse_url($href, PHP_URL_PATH);
            if (self::host($href) !== self::host($home) || str_contains($path, '/product')) {
                continue;
            }
            foreach ($rank as $i => $like) {
                if (preg_match($like, $path) === 1) {
                    $found[strtok($href, '#')] ??= $i;
                    break;
                }
            }
        }
        unset($found[$home]);
        asort($found);

        return array_slice(array_keys($found), 0, 4);
    }

    private static function origin(string $url): string
    {
        return parse_url($url, PHP_URL_SCHEME).'://'.parse_url($url, PHP_URL_HOST);
    }

    /** @return array<int,string> whole addresses, and tel: and mailto: as they are */
    private static function links(array $page): array
    {
        preg_match_all('/\shref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $page['body'], $m);
        $out = [];
        foreach ($m[1] as $i => $a) {
            $href = trim(html_entity_decode($a !== '' ? $a : $m[2][$i]));
            $whole = preg_match('/^(tel|mailto):/i', $href) === 1 ? $href : WebPages::join($page['url'], $href);
            if ($whole !== null) {
                $out[$whole] = true;
            }
        }

        return array_map('strval', array_keys($out));
    }

    private static function words(string $html): string
    {
        $html = preg_replace('~<(script|style|noscript|svg)\b.*?</\1>~is', ' ', $html) ?? '';

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)))));
    }

    private static function name(string $html): ?string
    {
        foreach (['~<meta[^>]+property=["\']og:site_name["\'][^>]+content=["\']([^"\']+)~i', '~<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:site_name~i', '~<title[^>]*>([^<]+)~i'] as $like) {
            if (preg_match($like, $html, $m) === 1) {
                foreach (preg_split('/\s*\|\s*|\s[–—-]\s|:\s/u', html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5)) as $name) {
                    if (($name = trim($name)) !== '' && ! self::plain($name)) {
                        return mb_substr($name, 0, 120);
                    }
                }
            }
        }

        return null;
    }

    /** A Nepali number: the one to tap first, then WhatsApp, then one that is written. */
    private static function phone(string $text, array $links): ?string
    {
        $near = [];
        foreach (['/^tel:(.+)/i', '~(?:wa\.me/|whatsapp\.com/send/?\?(?:.*&)?phone=)([\d+% ]+)~i'] as $like) {
            foreach ($links as $href) {
                if (preg_match($like, $href, $m) === 1) {
                    $near[] = rawurldecode($m[1]);
                }
            }
        }
        preg_match_all('/(?<!\d)(?:\+?977[\s-]*)?(9[678]\d(?:[\s-]?\d){7}|01[\s-]?\d{7})(?!\d)/', $text, $m);
        $line = null;
        foreach (array_merge($near, $m[1]) as $raw) {
            $mobile = PhoneNormalizer::canonical($raw);
            if ($mobile !== null && preg_match('/^9[678]/', $mobile) === 1 && ! in_array($mobile, self::NOT_THEIRS, true)) {
                return $mobile;
            }
            $digits = preg_replace('/^(00)?977/', '0', preg_replace('/\D+/', '', $raw));
            // 01-5970736 is a courier's desk that shops quote.
            $line ??= preg_match('/^0?1\d{7}$/', $digits) === 1 && ! str_ends_with($digits, '15970736') ? '0'.ltrim($digits, '0') : null;
        }

        return $line;
    }

    private static function email(string $text, array $links): ?string
    {
        $near = array_map(fn ($x) => rawurldecode(strtok(substr($x, 7), '?')), array_filter($links, fn ($x) => stripos($x, 'mailto:') === 0));
        preg_match_all('/[\w.+-]+@[\w-]+(?:\.[a-z]{2,})+/i', $text, $m);
        foreach (array_merge($near, $m[0]) as $x) {
            $x = strtolower(trim($x));
            if (filter_var($x, FILTER_VALIDATE_EMAIL) && preg_match('/example\.|yourdomain|domain\.com|sentry|wixpress|\.(png|jpe?g|webp|svg)$/', $x) !== 1) {
                return $x;
            }
        }

        return null;
    }
}
