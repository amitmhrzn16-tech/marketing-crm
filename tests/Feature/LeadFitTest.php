<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Lead;
use App\Models\User;
use App\Services\LeadFit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Scores, and shops taken in from a file without a message. Shops are made up. */
class LeadFitTest extends TestCase
{
    use RefreshDatabase;

    private function sales(): void
    {
        $this->actingAs(User::create(['name' => 'Sales', 'email' => 's@example.test', 'password' => 'Sample-pass-1', 'role' => UserRole::SalesMarketing, 'is_active' => true]), 'sanctum');
    }

    private function upload(string $csv, array $more = ['found' => '1'])
    {
        return $this->post('/api/leads/import', ['file' => UploadedFile::fake()->createWithContent('shops.csv', $csv)] + $more, ['Accept' => 'application/json']);
    }

    public function test_a_score_says_what_it_rests_on(): void
    {
        $fit = app(LeadFit::class);
        $full = $fit->of(new Lead(['name' => 'Paper Lantern Clothing', 'phone' => '9800000041', 'bio' => 'COD available. Delivery all over Nepal', 'raw_scraped_payload' => ['followersCount' => 60000]]));
        $this->assertSame([100, 4], [$full['score'], $full['facts']['known']]);

        $bare = $fit->of(new Lead(['name' => 'Mint Leaf']));
        $this->assertSame([37, 0], [$bare['score'], $bare['facts']['known']]);

        $this->assertSame('no', $fit->of(new Lead(['name' => 'A', 'bio' => 'No COD please']))['facts']['cod']);
    }

    public function test_found_shops_come_in_quietly_once_without_vendors_and_with_a_score(): void
    {
        Client::withoutEvents(fn () => tap(new Client(['name' => 'Vendor', 'mobile' => '9800000021', 'email' => 'v@example.test', 'status' => 'Added', 'onboarding_date' => now()]), fn ($c) => $c->forceFill(['phone_normalized' => '9800000021'])->save()));
        $told = 0;
        Lead::created(function () use (&$told) {
            $told++;
        });
        $this->sales();
        $csv = "name,phone,source,source_handle,followers,cod,delivery,category\n"
            ."Paper Lantern,980-0000041,instagram,paperlantern,12000,yes,all over Nepal,clothing\n"
            ."No Phone Shop,,tiktok,nophone,,,,shoes\n"
            ."Vendor Already,9800000021,instagram,vendor,,,,shoes\n";
        $this->upload($csv)->assertOk()->assertJson(['created' => 2, 'already' => 0, 'skipped' => 0, 'vendors' => [['name' => 'Vendor Already', 'vendor' => 'Vendor', 'by' => 'phone']]]);
        $this->upload($csv)->assertOk()->assertJson(['created' => 0, 'already' => 2]);

        $this->assertSame(0, $told);
        $this->assertSame(['Paper Lantern' => 96, 'No Phone Shop' => 42], Lead::orderByDesc('fit_score')->pluck('fit_score', 'name')->all());
        $this->getJson('/api/leads?sort=fit')->assertJsonPath('data.0.name', 'Paper Lantern')->assertJsonPath('data.0.fit_facts.known', 4);
    }

    public function test_the_usual_import_is_as_it_was(): void
    {
        $told = 0;
        Lead::created(function () use (&$told) {
            $told++;
        });
        $this->sales();
        $this->upload("name,phone\nWrote To Us,9800000051\nNo Phone,\n", [])->assertOk()->assertJson(['created' => 1, 'updated' => 0, 'skipped' => 1]);
        $this->assertSame(1, $told);
    }

    public function test_a_changed_lead_is_scored_again_without_looking_changed(): void
    {
        $lead = Lead::create(['name' => 'Mint Leaf']);
        $this->artisan('crm:score-leads')->expectsOutput('1 leads scored.');
        $this->artisan('crm:score-leads')->expectsOutput('0 leads scored.');
        $before = $lead->refresh()->fit_score;
        $this->travel(5)->minutes();
        $lead->update(['phone' => '9800000061']);
        $changed = $lead->refresh()->updated_at;
        $this->artisan('crm:score-leads')->expectsOutput('1 leads scored.');
        $this->assertSame($before + 12, $lead->refresh()->fit_score);
        $this->assertEquals($changed, $lead->updated_at);
    }
}
