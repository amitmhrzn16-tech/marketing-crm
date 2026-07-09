<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\VisitOutcome;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientVisit;
use App\Models\VisitPhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Client visits: GPS-verified check-in/check-out with notes, outcome,
 * photos and next-follow-up scheduling. Every check-in/out is also logged
 * onto the client activity timeline.
 */
class ClientVisitController extends Controller
{
    /** The authenticated user's currently open visit, if any. */
    public function active(Request $request): JsonResponse
    {
        $visit = ClientVisit::with(['client:id,name,address,latitude,longitude', 'photos'])
            ->where('user_id', $request->user()->id)
            ->whereNull('checkout_at')
            ->latest('checkin_at')
            ->first();

        return response()->json(['visit' => $visit]);
    }

    public function checkin(Request $request, Client $client): JsonResponse
    {
        $data = $request->validate([
            'latitude'  => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy'  => 'nullable|numeric|min:0',
            'notes'     => 'nullable|string|max:4000',
        ]);

        $user = $request->user();

        $open = ClientVisit::where('user_id', $user->id)->whereNull('checkout_at')->first();
        abort_if((bool) $open, 409, 'You already have an open visit — check out first.');

        $distance = null;
        if ($client->latitude !== null && $client->longitude !== null) {
            $distance = ClientVisit::distanceMeters(
                (float) $data['latitude'], (float) $data['longitude'],
                (float) $client->latitude, (float) $client->longitude,
            );
        } else {
            // First verified visit pins the client on the map.
            $client->update([
                'latitude'       => $data['latitude'],
                'longitude'      => $data['longitude'],
                'geo_updated_at' => now(),
            ]);
        }

        $visit = ClientVisit::create([
            'client_id'              => $client->id,
            'user_id'                => $user->id,
            'duty_session_id'        => $user->openDutySession()?->id,
            'checkin_at'             => now(),
            'checkin_latitude'       => $data['latitude'],
            'checkin_longitude'      => $data['longitude'],
            'distance_from_client_m' => $distance,
            'notes'                  => $data['notes'] ?? null,
        ]);

        ClientActivity::create([
            'client_id'  => $client->id,
            'user_id'    => $user->id,
            'type'       => 'visit_checked_in',
            'to_value'   => 'Checked in on site',
            'meta'       => [
                'visit_id'   => $visit->id,
                'latitude'   => $data['latitude'],
                'longitude'  => $data['longitude'],
                'distance_m' => $distance,
            ],
            'created_at' => now(),
        ]);

        return response()->json($visit->load('client:id,name,address,latitude,longitude'), 201);
    }

    public function checkout(Request $request, ClientVisit $visit): JsonResponse
    {
        abort_if($visit->user_id !== $request->user()->id, 403, 'Not your visit.');
        abort_if($visit->checkout_at !== null, 409, 'Visit already checked out.');

        $data = $request->validate([
            'latitude'          => 'nullable|numeric|between:-90,90',
            'longitude'         => 'nullable|numeric|between:-180,180',
            'notes'             => 'nullable|string|max:4000',
            'outcome'           => ['required', new Enum(VisitOutcome::class)],
            'next_follow_up_at' => 'nullable|date|after_or_equal:today',
        ]);

        $visit->update([
            'checkout_at'        => now(),
            'checkout_latitude'  => $data['latitude'] ?? null,
            'checkout_longitude' => $data['longitude'] ?? null,
            'notes'              => $data['notes'] ?? $visit->notes,
            'outcome'            => $data['outcome'],
            'next_follow_up_at'  => $data['next_follow_up_at'] ?? null,
        ]);

        ClientActivity::create([
            'client_id'  => $visit->client_id,
            'user_id'    => $request->user()->id,
            'type'       => 'visit_checked_out',
            'to_value'   => $data['outcome'],
            'meta'       => [
                'visit_id'          => $visit->id,
                'duration_min'      => (int) $visit->checkin_at->diffInMinutes(now()),
                'next_follow_up_at' => $data['next_follow_up_at'] ?? null,
            ],
            'created_at' => now(),
        ]);

        return response()->json($visit->fresh()->load('client:id,name,address', 'photos'));
    }

    /** Visits for one client (client report timeline; admin + staff). */
    public function forClient(Request $request, Client $client): JsonResponse
    {
        $q = $client->visits()->with(['user:id,name,email', 'photos']);

        if ($from = $request->date('from')) $q->where('checkin_at', '>=', $from);
        if ($to   = $request->date('to'))   $q->where('checkin_at', '<=', $to->endOfDay());

        return response()->json($q->paginate(50));
    }

    /** The authenticated user's own visit history + stats. */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();

        $q = ClientVisit::with(['client:id,name,address', 'photos'])
            ->where('user_id', $user->id)
            ->latest('checkin_at');

        if ($from = $request->date('from')) $q->where('checkin_at', '>=', $from);
        if ($to   = $request->date('to'))   $q->where('checkin_at', '<=', $to->endOfDay());
        if ($outcome = $request->query('outcome')) {
            $outcome === 'open'
                ? $q->whereNull('checkout_at')
                : $q->where('outcome', $outcome);
        }

        return response()->json($q->paginate(50));
    }

    public function uploadPhoto(Request $request, ClientVisit $visit): JsonResponse
    {
        abort_if($visit->user_id !== $request->user()->id, 403, 'Not your visit.');

        $request->validate([
            'file' => 'required|file|image|max:10240', // 10 MB
        ]);

        $file = $request->file('file');
        $path = $file->store("visit-photos/{$visit->id}", 'public');

        $photo = VisitPhoto::create([
            'client_visit_id' => $visit->id,
            'user_id'         => $request->user()->id,
            'original_name'   => $file->getClientOriginalName(),
            'path'            => $path,
            'mime'            => $file->getMimeType(),
            'size_bytes'      => $file->getSize(),
        ]);

        ClientActivity::create([
            'client_id'  => $visit->client_id,
            'user_id'    => $request->user()->id,
            'type'       => 'visit_photo_added',
            'to_value'   => Str::limit($file->getClientOriginalName(), 80),
            'meta'       => ['visit_id' => $visit->id, 'photo_id' => $photo->id],
            'created_at' => now(),
        ]);

        return response()->json($photo, 201);
    }

    /**
     * Stream a visit photo. Served under /api like client attachments so it
     * works without the public/storage symlink (owner or admin only).
     */
    public function photo(Request $request, ClientVisit $visit, VisitPhoto $photo): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_if($photo->client_visit_id !== $visit->id, 404);
        abort_if(
            $visit->user_id !== $request->user()->id && $request->user()->role?->value !== 'admin',
            403,
            'You can only view photos from your own visits.'
        );

        $disk = Storage::disk('public');
        abort_unless($photo->path && $disk->exists($photo->path), 404);

        return $disk->response($photo->path, $photo->original_name, [
            'Content-Type' => $photo->mime ?: 'application/octet-stream',
        ]);
    }

    public function deletePhoto(Request $request, ClientVisit $visit, VisitPhoto $photo): JsonResponse
    {
        abort_if($photo->client_visit_id !== $visit->id, 404);
        abort_if(
            $visit->user_id !== $request->user()->id && $request->user()->role?->value !== 'admin',
            403,
            'You can only delete photos from your own visits.'
        );

        if ($photo->path) {
            Storage::disk('public')->delete($photo->path);
        }
        $photo->delete();

        return response()->json(['ok' => true]);
    }
}
