<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ParcelFinder;
use App\Services\Refused;
use App\Services\SupportNews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Parcel search on Today, and a word to the support team about anything. */
class ParcelController extends Controller
{
    /** POST /parcels/find */
    public function find(Request $request, ParcelFinder $finder): JsonResponse
    {
        $phone = $request->validate(['phone' => ['required', 'string', 'max:30']])['phone'];
        try {
            return response()->json($finder->find($phone) + ['can_tell_support' => SupportNews::isOn()])->header('Cache-Control', 'no-store, private');
        } catch (Refused $e) {
            abort(422, $e->getMessage());
        }
    }

    /** POST /support/notes */
    public function tell(Request $request, SupportNews $news): JsonResponse
    {
        abort_unless(SupportNews::isOn(), 409, 'The support system isn\'t connected yet. An admin does that under Connections.');
        $given = $request->validate(['title' => ['required', 'string', 'max:200'], 'body' => ['nullable', 'string', 'max:1900'], 'urgent' => ['sometimes', 'boolean'],
            'about' => ['nullable', 'array'], 'about.type' => ['required_with:about', 'in:lead,vendor,parcel'], 'about.id' => ['nullable', 'integer'],
            'about.name' => ['nullable', 'string', 'max:200'], 'about.phone' => ['nullable', 'string', 'max:40'], 'about.parcel' => ['nullable', 'string', 'max:40']]);
        $news->note($request->user(), $given['title'], $given['body'] ?? null, $request->boolean('urgent'), $given['about'] ?? null);

        return response()->json(['ok' => true], 201);
    }
}
