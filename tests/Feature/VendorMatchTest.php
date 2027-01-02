<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Lead;
use App\Models\User;
use App\Models\VendorFigure;
use App\Services\WebPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Shops that are vendors already do not come back as leads. Shops are made up. */
class VendorMatchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user = User::create(['name' => 'Sales', 'email' => 's@example.test', 'password' => 'Sample-pass-1', 'role' => UserRole::SalesMarketing, 'is_active' => true]), 'sanctum');
        Client::withoutEvents(fn () => (new Client(['name' => 'Paper Lantern Pvt. Ltd.', 'mobile' => '9800000041', 'phone_normalized' => '9800000041', 'other_phone' => '980-0000042', 'email' => 'Hi@lantern.example', 'website' => 'www.lantern.example', 'instagram_url' => '@paper.lantern', 'facebook_url' => 'https://facebook.com/PaperLanternShop/', 'status' => 'Added', 'onboarding_date' => now()]))->save());
        VendorFigure::create(['name_key' => 'blue kite', 'name' => 'Blue Kite (Butwal)']);
    }

    private function import(string $csv)
    {
        return $this->post('/api/leads/import', ['file' => UploadedFile::fake()->createWithContent('shops.csv', $csv), 'found' => '1'], ['Accept' => 'application/json'])->assertOk();
    }

    public function test_a_vendor_is_known_by_more_than_its_number(): void
    {
        $r = $this->import("name,phone,source,source_handle,profile_url,bio_link,other_phones,facebook\n"
            ."By Other Number,,instagram,a1,,,01-5550000; 9800000042,\n"
            ."By Instagram,,instagram,Paper.Lantern,,,,\n"
            ."By Website,,tiktok,a3,,https://lantern.example/shop,,\n"
            ."By Facebook,,tiktok,a4,,,,https://www.facebook.com/paperlanternshop\n"
            ."PAPER LANTERN NEPAL,,tiktok,a5,,,,\n"
            ."Blue Kite,,tiktok,a6,,,,\n"
            ."Paper Boat,,tiktok,a7,,,,\n"
            ."Nepal,,tiktok,a8,,,,\n"
            ."Number In Address,,tiktok,a9,,https://take.app/one,,https://www.facebook.com/619800000041\n");
        $r->assertJson(['created' => 3, 'already' => 0]);
        $this->assertSame(['phone', 'instagram', 'website', 'facebook', 'name', 'name'], collect($r->json('vendors'))->sortBy(fn ($v) => array_search($v['name'], ['By Other Number', 'By Instagram', 'By Website', 'By Facebook', 'PAPER LANTERN NEPAL', 'Blue Kite'], true))->pluck('by')->values()->all());
        $this->assertEqualsCanonicalizing(['Paper Boat', 'Nepal', 'Number In Address'], Lead::pluck('name')->all());
        $this->assertSame([$this->user->id], Lead::pluck('created_by')->unique()->all());
    }

    public function test_leads_from_before_say_so_and_can_be_hidden(): void
    {
        Lead::create(['name' => 'Lantern Girls', 'source' => 'instagram', 'source_handle' => 'paper.lantern']);
        Lead::create(['name' => 'Paper Boat']);
        Lead::create(['name' => 'Blue Kite', 'status' => 'converted']);
        $rows = collect($this->getJson('/api/leads')->assertOk()->json('data'))->pluck('vendor', 'name');
        $this->assertSame(['vendor' => 'Paper Lantern Pvt. Ltd.', 'by' => 'instagram'], $rows['Lantern Girls']);
        $this->assertNull($rows['Paper Boat']);
        $this->assertNull($rows['Blue Kite']);
        $this->getJson('/api/leads?vendors=hide')->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Paper Boat');
        $this->getJson('/api/leads?vendors=only')->assertJsonPath('total', 2);
    }

    public function test_a_shop_found_again_with_its_number_or_site_is_one_lead_with_a_proper_name(): void
    {
        Lead::create(['name' => 'kite.example', 'source' => 'website', 'source_handle' => 'kite.example', 'bio_link' => 'https://kite.example']);
        Lead::create(['name' => 'Mint Leaf', 'source' => 'instagram', 'source_handle' => 'mintleaf']);
        $this->import("name,phone,source,source_handle,bio_link\nRed Kite,9800000051,instagram,redkite,https://www.kite.example/\nMint,9800000052,instagram,mintleaf,\n")->assertJson(['created' => 0, 'already' => 2, 'vendors' => []]);
        $this->assertSame(['Red Kite' => '9800000051', 'Mint Leaf' => '9800000052'], Lead::orderBy('id')->pluck('phone', 'name')->all());
    }

    public function test_a_home_pages_plain_title_is_not_a_shops_name(): void
    {
        $this->app->bind(WebPages::class, fn () => new WebPages(fn () => ['93.184.215.14']));
        Http::fake(['https://one.example/' => Http::response('<title>Home - Mint &amp; Leaf</title>'), 'https://two.example/' => Http::response('<title>Online Shopping in Nepal</title>'), '*' => Http::response('', 404)]);
        foreach (['one', 'two'] as $x) {
            Lead::create(['name' => "{$x}.example", 'source' => 'website', 'source_handle' => "{$x}.example", 'bio_link' => "https://{$x}.example/"])->forceFill(['site_asked_at' => now(), 'site_wants' => ['cod']])->save();
        }
        $this->artisan('crm:read-shop-sites');
        $this->assertSame(['Mint & Leaf', 'two.example'], Lead::orderBy('id')->pluck('name')->all());
    }

    public function test_leads_brought_in_before_are_put_right_without_a_message(): void
    {
        $shop = fn (array $x) => Lead::withoutEvents(fn () => Lead::create($x + ['scrape_keyword' => 'x', 'raw_scraped_payload' => ['evidence_url' => 'https://x.example']]));
        $vendor = $shop(['name' => 'Lantern Girls', 'source' => 'instagram', 'source_handle' => 'paper.lantern']);
        $shop(['name' => 'Blue Kite']);
        $worked = $shop(['name' => 'In Talks', 'phone' => '9800000041', 'status' => 'contacted']);
        $own = Lead::withoutEvents(fn () => Lead::create(['name' => 'Typed In', 'phone' => '9800000042']));
        $shop(['name' => 'One', 'bio_link' => 'https://kite.example']);
        $shop(['name' => 'Buy Bags In Nepal', 'source' => 'instagram', 'source_handle' => 'bags']);
        $shop(['name' => 'Home', 'source' => 'website', 'source_handle' => 'kite.example', 'bio_link' => 'https://www.kite.example/shop']);
        $told = 0;
        Lead::updated(function () use (&$told) {
            $told++;
        });

        $r = $this->getJson('/api/leads/found/check')->assertOk()->assertJsonPath('no_importer', 6);
        $this->assertSame([['Lantern Girls'], ['Blue Kite'], ['Home'], ['Home']], array_map(fn ($k) => array_column($r->json($k), 'name'), ['vendors', 'maybe', 'twins', 'unnamed']));
        $this->assertSame('new', $vendor->refresh()->status->value);

        $this->postJson('/api/leads/found/check', ['what' => 'vendors', 'ids' => Lead::pluck('id')->all()])->assertOk()->assertJson(['done' => 1, 'vendors' => []]);
        $this->assertSame(['dormant', 'contacted', 'new'], [$vendor->refresh()->status->value, $worked->refresh()->status->value, $own->refresh()->status->value]);
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $vendor->id, 'user_id' => $this->user->id, 'type' => 'status_changed']);
        $this->postJson('/api/leads/found/check', ['what' => 'importer'])->assertJson(['done' => 6, 'no_importer' => 0]);
        $this->assertNull($own->refresh()->created_by);
        $this->assertSame([0, 7], [$told, Lead::count()]);
    }

    public function test_a_sheet_with_its_columns_in_words_brings_names_and_mends_the_unknown_ones(): void
    {
        $old = fn (string $phone) => Lead::withoutEvents(fn () => Lead::create(['name' => 'Unknown', 'phone' => $phone, 'source' => 'import', 'scrape_keyword' => 'import', 'status' => 'new']));
        $glued = $old('01400000198000000519800000052');
        Lead::create(['name' => 'Mint Leaf', 'phone' => '9800000053']);
        $twin = $old('98000000539800000054');
        $sheet = "Rank,Shop,Phone,Sells,Instagram,Website\n1,Red Kite,\"01-4000001, 9800000051, 9800000052\",kurta,@redkite,redkite.example/shop\n2,Mint Leaf,\"9800000053, 9800000054\",shoes,Instagram,\n3,Paper Boat,,bags,,paperboat.example\n4,Only A Page,,toys,,\n";
        $this->import($sheet)->assertJson(['created' => 2, 'already' => 2]);

        $glued->refresh();
        $this->assertSame(['Red Kite', '9800000051', 'instagram', 'redkite', 'https://redkite.example/shop', 'kurta'], [$glued->name, $glued->phone, $glued->source, $glued->source_handle, $glued->bio_link, $glued->raw_scraped_payload['category']]);
        $this->assertSame(['Mint Leaf', 'dormant'], [$twin->refresh()->name, $twin->status->value]);
        $this->assertSame(['website', 'paperboat.example'], array_values(Lead::where('name', 'Paper Boat')->first()->only(['source', 'source_handle'])));
        $this->import($sheet)->assertJson(['created' => 0, 'already' => 4]);

        $this->post('/api/leads/import', ['file' => UploadedFile::fake()->createWithContent('x.csv', "title,phone\nA,9800000059\n"), 'found' => '1'], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame([5, 0], [Lead::count(), Lead::where('name', 'Unknown')->count()]);
    }

    public function test_an_unknown_lead_that_is_a_vendor_gets_its_name_and_shows_in_the_check(): void
    {
        $lead = Lead::withoutEvents(fn () => Lead::create(['name' => 'Unknown', 'phone' => '98000000419800000077', 'source' => 'import', 'scrape_keyword' => 'import', 'status' => 'new']));
        $this->import("name,phone,other_phones\nLantern Girls,9800000041,9800000077\n")->assertJson(['created' => 0, 'already' => 0, 'vendors' => [['name' => 'Lantern Girls', 'by' => 'phone']]]);
        $this->assertSame(['Lantern Girls', '9800000041', 1], [$lead->refresh()->name, $lead->phone, Lead::count()]);
        $this->getJson('/api/leads/found/check')->assertJsonPath('vendors.0.name', 'Lantern Girls');
    }
}
