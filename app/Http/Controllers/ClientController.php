<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ClientPriority;
use App\Enums\ClientStatus;
use App\Enums\VendorState;
use App\Jobs\ExecuteAutomationJob;
use App\Models\AutomationTrigger;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAttachment;
use App\Models\ClientComment;
use App\Services\NewVendors;
use App\Services\SlackNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ClientController extends Controller
{
    /** Fields we emit change-log entries for. */
    private const TRACKED = [
        'status', 'priority', 'assigned_user_id',
        'kyc_business_complete', 'kyc_personal_complete',
        'total_sale_value', 'expected_annual_revenue', 'projected_sales',
    ];

    public function index(Request $request): JsonResponse
    {
        $q = Client::query()
            ->with(['assignedUser:id,name,email', 'creator:id,name,avatar_url'])
            ->orderByDesc('id');

        if ($s = $request->query('status'))   $q->where('status', $s);
        if ($p = $request->query('priority')) $q->where('priority', $p);
        if ($u = $request->query('assigned_user_id')) $q->where('assigned_user_id', $u);
        if ($c = $request->query('created_by'))       $q->where('created_by', $c);
        // Won or typed by somebody here, without those listed from the DMS by themselves.
        if ($request->boolean('typed'))               $q->whereNull('added_from');
        if ($kw = $request->query('q')) {
            $q->where(fn ($w) => $w
                ->where('name',   'like', "%{$kw}%")
                ->orWhere('email','like', "%{$kw}%")
                ->orWhere('mobile','like', "%{$kw}%")
                ->orWhere('business_type','like', "%{$kw}%"));
        }

        $perPage = max(1, min(1000, (int) $request->query('per_page', 25)));

        return response()->json($q->paginate($perPage));
    }

    public function show(Client $client): JsonResponse
    {
        $client->load(['assignedUser:id,name,email', 'creator:id,name,avatar_url']);
        return response()->json($client);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, creating: true);
        // Typed on the older form, which doesn't ask for all the DMS needs: it
        // stays here until it is completed and approved on Vendors.
        $held = app(NewVendors::class)->isOn() ? ['vendor_state' => VendorState::Incomplete] : [];
        $client = Client::create($data + $held + ['created_by' => $request->user()?->id]);

        ClientActivity::create([
            'client_id'  => $client->id,
            'user_id'    => $request->user()->id,
            'type'       => 'created',
            'to_value'   => $client->name,
            'created_at' => now(),
        ]);

        app(SlackNotifier::class)->notifyClient('client.created', $client);

        return response()->json(
            $client->fresh()->load([
                'assignedUser:id,name,email',
                'creator:id,name,avatar_url',
            ]),
            201
        );
    }

    public function update(Request $request, Client $client): JsonResponse
    {
        $data = $this->validated($request, creating: false);

        $original = $client->only(self::TRACKED);
        $client->update($data);
        $client->refresh();

        foreach (self::TRACKED as $field) {
            if (!array_key_exists($field, $data)) continue;
            $before = $original[$field] ?? null;
            $after  = $client->getAttribute($field);

            // Normalize for comparison (enums, decimals, bools)
            $b = is_object($before) ? ($before->value ?? (string) $before) : (string) $before;
            $a = is_object($after)  ? ($after->value  ?? (string) $after)  : (string) $after;
            if ($b === $a) continue;

            ClientActivity::create([
                'client_id'  => $client->id,
                'user_id'    => $request->user()->id,
                'type'       => $this->activityType($field),
                'field'      => $field,
                'from_value' => $b,
                'to_value'   => $a,
                'created_at' => now(),
            ]);
        }

        return response()->json($client->fresh('assignedUser'));
    }

    public function destroy(Client $client): JsonResponse
    {
        $client->delete();
        return response()->json(['ok' => true]);
    }

    /**
     * Bulk import clients from .csv or .xlsx. Header row required.
     * Recognized columns (case-insensitive): name, mobile, email, address,
     * business_type, birthday, status, priority, pan_number, citizenship_id,
     * total_sale_value, expected_annual_revenue, projected_sales,
     * website, facebook_url, instagram_url, linkedin_url, twitter_url,
     * remarks.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
        ]);

        $rows = self::readRows($request->file('file'));
        if (count($rows) < 2) {
            return response()->json(['message' => 'File has no data rows.'], 422);
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        array_shift($rows);

        $allowed = [
            'name', 'mobile', 'email', 'address', 'business_type', 'birthday',
            'status', 'priority',
            'total_sale_value', 'expected_annual_revenue', 'projected_sales',
            'pan_number', 'citizenship_id',
            'website', 'facebook_url', 'instagram_url', 'linkedin_url', 'twitter_url',
            'remarks',
        ];

        $created = 0; $updated = 0; $skipped = 0; $errors = [];
        $userId  = $request->user()?->id;

        foreach ($rows as $i => $row) {
            $assoc = [];
            foreach ($headers as $idx => $h) {
                if (in_array($h, $allowed, true)) {
                    $assoc[$h] = isset($row[$idx]) ? trim((string) $row[$idx]) : null;
                }
            }
            if (empty($assoc['name']) || empty($assoc['mobile'])) {
                $errors[] = "Row " . ($i + 2) . ": name and mobile are required.";
                $skipped++;
                continue;
            }

            // Default status/priority if missing or invalid.
            if (empty($assoc['status']) || !in_array($assoc['status'], ['New','In-Progress','Added'], true)) {
                $assoc['status'] = 'New';
            }
            if (empty($assoc['priority']) || !in_array($assoc['priority'], ['Low','Medium','High','Urgent'], true)) {
                $assoc['priority'] = 'Medium';
            }
            foreach (['total_sale_value', 'expected_annual_revenue', 'projected_sales'] as $k) {
                if (isset($assoc[$k])) $assoc[$k] = is_numeric($assoc[$k]) ? (float) $assoc[$k] : 0;
            }

            // Birthday: accept anything strtotime understands; an unparseable
            // value is dropped rather than failing the whole row.
            if (array_key_exists('birthday', $assoc)) {
                $assoc['birthday'] = self::parseDate($assoc['birthday']);
                if ($assoc['birthday'] === null) unset($assoc['birthday']);
            }

            try {
                $existing = Client::where(function ($q) use ($assoc) {
                    if (!empty($assoc['email'])) {
                        $q->where('email', $assoc['email']);
                    }
                    $q->orWhere('mobile', $assoc['mobile']);
                })->first();
                if ($existing) {
                    $existing->fill($assoc)->save();
                    $updated++;
                } else {
                    Client::create($assoc + ['created_by' => $userId]);
                    $created++;
                }
            } catch (\Throwable $e) {
                $errors[] = "Row " . ($i + 2) . ": " . $e->getMessage();
                $skipped++;
            }
        }

        return response()->json([
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors'  => array_slice($errors, 0, 20),
            'total_rows' => count($rows),
        ]);
    }

    /** Normalize an imported date cell to Y-m-d, or null when unusable. */
    private static function parseDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') return null;

        try {
            return \Carbon\Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @internal Used by ContentController for shared CSV/XLSX parsing. */
    public static function readRowsPublic($uploaded): array
    {
        return self::readRows($uploaded);
    }

    private static function readRows($uploaded): array
    {
        $ext = strtolower($uploaded->getClientOriginalExtension());
        $path = $uploaded->getRealPath();

        if (in_array($ext, ['csv', 'txt'], true)) {
            $rows = [];
            if (($fh = fopen($path, 'r')) !== false) {
                while (($data = fgetcsv($fh)) !== false) {
                    $rows[] = $data;
                }
                fclose($fh);
            }
            return $rows;
        }

        $ss = IOFactory::load($path);
        $sheet = $ss->getActiveSheet();
        return $sheet->toArray(null, true, true, false);
    }

    public function comments(Client $client): JsonResponse
    {
        return response()->json(
            $client->comments()->with('user:id,name,email')->get()
        );
    }

    public function addComment(Request $request, Client $client): JsonResponse
    {
        $data = $request->validate(['body' => 'required|string|max:4000']);

        $c = ClientComment::create([
            'client_id' => $client->id,
            'user_id'   => $request->user()->id,
            'body'      => $data['body'],
        ]);

        ClientActivity::create([
            'client_id'  => $client->id,
            'user_id'    => $request->user()->id,
            'type'       => 'comment_added',
            'to_value'   => \Illuminate\Support\Str::limit($data['body'], 80),
            'created_at' => now(),
        ]);

        return response()->json($c->load('user:id,name,email'), 201);
    }

    public function deleteComment(Request $request, Client $client, ClientComment $comment): JsonResponse
    {
        abort_if($comment->client_id !== $client->id, 404);
        abort_if(
            $comment->user_id !== $request->user()->id && $request->user()->role?->value !== 'admin',
            403,
            'You can only delete your own comments.'
        );
        $comment->delete();
        return response()->json(['ok' => true]);
    }

    public function activities(Client $client): JsonResponse
    {
        return response()->json(
            $client->activities()->with('user:id,name,email')->limit(200)->get()
        );
    }

    public function attachments(Client $client): JsonResponse
    {
        return response()->json(
            $client->attachments()->with('user:id,name,email')->get()
        );
    }

    /**
     * Stream an attachment back to the SPA. Served under /api (so the web.php
     * SPA catch-all never intercepts it) and read straight from the public disk
     * via PHP — so it works regardless of the public/storage symlink, APP_URL,
     * or web-server static-file config. Inline disposition so PDFs/images open
     * in the browser tab.
     *
     * Returns BinaryFileResponse for local-disk files (handled cleanly by
     * Symfony's X-Sendfile-compatible path) and falls back to a buffered
     * response for non-local disks. Exceptions are reported as JSON so the
     * SPA can show a useful error instead of an opaque 500.
     */
    public function downloadAttachment(Client $client, ClientAttachment $attachment)
    {
        abort_if($attachment->client_id !== $client->id, 404);

        try {
            $disk = Storage::disk('public');
            abort_unless($attachment->path && $disk->exists($attachment->path), 404);

            $mime = $attachment->mime ?: 'application/octet-stream';
            $name = $attachment->original_name ?: basename($attachment->path);
            $safeName = preg_replace('/[\r\n"]+/', '_', $name);
            $disposition = 'inline; filename="' . $safeName . '"';

            // Local-disk fast path: stream via BinaryFileResponse so nginx/apache
            // sendfile and Range requests work, and PHP doesn't have to buffer.
            $adapter = $disk->getAdapter();
            if ($adapter instanceof \League\Flysystem\Local\LocalFilesystemAdapter) {
                $absolute = $disk->path($attachment->path);
                if (!is_readable($absolute)) abort(404);
                return response()->file($absolute, [
                    'Content-Type'        => $mime,
                    'Content-Disposition' => $disposition,
                ]);
            }

            // Non-local disk: fall back to streamed download.
            return $disk->response($attachment->path, $safeName, [
                'Content-Type'        => $mime,
                'Content-Disposition' => $disposition,
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Log::error('attachment download failed', [
                'client_id'     => $client->id,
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

    public function uploadAttachment(Request $request, Client $client): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|max:20480', // 20 MB
        ]);

        $file = $request->file('file');
        $path = $file->store("client-attachments/{$client->id}", 'public');

        $att = ClientAttachment::create([
            'client_id'     => $client->id,
            'user_id'       => $request->user()->id,
            'original_name' => $file->getClientOriginalName(),
            'path'          => $path,
            'mime'          => $file->getMimeType(),
            'size_bytes'    => $file->getSize(),
        ]);

        ClientActivity::create([
            'client_id'  => $client->id,
            'user_id'    => $request->user()->id,
            'type'       => 'attachment_added',
            'to_value'   => \Illuminate\Support\Str::limit($file->getClientOriginalName(), 80),
            'created_at' => now(),
        ]);

        return response()->json($att->load('user:id,name,email'), 201);
    }

    public function deleteAttachment(Request $request, Client $client, ClientAttachment $attachment): JsonResponse
    {
        abort_if($attachment->client_id !== $client->id, 404);
        abort_if(
            $attachment->user_id !== $request->user()->id && $request->user()->role?->value !== 'admin',
            403,
            'You can only delete your own attachments.'
        );

        if ($attachment->path) Storage::disk('public')->delete($attachment->path);
        $attachment->delete();

        return response()->json(['ok' => true]);
    }

    public function runTrigger(Request $request, Client $client, AutomationTrigger $trigger): JsonResponse
    {
        abort_if(!$trigger->is_active, 422, 'Trigger is paused.');

        ExecuteAutomationJob::dispatch($trigger->id, null, [
            'client_id'  => $client->id,
            'manual_run' => true,
            'by'         => $request->user()->id,
        ])->delay(now()->addMinutes((int) $trigger->delay_minutes));

        $client->update([
            'last_trigger_sent' => now(),
            'last_trigger_type' => $trigger->action,
        ]);

        ClientActivity::create([
            'client_id'  => $client->id,
            'user_id'    => $request->user()->id,
            'type'       => 'trigger_run',
            'field'      => $trigger->name,
            'to_value'   => $trigger->action,
            'created_at' => now(),
        ]);

        return response()->json(['ok' => true, 'scheduled_delay_minutes' => (int) $trigger->delay_minutes]);
    }

    private function activityType(string $field): string
    {
        return match ($field) {
            'status'                => 'status_changed',
            'priority'              => 'priority_changed',
            'assigned_user_id'      => 'assigned',
            'kyc_business_complete' => 'kyc_business',
            'kyc_personal_complete' => 'kyc_personal',
            default                 => 'field_changed',
        };
    }

    private function validated(Request $request, bool $creating): array
    {
        $id = $request->route('client')?->id;

        return $request->validate([
            'name'                    => ($creating ? 'required' : 'sometimes') . '|string|max:160',
            'mobile'                  => [$creating ? 'required' : 'sometimes', 'string', 'max:40',
                                          Rule::unique('clients', 'mobile')->ignore($id)],
            'email'                   => [$creating ? 'required' : 'sometimes', 'email', 'max:160',
                                          Rule::unique('clients', 'email')->ignore($id)],
            'address'                 => 'nullable|string|max:255',
            'website'                 => 'nullable|url|max:255',
            'facebook_url'            => 'nullable|url|max:255',
            'instagram_url'           => 'nullable|url|max:255',
            'linkedin_url'            => 'nullable|url|max:255',
            'twitter_url'             => 'nullable|url|max:255',
            'remarks'                 => 'nullable|string|max:4000',
            'business_type'           => 'nullable|string|max:120',
            'birthday'                => 'sometimes|nullable|date|before_or_equal:today',
            'status'                  => ['sometimes', new Enum(ClientStatus::class)],
            'priority'                => ['sometimes', new Enum(ClientPriority::class)],
            'assigned_user_id'        => 'sometimes|nullable|exists:users,id',
            'onboarding_date'         => 'sometimes|date',
            'total_sale_value'        => 'sometimes|numeric|min:0',
            'expected_annual_revenue' => 'sometimes|numeric|min:0',
            'projected_sales'         => 'sometimes|numeric|min:0',
            'pan_number'              => 'nullable|string|max:40',
            'citizenship_id'          => 'nullable|string|max:40',
            'kyc_business_complete'   => 'sometimes|boolean',
            'kyc_personal_complete'   => 'sometimes|boolean',
        ]);
    }
}
