<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\StudioTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Ideas, scripts, captions and the study of a video: asked here, answered by the studio computer. */
class StudioTasksTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creator = User::factory()->create(['role' => UserRole::ContentCreator]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->key = $this->postJson('/api/admin/video-maker')->assertCreated()->json('key');
    }

    private function ask(array $with)
    {
        Sanctum::actingAs($this->creator);

        return $this->postJson('/api/studio-tasks', $with);
    }

    private function maker(string $path, array $body = [], ?string $key = null)
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.($key ?? $this->key)])->postJson("/api/video-maker/tasks/{$path}", $body);
    }

    public function test_a_script_is_asked_for_written_and_read(): void
    {
        $id = $this->ask(['kind' => 'script', 'about' => 'Medicine at night', 'sort' => 'packrs', 'language' => 'ne', 'seconds' => 30, 'state' => 'done'])->assertCreated()->assertJsonPath('state', 'waiting')->json('id');
        $this->maker('next')->assertOk()->assertJsonPath('task.ask.about', 'Medicine at night')->assertJsonMissingPath('task.ask.state');
        $this->maker("{$id}/done", ['parts' => [['title' => 'Script', 'text' => 'Line', 'video' => ['title' => 'T', 'idea' => 'I', 'seconds' => 30, 'kind' => 'packrs']]], 'links' => [['name' => 'Page', 'url' => 'https://example.com/a']]])->assertOk();
        $this->maker("{$id}/done", ['parts' => [['title' => 'x', 'text' => 'y']]])->assertStatus(409);
        Sanctum::actingAs($this->creator);
        $this->getJson('/api/studio-tasks')->assertJsonPath('tasks.0.answer.parts.0.video.seconds', 30);
    }

    public function test_only_links_of_known_sites_are_studied(): void
    {
        foreach (['https://www.instagram.com/reel/abc/', 'https://youtu.be/abc', 'https://m.facebook.com/watch?v=1'] as $good) {
            $this->ask(['kind' => 'study', 'link' => $good])->assertCreated();
        }
        foreach (['http://youtube.com/a', 'https://localhost/a', 'https://192.168.1.1/a', 'https://youtube.com.evil.com/a', 'https://evilyoutube.com/a', 'https://youtube.com@evil.com/a', 'https://youtube.com:8080/a', 'file:///etc/passwd'] as $bad) {
            $this->ask(['kind' => 'study', 'link' => $bad])->assertStatus(422);
        }
    }

    public function test_an_answer_with_an_unsafe_link_or_no_text_is_refused(): void
    {
        $id = $this->ask(['kind' => 'ideas', 'sort' => 'mix', 'where' => 'np'])->assertCreated()->json('id');
        $this->maker('next', [], 'wrong')->assertUnauthorized();
        $this->maker('next')->assertJsonPath('task.id', $id);
        $this->maker("{$id}/done", ['parts' => []])->assertStatus(422);
        $this->maker("{$id}/done", ['parts' => [['title' => 'a', 'text' => 'b']], 'links' => [['name' => 'x', 'url' => 'javascript:alert(1)']]])->assertStatus(422);
        $this->maker("{$id}/failed", ['word' => 'No answer.'])->assertOk();
        Sanctum::actingAs($this->creator);
        $this->postJson("/api/studio-tasks/{$id}/again")->assertOk()->assertJsonPath('state', 'waiting');
    }

    public function test_people_see_only_their_own_and_a_lost_one_waits_again(): void
    {
        $id = $this->ask(['kind' => 'caption', 'about' => 'A sari arrives', 'platform' => 'tiktok', 'language' => 'ne'])->json('id');
        $this->maker('next');
        $this->travel(StudioTask::QUIET_MINUTES + 1)->minutes();
        $this->maker('next')->assertJsonPath('task.id', $id);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::ContentCreator]));
        $this->getJson('/api/studio-tasks')->assertJsonCount(0, 'tasks');
        $this->deleteJson("/api/studio-tasks/{$id}")->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::SalesMarketing]));
        $this->getJson('/api/studio-tasks')->assertForbidden();
    }

    public function test_ten_waiting_is_enough_for_one_person(): void
    {
        foreach (range(1, 10) as $n) {
            $this->ask(['kind' => 'ideas', 'sort' => 'mix', 'where' => 'np'])->assertCreated();
        }
        $this->ask(['kind' => 'ideas', 'sort' => 'mix', 'where' => 'np'])->assertStatus(422);
    }
}
