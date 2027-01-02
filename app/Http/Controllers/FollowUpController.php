<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ContactStop;
use App\Models\FollowUp;
use App\Models\FollowUpSetting;
use App\Models\VendorActivity;
use App\Models\VendorCare;
use App\Models\VendorConsent;
use App\Models\VendorFigure;
use App\Services\FollowUps;
use App\Support\FollowUpPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Vendors > Follow-ups: who would be written and when, who agreed to it, and for admins the switch and what it costs. */
class FollowUpController extends Controller
{
    private const PAGE = 50;

    public function __construct(private readonly FollowUps $followUps) {}

    /** GET /follow-ups */
    public function index(Request $request): JsonResponse
    {
        $s = FollowUpSetting::row();
        $admin = $request->user()->role->value === 'admin';
        $money = $admin || VendorCare::row()->sales_see_cod;
        $all = $this->followUps->vendors($s);
        $show = (string) $request->query('show');
        $q = mb_strtolower(trim((string) $request->query('q')));
        $some = $all->when($show !== '', fn (Collection $x) => $x->filter(fn ($v) => $v['state'] === $show || $v['reason'] === $show))
            ->when($q !== '', fn (Collection $x) => $x->filter(fn ($v) => str_contains(mb_strtolower($v['name']), $q) || str_contains((string) $v['phone'], $q)))->values();
        $page = max(1, $request->integer('page', 1));

        return response()->json([
            'data' => $some->forPage($page, self::PAGE)->map(fn ($v) => $money ? $v : Arr::except($v, 'charges_ever'))->values(),
            'page' => $page, 'last_page' => max(1, (int) ceil($some->count() / self::PAGE)), 'total' => $some->count(),
            'counts' => ['' => $all->count()] + collect(['ready', 'ask', 'wait', 'rest', 'stop', 'number'])->mapWithKeys(fn ($k) => [$k => $all->where('state', $k)->count()])->all()
                + ['stopped' => $all->where('reason', 'stopped')->count(), 'falling' => $all->where('reason', 'falling')->count()],
            'mode' => $s->mode, 'problem' => $s->problem, 'ran_at' => $s->ran_at?->toIso8601String(),
            'how' => VendorConsent::HOW,
            'steps' => collect(FollowUpPlan::STEPS)->map(fn ($steps) => array_keys($steps)),
            'words' => (object) ($s->setup['words'] ?? []),
            'last' => $this->last($s->mode),
        ] + ($admin ? [
            'settings' => $s->only(['least_parcels', 'stopped_within', 'day_limit', 'month_limit', 'message_cost', 'plan_cost', 'staff_hour_cost', 'staff_minutes']),
            'accounting' => Arr::only((array) $s->setup, ['mode', 'problems', 'templates']),
            'costs' => $this->followUps->costs($s),
            'estimate' => $this->estimate($s, $all),
            'missing' => $this->missing($s),
        ] : []));
    }

    /** PATCH /admin/follow-ups */
    public function update(Request $request): JsonResponse
    {
        $s = FollowUpSetting::row();
        $data = $request->validate([
            'mode' => ['sometimes', Rule::in([FollowUpSetting::OFF, FollowUpSetting::PRACTICE, FollowUpSetting::LIVE])],
            'least_parcels' => ['sometimes', 'integer', 'between:1,1000'],
            'stopped_within' => ['sometimes', 'integer', 'between:30,1000'],
            'day_limit' => ['sometimes', 'integer', 'between:1,200'],
            'month_limit' => ['sometimes', 'nullable', 'integer', 'between:0,100000'],
            'message_cost' => ['sometimes', 'numeric', 'between:0.1,200'],
            'plan_cost' => ['sometimes', 'nullable', 'integer', 'between:0,1000000'],
            'staff_hour_cost' => ['sometimes', 'nullable', 'integer', 'between:0,10000'],
            'staff_minutes' => ['sometimes', 'nullable', 'integer', 'between:0,480'],
        ]);
        // Before anything is filled in, because it saves what it reads.
        if (($data['mode'] ?? FollowUpSetting::OFF) !== FollowUpSetting::OFF && $data['mode'] !== $s->mode) {
            $this->followUps->refresh($s, now: true);
        }
        $s->fill($data);
        if ($s->mode === FollowUpSetting::LIVE && $s->isDirty(['mode', 'month_limit'])) {
            $missing = $this->missing($s);
            abort_if($missing !== [], 422, implode(' ', $missing));
        }
        $s->save();

        return $this->index($request);
    }

    /** POST /follow-ups/agreed: a vendor said yes to these messages, and somebody notes when and how. */
    public function agreed(Request $request): JsonResponse
    {
        $d = $request->validate(['vendor' => ['required', 'string', 'max:255'], 'how' => ['required', Rule::in(VendorConsent::HOW)], 'agreed_on' => ['required', 'date_format:Y-m-d', 'after:-2 years', 'before_or_equal:'.FollowUps::today()->toDateString()]]);
        VendorConsent::updateOrCreate(['name_key' => VendorFigure::key($d['vendor'])], ['name' => $d['vendor'], 'how' => $d['how'], 'agreed_on' => $d['agreed_on'], 'noted_by' => $request->user()->id, 'stopped_at' => null]);

        return $this->index($request);
    }

    /** POST /follow-ups/stop: no more of these, whoever asked for it. */
    public function stop(Request $request): JsonResponse
    {
        $name = $request->validate(['vendor' => ['required', 'string', 'max:255']])['vendor'];
        $c = VendorConsent::firstOrNew(['name_key' => VendorFigure::key($name)], ['name' => $name, 'how' => 'phone', 'agreed_on' => FollowUps::today()->toDateString()]);
        $c->fill(['stopped_at' => now(), 'noted_by' => $request->user()->id])->save();
        // The Lead agent goes by numbers, and holds to the same stop.
        $phone = VendorActivity::where('name_key', $c->name_key)->value('phone');
        if ($phone !== null) {
            ContactStop::query()->firstOrCreate(['phone' => $phone], ['how' => 'Marked by a person on Follow-ups', 'user_id' => $request->user()->id, 'created_at' => now()]);
        }

        return $this->index($request);
    }

    /** @return list<string> what Live still needs */
    private function missing(FollowUpSetting $s): array
    {
        return array_values(array_filter([
            $s->month_limit === null ? 'Set the most to spend in a month first.' : null,
            FollowUp::query()->where('status', FollowUp::PRACTICE)->doesntExist() ? 'Let Practice write down at least one message first.' : null,
            $s->problem !== null && $s->setup === null ? $s->problem : null,
            ($s->setup['mode'] ?? null) !== 'live' ? 'Messages to vendors have to be on Live in accounting too.' : null,
            ...(array) ($s->setup['problems'] ?? []),
        ]));
    }

    /** What the first messages and whole rounds would cost: now, and if everybody on the list agreed. */
    private function estimate(FollowUpSetting $s, Collection $all): array
    {
        $of = fn (Collection $x) => ['vendors' => $x->count(), 'first' => round($x->count() * $s->message_cost, 2), 'most' => round($x->sum(fn ($v) => FollowUpPlan::most($v['reason'], $s->message_cost)), 2)];

        return ['agreed' => $of($all->whereIn('state', ['ready', 'wait'])), 'everybody' => $of($all->whereNotIn('state', ['stop', 'number']))];
    }

    private function last(string $mode): Collection
    {
        return FollowUp::query()->where('status', $mode === FollowUpSetting::LIVE ? '!=' : '=', FollowUp::PRACTICE)->latest('id')->limit(30)->get()
            ->map(fn (FollowUp $f) => $f->only(['name', 'reason', 'step', 'template', 'status', 'note', 'cost']) + ['at' => $f->created_at->toIso8601String(), 'came_back_on' => $f->came_back_on?->toDateString()]);
    }
}
