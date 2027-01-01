<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\VendorActivity;
use App\Models\VendorCare;
use App\Services\VendorCareReader;
use App\Support\VendorTrend;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Vendors that stopped sending, and those that send less than before. What they paid is for whoever sees the COD. */
class VendorActivityController extends Controller
{
    private const PAGE = 50;

    /** days without a parcel: [from, up to] */
    private const SINCE = ['3' => [0, 90], '6' => [90, 180], '12' => [180, 365], 'more' => [365, PHP_INT_MAX]];

    /** GET /vendor-activity */
    public function index(Request $request, VendorCareReader $reader): JsonResponse
    {
        $care = VendorCare::row();
        $reader->askSoon($care);
        $rows = $this->rows($request, $care);
        $some = $this->picked($request, $rows);
        $page = max(1, $request->integer('page', 1));

        return response()->json([
            'data' => $some->forPage($page, self::PAGE)->values(),
            'page' => $page, 'last_page' => max(1, (int) ceil($some->count() / self::PAGE)), 'total' => $some->count(),
        ] + $this->summary($rows, $care));
    }

    /** GET /vendor-activity/summary: for Today and the dashboard */
    public function short(Request $request, VendorCareReader $reader): JsonResponse
    {
        $care = VendorCare::row();
        $reader->askSoon($care);
        $rows = $this->rows($request, $care);
        $top = fn (string $group) => $rows->where('group', $group)->sortByDesc($group === 'falling' ? fn ($r) => $r['before'] - $r['month'] : 'ever')->take(4)->values();

        return response()->json($this->summary($rows, $care) + ['stopped' => $top('stopped'), 'falling' => $top('falling')]);
    }

    /** GET /vendor-activity/download: the list as it is shown, for a sheet */
    public function download(Request $request): StreamedResponse
    {
        $care = VendorCare::row();
        $money = $this->seesMoney($request, $care);
        $some = $this->picked($request, $this->rows($request, $care));
        // A name that begins like a formula must not run in the sheet it is opened in.
        $safe = fn (mixed $v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'{$v}" : $v;

        return response()->streamDownload(function () use ($some, $money, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Vendor', 'Phone', 'Group', 'Last parcel', 'Days without a parcel', 'Last 7 days', 'Last 30 days', '30 days before', 'Change %', 'Parcels ever', ...($money ? ['Delivery charges ever'] : [])], escape: '');
            foreach ($some as $r) {
                fputcsv($out, array_map($safe, [$r['name'], $r['phone'], VendorTrend::GROUPS[$r['group']], $r['last_parcel_on'], $r['days'], $r['week'], $r['month'], $r['before'], $r['change'], $r['ever'], ...($money ? [$r['charges_ever']] : [])]), escape: '');
            }
            fclose($out);
        }, 'vendors-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    /** PATCH /admin/vendor-activity: when a vendor counts as stopped, low or falling */
    public function update(Request $request): JsonResponse
    {
        VendorCare::row()->update($request->validate(['stopped_after' => ['integer', 'between:7,365'], 'low_under' => ['integer', 'between:1,500'], 'falling_by' => ['integer', 'between:10,90']]));

        return $this->index($request, app(VendorCareReader::class));
    }

    /** @return Collection<int, array<string, mixed>> */
    private function rows(Request $request, VendorCare $care): Collection
    {
        $trend = VendorTrend::of($care);
        $money = $this->seesMoney($request, $care);

        return VendorActivity::with('client:id,name,mobile')->get()->map(fn (VendorActivity $v) => [
            'client_id' => $v->client_id, 'name' => $v->name, 'phone' => $v->phone ?? $v->client?->mobile, 'last_parcel_on' => $v->last_parcel_on?->toDateString(),
        ] + $v->only(['week', 'month', 'before', 'ever']) + $trend->read($v) + ($money ? ['charges_ever' => $v->charges_ever] : []));
    }

    private function picked(Request $request, Collection $rows): Collection
    {
        $show = (string) $request->query('show');
        $q = mb_strtolower(trim((string) $request->query('q')));
        $since = self::SINCE[(string) $request->query('since')] ?? null;
        $order = match ((string) $request->query('order')) {
            'longest' => [['days', 'desc'], ['ever', 'desc']],
            'recent' => [['days', 'asc'], ['ever', 'desc']],
            'name' => [['name', 'asc']],
            default => match ($show) {
                // The most parcels lost first, whether they stopped or fell.
                'falling', 'slow' => [fn ($a, $b) => ($b['before'] - $b['month']) <=> ($a['before'] - $a['month'])],
                'growing' => [fn ($a, $b) => ($b['month'] - $b['before']) <=> ($a['month'] - $a['before'])],
                'low', 'steady', 'new' => [['month', 'desc'], ['ever', 'desc']],
                default => [['ever', 'desc'], ['name', 'asc']],
            },
        };

        return $rows->when(isset(VendorTrend::GROUPS[$show]), fn ($all) => $all->where('group', $show))->when($show === 'slow', fn ($all) => $all->where('slow_week', true))
            ->when($since && $show === 'stopped', fn ($all) => $all->filter(fn ($r) => $r['days'] >= $since[0] && $r['days'] < $since[1]))
            ->when($q !== '', fn ($all) => $all->filter(fn ($r) => str_contains(mb_strtolower($r['name']), $q) || str_contains((string) $r['phone'], $q)))
            ->sortBy($order)->values();
    }

    private function summary(Collection $rows, VendorCare $care): array
    {
        $now = $rows->sum('month');
        $before = $rows->sum('before');

        return [
            'counts' => ['' => $rows->count(), 'slow' => $rows->where('slow_week', true)->count()] + collect(VendorTrend::GROUPS)->map(fn ($w, $g) => $rows->where('group', $g)->count())->all(),
            'since' => collect(self::SINCE)->map(fn ($s) => $rows->where('group', 'stopped')->filter(fn ($r) => $r['days'] >= $s[0] && $r['days'] < $s[1])->count())->all(),
            // A holiday lowers everybody. Beside this, one vendor's fall says more.
            'all' => ['month' => $now, 'before' => $before, 'week' => $rows->sum('week'), 'change' => $before > 0 ? (int) round(($now - $before) / $before * 100) : null],
            'limits' => Arr::only($care->toArray(), ['stopped_after', 'low_under', 'falling_by']),
            'state' => ['on' => $care->figures_on, 'to' => $care->activity_to?->toDateString(), 'read_at' => $care->activity_read_at?->toIso8601String(), 'problem' => $care->activity_problem],
        ];
    }

    private function seesMoney(Request $request, VendorCare $care): bool
    {
        return $request->user()->role->value === 'admin' || $care->sales_see_cod;
    }
}
