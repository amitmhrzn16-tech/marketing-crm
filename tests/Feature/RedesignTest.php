<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\StudioTask;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Somebody's own video: uploaded, redesigned with the chosen style, with thumbnails and captions. */
class RedesignTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Video::DISK);
        $this->creator = User::factory()->create(['role' => UserRole::ContentCreator]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->key = $this->postJson('/api/admin/video-maker')->assertCreated()->json('key');
        Sanctum::actingAs($this->creator);
    }

    private function mp4(): string
    {
        return "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat('x', 3000);
    }

    private function jpeg(int $w = 90, int $h = 160): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor($w, $h));

        return (string) ob_get_clean();
    }

    private function raw(string $to, string $bytes, bool $studio = false)
    {
        return $this->call('POST', $to, [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'] + ($studio ? ['HTTP_AUTHORIZATION' => "Bearer {$this->key}"] : []), $bytes);
    }

    private function maker(string $path, array $body = [])
    {
        return $this->withHeaders(['Authorization' => "Bearer {$this->key}"])->postJson("/api/video-maker/{$path}", $body);
    }

    private function ask(array $with = [])
    {
        return $this->postJson('/api/videos', $with + ['title' => 'Riders', 'kind' => 'redesign', 'language' => 'ne', 'seconds' => 47, 'file' => ['name' => 'me.mp4', 'size' => strlen($this->mp4())],
            'settings' => ['style' => 'packrs', 'mix' => 'mix', 'turn' => 'zoom', 'caption' => 'box', 'size' => 'large', 'place' => 'low', 'colour' => 'green', 'music' => 'calm', 'extras' => true]]);
    }

    private function finished(): int
    {
        $id = $this->ask()->assertCreated()->assertJsonPath('state', 'uploading')->json('id');
        $this->raw("/api/videos/{$id}/upload?at=0", $this->mp4())->assertOk();
        $this->maker('next')->assertJsonPath('video.id', $id)->assertJsonPath('video.settings.turn', 'zoom');
        $this->maker("{$id}/source")->assertOk();
        $this->raw("/api/video-maker/{$id}/piece?at=0", $this->mp4(), true)->assertOk();
        $this->maker("{$id}/done", ['sha256' => hash('sha256', $this->mp4())])->assertOk();

        return $id;
    }

    public function test_an_own_video_is_redesigned_and_gets_thumbnails_and_captions(): void
    {
        $id = $this->finished();
        Storage::disk(Video::DISK)->assertMissing("video-sources/{$id}.video");
        $this->assertSame(['cover', 'caption'], StudioTask::query()->where('video_id', $id)->pluck('kind')->all());

        $task = $this->maker('tasks/next')->assertJsonPath('task.kind', 'cover')->assertJsonPath('task.ask.colour', 'green')->json('task.id');
        $this->raw("/api/video-maker/tasks/{$task}/picture?words=x", 'not a picture', true)->assertStatus(422);
        $cover = $this->raw("/api/video-maker/tasks/{$task}/picture?words=18000&why=Big", $this->jpeg(), true)->assertCreated()->json('id');
        $this->maker("tasks/{$task}/done", ['parts' => [['title' => 'Thumbnail 1', 'text' => '18000']], 'links' => []])->assertOk();
        $this->raw("/api/video-maker/tasks/{$task}/picture", $this->jpeg(), true)->assertStatus(409);

        $task = $this->maker('tasks/next')->assertJsonPath('task.kind', 'caption')->assertJsonPath('task.ask.video', $id)->json('task.id');
        $this->maker("tasks/{$task}/done", ['parts' => [['title' => 'Caption 1', 'text' => 'Riders wanted']], 'links' => []])->assertOk();

        $v = $this->getJson('/api/videos')->assertJsonPath('videos.0.captions.0.text', 'Riders wanted')->assertJsonPath('videos.0.covers.0.up', true)->json('videos.0');
        $this->get($v['covers'][0]['src'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/api/videos/{$id}/covers/{$cover}")->assertForbidden();
        $this->postJson("/api/videos/{$id}/cover", ['id' => $cover])->assertJsonPath('cover', $cover);
        $this->postJson("/api/videos/{$id}/cover", ['id' => 'somethingelse'])->assertNotFound();
        $this->getJson('/api/studio-tasks')->assertJsonCount(0, 'tasks');

        $this->deleteJson("/api/videos/{$id}")->assertOk();
        $this->assertSame([], Storage::disk(Video::DISK)->allFiles());
        $this->assertSame(0, StudioTask::query()->count());
    }

    public function test_another_style_sends_it_back_and_the_same_style_does_not(): void
    {
        $id = $this->finished();
        $this->postJson("/api/videos/{$id}/change", ['settings' => ['turn' => 'zoom']])->assertStatus(422);
        $this->postJson("/api/videos/{$id}/change", ['settings' => ['turn' => 'spin']])->assertStatus(422);
        $this->postJson("/api/videos/{$id}/change", ['settings' => ['turn' => 'fade']])->assertOk()->assertJsonPath('state', 'waiting')->assertJsonPath('settings.turn', 'fade')->assertJsonPath('settings.colour', 'green');
    }

    public function test_only_a_fair_upright_video_file_is_taken(): void
    {
        $this->ask(['file' => ['name' => 'me.pdf', 'size' => 9]])->assertStatus(422);
        $this->ask(['seconds' => 400])->assertStatus(422);
        $this->ask(['settings' => ['style' => '../x']])->assertStatus(422);
        $id = $this->ask(['file' => ['name' => 'me.mp4', 'size' => 5]])->json('id');
        $this->raw("/api/videos/{$id}/upload?at=0", 'hello world')->assertStatus(422);
        $this->raw("/api/videos/{$id}/upload?at=0", 'hello')->assertStatus(422);
        $this->assertNull(Video::find($id));
    }

    public function test_nobody_touches_the_video_of_somebody_else(): void
    {
        $open = $this->ask()->json('id');
        $id = $this->finished();
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::ContentCreator]));
        $this->raw("/api/videos/{$open}/upload?at=0", 'x')->assertForbidden();
        $this->postJson('/api/studio-tasks', ['kind' => 'cover', 'video' => $id, 'design' => 'face', 'colour' => 'pink'])->assertForbidden();
        $this->postJson("/api/videos/{$id}/cover", ['id' => 'x'])->assertForbidden();
        Sanctum::actingAs($this->creator);
        $this->postJson('/api/studio-tasks', ['kind' => 'cover', 'video' => $id, 'design' => 'face', 'colour' => 'pink'])->assertStatus(409);
        $this->postJson('/api/studio-tasks', ['kind' => 'cover', 'video' => $open, 'design' => 'face', 'colour' => 'pink'])->assertStatus(409);
    }

    public function test_a_film_is_as_long_as_its_script_needs_or_as_somebody_chooses(): void
    {
        $ask = ['title' => 'A', 'kind' => 'story', 'look' => 'blox', 'voice' => 'people', 'language' => 'ne', 'idea' => 'x'];
        $this->postJson('/api/videos', $ask + ['seconds' => 17])->assertStatus(422);
        $id = $this->postJson('/api/videos', $ask + ['seconds' => 0, 'settings' => ['follow' => true]])->assertCreated()->json('id');
        $this->postJson('/api/videos', $ask + ['seconds' => 15, 'settings' => ['follow' => 'sometimes']])->assertStatus(422);
        $this->maker('next')->assertJsonPath('video.seconds', 0)->assertJsonPath('video.settings.follow', true);
        $this->maker("{$id}/progress", ['percent' => 1, 'seconds' => 120])->assertOk();
        $this->maker("{$id}/failed", ['word' => 'x'])->assertOk();
        $this->postJson("/api/videos/{$id}/change", ['seconds' => 120])->assertStatus(422);
        $this->postJson("/api/videos/{$id}/change", ['seconds' => 60])->assertOk()->assertJsonPath('seconds', 60);
    }
}
