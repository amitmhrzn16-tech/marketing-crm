<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Link;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoPost;
use App\Services\MetaPosts;
use App\Support\Mp4;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Posting on Facebook and Instagram, with a Meta that is only pretended. */
class VideoPostsTest extends TestCase
{
    use RefreshDatabase;

    private Video $video;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Video::DISK);
        Http::preventStrayRequests();
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));
        Link::create(['name' => MetaPosts::NAME, 'on' => true, 'secrets' => ['access_token' => 'SECRET'], 'settings' => ['page_id' => '12345', 'page_name' => 'Packrs', 'instagram_id' => '777', 'instagram_name' => 'packrs']]);
        Storage::disk(Video::DISK)->put('videos/a.mp4', $this->mp4(45));
        $this->video = Video::create(['title' => 'Riders', 'kind' => 'story', 'look' => 'blox', 'voice' => 'people', 'language' => 'ne', 'seconds' => 45, 'idea' => 'x', 'state' => 'approved', 'tries' => 1, 'path' => 'videos/a.mp4']);
    }

    private function mp4(int $seconds): string
    {
        $box = fn (string $n, string $in) => pack('N', strlen($in) + 8).$n.$in;

        return $box('ftyp', 'mp42').$box('mdat', str_repeat('x', 50)).$box('moov', $box('mvhd', pack('N5', 0, 0, 0, 1000, $seconds * 1000).str_repeat("\0", 80)));
    }

    /** @param array<string, mixed> $with the end of an address and its answer, looked at first */
    private function meta(array $with = []): void
    {
        $usual = ['/777/media_publish' => ['id' => '901'], '/777/media' => ['id' => '555'], 'ig-api-upload/v27.0/555' => ['success' => true], '/555' => ['status_code' => 'FINISHED'], '/901' => ['permalink' => 'https://www.instagram.com/reel/x/'],
            'video-upload/v27.0/888' => ['success' => true], '/12345/videos' => ['id' => '999'], '/888' => ['status' => ['video_status' => 'ready', 'publishing_phase' => ['publish_status' => 'published']], 'permalink_url' => '/reel/888/'], '/12345' => ['access_token' => 'PAGE']];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $r) use ($with, $usual) {
            $path = strtok($r->url(), '?');
            foreach ($with + $usual as $end => $says) {
                if (str_ends_with($path, $end)) {
                    return is_callable($says) ? $says($r) : Http::response($says);
                }
            }
            if (str_ends_with($path, '/12345/video_reels')) {
                return Http::response($r['upload_phase'] === 'start' ? ['video_id' => '888'] : ['success' => true]);
            }

            return Http::response(['error' => ['code' => 100, 'message' => "No {$path}"]], 400);
        });
    }

    private function go(array $with = [])
    {
        return $this->postJson("/api/videos/{$this->video->id}/posts", $with + ['places' => ['instagram'], 'caption' => 'Hello']);
    }

    private function tick(int $minutes = 2): VideoPost
    {
        $this->travel($minutes)->minutes();
        $this->artisan('crm:post-videos')->assertSuccessful();

        return VideoPost::query()->latest('id')->first();
    }

    private function calls(string $end, ?string $phase = null): int
    {
        return Http::recorded(fn (Request $r) => str_ends_with(strtok($r->url(), '?'), $end) && $r->method() === 'POST' && ($phase === null || $r['upload_phase'] === $phase))->count();
    }

    public function test_instagram_gets_the_reel_once_and_the_link_is_kept(): void
    {
        $this->meta();
        $this->go()->assertCreated();
        $this->go()->assertStatus(409);
        $this->assertSame('checking', $this->tick(0)->state);
        $p = $this->tick();
        $this->assertSame(['posted', 'https://www.instagram.com/reel/x/'], [$p->state, $p->link]);
        $this->tick();
        $this->assertSame(1, $this->calls('/777/media_publish'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/777/media') && $r['media_type'] === 'REELS' && $r['caption'] === 'Hello' && $r->hasHeader('Authorization', 'Bearer PAGE'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ig-api-upload') && $r->hasHeader('file_size', (string) strlen($this->mp4(45))) && $r->hasHeader('Authorization', 'OAuth PAGE') && $r->body() === $this->mp4(45));
        $shown = $this->getJson('/api/videos')->assertOk()->assertJsonPath('videos.0.posts.0.state', 'posted')->assertJsonPath('places.instagram', '@packrs');
        $this->assertStringNotContainsString('SECRET', $shown->getContent());
        $this->go()->assertStatus(409);
        $this->go(['again' => true])->assertCreated();
    }

    public function test_facebook_gets_a_short_one_as_a_reel_and_a_long_one_as_a_video(): void
    {
        $this->meta();
        $this->go(['places' => ['facebook']])->assertCreated();
        $this->tick(0);
        $this->assertSame('https://www.facebook.com/reel/888/', $this->tick()->link);
        $this->assertSame(1, $this->calls('/12345/video_reels', 'finish'));
        Storage::disk(Video::DISK)->put('videos/a.mp4', $this->mp4(94));
        $this->assertSame(94.0, Mp4::seconds(Storage::disk(Video::DISK)->path('videos/a.mp4')));
        $this->go(['places' => ['facebook'], 'again' => true])->assertCreated();
        $this->assertSame('https://www.facebook.com/12345/videos/999', $this->tick(0)->link);
    }

    public function test_a_lost_answer_never_posts_twice(): void
    {
        $lost = fn () => throw new ConnectionException('gone');
        $this->meta(['/777/media_publish' => $lost]);
        $this->go()->assertCreated();
        $this->tick(0);
        $this->assertSame('publishing', $this->tick()->state);
        $this->meta(['/555' => ['status_code' => 'PUBLISHED']]);
        $this->assertSame('posted', $this->tick(5)->state);
        $this->assertSame(0, $this->calls('/777/media_publish'));

        Storage::disk(Video::DISK)->put('videos/a.mp4', $this->mp4(94));
        $sent = 0;
        $this->meta(['/12345/videos' => function () use (&$sent) {
            $sent++;
            throw new ConnectionException('gone');
        }]);
        $this->go(['places' => ['facebook']])->assertCreated();
        $p = $this->tick(0);
        $this->assertSame('failed', $p->state);
        $this->assertStringContainsString('may be online', $p->word);
        $this->tick(20);
        $this->assertSame(1, $sent);
    }

    public function test_it_waits_for_its_time_and_can_be_stopped(): void
    {
        $this->meta();
        $this->go(['at' => now()->subMinute()->toIso8601String()])->assertStatus(422);
        $this->go(['at' => now()->addHour()->setTimezone('Asia/Kathmandu')->toIso8601String()])->assertCreated();
        $this->assertSame('waiting', $this->tick(30)->state);
        $id = VideoPost::query()->value('id');
        $this->deleteJson("/api/videos/{$this->video->id}/posts/{$id}")->assertOk();
        $this->assertSame('stopped', $this->tick(60)->state);
        $this->go(['at' => now()->addHour()->toIso8601String()])->assertCreated();
        $this->assertSame('checking', $this->tick(61)->state);
        $this->deleteJson("/api/videos/{$this->video->id}/posts/".VideoPost::query()->max('id'))->assertStatus(409);
        $this->postJson("/api/videos/{$this->video->id}/change", ['wish' => 'x'])->assertStatus(409);
    }

    public function test_a_changed_video_an_old_time_and_another_page_are_not_posted(): void
    {
        $this->meta();
        $this->go(['at' => now()->addHour()->toIso8601String()])->assertCreated();
        $this->postJson("/api/videos/{$this->video->id}/change", ['wish' => 'Softer'])->assertOk();
        $this->assertSame('stopped', $this->tick(90)->state);
        $this->go()->assertStatus(409);
        $this->video->refresh()->update(['state' => 'approved', 'tries' => 2]);
        $this->go()->assertCreated();
        $this->video->update(['tries' => 3]);
        $this->assertSame('failed', $this->tick(0)->state);
        $this->go()->assertCreated();
        $this->assertStringContainsString('time passed', $this->tick(7 * 60)->word);
        $this->go()->assertCreated();
        $link = Link::named(MetaPosts::NAME);
        $link->update(['settings' => ['page_id' => '99999'] + $link->settings]);
        $this->assertSame('failed', $this->tick(0)->state);
        $this->assertSame(0, $this->calls('/777/media'));
    }

    public function test_metas_no_is_told_and_a_pause_is_tried_again(): void
    {
        $this->meta(['/777/media' => fn () => Http::response(['error' => ['code' => 4, 'message' => 'slow']], 400)]);
        $this->go()->assertCreated();
        $this->assertSame('sending', $this->tick(0)->state);
        $this->meta();
        $this->assertSame('checking', $this->tick(4)->state);
        $this->meta(['/555' => ['status_code' => 'ERROR', 'status' => 'Error: bad codec']]);
        $p = $this->tick();
        $this->assertSame('failed', $p->state);
        $this->assertStringContainsString('bad codec', $p->word);
        $this->meta(['/12345' => fn () => Http::response(['error' => ['code' => 190]], 400)]);
        $this->go()->assertCreated();
        $this->assertStringContainsString('token', $this->tick(0)->word);
    }

    public function test_only_an_admin_posts_and_the_connection_is_checked(): void
    {
        $this->meta(['/12345' => ['name' => 'Packrs Nepal', 'instagram_business_account' => ['id' => '42', 'username' => 'packrs.np']]]);
        $this->putJson('/api/admin/connections/meta_posting', ['page_id' => '12345', 'access_token' => 'NEW'])->assertOk()->assertJsonPath('account', 'Packrs Nepal, and @packrs.np on Instagram');
        $this->assertSame('42', Link::named(MetaPosts::NAME)->setting('instagram_id'));
        Sanctum::actingAs($maker = User::factory()->create(['role' => UserRole::ContentCreator]));
        $this->video->update(['asked_by' => $maker->id]);
        $this->go()->assertStatus(403);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));
        Link::query()->where('name', MetaPosts::NAME)->delete();
        $this->go()->assertStatus(409);
    }
}
