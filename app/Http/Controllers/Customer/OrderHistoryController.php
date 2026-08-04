<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;

class OrderHistoryController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $company = $user->company;
        $branches = collect();
        $users = collect(); // NEW: Collection to hold sub-users for the filter

        // 1. Base Query: Exclude drafts and eager load company relationship
        $query = Order::with('company')->where('status', '!=', 'draft');

        // 2. HQ vs Branch visibility logic (WITH LEGACY DATA FALLBACK)
        if ($company && $company->isHq()) {
            $branches = collect([$company])->merge($company->branches()->where('status', 'active')->get());
            $branchIds = $branches->pluck('id')->toArray();

            // NEW: Fetch all users under this HQ cluster for the filter dropdown
            $users = User::whereIn('company_id', $branchIds)->orderBy('name')->get();

            $query->where(function ($q) use ($branchIds, $user) {
                $q->whereIn('company_id', $branchIds)->orWhere('user_id', $user->id);
            });
        } else {
            $query->where(function ($q) use ($company, $user) {
                $q->where('company_id', $company->id ?? $user->company_id)->orWhere('user_id', $user->id);
            });
        }

        // --- APPLY FILTERS ---

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'like', "%{$term}%")
                  ->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$term}%"));
            });
        }

        if ($request->filled('branch_id')) {
            $query->where('company_id', $request->branch_id);
        }

        // NEW: Apply User Filter
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Added functionality for your Date filters
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $orders = $query->latest()->paginate(10)->withQueryString();

        return view('customer.orders.index', compact('orders', 'branches', 'company', 'users'));
    }

    public function show(Order $order)
    {
        // Security: Ensure user is allowed to view this order
        $user = auth()->user();
        $isHq = $user->company && $user->company->isHq();
        $allowedCompanyIds = $isHq
            ? collect([$user->company_id])
                ->merge($user->company->branches()->pluck('id'))
                ->toArray()
            : [$user->company_id];

        // Check if the order belongs to an allowed company OR if the user created it (legacy fallback)
        if (!in_array($order->company_id, $allowedCompanyIds) && $order->user_id !== $user->id) {
            abort(403, 'Unauthorized access to this order.');
        }

        $order->load(['items.item', 'items.uom', 'company']);

        return view('customer.orders.show', compact('order'));
    }
}