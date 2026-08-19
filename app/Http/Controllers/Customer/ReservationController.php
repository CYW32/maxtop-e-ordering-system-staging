<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\AddToCartRequest;
use App\Models\Item;
use App\Models\OrderItem;
use Illuminate\Http\Request;

class ReservationController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $company = $user->company;
        $orderingCompanyId = $company->id ?? $user->company_id;

        $allDrafts = \App\Models\Order::with('company')->withSum('items', 'quantity')->where('user_id', $user->id)->where('status', 'draft')->orderBy('updated_at', 'desc')->get();

        if ($request->has('draft_id')) {
            $draft = $allDrafts->where('id', $request->draft_id)->first();
        } else {
            $draft = $allDrafts->where('company_id', $orderingCompanyId)->first() ?? $allDrafts->first();
        }

        $branches = collect();
        $lockedBranchIds = [];

        if ($company && $company->isHq()) {
            $branches = collect([$company])->merge($company->branches()->where('status', 'active')->get());

            // HQ View: Check locks ONLY for orders submitted by the HQ
            $lockedBranchIds = \App\Models\Order::whereIn('company_id', $branches->pluck('id'))
                ->where('status', 'pending')
                ->whereHas('user', function ($q) use ($orderingCompanyId) {
                    $q->where('users.company_id', $orderingCompanyId);
                })
                ->pluck('company_id')
                ->toArray();
        } else {
            // Branch View: Check locks ONLY for orders submitted by this specific Branch
            if ($orderingCompanyId) {
                $hasPending = \App\Models\Order::where('company_id', $orderingCompanyId)
                    ->where('status', 'pending')
                    ->whereHas('user', function ($q) use ($orderingCompanyId) {
                        $q->where('users.company_id', $orderingCompanyId);
                    })
                    ->exists();

                if ($hasPending) {
                    $lockedBranchIds = [$orderingCompanyId];
                }
            }
        }

        $items = $draft
            ? $draft
                ->items()
                ->with(['item', 'uom'])
                ->get()
            : collect();
        $isMasterDraft = $draft && $draft->company_id === $orderingCompanyId;

        return view('customer.reservation.index', compact('draft', 'allDrafts', 'items', 'company', 'branches', 'lockedBranchIds', 'isMasterDraft'));
    }

    public function submit(Request $request)
    {
        $user = auth()->user();
        $company = $user->company;
        $orderingCompanyId = $company->id ?? $user->company_id;

        $draftId = $request->input('draft_id');
        $draft = \App\Models\Order::where('id', $draftId)->where('user_id', $user->id)->first();

        if (!$draft || $draft->items()->count() === 0) {
            return redirect()->back()->with('error', 'Your reservation is empty.');
        }

        $rules = ['expected_delivery_date' => 'required|date|after_or_equal:today'];
        $messages = [
            'expected_delivery_date.required' => 'Please select an expected delivery date before submitting.',
            'expected_delivery_date.after_or_equal' => 'The expected delivery date cannot be in the past.',
        ];

        $isMasterDraft = $draft->company_id === $orderingCompanyId;
        $selectedBranches = [];

        if ($company && $company->isHq() && $isMasterDraft) {
            $rules['branch_ids'] = 'required|array|min:1';
            $rules['branch_ids.*'] = 'exists:companys,id';
            $messages['branch_ids.required'] = 'Please select at least one branch to submit this order.';

            $request->validate($rules, $messages);
            $selectedBranches = $request->input('branch_ids');
        } else {
            $request->validate($rules, $messages);
            $selectedBranches = [$draft->company_id];
        }

        // =====================================================================
        // STRICT LOCK ENFORCEMENT: ISOLATED BY HQ OR BRANCH USER
        // Blocks submission only if YOUR company already placed an order for the branch
        // =====================================================================
        $failedBranches = [];
        foreach ($selectedBranches as $branchId) {
            if (!$branchId) {
                continue;
            }
            $existingOrder = \App\Models\Order::where('company_id', $branchId)
                ->where('status', 'pending')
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
                ->with('error', 'You already have a pending order for: ' . implode(', ', $failedBranches) . '. Please wait for Customer Service to process it before placing a new one for these branches.');
        }

        $assignedHandler = $user->assigned_cs_id ? $user->assigned_cs_id : null;
        $orderNumbers = [];
        $isFirst = true;

        foreach ($selectedBranches as $branchId) {
            $orderNumber = 'ORD-' . strtoupper(uniqid());
            $orderNumbers[] = $orderNumber;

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
                    'delivery_address_snapshot' => $snapshotAddress,
                    'pic_name_snapshot' => $snapshotPicName,
                    'pic_contact_snapshot' => $snapshotPicContact,
                    'expected_delivery_date' => $request->expected_delivery_date,
                ]);

                activity('order')->performedOn($draft)->causedBy($user)->log('Customer submitted reservation for review');
                $isFirst = false;
            } else {
                $newOrder = $draft->replicate();
                $newOrder->company_id = $branchId;
                $newOrder->order_number = $orderNumber;
                $newOrder->created_at = now();
                $newOrder->delivery_address_snapshot = $snapshotAddress;
                $newOrder->pic_name_snapshot = $snapshotPicName;
                $newOrder->pic_contact_snapshot = $snapshotPicContact;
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

    public function store(AddToCartRequest $request)
    {
        $user = auth()->user();
        $hqCompany = $user->company;

        $targetCompanyId = $user->company_id;

        if ($hqCompany && $hqCompany->isHq() && $request->filled('branch_id')) {
            $requestedBranchId = $request->input('branch_id');
            $validIds = collect([$hqCompany->id])
                ->merge($hqCompany->branches()->pluck('id'))
                ->toArray();
            if (in_array($requestedBranchId, $validIds)) {
                $targetCompanyId = $requestedBranchId;
            }
        }

        $draft = \App\Models\Order::firstOrCreate([
            'user_id' => $user->id,
            'company_id' => $targetCompanyId,
            'status' => 'draft',
        ]);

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

        $destinationName = $targetCompanyId == $user->company_id ? 'Master Cart' : 'Branch Cart';
        return redirect()
            ->back()
            ->with('success', "Added to your $destinationName.");
    }

    public function recall(Request $request, \App\Models\Order $order)
    {
        $user = auth()->user();
        $userHqId = $user->company->parent_id ?? $user->company_id;
        $orderHqId = $order->company->parent_id ?? $order->company_id;

        if ($userHqId != $orderHqId && $order->user_id != $user->id) {
            abort(403, 'UNAUTHORIZED RECALL ATTEMPT: Network mismatch.');
        }

        if ($order->status != 'pending') {
            abort(403, 'UNAUTHORIZED RECALL ATTEMPT: Order is already ' . $order->status);
        }

        $existingDraft = \App\Models\Order::where('user_id', $user->id)->where('status', 'draft')->where('company_id', $order->company_id)->first();

        // 1. If an active draft already exists, simply overwrite it since the frontend already warned the user
        if ($existingDraft) {
            $existingDraft->items()->delete();
            $existingDraft->delete();
        }

        // 2. Proceed to successfully recall the pending order into a fresh draft
        $order->update([
            'status' => 'draft',
            'order_number' => null,
            'handler_id' => null,
            'user_id' => $user->id,
        ]);

        activity('order')->performedOn($order)->causedBy($user)->log('Customer recalled specific branch order back to draft');

        return redirect()
            ->route('reservation.index', ['draft_id' => $order->id])
            ->with('success', 'Order has been successfully recalled to your cart for editing.');
    }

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

        $order = $orderItem->order;
        $orderItem->delete();

        if ($order->items()->count() === 0 && $order->company_id !== auth()->user()->company_id) {
            $order->delete();
            return redirect()->route('reservation.index')->with('success', 'Item removed and empty branch draft cleared.');
        }

        return redirect()->back()->with('success', 'Item removed.');
    }

    public function destroyDraft(\App\Models\Order $order)
    {
        $user = auth()->user();

        if ($order->user_id != $user->id || $order->status != 'draft') {
            abort(403, 'Unauthorized action.');
        }

        $order->items()->delete();
        $order->delete();

        activity('order')->causedBy($user)->log('Customer deleted a draft cart to start fresh');

        return redirect()->route('reservation.index')->with('success', 'Draft deleted successfully. You can now start a fresh order.');
    }

    public function updateDate(Request $request, \App\Models\Order $order)
    {
        if ($order->user_id !== auth()->id() || !in_array($order->status, ['draft', 'pending'])) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $request->validate(['expected_delivery_date' => 'required|date']);

        $order->update(['expected_delivery_date' => $request->expected_delivery_date]);

        return response()->json(['success' => true]);
    }
}
