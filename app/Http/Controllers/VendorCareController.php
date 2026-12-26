<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\VendorCare;
use App\Models\VendorFigure;
use App\Models\VendorProblem;
use App\Services\SupportNews;
use App\Services\VendorCareReader;
use App\Support\ProblemWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;

/** Every vendor's parcels, COD and the problems it mentioned. COD is for admins, unless they open it to sales. */
class VendorCareController extends Controller
{
    private const PAGE = 50;

    /** A vendor that sent nothing for this long has gone quiet. */
    private const QUIET_DAYS = 14;

    private const ASK_AGAIN_MINUTES = 10;

    /** GET /vendor-care */
    public function index(Request $request): JsonResponse
    {
        $care = VendorCare::row();
        $this->ask($care);
        $rows = $this->rows($this->seesCod($request, $care));
        $quiet = now()->subDays(self::QUIET_DAYS)->toDateString();
        $is = [
            'problems' => fn (array $r) => $r['problems'] !== [],
            'late' => fn (array $r) => ($r['figures']['late'] ?? 0) > 0,
            'cod' => fn (array $r) => ($r['figures']['cod_to_pay'] ?? 0) > 0,
            'quiet' => fn (array $r) => $r['figures'] !== null && ($r['figures']['last_parcel_on'] ?? '') < $quiet,
        ];
        $q = mb_strtolower(trim((string) $request->query('q')));
        $show = (string) $request->query('show');
        $some = $rows->when($q !== '', fn (Collection $all) => $all->filter(fn (array $r) => str_contains(mb_strtolower($r['name']), $q) || str_contains((string) $r['phone'], $q)))
            ->when(isset($is[$show]), fn (Collection $all) => $all->filter($is[$show]))
            ->sortBy([fn ($a, $b) => count($b['problems']) <=> count($a['problems']), fn ($a, $b) => ($b['figures']['late'] ?? 0) <=> ($a['figures']['late'] ?? 0),
                fn ($a, $b) => ($b['figures']['parcels'] ?? 0) <=> ($a['figures']['parcels'] ?? 0), fn ($a, $b) => strcasecmp($a['name'], $b['name'])])->values();
        $page = max(1, $request->integer('page', 1));

        return response()->json([
            'data' => $some->forPage($page, self::PAGE)->values(),
            'page' => $page, 'last_page' => max(1, (int) ceil($some->count() / self::PAGE)), 'total' => $some->count(),
            'counts' => ['' => $rows->count()] + collect($is)->map(fn ($f) => $rows->filter($f)->count())->all(),
            'totals' => $this->totals($rows),
            'state' => $this->state($care),
            'sees_cod' => $this->seesCod($request, $care),
            'kinds' => ProblemWords::KINDS,
            'can_tell_support' => SupportNews::isOn(),
        ]);
    }

    /** GET /vendor-care/{client}: one vendor, for its panel and its record. */
    public function show(Request $request, Client $client): JsonResponse
    {
        $care = VendorCare::row();
        $figure = VendorFigure::where('client_id', $client->id)->orderByDesc('parcels')->first();

        return response()->json([
            'on' => $care->figures_on || $care->chats_on,
            'figures' => $figure ? $this->figures($figure, $this->seesCod($request, $care)) : null,
            'problems' => $this->merge($this->open($client->id)["c{$client->id}"] ?? [], ...VendorFigure::where('client_id', $client->id)->pluck('name_key')
                ->push(VendorFigure::key($client->name))->unique()->map(fn ($k) => $this->open(null, $k)["n{$k}"] ?? [])->all()),
            'state' => $this->state($care),
            'kinds' => ProblemWords::KINDS,
        ]);
    }

    /** POST /vendor-care/settle: somebody dealt with it. The vendor is a client here, a name in the DMS, or both. */
    public function settle(Request $request): JsonResponse
    {
        $given = $request->validate(['kind' => ['required', 'in:'.implode(',', array_keys(ProblemWords::KINDS))], 'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'vendor' => ['nullable', 'required_without:client_id', 'string', 'max:255']]);
        $kind = $given['kind'];
        $client = isset($given['client_id']) ? Client::findOrFail($given['client_id']) : null;
        $names = $client ? VendorFigure::where('client_id', $client->id)->pluck('name_key')->push(VendorFigure::key($client->name)) : collect();
        $names->push(...(isset($given['vendor']) ? [VendorFigure::key($given['vendor'])] : []));
        $n = VendorProblem::where('kind', $kind)->whereNull('settled_at')->where(fn ($q) => $q->whereIn('name_key', $names)->when($client, fn ($q) => $q->orWhere('client_id', $client->id)))
            ->update(['settled_at' => now(), 'settled_by' => $request->user()->id]);
        if ($n > 0 && $client) {
            ClientActivity::create(['client_id' => $client->id, 'user_id' => $request->user()->id, 'type' => 'problem', 'to_value' => 'Settled: '.ProblemWords::KINDS[$kind], 'created_at' => now()]);
        }

        return $client ? $this->show($request, $client) : response()->json(['problems' => []]);
    }

    /** PATCH /admin/vendor-care: the switches. */
    public function update(Request $request, VendorCareReader $reader): JsonResponse
    {
        $care = VendorCare::row();
        $before = $care->only(['figures_on', 'chats_on']);
        $care->update($request->validate(['figures_on' => ['boolean'], 'chats_on' => ['boolean'], 'sales_see_cod' => ['boolean']]));
        // The first ask tells accounting to start reading, so it goes at once.
        if (($care->figures_on && ! $before['figures_on']) || ($care->chats_on && ! $before['chats_on'])) {
            $reader->figures($care);
        }

        return response()->json($this->state($care->refresh()));
    }

    /** Whoever opens the page has it asked for again, once their own answer is out: no waiting for the hourly check. */
    private function ask(VendorCare $care): void
    {
        if (($care->figures_on || $care->chats_on) && Cache::add('vendor-care-asked', true, now()->addMinutes(self::ASK_AGAIN_MINUTES))) {
            $done = false; // the app may outlive one answer
            app()->terminating(function () use (&$done) {
                if (! $done) {
                    $done = true;
                    app(VendorCareReader::class)->figures(VendorCare::row());
                }
            });
        }
    }

    private function seesCod(Request $request, VendorCare $care): bool
    {
        return $request->user()->role->value === 'admin' || $care->sales_see_cod;
    }

    /** @return Collection<int, array<string, mixed>> */
    private function rows(bool $cod): Collection
    {
        $open = $this->open();
        $figures = VendorFigure::with('client:id,name,mobile')->get();
        // Two DMS names may belong to one client: the problems go on the larger one, once.
        $first = $figures->whereNotNull('client_id')->sortByDesc('parcels')->unique('client_id')->pluck('id', 'client_id');
        $with = $figures->map(fn (VendorFigure $f) => [
            'client_id' => $f->client_id, 'name' => $f->name, 'phone' => $f->phone ?? $f->client?->mobile, 'figures' => $this->figures($f, $cod),
            'problems' => $this->merge($open["n{$f->name_key}"] ?? [], $f->client_id !== null && $first[$f->client_id] === $f->id ? ($open["c{$f->client_id}"] ?? []) : []),
        ]);
        // Clients without a parcel this month, and groups' vendors of whom nothing else is known.
        $known = $figures->pluck('name_key')->flip();
        $without = Client::query()->get(['id', 'name', 'mobile'])->reject(fn (Client $c) => $first->has($c->id))
            ->map(function (Client $c) use ($open, $known) {
                $key = VendorFigure::key($c->name);

                return ['client_id' => $c->id, 'name' => $c->name, 'phone' => $c->mobile, 'figures' => null, 'key' => $key,
                    'problems' => $this->merge($open["c{$c->id}"] ?? [], $known->has($key) ? [] : ($open["n{$key}"] ?? []))];
            })->filter(fn (array $r) => $r['problems'] !== []);
        $said = $known->keys()->concat($without->pluck('key'))->flip();
        $rest = collect($open)->filter(fn ($p, string $k) => $k[0] === 'n' && ! $said->has(substr($k, 1)))
            ->map(fn ($p, string $k) => ['client_id' => null, 'name' => mb_convert_case(substr($k, 1), MB_CASE_TITLE), 'phone' => null, 'figures' => null, 'problems' => $p]);

        return $with->concat($without->map(fn (array $r) => Arr::except($r, 'key')))->concat($rest)->values();
    }

    /** @return array<string, list<array{kind: string, times: int, last: string, parcels: list<string>}>> open problems by "c" and client id, or "n" and the vendor's name */
    private function open(?int $client = null, ?string $name = null): array
    {
        return VendorProblem::query()->whereNull('settled_at')->where('said_at', '>=', now()->subDays(VendorCareReader::DAYS_BACK))
            ->when($client, fn ($q) => $q->where('client_id', $client))->when($name !== null, fn ($q) => $q->where('name_key', $name))
            ->get()->groupBy(fn (VendorProblem $p) => $p->client_id !== null ? "c{$p->client_id}" : "n{$p->name_key}")
            ->map(fn ($all) => $this->merge($all->map(fn (VendorProblem $p) => ['kind' => $p->kind, 'times' => (int) $p->times, 'last' => $p->said_at->toIso8601String(), 'parcels' => $p->parcels ?? []])->all()))->all();
    }

    /** One line a kind, the newest first. */
    private function merge(array ...$lists): array
    {
        return collect($lists)->flatten(1)->groupBy('kind')->map(fn ($same) => [
            'kind' => $same[0]['kind'], 'times' => $same->sum('times'), 'last' => $same->max('last'),
            'parcels' => $same->pluck('parcels')->flatten()->unique()->take(5)->values()->all(),
        ])->sortByDesc('last')->values()->all();
    }

    private function figures(VendorFigure $f, bool $cod): array
    {
        return $f->only(['parcels', 'cancelled', 'on_the_way', 'late']) + ['last_parcel_on' => $f->last_parcel_on?->toDateString()] + ($cod ? [
            'cod_paid' => $f->cod_paid, 'cod_on_the_way' => $f->cod_on_the_way, 'cod_delivered' => $f->cod_delivered, 'charges_due' => $f->charges_due,
            'cod_to_pay' => round($f->cod_delivered - $f->charges_due, 2),
        ] : []);
    }

    private function totals(Collection $rows): array
    {
        $sum = fn (string $k) => $rows->sum(fn (array $r) => $r['figures'][$k] ?? 0);

        return ['parcels' => $sum('parcels'), 'on_the_way' => $sum('on_the_way'), 'late' => $rows->contains(fn ($r) => ($r['figures']['late'] ?? null) !== null) ? $sum('late') : null,
            // Only what is owed: a vendor who owes us charges doesn't make it less.
            'cod_to_pay' => round($rows->sum(fn (array $r) => max(0, $r['figures']['cod_to_pay'] ?? 0)), 2), 'cod_on_the_way' => round($sum('cod_on_the_way'), 2),
            'problems' => $rows->sum(fn (array $r) => count($r['problems']))];
    }

    private function state(VendorCare $care): array
    {
        return $care->only(['figures_on', 'chats_on', 'sales_see_cod', 'figures_problem', 'chats_problem']) + [
            'figures_from' => $care->figures_from?->toDateString(), 'figures_to' => $care->figures_to?->toDateString(),
            'figures_read_at' => $care->figures_read_at?->toIso8601String(), 'chats_read_at' => $care->chats_read_at?->toIso8601String(),
            'groups_read_at' => $care->groups_read_at?->toIso8601String(), 'groups_without_a_vendor' => $care->groups_without_a_vendor ?? [],
        ];
    }

    /** For the Connections page. */
    public function current(): JsonResponse
    {
        $care = VendorCare::row();
        $this->ask($care);

        return response()->json($this->state($care));
    }
}
