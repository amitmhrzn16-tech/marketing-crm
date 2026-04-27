<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Enums\ParcelSyncMode;
use App\Models\Lead;
use App\Services\LogisticsService;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeadController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $leads = Lead::query()
            ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
            ->when($request->string('source')->toString(), fn ($q, $s) => $q->where('source', $s))
            ->when($request->string('q')->toString(), fn ($q, $s) =>
                $q->where(fn ($x) => $x->where('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%"))
            )
            ->with('owner:id,name,avatar_url')
            ->latest()
            ->paginate(25);

        return response()->json($leads);
    }

    public function show(Lead $lead): JsonResponse
    {
        $lead->load('owner:id,name,avatar_url');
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
            'status' => LeadStatus::New,
        ]);

        return response()->json($lead, 201);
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

    public function quickChat(Request $request, Lead $lead, WhatsAppService $wa): JsonResponse
    {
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
}
