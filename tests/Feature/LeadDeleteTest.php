<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Lead;
use App\Models\LeadComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Deleting leads: only by an admin, only what was chosen, and never without a copy. Shops are made up. */
class LeadDeleteTest extends TestCase
{
    use RefreshDatabase;

    private string $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath($this->store = sys_get_temp_dir().'/crm-test-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($this->store);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->store);
        parent::tearDown();
    }

    private function as(UserRole $role): User
    {
        $this->actingAs($u = User::factory()->create(['role' => $role]), 'sanctum');

        return $u;
    }

    private function unknown(int $n, array $x = []): void
    {
        foreach (range(1, $n) as $i) {
            Lead::withoutEvents(fn () => (new Lead($x + ['name' => 'Unknown', 'source' => 'import', 'status' => 'lost']))->forceFill(['created_at' => '2027-01-01 08:00:00'])->save());
        }
    }

    public function test_an_admin_deletes_what_was_chosen_and_a_copy_is_kept(): void
    {
        $this->unknown(3);
        $keep = Lead::create(['name' => 'Paper Lantern']);
        $ids = Lead::where('name', 'Unknown')->pluck('id')->all();
        LeadComment::create(['lead_id' => $ids[0], 'body' => 'Called "twice"']);

        $this->as(UserRole::SalesMarketing);
        $this->postJson('/api/leads/delete', ['ids' => $ids, 'count' => 3])->assertForbidden();
        $this->as(UserRole::Admin);
        $this->getJson('/api/leads/ids?q=Unknown&status=lost')->assertExactJson(['ids' => $ids]);
        $this->postJson('/api/leads/delete', ['ids' => $ids, 'count' => 4])->assertStatus(422);
        $this->postJson('/api/leads/delete', ['ids' => [...$ids, 9999], 'count' => 4])->assertStatus(409);
        $this->assertSame(4, Lead::count());

        $this->postJson('/api/leads/delete', ['ids' => $ids, 'count' => 3])->assertOk()->assertExactJson(['deleted' => 3]);
        $this->assertSame([$keep->id], Lead::pluck('id')->all());
        $copy = json_decode(File::get(File::files("{$this->store}/app/private/deleted-leads")[0]->getPathname()), true);
        $this->assertSame([3, 'Called "twice"'], [count($copy['leads']), $copy['lead_comments'][0]['body']]);
    }

    public function test_a_lead_that_became_a_vendor_is_kept(): void
    {
        $this->as(UserRole::Admin);
        $a = Lead::create(['name' => 'A']);
        $b = Lead::withoutEvents(fn () => Lead::create(['name' => 'B', 'status' => 'converted']));
        $this->getJson('/api/leads/ids')->assertExactJson(['ids' => [$a->id]]);
        $this->postJson('/api/leads/delete', ['ids' => [$a->id, $b->id], 'count' => 2])->assertStatus(409);
        $this->assertSame(2, Lead::count());
    }

    public function test_the_command_deletes_only_if_every_number_agrees_and_after_a_whole_backup(): void
    {
        $this->unknown(5);
        $other = Lead::create(['name' => "O'Neil \\ नेपाल; -- x"]);
        $go = ['from' => 1, 'to' => 5, '--name' => 'Unknown', '--source' => 'import', '--status' => 'lost', '--created' => '2027-01-01'];

        $this->artisan('crm:delete-leads', $go + ['--expect' => 4, '--go' => true])->assertFailed();
        $this->artisan('crm:delete-leads', ['to' => 6] + $go + ['--expect' => 5, '--go' => true])->assertFailed();
        $this->artisan('crm:delete-leads', ['--created' => '2027-01-02'] + $go + ['--expect' => 5, '--go' => true])->assertFailed();
        $this->artisan('crm:delete-leads', $go + ['--expect' => 5])->assertSuccessful();
        $this->assertSame(6, Lead::count());
        $this->assertDirectoryDoesNotExist("{$this->store}/app/private/backups");

        $this->artisan('crm:delete-leads', $go + ['--expect' => 5, '--go' => true])->assertSuccessful();
        $this->assertSame([$other->id], Lead::pluck('id')->all());

        // The backup brings every lead back.
        $sql = gzdecode(File::get(File::files("{$this->store}/app/private/backups")[0]->getPathname()));
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec($sql);
        $this->assertSame(6, (int) $pdo->query('select count(*) from leads')->fetchColumn());
        $this->assertSame($other->name, $pdo->query("select name from leads where id = {$other->id}")->fetchColumn());
    }
}
