<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Support\PhoneNormalizer;
use App\Support\VendorMatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Takes what a search or an ad form brought into `leads`, each shop once. */
final class ScraperService
{
    public const SOURCES = ['tiktok', 'instagram', 'facebook', 'maps', 'linkedin'];

    /** Shops the last search left out as vendors: who, which vendor, and what was the same. @var array<int, array{name:string, vendor:string, by:string}> */
    public array $vendors = [];

    /**
     * With $search nobody asked to hear from us: no automation starts, so nothing is
     * sent, and a shop that is a vendor already is left out.
     *
     * @param array<int, array{
     *   name?:string|null,
     *   email?:string|null,
     *   phone?:string|null,
     *   source_handle?:string|null,
     *   raw?:array|null,
     *   also?:array<int, string|null>
     * }> $records
     *
     * With $wants, a new shop's own website is read afterwards for those things. `also` is
     * more numbers and pages of the shop, only to compare with vendors. $by is who brought them.
     *
     * @return array{created:int, duplicates:int, skipped:int}
     */
    public function ingest(string $source, string $keyword, array $records, ?string $location = null, bool $search = false, array $wants = [], ?int $by = null): array
    {
        $created = $duplicates = $skipped = 0;
        $vendors = $search ? new VendorMatch : null;
        $this->vendors = [];
        $nameless = $search ? self::nameless() : [];
        $sites = $search ? Lead::query()->toBase()->whereNotNull('bio_link')->orderByDesc('id')->pluck('id', 'bio_link')->mapWithKeys(fn ($id, $url) => [LeadSites::host((string) $url) ?? '' => $id])->forget('')->all() : [];

        foreach ($records as $row) {
            $email  = $this->normalizeEmail($row['email'] ?? null);
            $phone  = $this->normalizePhone($row['phone'] ?? null);
            $handle = $row['source_handle'] ?? null;
            $name   = $row['name'] ?? null;

            if ($vendors !== null) {
                $also = $row['also'] ?? [];
                $same = $vendors->of($name, [$phone, ...$also], $email, [$row['profile_url'] ?? null, $row['bio_link'] ?? null, VendorMatch::page($source, $handle), ...$also]);
                if ($same !== null) {
                    $duplicates++;
                    // One here as "Unknown" still gets its name, so the check can show who it is.
                    foreach (self::mine($nameless, [$phone, ...$also]) as $id) {
                        Lead::withoutEvents(fn () => Lead::query()->whereKey($id)->where('name', 'Unknown')->first()?->update(['name' => $name ?: 'Unknown'] + ($phone && Lead::query()->where('phone', PhoneNormalizer::canonical($phone) ?? $phone)->doesntExist() ? ['phone' => PhoneNormalizer::canonical($phone) ?? $phone] : [])));
                    }
                    $this->vendors[] = ['name' => $name ?: (string) $handle] + $same;
                    continue;
                }
            }

            if ($search && ($mobile = PhoneNormalizer::canonical($phone)) !== null) {
                // As sales types it, unless it was kept the long way before.
                $phone = Lead::query()->whereIn('phone', [$mobile, '977'.$mobile, $phone])->value('phone') ?? $mobile;
            }

            // Need *something* to identify the row. Even just a name or handle is fine —
            // some sources (Maps places without a phone, IG posts without bio contact)
            // legitimately have no email/phone.
            if (!$email && !$phone && !$handle && empty($name)) {
                $skipped++;
                continue;
            }

            // Dedup precedence: email > phone > (source + handle). Without any of those
            // we just insert without a guard (each scrape pass writes a fresh row).
            $key = match (true) {
                (bool) $email  => ['email'  => $email],
                (bool) $phone  => ['phone'  => $phone],
                (bool) $handle => ['source' => $source, 'source_handle' => $handle],
                default        => null,
            };

            // A shop found before, perhaps without its number or under its website.
            $host = $search ? LeadSites::host($row['bio_link'] ?? null) : null;
            if ($search && ! ($key && Lead::query()->where($key)->exists())) {
                $id = ($handle ? Lead::query()->where('source', $source)->where('source_handle', $handle)->value('id') : null) ?? $sites[$host] ?? null;
                // With no number, page or site there is only the name to know it by.
                if ($id === null && $key === null && filled($name)) {
                    $id = Lead::query()->whereNotNull('scrape_keyword')->where('name', $name)->value('id');
                }
                $key = $id ? ['id' => $id] : $key;
            }
            // One saved as "Unknown" before gets its name, and its own number back.
            if ($nameless !== [] && filled($name)) {
                $mine = self::mine($nameless, [$phone, ...($row['also'] ?? [])]);
                $there = $key ? Lead::query()->where($key)->value('id') : null;
                foreach ($mine as $id) {
                    if ($there === null) {
                        $there = $id;
                        $key = ['id' => $id];
                    } elseif ($id !== $there) {
                        $this->second($id, (string) $name, $there);
                    }
                }
            }

            $payload = [
                'name'                 => $name ?: 'Unknown',
                'email'                => $email,
                'phone'                => $phone,
                'source'               => $source,
                'source_handle'        => $handle,
                'profile_url'          => $row['profile_url']    ?? null,
                'bio'                  => $row['bio']            ?? null,
                'bio_link'             => $row['bio_link']       ?? null,
                'scrape_keyword'       => $keyword,
                'scrape_location'      => $location,
                'location_label'       => $row['location_label'] ?? null,
                'city'                 => $row['city']           ?? null,
                'country'              => $row['country']        ?? null,
                'latitude'             => $row['latitude']       ?? null,
                'longitude'            => $row['longitude']      ?? null,
                'raw_scraped_payload'  => $row['raw'] ?? $row,
                'status'               => LeadStatus::New,
            ] + ($by === null ? [] : ['created_by' => $by]);

            try {
                DB::transaction(function () use ($key, $payload, $search, $wants, &$created, &$duplicates) {
                    if ($key) {
                        $lead = Lead::query()->where($key)->lockForUpdate()->first();
                        if ($lead) {
                            $duplicates++;
                            if ($search && $lead->name === 'Unknown' && $payload['name'] !== 'Unknown') {
                                $lead->fill(['raw_scraped_payload' => $payload['raw_scraped_payload']] + ($lead->source === 'import' ? ['source' => $payload['source']] : []) + ($payload['phone'] ? ['phone' => $payload['phone']] : []));
                            }
                            // Enrich the existing record with any previously-missing fields.
                            $lead->fill(array_filter([
                                'phone'          => $lead->phone          ?: $payload['phone'],
                                'email'          => $lead->email          ?: $payload['email'],
                                'name'           => LeadSites::named($lead) || $payload['name'] === 'Unknown' ? $lead->name : $payload['name'],
                                'source_handle'  => $lead->source_handle  ?: $payload['source_handle'],
                                'profile_url'    => $lead->profile_url    ?: $payload['profile_url'],
                                'bio'            => $lead->bio            ?: $payload['bio'],
                                'bio_link'       => $lead->bio_link       ?: $payload['bio_link'],
                                'location_label' => $lead->location_label ?: $payload['location_label'],
                                'city'           => $lead->city           ?: $payload['city'],
                                'country'        => $lead->country        ?: $payload['country'],
                                'latitude'       => $lead->latitude       ?: $payload['latitude'],
                                'longitude'      => $lead->longitude      ?: $payload['longitude'],
                            ]))->save();
                            return;
                        }
                    }

                    $lead = $search ? Lead::withoutEvents(fn () => Lead::create($payload)) : Lead::create($payload);
                    if ($wants !== [] && LeadSites::host($payload['bio_link']) !== null) {
                        Lead::withoutEvents(fn () => $lead->forceFill(['site_wants' => $wants, 'site_asked_at' => now()])->save());
                    }
                    $created++;
                });
            } catch (\Throwable $e) {
                Log::warning('scraper.ingest_failed', [
                    'source' => $payload['source'], 'keyword' => $payload['scrape_keyword'],
                    'error'  => $e->getMessage(),
                ]);
                $skipped++;
            }
        }

        return compact('created', 'duplicates', 'skipped');
    }

    private function normalizeEmail(?string $email): ?string
    {
        if (!$email) return null;
        $email = strtolower(trim($email));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** @param array<string, int> $nameless @return array<int, int> */
    private static function mine(array $nameless, array $phones): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($p) => $nameless[PhoneNormalizer::canonical($p) ?? preg_replace('/\D+/', '', (string) $p)] ?? null, $phones))));
    }

    /** Found leads without a name, by their number and every mobile in it: two numbers in one cell were once kept as one. @return array<string, int> */
    private static function nameless(): array
    {
        $ids = [];
        foreach (Lead::query()->where('name', 'Unknown')->whereNotNull('scrape_keyword')->whereNotNull('phone')->pluck('phone', 'id') as $id => $phone) {
            // One after the other from the start: a landline has 9 digits with its 0, a mobile 10.
            preg_match_all('/\G(?:(?:977)?(9[678]\d{8})|0\d{8})/', $phone, $m);
            foreach ([...array_filter($m[1]), $phone] as $number) {
                $ids[$number] ??= $id;
            }
        }

        return $ids;
    }

    /** A nameless lead whose shop is here under another lead: named, and set aside if nobody works on it. Not deleted. */
    private function second(int $id, string $name, int $of): void
    {
        $lead = Lead::query()->whereKey($id)->where('name', 'Unknown')->first();
        if ($lead === null) {
            return;
        }
        $aside = $lead->status === LeadStatus::New && $lead->assigned_to === null;
        Lead::withoutEvents(fn () => $lead->update(['name' => $name] + ($aside ? ['status' => LeadStatus::Dormant] : [])));
        LeadActivity::create(['lead_id' => $id, 'type' => $aside ? 'status_changed' : 'edited', 'field' => $aside ? 'status' : 'name', 'from_value' => $aside ? 'new' : 'Unknown', 'to_value' => $aside ? "dormant: the same shop as lead {$of}" : $name, 'created_at' => now()]);
    }

    private function normalizePhone(?string $phone): ?string
    {
        if (!$phone) return null;
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        return strlen($digits) >= 7 ? $digits : null;
    }
}
