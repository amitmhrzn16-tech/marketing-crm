<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Systems;
use Illuminate\Database\Eloquent\Model;

/** One system's keys and settings, typed on Connections. The keys are kept locked and never leave the server. */
class Link extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['secrets'];

    protected $casts = ['secrets' => 'encrypted:array', 'settings' => 'array', 'on' => 'boolean', 'checked_at' => 'datetime'];

    public static function named(string $name): self
    {
        return self::query()->firstWhere('name', $name) ?? new self(['name' => $name, 'settings' => [], 'secrets' => []]);
    }

    public function secret(string $key): string
    {
        return trim((string) ($this->secrets[$key] ?? ''));
    }

    public function setting(string $key, mixed $or = null): mixed
    {
        return $this->settings[$key] ?? $or;
    }

    /**
     * What was typed here goes before what stands in the server's own settings.
     * Called for each request and each timed job, never while the settings are
     * being cached: that would write the keys into a plain file.
     */
    public static function useSaved(): void
    {
        try {
            $saved = self::query()->whereIn('name', array_keys(Systems::ALL))->get();
            foreach ($saved as $link) {
                foreach (Systems::ALL[$link->name]['fields'] as $key => $field) {
                    $value = trim((string) (($field['secret'] ?? false) ? $link->secret($key) : $link->setting($key)));
                    if ($value !== '') {
                        config(array_fill_keys($field['config'] ?? [], $value));
                    }
                }
            }
        } catch (\Throwable) {
            // Before the table is made, or with another APP_KEY: the server's own settings hold.
        }
    }
}
