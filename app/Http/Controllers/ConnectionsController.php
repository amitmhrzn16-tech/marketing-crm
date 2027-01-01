<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\LeadSearchSetting;
use App\Models\Link;
use App\Services\MetaAds;
use App\Services\MetaPosts;
use App\Services\NewVendors;
use App\Services\Refused;
use App\Services\SupportNews;
use App\Support\Systems;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** What this system is connected to, and where an admin types each key. A saved key is never shown again. */
class ConnectionsController extends Controller
{
    public function __invoke(NewVendors $vendors): JsonResponse
    {
        return response()->json([
            'new_vendors' => $vendors->setup(fresh: true),
            'systems' => collect(Systems::ALL)->map(fn ($s, string $name) => $this->one($name))->values(),
            'others' => [
                ['name' => 'COD cash-outs', 'what' => 'Accounting sends each paid cash-out and its commission.', 'set' => trim((string) config('services.packrs.webhook_secret')) !== ''],
                ['name' => 'Parcel search', 'what' => 'Asks packrscourier.com.np where a customer\'s parcels are. It needs no key.', 'set' => trim((string) config('services.website.url')) !== ''],
                ['name' => 'Lead search', 'what' => 'Finds shops on Google Maps and Instagram through Apify. Its key goes in under Leads, Lead search.', 'set' => LeadSearchSetting::key() !== ''],
            ],
        ]);
    }

    /** PUT /admin/connections/{name}: tried where that is free, then kept locked. An empty key box keeps the old key. */
    public function save(Request $request, string $name): JsonResponse
    {
        $system = Systems::ALL[$name] ?? abort(404);
        $link = Link::named($name);
        $rules = [];
        foreach ($system['fields'] as $key => $f) {
            $has = ($f['secret'] ?? false) && $link->secret($key) !== '';
            $rules[$key] = array_filter([$has || ($f['optional'] ?? false) ? 'nullable' : 'required', 'string', 'max:1000',
                ($f['email'] ?? false) ? 'email' : null, ($f['url'] ?? false) ? (app()->isProduction() ? 'url:https' : 'url') : null, isset($f['pattern']) ? 'regex:'.$f['pattern'] : null]);
        }
        $typed = array_map(fn ($v) => trim((string) $v), $request->validate($rules, [], array_map(fn ($f) => mb_strtolower($f['label']), $system['fields'])));
        $secrets = $link->secrets ?? [];
        $settings = $link->settings ?? [];
        foreach ($system['fields'] as $key => $f) {
            if ($f['secret'] ?? false) {
                $secrets[$key] = ($typed[$key] ?? '') !== '' ? $typed[$key] : ($secrets[$key] ?? '');
            } else {
                $settings[$key] = $typed[$key] ?? '';
            }
        }
        try {
            $settings = $this->check($name, $secrets, $settings) + $settings;
        } catch (Refused $e) {
            abort(422, $e->getMessage().' Nothing was changed.');
        }
        $new = ! $link->exists;
        $link->fill(['secrets' => $secrets, 'settings' => $settings, 'problem' => null, 'checked_at' => ($system['check'] ?? false) ? now() : null, 'changed_by' => $request->user()->id]);
        if ($new) {
            $link->on = true;
        }
        $link->save();

        return response()->json($this->one($name));
    }

    /** PATCH /admin/connections/support: the switch, and which news it gets. */
    public function news(Request $request): JsonResponse
    {
        $given = $request->validate(['on' => ['sometimes', 'boolean'], 'events' => ['sometimes', 'array'], 'events.*' => ['in:'.implode(',', array_keys(SupportNews::EVENTS))]]);
        $link = Link::named('support');
        abort_unless($link->exists, 409, 'Connect the support system first.');
        $link->update(['on' => $given['on'] ?? $link->on, 'settings' => (isset($given['events']) ? ['events' => array_values(array_unique($given['events']))] : []) + ($link->settings ?? [])]);

        return response()->json($this->one('support'));
    }

    /** DELETE /admin/connections/{name}: the key typed here is gone. One in the server's own settings stays. */
    public function forget(string $name): JsonResponse
    {
        abort_unless(isset(Systems::ALL[$name]), 404);
        Link::query()->where('name', $name)->delete();
        Cache::forget('meta-ads:overview');

        return response()->json($this->one($name));
    }

    /** What the system itself says about the key. Reads only, but for the support system's test notice. */
    private function check(string $name, array $secrets, array $settings): array
    {
        if ($name === 'support') {
            app(SupportNews::class)->check($settings['address'], $secrets['key']);
        }
        if ($name === 'meta_ads') {
            Cache::forget('meta-ads:overview');
            $id = MetaAds::digits($settings['account_id']);

            return ['account_id' => $id, 'account_name' => app(MetaAds::class)->account($secrets['access_token'], $id)['name']];
        }
        if ($name === MetaPosts::NAME) {
            return app(MetaPosts::class)->account($secrets['access_token'], $settings['page_id']);
        }
        if ($name === 'brevo') {
            try {
                $r = Http::timeout(15)->acceptJson()->withHeaders(['api-key' => $secrets['api_key']])->get('https://api.brevo.com/v3/account');
            } catch (ConnectionException) {
                throw new Refused('Brevo could not be reached.');
            }
            if (! $r->successful()) {
                throw new Refused($r->clientError() ? 'Brevo refused the key.' : 'Brevo can\'t answer right now.');
            }
        }

        return [];
    }

    private function one(string $name): array
    {
        $s = Systems::ALL[$name];
        $link = Link::named($name);
        $had = fn (array $f) => collect($f['config'] ?? [])->contains(fn ($c) => trim((string) config($c)) !== '');
        $fields = collect($s['fields'])->map(fn (array $f, string $key) => [
            'key' => $key, 'label' => $f['label'], 'hint' => $f['hint'] ?? null, 'secret' => $f['secret'] ?? false, 'optional' => $f['optional'] ?? false,
            'set' => (($f['secret'] ?? false) ? $link->secret($key) !== '' : (string) $link->setting($key) !== '') || (! $link->exists && $had($f)),
            'value' => ($f['secret'] ?? false) ? null : (string) $link->setting($key, $link->exists ? '' : (string) config($f['config'][0] ?? 'services.none')),
        ])->values();

        return ['name' => $name, 'title' => $s['title'], 'what' => $s['what'], 'care' => $s['care'] ?? null, 'steps' => $s['steps'],
            'address' => isset($s['address']) ? url($s['address']) : null, 'fields' => $fields,
            'set' => $fields->every(fn ($f) => $f['set'] || $f['optional']), 'here' => $link->exists,
            'checked_at' => $link->checked_at?->toIso8601String(), 'problem' => $link->problem, 'account' => $link->setting('account_name'),
        ] + ($name === 'support' ? ['on' => SupportNews::isOn(), 'events' => $link->setting('events', app(SupportNews::class)->usual()), 'can_tell' => SupportNews::EVENTS] : []);
    }
}
