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

        $activeStatuses = ['pending', 'processing', 'approved', 'in_transit', 'Pending', 'Processing', 'Approved', 'In Transit'];

        if ($company && $company->isHq()) {
            $branches = collect([$company])->merge($company->branches()->where('status', 'active')->get());

            // Still calculate this so we can show a red warning text in the UI
            $lockedBranchIds = \App\Models\Order::whereIn('company_id', $branches->pluck('id'))->whereIn('status', $activeStatuses)->pluck('company_id')->toArray();
        } else {
            $branchId = $company->id ?? $user->company_id;
            if ($branchId && \App\Models\Order::where('company_id', $branchId)->whereIn('status', $activeStatuses)->exists()) {
                $lockedBranchIds = [$branchId];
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

        // ====================================================================
        // BRANCH SELECTION LOGIC
        // ====================================================================
        $selectedBranches = [];

        if ($company && $company->isHq()) {
            $request->validate(
                [
                    'branch_ids' => 'required|array|min:1',
                    'branch_ids.*' => 'exists:companys,id',
                ],
                [
                    'branch_ids.required' => 'Please select at least one branch to submit this order.',
                ],
            );

            // array_unique prevents double-submission glitches
            $selectedBranches = array_unique($request->input('branch_ids'));

            $allowedIds = collect([$company->id])
                ->merge($company->branches()->pluck('id'))
                ->toArray();

            foreach ($selectedBranches as $bId) {
                if (!in_array($bId, $allowedIds)) {
                    return redirect()->back()->with('error', 'Unauthorized branch selection.');
                }
            }
        } else {
            // Sub-branch restricts to own company ID
            $selectedBranches = [$company->id ?? $user->company_id];
        }

        // ====================================================================
        // STRICT DUPLICATE ORDER DETECTION (TRIGGERS POPUP ERROR)
        // ====================================================================
        $failedBranches = [];
        $activeStatuses = ['pending', 'processing', 'approved', 'in_transit', 'Pending', 'Processing', 'Approved', 'In Transit'];

        foreach ($selectedBranches as $branchId) {
            if (!$branchId) {
                continue;
            }

            // Check if active order already exists
            $existingOrder = \App\Models\Order::where('company_id', $branchId)->whereIn('status', $activeStatuses)->exists();

            if ($existingOrder) {
                $branch = \App\Models\Company::find($branchId);
                $failedBranches[] = $branch->company_name ?? 'Branch ID: ' . $branchId;
            }
        }

        // THIS is what pops out the error notification!
        // If ANY selected branch already has an active order, block it completely.
        if (count($failedBranches) > 0) {
            return redirect()
                ->back()
                ->with('error', 'System Blocked: Active order already exists for ' . implode(', ', $failedBranches) . '. Each branch or HQ can only have one active order at a time.');
        }

        // ====================================================================
        // ROUTING AND CREATION LOGIC
        // ====================================================================
        $assignedHandler = $user->assigned_cs_id ? $user->assigned_cs_id : null;
        $orderNumbers = [];
        $isFirst = true;

        foreach ($selectedBranches as $branchId) {
            $orderNumber = 'ORD-' . strtoupper(uniqid());
            $orderNumbers[] = $orderNumber;

            if ($isFirst) {
                $draft
                    ->forceFill([
                        'company_id' => $branchId,
                        'status' => 'pending',
                        'handler_id' => $assignedHandler,
                        'order_number' => $orderNumber,
                        'created_at' => now(),
                    ])
                    ->save();

                activity('order')->performedOn($draft)->causedBy($user)->log('Customer submitted reservation for review');
                $isFirst = false;
            } else {
                $newOrder = $draft->replicate();

                $newOrder
                    ->forceFill([
                        'company_id' => $branchId,
                        'order_number' => $orderNumber,
                        'created_at' => now(),
                    ])
                    ->save();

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
                'price_at_order' => 0,
            ]);
        }

        return redirect()->back()->with('success', 'Added to reservation.');
    }

    /**
     * Fulfills Request: Move a submitted order back to 'draft' status.
     */
    public function recall(\App\Models\Order $order)
    {
        if ($order->user_id != auth()->id() || $order->status != 'pending') {
            abort(403, 'Unauthorized recall attempt.');
        }

        $order
            ->forceFill([
                'status' => 'draft',
                'order_number' => null,
                'handler_id' => null,
            ])
            ->save();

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
        if ($orderItem->order->user_id != auth()->id() || !in_array($orderItem->order->status, ['draft', 'pending'])) {
            abort(403, 'This order is locked and cannot be edited.');
        }

        $request->validate(['quantity' => 'required|integer|min:1|max:999']);
        $orderItem->update(['quantity' => $request->quantity]);

        return redirect()->back()->with('success', 'Reservation updated.');
    }

    public function destroy(OrderItem $orderItem)
    {
        if ($orderItem->order->user_id != auth()->id() || !in_array($orderItem->order->status, ['draft', 'pending'])) {
            abort(403, 'This order is locked.');
        }

        $orderItem->delete();

        return redirect()->back()->with('success', 'Item removed.');
    }
}
