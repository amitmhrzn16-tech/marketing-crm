<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Enums\ParcelSyncMode;
use App\Enums\VendorState;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadAttachment;
use App\Models\LeadComment;
use App\Services\LogisticsService;
use App\Services\NewVendors;
use App\Services\SlackNotifier;
use App\Services\WhatsAppService;
use App\Services\LeadBin;
use App\Services\LeadFit;
use App\Services\ScraperService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use App\Services\LeadSites;
use App\Support\PhoneNormalizer;
use App\Support\VendorMatch;

class LeadController extends Controller
{
    /** The leads the filters on the page leave. */
    private function chosen(Request $request, VendorMatch $vendors): \Illuminate\Database\Eloquent\Builder
    {
        $known = $request->string('vendors')->toString();

        return Lead::query()
            ->when($known === 'hide', fn ($q) => $q->whereIntegerNotInRaw('id', $vendors->leadIds()))
            ->when($known === 'only', fn ($q) => $q->whereIntegerInRaw('id', $vendors->leadIds()))
            ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
            ->when($request->string('source')->toString(), fn ($q, $s) => $q->where('source', $s))
            ->when($request->integer('created_by'),        fn ($q, $u) => $q->where('created_by', $u))
            ->when($request->string('date_from')->toString(), fn ($q, $s) => $q->whereDate('created_at', '>=', $s))
            ->when($request->string('date_to')->toString(),   fn ($q, $s) => $q->whereDate('created_at', '<=', $s))
            ->when($request->string('q')->toString(), fn ($q, $s) =>
                $q->where(fn ($x) => $x->where('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('source_handle', 'like', "%{$s}%")
                    ->orWhere('city', 'like', "%{$s}%")
                    ->orWhere('country', 'like', "%{$s}%"))
            );
    }

    /** GET /leads/ids: every lead the filters leave, to choose them all at once. */
    public function ids(Request $request): JsonResponse
    {
        return response()->json(['ids' => $this->chosen($request, new VendorMatch)->where('status', '!=', LeadStatus::Converted->value)->orderBy('id')->limit(5000)->pluck('id')]);
    }

    /** POST /leads/delete: an admin only. `count` is what the person was shown. */
    public function deleteMany(Request $request, LeadBin $bin): JsonResponse
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:5000', 'ids.*' => 'integer|distinct', 'count' => 'required|integer']);
        abort_if(count($data['ids']) !== (int) $data['count'], 422, 'The number of leads changed. Nothing was deleted.');
        try {
            return response()->json(['deleted' => $bin->delete($data['ids'], $request->user()->id)]);
        } catch (\RuntimeException $e) {
            abort(409, $e->getMessage());
        }
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(1000, (int) $request->query('per_page', 25)));

        $vendors = new VendorMatch;

        $leads = $this->chosen($request, $vendors)
            ->when($request->string('sort')->toString() === 'fit', fn ($q) => $q->orderByRaw('fit_score is null')->orderByDesc('fit_score'))
            ->with(['owner:id,name,avatar_url', 'creator:id,name,avatar_url'])
            ->latest()
            ->paginate($perPage);
        $leads->getCollection()->each(fn (Lead $l) => $l->setAttribute('vendor', $l->status === LeadStatus::Converted ? null : $vendors->ofLead($l)));

        return response()->json($leads);
    }

    public function show(Lead $lead): JsonResponse
    {
        $lead->load(['owner:id,name,avatar_url', 'creator:id,name,avatar_url']);
        return response()->json([
            'lead'           => $lead,
            'profit_margin'  => $lead->profit_margin,
            'retention_ratio'=> $lead->retention_ratio,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'   => 'required|string|max:255',
            'email'  => 'nullable|email|unique:leads,email',
            'phone'  => 'nullable|string|max:32|unique:leads,phone',
            'source' => 'nullable|string|max:64',
            'notes'  => 'nullable|string',
        ]);

        $lead = Lead::create([
            ...$data,
            'status'     => LeadStatus::New,
            'created_by' => $request->user()?->id,
        ]);

        LeadActivity::create([
            'lead_id'    => $lead->id,
            'user_id'    => $request->user()?->id,
            'type'       => 'created',
            'to_value'   => $lead->name,
            'created_at' => now(),
        ]);

        app(SlackNotifier::class)->notifyLead('lead.created', $lead);

        return response()->json($lead->load('creator:id,name,avatar_url'), 201);
    }

    public function update(Request $request, Lead $lead): JsonResponse
    {
        $data = $request->validate([
            'name'             => 'sometimes|string|max:255',
            'email'            => 'sometimes|nullable|email|unique:leads,email,' . $lead->id,
            'phone'            => 'sometimes|nullable|string|max:32|unique:leads,phone,' . $lead->id,
            'status'           => ['sometimes', 'string', new \Illuminate\Validation\Rules\Enum(LeadStatus::class)],
            'assigned_to'      => 'sometimes|nullable|exists:users,id',
            'parcel_sync_mode' => ['sometimes', 'string', new \Illuminate\Validation\Rules\Enum(ParcelSyncMode::class)],
            'total_parcels'    => 'sometimes|integer|min:0',
            'revenue_earned'   => 'sometimes|numeric|min:0',
            'retention_cost'   => 'sometimes|numeric|min:0',
            'logistics_external_id' => 'sometimes|nullable|string|max:128',
            'notes'            => 'sometimes|nullable|string',
        ]);

        // Capture before-values for fields we want to log changes on.
        $tracked  = ['status', 'assigned_to', 'parcel_sync_mode'];
        $original = $lead->only($tracked);

        $lead->update($data);
        $lead->refresh();

        foreach ($tracked as $field) {
            if (!array_key_exists($field, $data)) continue;
            $before = $original[$field] ?? null;
            $after  = $lead->getAttribute($field);
            $b = is_object($before) ? ($before->value ?? (string) $before) : (string) $before;
            $a = is_object($after)  ? ($after->value  ?? (string) $after)  : (string) $after;
            if ($b === $a) continue;

            LeadActivity::create([
                'lead_id'    => $lead->id,
                'user_id'    => $request->user()?->id,
                'type'       => match ($field) {
                    'status'           => 'status_changed',
                    'assigned_to'      => 'assigned',
                    'parcel_sync_mode' => 'parcel_mode_changed',
                    default            => 'edited',
                },
                'field'      => $field,
                'from_value' => $b,
                'to_value'   => $a,
                'created_at' => now(),
            ]);
        }

        return response()->json($lead->fresh(['owner:id,name,avatar_url']));
    }

    public function syncParcels(Lead $lead): JsonResponse
    {
        $result = LogisticsService::fromConfig()->sync($lead);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    /**
     * Promote a lead to a client. Tries to dedup against an existing client
     * by email or phone — if found, returns that client with a 200 + flag
     * so the UI can deep-link to it. Otherwise creates a new clients row,
     * marks the lead as converted, and returns 201.
     *
     * Uses unique placeholders for missing email/phone so the clients table's
     * unique constraints don't collide; the user can edit them on the client
     * page afterwards.
     */
    public function convertToClient(Request $request, Lead $lead): JsonResponse
    {
        // Compute the values we'd write so we can dedup against them too —
        // a re-conversion of the same no-email/no-phone lead would otherwise
        // collide on the unique index for the placeholder.
        $email  = $lead->email ?: "lead-{$lead->id}@no-email.placeholder";
        $mobile = $lead->phone ?: "lead-{$lead->id}-no-phone";

        $existing = Client::query()
            ->where(fn ($q) => $q->where('email', $email)->orWhere('mobile', $mobile))
            ->first();

        if ($existing) {
            $lead->forceFill([
                'status'       => LeadStatus::Converted,
                'converted_at' => $lead->converted_at ?: now(),
            ])->save();

            return response()->json([
                'client'  => $existing,
                'created' => false,
                'message' => 'A client already exists for this lead — linked to that record.',
            ], 200);
        }

        $address = $lead->location_label
            ?: trim(implode(', ', array_filter([$lead->city, $lead->country])))
            ?: null;

        // Map the lead's social profile_url to the right client URL slot.
        $payload = [
            'name'           => $lead->name ?: "Lead #{$lead->id}",
            'email'          => $email,
            'mobile'         => $mobile,
            'address'        => $address,
            'business_type'  => $lead->scrape_keyword,
            'remarks'        => trim(($lead->bio ?? '') . ($lead->bio_link ? "\n\nBio link: {$lead->bio_link}" : '')) ?: null,
            'status'         => 'New',
            'onboarding_date'=> now()->toDateString(),
        ];
        $payload[match ($lead->source) {
            'instagram' => 'instagram_url',
            'facebook'  => 'facebook_url',
            'linkedin'  => 'linkedin_url',
            'tiktok'    => 'website',
            'maps'      => 'website',
            default     => 'website',
        }] = $lead->profile_url ?: $lead->bio_link;

        $client = Client::create(
            array_filter($payload, fn ($v) => $v !== null && $v !== '')
            + (app(NewVendors::class)->isOn() ? ['vendor_state' => VendorState::Incomplete, 'city' => $lead->city] : [])
            + ['created_by' => $request->user()?->id]
        );

        ClientActivity::create([
            'client_id'  => $client->id,
            'user_id'    => $request->user()->id,
            'type'       => 'created',
            'to_value'   => "Converted from lead #{$lead->id}",
            'created_at' => now(),
        ]);

        $lead->forceFill([
            'status'       => LeadStatus::Converted,
            'converted_at' => now(),
        ])->save();

        return response()->json([
            'client'  => $client->fresh(),
            'created' => true,
            'message' => 'Client created from lead.',
        ], 201);
    }

    public function quickChat(Request $request, Lead $lead, WhatsAppService $wa): JsonResponse
    {
        if (!$request->user()->hasPermission('whatsapp_content')) {
            abort(403, 'You do not have permission to send WhatsApp messages.');
        }

        $data = $request->validate([
            'template' => 'required|string',
            'params'   => 'array',
            'params.*' => 'string',
            'locale'   => 'nullable|string',
        ]);

        abort_if(!$lead->phone, 422, 'Lead has no phone.');

        $resp = $wa->sendTemplate(
            to: $lead->phone,
            templateName: $data['template'],
            bodyParams: $data['params'] ?? [],
            locale: $data['locale'] ?? null,
        );

        return response()->json($resp);
    }

    /**
     * Bulk import leads from .csv or .xlsx. Header row required.
     * Recognized columns (case-insensitive):
     *   name (required), phone (required), email (optional),
     *   source, source_handle, profile_url, status, notes,
     *   city, country, location_label, scrape_keyword.
     * Duplicates by email (when present), otherwise phone — updated instead of inserted.
     *
     * With `found` the shops never contacted us: they are taken in like a lead search, so no
     * automation starts and vendors are left out. A phone is not needed, and followers,
     * products, cod, delivery and category are read for the score.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'found' => 'sometimes|boolean',
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
        ]);

        $rows = ClientController::readRowsPublic($request->file('file'));
        if (count($rows) < 2) {
            return response()->json(['message' => 'File has no data rows.'], 422);
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        array_shift($rows);

        if ($request->boolean('found')) {
            return $this->importFound($headers, $rows, $request->user()?->id);
        }

        $allowed = [
            'name', 'email', 'phone',
            'source', 'source_handle', 'profile_url',
            'status', 'notes',
            'city', 'country', 'location_label', 'scrape_keyword',
        ];
        $statusValues = array_column(LeadStatus::cases(), 'value');
        $userId       = $request->user()?->id;

        $created = 0; $updated = 0; $skipped = 0; $errors = [];

        foreach ($rows as $i => $row) {
            $assoc = [];
            foreach ($headers as $idx => $h) {
                if (in_array($h, $allowed, true)) {
                    $v = isset($row[$idx]) ? trim((string) $row[$idx]) : null;
                    $assoc[$h] = ($v === '' ? null : $v);
                }
            }

            if (empty($assoc['name']) || empty($assoc['phone'])) {
                $errors[] = "Row " . ($i + 2) . ": name and phone are required.";
                $skipped++;
                continue;
            }

            if (empty($assoc['status']) || !in_array(strtolower($assoc['status']), $statusValues, true)) {
                $assoc['status'] = LeadStatus::New->value;
            } else {
                $assoc['status'] = strtolower($assoc['status']);
            }

            if (!empty($assoc['source'])) {
                $assoc['source'] = strtolower($assoc['source']);
            }

            try {
                $existing = Lead::where(function ($q) use ($assoc) {
                    if (!empty($assoc['email'])) {
                        $q->where('email', $assoc['email']);
                    }
                    $q->orWhere('phone', $assoc['phone']);
                })->first();

                if ($existing) {
                    $existing->fill($assoc)->save();
                    $updated++;
                } else {
                    Lead::create($assoc + ['created_by' => $userId]);
                    $created++;
                }
            } catch (\Throwable $e) {
                $errors[] = "Row " . ($i + 2) . ": " . $e->getMessage();
                $skipped++;
            }
        }

        return response()->json([
            'created'    => $created,
            'updated'    => $updated,
            'skipped'    => $skipped,
            'errors'     => array_slice($errors, 0, 20),
            'total_rows' => count($rows),
        ]);
    }

    /** Shops that somebody found, not people who wrote to us. */
    private const FOUND_COLUMNS = [
        'shop' => 'name', 'store' => 'name', 'business' => 'name', 'shop name' => 'name', 'store name' => 'name', 'business name' => 'name',
        'website' => 'bio_link', 'sells' => 'category', 'area' => 'city', 'mobile' => 'phone', 'phone number' => 'phone', 'whatsapp' => 'other_phones',
        'followers seen' => 'followers', 'products on site' => 'products', 'products listed' => 'products', 'delivery (as shown)' => 'delivery', 'ships to' => 'delivery',
    ];

    /** One number in `phone` and the rest beside it, and where the shop was found when the file does not say. */
    private static function foundRow(array $x): array
    {
        $numbers = array_values(array_filter(array_map('trim', preg_split('/[,;\/\n]+/', ($x['phone'] ?? '').','.($x['other_phones'] ?? '')))));
        $mobiles = array_filter($numbers, fn ($n) => PhoneNormalizer::canonical($n) !== null);
        $x['phone'] = reset($mobiles) ?: ($numbers[0] ?? null);
        $x['other_phones'] = implode(',', array_diff($numbers, [$x['phone']]));
        // A cell may hold only a link's words, such as "Instagram".
        foreach (['instagram', 'tiktok', 'facebook'] as $site) {
            $v = (string) ($x[$site] ?? '');
            $x[$site] = str_starts_with($v, '@') || str_contains($v, "{$site}.com/") ? VendorMatch::page($site, $v) : null;
        }
        $x['bio_link'] = LeadSites::host($x['bio_link'] ?? null) === null ? ($x['bio_link'] ?? null) : preg_replace('~^(?!https?://)~i', 'https://', $x['bio_link']);
        if (empty($x['source'])) {
            foreach (['instagram', 'tiktok', 'facebook'] as $site) {
                if ($x[$site] !== null) {
                    $handle = ltrim(basename((string) parse_url($x[$site], PHP_URL_PATH)), '@');
                    $x = ['source' => $site, 'source_handle' => $handle, 'profile_url' => $site === 'tiktok' ? "https://www.tiktok.com/@{$handle}" : $x[$site]] + $x;
                    break;
                }
            }
            if (empty($x['source']) && ($host = LeadSites::host($x['bio_link'])) !== null) {
                $x = ['source' => 'website', 'source_handle' => $host, 'profile_url' => $x['bio_link']] + $x;
            }
        }

        return $x;
    }

    private function importFound(array $headers, array $rows, ?int $by): JsonResponse
    {
        // Our own research sheets, and most people's, name the columns in words.
        $headers = array_map(fn ($h) => self::FOUND_COLUMNS[$h] ?? $h, $headers);
        if (! in_array('name', $headers, true)) {
            return response()->json(['message' => 'No column with the shops\' names. Call it "name", "shop", "store" or "business". Nothing was imported.'], 422);
        }
        $bySource = [];
        foreach ($rows as $row) {
            $x = [];
            foreach ($headers as $i => $h) {
                $v = trim((string) ($row[$i] ?? ''));
                $x[$h] ??= $v === '' ? null : $v;
            }
            $x = self::foundRow($x);
            $bySource[strtolower($x['source'] ?? 'import')][$x['scrape_keyword'] ?? 'import'][] = array_intersect_key($x, array_flip(['name', 'email', 'phone', 'source_handle', 'profile_url', 'bio', 'bio_link', 'location_label', 'city', 'country']))
                + ['also' => array_merge(preg_split('/[,;]+/', (string) ($x['other_phones'] ?? '')), [$x['instagram'] ?? null, $x['tiktok'] ?? null, $x['facebook'] ?? null]),
                    'raw' => array_filter(array_intersect_key($x, array_flip(['followers', 'products', 'cod', 'delivery', 'category', 'evidence', 'evidence_url'])), fn ($v) => $v !== null)];
        }

        $sum = ['created' => 0, 'duplicates' => 0, 'skipped' => 0];
        $vendors = [];
        $scraper = app(ScraperService::class);
        foreach ($bySource as $source => $byKeyword) {
            foreach ($byKeyword as $keyword => $records) {
                foreach ($scraper->ingest((string) $source, (string) $keyword, $records, search: true, by: $by) as $k => $n) {
                    $sum[$k] += $n;
                }
                array_push($vendors, ...$scraper->vendors);
            }
        }
        app(LeadFit::class)->scoreDue();

        return response()->json(['created' => $sum['created'], 'updated' => 0, 'already' => $sum['duplicates'] - count($vendors), 'vendors' => $vendors, 'skipped' => $sum['skipped'], 'errors' => [], 'total_rows' => count($rows)]);
    }

    /**
     * Download a sample CSV showing the expected columns for /api/leads/import.
     */
    public function importSample(): HttpResponse
    {
        $headers = [
            'name', 'phone', 'email',
            'source', 'source_handle', 'profile_url',
            'status', 'notes',
            'city', 'country', 'location_label', 'scrape_keyword',
        ];
        $samples = [
            ['Ramesh Kumar',    '+9779801234567', 'ramesh@example.com',  'instagram', '@ramesh.k', 'https://instagram.com/ramesh.k',  'new',       'Asked about COD rates', 'Kathmandu', 'Nepal', 'Kathmandu, NP', 'logistics nepal'],
            ['Sita Sharma',     '+9779812345678', '',                    'tiktok',    '@sita.s',   'https://tiktok.com/@sita.s',      'contacted', 'DM sent on Monday',     'Pokhara',   'Nepal', 'Pokhara, NP',   ''],
            ['Bishal Adhikari', '+9779823456789', 'bishal@example.com',  'facebook',  '',          'https://facebook.com/bishal',     'qualified', '',                      '',          'Nepal', '',              ''],
            ['Anita Thapa',     '+9779834567890', '',                    'maps',      '',          '',                                'new',       'Walk-in inquiry',       'Lalitpur',  'Nepal', 'Patan Dhoka',   'electronics shop'],
        ];

        $fh = fopen('php://temp', 'w+');
        fputcsv($fh, $headers);
        foreach ($samples as $row) {
            fputcsv($fh, $row);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="leads-sample.csv"',
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // Comments
    // ────────────────────────────────────────────────────────────────

    public function comments(Lead $lead): JsonResponse
    {
        return response()->json(
            $lead->comments()->with('user:id,name,email')->get()
        );
    }

    public function addComment(Request $request, Lead $lead): JsonResponse
    {
        $data = $request->validate(['body' => 'required|string|max:4000']);

        $c = LeadComment::create([
            'lead_id' => $lead->id,
            'user_id' => $request->user()->id,
            'body'    => $data['body'],
        ]);

        LeadActivity::create([
            'lead_id'    => $lead->id,
            'user_id'    => $request->user()->id,
            'type'       => 'comment_added',
            'to_value'   => \Illuminate\Support\Str::limit($data['body'], 80),
            'created_at' => now(),
        ]);

        return response()->json($c->load('user:id,name,email'), 201);
    }

    public function deleteComment(Request $request, Lead $lead, LeadComment $comment): JsonResponse
    {
        abort_if($comment->lead_id !== $lead->id, 404);
        abort_if(
            $comment->user_id !== $request->user()->id && $request->user()->role?->value !== 'admin',
            403,
            'You can only delete your own comments.'
        );
        $comment->delete();
        return response()->json(['ok' => true]);
    }

    // ────────────────────────────────────────────────────────────────
    // Activities
    // ────────────────────────────────────────────────────────────────

    public function activities(Lead $lead): JsonResponse
    {
        return response()->json(
            $lead->activities()->with('user:id,name,email')->limit(200)->get()
        );
    }

    // ────────────────────────────────────────────────────────────────
    // Attachments
    // ────────────────────────────────────────────────────────────────

    public function attachments(Lead $lead): JsonResponse
    {
        return response()->json(
            $lead->attachments()->with('user:id,name,email')->get()
        );
    }

    public function uploadAttachment(Request $request, Lead $lead): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|max:20480', // 20 MB
        ]);

        $file = $request->file('file');
        $path = $file->store("lead-attachments/{$lead->id}", 'public');

        $att = LeadAttachment::create([
            'lead_id'       => $lead->id,
            'user_id'       => $request->user()->id,
            'original_name' => $file->getClientOriginalName(),
            'path'          => $path,
            'mime'          => $file->getMimeType(),
            'size_bytes'    => $file->getSize(),
        ]);

        LeadActivity::create([
            'lead_id'    => $lead->id,
            'user_id'    => $request->user()->id,
            'type'       => 'attachment_added',
            'to_value'   => \Illuminate\Support\Str::limit($file->getClientOriginalName(), 80),
            'created_at' => now(),
        ]);

        return response()->json($att->load('user:id,name,email'), 201);
    }

    /**
     * Stream a lead attachment back to the SPA. Same pattern as
     * ClientController::downloadAttachment: served under /api so the SPA
     * catch-all doesn't intercept it, BinaryFileResponse for local disks,
     * and any failure surfaces as JSON 500 with the real message.
     */
    public function downloadAttachment(Lead $lead, LeadAttachment $attachment)
    {
        abort_if($attachment->lead_id !== $lead->id, 404);

        try {
            $disk = Storage::disk('public');
            abort_unless($attachment->path && $disk->exists($attachment->path), 404);

            $mime = $attachment->mime ?: 'application/octet-stream';
            $name = $attachment->original_name ?: basename($attachment->path);
            $safeName = preg_replace('/[\r\n"]+/', '_', $name);
            $disposition = 'inline; filename="' . $safeName . '"';

            $adapter = $disk->getAdapter();
            if ($adapter instanceof \League\Flysystem\Local\LocalFilesystemAdapter) {
                $absolute = $disk->path($attachment->path);
                if (!is_readable($absolute)) abort(404);
                return response()->file($absolute, [
                    'Content-Type'        => $mime,
                    'Content-Disposition' => $disposition,
                ]);
            }

            return $disk->response($attachment->path, $safeName, [
                'Content-Type'        => $mime,
                'Content-Disposition' => $disposition,
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Log::error('lead attachment download failed', [
                'lead_id'       => $lead->id,
                'attachment_id' => $attachment->id,
                'path'          => $attachment->path,
                'error'         => $e->getMessage(),
                'trace'         => $e->getTraceAsString(),
            ]);
            return response()->json([
                'message' => 'Attachment download failed: ' . $e->getMessage(),
                'type'    => class_basename($e),
            ], 500);
        }
    }

    public function deleteAttachment(Request $request, Lead $lead, LeadAttachment $attachment): JsonResponse
    {
        abort_if($attachment->lead_id !== $lead->id, 404);
        abort_if(
            $attachment->user_id !== $request->user()->id && $request->user()->role?->value !== 'admin',
            403,
            'You can only delete your own attachments.'
        );

        if ($attachment->path) {
            Storage::disk('public')->delete($attachment->path);
        }
        $attachment->delete();

        return response()->json(['ok' => true]);
    }
}
