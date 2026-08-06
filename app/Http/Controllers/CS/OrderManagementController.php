<?php

namespace App\Http\Controllers\CS;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderManagementController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $status = ['draft', 'pending', 'approved', 'received', 'cancelled'];

        $query = Order::query();

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->search($term)->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$term}%"));
            });
        }

        if ($request->filled('status') && in_array($request->status, $status)) {
            if ($request->status === 'draft') {
                $query->where('status', 'draft')
                      ->whereHas('user', function ($q) use ($user) {
                          $q->where('assigned_cs_id', $user->id)
                            ->orWhereNull('assigned_cs_id');
                      });
            } else {
                $query->where('status', $request->status)->where('handler_id', $user->id);
            }
        } else {
            $query->where(function ($q) use ($user, $status) {
                $q->where(function ($sq) use ($user, $status) {
                    $sq->whereIn('status', array_diff($status, ['draft']))
                       ->where('handler_id', $user->id);
                })
                ->orWhere(function ($sq) use ($user) {
                    $sq->where('status', 'draft')
                       ->whereHas('user', function ($uq) use ($user) {
                           $uq->where('assigned_cs_id', $user->id)
                              ->orWhereNull('assigned_cs_id');
                       });
                });
            });
        }

        // 🚀 NEW: Expected Delivery Date Filters
        if ($request->filled('expected_start')) {
            $query->whereDate('expected_delivery_date', '>=', $request->expected_start);
        }
        if ($request->filled('expected_end')) {
            $query->whereDate('expected_delivery_date', '<=', $request->expected_end);
        }

        // Existing Created At Filters (Assuming standard start_date / end_date)
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $myOrders = $query->latest()->paginate(15)->withQueryString();

        return view('cs.orders.index', compact('myOrders', 'status'));
    }

    public function queue(Request $request)
    {
        $query = Order::where('status', 'pending')->whereNull('handler_id');

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->search($term)->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$term}%"));
            });
        }

        if ($request->filled('expected_start')) {
            $query->whereDate('expected_delivery_date', '>=', $request->expected_start);
        }
        if ($request->filled('expected_end')) {
            $query->whereDate('expected_delivery_date', '<=', $request->expected_end);
        }

        $unassigned = $query->latest()->paginate(15)->withQueryString();

        return view('cs.orders.queue', compact('unassigned'));
    }

    public function show(Order $order)
    {
        $order->load(['items.item', 'items.uom', 'user.company', 'handler', 'statusHistory.changer']);
        $placeOrderDate = $order->created_at;
        $currentUser = auth()->user();

        $targetRoles = ['admin', 'cs_leader', 'cs_staff'];

        if ($currentUser->hasRole('cs_staff') && !$currentUser->hasAnyRole(['admin', 'cs_leader'])) {
            $targetRoles = ['cs_leader'];
        }

        $staffQuery = User::role($targetRoles)->where('status', 'active');

        if ($order->handler_id) {
            $staffQuery->where('id', '!=', $order->handler_id);
        }

        $eligibleStaff = $staffQuery->orderBy('name')->get();

        return view('cs.orders.show', compact('order', 'eligibleStaff', 'placeOrderDate'));
    }

    public function handover(Request $request, Order $order)
    {
        $request->validate([
            'new_handler_id' => 'required|exists:users,id',
            'handover_reason' => 'required|string|max:500',
        ]);

        if (in_array($order->status, ['received', 'cancelled'])) {
            return redirect()->back()->with('error', 'Orders that are already Received or Cancelled cannot be transferred.');
        }

        if ($order->handler_id == $request->new_handler_id) {
            return redirect()->back()->with('error', 'Action Denied: You cannot transfer this order to the staff member who is already currently handling it.');
        }

        $oldHandlerName = $order->handler->name ?? 'Unassigned';
        $newHandler = User::findOrFail($request->new_handler_id);

        if ($order->handler_id != auth()->id() && !auth()->user()->hasAnyRole(['admin', 'cs_leader'])) {
            abort(403, 'Unauthorized handover attempt.');
        }

        $order->status_change_reason = "Transferred to {$newHandler->name}. Reason: " . $request->handover_reason;
        $order->update(['handler_id' => $newHandler->id]);

        activity('order')
            ->performedOn($order)
            ->causedBy(auth()->user())
            ->log("Order handed over from {$oldHandlerName} to {$newHandler->name}. Reason: {$request->handover_reason}");

        return redirect()->back()->with('success', "Order handed over to {$newHandler->name}.");
    }

    public function claim(Order $order)
    {
        if ($order->handler_id) {
            return redirect()->back()->with('error', 'This order has already been claimed.');
        }

        DB::transaction(function () use ($order) {
            $order->update(['handler_id' => auth()->id()]);
            $customer = $order->user;

            if (auth()->user()->can('auto_bind_customer')) {
                if (is_null($customer->assigned_cs_id)) {
                    $customer->update(['assigned_cs_id' => auth()->id()]);
                }

                if ($customer->company) {
                    $company = $customer->company;
                    $hq = $company->parent_id ? $company->parent : $company;
                    $clusterCompanyIds = array_merge([$hq->id], $hq->branches()->pluck('id')->toArray());

                    User::whereIn('company_id', $clusterCompanyIds)
                        ->whereNull('assigned_cs_id')
                        ->update(['assigned_cs_id' => auth()->id()]);

                    activity('user_assignment')
                        ->performedOn($hq)
                        ->causedBy(auth()->user())
                        ->log("Entire HQ Cluster ({$hq->company_name} and branches) users assigned to CS: " . auth()->user()->name);
                } else {
                    activity('user_assignment')
                        ->performedOn($customer)
                        ->causedBy(auth()->user())
                        ->log("Customer ({$customer->name}) assigned to CS: " . auth()->user()->name);
                }
            }
        });

        activity('order')
            ->performedOn($order)
            ->causedBy(auth()->user())
            ->log('Order claimed by CS Staff');

        return redirect()->route('dashboard')->with('success', "Order ({$order->order_number}) has been claimed.");
    }

    public function approve(Order $order)
    {
        $this->authorizeAction($order);

        DB::transaction(function () use ($order) {
            foreach ($order->items as $orderItem) {
                $uom = $orderItem->uom;

                $orderItem->update([
                    'snapshot_name' => $orderItem->item->name,
                    'snapshot_uom_name' => $uom?->uom_name ?? 'Unit',
                    'snapshot_uom_rate' => $uom?->rate_qty ?? 1,
                    'price_at_order' => $uom->price,
                ]);
            }
            $order->update(['status' => 'approved']);
        });

        return redirect()->back()->with('success', 'Order approved and Pure UOM prices snapshotted.');
    }

    public function cancellationRequests(Request $request)
    {
        $query = Order::where('status', 'cancellation_requested')->with(['user.company', 'handler', 'cancellationRequester']);

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->search($term)->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$term}%"));
            });
        }

        $requests = $query->latest()->paginate(15)->withQueryString();

        return view('cs.orders.cancellations', compact('requests'));
    }

    public function cancel(\App\Http\Requests\CS\CancelOrderRequest $request, Order $order)
    {
        $user = auth()->user();
        $this->authorizeAction($order);

        if ($order->status === 'received') {
            return redirect()->back()->with('error', 'Operation Denied: Orders that are already received cannot be cancelled.');
        }

        if ($order->status === 'approved' && $user->hasRole('cs_staff')) {
            $order->status_change_reason = $request->cancellation_reason;

            $order->update([
                'status' => 'cancellation_requested',
                'cancellation_requested_by' => $user->id,
                'cancellation_request_reason' => $request->cancellation_reason,
            ]);

            return redirect()->route('office.orders.show', $order)->with('success', 'Cancellation request submitted for manager approval.');
        }

        if ($order->status === 'cancellation_requested' && $user->hasRole('cs_staff')) {
            abort(403, 'Unauthorized: CS Staff cannot finalize cancellation requests.');
        }

        $managerNote = $request->filled('cancellation_reason') ? ' Note: ' . $request->cancellation_reason : '';

        if ($request->input('action') === 'reject') {
            $order->status_change_reason = 'Cancellation Denied.' . $managerNote;

            $order->update([
                'status' => 'approved',
                'cancellation_requested_by' => null,
                'cancellation_request_reason' => null,
            ]);

            return redirect()->route('office.orders.show', $order)->with('success', 'Request rejected. Order reverted back to Approved status.');
        }

        $order->status_change_reason = 'Cancellation Approved.' . $managerNote;

        $order->update([
            'status' => 'cancelled',
            'cancellation_reason' => $request->cancellation_reason ?? $order->cancellation_request_reason,
            'cancellation_requested_by' => $order->cancellation_requested_by ?? $user->id,
        ]);

        return redirect()->route('office.orders.index')->with('success', 'Order has been permanently cancelled.');
    }

    public function updateStatus(Request $request, Order $order)
    {
        if ($order->handler_id != auth()->id() && !auth()->user()->hasAnyRole(['admin', 'cs_leader'])) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => 'required|in:pending,approved,received',
            'internal_notes' => 'nullable|string',
        ]);

        $updateData = ['status' => $request->status];

        if ($request->filled('internal_notes')) {
            if (!in_array($order->status, ['pending', 'approved'])) {
                return redirect()->back()->with('error', 'Cannot add remarks once the order has passed the approved stage.');
            }

            $rawNotes = $order->internal_notes;
            $currentNotes = [];

            if (!empty($rawNotes)) {
                $decoded = json_decode($rawNotes, true);
                if (is_string($decoded)) {
                    $decoded = json_decode($decoded, true);
                }

                if (is_array($decoded)) {
                    $currentNotes = $decoded;
                } else {
                    $currentNotes = [
                        [
                            'user' => 'Legacy Record',
                            'role' => 'System',
                            'note' => $rawNotes,
                            'time' => $order->updated_at->format('d M Y | H:i'),
                        ],
                    ];
                }
            }

            $cleaned = [];
            foreach ($currentNotes as $note) {
                if (($note['user'] === 'Legacy Record' || $note['user'] === 'Previous Record') && is_string($note['note'])) {
                    $trimNote = trim($note['note']);
                    if (str_starts_with($trimNote, '[') && str_ends_with($trimNote, ']')) {
                        $parsedNested = json_decode($trimNote, true);
                        if (is_array($parsedNested)) {
                            $cleaned = array_merge($cleaned, $parsedNested);
                            continue;
                        }
                    }
                }
                $cleaned[] = $note;
            }
            $currentNotes = $cleaned;

            $currentNotes[] = [
                'user' => auth()->user()->name,
                'role' => auth()->user()->roles->first()->name ?? 'Staff',
                'note' => $request->internal_notes,
                'time' => now()->format('d M Y | H:i'),
            ];

            $updateData['internal_notes'] = json_encode($currentNotes);
        }

        $order->update($updateData);

        activity('order')
            ->performedOn($order)
            ->causedBy(auth()->user())
            ->log("Order updated (Status: {$request->status})");

        return redirect()->back()->with('success', 'Order update processed successfully.');
    }

    public function history(Request $request)
    {
        $user = auth()->user();
        $status = ['draft', 'pending', 'approved', 'received', 'cancelled'];

        $query = Order::where('handler_id', $user->id);

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->search($term)->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$term}%"));
            });
        }

        if ($request->filled('status') && in_array($request->status, $status)) {
            $query->where('status', $request->status);
        }

        if ($request->filled('expected_start')) {
            $query->whereDate('expected_delivery_date', '>=', $request->expected_start);
        }
        if ($request->filled('expected_end')) {
            $query->whereDate('expected_delivery_date', '<=', $request->expected_end);
        }

        $history = $query->latest()->paginate(15)->withQueryString();

        return view('cs.orders.history', compact('history', 'status'));
    }

    private function authorizeAction(Order $order): void
    {
        $user = auth()->user();

        if ($user->hasAnyRole(['admin', 'cs_leader'])) {
            return;
        }

        if ($order->handler_id != $user->id) {
            abort(403, 'Read-Only Mode: You are not the assigned handler for this order.');
        }
    }

    public function allOrders(Request $request)
    {
        if (!auth()->user()->hasAnyRole(['admin', 'cs_leader'])) {
            abort(403, 'Unauthorized: Master oversight restricted to Leadership.');
        }

        $status = ['draft', 'pending', 'approved', 'received', 'cancelled', 'cancellation_requested'];

        $query = Order::with(['user.company', 'handler']);

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->search($term)->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$term}%"))->orWhereHas('handler', fn($h) => $h->where('name', 'like', "%{$term}%"));
            });
        }

        if ($request->filled('status') && in_array($request->status, $status)) {
            $query->where('status', $request->status);
        }

        // 🚀 NEW: Expected Delivery Date Filters for Master View
        if ($request->filled('expected_start')) {
            $query->whereDate('expected_delivery_date', '>=', $request->expected_start);
        }
        if ($request->filled('expected_end')) {
            $query->whereDate('expected_delivery_date', '<=', $request->expected_end);
        }

        // Existing Created At Filters
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $allOrders = $query->latest()->paginate(15)->withQueryString();

        return view('cs.orders.all', compact('allOrders', 'status'));
    }

    public function pdf(\App\Models\Order $order)
    {
        $order->load(['user.company', 'items.item', 'items.uom']);
        $pdf = app('dompdf.wrapper')->loadView('cs.orders.pdf', compact('order'));
        $filename = 'Stock_Order_' . $order->order_number . '.pdf';
        return $pdf->stream($filename);
    }

    public function stockOrder(\App\Models\Order $order)
    {
        $order->load(['user.company', 'items.item', 'items.uom']);
        $pdf = app('dompdf.wrapper')->loadView('cs.orders.stock-order', compact('order'));
        $filename = 'Stock_Order_' . $order->order_number . '.pdf';
        return $pdf->download($filename);
    }
}