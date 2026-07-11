<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ClientVisit;
use App\Models\VisitOutcome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin-configurable visit-outcome dataset (Settings → Visit outcomes).
 * Reading is open to field staff (checkout dropdown, filters, pills);
 * mutations are admin-only via the route group.
 */
class VisitOutcomeController extends Controller
{
    /** Full list, actives first in sort order. UI filters as needed. */
    public function index(): JsonResponse
    {
        return response()->json([
            'rows' => VisitOutcome::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'label' => 'required|string|max:80',
            'color' => ['nullable', Rule::in(VisitOutcome::COLORS)],
        ]);

        $value = Str::slug($data['label'], '_');
        abort_if($value === '', 422, 'Label must contain letters or numbers.');
        abort_if(
            VisitOutcome::where('value', $value)->exists(),
            422,
            "An outcome with the value \"{$value}\" already exists."
        );

        $outcome = VisitOutcome::create([
            'value'      => $value,
            'label'      => $data['label'],
            'color'      => $data['color'] ?? 'slate',
            'sort_order' => (int) (VisitOutcome::max('sort_order') + 1),
            'is_active'  => true,
        ]);

        return response()->json($outcome, 201);
    }

    public function update(Request $request, VisitOutcome $outcome): JsonResponse
    {
        $data = $request->validate([
            'label'      => 'sometimes|required|string|max:80',
            'color'      => ['sometimes', Rule::in(VisitOutcome::COLORS)],
            'sort_order' => 'sometimes|integer|min:0',
            'is_active'  => 'sometimes|boolean',
        ]);

        $outcome->update($data);

        return response()->json($outcome->fresh());
    }

    /**
     * Delete an outcome. Blocked while visits still reference it — those
     * reports would lose their labels; deactivate instead to hide it from
     * new checkouts while keeping history intact.
     */
    public function destroy(VisitOutcome $outcome): JsonResponse
    {
        $inUse = ClientVisit::where('outcome', $outcome->value)->count();
        abort_if(
            $inUse > 0,
            409,
            "\"{$outcome->label}\" is used by {$inUse} visit(s). Deactivate it instead of deleting."
        );

        $outcome->delete();

        return response()->json(['ok' => true]);
    }
}
