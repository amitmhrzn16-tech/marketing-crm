<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TriggerAction;
use App\Enums\TriggerEvent;
use App\Models\AutomationTrigger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;

class AutomationController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            AutomationTrigger::query()
                ->withCount('logs')
                ->latest()
                ->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAutomations($request);

        $data = $request->validate([
            'name'           => 'required|string|max:120',
            'is_active'      => 'boolean',
            'event'          => ['required', new Enum(TriggerEvent::class)],
            'condition'      => 'array',
            'action'         => ['required', new Enum(TriggerAction::class)],
            'action_payload' => 'required|array',
            'delay_minutes'  => 'integer|min:0|max:60',
        ]);

        $this->authorizeAction($request, $data['action']);

        $trigger = AutomationTrigger::create([
            ...$data,
            'created_by' => $request->user()->id,
        ]);

        return response()->json($trigger, 201);
    }

    public function update(Request $request, AutomationTrigger $trigger): JsonResponse
    {
        $this->authorizeAutomations($request);

        $data = $request->validate([
            'name'           => 'sometimes|string|max:120',
            'is_active'      => 'sometimes|boolean',
            'event'          => ['sometimes', new Enum(TriggerEvent::class)],
            'condition'      => 'sometimes|array',
            'action'         => ['sometimes', new Enum(TriggerAction::class)],
            'action_payload' => 'sometimes|array',
            'delay_minutes'  => 'sometimes|integer|min:0|max:60',
        ]);

        if (isset($data['action'])) {
            $this->authorizeAction($request, $data['action']);
        }

        $trigger->update($data);
        return response()->json($trigger);
    }

    public function destroy(Request $request, AutomationTrigger $trigger): JsonResponse
    {
        $this->authorizeAutomations($request);
        $trigger->delete();
        return response()->json(['ok' => true]);
    }

    private function authorizeAutomations(Request $request): void
    {
        if (!$request->user()->hasPermission('manage_automations')) {
            abort(403, 'You do not have permission to manage automations.');
        }
    }

    private function authorizeAction(Request $request, string $action): void
    {
        $needed = match ($action) {
            'send_email'    => 'email_content',
            'send_whatsapp' => 'whatsapp_content',
            'send_sms'      => 'sms_content',
            default         => null,
        };

        if ($needed && !$request->user()->hasPermission($needed)) {
            abort(403, "You do not have permission to create '{$action}' automations.");
        }
    }

    public function options(): JsonResponse
    {
        return response()->json([
            'events'  => collect(TriggerEvent::cases())->map(fn ($e) => ['value' => $e->value, 'label' => $e->name]),
            'actions' => collect(TriggerAction::cases())->map(fn ($a) => ['value' => $a->value, 'label' => $a->name]),
        ]);
    }
}
