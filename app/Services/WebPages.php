<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Http;

/**
 * Fetches public web pages whose addresses came from outside.
 *
 * Only http(s) on the usual ports, only to a public address, checked again at every
 * redirect and pinned for the request, so an address can't lead into our own network.
 * What a site's robots.txt closes stays unread.
 */
final class WebPages
{
    public const AGENT = 'ShopInfoReader/1.0';

    private const MOST_BYTES = 3_000_000;

    /** @var array<string, array<int, array{bool, string}>|false> */
    private array $rules = [];

    /** @param null|Closure(string):array<int,string> $resolve a name's IPv4 addresses; tests give their own */
    public function __construct(private readonly ?Closure $resolve = null) {}

    /** @return array{url:string, body:string, status:int, total:?int}|null null when it can't or mayn't be read */
    public function get(string $url): ?array
    {
        return $this->fetch($url, true);
    }

    private function fetch(string $url, bool $askRobots): ?array
    {
        for ($hop = 0; $hop < 4; $hop++) {
            $at = $this->target($url);
            if ($at === null || ($askRobots && ! $this->allowed($url, $at['origin']))) {
                return null;
            }
            try {
                $r = Http::withUserAgent(self::AGENT)->accept('text/html,application/json,text/plain')->connectTimeout(5)->timeout(12)
                    ->withOptions(['allow_redirects' => false, 'stream' => true, 'proxy' => '', 'curl' => [CURLOPT_RESOLVE => ["{$at['host']}:{$at['port']}:{$at['ip']}"], CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS]])->get($url);
                if ($r->redirect()) {
                    $url = self::join($url, $r->header('Location')) ?? '';
                    continue;
                }
                if (! $r->successful()) {
                    return ['url' => $url, 'body' => '', 'status' => $r->status(), 'total' => null];
                }
                $stream = $r->toPsrResponse()->getBody();
                $body = '';
                $until = microtime(true) + 12;
                while (! $stream->eof() && strlen($body) < self::MOST_BYTES && microtime(true) < $until) {
                    $body .= $stream->read(65536);
                }

                return ['url' => $url, 'body' => mb_scrub($body, 'UTF-8'), 'status' => $r->status(), 'total' => is_numeric($n = $r->header('X-WP-Total')) ? (int) $n : null];
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /** @return array{host:string, port:int, ip:string, origin:string}|null */
    private function target(string $url): ?array
    {
        $p = parse_url($url);
        $scheme = strtolower($p['scheme'] ?? '');
        $host = strtolower($p['host'] ?? '');
        $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($scheme, ['http', 'https'], true) || ! in_array($port, [80, 443], true) || isset($p['user']) || preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $host) !== 1) {
            return null;
        }
        $ips = $this->resolve ? ($this->resolve)($host) : (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                return null;
            }
        }

        return $ips === [] ? null : ['host' => $host, 'port' => $port, 'ip' => $ips[0], 'origin' => "{$scheme}://{$host}".(isset($p['port']) ? ":{$port}" : '')];
    }

    private function allowed(string $url, string $origin): bool
    {
        if (! array_key_exists($origin, $this->rules)) {
            $r = $this->fetch($origin.'/robots.txt', false);
            // No such file: open. A site that doesn't answer or fails: not now.
            $this->rules[$origin] = $r === null || $r['status'] >= 500 ? false : self::robots($r['body']);
        }
        if ($this->rules[$origin] === false) {
            return false;
        }
        $path = (parse_url($url, PHP_URL_PATH) ?: '/').(($q = parse_url($url, PHP_URL_QUERY)) ? "?{$q}" : '');
        $best = [-1, true];
        foreach ($this->rules[$origin] as [$allow, $rule]) {
            $like = '~^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($rule, '~')).'~';
            if (preg_match($like, $path) === 1 && (strlen($rule) > $best[0] || (strlen($rule) === $best[0] && $allow))) {
                $best = [strlen($rule), $allow];
            }
        }

        return $best[1];
    }

    /** The rules for everybody. @return array<int, array{bool, string}> */
    private static function robots(string $text): array
    {
        $rules = [];
        $mine = $naming = false;
        foreach (preg_split('/\R/', stripos($text, '<html') === false ? $text : '') as $line) {
            if (preg_match('/^\s*(user-agent|allow|disallow)\s*:\s*([^#]*)/i', $line, $m) !== 1) {
                continue;
            }
            $value = trim($m[2]);
            if (strtolower($m[1]) === 'user-agent') {
                $mine = ($naming && $mine) || $value === '*';
                $naming = true;
                continue;
            }
            $naming = false;
            if ($mine && $value !== '') {
                $rules[] = [strtolower($m[1]) === 'allow', $value];
            }
        }

        return $rules;
    }

    /** An address on a page, made whole. */
    public static function join(string $base, string $to): ?string
    {
        $to = trim(html_entity_decode($to));
        $b = parse_url($base);
        $origin = ($b['scheme'] ?? 'https').'://'.($b['host'] ?? '').(isset($b['port']) ? ":{$b['port']}" : '');

        return match (true) {
            $to === '' || $to[0] === '#' => null,
            preg_match('~^https?://~i', $to) === 1 => $to,
            str_starts_with($to, '//') => ($b['scheme'] ?? 'https').':'.$to,
            preg_match('~^[a-z][a-z0-9+.-]*:~i', $to) === 1 => null,
            $to[0] === '/' => $origin.$to,
            default => $origin.rtrim(preg_replace('~[^/]*$~', '', $b['path'] ?? '/'), '/').'/'.$to,
        };
    }
}
