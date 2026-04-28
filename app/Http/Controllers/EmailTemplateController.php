<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\EmailTemplate;
use App\Models\EmailTemplateAttachment;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class EmailTemplateController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            EmailTemplate::orderBy('name')->with('creator:id,name')->get()
        );
    }

    public function show(EmailTemplate $template): JsonResponse
    {
        return response()->json(
            $template->load(['creator:id,name', 'attachments.user:id,name'])
        );
    }

    public function stats(EmailTemplate $template): JsonResponse
    {
        $q = Message::where('template_id', $template->id);

        $sent      = (clone $q)->where('status', 'sent')->count();
        $failed    = (clone $q)->where('status', 'failed')->count();
        $delivered = (clone $q)->whereNotNull('delivered_at')->count();
        $opened    = (clone $q)->whereNotNull('opened_at')->count();
        $clicked   = (clone $q)->whereNotNull('clicked_at')->count();
        $bounced   = (clone $q)->whereNotNull('bounced_at')->count();
        $total     = (clone $q)->count();

        $byChannel = [];
        foreach (['email', 'sms', 'whatsapp'] as $ch) {
            $byChannel[$ch] = (clone $q)->where('channel', $ch)->count();
        }

        return response()->json([
            'total'      => $total,
            'sent'       => $sent,
            'failed'     => $failed,
            'delivered'  => $delivered,
            'opened'     => $opened,
            'clicked'    => $clicked,
            'bounced'    => $bounced,
            'not_opened' => max($sent - $opened, 0),
            'open_rate'  => $sent > 0   ? round($opened  / $sent * 100, 1) : 0.0,
            'click_rate' => $opened > 0 ? round($clicked / $opened * 100, 1) : 0.0,
            'by_channel' => $byChannel,
        ]);
    }

    public function uploadAttachment(Request $request, EmailTemplate $template): JsonResponse
    {
        if (!$request->user()->hasPermission('email_content')) {
            abort(403, 'You do not have permission to manage email templates.');
        }

        $request->validate(['file' => 'required|file|max:20480']);
        $file = $request->file('file');
        $path = $file->store("email-templates/{$template->id}", 'public');

        $att = EmailTemplateAttachment::create([
            'template_id'   => $template->id,
            'user_id'       => $request->user()->id,
            'original_name' => $file->getClientOriginalName(),
            'path'          => $path,
            'mime'          => $file->getMimeType(),
            'size_bytes'    => $file->getSize(),
        ]);

        return response()->json($att->load('user:id,name'), 201);
    }

    public function deleteAttachment(Request $request, EmailTemplate $template, EmailTemplateAttachment $attachment): JsonResponse
    {
        if (!$request->user()->hasPermission('email_content')) {
            abort(403, 'You do not have permission to manage email templates.');
        }
        abort_if($attachment->template_id !== $template->id, 404);
        if ($attachment->path) Storage::disk('public')->delete($attachment->path);
        $attachment->delete();
        return response()->json(['ok' => true]);
    }

    public function uploadAsset(Request $request): JsonResponse
    {
        if (!$request->user()->hasPermission('email_content')) {
            abort(403, 'You do not have permission to upload email assets.');
        }
        $request->validate([
            'file' => 'required|file|mimetypes:image/png,image/jpeg,image/webp,image/gif|max:5120',
        ]);
        $file = $request->file('file');
        $path = $file->store('email-assets', 'public');
        return response()->json([
            'url'  => Storage::disk('public')->url($path),
            'path' => $path,
            'size' => $file->getSize(),
            'mime' => $file->getMimeType(),
        ], 201);
    }

    public function overallStats(): JsonResponse
    {
        $byChannel = [];
        foreach (['email', 'sms', 'whatsapp'] as $ch) {
            $q = Message::where('channel', $ch);
            $byChannel[$ch] = [
                'sent'       => (clone $q)->where('status', 'sent')->count(),
                'failed'     => (clone $q)->where('status', 'failed')->count(),
                'opened'     => (clone $q)->whereNotNull('opened_at')->count(),
                'clicked'    => (clone $q)->whereNotNull('clicked_at')->count(),
                'not_opened' => max(
                    (clone $q)->where('status', 'sent')->count() - (clone $q)->whereNotNull('opened_at')->count(),
                    0
                ),
            ];
        }
        return response()->json($byChannel);
    }

    public function store(Request $request): JsonResponse
    {
        if (!$request->user()->hasPermission('email_content')) {
            abort(403, 'You do not have permission to manage email templates.');
        }

        $data = $this->validated($request, creating: true);
        $data['created_by'] = $request->user()->id;
        $t = EmailTemplate::create($data);
        return response()->json($t->load('creator:id,name'), 201);
    }

    public function update(Request $request, EmailTemplate $template): JsonResponse
    {
        if (!$request->user()->hasPermission('email_content')) {
            abort(403, 'You do not have permission to manage email templates.');
        }

        $template->update($this->validated($request, creating: false));
        return response()->json($template->fresh('creator:id,name'));
    }

    public function destroy(Request $request, EmailTemplate $template): JsonResponse
    {
        if (!$request->user()->hasPermission('email_content')) {
            abort(403, 'You do not have permission to manage email templates.');
        }

        $template->delete();
        return response()->json(['ok' => true]);
    }

    private function validated(Request $request, bool $creating): array
    {
        $id = $request->route('template')?->id;
        return $request->validate([
            'name'      => [$creating ? 'required' : 'sometimes', 'string', 'max:120',
                            Rule::unique('email_templates', 'name')->ignore($id)],
            'subject'   => ($creating ? 'required' : 'sometimes') . '|string|max:200',
            'body_html' => ($creating ? 'required' : 'sometimes') . '|string',
            'variables' => 'nullable|array',
            'is_active' => 'sometimes|boolean',
        ]);
    }
}
