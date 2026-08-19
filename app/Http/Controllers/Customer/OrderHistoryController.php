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

        $query = \App\Models\Order::with(['company', 'user', 'items'])->where('status', '!=', 'draft');

        $hqBranches = collect();
        $users = collect();

        if ($company && $company->isHq()) {
            // HQ View: All network orders (HQ + branches)
            $networkIds = collect([$company->id])
                ->merge($company->branches()->pluck('id'))
                ->toArray();
            $query->whereIn('company_id', $networkIds);

            $hqBranches = $company->branches()->where('status', 'active')->get();

            // Fetch all users belonging to this HQ network so the dropdown can populate them
            $users = \App\Models\User::whereIn('company_id', $networkIds)->get();

            // Apply Branch filter if selected
            if ($request->filled('branch_id')) {
                $query->where('company_id', $request->branch_id);
            }

            // Apply User filter if selected
            if ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }
        } else {
            // Branch View: Strictly isolated to their own user ID and company ID
            $query->where('company_id', $company->id ?? $user->company_id)->where('user_id', $user->id);
        }

        if ($request->filled('search')) {
            $query->where('order_number', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('status') && $request->status !== 'All Statuses') {
            $query->where('status', strtolower($request->status));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $orders = $query->orderBy('created_at', 'desc')->paginate(10);

        return view('customer.orders.index', compact('orders', 'company', 'hqBranches', 'users'));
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
