<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Enums\UserRole;
use App\Models\ContentComment;
use App\Models\ContentSchedule;
use App\Models\CreatorTodo;
use App\Models\DailyTarget;
use App\Models\MediaVault;
use App\Services\SlackNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;

class ContentController extends Controller
{
    public function calendar(Request $request): JsonResponse
    {
        $user = $request->user();
        $from = $request->date('from') ?? now()->startOfWeek();
        $to   = $request->date('to')   ?? now()->endOfWeek();

        $schedQ = ContentSchedule::query()
            ->whereBetween('scheduled_date', [$from, $to])
            ->with(['media:id,file_name,kind,thumbnail_path', 'creator:id,name', 'attachments'])
            ->withCount('reviewComments')
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time');

        $tgtQ = DailyTarget::query()
            ->whereBetween('target_date', [$from, $to]);

        // Admins see everyone; everyone else sees their own.
        if ($user->role !== UserRole::Admin) {
            $schedQ->where('creator_id', $user->id);
            $tgtQ->where('creator_id', $user->id);
        } elseif ($cid = $request->query('creator_id')) {
            $schedQ->where('creator_id', $cid);
            $tgtQ->where('creator_id', $cid);
        }

        return response()->json([
            'from'      => $from->toDateString(),
            'to'        => $to->toDateString(),
            'schedules' => $schedQ->get(),
            'targets'   => $tgtQ->get(),
        ]);
    }

    public function storeSchedule(Request $request): JsonResponse
    {
        $data = $this->validatedScheduleData($request, creating: true);
        $u    = $request->user();

        // Admins can assign content to any creator; everyone else is the creator.
        $creatorId = ($u->role === UserRole::Admin && !empty($data['creator_id']))
            ? (int) $data['creator_id']
            : $u->id;

        // Non-admins cannot create content already marked published — that's the
        // approval gate the admin enforces.
        $status = $data['status'] ?? ContentStatus::Planned->value;
        if ($u->role !== UserRole::Admin && $status === ContentStatus::Published->value) {
            abort(422, 'Content must be approved by an admin before it can be marked published.');
        }

        // Multi-platform: build the platform list. `platforms` (array) wins; falls
        // back to single `platform` for backward compatibility with existing callers.
        $platforms = $request->input('platforms');
        if (is_string($platforms)) $platforms = json_decode($platforms, true);
        $platforms = is_array($platforms) ? array_values(array_filter(array_unique($platforms))) : [];
        if (empty($platforms) && !empty($data['platform'])) {
            $platforms = [$data['platform']];
        }
        if (empty($platforms)) {
            abort(422, 'At least one platform is required.');
        }

        // Extra links — accept either array or JSON-encoded string (multipart-safe).
        $extraLinks = $request->input('extra_links');
        if (is_string($extraLinks)) {
            $extraLinks = json_decode($extraLinks, true);
        }
        if (is_array($extraLinks)) {
            $extraLinks = array_values(array_filter(
                array_map(fn ($l) => [
                    'label' => trim((string) ($l['label'] ?? '')),
                    'url'   => trim((string) ($l['url']   ?? '')),
                ], $extraLinks),
                fn ($l) => $l['url'] !== '',
            ));
        } else {
            $extraLinks = null;
        }

        $base = collect($data)->except(['platform', 'creator_id'])->all();

        $schedules = \DB::transaction(function () use ($base, $platforms, $creatorId, $status, $extraLinks) {
            $created = [];
            foreach ($platforms as $platform) {
                $created[] = ContentSchedule::create([
                    ...$base,
                    'platform'        => $platform,
                    'creator_id'      => $creatorId,
                    'status'          => $status,
                    'approval_status' => 'pending',
                    'extra_links'     => $extraLinks,
                ]);
            }
            return $created;
        });

        // Attachments — store each file once, fan out one row per schedule.
        $files = $request->file('attachments') ?? [];
        if (!is_array($files)) $files = [$files];
        foreach ($files as $file) {
            if (!$file || !$file->isValid()) continue;
            $storedPath = $file->store('content-attachments', 'public');
            foreach ($schedules as $s) {
                $s->attachments()->create([
                    'file_name'   => $file->getClientOriginalName(),
                    'mime_type'   => $file->getClientMimeType() ?: 'application/octet-stream',
                    'path'        => $storedPath,
                    'size_bytes'  => $file->getSize() ?: 0,
                    'uploaded_by' => $u->id,
                ]);
            }
        }

        $slack = app(SlackNotifier::class);
        $fresh = [];
        foreach ($schedules as $s) {
            $reloaded = $s->fresh(['creator:id,name', 'attachments']);
            $slack->notifyContent('content.created', $reloaded);
            $fresh[] = $reloaded;
        }

        return response()->json([
            'schedules' => $fresh,
            'created'   => count($fresh),
        ], 201);
    }

    public function updateSchedule(Request $request, ContentSchedule $schedule): JsonResponse
    {
        $u = $request->user();
        abort_if(
            $schedule->creator_id !== $u->id && $u->role !== UserRole::Admin,
            403,
            'Not your content.'
        );

        $data = $this->validatedScheduleData($request, creating: false);

        // Only admins may reassign creator_id.
        if (array_key_exists('creator_id', $data) && $u->role !== UserRole::Admin) {
            unset($data['creator_id']);
        }

        // If a non-admin creator edits after approval, reset to pending.
        if ($u->role !== UserRole::Admin && $schedule->approval_status === 'approved') {
            $data['approval_status']  = 'pending';
            $data['rejection_reason'] = null;
            // Editing also clears prior verification.
            $data['verified_at']      = null;
            $data['verified_by']      = null;
        }

        // Approval gate: creators can't push a post live without admin approval.
        if ($u->role !== UserRole::Admin
            && ($data['status'] ?? null) === ContentStatus::Published->value
            && ($data['approval_status'] ?? $schedule->approval_status) !== 'approved'
        ) {
            abort(422, 'Content must be approved by an admin before it can be marked published.');
        }

        $schedule->update($data);

        // Pick the most informative event for the change.
        $event = match (true) {
            ($data['status'] ?? null) === ContentStatus::Published->value => 'content.published',
            default                                                       => 'content.updated',
        };
        app(SlackNotifier::class)->notifyContent($event, $schedule->fresh(['creator:id,name']));

        return response()->json($schedule->fresh(['creator:id,name,email', 'approver:id,name', 'verifier:id,name']));
    }

    public function verifySchedule(Request $request, ContentSchedule $schedule): JsonResponse
    {
        $this->ensureAdmin($request);
        if ($schedule->approval_status !== 'approved') {
            // Auto-approve as part of final verification — saves a click.
            $schedule->approval_status  = 'approved';
            $schedule->approved_by      = $request->user()->id;
            $schedule->approved_at      = now();
            $schedule->rejection_reason = null;
        }
        $schedule->verified_by = $request->user()->id;
        $schedule->verified_at = now();
        $schedule->save();

        app(SlackNotifier::class)->notifyContent('content.verified', $schedule->fresh(['creator:id,name']));

        return response()->json($schedule->fresh(['creator:id,name,email', 'approver:id,name', 'verifier:id,name']));
    }

    public function unverifySchedule(Request $request, ContentSchedule $schedule): JsonResponse
    {
        $this->ensureAdmin($request);
        $schedule->update(['verified_by' => null, 'verified_at' => null]);
        return response()->json($schedule->fresh(['creator:id,name', 'approver:id,name', 'verifier:id,name']));
    }

    /** Clone a schedule to additional platforms. Each new row starts pending. */
    public function cloneToPlatforms(Request $request, ContentSchedule $schedule): JsonResponse
    {
        $u = $request->user();
        abort_if(
            $schedule->creator_id !== $u->id && $u->role !== UserRole::Admin,
            403,
            'Not your content.'
        );

        $data = $request->validate([
            'platforms'   => 'required|array|min:1',
            'platforms.*' => 'string|max:32',
        ]);

        $created = [];
        foreach (array_unique($data['platforms']) as $platform) {
            if ($platform === $schedule->platform) continue; // skip same platform
            $clone = $schedule->replicate([
                'approval_status', 'approved_by', 'approved_at', 'rejection_reason',
                'verified_by', 'verified_at',
                'actual_reach', 'likes', 'comments', 'shares', 'metrics_last_synced_at',
                'post_url',
            ]);
            $clone->platform        = $platform;
            $clone->approval_status = 'pending';
            $clone->status          = ContentStatus::Planned->value;
            $clone->save();
            $created[] = $clone->fresh(['creator:id,name']);
        }

        return response()->json(['created' => $created], 201);
    }

    public function destroySchedule(Request $request, ContentSchedule $schedule): JsonResponse
    {
        $u = $request->user();
        abort_if(
            $schedule->creator_id !== $u->id && $u->role !== UserRole::Admin,
            403,
            'Not your content.'
        );
        $schedule->delete();
        return response()->json(['ok' => true]);
    }

    /** Admin: list all schedules across all users with filters. */
    public function allSchedules(Request $request): JsonResponse
    {
        $q = ContentSchedule::query()
            ->with([
                'creator:id,name,email',
                'approver:id,name',
                'media:id,file_name,kind,mime_type,thumbnail_path,path,disk,duration_seconds',
                'attachments',
            ])
            ->withCount('reviewComments')
            ->orderByDesc('scheduled_date')
            ->orderByDesc('id');

        if ($s  = $request->query('status'))          $q->where('status', $s);
        if ($ap = $request->query('approval_status')) $q->where('approval_status', $ap);
        if ($p  = $request->query('platform'))        $q->where('platform', $p);
        if ($cid = $request->query('creator_id'))     $q->where('creator_id', $cid);
        if ($kw = $request->query('q')) {
            $q->where(fn ($w) => $w
                ->where('title', 'like', "%{$kw}%")
                ->orWhere('caption', 'like', "%{$kw}%"));
        }

        return response()->json($q->paginate(100));
    }

    public function approveSchedule(Request $request, ContentSchedule $schedule): JsonResponse
    {
        $this->ensureAdmin($request);
        $schedule->update([
            'approval_status'  => 'approved',
            'approved_by'      => $request->user()->id,
            'approved_at'      => now(),
            'rejection_reason' => null,
        ]);

        app(SlackNotifier::class)->notifyContent('content.approved', $schedule->fresh(['creator:id,name']));

        return response()->json($schedule->fresh(['creator:id,name', 'approver:id,name']));
    }

    public function rejectSchedule(Request $request, ContentSchedule $schedule): JsonResponse
    {
        $this->ensureAdmin($request);
        $data = $request->validate(['rejection_reason' => 'nullable|string|max:500']);
        $schedule->update([
            'approval_status'  => 'rejected',
            'approved_by'      => $request->user()->id,
            'approved_at'      => now(),
            'rejection_reason' => $data['rejection_reason'] ?? null,
        ]);

        app(SlackNotifier::class)->notifyContent('content.rejected', $schedule->fresh(['creator:id,name']));

        return response()->json($schedule->fresh(['creator:id,name', 'approver:id,name']));
    }

    public function contentSummary(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $byStatus = \DB::table('content_schedules')
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');
        $byApproval = \DB::table('content_schedules')
            ->selectRaw('approval_status, COUNT(*) as total')
            ->groupBy('approval_status')
            ->get()
            ->keyBy('approval_status');
        $byUser = ContentSchedule::query()
            ->join('users', 'users.id', '=', 'content_schedules.creator_id')
            ->selectRaw('users.id, users.name,
                COUNT(*) as total,
                SUM(CASE WHEN content_schedules.approval_status = "pending"  THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN content_schedules.approval_status = "approved" THEN 1 ELSE 0 END) as approved,
                SUM(CASE WHEN content_schedules.status          = "published" THEN 1 ELSE 0 END) as published,
                SUM(content_schedules.actual_reach) as reach')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total')
            ->get();

        return response()->json([
            'by_status'   => $byStatus,
            'by_approval' => $byApproval,
            'by_user'     => $byUser,
        ]);
    }

    /**
     * Bulk import schedules from .csv or .xlsx.
     * Required columns: scheduled_date, platform, title.
     * Optional: scheduled_time, caption, hashtags, post_url, notes, status.
     */
    public function importSchedules(Request $request): JsonResponse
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
            'scheduled_date', 'scheduled_time', 'platform', 'title',
            'caption', 'hashtags', 'post_url', 'notes', 'status',
        ];

        $created = 0; $skipped = 0; $errors = [];
        foreach ($rows as $i => $row) {
            $assoc = [];
            foreach ($headers as $idx => $h) {
                if (in_array($h, $allowed, true)) {
                    $assoc[$h] = isset($row[$idx]) ? trim((string) $row[$idx]) : null;
                }
            }
            if (empty($assoc['scheduled_date']) || empty($assoc['platform']) || empty($assoc['title'])) {
                $errors[] = "Row " . ($i + 2) . ": scheduled_date, platform, and title are required.";
                $skipped++;
                continue;
            }

            // Hashtags can be a comma/space separated string in the sheet.
            if (!empty($assoc['hashtags']) && is_string($assoc['hashtags'])) {
                $assoc['hashtags'] = array_values(array_filter(array_map(
                    fn ($t) => ltrim(trim((string) $t), '#'),
                    preg_split('/[\s,]+/', $assoc['hashtags']) ?: [],
                )));
            }

            // Status defaults to planned.
            if (empty($assoc['status']) || !in_array($assoc['status'], array_column(ContentStatus::cases(), 'value'), true)) {
                $assoc['status'] = ContentStatus::Planned->value;
            }

            try {
                ContentSchedule::create([
                    ...$assoc,
                    'creator_id'      => $request->user()->id,
                    'approval_status' => 'pending',
                ]);
                $created++;
            } catch (\Throwable $e) {
                $errors[] = "Row " . ($i + 2) . ": " . $e->getMessage();
                $skipped++;
            }
        }

        return response()->json([
            'created'    => $created,
            'skipped'    => $skipped,
            'total_rows' => count($rows),
            'errors'     => array_slice($errors, 0, 20),
        ]);
    }

    private function validatedScheduleData(Request $request, bool $creating): array
    {
        // For multi-platform create, `platform` may be omitted in favour of `platforms[]`.
        $platformRule = $creating
            ? 'required_without:platforms|string|max:32'
            : 'sometimes|string|max:32';

        return $request->validate([
            'scheduled_date' => ($creating ? 'required' : 'sometimes') . '|date',
            'scheduled_time' => 'nullable|date_format:H:i',
            'platform'       => $platformRule,
            'platforms'      => 'sometimes|array',
            'platforms.*'    => 'string|max:32',
            'title'          => ($creating ? 'required' : 'sometimes') . '|string|max:255',
            'caption'        => 'nullable|string',
            'hashtags'       => 'array',
            'hashtags.*'     => 'string',
            'post_url'       => 'nullable|url|max:500',
            'video_url'      => 'nullable|url|max:500',
            'extra_links'    => 'sometimes|nullable',
            'notes'          => 'nullable|string|max:2000',
            'creator_id'     => 'sometimes|nullable|exists:users,id',
            'media_id'       => 'nullable|exists:media_vault,id',
            'status'         => ['sometimes', new Enum(ContentStatus::class)],
            'actual_reach'   => 'sometimes|integer|min:0',
            'likes'          => 'sometimes|integer|min:0',
            'comments'       => 'sometimes|integer|min:0',
            'shares'         => 'sometimes|integer|min:0',
            'attachments'    => 'sometimes|array',
            'attachments.*'  => 'file|max:51200', // 50 MB each
        ]);
    }

    private function ensureAdmin(Request $request): void
    {
        abort_unless($request->user()->role === UserRole::Admin, 403, 'Admins only.');
    }

    public function todos(Request $request): JsonResponse
    {
        $date = $request->date('date') ?? now()->startOfDay();

        $todos = CreatorTodo::query()
            ->where('creator_id', $request->user()->id)
            ->whereDate('todo_date', $date)
            ->orderBy('is_done')
            ->orderBy('id')
            ->get();

        return response()->json(['date' => $date->toDateString(), 'todos' => $todos]);
    }

    public function toggleTodo(Request $request, CreatorTodo $todo): JsonResponse
    {
        abort_if($todo->creator_id !== $request->user()->id, 403);
        $todo->update([
            'is_done' => !$todo->is_done,
            'done_at' => !$todo->is_done ? now() : null,
        ]);
        return response()->json($todo);
    }

    public function mediaIndex(Request $request): JsonResponse
    {
        return response()->json(
            MediaVault::query()
                ->where('uploaded_by', $request->user()->id)
                ->when($request->string('kind')->toString(), fn ($q, $k) => $q->where('kind', $k))
                ->latest()
                ->paginate(30)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Review comments — back-and-forth feedback thread on a content post.
    | Visible to admin (any post) and the creator (their own posts).
    |--------------------------------------------------------------------------
    */

    public function comments(Request $request, ContentSchedule $schedule): JsonResponse
    {
        $this->authorizeViewSchedule($request, $schedule);

        return response()->json(
            $schedule->reviewComments()
                ->with('user:id,name,role')
                ->orderBy('created_at')
                ->get()
        );
    }

    public function addComment(Request $request, ContentSchedule $schedule): JsonResponse
    {
        $this->authorizeViewSchedule($request, $schedule);

        $data = $request->validate(['body' => 'required|string|max:2000']);

        $comment = $schedule->reviewComments()->create([
            'user_id' => $request->user()->id,
            'body'    => $data['body'],
        ]);

        app(SlackNotifier::class)->notifyContentComment(
            $schedule->fresh(['creator:id,name']),
            $request->user()->name,
            $data['body'],
        );

        return response()->json($comment->load('user:id,name,role'), 201);
    }

    public function deleteComment(Request $request, ContentSchedule $schedule, ContentComment $comment): JsonResponse
    {
        abort_if($comment->content_schedule_id !== $schedule->id, 404);

        $u = $request->user();
        abort_if(
            $comment->user_id !== $u->id && $u->role !== UserRole::Admin,
            403,
            'Only the comment author or an admin can delete.'
        );

        $comment->delete();
        return response()->json(['ok' => true]);
    }

    private function authorizeViewSchedule(Request $request, ContentSchedule $schedule): void
    {
        $u = $request->user();
        abort_if(
            $u->role !== UserRole::Admin && $schedule->creator_id !== $u->id,
            403,
            'Not your content.'
        );
    }
}
