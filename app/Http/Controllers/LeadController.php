<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Enums\ParcelSyncMode;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Lead;
use App\Services\LogisticsService;
use App\Services\SlackNotifier;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class LeadController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(1000, (int) $request->query('per_page', 25)));

        $leads = Lead::query()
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
            )
            ->with(['owner:id,name,avatar_url', 'creator:id,name,avatar_url'])
            ->latest()
            ->paginate($perPage);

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

        $lead->update($data);

        return response()->json($lead->fresh());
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
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
        ]);

        $rows = ClientController::readRowsPublic($request->file('file'));
        if (count($rows) < 2) {
            return response()->json(['message' => 'File has no data rows.'], 422);
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        array_shift($rows);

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
}
