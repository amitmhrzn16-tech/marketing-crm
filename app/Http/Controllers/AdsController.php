<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Link;
use App\Services\MetaAds;
use App\Services\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** The page Ads: Meta campaigns, and what may be changed from here. */
class AdsController extends Controller
{
    public function __construct(private readonly MetaAds $ads) {}

    /** GET /admin/ads */
    public function index(Request $request): JsonResponse
    {
        $link = Link::named('meta_ads');
        if ($link->secret('access_token') === '') {
            return response()->json(['connected' => false]);
        }
        $view = ['connected' => true, 'settings' => ['may_change' => (bool) $link->setting('may_change', false), 'most_daily' => $link->setting('most_daily')], 'problem' => null];
        try {
            return response()->json($view + $this->ads->overview($request->boolean('fresh')));
        } catch (Refused $e) {
            return response()->json(['problem' => $e->getMessage(), 'account' => null, 'campaigns' => []] + $view);
        }
    }

    /** PATCH /admin/ads/settings */
    public function settings(Request $request): JsonResponse
    {
        $given = $request->validate(['may_change' => ['sometimes', 'boolean'], 'most_daily' => ['sometimes', 'numeric', 'min:1', 'max:1000000']]);
        $link = Link::named('meta_ads');
        abort_unless($link->exists, 409, 'Connect Meta ads first.');
        $settings = $given + ($link->settings ?? []);
        abort_if(($settings['may_change'] ?? false) && ! isset($settings['most_daily']), 422, 'Set the most a campaign may spend in a day first.');
        $link->update(['settings' => $settings, 'changed_by' => $request->user()->id]);

        return $this->index($request);
    }

    /** PATCH /admin/ads/{id}: a campaign or an ad set. */
    public function change(Request $request, string $id): JsonResponse
    {
        $given = $request->validate(['on' => ['required_without:daily', 'boolean'], 'daily' => ['required_without:on', 'numeric', 'min:0.5']]);
        try {
            $this->ads->change($id, isset($given['on']) ? $request->boolean('on') : null, isset($given['daily']) ? (float) $given['daily'] : null);
        } catch (Refused $e) {
            abort(422, $e->getMessage());
        }
        Log::info('meta_ads.changed', ['id' => $id, 'by' => $request->user()->id] + $given);

        return $this->index($request);
    }
}
