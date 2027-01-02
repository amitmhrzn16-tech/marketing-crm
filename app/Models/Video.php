<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * One video somebody asked for.
 * (uploading ->) waiting -> making -> ready -> approved. "Change it" and "Try again" put it back to waiting.
 */
class Video extends Model
{
    public const KINDS = ['story', 'song', 'talking', 'packrs', 'trend'];

    /** The person's own video, with animation, captions and smooth changes put into it. */
    public const REDESIGN = 'redesign';

    public const LOOKS = ['blox', 'cartoon', 'clay', 'storybook', 'comic', 'cubes', 'tiles', 'real', 'pictures'];

    public const VOICES = ['letter', 'people', 'none'];

    /** The look and the voice of a redesign: what is in the video already. */
    public const OWN = 'own';

    public const LANGUAGES = ['ne', 'en', 'hi'];

    public const SECONDS = [15, 30, 45, 60, 90, 120, 180];

    /** As long as the script needs. The studio computer then says how long it became. */
    public const AS_NEEDED = 0;

    /** Colours and letters of the scenes in a redesign. */
    public const STYLES = ['auto', 'packrs', 'dark', 'light', 'stopper', 'marker', 'lime', 'blockframe', 'biennale', 'blue', 'poster', 'broadside', 'capsule', 'cartesian', 'warm', 'cobalt', 'coral', 'creative', 'daisy', 'forest'];

    public const COLOURS = ['yellow', 'green', 'blue', 'pink', 'white'];

    public const DESIGNS = ['mix', 'face', 'scene', 'split'];

    public const MOST_SECONDS = 180;

    /** What a check looks at, each from one to five. */
    public const SCORES = ['start', 'voice', 'pictures', 'story'];

    /** What the studio computer gives points for when it checks its own video, each from zero to ten. */
    public const REVIEWED = ['hook', 'pictures', 'match', 'story', 'voice', 'brand'];

    /** A studio computer that says nothing for this long has lost the job. */
    public const QUIET_MINUTES = 90;

    public const DISK = 'local';

    protected $guarded = ['id'];

    protected $hidden = ['path'];

    protected $casts = ['seconds' => 'integer', 'score' => 'array', 'review' => 'array', 'settings' => 'array', 'file' => 'array', 'covers' => 'array', 'heard_at' => 'datetime', 'made_at' => 'datetime', 'checked_at' => 'datetime'];

    /** What somebody may choose. A redesign has more than a film that is drawn from nothing. */
    public static function settingRules(string $kind): array
    {
        $always = ['settings' => ['nullable', 'array:style,mix,turn,caption,size,place,colour,music,extras,follow'],
            'settings.music' => [Rule::in(['auto', 'none', 'calm', 'bright', 'focus', 'wonder'])],
            'settings.caption' => [Rule::in(['word', 'box', 'plain', 'bar', 'none'])],
            'settings.extras' => ['boolean'],
            'settings.follow' => ['boolean']];

        return $kind !== self::REDESIGN ? $always : $always + [
            'settings.style' => [Rule::in(self::STYLES)],
            'settings.mix' => [Rule::in(['mix', 'both'])],
            'settings.turn' => [Rule::in(['slide', 'fade', 'zoom', 'cut'])],
            'settings.size' => [Rule::in(['small', 'normal', 'large'])],
            'settings.place' => [Rule::in(['low', 'mid', 'top'])],
            'settings.colour' => [Rule::in(self::COLOURS)],
        ];
    }

    /** Where the person's own video waits until the studio computer has made the new one. */
    public function sourcePath(): string
    {
        return "video-sources/{$this->id}.video";
    }

    public function coverPath(string $id): string
    {
        return "video-covers/{$this->id}-{$id}.jpg";
    }

    /** Removes every file of this video. */
    public function dropFiles(): void
    {
        Storage::disk(self::DISK)->delete(array_filter([$this->path, $this->partPath(), $this->sourcePath(), ...array_map(fn (array $c) => $this->coverPath($c['id']), $this->covers ?? [])]));
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(StudioTask::class)->orderByDesc('id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(VideoPost::class)->orderByDesc('id');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(VideoNote::class)->orderBy('round')->orderBy('at_seconds')->orderBy('id');
    }

    /** Where the pieces of an unfinished file are kept. */
    public function partPath(): string
    {
        return "videos/parts/{$this->id}.part";
    }
}
