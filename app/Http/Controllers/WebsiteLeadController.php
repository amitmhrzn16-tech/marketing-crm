<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\LeadAgent\WebsiteLeads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /webhooks/leads/website: one pickup request, signed by the website over the exact body. */
class WebsiteLeadController extends Controller
{
    public function __invoke(Request $request, WebsiteLeads $leads): JsonResponse
    {
        $secret = trim((string) config('services.website.leads_secret'));
        abort_if($secret === '', 503, 'The website is not connected yet.');
        abort_unless(hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Packrs-Signature')), 401, 'Wrong signature.');

        $booking = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32'],
            'address' => ['required', 'string', 'max:500'],
            'business_registered' => ['nullable', 'boolean'],
            'business_type' => ['nullable', 'string', 'max:80'],
            'avg_volume' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'submitted_at' => ['nullable', 'date'],
        ]);

        return response()->json(['ok' => true] + $leads->take($booking));
    }
}
