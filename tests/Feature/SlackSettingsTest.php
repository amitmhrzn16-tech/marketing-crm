<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\SlackConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The Slack cards under Settings. Every address is made up and nothing is posted. */
class SlackSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const SALES = 'https://hooks.slack.com/services/MADE/UP/sales';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        SlackConfig::query()->update(['webhook_url' => null]);
        $this->actingAs(User::create(['name' => 'Sample Admin', 'email' => 'admin@example.test', 'password' => 'Sample-pass-1', 'role' => UserRole::Admin, 'is_active' => true]), 'sanctum');
    }

    private function card(string $channel): array
    {
        return collect($this->getJson('/api/admin/slack')->assertOk()->json())->firstWhere('channel', $channel);
    }

    public function test_best_shops_can_be_switched_on_and_tested_with_the_sales_address(): void
    {
        $this->assertNull($this->card('shops')['uses']);
        $this->postJson('/api/admin/slack/shops/test')->assertStatus(422)->assertJsonPath('message', 'No Slack address is saved yet. Add one under Marketing & Sales, or here.');

        $this->patchJson('/api/admin/slack/marketing', ['webhook_url' => self::SALES])->assertOk();
        $this->assertSame([null, 'marketing'], [$this->card('shops')['webhook_url'], $this->card('shops')['uses']]);
        $this->patchJson('/api/admin/slack/shops', ['enabled' => true, 'webhook_url' => null, 'events' => ['shops.best']])->assertOk();
        $this->postJson('/api/admin/slack/shops/test')->assertOk()->assertJsonPath('message', 'Test message sent.');
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->url() === self::SALES);
    }

    public function test_an_address_of_its_own_comes_first(): void
    {
        $this->patchJson('/api/admin/slack/marketing', ['webhook_url' => self::SALES])->assertOk();
        $this->patchJson('/api/admin/slack/shops', ['webhook_url' => $own = 'https://hooks.slack.com/services/MADE/UP/shops'])->assertOk();
        $this->assertSame('own', $this->card('shops')['uses']);
        $this->postJson('/api/admin/slack/shops/test')->assertOk();
        Http::assertSent(fn ($r) => $r->url() === $own);
    }

    public function test_a_channels_name_or_link_is_refused_in_plain_words(): void
    {
        foreach (['#marketing-and-sales', 'marketing-and-sales', 'https://packrs.slack.com/archives/C000'] as $wrong) {
            $this->patchJson('/api/admin/slack/shops', ['webhook_url' => $wrong])->assertStatus(422)
                ->assertJsonPath('errors.webhook_url.0', "This needs the address Slack gives, starting with https://hooks.slack.com/. A channel's name or link doesn't work here. Leave it empty to use the marketing and sales channel.");
        }
        $this->assertNull(SlackConfig::find('shops')->webhook_url);
    }

    public function test_an_address_saved_before_this_rule_does_not_block_saving(): void
    {
        SlackConfig::find('marketing')->update(['webhook_url' => 'https://relay.example.test/x']);
        $this->patchJson('/api/admin/slack/marketing', ['enabled' => false, 'webhook_url' => 'https://relay.example.test/x'])->assertOk();
        $this->assertFalse(SlackConfig::find('marketing')->enabled);
    }
}
