<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Inbound "Book a Pickup" leads pushed from the packrs website
 * (App\Services\MarketingLeadDispatcher over there) into the lead pipeline.
 */
class WebsitePickupLeadWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'website-lead-secret';
    private const URI = '/api/webhooks/leads/website';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(); // no Slack / outbound traffic during tests
        config(['services.packrs.website_lead_secret' => self::SECRET]);
    }

    private function booking(array $overrides = []): array
    {
        return array_merge([
            'id'                  => 41,
            'name'                => 'Hari Shrestha',
            'phone'               => '+977 9801234567',
            'email'               => null,
            'address'             => 'Jhamsikhel, Lalitpur',
            'business_registered' => true,
            'business_type'       => 'Clothing',
            'avg_volume'          => '50-100/day',
            'notes'               => 'Pickup after 5pm please',
            // Sent by MarketingLeadDispatcher but not validated — must be
            // tolerated and preserved in raw_scraped_payload, not rejected.
            'ip_address'          => '203.0.113.7',
            'user_agent'          => 'Mozilla/5.0 (iPhone)',
            'submitted_at'        => '2026-08-02T09:15:00+05:45',
        ], $overrides);
    }

    /** Sign exactly the way MarketingLeadDispatcher does. */
    private function postBooking(array $payload, ?string $secret = self::SECRET)
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);

        $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json'];
        if ($secret !== null) {
            $headers['X-Packrs-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }

        return $this->call('POST', self::URI, [], [], [], $this->transformHeadersToServerVars($headers), $body);
    }

    public function test_creates_a_lead_with_the_pickup_details(): void
    {
        $this->postBooking($this->booking())
            ->assertOk()
            ->assertJson(['ok' => true, 'created' => 1, 'duplicates' => 0]);

        $lead = Lead::firstOrFail();

        $this->assertSame('Hari Shrestha', $lead->name);
        $this->assertSame('9779801234567', $lead->phone);   // normalized by ingest()
        $this->assertSame('website', $lead->source);
        $this->assertSame('packrs_booking:41', $lead->source_handle);
        $this->assertSame('packrs_pickup_form', $lead->scrape_keyword);
        $this->assertSame('new', $lead->status->value);
        $this->assertSame('Jhamsikhel, Lalitpur', $lead->location_label);

        // Pickup-only fields survive as a readable notes block.
        $this->assertStringContainsString('Pickup request #41', $lead->notes);
        $this->assertStringContainsString('Address: Jhamsikhel, Lalitpur', $lead->notes);
        $this->assertStringContainsString('Business registered: Yes', $lead->notes);
        $this->assertStringContainsString('Business type: Clothing', $lead->notes);
        $this->assertStringContainsString('Avg volume: 50-100/day', $lead->notes);
        $this->assertStringContainsString('Customer notes: Pickup after 5pm please', $lead->notes);

        // Full payload retained for auditing, unvalidated keys included.
        $this->assertSame(41, $lead->raw_scraped_payload['id']);
        $this->assertSame('203.0.113.7', $lead->raw_scraped_payload['ip_address']);
        $this->assertSame('Mozilla/5.0 (iPhone)', $lead->raw_scraped_payload['user_agent']);
    }

    public function test_resending_the_same_booking_is_idempotent(): void
    {
        $this->postBooking($this->booking())->assertOk();
        $this->postBooking($this->booking())
            ->assertOk()
            ->assertJson(['created' => 0, 'duplicates' => 1]);

        $this->assertSame(1, Lead::count());
        $this->assertSame(1, substr_count((string) Lead::first()->notes, 'Pickup request #41'));
    }

    public function test_a_second_booking_from_a_known_number_appends_instead_of_duplicating(): void
    {
        $this->postBooking($this->booking())->assertOk();
        $this->postBooking($this->booking(['id' => 42, 'notes' => 'Second parcel batch']))
            ->assertOk()
            ->assertJson(['created' => 0, 'duplicates' => 1]);

        $lead = Lead::firstOrFail();
        $this->assertSame(1, Lead::count());
        $this->assertStringContainsString('Pickup request #41', $lead->notes);
        $this->assertStringContainsString('Pickup request #42', $lead->notes);
        $this->assertStringContainsString('Customer notes: Second parcel batch', $lead->notes);
    }

    public function test_optional_fields_are_omitted_from_the_notes_block(): void
    {
        $this->postBooking($this->booking([
            'business_registered' => false,
            'business_type'       => null,
            'avg_volume'          => null,
            'notes'               => null,
        ]))->assertOk();

        $notes = (string) Lead::firstOrFail()->notes;
        $this->assertStringContainsString('Business registered: No', $notes);
        $this->assertStringNotContainsString('Business type:', $notes);
        $this->assertStringNotContainsString('Avg volume:', $notes);
        $this->assertStringNotContainsString('Customer notes:', $notes);
    }

    public function test_a_bad_signature_is_rejected(): void
    {
        $this->postBooking($this->booking(), 'wrong-secret')->assertStatus(401);
        $this->postBooking($this->booking(), null)->assertStatus(401);

        $this->assertSame(0, Lead::count());
    }

    public function test_an_unconfigured_secret_rejects_everything(): void
    {
        config(['services.packrs.website_lead_secret' => '']);

        $this->postBooking($this->booking())->assertStatus(401);
        $this->assertSame(0, Lead::count());
    }

    public function test_a_malformed_payload_is_rejected(): void
    {
        $this->postBooking(['id' => 7])->assertStatus(422); // name + phone missing
        $this->assertSame(0, Lead::count());
    }
}
