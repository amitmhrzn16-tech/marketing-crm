<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ClaudeChange;
use App\Models\ClaudeLink;
use App\Models\Lead;
use App\Models\User;
use App\Support\ClaudeTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Claude's connector, with made-up shops. */
class ClaudeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $key;

    private ClaudeLink $link;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        [$this->link, $this->key] = ClaudeLink::issue($this->admin, 'My Claude');
    }

    private function rpc(string $method, array $params = [], ?string $key = null)
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.($key ?? $this->key)])->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
    }

    private function tool(string $name, array $with = []): array
    {
        $r = $this->rpc('tools/call', ['name' => $name, 'arguments' => $with])->assertOk()->json('result');

        return [$r['isError'], json_decode($r['content'][0]['text'], true) ?? $r['content'][0]['text']];
    }

    public function test_only_its_key_opens_it_and_only_an_admin_has_one(): void
    {
        $this->rpc('tools/list', [], 'packrs_mkt_wrong')->assertUnauthorized();
        $this->postJson('/api/mcp?key='.$this->key, ['id' => 1, 'method' => 'ping'])->assertUnauthorized();
        $this->rpc('initialize')->assertOk()->assertJsonPath('result.serverInfo.name', 'packrs-marketing');
        // The key opens nothing else.
        $this->withHeaders(['Authorization' => 'Bearer '.$this->key])->getJson('/api/leads')->assertUnauthorized();
        $this->admin->update(['role' => UserRole::SalesMarketing]);
        $this->rpc('tools/list')->assertUnauthorized();
        $this->admin->update(['role' => UserRole::Admin]);
        $this->link->delete();
        $this->rpc('tools/list')->assertUnauthorized();
    }

    public function test_an_admin_makes_it_sees_the_key_once_and_takes_it_back(): void
    {
        $sales = User::factory()->create(['role' => UserRole::SalesMarketing]);
        $this->actingAs($sales, 'sanctum')->postJson('/api/admin/claude', ['name' => 'x'])->assertForbidden();
        $made = $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/claude', ['name' => 'Office'])->assertCreated();
        $key = $made->json('key');
        $this->assertStringStartsWith('packrs_mkt_', $key);
        $this->assertStringNotContainsString($key, $this->getJson('/api/admin/claude')->getContent());
        $this->assertFalse(ClaudeLink::by($key)->may_change);
        $this->deleteJson('/api/admin/claude/'.$made->json('made'))->assertOk();
        $this->assertNull(ClaudeLink::by($key));
    }

    public function test_it_reads_and_changes_only_once_that_is_switched_on(): void
    {
        $lead = Lead::create(['name' => 'Mint Leaf', 'phone' => '9800000021', 'status' => 'new', 'raw_payload' => null]);
        [$wrong, $found] = $this->tool('find_leads', ['q' => 'mint']);
        $this->assertSame([false, 'Mint Leaf'], [$wrong, $found['data'][0]['name']]);
        $names = array_column($this->rpc('tools/list')->json('result.tools'), 'name');
        $this->assertContains('vendor_parcels', $names);
        $this->assertNotContains('add_lead', $names);

        [$wrong, $why] = $this->tool('add_lead', ['name' => 'Paper Lantern']);
        $this->assertTrue($wrong);
        $this->assertStringContainsString('only reads', $why);
        $this->assertDatabaseCount('leads', 1);

        $this->link->update(['may_change' => true]);
        $this->assertContains('add_lead', array_column($this->rpc('tools/list')->json('result.tools'), 'name'));
        [$wrong] = $this->tool('add_lead', ['name' => 'Paper Lantern', 'phone' => '9800000041']);
        $this->assertFalse($wrong);
        $this->assertDatabaseHas('leads', ['name' => 'Paper Lantern', 'created_by' => $this->admin->id]);
        [$wrong, $why] = $this->tool('add_lead', ['name' => 'Again', 'phone' => '9800000041']);
        $this->assertTrue($wrong);
        $this->assertStringContainsString('phone', $why);
        $this->assertFalse($this->tool('move_lead', ['id' => $lead->id, 'status' => 'qualified'])[0]);
        $this->assertSame('qualified', $lead->refresh()->status->value);
        $this->assertFalse($this->tool('comment_on_lead', ['id' => $lead->id, 'body' => 'Called.'])[0]);
        $this->assertSame(['Add a lead: Paper Lantern', 'Move a lead or change its details: Mint Leaf', 'Write a comment on a lead: lead '.$lead->id], ClaudeChange::orderBy('id')->pluck('what')->all());
    }

    public function test_what_does_not_fit_is_said_and_nothing_else_is_reached(): void
    {
        $this->link->update(['may_change' => true]);
        $this->rpc('tools/call', ['name' => 'delete_lead'])->assertJsonPath('error.code', -32602);
        $this->assertTrue($this->tool('move_lead', ['id' => '1/../../users'])[0]);
        $this->assertTrue($this->tool('move_lead', ['id' => 999, 'status' => 'new'])[0]);
        $this->assertTrue($this->tool('add_lead', ['name' => 'x', 'assigned_to' => 1])[0]);
        $this->assertTrue($this->tool('comment_on_lead', ['id' => 1])[0]);
        $this->withHeaders(['Authorization' => 'Bearer '.$this->key])->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $this->assertDatabaseCount('claude_changes', 0);
    }

    public function test_every_tool_has_its_address_and_none_sends_spends_or_deletes(): void
    {
        foreach (ClaudeTools::ALL as $name => $t) {
            $route = Route::getRoutes()->match(Request::create('/api'.str_replace('{id}', '1', $t[2]), $t[1]));
            $this->assertNotNull($route, $name);
            $this->assertNotSame('DELETE', $t[1]);
            $this->assertDoesNotMatchRegularExpression('/message|whatsapp|scrape|lead-search|approve|users|email|birthdays|trigger/', $t[2]);
            $this->assertSame([], array_diff($t[5] ?? [], array_keys($t[4])), $name);
        }
        foreach (['overview', 'find_vendors', 'vendor_parcels', 'posts', 'growth', 'ads', 'ad_check'] as $read) {
            $this->assertFalse($this->tool($read)[0], $read);
        }
    }
}
