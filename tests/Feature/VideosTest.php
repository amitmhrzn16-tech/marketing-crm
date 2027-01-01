<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ContentSchedule;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Asking for a video, the studio computer making it, and an admin approving it. */
class VideosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $creator;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake(Video::DISK);
        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->creator = User::factory()->create(['role' => UserRole::ContentCreator]);
    }

    private function ask(array $with = [], ?User $as = null)
    {
        Sanctum::actingAs($as ?? $this->creator);

        return $this->postJson('/api/videos', $with + ['title' => 'The late parcel', 'kind' => 'packrs', 'look' => 'blox', 'voice' => 'letter', 'language' => 'ne', 'seconds' => 60, 'idea' => 'A parcel has to come before the wedding.']);
    }

    private function key(): string
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson('/api/admin/video-maker')->assertCreated()->json('key');
    }

    private function maker(string $key, string $path, array $body = [])
    {
        return $this->withHeaders(['Authorization' => "Bearer {$key}"])->postJson("/api/video-maker/{$path}", $body);
    }

    private function piece(string $key, int $id, int $at, string $bytes)
    {
        return $this->call('POST', "/api/video-maker/{$id}/piece?at={$at}", [], [], [], ['HTTP_AUTHORIZATION' => "Bearer {$key}", 'CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $bytes);
    }

    /** The smallest start of an MP4 that is known as one. */
    private function mp4(string $tail = 'x'): string
    {
        return "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat($tail, 3000);
    }

    private function finished(): array
    {
        $id = $this->ask()->json('id');
        $key = $this->key();
        $this->maker($key, 'next')->assertJsonPath('video.id', $id);
        $file = $this->mp4();
        $this->piece($key, $id, 0, $file)->assertOk();
        $this->maker($key, "{$id}/done", ['sha256' => hash('sha256', $file)])->assertOk();

        return [$id, $key, $file];
    }

    public function test_a_video_goes_from_an_idea_to_approved_and_onto_the_calendar(): void
    {
        $id = $this->ask()->assertCreated()->assertJsonPath('state', 'waiting')->json('id');
        $key = $this->key();
        $this->maker($key, 'next')->assertOk()->assertJsonPath('video.idea', 'A parcel has to come before the wedding.');
        $this->maker($key, "{$id}/progress", ['percent' => 40, 'word' => 'Drawing'])->assertOk();
        $file = $this->mp4();
        $half = intdiv(strlen($file), 2);
        $this->piece($key, $id, 0, substr($file, 0, $half))->assertOk()->assertJsonPath('have', $half);
        $this->piece($key, $id, 0, substr($file, 0, $half))->assertStatus(409)->assertJsonPath('have', $half);
        $this->piece($key, $id, $half, substr($file, $half))->assertOk();
        $this->maker($key, "{$id}/done", ['sha256' => hash('sha256', $file)])->assertOk();

        Sanctum::actingAs($this->creator);
        $this->postJson("/api/videos/{$id}/approve")->assertForbidden();
        $this->postJson("/api/videos/{$id}/calendar", ['scheduled_date' => now()->toDateString(), 'platforms' => ['tiktok']])->assertStatus(409);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/videos/{$id}/approve")->assertOk()->assertJsonPath('checker', $this->admin->name);
        $this->postJson("/api/videos/{$id}/calendar", ['scheduled_date' => now()->toDateString(), 'platforms' => ['tiktok', 'instagram']])->assertCreated()->assertJsonPath('planned', 2);
        $this->assertSame(['pending', $this->creator->id], [ContentSchedule::first()->approval_status, ContentSchedule::first()->creator_id]);
    }

    public function test_the_file_plays_only_from_its_signed_address(): void
    {
        [$id, , $file] = $this->finished();
        Sanctum::actingAs($this->creator);
        $watch = $this->getJson('/api/videos')->json('videos.0.watch');
        $this->assertStringNotContainsString('path', $this->getJson('/api/videos')->getContent());
        $this->assertSame($file, $this->get($watch)->assertOk()->baseResponse->getFile()->getContent());
        $this->get("/api/videos/{$id}/watch")->assertForbidden();
        $other = $this->ask()->json('id');
        $this->get(str_replace("/{$id}/", "/{$other}/", $watch))->assertForbidden();
        $this->travel(3)->hours();
        $this->get($watch)->assertForbidden();
    }

    public function test_only_the_key_opens_the_studio_side_and_it_can_be_taken_back(): void
    {
        $this->ask();
        $this->postJson('/api/video-maker/next')->assertUnauthorized();
        $old = $this->key();
        $new = $this->key();
        $this->maker($old, 'next')->assertUnauthorized();
        $this->maker($new, 'next')->assertOk();
        $this->assertDatabaseMissing('links', ['settings' => $new]);
        Sanctum::actingAs($this->creator);
        $this->postJson('/api/admin/video-maker')->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->deleteJson('/api/admin/video-maker')->assertOk();
        $this->maker($new, 'next')->assertUnauthorized();
    }

    public function test_the_studios_own_check_is_kept_with_its_points_and_goes_with_the_next_version(): void
    {
        $id = $this->ask()->json('id');
        $key = $this->key();
        $this->maker($key, 'next')->assertJsonPath('video.id', $id);
        $file = $this->mp4();
        $this->piece($key, $id, 0, $file)->assertOk();
        $check = ['score' => 8.2, 'parts' => ['hook' => 8, 'pictures' => 8.5], 'good' => ['The box is easy to follow.'], 'left' => [], 'fixed' => ['The box was cut off.'], 'rounds' => 2];
        $this->maker($key, "{$id}/done", ['sha256' => hash('sha256', $file), 'review' => ['score' => 11] + $check])->assertStatus(422);
        $this->maker($key, "{$id}/done", ['sha256' => hash('sha256', $file), 'review' => ['parts' => ['x' => 1]] + $check])->assertStatus(422);
        $this->maker($key, "{$id}/done", ['sha256' => hash('sha256', $file), 'review' => $check])->assertOk();
        $this->assertSame(8.2, Video::find($id)->review['score']);
        $this->assertSame(['The box was cut off.'], Video::find($id)->review['fixed']);

        Video::whereKey($id)->update(['state' => 'making']);
        $this->piece($key, $id, 0, $file)->assertOk();
        $this->maker($key, "{$id}/done", ['sha256' => hash('sha256', $file)])->assertOk();
        $this->assertNull(Video::find($id)->review);
    }

    public function test_a_damaged_file_or_one_that_is_no_video_is_refused(): void
    {
        $id = $this->ask()->json('id');
        $key = $this->key();
        $this->maker($key, 'next');
        $this->piece($key, $id, 0, $this->mp4());
        $this->maker($key, "{$id}/done", ['sha256' => str_repeat('a', 64)])->assertStatus(422);
        $page = '<?php echo 1;';
        $this->piece($key, $id, 0, $page)->assertOk();
        $this->maker($key, "{$id}/done", ['sha256' => hash('sha256', $page)])->assertStatus(422);
        $this->assertSame('making', Video::find($id)->state);
        $this->maker($key, "{$id}/failed", ['word' => 'The voice did not work.'])->assertOk();
        Sanctum::actingAs($this->creator);
        $this->postJson("/api/videos/{$id}/again")->assertOk()->assertJsonPath('state', 'waiting');
    }

    public function test_one_at_a_time_the_oldest_first_and_a_lost_one_waits_again(): void
    {
        $first = $this->ask()->json('id');
        $this->travel(1)->minutes();
        $second = $this->ask(['title' => 'Second'])->json('id');
        $key = $this->key();
        $this->maker($key, 'next')->assertJsonPath('video.id', $first);
        $this->maker($key, 'next')->assertJsonPath('video.id', $first);
        $this->assertSame('waiting', Video::find($second)->state);
        $this->travel(Video::QUIET_MINUTES + 1)->minutes();
        $this->maker($key, 'next')->assertJsonPath('video.id', $second);
        $this->assertSame('waiting', Video::find($first)->state);
    }

    public function test_a_change_sends_it_back_with_the_wish_and_keeps_the_old_file_until_the_new_one_is_here(): void
    {
        [$id, $key] = $this->finished();
        $old = Video::find($id)->path;
        Sanctum::actingAs($this->creator);
        $this->postJson("/api/videos/{$id}/change", ['wish' => 'Slower voice'])->assertOk()->assertJsonPath('state', 'waiting');
        $this->maker($key, 'next')->assertJsonPath('video.wish', 'Slower voice')->assertJsonPath('video.tries', 2);
        Storage::disk(Video::DISK)->assertExists($old);
        $file = $this->mp4('y');
        $this->piece($key, $id, 0, $file);
        $this->maker($key, "{$id}/done", ['sha256' => hash('sha256', $file)])->assertOk();
        Storage::disk(Video::DISK)->assertMissing($old);
    }

    public function test_a_creator_sees_and_touches_only_their_own(): void
    {
        $id = $this->ask()->json('id');
        $other = User::factory()->create(['role' => UserRole::ContentCreator]);
        Sanctum::actingAs($other);
        $this->getJson('/api/videos')->assertOk()->assertJsonCount(0, 'videos');
        $this->deleteJson("/api/videos/{$id}")->assertForbidden();
        $this->postJson("/api/videos/{$id}/change", ['wish' => 'x'])->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::SalesMarketing]));
        $this->getJson('/api/videos')->assertForbidden();
        $this->ask(['kind' => 'nonsense'])->assertStatus(422);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/videos')->assertJsonCount(1, 'videos');
        $this->deleteJson("/api/videos/{$id}")->assertOk();
    }

    public function test_notes_and_points_go_back_with_the_video(): void
    {
        [$id, $key] = $this->finished();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/videos/to-check')->assertOk()->assertJsonPath('to_check', 1);
        $this->postJson("/api/videos/{$id}/change")->assertStatus(422);
        $note = $this->postJson("/api/videos/{$id}/notes", ['at_seconds' => 72, 'about' => 'voice', 'body' => 'Too fast'])->assertCreated()->json('notes.0.id');
        $this->postJson("/api/videos/{$id}/score", ['part' => 'voice', 'points' => 2])->assertOk()->assertJsonPath('score.voice', 2);
        $this->postJson("/api/videos/{$id}/score", ['part' => 'voice', 'points' => 6])->assertStatus(422);
        Sanctum::actingAs($this->creator);
        $this->deleteJson("/api/videos/{$id}/notes/{$note}")->assertForbidden();
        $this->postJson("/api/videos/{$id}/change", ['wish' => 'Warmer light'])->assertOk();
        $this->maker($key, 'next')->assertJsonPath('video.wish', "1:12, voice: Too fast\nWarmer light");
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/videos/{$id}/notes", ['at_seconds' => 1, 'about' => 'voice', 'body' => 'x'])->assertStatus(409);
        $file = $this->mp4('z');
        $this->piece($key, $id, 0, $file);
        $this->maker($key, "{$id}/done", ['sha256' => hash('sha256', $file)])->assertOk();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/videos')->assertJsonPath('videos.0.score', null)->assertJsonPath('videos.0.notes.0.round', 1)->assertJsonPath('videos.0.tries', 2);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::ContentCreator]));
        $this->postJson("/api/videos/{$id}/notes", ['at_seconds' => 1, 'about' => 'voice', 'body' => 'x'])->assertForbidden();
    }

    public function test_the_studio_computer_gets_only_what_it_can_make_by_itself(): void
    {
        $this->ask(['voice' => 'letter']);
        $id = $this->ask(['voice' => 'people'])->json('id');
        $key = $this->key();
        $can = ['kind' => ['packrs'], 'look' => ['blox'], 'voice' => ['people'], 'language' => ['ne']];
        $this->maker($key, 'next', ['can' => $can, 'busy' => true])->assertOk()->assertJsonPath('video', null);
        $this->maker($key, 'next', ['can' => $can])->assertJsonPath('video.id', $id);
        $this->maker($key, 'next', ['can' => ['look' => ['nonsense']] + $can])->assertStatus(422);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/videos')->assertJsonPath('maker.can.voice.0', 'people')->assertJsonPath('maker.set', true);
    }
}
