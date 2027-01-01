<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadStatus;
use App\Models\Lead;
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
                $key = $id ? ['id' => $id] : $key;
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

    private function normalizePhone(?string $phone): ?string
    {
        if (!$phone) return null;
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        return strlen($digits) >= 7 ? $digits : null;
    }
}
