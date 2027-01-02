<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadStatus;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\CodCashout;
use App\Models\Lead;
use App\Models\VendorActivity;
use App\Models\VendorCare;
use App\Models\VendorFigure;
use App\Models\VendorLink;
use App\Support\PhoneNormalizer;
use App\Support\ShopName;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Makes a client here for each vendor the DMS has and marketing hasn't, so that
 * its chats, problems, cash-outs and follow-ups have a record to hang on.
 *
 * It only writes here. These vendors are in accounting and the DMS already, so
 * no model event runs: no automation, no message, no Slack post, no news to
 * support, no KYC date, and nothing goes back to accounting to be made twice.
 */
class VendorLister
{
    /** More new ones than this at once isn't an ordinary day, so a person looks first. */
    public const AT_ONCE = 25;

    /** Every half hour, after the DMS's list was read. Off until an admin switched it on. */
    public function run(VendorCare $care): void
    {
        if (! $care->list_on) {
            return;
        }
        Cache::lock('list-vendors', 300)->get(function () use ($care) {
            $this->fillNumbers();
            $add = $this->plan($care)['add'];
            if (count($add) > self::AT_ONCE) {
                $care->update(['list_problem' => count($add).' vendors are missing at once, more than on an ordinary day. Look at them and press Add them.']);

                return;
            }
            $this->add($add);
            $care->update(['listed_at' => now(), 'list_problem' => null]);
        });
    }

    /** An admin saw the list and said yes to this many. @return int how many were added, or -1 when the list has changed since */
    public function addAll(VendorCare $care, int $seen): int
    {
        return Cache::lock('list-vendors', 300)->block(10, function () use ($care, $seen) {
            $add = $this->plan($care)['add'];
            if (count($add) !== $seen) {
                return -1;
            }
            $this->add($add);
            $care->update(['list_on' => true, 'listed_at' => now(), 'list_problem' => null]);

            return $seen;
        });
    }

    /**
     * Who would be added, who a person has to settle, and who shares a number. Changes nothing.
     *
     * @return array{add: list<VendorActivity>, ask: list<array{vendor: VendorActivity, why: string, close: list<array{id: int, name: string, mobile: string}>}>,
     *     shared: list<array{vendor: VendorActivity, with: string}>, older: int, missing: int}
     */
    public function plan(VendorCare $care): array
    {
        $find = VendorFigure::finder();
        $missing = VendorActivity::query()->orderByDesc('month')->orderByDesc('ever')->orderBy('id')->get()
            ->filter(fn (VendorActivity $v) => $find($v->name, $v->phone) === null)->values();
        $links = VendorLink::query()->get()->keyBy('name_key');
        $since = Carbon::parse($care->activity_to ?? now())->subDays($care->list_within)->toDateString();
        $recent = $missing->filter(fn (VendorActivity $v) => $v->last_parcel_on !== null && $v->last_parcel_on->toDateString() >= $since);
        $plan = ['add' => [], 'ask' => [], 'shared' => [], 'older' => $missing->count() - $recent->count(), 'missing' => $missing->count()];

        // Every name a client goes by: its own here, and the one it has in the DMS.
        $known = Client::query()->toBase()->get(['id', 'name', 'mobile'])->map(fn ($c) => ['client' => $c, 'parts' => ShopName::parts((string) $c->name)])->all();
        foreach (VendorActivity::query()->whereNotNull('client_id')->with('client:id,name,mobile')->get() as $v) {
            $known[] = ['client' => $v->client, 'parts' => ShopName::parts($v->name)];
        }
        $numbers = [];
        foreach ($recent as $v) {
            $link = $links->get($v->name_key);
            if ($link?->isOut()) {
                continue;
            }
            $parts = ShopName::parts($v->name);
            if ($link?->state !== VendorLink::OWN) {
                if (ShopName::odd($v->name)) {
                    $plan['ask'][] = ['vendor' => $v, 'why' => 'odd', 'close' => []];

                    continue;
                }
                $close = collect($known)->filter(fn (array $k) => ShopName::close($parts, $k['parts']))->pluck('client')->unique(fn ($c) => $c->id ?? $c->name)->values();
                if ($close->isNotEmpty()) {
                    $plan['ask'][] = ['vendor' => $v, 'why' => 'close', 'close' => $close->take(4)->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'mobile' => $c->mobile])->all()];

                    continue;
                }
            }
            // One owner, two shops: the number decides, as everywhere here.
            if ($v->phone !== null && isset($numbers[$v->phone])) {
                $plan['shared'][] = ['vendor' => $v, 'with' => $numbers[$v->phone]];

                continue;
            }
            if ($v->phone !== null) {
                $numbers[$v->phone] = $v->name;
            }
            $plan['add'][] = $v;
            $known[] = ['client' => (object) ['id' => null, 'name' => $v->name, 'mobile' => $v->phone], 'parts' => $parts];
        }

        return $plan;
    }

    /** A person's word about one vendor. */
    public function settle(VendorActivity $v, string $state, ?Client $client, int $by): void
    {
        DB::transaction(function () use ($v, $state, $client, $by) {
            VendorLink::updateOrCreate(['name_key' => $v->name_key], ['name' => $v->name, 'state' => $state, 'client_id' => $client?->id, 'settled_by' => $by]);
            if ($client !== null) {
                // Its number in the DMS, when the record has another one.
                if ($v->phone !== null && $v->phone !== $client->phone_normalized && blank($client->other_phone)) {
                    Client::withoutEvents(fn () => $client->update(['other_phone' => $v->phone]));
                }
                // The list may have shown it under another client before.
                VendorActivity::whereKey($v->id)->update(['client_id' => $client->id]);
                VendorFigure::where('name_key', $v->name_key)->update(['client_id' => $client->id]);
                ClientActivity::create(['client_id' => $client->id, 'user_id' => $by, 'type' => 'vendor', 'to_value' => mb_substr("Is {$v->name} in the DMS", 0, 250), 'created_at' => now()]);
            }
        });
        if ($state === VendorLink::SAME) {
            $this->join();
        } elseif ($state === VendorLink::OWN && VendorCare::row()->list_on) {
            $this->run(VendorCare::row());
        }
    }

    /** @param list<VendorActivity> $vendors */
    private function add(array $vendors): void
    {
        $leads = $vendors === [] ? collect() : Lead::query()->whereNotNull('phone')->whereNotIn('status', [LeadStatus::Converted->value])->get()
            ->groupBy(fn (Lead $l) => PhoneNormalizer::canonical($l->phone) ?? '-');
        foreach ($vendors as $v) {
            DB::transaction(fn () => $this->addOne($v, $v->phone === null ? null : $leads->get($v->phone)?->first()));
        }
        $this->join();
    }

    private function addOne(VendorActivity $v, ?Lead $lead): void
    {
        $link = VendorLink::updateOrCreate(['name_key' => $v->name_key], ['name' => $v->name, 'state' => VendorLink::LISTED]);
        $email = $lead?->email !== null && ! Client::where('email', $lead->email)->exists() ? mb_substr($lead->email, 0, 160) : null;
        $page = $lead ? (['instagram' => 'instagram_url', 'facebook' => 'facebook_url'][$lead->source] ?? 'website') : null;
        $client = Client::withoutEvents(fn () => tap(new Client(array_filter([
            'name' => mb_substr($v->name, 0, 160),
            // The column needs one, and no two alike. This one can't be read as a number.
            'mobile' => $v->phone ?? "No number yet ({$link->id})",
            'phone_normalized' => $v->phone,
            'email' => $email, 'city' => $lead?->city === null ? null : mb_substr($lead->city, 0, 80),
            'status' => 'Added', 'onboarding_date' => now()->toDateString(),
            ...($page && mb_strlen((string) $lead->profile_url) <= 255 ? [$page => $lead->profile_url] : []),
        ], 'filled')), fn (Client $c) => $c->forceFill(['added_from' => 'dms'])->save()));
        $link->update(['client_id' => $client->id]);
        ClientActivity::create(['client_id' => $client->id, 'user_id' => null, 'type' => 'created', 'to_value' => 'Listed by itself: it is a vendor in the DMS already'.($lead ? ", and was lead #{$lead->id}" : ''), 'created_at' => now()]);
        // As when a person makes the lead a client, but without the automations that wait for a won lead.
        $lead?->forceFill(['status' => LeadStatus::Converted, 'converted_at' => $lead->converted_at ?: now()])->saveQuietly();
    }

    /** Everything that came in before the records were there, and the second shops of one owner. */
    private function join(): void
    {
        $find = VendorFigure::finder();
        foreach ([VendorActivity::class, VendorFigure::class] as $model) {
            foreach ($model::query()->whereNull('client_id')->get() as $v) {
                if (($id = $find($v->name, $v->phone)) !== null) {
                    $model::whereKey($v->id)->update(['client_id' => $id]);
                }
            }
        }
        $settled = VendorLink::query()->whereNotNull('client_id')->pluck('client_id', 'name_key');
        foreach (CodCashout::query()->whereNull('client_id')->whereNotNull('vendor_name')->distinct()->pluck('vendor_name') as $name) {
            if (isset($settled[$key = ShopName::key($name)])) {
                CodCashout::whereNull('client_id')->where('vendor_name', $name)->update(['client_id' => $settled[$key]]);
            }
        }
    }

    /** Accounting learned a number after the vendor was listed without one. */
    private function fillNumbers(): void
    {
        VendorActivity::query()->whereNotNull('phone')->whereHas('client', fn ($q) => $q->where('added_from', 'dms')->whereNull('phone_normalized'))->with('client')->get()
            ->unique('client_id')->reject(fn (VendorActivity $v) => Client::where('phone_normalized', $v->phone)->orWhere('mobile', $v->phone)->exists())
            ->each(fn (VendorActivity $v) => Client::withoutEvents(fn () => $v->client->update(['mobile' => $v->phone, 'phone_normalized' => $v->phone])));
    }
}
