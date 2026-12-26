<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\VendorState;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\VendorDetail;
use App\Services\NewVendors;
use App\Services\VendorKyc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** A vendor's KYC: sales type it, an admin checks it. Only an admin and who typed it or added the vendor see it. */
class VendorKycController extends Controller
{
    public function __construct(private readonly VendorKyc $kyc, private readonly NewVendors $vendors) {}

    /** POST /vendors/{client}/kyc: typed or corrected, so it waits for an admin's check. */
    public function store(Request $request, Client $client): JsonResponse
    {
        $d = $client->details;
        abort_if($d?->kyc_state && ! $d->isOpenTo($request->user()), 403, 'Somebody else typed this KYC. Only they or an admin can change it.');
        abort_if($d?->kyc_state === VendorDetail::CHECKED && $request->user()->role->value !== 'admin', 409, 'An admin has checked this KYC already.');
        abort_if($d?->kyc_sent !== null && $d->kyc_sent !== VendorState::Person->value, 409, 'This KYC has gone to accounting already. Change it in the DMS.');
        $typed = $request->validate(VendorKyc::rules($d?->kyc_file !== null), ['document.required' => 'Add a photo or PDF of the document.',
            'document.mimes' => 'A photo (JPG or PNG) or a PDF.', 'document.max' => 'The file is larger than 5 MB.', 'document.uploaded' => 'The file did not arrive. It may be larger than 5 MB.']);
        $this->kyc->save($client, $typed, $request->file('document'), $request->user());
        $this->note($request, $client, 'KYC typed');

        return $this->answer($client);
    }

    /** POST /admin/vendors/{client}/kyc/check: an admin compared it with the document. */
    public function check(Request $request, Client $client): JsonResponse
    {
        $d = $client->details;
        abort_unless($d?->kyc_state === VendorDetail::TO_CHECK || $d?->kyc_sent === VendorState::Person->value, 409, 'There is no KYC to check here.');
        $d->update(['kyc_state' => VendorDetail::CHECKED, 'kyc_note' => null, 'kyc_sent' => null, 'kyc_checked_by' => $request->user()->id, 'kyc_checked_at' => now()]);
        $client->update(['kyc_personal_complete' => true]);
        $this->note($request, $client, 'KYC checked');
        $this->vendors->sendKyc($client);

        return $this->answer($client);
    }

    public function sendBack(Request $request, Client $client): JsonResponse
    {
        abort_unless($client->details?->kyc_state === VendorDetail::TO_CHECK, 409, 'There is no KYC to check here.');
        $why = $request->validate(['why' => ['required', 'string', 'max:300']])['why'];
        $client->details->update(['kyc_state' => VendorDetail::BACK, 'kyc_note' => $why]);
        $this->note($request, $client, 'KYC sent back');

        return $this->answer($client);
    }

    public function document(Request $request, Client $client): Response
    {
        $d = $client->details;
        abort_unless($d?->kyc_file !== null, 404);
        abort_unless($d->isOpenTo($request->user()), 403);
        [$picture, $type] = $this->kyc->document($d);

        return response($picture, 200, ['Content-Type' => $type, 'Content-Disposition' => 'inline; filename="kyc"', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function answer(Client $client): JsonResponse
    {
        return app(VendorController::class)->show($client->refresh());
    }

    private function note(Request $request, Client $client, string $what): void
    {
        ClientActivity::create(['client_id' => $client->id, 'user_id' => $request->user()->id, 'type' => 'vendor', 'to_value' => $what, 'created_at' => now()]);
    }
}
