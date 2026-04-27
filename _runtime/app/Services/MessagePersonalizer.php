<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Model;

/**
 * Substitutes named placeholders like `{{name}}`, `{{first_name}}`, `{{email}}`,
 * `{{business_type}}` etc. in message bodies/subjects.
 *
 * Lookup order per placeholder key:
 *   1. Explicit `$extra` map ({key => value}) — caller-supplied overrides win.
 *   2. Aliased fields (first_name, phone↔mobile).
 *   3. Recipient model attribute (via Eloquent `getAttribute`).
 *   4. Recipient relation chains for dotted keys (e.g. `{{owner.name}}`).
 *
 * Placeholders that resolve to `null` are left intact so reviewers can spot the
 * gap rather than silently sending a blank.
 *
 * Numeric WhatsApp template placeholders (`{{1}}`, `{{2}}`) are NOT touched —
 * those are handled by the WhatsApp template system itself.
 */
final class MessagePersonalizer
{
    public function render(?string $template, Model|array|null $recipient = null, array $extra = []): string
    {
        $template = (string) ($template ?? '');
        if ($template === '' || !str_contains($template, '{{')) {
            return $template;
        }

        $extraLower = [];
        foreach ($extra as $k => $v) {
            $extraLower[strtolower((string) $k)] = $v;
        }

        return preg_replace_callback(
            '/\{\{\s*([A-Za-z_][\w.]*)\s*\}\}/',
            function (array $m) use ($recipient, $extraLower) {
                $key = strtolower($m[1]);

                if (array_key_exists($key, $extraLower)) {
                    return $this->stringify($extraLower[$key]);
                }

                $val = $this->lookup($recipient, $key);
                return $val === null ? $m[0] : $this->stringify($val);
            },
            $template
        ) ?? $template;
    }

    private function lookup(Model|array|null $recipient, string $key): mixed
    {
        if ($recipient === null) return null;

        // Support dotted paths: e.g. {{owner.name}}, {{assignedUser.email}}
        if (str_contains($key, '.')) {
            $cur = $recipient;
            foreach (explode('.', $key) as $part) {
                $cur = $this->resolveOne($cur, $part);
                if ($cur === null) return null;
            }
            return is_scalar($cur) ? $cur : null;
        }

        // Aliases
        if ($key === 'first_name') {
            $name = (string) ($this->resolveOne($recipient, 'name') ?? '');
            return $name === '' ? null : (explode(' ', trim($name))[0] ?: null);
        }
        if ($key === 'last_name') {
            $name = (string) ($this->resolveOne($recipient, 'name') ?? '');
            $parts = preg_split('/\s+/', trim($name)) ?: [];
            return count($parts) > 1 ? array_pop($parts) : null;
        }
        if ($key === 'phone') {
            return $this->resolveOne($recipient, 'phone')
                ?? $this->resolveOne($recipient, 'mobile');
        }
        if ($key === 'mobile') {
            return $this->resolveOne($recipient, 'mobile')
                ?? $this->resolveOne($recipient, 'phone');
        }

        return $this->resolveOne($recipient, $key);
    }

    private function resolveOne(mixed $cur, string $key): mixed
    {
        if ($cur instanceof Model) {
            $val = $cur->getAttribute($key);
            return $this->normalize($val);
        }
        if (is_array($cur)) {
            return $this->normalize($cur[$key] ?? null);
        }
        if (is_object($cur)) {
            return $this->normalize($cur->{$key} ?? null);
        }
        return null;
    }

    private function normalize(mixed $v): mixed
    {
        if ($v instanceof \BackedEnum) return $v->value;
        if ($v instanceof \UnitEnum)   return $v->name;
        if ($v instanceof \DateTimeInterface) return $v->format('Y-m-d');
        if (is_scalar($v) || $v === null) return $v;
        return null;
    }

    private function stringify(mixed $v): string
    {
        if ($v === null)               return '';
        if (is_bool($v))               return $v ? 'yes' : 'no';
        if (is_scalar($v))             return (string) $v;
        if ($v instanceof \BackedEnum) return (string) $v->value;
        if ($v instanceof \UnitEnum)   return $v->name;
        if ($v instanceof \DateTimeInterface) return $v->format('Y-m-d');
        return '';
    }

    /**
     * Resolve a recipient {kind, id} pair into the actual Lead/Client model.
     * Used by controllers that work from a flat recipient array.
     */
    public function resolveRecipient(string $kind, int|string $id): ?Model
    {
        return match ($kind) {
            'lead'   => Lead::find($id),
            'client' => Client::find($id),
            default  => null,
        };
    }

    /**
     * Convert HTML to plain text. Used for SMS / WhatsApp where markup is sent
     * literally to the recipient. `<br>` and block tags become line breaks.
     */
    public function toPlainText(?string $html): string
    {
        $html = (string) ($html ?? '');
        if ($html === '') return '';

        // Block-level tags → line breaks before stripping.
        $html = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $html) ?? $html;
        $html = preg_replace('/<\/(p|div|section|article|h[1-6]|li|tr|blockquote)>/i', "\n", $html) ?? $html;

        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\r\n?/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
        return trim($text);
    }
}
