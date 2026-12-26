<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\VendorState;
use App\Models\Client;
use App\Models\User;
use App\Models\VendorDetail;
use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Hands an approved vendor to accounting, which makes it in its own books and
 * in the DMS, and asks how far it is. Accounting holds the rules (same number,
 * same vendor; nothing made twice): nothing here writes to the DMS.
 *
 * The secret both sites share opens it, so there is no key to set; it is then on
 * once accounting's own switch is on Practice or Live. An address and key of its
 * own (ACCOUNTING_NEW_VENDORS_URL) come first and keep it on. While it is off a
 * new client goes the way it always did, through AccountingVendorSync.
 */
class NewVendors
{
    private const TIMEOUT_SECONDS = 20;

    /** What the DMS can't do without, and how a person calls it. */
    private const NEEDED = ['name' => 'Shop name', 'mobile' => 'Mobile number', 'email' => 'Email', 'owner_first_name' => "Owner's first name",
        'owner_last_name' => "Owner's last name", 'city' => 'City', 'branch' => 'Packrs branch'];

    private const KEPT = 'new-vendors:setup';

    /** Accounting's switch as last heard, so that an hour without an answer turns nothing on or off. */
    private const LAST_MODE = 'new-vendors:mode';

    public function isOn(): bool
    {
        // With an address of its own there is nothing to ask first.
        return $this->link()[2] || $this->setup()['on'];
    }

    /** @return array{connected: bool, on: bool, mode: string, cities: list<string>, branches: list<string>, problem: ?string} */
    public function setup(bool $fresh = false): array
    {
        [$url, , $own] = $this->link();
        if ($url === '') {
            return ['connected' => false, 'on' => false, 'mode' => 'off', 'cities' => [], 'branches' => [], 'problem' => null];
        }
        if (! $fresh && is_array($had = Cache::get(self::KEPT))) {
            return $had;
        }
        try {
            $answer = $this->http()->get($url.'/setup');
            $problem = $answer->successful() ? null : $this->why($answer);
        } catch (\Throwable) {
            [$answer, $problem] = [null, 'Accounting could not be reached.'];
        }
        $heard = $problem === null;
        $mode = $heard ? (string) $answer->json('mode', 'off') : (string) Cache::get(self::LAST_MODE, 'off');
        $setup = ['connected' => true, 'on' => $own || $mode !== 'off', 'mode' => $mode, 'cities' => $heard ? (array) $answer->json('cities') : [],
            'branches' => $heard ? (array) $answer->json('branches') : [], 'problem' => $problem];
        if ($heard) {
            Cache::forever(self::LAST_MODE, $mode);
        }
        // No answer is kept too, for a minute: not every page should wait for it again.
        Cache::put(self::KEPT, $setup, $heard ? 300 : 60);

        return $setup;
    }

    /** @return array<string, string> field => what is missing */
    public function missing(Client $client): array
    {
        $missing = [];
        foreach (self::NEEDED as $field => $name) {
            if (trim((string) $client->{$field}) === '') {
                $missing[$field] = "{$name} is missing.";
            }
        }
        // A lead without an email or a number got a stand-in when it became a client.
        if (str_ends_with((string) $client->email, '@no-email.placeholder')) {
            $missing['email'] = 'Email is missing.';
        }
        if (! isset($missing['mobile']) && PhoneNormalizer::canonical($client->mobile) === null) {
            $missing['mobile'] = 'The mobile number needs 10 digits, starting with 9.';
        }

        return $missing;
    }

    /**
     * Is this shop there already? Changes nothing. What could not be asked is
     * said, so that nobody reads silence as "it is new".
     *
     * @return array{here: ?array{id: int, name: string}, same: array, close: array, unchecked: array}
     */
    public function look(array $vendor, ?int $except = null): array
    {
        $number = PhoneNormalizer::canonical($vendor['mobile'] ?? null);
        $here = $number === null ? null : Client::where('phone_normalized', $number)->when($except, fn ($q) => $q->whereKeyNot($except))->first(['id', 'name']);
        $seen = ['here' => $here?->only(['id', 'name']), 'same' => [], 'close' => [], 'unchecked' => []];
        if (! $this->isOn()) {
            return $seen;
        }
        try {
            $answer = $this->http()->post($this->url().'/check', ['vendor' => $this->typed($vendor)]);
            if ($answer->successful()) {
                return ['here' => $seen['here'], 'same' => (array) $answer->json('same'), 'close' => (array) $answer->json('close'), 'unchecked' => (array) $answer->json('unchecked')];
            }
            $why = $this->why($answer);
        } catch (\Throwable) {
            $why = 'Accounting could not be reached.';
        }

        return ['unchecked' => ['accounting' => $why, 'dms' => $why]] + $seen;
    }

    /** The admin's yes. It holds also when accounting can't be reached: follow() hands it in later. */
    public function approve(Client $client, User $admin): void
    {
        if (($missing = $this->missing($client)) !== []) {
            throw new HttpException(422, implode(' ', $missing));
        }
        $setup = $this->setup(fresh: true);
        if ($setup['problem'] === null && $setup['mode'] === 'off') {
            throw new HttpException(409, 'Making new vendors is switched off in accounting, so this vendor still waits.');
        }
        $client->update(['vendor_state' => VendorState::Approved, 'vendor_note' => null, 'vendor_steps' => null,
            'vendor_approved_by' => $admin->id, 'vendor_approved_at' => now()]);
        $this->follow($client);
    }

    /** Hands it in, or asks how far it is. Safe to call again: accounting knows it by its ref. */
    public function follow(Client $client): void
    {
        try {
            $answer = $client->vendor_steps === null
                ? $this->http()->post($this->url(), ['ref' => $this->ref($client), 'details' => $this->details($client), 'asked_by' => $client->creator?->name,
                    'approved_by' => $client->vendorApprover?->name ?? 'an admin', 'vendor' => $this->typed($client->getAttributes())])
                : $this->http()->get($this->url().'/'.$this->ref($client));
        } catch (\Throwable) {
            $client->update(['vendor_note' => 'Accounting could not be reached. It is tried again every minute.']);

            return;
        }
        if ($answer->successful()) {
            $this->keep($client, $answer);

            return;
        }
        // Switched off or down can pass by itself. A no to the details can't.
        $passes = $answer->status() === 409 || $answer->status() === 429 || $answer->serverError();
        $client->update(['vendor_state' => $passes ? $client->vendor_state : VendorState::Person, 'vendor_note' => $this->why($answer)]);
    }

    /** After a person looked at what stopped it, or to make a practised one for real. */
    public function again(Client $client): void
    {
        if (($missing = $this->missing($client)) !== []) {
            throw new HttpException(422, implode(' ', $missing));
        }
        if ($client->vendor_steps === null) {
            $client->update(['vendor_state' => VendorState::Approved, 'vendor_note' => null]);
            $this->follow($client);

            return;
        }
        try {
            $answer = $this->http()->post($this->url().'/'.$this->ref($client).'/again', ['vendor' => $this->typed($client->getAttributes()), 'details' => $this->details($client)]);
        } catch (\Throwable) {
            throw new HttpException(503, 'Accounting could not be reached. Try again in a minute.');
        }
        if (! $answer->successful()) {
            throw new HttpException($answer->clientError() ? $answer->status() : 503, $this->why($answer));
        }
        $this->keep($client, $answer);
    }

    private function keep(Client $client, Response $answer): void
    {
        $client->update(['vendor_state' => VendorState::tryFrom((string) $answer->json('state')) ?? VendorState::Person,
            'vendor_steps' => (array) $answer->json('steps'), 'vendor_note' => null]);
        if ($client->details?->kyc_sent !== null && $answer->json('kyc_state')) {
            $client->details->update(['kyc_sent' => $answer->json('kyc_state')]);
        }
        $this->sendKyc($client);
    }

    /** What isn't final yet: a vendor on its way, and a checked KYC on its way after it. */
    public function open(): Builder
    {
        return Client::where(fn ($q) => $q->whereIn('vendor_state', [VendorState::Approved->value, VendorState::Trying->value])
            ->orWhere(fn ($w) => $w->whereNotNull('vendor_steps')->whereHas('details', fn ($d) => $d->where('kyc_state', VendorDetail::CHECKED)
                ->where(fn ($s) => $s->whereNull('kyc_sent')->orWhereIn('kyc_sent', [VendorState::Approved->value, VendorState::Trying->value])))));
    }

    /**
     * A checked KYC goes after its vendor. Handed in twice, accounting keeps one.
     * One it can't take now waits for the next minute.
     */
    public function sendKyc(Client $client): void
    {
        $d = $client->details;
        if (! $d || $d->kyc_state !== VendorDetail::CHECKED || $d->kyc_sent !== null || $client->vendor_steps === null) {
            return;
        }
        try {
            [$picture, $type] = app(VendorKyc::class)->document($d);
            $answer = Http::timeout(self::TIMEOUT_SECONDS)->acceptJson()->withToken($this->link()[1])
                ->attach('document', $picture, 'document.'.(['image/png' => 'png', 'application/pdf' => 'pdf'][$type] ?? 'jpg'), ['Content-Type' => $type])
                ->post($this->url().'/'.$this->ref($client).'/kyc', array_filter($d->kyc + ['pan' => $client->pan_number], 'filled'));
        } catch (HttpException $e) {
            $d->update(['kyc_state' => VendorDetail::BACK, 'kyc_note' => $e->getMessage()]);

            return;
        } catch (\Throwable) {
            return;
        }
        if ($answer->successful()) {
            $d->update(['kyc_sent' => $answer->json('kyc_state') ?? VendorState::Approved->value, 'kyc_note' => null]);
            $client->update(['vendor_steps' => (array) $answer->json('steps')]);
        } elseif ($answer->status() === 422) {
            $d->update(['kyc_sent' => VendorState::Person->value, 'kyc_note' => $this->why($answer)]);
        }
    }

    /** PAN, COD days and bank in accounting's words, or null when there are none. */
    private function details(Client $client): ?array
    {
        $d = $client->details;
        $bank = array_filter($d->bank ?? [], 'filled');

        return array_filter(['pan' => $client->pan_number, 'cod_days' => $d->cod_days ?? [], 'bank' => $bank], 'filled') ?: null;
    }

    /** Accounting's words for the same things. */
    private function typed(array $c): array
    {
        return ['shop' => (string) ($c['name'] ?? ''), 'firstName' => (string) ($c['owner_first_name'] ?? ''), 'lastName' => (string) ($c['owner_last_name'] ?? ''),
            'phone' => (string) ($c['mobile'] ?? ''), 'email' => (string) ($c['email'] ?? ''), 'city' => (string) ($c['city'] ?? ''), 'branch' => (string) ($c['branch'] ?? ''),
            'middleName' => (string) ($c['owner_middle_name'] ?? ''), 'otherPhone' => (string) ($c['other_phone'] ?? ''), 'postalCode' => (string) ($c['postal_code'] ?? ''),
            'address' => (string) ($c['address'] ?? ''), 'kind' => (string) ($c['business_type'] ?? '')];
    }

    private function ref(Client $client): string
    {
        return 'client-'.$client->id;
    }

    private function why(Response $answer): string
    {
        return match (true) {
            in_array($answer->status(), [401, 403], true) => 'Accounting did not accept the key.',
            $answer->status() === 404 => 'Accounting does not know this vendor or has no new vendors page yet.',
            $answer->serverError() => 'Accounting had a problem of its own.',
            default => mb_substr((string) $answer->json('message', 'Accounting said no.'), 0, 480),
        };
    }

    private function url(): string
    {
        return $this->link()[0];
    }

    /** @return array{string, string, bool} address, key, and whether they are this link's own. Empty when there is neither. */
    private function link(): array
    {
        $get = fn (string $key) => trim((string) config("services.{$key}"));
        if ($get('accounting.new_vendors_url') !== '' && $get('accounting.api_token') !== '') {
            return [rtrim($get('accounting.new_vendors_url'), '/'), $get('accounting.api_token'), true];
        }

        return $get('packrs.new_vendors_url') !== '' && $get('packrs.webhook_secret') !== ''
            ? [rtrim($get('packrs.new_vendors_url'), '/'), $get('packrs.webhook_secret'), false] : ['', '', false];
    }

    private function http(): PendingRequest
    {
        return Http::timeout(self::TIMEOUT_SECONDS)->acceptJson()->asJson()->withToken($this->link()[1]);
    }
}
