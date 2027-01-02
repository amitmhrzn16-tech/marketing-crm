<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AdCheckSetting;
use App\Models\Link;
use App\Services\MetaAds;
use App\Services\Refused;
use App\Support\AdCheck;
use App\Support\AdFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;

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

    /** GET /admin/ads/check?from=meta|file: wasted money, tired ads and what to fix first. Changes no ad. */
    public function check(Request $request): JsonResponse
    {
        $v = $request->validate(['from' => 'nullable|in:meta,file', 'fresh' => 'nullable|boolean']);
        $own = AdCheckSetting::row();
        $connected = Link::named('meta_ads')->secret('access_token') !== '';
        $from = $v['from'] ?? ($connected ? 'meta' : 'file');
        $about = ['connected' => $connected, 'from' => $from, 'file' => $own->file === null ? null : ['names' => $own->file['names'] ?? [], 'at' => $own->file_at, 'by' => $own->by?->name], 'aims' => AdCheck::AIMS, 'problem' => null, 'check' => null];
        try {
            $read = $from === 'meta' ? $this->ads->ads($request->boolean('fresh')) : $own->file;
        } catch (Refused $e) {
            return response()->json(['problem' => $e->getMessage()] + $about);
        }
        if ($read === null) {
            return response()->json($about);
        }

        return response()->json(['check' => AdCheck::of($read['ads'], $own->mostIn($read['currency']), $read['currency'])
            + collect($read)->only(['account', 'from', 'to', 'week_from', 'week_to', 'read_at'])->all() + ['most' => (object) $own->mostIn($read['currency'])]] + $about);
    }

    /** POST /admin/ads/check/file: one or two tables exported from Ads Manager. The sums are kept, the files aren't. */
    public function checkFile(Request $request): JsonResponse
    {
        $request->validate(['files' => 'required|array|min:1|max:2', 'files.*' => 'file|max:5120|extensions:csv,txt,xlsx'], ['files.*.extensions' => 'Only CSV and Excel files (.xlsx) can be read.', 'files.*.max' => 'A file can have 5 MB at most.', 'files.max' => 'Two files at most: 28 days and 7 days.']);
        $files = array_values($request->file('files'));
        try {
            $read = AdFile::read(array_map(self::cells(...), $files));
        } catch (Refused $e) {
            abort(422, $e->getMessage());
        }
        AdCheckSetting::row()->update(['file' => $read + ['names' => array_map(fn (UploadedFile $f) => mb_substr($f->getClientOriginalName(), 0, 120), $files)], 'file_at' => now(), 'file_by' => $request->user()->id]);

        return $this->check($request->merge(['from' => 'file']));
    }

    /** DELETE /admin/ads/check/file */
    public function dropFile(Request $request): JsonResponse
    {
        AdCheckSetting::row()->update(['file' => null, 'file_at' => null, 'file_by' => null]);

        return $this->check($request);
    }

    /** PATCH /admin/ads/check: the most to pay for one result. Empty: compare with the other ads. */
    public function checkSettings(Request $request): JsonResponse
    {
        $v = $request->validate(['currency' => 'required|string|size:3|alpha:ascii', 'aim' => 'required|in:'.implode(',', AdCheck::JUDGED), 'most' => 'nullable|numeric|min:0.01|max:1000000']);
        $own = AdCheckSetting::row();
        $most = $own->most ?? [];
        $most[strtoupper($v['currency'])][$v['aim']] = isset($v['most']) ? (float) $v['most'] : null;
        $own->update(['most' => $most]);

        return $this->check($request);
    }

    private static function cells(UploadedFile $file): array
    {
        if (strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
            return AdFile::csv((string) $file->get());
        }
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);

            return $reader->load($file->getRealPath())->getActiveSheet()->toArray(null, false, false, false);
        } catch (\Throwable) {
            throw new Refused('This Excel file can\'t be read. Export it again, as CSV.');
        }
    }
}
