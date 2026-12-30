<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Lead;
use App\Models\LeadSearchSetting;
use App\Models\User;
use App\Services\WebPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Shops' own websites through a stand-in web. Shops are made up. */
class LeadSitesTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed> */
    private array $web = [];

    /** @var array<int, string> */
    private array $asked = [];

    private array $ips = ['93.184.215.14'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.apify.token' => '']);
        $this->app->bind(WebPages::class, fn () => new WebPages(fn () => $this->ips));
        Http::fake(function (Sent $r) {
            $this->asked[] = $r->url();

            return $this->web[$r->url()] ?? Http::response('', 404);
        });
        $this->web['https://lantern.example/'] = Http::response('<title>Paper Lantern | Home</title><script>var x="9811111111"</script>cdn.shopify
            <a href="/pages/delivery">Delivery</a> <a href="tel:+977-9800000041">Call</a> <a href="https://www.instagram.com/paperlantern/">IG</a> <a href="mailto:hi@lantern.example">Mail</a>');
        $this->web['https://lantern.example/pages/delivery'] = Http::response('<p>Cash on delivery. We deliver all over Nepal with Pathao.</p>');
        $this->web['https://lantern.example/products.json?limit=250'] = Http::response(['products' => array_fill(0, 120, ['id' => 1])]);
    }

    private function sales(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'a@example.test', 'password' => 'Sample-pass-1', 'role' => UserRole::Admin, 'is_active' => true]), 'sanctum');
    }

    private function ask(string $sites, array $wants = ['phone', 'email', 'social', 'cod', 'delivery', 'courier', 'products'])
    {
        return $this->postJson('/api/scrape/sites', compact('sites', 'wants'));
    }

    public function test_a_typed_website_becomes_a_scored_lead_with_what_was_asked_and_no_message(): void
    {
        $told = 0;
        Lead::created(function () use (&$told) {
            $told++;
        });
        $this->sales();
        $this->ask("https://lantern.example/\nhttps://www.instagram.com/someone")->assertStatus(202)->assertJson(['added' => 1, 'again' => 0, 'left_out' => 1]);
        $this->artisan('crm:read-shop-sites')->expectsOutput('1 sites read.');
        $this->artisan('crm:read-shop-sites')->expectsOutput('0 sites read.');
        $this->artisan('crm:score-leads');

        $lead = Lead::sole();
        $this->assertSame(['Paper Lantern', '9800000041', 'hi@lantern.example', 'website'], [$lead->name, $lead->phone, $lead->email, $lead->source]);
        $f = $lead->site_facts;
        $this->assertSame(['yes', 'nepal', ['Pathao'], 120, 'https://www.instagram.com/paperlantern'], [$f['cod'], $f['delivery'], $f['couriers'], $f['products'], $f['instagram']]);
        $this->assertSame(4, $lead->fit_facts['known']);
        $this->assertSame(0, $told);

        $this->ask('lantern.example')->assertJson(['added' => 0, 'again' => 1]);
        $this->assertSame(1, Lead::count());
    }

    public function test_only_what_was_asked_is_collected(): void
    {
        $this->sales();
        $this->ask('https://lantern.example/', ['cod']);
        $this->artisan('crm:read-shop-sites');
        $this->assertSame(['read' => ['cod'], 'cod' => 'yes'], Lead::sole()->site_facts);
        $this->assertNull(Lead::sole()->phone);
        $this->assertNotContains('https://lantern.example/products.json?limit=250', $this->asked);
        $this->ask('https://lantern.example/', ['passwords'])->assertStatus(422);
        $this->ask('https://lantern.example/', [])->assertStatus(422);
    }

    public function test_a_woocommerce_shop_says_how_many_products_it_has(): void
    {
        $this->web['https://mint.example/'] = Http::response('<title>Mint Leaf</title><body class="woocommerce">');
        $this->web['https://mint.example/wp-json/wc/store/v1/products?per_page=1'] = Http::response([['id' => 1]], 200, ['X-WP-Total' => '36']);
        $this->sales();
        $this->ask('mint.example', ['products']);
        $this->web['https://mint.example'] = $this->web['https://mint.example/'];
        $this->artisan('crm:read-shop-sites');
        $this->assertSame(['read' => ['products'], 'products' => 36], Lead::sole()->site_facts);
    }

    public function test_what_robots_txt_closes_is_not_read(): void
    {
        $this->web['https://lantern.example/robots.txt'] = Http::response("User-agent: *\nDisallow: /pages/\n");
        $this->sales();
        $this->ask('https://lantern.example/');
        $this->artisan('crm:read-shop-sites');
        $this->assertNotContains('https://lantern.example/pages/delivery', $this->asked);
        $this->assertArrayNotHasKey('cod', Lead::sole()->site_facts);
    }

    public function test_an_address_never_leads_into_our_own_network(): void
    {
        $pages = app(WebPages::class);
        foreach (['http://127.0.0.1/', 'http://localhost/', 'http://[::1]/', 'file:///etc/passwd', 'http://a.example:8080/', 'http://u:p@a.example/', 'http://2130706433/'] as $url) {
            $this->assertNull($pages->get($url), $url);
        }
        foreach (['10.0.0.5', '127.0.0.1', '169.254.169.254', '192.168.1.1', '100.64.0.1'] as $ip) {
            $this->ips = [$ip];
            $this->assertNull($pages->get('https://lantern.example/'), $ip);
        }
        $this->ips = ['93.184.215.14'];
        $this->web['https://hop.example/'] = Http::response('', 302, ['Location' => 'http://169.254.169.254/latest']);
        $this->assertSame([], array_values(array_filter($this->asked)));
        $this->assertNull($pages->get('https://hop.example/'));
        $this->assertSame(['https://hop.example/robots.txt', 'https://hop.example/'], $this->asked);
    }

    public function test_a_vendors_number_is_said_and_not_put_on_the_lead(): void
    {
        Client::withoutEvents(fn () => tap(new Client(['name' => 'Vendor', 'mobile' => '9800000041', 'email' => 'v@example.test', 'status' => 'Added', 'onboarding_date' => now()]), fn ($c) => $c->forceFill(['phone_normalized' => '9800000041'])->save()));
        $this->sales();
        $this->ask('https://lantern.example/');
        $this->artisan('crm:read-shop-sites');
        $this->assertNull(Lead::sole()->phone);
        $this->assertSame('vendor', Lead::sole()->site_facts['already']);
    }

    public function test_every_leads_own_site_can_be_read_and_a_dead_one_is_not_tried_for_ever(): void
    {
        foreach (['https://lantern.example/', 'https://gone.example/', 'https://www.instagram.com/x/', null] as $i => $link) {
            Lead::create(['name' => "Shop {$i}", 'phone' => "980000005{$i}", 'bio_link' => $link]);
        }
        $this->sales();
        $this->getJson('/api/lead-searches')->assertJsonPath('sites.unasked', 2);
        $this->postJson('/api/scrape/sites', ['all' => true, 'wants' => ['phone', 'cod']])->assertStatus(202)->assertJson(['again' => 2]);
        $this->artisan('crm:read-shop-sites')->expectsOutput('2 sites read.');
        $this->getJson('/api/lead-searches')->assertJsonPath('sites', ['waiting' => 0, 'read' => 2, 'unasked' => 0]);
        $this->assertSame('9800000050', Lead::where('name', 'Shop 0')->value('phone'));
        $this->assertArrayHasKey('trouble', Lead::where('name', 'Shop 1')->first()->site_facts);
    }

    public function test_a_search_asks_for_the_websites_of_the_shops_it_finds(): void
    {
        LeadSearchSetting::row()->update(['apify_key' => 'made_up', 'month_limit_usd' => 5]);
        $api = rtrim((string) config('services.apify.url'), '/');
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(fn (Sent $r) => match (true) {
            str_contains($r->url(), '/runs') && $r->method() === 'POST' => Http::response(['data' => ['id' => 'r1']], 201),
            str_contains($r->url(), '/actor-runs/') => Http::response(['data' => ['status' => 'SUCCEEDED', 'usageTotalUsd' => 0.01, 'defaultDatasetId' => 'd1']]),
            str_contains($r->url(), '/datasets/') => Http::response([['title' => 'Paper Lantern', 'url' => 'https://maps.example/1', 'website' => 'https://lantern.example/'], ['title' => 'No Site', 'url' => 'https://maps.example/2']]),
            default => Http::response('', 404),
        });
        $this->assertNotSame('', $api);
        $this->sales();
        $this->postJson('/api/scrape', ['source' => 'maps', 'keyword' => 'gifts', 'wants' => ['phone', 'cod']])->assertStatus(202);
        $this->artisan('crm:search-leads');
        $this->assertSame(['phone', 'cod'], Lead::where('name', 'Paper Lantern')->first()->site_wants);
        $this->assertNull(Lead::where('name', 'No Site')->first()->site_asked_at);
        $this->postJson('/api/admin/lead-searches', ['source' => 'maps', 'keyword' => 'x', 'location' => 'y', 'count' => 10, 'every' => 'week', 'wants' => ['cod']])->assertOk()->assertJsonPath('searches.0.wants', ['cod']);
    }
}
