<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Expense;
use App\Models\Message;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Client birthday reminders + the promotional SMS sent from the dashboard.
 *
 * Birthdays are matched on month/day (the stored year only drives the
 * "turning N" label), so the lookup is done in PHP rather than SQL — that
 * keeps it identical on SQLite and MySQL, and the client table is small
 * enough that loading the dated rows is cheap.
 *
 * Sending goes through aakashsms when it is configured, falling back to
 * Brevo SMS otherwise — the same provider order the bulk sender uses.
 */
final class BirthdayService
{
    public function __construct(
        private readonly AakashSmsService $sms,
        private readonly BrevoService $brevo,
        private readonly MessagePersonalizer $personalizer,
    ) {
    }

    public function defaultMessage(): string
    {
        return (string) config('services.birthday.message');
    }

    public function windowDays(): int
    {
        return max(0, (int) config('services.birthday.window_days', 7));
    }

    public function provider(): string
    {
        return $this->sms->isConfigured() ? 'aakashsms' : 'brevo';
    }

    public function providerReady(): bool
    {
        return $this->sms->isConfigured() || $this->brevo->isConfigured();
    }

    /**
     * Clients whose birthday falls between today and today + $days,
     * ordered by how soon it is. Each row carries the display fields the
     * dashboard panel needs plus the rendered message preview.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function upcoming(?int $days = null, ?string $message = null): Collection
    {
        $days  = $days ?? $this->windowDays();
        $today = CarbonImmutable::today();

        return Client::query()
            ->whereNotNull('birthday')
            ->with('assignedUser:id,name,email')
            ->get()
            ->map(function (Client $client) use ($today, $message) {
                $next      = $this->nextOccurrence($client->birthday, $today);
                $daysUntil = (int) $today->diffInDays($next, false);

                return [
                    'client'     => $client,
                    'days_until' => $daysUntil,
                    'next'       => $next,
                ];
            })
            ->filter(fn (array $row) => $row['days_until'] >= 0 && $row['days_until'] <= $days)
            // Soonest first, then alphabetically inside the same day.
            ->sortBy(fn (array $row) => sprintf('%04d|%s', $row['days_until'], $row['client']->name))
            ->map(fn (array $row) => $this->present($row['client'], $row['days_until'], $row['next'], $today, $message))
            ->values();
    }

    /** Only the clients whose birthday is today. */
    public function today(?string $message = null): Collection
    {
        return $this->upcoming(0, $message);
    }

    /**
     * Has this client already been greeted for the birthday around now?
     *
     * The stamp counts when it sits close to the occurrence in play — up to
     * 21 days before it (someone sent the promo early) or 7 days after. Last
     * year's stamp is a year off either window, so it never suppresses this
     * year's greeting.
     */
    public function greetedThisYear(Client $client, ?CarbonImmutable $today = null): bool
    {
        $today = $today ?? CarbonImmutable::today();
        if (!$client->birthday_greeted_on) return false;

        $greeted = CarbonImmutable::parse($client->birthday_greeted_on->toDateString());
        $next    = $this->nextOccurrence($client->birthday, $today);
        $prev    = $this->occurrence($client->birthday, $next->year - 1);

        foreach ([$prev, $next] as $occurrence) {
            // Only the occurrence near today can have been greeted already.
            if (abs((int) $today->diffInDays($occurrence, false)) > 21) continue;
            if ($greeted->gte($occurrence->subDays(21)) && $greeted->lte($occurrence->addDays(7))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Render the promotional message for a client without sending it.
     */
    public function renderFor(Client $client, ?string $message = null): string
    {
        $body = $message !== null && trim($message) !== '' ? $message : $this->defaultMessage();

        return $this->personalizer->toPlainText(
            $this->personalizer->render($body, $client, [
                'company'    => config('app.name'),
                'offer'      => (string) config('services.birthday.offer'),
                'offer_code' => (string) config('services.birthday.offer_code'),
            ])
        );
    }

    /**
     * Send the promotional birthday SMS to one client.
     *
     * Always returns the persisted Message row — a provider failure is
     * recorded on it as status=failed with the error, mirroring how the
     * bulk sender logs sends.
     */
    public function send(Client $client, ?string $message = null, ?User $user = null): Message
    {
        if (!$client->mobile) {
            throw new RuntimeException("{$client->name} has no mobile number.");
        }

        $body = $this->renderFor($client, $message);
        if ($body === '') {
            throw new RuntimeException('Birthday message is empty.');
        }

        $record = Message::create([
            'client_id' => $client->id,
            'user_id'   => $user?->id,
            'channel'   => 'sms',
            'direction' => 'out',
            'to_addr'   => $client->mobile,
            'template'  => 'birthday_promo',
            'body'      => $body,
            'status'    => 'queued',
        ]);

        $provider = $this->provider();

        try {
            $response = $provider === 'aakashsms'
                ? $this->sms->send($client->mobile, $body)
                : $this->brevo->sendSms($client->mobile, $body);
        } catch (\Throwable $e) {
            $record->update(['status' => 'failed', 'error' => $e->getMessage()]);
            return $record->fresh();
        }

        $record->update([
            'status'  => 'sent',
            'sent_at' => now(),
            'meta'    => [
                'provider' => $provider,
                'kind'     => 'birthday',
                'response' => $response,
            ],
        ]);

        // Stamp without events: this is bookkeeping, not a client edit, so it
        // shouldn't re-push the client to the accounting vendor directory or
        // fire client.* automations.
        Client::withoutEvents(
            fn () => $client->forceFill(['birthday_greeted_on' => CarbonImmutable::today()->toDateString()])->save()
        );

        ClientActivity::create([
            'client_id'  => $client->id,
            'user_id'    => $user?->id,
            'type'       => 'birthday_greeting',
            'to_value'   => \Illuminate\Support\Str::limit($body, 200),
            'meta'       => ['provider' => $provider, 'message_id' => $record->id],
            'created_at' => now(),
        ]);

        $this->chargeSend($record, $user, $provider);

        return $record->fresh();
    }

    /**
     * Send to every client in the list, skipping anyone already greeted for
     * this year's birthday unless $force is set.
     *
     * @param  iterable<Client>  $clients
     * @return array{sent: int, failed: int, skipped: int, records: array<int, Message>, errors: array<int, string>}
     */
    public function sendMany(iterable $clients, ?string $message = null, ?User $user = null, bool $force = false): array
    {
        $sent = 0; $failed = 0; $skipped = 0; $records = []; $errors = [];

        foreach ($clients as $client) {
            if (!$force && $this->greetedThisYear($client)) {
                $skipped++;
                continue;
            }

            try {
                $record = $this->send($client, $message, $user);
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = $e->getMessage();
                continue;
            }

            $records[] = $record;
            if ($record->status === 'sent') {
                $sent++;
            } else {
                $failed++;
                if ($record->error) $errors[] = "{$client->name}: {$record->error}";
            }
        }

        return [
            'sent'    => $sent,
            'failed'  => $failed,
            'skipped' => $skipped,
            'records' => $records,
            'errors'  => array_slice($errors, 0, 20),
        ];
    }

    /** @return array<string, mixed> */
    private function present(Client $client, int $daysUntil, CarbonImmutable $next, CarbonImmutable $today, ?string $message): array
    {
        $birthday = CarbonImmutable::parse($client->birthday->toDateString());

        return [
            'id'                  => $client->id,
            'name'                => $client->name,
            'mobile'              => $client->mobile,
            'email'               => $client->email,
            'business_type'       => $client->business_type,
            'status'              => $client->status?->value,
            'birthday'            => $birthday->toDateString(),
            'birthday_label'      => $birthday->format('M j'),
            'date'                => $next->toDateString(),
            'days_until'          => $daysUntil,
            'is_today'            => $daysUntil === 0,
            // Year 0001 style placeholders (unknown year) shouldn't claim an age.
            'turning'             => $birthday->year > 1900 ? $next->year - $birthday->year : null,
            'assigned_user'       => $client->assignedUser?->only(['id', 'name', 'email']),
            'birthday_greeted_on' => $client->birthday_greeted_on?->toDateString(),
            'already_greeted'     => $this->greetedThisYear($client, $today),
            'has_mobile'          => (bool) $client->mobile,
            'preview'             => $this->renderFor($client, $message),
        ];
    }

    /** The next time this birthday comes round, from $today onwards. */
    private function nextOccurrence(\DateTimeInterface $birthday, CarbonImmutable $today): CarbonImmutable
    {
        $thisYear = $this->occurrence($birthday, $today->year);

        return $thisYear->gte($today) ? $thisYear : $this->occurrence($birthday, $today->year + 1);
    }

    /**
     * This birthday's month/day placed in $year. Feb 29 falls back to Feb 28
     * in non-leap years instead of overflowing into March.
     */
    private function occurrence(\DateTimeInterface $birthday, int $year): CarbonImmutable
    {
        $month = (int) $birthday->format('n');
        $day   = (int) $birthday->format('j');
        $last  = (int) CarbonImmutable::create($year, $month, 1)->endOfMonth()->format('j');

        return CarbonImmutable::create($year, $month, min($day, $last))->startOfDay();
    }

    /**
     * Auto-expense the send at the configured per-SMS rate, matching the
     * behaviour of the bulk sender. No user (scheduled run) → no expense,
     * since expenses are owned by a user.
     */
    private function chargeSend(Message $record, ?User $user, string $provider): void
    {
        $rate = (float) (config('services.message_rates.sms') ?? 0);
        if ($rate <= 0 || !$user) return;

        Expense::create([
            'user_id'     => $user->id,
            'client_id'   => $record->client_id,
            'message_id'  => $record->id,
            'category'    => 'sms',
            'source'      => 'auto',
            'quantity'    => 1,
            'unit_amount' => $rate,
            'amount'      => $rate,
            'description' => 'Birthday promo SMS via ' . $provider,
            'status'      => 'approved',      // auto-approved system charge
            'approved_by' => $user->id,
            'approved_at' => now(),
            'incurred_on' => now()->toDateString(),
        ]);
    }
}
