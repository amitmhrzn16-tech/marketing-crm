<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Client;
use App\Models\Lead;
use App\Models\VendorFigure;
use App\Services\LeadSites;

/**
 * Is this shop a vendor already? Most shops we find show no number, so their email,
 * website, social pages and name are compared too. Load one per request or job.
 */
final class VendorMatch
{
    /** @var array<string, string> what identifies a vendor => the vendor's name */
    private array $known = [];

    public function __construct()
    {
        $clients = Client::query()->toBase()->get(['name', 'mobile', 'phone_normalized', 'other_phone', 'email', 'website', 'facebook_url', 'instagram_url']);
        foreach ($clients as $c) {
            $this->learn($c->name, [$c->phone_normalized, $c->mobile, $c->other_phone], $c->email, [$c->website, self::page('instagram', $c->instagram_url), self::page('facebook', $c->facebook_url)]);
        }
        foreach (VendorFigure::query()->toBase()->get(['name', 'phone']) as $v) {
            $this->learn($v->name, [$v->phone]);
        }
    }

    /**
     * @param array<int, string|null> $phones
     * @param array<int, string|null> $links
     * @return array{vendor:string, by:string}|null
     */
    public function of(?string $name, array $phones = [], ?string $email = null, array $links = []): ?array
    {
        foreach (self::keys($name, $phones, $email, $links) as $key) {
            if (isset($this->known[$key])) {
                return ['vendor' => $this->known[$key], 'by' => strstr($key, ':', true)];
            }
        }

        return null;
    }

    /** @return array{vendor:string, by:string}|null */
    public function ofLead(Lead $lead): ?array
    {
        $f = (array) $lead->site_facts;

        return $this->of($lead->name, [$lead->phone, $f['phone'] ?? null], $lead->email ?? $f['email'] ?? null, [
            $lead->profile_url, $lead->bio_link, self::page((string) $lead->source, $lead->source_handle),
            $f['instagram'] ?? null, $f['tiktok'] ?? null, $f['facebook'] ?? null,
        ]);
    }

    /** Leads that are vendors already. @return array<int, int> */
    public function leadIds(): array
    {
        $ids = [];
        foreach (Lead::query()->select(['id', 'name', 'phone', 'email', 'source', 'source_handle', 'profile_url', 'bio_link', 'site_facts'])->lazyById(500) as $lead) {
            if ($this->ofLead($lead) !== null) {
                $ids[] = $lead->id;
            }
        }

        return $ids;
    }

    /** A handle as its page's address. An address stays as it is. */
    public static function page(string $site, ?string $handle): ?string
    {
        $handle = trim((string) $handle);
        if ($handle === '' || ! in_array($site, ['instagram', 'tiktok', 'facebook'], true)) {
            return null;
        }

        return str_contains($handle, '/') ? $handle : "https://www.{$site}.com/".ltrim($handle, '@');
    }

    private function learn(?string $name, array $phones, ?string $email = null, array $links = []): void
    {
        foreach (self::keys($name, $phones, $email, $links) as $key) {
            $this->known[$key] ??= (string) $name;
        }
    }

    /** The surest first. @return array<int, string> */
    private static function keys(?string $name, array $phones, ?string $email, array $links): array
    {
        $keys = [];
        foreach ($phones as $phone) {
            // Numbers inside an address are not a phone number.
            $keys[] = preg_match('/[a-z]/i', (string) $phone) === 1 || ($p = PhoneNormalizer::canonical($phone)) === null ? null : "phone:{$p}";
        }
        $email = strtolower(trim((string) $email));
        $keys[] = str_contains($email, '@') ? "email:{$email}" : null;
        foreach ($links as $link) {
            $keys[] = self::link((string) $link);
        }
        $keys[] = ($n = self::name((string) $name)) === null ? null : "name:{$n}";

        return array_values(array_filter($keys));
    }

    private static function link(string $url): ?string
    {
        if (preg_match('~(?:^|[/.])(instagram|tiktok|facebook|fb)\.com/(?:profile\.php\?(?:\S*&)?id=(\d+)|@?([\w.\-]{2,}))~i', $url, $m) === 1) {
            $who = strtolower($m[2] !== '' ? $m[2] : ($m[3] ?? ''));
            $site = strtolower($m[1]) === 'fb' ? 'facebook' : strtolower($m[1]);

            return in_array($who, ['p', 'reel', 'reels', 'share', 'sharer', 'explore', 'people', 'pages', 'groups', 'watch', 'profile.php'], true) ? null : "{$site}:{$who}";
        }
        $host = trim($url) === '' ? null : LeadSites::host($url);

        return $host === null ? null : "website:{$host}";
    }

    /** Small letters and digits only, no branch, "Pvt. Ltd." or "Nepal". Null when too little is left to tell shops apart. */
    private static function name(string $name): ?string
    {
        $n = preg_replace(['/\b(pvt|private)\b\.?|\b(ltd|limited)\b\.?/u', '/\bnepal\b/u', '/[^\p{L}\p{M}\p{N}]+/u'], ['', '', ''], VendorFigure::key($name));
        $plain = ['shop', 'store', 'onlineshop', 'onlinestore', 'onlineshopping', 'fashion', 'clothing', 'boutique', 'collection', 'home', 'unknown', 'vendor', 'fashionstore', 'clothingstore', 'ladiesfashion', 'babyshop', 'kidswear', 'menswear'];

        return mb_strlen((string) $n) < 4 || in_array($n, $plain, true) ? null : $n;
    }
}
