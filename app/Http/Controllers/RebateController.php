<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Rebates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Vendors' monthly rebates, for admins: the month as accounting works it out, and the amounts, set there. */
class RebateController extends Controller
{
    public function __construct(private readonly Rebates $rebates) {}

    /** GET /admin/rebates?month=2026-12 */
    public function index(Request $request): JsonResponse
    {
        [$status, $answer] = $this->rebates->month($this->month($request));

        return response()->json($answer, $status);
    }

    /** PUT /admin/rebates/amounts: for every vendor */
    public function amounts(Request $request): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer'], 'unit' => ['required', 'in:parcel,percent'], 'steps' => ['present', 'array', 'max:8'],
            'steps.*.from' => ['required', 'integer', 'min:1'], 'steps.*.rate' => ['required', 'numeric', 'min:0']]);

        return $this->set($request, '/amounts', $data);
    }

    /** PUT /admin/rebates/vendor: one vendor's own amount, or none to have the same as everybody */
    public function vendor(Request $request): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer'], 'vendor' => ['required', 'string', 'max:255'], 'unit' => ['nullable', 'in:parcel,percent'], 'rate' => ['nullable', 'numeric', 'min:0']]);

        return $this->set($request, '/vendor', $data);
    }

    private function set(Request $request, string $path, array $data): JsonResponse
    {
        [$status, $answer] = $this->rebates->set($path, $data + ['by' => $request->user()->name], $this->month($request));

        return response()->json($answer, $status);
    }

    private function month(Request $request): ?string
    {
        return $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;
    }
}
