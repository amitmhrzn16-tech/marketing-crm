<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Enums\VendorState;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Lead;
use App\Models\User;
use App\Models\VendorDetail;
use App\Services\NewVendors;
use App\Services\SlackNotifier;
use App\Support\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A shop typed once, on its way to accounting and the DMS. Anybody in sales
 * asks; only an admin approves, sends back or tries again.
 */
class VendorController extends Controller
{
    private const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function __construct(private readonly NewVendors $vendors) {}

    /** GET /vendors: every client, those that wait for somebody first. */
    public function index(Request $request): JsonResponse
    {
        $show = (string) $request->query('show');
        $kw = trim((string) $request->query('q'));
        $needs = [VendorState::Person->value, VendorState::Waiting->value, VendorState::Back->value, VendorState::Incomplete->value];
        $page = Client::query()
            ->with(['creator:id,name', 'vendorApprover:id,name', 'details.typist:id,name', 'details.checker:id,name'])
            ->when($show === 'kyc', fn ($q) => $q->whereHas('details', fn ($d) => $d->kycOpen())
                ->orderBy(VendorDetail::select('kyc_due_on')->whereColumn('client_id', 'clients.id')))
            ->when($show === 'before', fn ($q) => $q->whereNull('vendor_state')->whereNull('added_from'))
            ->when($show === 'listed', fn ($q) => $q->where('added_from', 'dms'))
            ->when(! in_array($show, ['', 'before', 'listed', 'kyc'], true), fn ($q) => $q->where('vendor_state', $show))
            ->when($kw !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$kw}%")->orWhere('mobile', 'like', "%{$kw}%")
                ->orWhere('owner_first_name', 'like', "%{$kw}%")->orWhere('owner_last_name', 'like', "%{$kw}%")))
            ->orderByRaw('case when vendor_state in (?, ?, ?, ?) then 0 when vendor_state is null then 2 else 1 end', $needs)
            ->latest('id')->paginate(50);

        return response()->json($page->through(fn (Client $c) => $this->row($c)));
    }

    /** GET /vendors/path: the line on Today, from a lead to a vendor that can send parcels. */
    public function path(Request $request): JsonResponse
    {
        $admin = $this->isAdmin($request);
        $by = Client::query()->whereNotNull('vendor_state')->selectRaw('vendor_state, count(*) as n')->groupBy('vendor_state')->pluck('n', 'vendor_state');
        $at = fn (VendorState ...$s) => (int) collect($s)->sum(fn ($x) => $by[$x->value] ?? 0);
        $in = fn (string $where) => Client::query()->whereIn("vendor_steps->{$where}->state", ['made', 'linked'])->count();
        $open = [LeadStatus::New->value, LeadStatus::Contacted->value, LeadStatus::Qualified->value];

        return response()->json([
            'leads' => Lead::whereIn('status', $open)->count(),
            'said_yes' => Lead::where('status', LeadStatus::Qualified->value)->count(),
            'waiting' => $at(VendorState::Waiting),
            'incomplete' => $at(VendorState::Incomplete, VendorState::Back),
            'stopped' => $at(VendorState::Person, VendorState::Trying),
            'accounting' => $in('accounting'),
            'dms' => $in('dms'),
            'kyc' => VendorDetail::kycOpen()->count(),
            'kyc_late' => VendorDetail::kycOpen()->whereDate('kyc_due_on', '<', VendorDetail::today()->toDateString())->count(),
            // The number beside Vendors in the menu: each vendor once.
            'needs' => Client::where(fn ($q) => $q->whereIn('vendor_state', [VendorState::Person->value, VendorState::Trying->value,
                ...($admin ? [VendorState::Waiting->value] : [VendorState::Incomplete->value, VendorState::Back->value])])
                ->orWhereHas('details', fn ($d) => $d->kycNow($admin)))->count(),
            'before' => Client::whereNull('vendor_state')->whereNull('added_from')->count(),
        ]);
    }

    public function setup(Request $request): JsonResponse
    {
        return response()->json($this->vendors->setup($request->boolean('fresh') && $request->user()->role->value === 'admin'));
    }

    /** POST /vendors/check: is it there already? Changes nothing. */
    public function check(Request $request): JsonResponse
    {
        return response()->json($this->vendors->look($this->typed($request, false), $request->integer('id') ?: null));
    }

    public function show(Client $client): JsonResponse
    {
        return response()->json($this->row($client->load(['creator:id,name', 'vendorApprover:id,name', 'details.typist:id,name', 'details.checker:id,name']), auth()->user()));
    }

    /** POST /vendors: typed once, and it waits for an admin. */
    public function store(Request $request): JsonResponse
    {
        $lead = Lead::find($request->validate(['lead_id' => ['nullable', 'exists:leads,id']])['lead_id'] ?? null);
        $client = new Client($this->typed($request, true) + ['status' => 'New', 'created_by' => $request->user()->id,
            // Without the way to accounting's new vendors, a client is saved as it always was.
            'vendor_state' => $this->vendors->isOn() ? VendorState::Waiting : null]);
        $this->refuseMissing($client);
        $client->save();
        $this->keepPay($request, $client);
        $lead?->forceFill(['status' => LeadStatus::Converted, 'converted_at' => $lead->converted_at ?: now()])->save();
        $this->note($request, $client, 'created', ($client->isHeld() ? 'Asked for approval' : 'Added').($lead ? ", from lead #{$lead->id}" : ''));
        app(SlackNotifier::class)->notifyClient('client.created', $client);

        return $this->show($client)->setStatusCode(201);
    }

    /** PATCH /vendors/{client}: complete or correct it. Before the yes it goes (back) to waiting; after it, an admin tries again. */
    public function update(Request $request, Client $client): JsonResponse
    {
        $state = $client->vendor_state;
        abort_unless($state?->isOpen() || ($state === VendorState::Person && $this->isAdmin($request)), 409, 'This vendor can\'t be changed here now.');
        $client->fill($this->typed($request, true, $client));
        $this->refuseMissing($client);
        if ($state->isOpen()) {
            $client->fill(['vendor_state' => VendorState::Waiting, 'vendor_note' => null]);
        }
        $client->save();
        $this->keepPay($request, $client);
        $this->note($request, $client, 'vendor', $state->isOpen() ? 'Asked for approval' : 'Corrected');

        return $this->show($client);
    }

    public function approve(Request $request, Client $client): JsonResponse
    {
        abort_unless($client->vendor_state === VendorState::Waiting, 409, 'This vendor is not waiting for approval.');
        $this->vendors->approve($client, $request->user());
        $this->note($request, $client, 'vendor', 'Approved');

        return $this->show($client->refresh());
    }

    public function sendBack(Request $request, Client $client): JsonResponse
    {
        abort_unless($client->vendor_state === VendorState::Waiting, 409, 'This vendor is not waiting for approval.');
        $why = $request->validate(['why' => ['required', 'string', 'max:300']])['why'];
        $client->update(['vendor_state' => VendorState::Back, 'vendor_note' => $why]);
        $this->note($request, $client, 'vendor', "Sent back: {$why}");

        return $this->show($client);
    }

    public function again(Request $request, Client $client): JsonResponse
    {
        abort_unless(in_array($client->vendor_state, [VendorState::Person, VendorState::Practised], true), 409, 'There is nothing to try again here.');
        $this->vendors->again($client);
        $this->note($request, $client, 'vendor', 'Tried again');

        return $this->show($client->refresh());
    }

    /** COD days and bank. The bank only from somebody who sees the one that is there. */
    private function keepPay(Request $request, Client $client): void
    {
        $text = fn (int $max) => ['nullable', 'string', "max:{$max}"];
        $pay = $request->validate(['cod_days' => ['nullable', 'array', 'max:7'], 'cod_days.*' => ['in:'.implode(',', self::DAYS)], 'bank' => ['nullable', 'array'],
            'bank.name' => $text(100), 'bank.branch' => $text(100), 'bank.holder' => $text(100), 'bank.number' => $text(50)]);
        $new = [];
        if ($request->has('cod_days')) {
            $new['cod_days'] = array_values(array_intersect(self::DAYS, $pay['cod_days'] ?? [])) ?: null;
        }
        if ($request->has('bank') && (! $client->details?->bank || $client->details->isOpenTo($request->user()))) {
            $new['bank'] = array_filter($pay['bank'] ?? [], 'filled') ?: null;
        }
        if ($new !== []) {
            $client->details()->updateOrCreate([], $new);
            $client->unsetRelation('details');
        }
    }

    /** What a vendor's KYC and COD look like to $for. Without one, as in a list, no number and no name in it. */
    private function pay(Client $c, ?User $for): array
    {
        $d = $c->details;
        $open = $for !== null && ($d === null || $d->isOpenTo($for));

        return ['cod_days' => $d?->cod_days ?? [], 'has_bank' => (bool) $d?->bank, 'may_read' => $open, 'bank' => $open ? $d?->bank : null, 'kyc' => [
            'state' => $d?->kyc_state, 'due_on' => $d?->kyc_due_on?->toDateString(), 'days_left' => $d?->kycDaysLeft(), 'note' => $d?->kyc_note, 'sent' => $d?->kyc_sent,
            'by' => $d?->typist?->name, 'checked_by' => $d?->checker?->name, 'checked_at' => $d?->kyc_checked_at, 'has_document' => $d?->kyc_file !== null,
            'typed' => $open && $d?->kyc ? $d->kyc + ['pan' => $c->pan_number] : null]];
    }

    private function row(Client $c, ?User $for = null): array
    {
        return $c->only(['id', 'name', 'mobile', 'email', 'owner_first_name', 'owner_middle_name', 'owner_last_name', 'city', 'branch', 'address', 'other_phone', 'postal_code', 'business_type',
            'vendor_steps', 'vendor_note', 'vendor_approved_at', 'created_at', 'added_from']) + [
                'vendor_state' => $c->vendor_state?->value,
                'asked_by' => $c->creator?->name,
                'approved_by' => $c->vendorApprover?->name,
                'missing' => $c->vendor_state === null ? [] : array_values($this->vendors->missing($c)),
            ] + $this->pay($c, $for);
    }

    /** @return array<string, ?string> */
    private function typed(Request $request, bool $saving, ?Client $client = null): array
    {
        $unique = fn (string $field) => $saving ? [Rule::unique('clients', $field)->ignore($client?->id)] : [];

        return $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'mobile' => ['nullable', 'string', 'max:40', ...$unique('mobile'), function ($a, $value, $no) use ($saving, $client) {
                $same = $saving ? Client::where('phone_normalized', PhoneNormalizer::canonical($value) ?? '-')->when($client, fn ($q) => $q->whereKeyNot($client->id))->first() : null;
                if ($same) {
                    $no("This number is already here: {$same->name}.");
                }
            }],
            'email' => ['nullable', ...($saving ? ['email'] : []), 'max:160', ...$unique('email')],
            'owner_first_name' => ['nullable', 'string', 'max:80'],
            'owner_middle_name' => ['nullable', 'string', 'max:80'],
            'other_phone' => ['nullable', 'string', 'max:40'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'owner_last_name' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'branch' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'business_type' => ['nullable', 'string', 'max:120'],
        ], ['mobile.unique' => 'This number is already here.', 'email.unique' => 'This email is already here with another shop.']);
    }

    private function refuseMissing(Client $client): void
    {
        if (($missing = $this->vendors->missing($client)) !== []) {
            throw ValidationException::withMessages($missing);
        }
    }

    private function isAdmin(Request $request): bool
    {
        return $request->user()->role->value === 'admin';
    }

    private function note(Request $request, Client $client, string $type, string $what): void
    {
        ClientActivity::create(['client_id' => $client->id, 'user_id' => $request->user()->id, 'type' => $type, 'to_value' => $what, 'created_at' => now()]);
    }
}
