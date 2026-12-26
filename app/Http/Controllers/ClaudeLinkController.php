<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ClaudeChange;
use App\Models\ClaudeLink;
use App\Support\ClaudeTools;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Connections > Claude: make a connector, let it change things, take it back. Admins only. */
class ClaudeLinkController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'address' => url('/api/mcp'),
            'links' => ClaudeLink::with('user:id,name')->latest('id')->get()->map(fn (ClaudeLink $l) => $l->only(['id', 'name', 'may_change', 'last_used_at', 'created_at']) + ['whose' => $l->user?->name]),
            'reads' => ClaudeTools::titles(false), 'changes' => ClaudeTools::titles(true),
            'done' => ClaudeChange::with('user:id,name')->latest('id')->limit(10)->get()->map(fn (ClaudeChange $c) => $c->only(['id', 'what', 'created_at']) + ['whose' => $c->user?->name]),
        ]);
    }

    /** The person comes from the sign-in, never from the request: nobody makes a key that speaks as another. */
    public function store(Request $request): JsonResponse
    {
        [$link, $key] = ClaudeLink::issue($request->user(), $request->validate(['name' => ['required', 'string', 'max:60']])['name']);

        return response()->json(['key' => $key, 'made' => $link->id] + $this->index()->getData(true), 201);
    }

    public function update(Request $request, ClaudeLink $link): JsonResponse
    {
        $link->update($request->validate(['may_change' => ['required', 'boolean']]));

        return $this->index();
    }

    public function destroy(ClaudeLink $link): JsonResponse
    {
        $link->delete();

        return $this->index();
    }
}
