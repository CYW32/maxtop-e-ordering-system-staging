<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderHistoryController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $company = $user->company;
        $branches = collect();

        // 1. Base Query: Exclude drafts and eager load company relationship
        $query = Order::with('company')->where('status', '!=', 'draft');

        // 2. HQ vs Branch visibility logic (WITH LEGACY DATA FALLBACK)
        if ($company && $company->isHq()) {
            $branches = collect([$company])->merge($company->branches()->where('status', 'active')->get());
            $branchIds = $branches->pluck('id')->toArray();

            $query->where(function ($q) use ($branchIds, $user) {
                $q->whereIn('company_id', $branchIds)->orWhere('user_id', $user->id);
            });
        } else {
            $query->where(function ($q) use ($company, $user) {
                $q->where('company_id', $company->id ?? $user->company_id)->orWhere('user_id', $user->id);
            });
        }

        if ($request->filled('branch_id')) {
            $query->where('company_id', $request->branch_id);
        }

        $orders = $query->latest()->paginate(10)->withQueryString();

        return view('customer.orders.index', compact('orders', 'branches', 'company'));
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
