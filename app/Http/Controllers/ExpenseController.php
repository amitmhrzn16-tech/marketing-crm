<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Expense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    private const CATEGORIES = ['sms', 'email', 'whatsapp', 'ads', 'gifts', 'travel', 'meal', 'transport', 'other'];

    public function index(Request $request): JsonResponse
    {
        $u = $request->user();
        $q = Expense::query()
            ->with(['user:id,name,email', 'approver:id,name', 'client:id,name', 'message:id,channel'])
            ->orderByDesc('id');

        // Non-admins only see their own.
        if ($u->role !== UserRole::Admin) {
            $q->where('user_id', $u->id);
        } elseif ($uid = $request->query('user_id')) {
            $q->where('user_id', $uid);
        }
        if ($s = $request->query('status'))   $q->where('status', $s);
        if ($c = $request->query('category')) $q->where('category', $c);

        return response()->json($q->paginate(100));
    }

    public function summary(Request $request): JsonResponse
    {
        $u = $request->user();
        $base = Expense::query();
        if ($u->role !== UserRole::Admin) {
            $base->where('user_id', $u->id);
        }

        $byStatus = (clone $base)->selectRaw('status, SUM(amount) as total, COUNT(*) as rows')
            ->groupBy('status')->get()->keyBy('status');

        $byCategory = (clone $base)->where('status', 'approved')
            ->selectRaw('category, SUM(amount) as total, SUM(quantity) as qty')
            ->groupBy('category')->get()->keyBy('category');

        $byUser = $u->role === UserRole::Admin
            ? Expense::query()
                ->join('users', 'users.id', '=', 'expenses.user_id')
                ->where('expenses.status', 'approved')
                ->selectRaw('users.id, users.name, SUM(expenses.amount) as total, SUM(expenses.quantity) as qty')
                ->groupBy('users.id', 'users.name')
                ->orderByDesc('total')
                ->get()
            : collect();

        return response()->json([
            'by_status'   => $byStatus,
            'by_category' => $byCategory,
            'by_user'     => $byUser,
            'rates'       => config('services.message_rates'),
            'categories'  => self::CATEGORIES,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_id'    => 'nullable|exists:clients,id',
            'category'     => ['required', Rule::in(self::CATEGORIES)],
            'quantity'     => 'required|integer|min:1',
            'unit_amount'  => 'required|numeric|min:0',
            'description'  => 'nullable|string|max:500',
            'incurred_on'  => 'nullable|date',
        ]);
        $data['user_id'] = $request->user()->id;
        $data['amount']  = round($data['quantity'] * $data['unit_amount'], 2);
        $data['source']  = 'manual';
        $data['status']  = 'pending';
        $data['incurred_on'] = $data['incurred_on'] ?? now()->toDateString();

        $e = Expense::create($data);
        return response()->json($e->load(['user:id,name', 'client:id,name']), 201);
    }

    public function update(Request $request, Expense $expense): JsonResponse
    {
        $u = $request->user();
        abort_if(
            $expense->user_id !== $u->id && $u->role !== UserRole::Admin,
            403,
            'Not your expense.'
        );
        abort_if($expense->status === 'approved' && $u->role !== UserRole::Admin, 422, 'Approved expense is locked.');

        $data = $request->validate([
            'category'    => ['sometimes', Rule::in(self::CATEGORIES)],
            'quantity'    => 'sometimes|integer|min:1',
            'unit_amount' => 'sometimes|numeric|min:0',
            'description' => 'nullable|string|max:500',
            'incurred_on' => 'nullable|date',
        ]);
        $expense->fill($data);
        $expense->amount = round($expense->quantity * $expense->unit_amount, 2);
        $expense->save();

        return response()->json($expense->fresh(['user:id,name', 'client:id,name']));
    }

    public function approve(Request $request, Expense $expense): JsonResponse
    {
        $this->ensureAdmin($request);
        $expense->update([
            'status'      => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);
        return response()->json($expense->fresh(['user:id,name', 'approver:id,name']));
    }

    public function reject(Request $request, Expense $expense): JsonResponse
    {
        $this->ensureAdmin($request);
        $data = $request->validate(['rejection_reason' => 'nullable|string|max:500']);
        $expense->update([
            'status'           => 'rejected',
            'approved_by'      => $request->user()->id,
            'approved_at'      => now(),
            'rejection_reason' => $data['rejection_reason'] ?? null,
        ]);
        return response()->json($expense->fresh(['user:id,name', 'approver:id,name']));
    }

    public function destroy(Request $request, Expense $expense): JsonResponse
    {
        $u = $request->user();
        abort_if(
            $expense->user_id !== $u->id && $u->role !== UserRole::Admin,
            403,
            'Not your expense.'
        );
        abort_if($expense->status === 'approved' && $u->role !== UserRole::Admin, 422, 'Approved expense is locked.');
        $expense->delete();
        return response()->json(['ok' => true]);
    }

    private function ensureAdmin(Request $request): void
    {
        abort_unless($request->user()->role === UserRole::Admin, 403, 'Admins only.');
    }
}
