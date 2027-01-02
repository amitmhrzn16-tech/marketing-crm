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

    /** PUT /admin/rebates/amounts: for every chosen vendor */
    public function amounts(Request $request): JsonResponse
    {
        $amount = ['required', 'numeric', 'min:0'];
        $data = $request->validate(['version' => ['required', 'integer'], 'unit' => ['required', 'in:parcel,percent,fixed'], 'steps' => ['present', 'array', 'max:8'],
            'steps.*.from' => ['required', 'integer', 'min:1'], 'steps.*.inside' => $amount, 'steps.*.branch' => $amount, 'steps.*.home' => $amount]);

        return $this->set($request, '/amounts', $data);
    }

    /** PUT /admin/rebates/vendor: one vendor's own amounts, or null for the standard ones */
    public function vendor(Request $request): JsonResponse
    {
        $amount = ['required', 'numeric', 'min:0'];
        $data = $request->validate(['version' => ['required', 'integer'], 'vendor' => ['required', 'string', 'max:255'], 'own' => ['present', 'nullable', 'array'],
            'own.unit' => ['exclude_if:own,null', 'required', 'in:parcel,percent,fixed'], 'own.steps' => ['exclude_if:own,null', 'required', 'array', 'max:8'],
            'own.steps.*.from' => ['required', 'integer', 'min:1'], 'own.steps.*.inside' => $amount, 'own.steps.*.branch' => $amount, 'own.steps.*.home' => $amount]);

        return $this->set($request, '/vendor', $data);
    }

    /** PUT /admin/rebates/vendors: which vendors get a rebate, by name */
    public function vendors(Request $request): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer'], 'vendors' => ['required', 'array', 'max:500'], 'vendors.*' => ['required', 'string', 'max:255'], 'on' => ['required', 'boolean']]);

        return $this->set($request, '/vendors', $data);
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
