<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\AddToCartRequest;
use App\Models\Item;
use App\Models\OrderItem;
use Illuminate\Http\Request;

class ReservationController extends Controller
{
    /**
     * View the current draft contents.
     */
    public function index()
    {
        $user = auth()->user();
        $draft = $user->currentDraft();
        $company = $user->company;
        $branches = collect();
        $lockedBranchIds = [];

        if ($company && $company->isHq()) {
            $branches = collect([$company])->merge($company->branches()->where('status', 'active')->get());

            // STRICT FIX: Added 'orders.' and 'users.' prefixes to prevent ambiguity
            $lockedBranchIds = \App\Models\Order::whereIn('orders.company_id', $branches->pluck('id'))
                ->where('orders.status', 'pending')
                ->whereHas('user', function ($q) use ($company) {
                    $q->where('users.company_id', $company->id);
                })
                ->pluck('orders.company_id')
                ->toArray();
        } else {
            $branchId = $company->id ?? $user->company_id;
            if ($branchId) {
                // STRICT FIX: Added 'orders.' and 'users.' prefixes
                $hasPending = \App\Models\Order::where('orders.company_id', $branchId)
                    ->where('orders.status', 'pending')
                    ->whereHas('user', function ($q) use ($branchId) {
                        $q->where('users.company_id', $branchId);
                    })
                    ->exists();

                if ($hasPending) {
                    $lockedBranchIds = [$branchId];
                }
            }
        }

        $items = $draft
            ? $draft
                ->items()
                ->with(['item', 'uom'])
                ->get()
            : collect();

        return view('customer.reservation.index', compact('draft', 'items', 'company', 'branches', 'lockedBranchIds'));
    }

    /**
     * Submit the reservation, moving it from Draft to Pending status.
     */
    public function submit(Request $request)
    {
        $user = auth()->user();
        $draft = $user->currentDraft();
        $company = $user->company;

        if (!$draft || $draft->items()->count() === 0) {
            return redirect()->back()->with('error', 'Your reservation is empty.');
        }

        $selectedBranches = [];

        // 🚀 NEW: Base validation for all users (HQ and Branches)
        $rules = [
            'expected_delivery_date' => 'required|date|after_or_equal:today',
        ];
        $messages = [
            'expected_delivery_date.required' => 'Please select an expected delivery date before submitting.',
            'expected_delivery_date.after_or_equal' => 'The expected delivery date cannot be in the past.',
        ];

        if ($company && $company->isHq()) {
            // Append HQ specific rules
            $rules['branch_ids'] = 'required|array|min:1';
            $rules['branch_ids.*'] = 'exists:companys,id';
            $messages['branch_ids.required'] = 'Please select at least one branch to submit this order.';
            
            $request->validate($rules, $messages);
            
            $selectedBranches = $request->input('branch_ids');

            $allowedIds = collect([$company->id])
                ->merge($company->branches()->pluck('id'))
                ->toArray();

            foreach ($selectedBranches as $bId) {
                if (!in_array($bId, $allowedIds)) {
                    return redirect()->back()->with('error', 'Unauthorized branch selection.');
                }
            }
        } else {
            // Validate just the delivery date for non-HQ users
            $request->validate($rules, $messages);
            $selectedBranches = [$company->id ?? $user->company_id];
        }

        $failedBranches = [];
        $orderingCompanyId = $company->id ?? $user->company_id;

        foreach ($selectedBranches as $branchId) {
            if (!$branchId) {
                continue;
            }

            // STRICT FIX: Added 'orders.' and 'users.' prefixes
            $existingOrder = \App\Models\Order::where('orders.company_id', $branchId)
                ->where('orders.status', 'pending')
                ->whereHas('user', function ($q) use ($orderingCompanyId) {
                    $q->where('users.company_id', $orderingCompanyId);
                })
                ->exists();

            if ($existingOrder) {
                $branch = \App\Models\Company::find($branchId);
                $failedBranches[] = $branch->company_name ?? 'Branch ID: ' . $branchId;
            }
        }

        if (count($failedBranches) > 0) {
            return redirect()
                ->back()
                ->with('error', 'A pending order already exists for: ' . implode(', ', $failedBranches) . '. Please wait for it to be Approved before placing a new one.');
        }

        $assignedHandler = $user->assigned_cs_id ? $user->assigned_cs_id : null;
        $orderNumbers = [];
        $isFirst = true;

        foreach ($selectedBranches as $branchId) {
            $orderNumber = 'ORD-' . strtoupper(uniqid());
            $orderNumbers[] = $orderNumber;

            // SNAPSHOT LOGIC: Capture branch details at the exact moment of submission
            $branch = \App\Models\Company::find($branchId);
            $snapshotAddress = $branch->delivery_address ?? $branch->address;
            $snapshotPicName = $branch->pic_name;
            $snapshotPicContact = $branch->pic_phone ?? $branch->pic_contact;

            if ($isFirst) {
                $draft->update([
                    'company_id' => $branchId,
                    'status' => 'pending',
                    'handler_id' => $assignedHandler,
                    'order_number' => $orderNumber,
                    'created_at' => now(),
                    // Save snapshots
                    'delivery_address_snapshot' => $snapshotAddress,
                    'pic_name_snapshot' => $snapshotPicName,
                    'pic_contact_snapshot' => $snapshotPicContact,
                    // 🚀 NEW: Save Expected Delivery Date
                    'expected_delivery_date' => $request->expected_delivery_date,
                ]);

                activity('order')->performedOn($draft)->causedBy($user)->log('Customer submitted reservation for review');
                $isFirst = false;
            } else {
                $newOrder = $draft->replicate();
                $newOrder->company_id = $branchId;
                $newOrder->order_number = $orderNumber;
                $newOrder->created_at = now();
                // Save snapshots for cloned orders
                $newOrder->delivery_address_snapshot = $snapshotAddress;
                $newOrder->pic_name_snapshot = $snapshotPicName;
                $newOrder->pic_contact_snapshot = $snapshotPicContact;
                // 🚀 NEW: Save Expected Delivery Date
                $newOrder->expected_delivery_date = $request->expected_delivery_date;
                $newOrder->save();

                foreach ($draft->items as $item) {
                    $newItem = $item->replicate();
                    $newItem->order_id = $newOrder->id;
                    $newItem->save();
                }

                activity('order')->performedOn($newOrder)->causedBy($user)->log('Customer submitted reservation for review');
            }
        }

        return redirect()
            ->route('dashboard')
            ->with('success', 'Order(s) (' . implode(', ', $orderNumbers) . ') submitted successfully');
    }

    /**
     * Fulfills Addendum 5.a: Normalizes UOM placeholders for DB integrity.
     */
    public function store(AddToCartRequest $request)
    {
        $user = auth()->user();
        $draft = $user->getOrCreateDraft();

        // ARCHITECTURE FIX: Direct UOM ID usage (normalization removed)
        $uomId = $request->uom_id;

        $orderItem = $draft
            ->items()
            ->where('item_id', $request->request->get('item_id'))
            ->where('uom_id', $uomId)
            ->first();

        if ($orderItem) {
            $orderItem->increment('quantity', $request->quantity);
        } else {
            $item = Item::findOrFail($request->item_id);
            $draft->items()->create([
                'item_id' => $item->id,
                'uom_id' => $uomId,
                'snapshot_name' => $item->name,
                'quantity' => $request->quantity,
                'price_at_order' => 0, // Price Blind Policy
            ]);
        }

        return redirect()->back()->with('success', 'Added to reservation.');
    }

    /**
     * Fulfills Request: Move a submitted order back to 'draft' status.
     */
    public function recall(\App\Models\Order $order)
    {
        // Security check: Ownership and Status
        if ($order->user_id != auth()->id() || $order->status != 'pending') {
            abort(403, 'Unauthorized recall attempt.');
        }

        $order->update([
            'status' => 'draft',
            'order_number' => null, // Reset order number until re-submitted
            'handler_id' => null, // Clear the handler ID when it goes back to draft
        ]);

        activity('order')
            ->performedOn($order)
            ->causedBy(auth()->user())
            ->log('Customer recalled submitted order back to draft');

        return redirect()->route('reservation.index')->with('success', 'Order has been recalled to your draft for editing.');
    }

    /**
     * Update quantity or remove item from draft/submitted order.
     */
    public function update(Request $request, OrderItem $orderItem)
    {
        // Security: Allow editing if status is draft OR pending
        if ($orderItem->order->user_id != auth()->id() || !in_array($orderItem->order->status, ['draft', 'pending'])) {
            abort(403, 'This order is locked and cannot be edited.');
        }

        $request->validate(['quantity' => 'required|integer|min:1|max:999']);
        $orderItem->update(['quantity' => $request->quantity]);

        return redirect()->back()->with('success', 'Reservation updated.');
    }

    public function destroy(OrderItem $orderItem)
    {
        // Security: Allow removal if status is draft OR pending
        if ($orderItem->order->user_id != auth()->id() || !in_array($orderItem->order->status, ['draft', 'pending'])) {
            abort(403, 'This order is locked.');
        }

        $orderItem->delete();

        return redirect()->back()->with('success', 'Item removed.');
    }
}