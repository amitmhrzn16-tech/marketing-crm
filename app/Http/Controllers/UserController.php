<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query()->orderBy('id', 'desc');

        if ($role = $request->query('role')) {
            $query->where('role', $role);
        }
        if ($q = $request->query('q')) {
            $query->where(function ($w) use ($q) {
                $w->where('name',  'like', "%{$q}%")
                  ->orWhere('email','like', "%{$q}%");
            });
        }

        return response()->json($query->paginate(50));
    }

    public function permissionsCatalog(): JsonResponse
    {
        return response()->json(User::PERMISSIONS);
    }

    /**
     * Lightweight user list for "assigned to" / "created by" filter dropdowns.
     * Returns only id, name, role, avatar_url and excludes inactive users.
     * Available to any authenticated user (admin doesn't need to gate this —
     * sales_marketing also needs to filter leads/clients by team member).
     */
    public function assignees(): JsonResponse
    {
        return response()->json(
            User::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'role', 'avatar_url'])
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, creating: true);
        $user = User::create($data);
        return response()->json($user, 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $this->validated($request, creating: false);

        if (empty($data['password'] ?? null)) {
            unset($data['password']);
        }

        $user->update($data);
        return response()->json($user);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return response()->json(['error' => 'You cannot delete your own account.'], 422);
        }

        $user->delete();
        return response()->json(['ok' => true]);
    }

    private function validated(Request $request, bool $creating): array
    {
        $userId = $request->route('user')?->id;

        $rules = [
            'name'        => ($creating ? 'required' : 'sometimes') . '|string|max:120',
            'email'       => [$creating ? 'required' : 'sometimes', 'email',
                              Rule::unique('users', 'email')->ignore($userId)],
            'password'    => ($creating ? 'required' : 'sometimes') . '|nullable|string|min:8',
            'role'        => [$creating ? 'required' : 'sometimes',
                              Rule::in(array_column(UserRole::cases(), 'value'))],
            'is_active'      => ($creating ? 'boolean' : 'sometimes|boolean'),
            'permissions'    => 'nullable|array',
            'monthly_target' => 'sometimes|numeric|min:0',
        ];

        // Only allow known permission keys, coerce values to booleans.
        foreach (array_keys(User::PERMISSIONS) as $key) {
            $rules["permissions.{$key}"] = 'nullable|boolean';
        }

        $data = $request->validate($rules);

        if (array_key_exists('permissions', $data) && is_array($data['permissions'])) {
            $data['permissions'] = array_intersect_key(
                $data['permissions'],
                User::PERMISSIONS
            );
        }

        return $data;
    }
}
