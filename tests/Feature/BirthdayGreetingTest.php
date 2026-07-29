<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Expense;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Dashboard birthday reminders (/api/birthdays) and the promotional SMS
 * they send through aakashsms.
 */
class BirthdayGreetingTest extends TestCase
{
    use RefreshDatabase;

    private const SEND_URL = 'https://sms.aakashsms.com/sms/v3/send';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-07-29 09:00:00');
        config([
            'services.aakashsms.auth_token' => 'test-token',
            'services.birthday.window_days' => 7,
            'services.birthday.message'     => 'Happy Birthday, {{first_name}}! Enjoy {{offer}} with code {{offer_code}}.',
            'services.birthday.offer'       => '10% off',
            'services.birthday.offer_code'  => 'BDAY10',
            'services.message_rates.sms'    => 2,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function client(string $name, string $mobile, ?string $birthday, array $extra = []): Client
    {
        return Client::create(array_merge([
            'name'     => $name,
            'mobile'   => $mobile,
            'email'    => str_replace(' ', '', strtolower($name)) . '@example.test',
            'birthday' => $birthday,
        ], $extra));
    }

    public function test_index_splits_todays_birthdays_from_upcoming_ones(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->client('Ram Thapa',  '9800000001', '1990-07-29');   // today
        $this->client('Sita Rai',   '9800000002', '1988-08-02');   // in 4 days
        $this->client('Hari Gurung', '9800000003', '1992-10-01');  // outside window
        $this->client('No Date',    '9800000004', null);

        $res = $this->getJson('/api/birthdays');

        $res->assertOk();
        $res->assertJsonPath('today.0.name', 'Ram Thapa');
        $res->assertJsonPath('today.0.turning', 36);
        $res->assertJsonPath('today.0.is_today', true);
        $res->assertJsonCount(1, 'today');

        $res->assertJsonPath('upcoming.0.name', 'Sita Rai');
        $res->assertJsonPath('upcoming.0.days_until', 4);
        $res->assertJsonCount(1, 'upcoming');

        $res->assertJsonPath('provider', 'aakashsms');
        $res->assertJsonPath('pending_today', 1);
    }

    public function test_preview_renders_the_promotional_placeholders(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->client('Ram Thapa', '9800000001', '1990-07-29');

        $res = $this->getJson('/api/birthdays');

        $res->assertJsonPath(
            'today.0.preview',
            'Happy Birthday, Ram! Enjoy 10% off with code BDAY10.'
        );
    }

    public function test_sending_a_greeting_posts_to_aakashsms_and_logs_the_message(): void
    {
        Http::fake([self::SEND_URL => Http::response(['error' => false, 'message' => 'ok'], 200)]);

        $user = User::factory()->create(['role' => UserRole::Admin]);
        Sanctum::actingAs($user);
        $client = $this->client('Ram Thapa', '9779800000001', '1990-07-29');

        $res = $this->postJson("/api/birthdays/{$client->id}/send");

        $res->assertCreated();
        $res->assertJsonPath('sent', 1);

        Http::assertSent(function ($request) {
            return $request->url() === self::SEND_URL
                && $request['auth_token'] === 'test-token'
                && $request['to'] === '9800000001'    // 977 prefix stripped
                && str_contains($request['text'], 'Happy Birthday, Ram!');
        });

        $message = Message::where('client_id', $client->id)->firstOrFail();
        $this->assertSame('sms', $message->channel);
        $this->assertSame('sent', $message->status);
        $this->assertSame('birthday_promo', $message->template);
        $this->assertSame('aakashsms', $message->meta['provider']);

        // Greeting is stamped on the client and auto-expensed to the sender.
        $this->assertSame('2026-07-29', $client->fresh()->birthday_greeted_on->toDateString());
        $this->assertSame(2.0, (float) Expense::where('message_id', $message->id)->firstOrFail()->amount);
    }

    public function test_a_custom_message_overrides_the_default_template(): void
    {
        Http::fake([self::SEND_URL => Http::response(['error' => false], 200)]);

        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $client = $this->client('Ram Thapa', '9800000001', '1990-07-29');

        $this->postJson("/api/birthdays/{$client->id}/send", [
            'message' => '<p>Hi {{first_name}}, 20% off today!</p>',
        ])->assertCreated();

        // HTML is stripped for the SMS channel.
        Http::assertSent(fn ($request) => $request['text'] === 'Hi Ram, 20% off today!');
    }

    public function test_provider_failure_is_reported_and_not_marked_as_greeted(): void
    {
        // aakashsms answers 200 with error=true on a rejected send.
        Http::fake([self::SEND_URL => Http::response(['error' => true, 'message' => 'invalid token'], 200)]);

        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $client = $this->client('Ram Thapa', '9800000001', '1990-07-29');

        $res = $this->postJson("/api/birthdays/{$client->id}/send");

        $res->assertStatus(502);
        $this->assertSame('failed', Message::where('client_id', $client->id)->firstOrFail()->status);
        $this->assertNull($client->fresh()->birthday_greeted_on);
    }

    public function test_bulk_send_covers_todays_birthdays_and_skips_the_already_greeted(): void
    {
        Http::fake([self::SEND_URL => Http::response(['error' => false], 200)]);

        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->client('Ram Thapa', '9800000001', '1990-07-29');
        $this->client('Sita Rai',  '9800000002', '1991-07-29', ['birthday_greeted_on' => '2026-07-29']);
        $this->client('Hari Gurung', '9800000003', '1992-08-05');   // not today

        $res = $this->postJson('/api/birthdays/send');

        $res->assertOk();
        $res->assertJsonPath('sent', 1);
        $res->assertJsonPath('skipped', 1);
        Http::assertSentCount(1);
    }

    public function test_sending_requires_the_sms_permission(): void
    {
        Http::fake();

        $user = User::factory()->create([
            'role'        => UserRole::SalesMarketing,
            'permissions' => ['sms_content' => false],
        ]);
        Sanctum::actingAs($user);
        $client = $this->client('Ram Thapa', '9800000001', '1990-07-29');

        $this->postJson("/api/birthdays/{$client->id}/send")->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_a_greeting_from_a_previous_year_does_not_suppress_this_one(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->client('Ram Thapa', '9800000001', '1990-07-29', ['birthday_greeted_on' => '2025-07-29']);

        $this->getJson('/api/birthdays')->assertJsonPath('today.0.already_greeted', false);
    }

    public function test_a_leap_day_birthday_lands_on_feb_28_in_a_common_year(): void
    {
        Carbon::setTestNow('2026-02-28 09:00:00');
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->client('Leap Client', '9800000009', '1996-02-29');

        $this->getJson('/api/birthdays')->assertJsonPath('today.0.name', 'Leap Client');
    }
}
