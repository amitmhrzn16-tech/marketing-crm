<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Link;
use App\Models\Video;
use App\Models\VideoPost;
use App\Support\Mp4;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Puts approved videos on one Facebook Page and the Instagram account linked to it.
 *
 * It must never post twice. The number Meta gives is kept before anything is
 * published, and when an answer gets lost, Meta is asked what happened first.
 */
class MetaPosts
{
    public const NAME = 'meta_posting';

    /** Facebook takes reels up to here. A longer one goes up as an ordinary video. */
    public const REEL_SECONDS = 90;

    /** A post this much too late, after the server stood still, isn't sent any more. */
    private const LATE_HOURS = 6;

    private const MISSES = 5;

    private const LOST = 'The answer from Meta got lost, so it may be online already. Look at your account before you post it again.';

    /** Which Page and which Instagram account does the token open? */
    public function account(string $token, string $page): array
    {
        $p = $this->ask($token, 'get', $page, ['fields' => 'name,instagram_business_account{id,username}']);
        $name = (string) ($p['name'] ?? '');
        $ig = (array) ($p['instagram_business_account'] ?? []);
        $user = (string) ($ig['username'] ?? '');

        return ['page_name' => $name, 'instagram_id' => (string) ($ig['id'] ?? ''), 'instagram_name' => $user,
            'account_name' => $name.($ig ? ', and @'.$user.' on Instagram' : '. No Instagram account is linked to this Page')];
    }

    /** Where a video can go, for the page. */
    public static function places(): array
    {
        $link = Link::named(self::NAME);

        return $link->secret('access_token') === '' ? [] : array_filter(['facebook' => (string) $link->setting('page_name') ?: 'Your Page',
            'instagram' => $link->setting('instagram_id') ? '@'.$link->setting('instagram_name') : null]);
    }

    /** One step for each post whose time has come. */
    public function postDue(int $most = 6): int
    {
        $n = 0;
        foreach (VideoPost::query()->whereIn('state', VideoPost::OPEN)->where('next_at', '<=', now())->orderBy('next_at')->limit($most)->get() as $p) {
            // Only one runner gets it. If that one dies, the post is looked at again after a quarter of an hour.
            $mine = VideoPost::query()->whereKey($p->id)->where('state', $p->state)->where('next_at', $p->getRawOriginal('next_at'))
                ->update(['next_at' => now()->addMinutes(15), 'state' => $p->state === 'waiting' ? 'sending' : $p->state]);
            if ($mine !== 1) {
                continue;
            }
            $n++;
            $p->refresh();
            try {
                $this->step($p);
            } catch (Later $e) {
                $p->misses + 1 >= self::MISSES ? $this->failed($p, $p->state === 'publishing' ? self::LOST : $e->getMessage())
                    : $p->update(['misses' => $p->misses + 1, 'next_at' => now()->addMinutes(3), 'word' => $e->getMessage()]);
            } catch (Refused $e) {
                $this->failed($p, $e->getMessage());
            } catch (\Throwable $e) {
                Log::error('video_posts.failed', ['post' => $p->id, 'error' => $e->getMessage()]);
                $this->failed($p, $p->state === 'publishing' ? self::LOST : 'Something went wrong on this site. Try again.');
            }
        }

        return $n;
    }

    private function step(VideoPost $p): void
    {
        $link = Link::named(self::NAME);
        if ($link->secret('access_token') === '' || (string) $link->setting('page_id') !== $p->page_id) {
            throw new Refused('This Page is not connected any more.');
        }
        $token = $this->pageToken($link);
        $ig = (string) $link->setting('instagram_id');
        if ($p->place === 'instagram' && $ig === '') {
            throw new Refused('No Instagram account is linked to the Page.');
        }
        if ($p->state === 'sending') {
            $file = $this->file($p);
            $p->place === 'instagram' ? $this->sendInstagram($p, $token, $ig, $file) : $this->sendFacebook($p, $token, $file);
        } elseif (! $p->remote_id) {
            throw new Refused(self::LOST);
        } else {
            $p->place === 'instagram' ? $this->followInstagram($p, $token, $ig) : $this->followFacebook($p, $token);
        }
    }

    /** The approved file, and nothing else. */
    private function file(VideoPost $p): string
    {
        $v = $p->video;
        $disk = Storage::disk(Video::DISK);
        if (! $v || $v->state !== 'approved' || $v->tries !== $p->version || ! $v->path || ! $disk->exists($v->path)) {
            throw new Refused('The video was changed or is not approved any more, so it was not posted.');
        }
        if ($p->due_at->lt(now()->subHours(self::LATE_HOURS))) {
            throw new Refused('Its time passed while this site could not post. Choose a new time.');
        }

        return $disk->path($v->path);
    }

    private function sendInstagram(VideoPost $p, string $token, string $ig, string $file): void
    {
        $made = $this->ask($token, 'post', "{$ig}/media", array_filter(['media_type' => 'REELS', 'upload_type' => 'resumable', 'caption' => (string) $p->caption, 'cover_url' => $this->coverUrl($p->video)]));
        $id = $this->number($made['id'] ?? null);
        $p->update(['remote_id' => $id, 'started_at' => now()]);
        $this->upload($token, 'ig-api-upload', $id, $file);
        $p->update(['state' => 'checking', 'misses' => 0, 'word' => null, 'next_at' => now()->addMinute()]);
    }

    private function followInstagram(VideoPost $p, string $token, string $ig): void
    {
        $is = $this->ask($token, 'get', $p->remote_id, ['fields' => 'status_code,status']);
        $code = (string) ($is['status_code'] ?? '');
        if ($code === 'PUBLISHED') {
            $this->posted($p, null);
        } elseif ($code === 'FINISHED') {
            $p->update(['state' => 'publishing']);
            $media = $this->number($this->ask($token, 'post', "{$ig}/media_publish", ['creation_id' => $p->remote_id])['id'] ?? null);
            $this->posted($p, $this->linkOf($token, $media, 'permalink', 'https://www.instagram.com/'));
        } elseif (in_array($code, ['ERROR', 'EXPIRED'], true)) {
            throw new Refused($code === 'EXPIRED' ? 'Instagram waited too long and dropped the video. Try again.' : 'Instagram could not use this video'.(($why = trim((string) ($is['status'] ?? ''))) !== '' ? ': '.mb_substr($why, 0, 200) : '.'));
        } else {
            $this->wait($p);
        }
    }

    private function sendFacebook(VideoPost $p, string $token, string $file): void
    {
        $v = $p->video;
        $cover = $v->cover ? Storage::disk(Video::DISK)->path($v->coverPath($v->cover)) : null;
        $cover = $cover && is_file($cover) ? $cover : null;
        if ((Mp4::seconds($file) ?? $v->seconds) > self::REEL_SECONDS) {
            // One call sends and publishes, so a lost answer is never tried again by itself.
            $p->update(['state' => 'publishing', 'started_at' => now()]);
            $form = $this->http($token)->timeout(280)->attach('source', fopen($file, 'rb'), 'video.mp4', ['Content-Type' => 'video/mp4']);
            if ($cover) {
                $form = $form->attach('thumb', fopen($cover, 'rb'), 'thumb.jpg', ['Content-Type' => 'image/jpeg']);
            }
            try {
                $id = $this->number($this->read(fn () => $form->post("{$p->page_id}/videos", ['description' => (string) $p->caption, 'title' => mb_substr($v->title, 0, 200)]))['id'] ?? null);
            } catch (Later) {
                throw new Refused(self::LOST);
            }
            $p->update(['remote_id' => $id]);
            $this->posted($p, "https://www.facebook.com/{$p->page_id}/videos/{$id}");

            return;
        }
        $id = $this->number($this->ask($token, 'post', "{$p->page_id}/video_reels", ['upload_phase' => 'start'])['video_id'] ?? null);
        $p->update(['remote_id' => $id, 'started_at' => now()]);
        $this->upload($token, 'video-upload', $id, $file);
        if ($cover) {
            try {
                $this->read(fn () => $this->http($token)->attach('source', fopen($cover, 'rb'), 'thumb.jpg', ['Content-Type' => 'image/jpeg'])->post("{$id}/thumbnails", ['is_preferred' => 'true']));
            } catch (Refused $e) {
                Log::info('video_posts.cover', ['post' => $p->id, 'said' => $e->getMessage()]); // the video goes out with a picture Facebook chooses
            }
        }
        $this->finishReel($p, $token);
    }

    private function finishReel(VideoPost $p, string $token): void
    {
        $p->update(['state' => 'publishing']);
        $this->ask($token, 'post', "{$p->page_id}/video_reels", ['video_id' => $p->remote_id, 'upload_phase' => 'finish', 'video_state' => 'PUBLISHED', 'description' => (string) $p->caption]);
        $p->update(['state' => 'checking', 'misses' => 0, 'word' => null, 'next_at' => now()->addMinute()]);
    }

    private function followFacebook(VideoPost $p, string $token): void
    {
        $is = (array) ($this->ask($token, 'get', $p->remote_id, ['fields' => 'status'])['status'] ?? []);
        $out = (array) ($is['publishing_phase'] ?? []);
        if (($out['publish_status'] ?? '') === 'published') {
            $this->posted($p, $this->linkOf($token, $p->remote_id, 'permalink_url', 'https://www.facebook.com/') ?? "https://www.facebook.com/reel/{$p->remote_id}");
        } elseif (in_array($is['video_status'] ?? '', ['error', 'expired', 'upload_failed'], true) || ($out['status'] ?? '') === 'error' || ($out['publish_status'] ?? '') === 'error') {
            $why = collect($is)->filter(fn ($x) => is_array($x))->map(fn ($x) => $x['error']['message'] ?? $x['errors'][0]['message'] ?? null)->filter()->first();
            throw new Refused('Facebook could not use this video'.(is_string($why) ? ': '.mb_substr($why, 0, 200) : '.'));
        } elseif ($p->state === 'publishing') {
            $this->finishReel($p, $token); // the same number again: Facebook can't make a second reel from it
        } else {
            $this->wait($p);
        }
    }

    private function wait(VideoPost $p): void
    {
        if ($p->started_at?->lt(now()->subHour())) {
            throw new Refused('Meta has worked on this video for an hour and is not ready. Look at your account before you try again.');
        }
        $p->update(['next_at' => now()->addMinute(), 'misses' => 0, 'word' => null]);
    }

    private function posted(VideoPost $p, ?string $link): void
    {
        $p->update(['state' => 'posted', 'posted_at' => now(), 'link' => $link, 'word' => null, 'misses' => 0]);
    }

    private function failed(VideoPost $p, string $word): void
    {
        $p->update(['state' => 'failed', 'word' => mb_substr($word, 0, 500)]);
    }

    /** A Page posts with its own token. A system user's or a person's token gives it; a Page token is it already. */
    private function pageToken(Link $link): string
    {
        $typed = $link->secret('access_token');

        return (string) ($this->ask($typed, 'get', (string) $link->setting('page_id'), ['fields' => 'access_token'])['access_token'] ?? $typed);
    }

    /** Instagram fetches the thumbnail itself, from a signed address that ends after two hours. */
    private function coverUrl(Video $v): ?string
    {
        $url = $v->cover ? url(URL::temporarySignedRoute('videos.cover', now()->addHours(2), ['video' => $v->id, 'cover' => $v->cover], absolute: false)) : '';

        return str_starts_with($url, 'https://') ? $url : null;
    }

    private function linkOf(string $token, string $id, string $field, string $site): ?string
    {
        try {
            $at = (string) ($this->ask($token, 'get', $id, ['fields' => $field])[$field] ?? '');
        } catch (Refused) {
            return null; // it is online, only its address is not known
        }
        $at = str_starts_with($at, '/') ? rtrim($site, '/').$at : $at;

        return str_starts_with($at, $site) ? mb_substr($at, 0, 500) : null;
    }

    private function upload(string $token, string $door, string $id, string $file): void
    {
        $c = config('services.'.self::NAME);
        $this->read(fn () => Http::withHeaders(['Authorization' => "OAuth {$token}", 'offset' => '0', 'file_size' => (string) filesize($file)])
            ->withoutRedirecting()->timeout(280)->connectTimeout(10)->withBody(Utils::streamFor(fopen($file, 'rb')), 'application/octet-stream')
            ->post(rtrim((string) $c['upload_url'], '/')."/{$door}/{$c['api_version']}/{$id}"));
    }

    private function number(mixed $id): string
    {
        return preg_match('/^\d{1,40}$/', (string) $id) ? (string) $id : throw new Refused('Meta gave an answer that can\'t be read.');
    }

    private function http(string $token): PendingRequest
    {
        $c = config('services.'.self::NAME);

        return Http::baseUrl(rtrim((string) $c['url'], '/').'/'.$c['api_version'])->withToken($token)->acceptJson()->withoutRedirecting()->timeout(40)->connectTimeout(10);
    }

    private function ask(string $token, string $how, string $path, array $with): array
    {
        return $this->read(fn () => $this->http($token)->asForm()->{$how}($path, $with));
    }

    /** @param callable(): Response $call */
    private function read(callable $call): array
    {
        try {
            $r = $call();
        } catch (ConnectionException) {
            throw new Later('Meta could not be reached. It is tried again in a few minutes.');
        }
        if ($r->successful() && $r->json('success') !== false) {
            return (array) $r->json();
        }
        $code = (int) $r->json('error.code');
        $why = trim((string) ($r->json('error.error_user_msg') ?? $r->json('error.message') ?? $r->json('debug_info.message')));
        throw match (true) {
            $code === 190 => new Refused('Meta refused the token. It may have run out: make a new one under Connections.'),
            in_array($code, [4, 17, 32, 613], true) => new Later('Meta asks us to wait a while. It is tried again in a few minutes.'),
            $code === 9 => new Refused('Meta\'s limit for posts in one day is reached. Try again tomorrow.'),
            $code === 10 || $code >= 200 && $code < 300 => new Refused('The token may not post here. Give it the Page, and the rights named under Connections.'),
            $r->serverError() || in_array($code, [1, 2], true) => new Later('Meta can\'t answer right now. It is tried again in a few minutes.'),
            default => new Refused('Meta said no'.($why !== '' ? ': '.mb_substr($why, 0, 250) : '.')),
        };
    }
}
