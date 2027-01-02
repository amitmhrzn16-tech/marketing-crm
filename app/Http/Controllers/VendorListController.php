<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\VendorActivity;
use App\Models\VendorCare;
use App\Models\VendorLink;
use App\Services\VendorCareReader;
use App\Services\VendorLister;
use App\Support\ShopName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Vendors in the DMS that aren't clients here, and the switch that lists them by themselves. Admins only. */
class VendorListController extends Controller
{
    /** Days since the last parcel that an admin can choose. */
    private const WITHIN = [30, 90, 180, 365, 3650];

    public function __construct(private readonly VendorLister $lister) {}

    /** GET /admin/vendor-list: who would be added and who needs a person. Changes nothing. */
    public function index(VendorCareReader $reader): JsonResponse
    {
        $care = VendorCare::row();
        $reader->askSoon($care);
        $plan = $this->lister->plan($care);
        $one = fn (VendorActivity $v) => $v->only(['name', 'phone', 'month', 'ever']) + ['last_parcel_on' => $v->last_parcel_on?->toDateString()];
        $listed = Client::query()->where('added_from', 'dms');

        return response()->json([
            'on' => $care->list_on, 'within' => $care->list_within, 'within_all' => self::WITHIN,
            'read_at' => $care->activity_read_at?->toIso8601String(), 'figures_on' => $care->figures_on,
            'problem' => $care->list_problem ?? $care->activity_problem, 'listed_at' => $care->listed_at?->toIso8601String(),
            'missing' => $plan['missing'], 'older' => $plan['older'],
            'add' => array_map($one, $plan['add']),
            'ask' => array_map(fn (array $a) => $one($a['vendor']) + ['why' => $a['why'], 'close' => $a['close']], $plan['ask']),
            'shared' => array_map(fn (array $s) => $one($s['vendor']) + ['with' => $s['with']], $plan['shared']),
            'listed' => (clone $listed)->count(),
            'latest' => $listed->latest('id')->limit(10)->get(['id', 'name', 'created_at']),
            'out' => VendorLink::query()->where('state', '!=', VendorLink::OWN)->whereNull('client_id')->orderBy('name')->pluck('name'),
        ]);
    }

    /** PATCH /admin/vendor-list: pause it, go on, or choose how recent a vendor has to be. */
    public function update(Request $request, VendorCareReader $reader): JsonResponse
    {
        $given = $request->validate(['on' => ['boolean'], 'within' => ['integer', Rule::in(self::WITHIN)]]);
        $care = VendorCare::row();
        // The first time goes through the list, so that somebody has seen who is added.
        abort_if(($given['on'] ?? false) && $care->listed_at === null, 409, 'Look at the list first and press Add them.');
        $care->update(array_filter(['list_on' => $given['on'] ?? null, 'list_within' => $given['within'] ?? null], fn ($v) => $v !== null));

        return $this->index($reader);
    }

    /** POST /admin/vendor-list: add those that were shown, and new ones by themselves from now on. */
    public function store(Request $request, VendorCareReader $reader): JsonResponse
    {
        $seen = (int) $request->validate(['count' => ['required', 'integer', 'min:0']])['count'];
        abort_if($this->lister->addAll(VendorCare::row(), $seen) < 0, 409, 'The list has changed since you opened it. Nobody was added. Look again.');

        return $this->index($reader);
    }

    /** POST /admin/vendor-list/settle: the same shop as a client here, a shop of its own, or none to list. */
    public function settle(Request $request, VendorCareReader $reader): JsonResponse
    {
        $given = $request->validate(['name' => ['required', 'string', 'max:255'], 'as' => ['required', Rule::in([VendorLink::SAME, VendorLink::OWN, VendorLink::OUT])],
            'client_id' => ['nullable', 'required_if:as,same', 'integer', 'exists:clients,id']]);
        $vendor = VendorActivity::query()->where('name_key', ShopName::key($given['name']))->firstOrFail();
        $this->lister->settle($vendor, $given['as'], $given['as'] === VendorLink::SAME ? Client::findOrFail($given['client_id']) : null, $request->user()->id);

        return $this->index($reader);
    }
}
