<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Link;
use App\Models\SupportNotice;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Tells the support system (packrs-crm) what happens here. Off until an admin
 * enters its address and key and switches it on. It never messages a vendor.
 *
 * The news is kept first and sent once the answer to the person is out, so a
 * slow support system holds up nobody. What isn't taken is tried again.
 */
class SupportNews
{
    public const EVENTS = [
        'vendor.waiting' => 'A new vendor waits for approval',
        'vendor.made' => 'A vendor can send parcels',
        'vendor.stopped' => 'A new vendor stopped on the way',
        'vendor.problem' => 'A vendor mentions a problem on WhatsApp',
        'lead.yes' => 'A lead said yes',
        'lead.new' => 'A new lead, but not those Lead search finds',
    ];

    /** Minutes to the next try. After the last one it is given up. */
    private const AGAIN = [1, 5, 30, 120];

    /** @var list<int> */
    private array $soon = [];

    public static function isOn(): bool
    {
        $link = Link::named('support');

        return $link->on && $link->secret('key') !== '' && (string) $link->setting('address') !== '';
    }

    /** Something happened here. `$same` stops the same news within a day. */
    public function happened(string $event, string $title, ?string $body = null, ?array $about = null, ?string $path = null, ?string $same = null): void
    {
        // News must never stop the work it is about.
        rescue(function () use ($event, $title, $body, $about, $path, $same) {
            if (! self::isOn() || ! in_array($event, (array) Link::named('support')->setting('events', $this->usual()), true)
                || ($same !== null && SupportNotice::where('same', $same)->where('created_at', '>', now()->subDay())->exists())) {
                return;
            }
            $this->keep($event, $title, $body, $about, $path, false, null, $same);
        });
    }

    /** A person here writes to the support team. */
    public function note(User $from, string $title, ?string $body, bool $urgent, ?array $about): SupportNotice
    {
        return $this->keep('note', $title, $body, $about, null, $urgent, $from->name);
    }

    /** @return list<string> */
    public function usual(): array
    {
        return array_values(array_diff(array_keys(self::EVENTS), ['lead.new']));
    }

    private function keep(string $event, string $title, ?string $body, ?array $about, ?string $path, bool $urgent, ?string $from, ?string $same = null): SupportNotice
    {
        $uuid = (string) Str::uuid();
        $notice = SupportNotice::create(['uuid' => $uuid, 'event' => $event, 'same' => $same, 'next_at' => now(), 'body' => $this->body($uuid, $event, $title, $body, $about, $path, $urgent, $from)]);
        if ($this->soon === []) {
            app()->terminating(function () {
                [$ids, $this->soon] = [$this->soon, []]; // the app may outlive one answer
                SupportNotice::whereKey($ids)->whereNull('sent_at')->get()->each(fn (SupportNotice $n) => $this->send($n));
            });
        }
        $this->soon[] = $notice->id;

        return $notice;
    }

    private function body(string $uuid, string $event, string $title, ?string $body, ?array $about, ?string $path, bool $urgent, ?string $from): array
    {
        return ['id' => $uuid, 'event' => $event, 'title' => Str::limit(trim($title), 197), 'body' => $body === null ? null : Str::limit(trim($body), 1990), 'urgent' => $urgent,
            'at' => now()->toIso8601String(), 'url' => $path === null ? null : url($path), 'from' => $from,
            'about' => $about === null ? null : $about + ['type' => null, 'id' => null, 'name' => null, 'phone' => null, 'parcel' => null, 'kind' => null]];
    }

    /** Everything whose time has come, for the timed job. */
    public function sendDue(): int
    {
        $due = self::isOn() ? SupportNotice::whereNull('sent_at')->where('next_at', '<=', now())->orderBy('id')->limit(20)->get() : collect();
        $due->each(fn (SupportNotice $n) => $this->send($n));

        return $due->count();
    }

    public function send(SupportNotice $n): void
    {
        $link = Link::named('support');
        try {
            $this->post((string) $link->setting('address'), $link->secret('key'), $n->body);
            $n->update(['sent_at' => now(), 'next_at' => null, 'problem' => null, 'tries' => $n->tries + 1]);
            $link->update(['problem' => null, 'checked_at' => now()]);
        } catch (Refused $e) {
            $wait = self::AGAIN[$n->tries] ?? null;
            $n->update(['tries' => $n->tries + 1, 'problem' => $e->getMessage(), 'next_at' => $wait === null ? null : now()->addMinutes($wait)]);
            $link->update(['problem' => $e->getMessage()]);
        }
    }

    /** A test notice, before the address and the key are kept. */
    public function check(string $address, string $key): void
    {
        $this->post($address, $key, $this->body((string) Str::uuid(), 'test', 'Marketing is connected', 'A test. Nothing to do.', null, null, false, null));
    }

    private function post(string $address, string $key, array $body): void
    {
        try {
            $r = Http::timeout(10)->connectTimeout(4)->withoutRedirecting()->acceptJson()->asJson()->withToken($key)->post(rtrim($address, '/').'/api/webhooks/marketing', $body);
        } catch (ConnectionException) {
            throw new Refused('The support system could not be reached.');
        }
        if (! $r->successful()) {
            throw new Refused(match (true) {
                in_array($r->status(), [401, 403], true) => 'The support system refused the key.',
                $r->status() === 404 => 'The support system can\'t take news from marketing yet.',
                $r->redirect() => 'The support system sent us on to another address. Enter that one.',
                default => "The support system answered with an error ({$r->status()}).",
            });
        }
    }
}
