<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        if ($user->hasAnyRole(['admin', 'cs_leader', 'cs_staff'])) {

            $viewMode = $request->query('view', 'mine');

            if ($viewMode === 'all' && !$user->hasAnyRole(['admin', 'cs_leader'])) {
                $viewMode = 'mine';
            }

            if ($viewMode === 'all') {
                $baseQuery = Order::query();
            } else {
                $baseQuery = Order::assignedTo($user);
            }

            $stats = [
                'All Orders' => (clone $baseQuery)->count(),
                'Pending' => (clone $baseQuery)->where('status', 'pending')->count(),
                'Approved' => (clone $baseQuery)->where('status', 'approved')->count(),
                'Received' => (clone $baseQuery)->where('status', 'received')->count(),
                'Cancelled' => (clone $baseQuery)->where('status', 'cancelled')->count(),
            ];

            $ongoingPendingCount = Order::where('handler_id', $user->id)
                ->where('status', 'pending')
                ->count();

            return view('cs.orders.dashboard', compact('stats', 'viewMode', 'ongoingPendingCount'));
        }

        return view('dashboard');
    }
}