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
        $lockedBranchIds = []; // Array to hold branches/entities that already have active orders

        if ($company && $company->isHq()) {
            $branches = collect([$company])->merge($company->branches()->where('status', 'active')->get());

            // AMENDMENT 1 & 2: Only check 'pending' status AND isolate by the ordering company
            $lockedBranchIds = \App\Models\Order::whereIn('company_id', $branches->pluck('id'))
                ->where('status', 'pending')
                ->whereHas('user', function ($q) use ($company) {
                    $q->where('company_id', $company->id);
                })
                ->pluck('company_id')
                ->toArray();
        } else {
            // SUB-BRANCH FIX
            $branchId = $company->id ?? $user->company_id;
            if ($branchId) {
                $hasPending = \App\Models\Order::where('company_id', $branchId)
                    ->where('status', 'pending')
                    ->whereHas('user', function ($q) use ($branchId) {
                        $q->where('company_id', $branchId);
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

        // Pass $lockedBranchIds to the view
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

        // Validate draft is not empty
        if (!$draft || $draft->items()->count() === 0) {
            return redirect()->back()->with('error', 'Your reservation is empty.');
        }

        // ====================================================================
        // BRANCH SELECTION LOGIC
        // ====================================================================
        $selectedBranches = [];

        if ($company && $company->isHq()) {
            // HQ can select multiple allowed branches
            $request->validate(
                [
                    'branch_ids' => 'required|array|min:1',
                    'branch_ids.*' => 'exists:companys,id',
                ],
                [
                    'branch_ids.required' => 'Please select at least one branch to submit this order.',
                ],
            );
            $selectedBranches = $request->input('branch_ids');

            // Security check: Ensure HQ only selects their own branches or themselves
            $allowedIds = collect([$company->id])
                ->merge($company->branches()->pluck('id'))
                ->toArray();

            foreach ($selectedBranches as $bId) {
                if (!in_array($bId, $allowedIds)) {
                    return redirect()->back()->with('error', 'Unauthorized branch selection.');
                }
            }
        } else {
            // SUB-BRANCH USER RULE: Forcefully restricted ONLY to their own company ID
            $selectedBranches = [$company->id ?? $user->company_id];
        }

        // ====================================================================
        // DUPLICATE ORDER DETECTION (BLOCKER)
        // ====================================================================
        $failedBranches = [];
        $orderingCompanyId = $company->id ?? $user->company_id;

        foreach ($selectedBranches as $branchId) {
            if (!$branchId) {
                continue;
            }

            // AMENDMENT 1 & 2: Only block if 'pending' AND if ordered by the same entity level (HQ vs Branch)
            $existingOrder = \App\Models\Order::where('company_id', $branchId)
                ->where('status', 'pending')
                ->whereHas('user', function ($q) use ($orderingCompanyId) {
                    $q->where('company_id', $orderingCompanyId);
                })
                ->exists();

            if ($existingOrder) {
                $branch = \App\Models\Company::find($branchId);
                $failedBranches[] = $branch->company_name ?? 'Branch ID: ' . $branchId;
            }
        }

        // Reject submission completely if ANY selected branch already has an active pending order from this entity
        if (count($failedBranches) > 0) {
            return redirect()
                ->back()
                ->with('error', 'A pending order already exists for: ' . implode(', ', $failedBranches) . '. Please wait for it to be Approved before placing a new one.');
        }

        // ====================================================================
        // ROUTING AND CREATION LOGIC
        // ====================================================================

        // If the customer has an assigned CS, set them as the handler. Otherwise, null (goes to queue).
        $assignedHandler = $user->assigned_cs_id ? $user->assigned_cs_id : null;
        $orderNumbers = [];

        $isFirst = true;

        foreach ($selectedBranches as $branchId) {
            $orderNumber = 'ORD-' . strtoupper(uniqid());
            $orderNumbers[] = $orderNumber;

            if ($isFirst) {
                // Update the original draft cart for the first selected branch
                $draft->update([
                    'company_id' => $branchId,
                    'status' => 'pending',
                    'handler_id' => $assignedHandler,
                    'order_number' => $orderNumber,
                    'created_at' => now(),
                ]);

                activity('order')->performedOn($draft)->causedBy($user)->log('Customer submitted reservation for review');
                $isFirst = false;
            } else {
                // Replicate (clone) the draft and items for additional selected branches
                $newOrder = $draft->replicate();
                $newOrder->company_id = $branchId;
                $newOrder->order_number = $orderNumber;
                $newOrder->created_at = now();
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