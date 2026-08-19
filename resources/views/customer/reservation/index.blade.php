<x-app-layout>
    @php
        // SMART UI LOCKING LOGIC
        $isTargetCartLocked = isset($draft) && in_array($draft->company_id, $lockedBranchIds);

        $disableSubmit = false;
        if (isset($company) && $company->isHq() && $isMasterDraft) {
            $allBranchesLocked =
                count(array_intersect($branches->pluck('id')->toArray(), $lockedBranchIds)) === $branches->count();
            $disableSubmit = $allBranchesLocked;
        } else {
            $disableSubmit = $isTargetCartLocked;
        }
    @endphp

    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-bold text-xl text-gray-900 leading-tight">
                {{ __('Order Reservation (Cart)') }}
            </h2>
        </div>
    </x-slot>

    <div class="py-12 bg-gray-50/50 min-h-screen" x-data="{ globalTotal: {{ $items->sum('quantity') ?? 0 }} }">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- PREMIUM HEADER ROW: Action Buttons --}}
            <div
                class="flex flex-col md:flex-row items-center justify-between gap-4 bg-white p-5 rounded-[2rem] shadow-sm border border-gray-100 relative z-40">

                <div class="flex items-center gap-3 w-full md:w-auto">
                    <a href="{{ route('customer.products.index') }}"
                        class="inline-flex justify-center items-center gap-2 px-6 py-3 bg-gray-50 text-gray-700 hover:bg-gray-100 hover:text-gray-900 border border-gray-200 rounded-xl transition-all font-bold text-sm shadow-sm outline-none">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                        </svg>
                        {{ __('Continue Shopping') }}
                    </a>

                    @if (isset($draft) && $draft)
                        <form action="{{ route('reservation.destroyDraft', $draft->id) }}" method="POST"
                            class="m-0 hidden md:block">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                onclick="return confirm('{{ __('Are you sure you want to permanently delete this draft and clear its items? This cannot be undone.') }}')"
                                class="inline-flex justify-center items-center gap-2 px-4 py-3 bg-red-50 text-red-600 hover:bg-red-100 border border-red-200 rounded-xl transition-all font-bold text-sm shadow-sm outline-none">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                    </path>
                                </svg>
                                <span class="hidden lg:inline">{{ __('Delete Draft') }}</span>
                            </button>
                        </form>
                    @endif
                </div>

                <div class="flex flex-col md:flex-row items-center gap-3 w-full md:w-auto">

                    {{-- 🚀 PROFESSIONAL DRAFT SWITCHER (HQ ONLY) --}}
                    @if (isset($company) && $company->isHq() && isset($allDrafts) && $allDrafts->count() > 1)
                        <div x-data="{ open: false }" class="relative inline-block text-left w-full md:w-auto">
                            <button type="button" @click="open = !open" @keydown.escape.window="open = false"
                                class="inline-flex justify-between items-center w-full md:w-72 px-5 py-3 bg-white border border-gray-200 hover:border-gray-300 text-gray-700 hover:text-gray-900 rounded-xl transition-all font-bold text-sm shadow-sm outline-none focus:ring-2 focus:ring-brand-500/20">
                                <span class="flex items-center gap-2 truncate">
                                    <svg class="w-4 h-4 text-brand-600 shrink-0" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                            d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                                    </svg>
                                    <span class="truncate">{{ __('Switch Draft Order') }}</span>
                                </span>
                                <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200"
                                    :class="{ 'rotate-180': open }" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>

                            <div x-show="open" @click.away="open = false"
                                x-transition:enter="transition ease-out duration-100"
                                x-transition:enter-start="transform opacity-0 scale-95"
                                x-transition:enter-end="transform opacity-100 scale-100"
                                x-transition:leave="transition ease-in duration-75"
                                x-transition:leave-start="transform opacity-100 scale-100"
                                x-transition:leave-end="transform opacity-0 scale-95"
                                class="absolute right-0 mt-2 w-full md:w-80 bg-white rounded-xl shadow-xl ring-1 ring-black/5 focus:outline-none overflow-hidden"
                                style="display: none;">
                                <div class="py-1 max-h-80 overflow-y-auto divide-y divide-gray-50">
                                    @foreach ($allDrafts as $d)
                                        @php
                                            $isThisMaster =
                                                $d->company_id === ($company->id ?? auth()->user()->company_id);
                                            $isActive = isset($draft) && $draft->id == $d->id;
                                        @endphp
                                        <form method="GET" action="{{ route('reservation.index') }}" class="m-0">
                                            <input type="hidden" name="draft_id" value="{{ $d->id }}">
                                            <button type="submit"
                                                class="w-full text-left px-5 py-3.5 flex flex-col gap-1 transition-colors {{ $isActive ? 'bg-brand-50/40 cursor-default' : 'hover:bg-gray-50 cursor-pointer' }}"
                                                {{ $isActive ? 'disabled' : '' }}>
                                                <div class="flex items-center justify-between">
                                                    <span
                                                        class="font-extrabold text-[13px] {{ $isActive ? 'text-brand-700' : 'text-gray-900' }}">
                                                        {{ $d->company->company_name ?? __('Unknown Company') }}
                                                    </span>
                                                    @if ($isActive)
                                                        <span
                                                            class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-brand-100 text-brand-600">
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="3" d="M5 13l4 4L19 7"></path>
                                                            </svg>
                                                        </span>
                                                    @endif
                                                </div>
                                                <div
                                                    class="text-[11px] font-semibold {{ $isActive ? 'text-brand-500' : 'text-gray-400' }}">
                                                    {{ $isThisMaster ? __('(HQ Master Cart)') : __('(Branch Cart)') }}
                                                </div>
                                            </button>
                                        </form>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- 🚀 SMART SUBMIT BUTTON WITH HOVER TOOLTIP --}}
                    <div x-data="{ tooltip: false }" class="relative inline-flex w-full md:w-auto"
                        @mouseenter="tooltip = true" @mouseleave="tooltip = false">
                        {{-- Overlay to catch mouse events if button is disabled --}}
                        @if ($disableSubmit)
                            <div class="absolute inset-0 z-10 cursor-not-allowed"></div>
                        @endif

                        <button type="submit" form="master-submit-form" {{ $disableSubmit ? 'disabled' : '' }}
                            class="w-full md:w-auto inline-flex justify-center items-center gap-2 px-8 py-3 {{ $disableSubmit ? 'bg-gray-200 text-gray-500' : 'bg-brand-600 hover:bg-brand-700 text-white shadow-lg shadow-brand-500/30 transform active:scale-95' }} rounded-xl transition-all font-black text-sm tracking-wide outline-none relative z-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                    d="M5 13l4 4L19 7"></path>
                            </svg>
                            {{ $disableSubmit ? __('Order Blocked') : __('Confirm & Submit') }}
                        </button>

                        {{-- Hover Tooltip Message --}}
                        <div x-show="tooltip && {{ $disableSubmit ? 'true' : 'false' }}" x-cloak x-transition.opacity
                            class="absolute bottom-full mb-3 left-1/2 -translate-x-1/2 w-64 bg-gray-900 text-white text-xs font-medium rounded-lg py-2.5 px-3.5 text-center shadow-xl pointer-events-none z-50">
                            {{ __('A pending order already exists for this destination. Please wait for CS approval before submitting a new one.') }}
                            <div class="absolute -bottom-1.5 left-1/2 -translate-x-1/2 w-3 h-3 bg-gray-900 rotate-45">
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            {{-- 🚀 OVERVIEW SECTION WITH COMPACT AUTO-SAVING DATE --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden relative z-30">
                <div class="grid grid-cols-1 md:grid-cols-4 divide-y md:divide-y-0 md:divide-x divide-gray-100">

                    <div class="p-6 bg-gray-50/50">
                        <label
                            class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">{{ __('Draft Destination') }}</label>
                        <p class="text-base font-bold text-brand-700">
                            {{ $draft->company->company_name ?? __('Unknown Company') }}
                            <span
                                class="text-xs font-semibold ml-1 block mt-0.5 {{ $isMasterDraft ? 'text-brand-500' : 'text-gray-500' }}">
                                {{ $isMasterDraft ? __('(HQ Master Cart)') : __('(Branch Cart)') }}
                            </span>
                        </p>
                    </div>

                    {{-- Compact Auto-Saving Date Input --}}
                    <div class="p-6 bg-blue-50/20 border-b-4 border-transparent focus-within:border-blue-400 transition-all group"
                        x-data="{
                            date: '{{ isset($draft) && $draft && $draft->expected_delivery_date ? \Carbon\Carbon::parse($draft->expected_delivery_date)->format('Y-m-d') : '' }}',
                            saving: false,
                            saved: false,
                            saveDate() {
                                if (!this.date) return;
                                this.saving = true;
                                this.saved = false;
                                let fd = new FormData();
                                fd.append('_token', '{{ csrf_token() }}');
                                fd.append('_method', 'PATCH');
                                fd.append('expected_delivery_date', this.date);
                        
                                fetch('{{ route('reservation.updateDate', $draft->id ?? 0) }}', {
                                    method: 'POST',
                                    body: fd,
                                    headers: { 'Accept': 'application/json' }
                                }).then(res => res.json()).then(data => {
                                    this.saving = false;
                                    if (data.success) {
                                        this.saved = true;
                                        setTimeout(() => this.saved = false, 2000);
                                    }
                                }).catch(() => this.saving = false);
                            }
                        }">
                        <label class="flex items-center text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">
                            {{ __('Expected Delivery') }} <span class="text-red-500 ml-1">*</span>
                            <span x-show="saving" x-cloak
                                class="text-blue-500 ml-3 text-[10px] animate-pulse normal-case">{{ __('Saving...') }}</span>
                            <span x-show="saved" x-cloak
                                class="text-green-500 ml-3 text-[10px] normal-case">{{ __('Saved!') }}</span>
                        </label>
                        <input type="date" form="master-submit-form" name="expected_delivery_date" x-model="date"
                            @change="saveDate()" min="{{ date('Y-m-d') }}" required
                            {{ $disableSubmit ? 'disabled' : '' }}
                            class="w-full px-0 py-0 border-none bg-transparent text-base font-bold {{ $disableSubmit ? 'text-gray-400 cursor-not-allowed' : 'text-gray-900 cursor-pointer focus:text-blue-700' }} focus:ring-0 p-0 m-0 outline-none">
                    </div>

                    <div class="p-6">
                        <label
                            class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">{{ __('Total Unique Items') }}</label>
                        <p class="text-base font-medium text-gray-900">{{ $items->count() }} {{ __('Items') }}</p>
                    </div>

                    <div class="p-6 bg-brand-50/30">
                        <label
                            class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">{{ __('Total Quantity') }}</label>
                        <p class="text-lg font-bold text-brand-600">
                            <span
                                x-text="globalTotal.toLocaleString()">{{ number_format($items->sum('quantity')) }}</span>
                            <span class="text-xs text-brand-400 font-normal ml-1">{{ __('Units') }}</span>
                        </p>
                    </div>
                </div>
            </div>

            {{-- MASTER FORM & CHECKBOXES (ONLY RENDERED FOR HQ MASTER DRAFTS) --}}
            <form id="master-submit-form" action="{{ route('reservation.submit') }}" method="POST">
                @csrf
                @if (isset($draft) && $draft)
                    <input type="hidden" name="draft_id" value="{{ $draft->id }}">
                @endif

                @if (isset($company) && $company->isHq() && $isMasterDraft && isset($branches) && $branches->count() > 0)
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 mt-6">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-base font-bold text-gray-900 tracking-tight">
                                {{ __('Select Branches for this Order') }}</h3>
                            @if (count($lockedBranchIds) > 0)
                                <span
                                    class="px-3 py-1 bg-amber-50 text-amber-600 text-xs font-bold rounded-lg">{{ __('Some branches locked (Pending Orders)') }}</span>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            @foreach ($branches as $branch)
                                @php
                                    $isCurrentHq = $branch->id === $company->id;
                                    $isLocked = in_array($branch->id, $lockedBranchIds);
                                    $recalledBranches = session('recalled_branches', []);
                                    $isChecked =
                                        (in_array($branch->id, $recalledBranches) ||
                                            (isset($draft) && $draft->company_id == $branch->id)) &&
                                        !$isLocked;
                                @endphp
                                <label
                                    class="flex items-center p-4 border {{ $isLocked ? 'border-gray-200 bg-gray-50 opacity-60 cursor-not-allowed' : ($isCurrentHq ? 'border-brand-300 bg-brand-50/40 cursor-pointer' : 'border-gray-200 cursor-pointer hover:bg-gray-50') }} rounded-xl transition-colors relative">
                                    <input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}"
                                        {{ $isLocked ? 'disabled' : '' }} {{ $isChecked ? 'checked' : '' }}
                                        class="w-5 h-5 text-brand-600 border-gray-300 rounded focus:ring-brand-500 {{ $isLocked ? 'cursor-not-allowed' : '' }}">
                                    <div class="ml-3 flex-1">
                                        <span
                                            class="block text-sm font-bold text-gray-900">{{ $branch->company_name }}</span>
                                        <span class="block text-xs text-gray-500">{{ __('Code:') }}
                                            {{ $branch->branch_code ?? $branch->company_code }}</span>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif
            </form>

            {{-- TABLE SECTION --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden mt-6">
                <div class="px-8 py-5 border-b border-gray-100 bg-gray-50/50 flex justify-between items-center">
                    <h3 class="text-base font-bold text-gray-900 tracking-tight">{{ __('Items in Reservation') }}</h3>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr
                                class="bg-white text-xs font-bold text-gray-500 uppercase tracking-wider border-b border-gray-100">
                                <th class="px-8 py-4 w-16 text-center">{{ __('No.') }}</th>
                                <th class="px-8 py-4">{{ __('Item Description') }}</th>
                                <th class="px-8 py-4 text-center">{{ __('Item UOM') }}</th>
                                <th class="px-8 py-4 text-center">{{ __('Quantity') }}</th>
                                <th class="px-8 py-4 w-24 text-right">{{ __('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($items as $index => $orderItem)
                                <tr class="group hover:bg-gray-50/50 transition-colors">
                                    <td class="px-8 py-5 text-center font-medium text-gray-400 text-sm">
                                        {{ $index + 1 }}
                                    </td>
                                    <td class="px-8 py-5">
                                        <div class="flex flex-col gap-1">
                                            <span
                                                class="text-xs font-bold text-brand-600 uppercase">{{ $orderItem->item->sku ?? 'N/A' }}</span>
                                            <span
                                                class="font-semibold text-gray-900 text-sm leading-tight">{{ $orderItem->item->name ?? __('Unknown Item') }}</span>
                                        </div>
                                    </td>
                                    <td class="px-8 py-5 text-center">
                                        <span
                                            class="inline-flex items-center px-3 py-1 bg-white border border-gray-200 rounded-lg text-xs font-semibold text-gray-600 shadow-sm">
                                            {{ $orderItem->uom->uom_name ?? __('Unit') }}
                                            @if ($orderItem->uom && $orderItem->uom->rate_qty > 1)
                                                <span
                                                    class="ml-2 pl-2 border-l border-gray-200 text-gray-400 font-normal">x{{ $orderItem->uom->rate_qty }}</span>
                                            @endif
                                        </span>
                                    </td>
                                    <td class="px-8 py-5 text-center">
                                        <div class="flex items-center justify-center">
                                            <form action="{{ route('reservation.update', $orderItem->id) }}"
                                                method="POST" class="m-0" @submit.prevent="updateQty(true)"
                                                x-data="{
                                                    qty: {{ $orderItem->quantity }},
                                                    oldQty: {{ $orderItem->quantity }},
                                                    updateQty(force = false) {
                                                        let val = Math.max(1, parseInt(this.qty) || 1);
                                                        if (val !== this.oldQty || force) {
                                                            globalTotal = globalTotal - this.oldQty + val;
                                                            this.qty = val;
                                                            this.oldQty = val;
                                                            this.save();
                                                        }
                                                    },
                                                    save() {
                                                        let formData = new FormData($el);
                                                        formData.set('quantity', this.qty);
                                                        if (navigator.sendBeacon) {
                                                            navigator.sendBeacon($el.action, formData);
                                                        } else {
                                                            fetch($el.action, { method: 'POST', body: formData });
                                                        }
                                                    }
                                                }">
                                                @csrf
                                                @method('PUT')
                                                <div
                                                    class="relative flex items-center border border-gray-200 rounded-lg bg-white shadow-sm w-20 h-10 shrink-0 overflow-hidden focus-within:border-brand-400 focus-within:ring-1 focus-within:ring-brand-500">
                                                    <input name="quantity" type="number" min="1"
                                                        max="999" x-model="qty"
                                                        @input.debounce.400ms="updateQty()" @change="updateQty()"
                                                        @blur="updateQty()"
                                                        class="w-full h-full border-none pl-1 pr-7 text-center text-sm font-black text-gray-800 bg-white [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none focus:ring-0" />
                                                    <div
                                                        class="absolute right-0 top-0 bottom-0 w-7 flex flex-col border-l border-gray-100 bg-gray-50">
                                                        <button type="button"
                                                            @click="if(qty < 999) { qty++; updateQty(); }"
                                                            class="flex-1 flex justify-center items-center text-gray-400 hover:text-brand-600 hover:bg-brand-50 border-b border-gray-100 transition-colors group outline-none">
                                                            <svg class="w-3 h-3 transform group-active:scale-90 transition-transform"
                                                                fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="3" d="M5 15l7-7 7 7"></path>
                                                            </svg>
                                                        </button>
                                                        <button type="button"
                                                            @click="if(qty > 1) { qty--; updateQty(); }"
                                                            class="flex-1 flex justify-center items-center text-gray-400 hover:text-brand-600 hover:bg-brand-50 transition-colors group outline-none">
                                                            <svg class="w-3 h-3 transform group-active:scale-90 transition-transform"
                                                                fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="3" d="M19 9l-7 7-7-7"></path>
                                                            </svg>
                                                        </button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    </td>
                                    <td class="px-8 py-5 text-right">
                                        <form action="{{ route('reservation.destroy', $orderItem->id) }}"
                                            method="POST" class="m-0 inline-block">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                onclick="return confirm('{{ __('Are you sure you want to remove this item from your cart?') }}')"
                                                class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-bold text-red-600 bg-red-50 hover:bg-red-500 hover:text-white border border-red-100 hover:border-red-500 rounded-xl transition-all shadow-sm group outline-none focus:ring-2 focus:ring-red-400 focus:ring-offset-1">
                                                <svg class="w-4 h-4 transition-transform group-hover:rotate-12"
                                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2.5"
                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                                    </path>
                                                </svg>
                                                <span class="hidden lg:inline">{{ __('Remove') }}</span>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-8 py-16 text-center">
                                        <div
                                            class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-gray-50 border border-gray-100 mb-4">
                                            <svg class="w-8 h-8 text-gray-300" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="1.5"
                                                    d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z">
                                                </path>
                                            </svg>
                                        </div>
                                        <h3 class="text-base font-bold text-gray-900 mb-1">
                                            {{ __('Your reservation is empty') }}</h3>
                                        <p class="text-sm text-gray-500">
                                            {{ __('Browse the catalog to add items to your order.') }}</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>

                        @if ($items->isNotEmpty())
                            <tfoot class="bg-gray-50/50 border-t-2 border-gray-100">
                                <tr>
                                    <td colspan="3" class="px-8 py-6 text-right">
                                        <span
                                            class="text-xs font-bold text-gray-500 uppercase tracking-wider">{{ __('Total Sum of Stock Order Quantity') }}</span>
                                    </td>
                                    <td class="px-8 py-6 text-center">
                                        <span class="text-base font-bold text-brand-600"
                                            x-text="globalTotal">{{ number_format($items->sum('quantity')) }}</span>
                                    </td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>

            @if ($items->isNotEmpty())
                <div class="block md:hidden mt-4 mb-8">
                    <button type="submit" form="master-submit-form" {{ $disableSubmit ? 'disabled' : '' }}
                        class="w-full inline-flex justify-center items-center gap-2 px-8 py-4 {{ $disableSubmit ? 'bg-gray-300 cursor-not-allowed text-gray-500' : 'bg-brand-600 hover:bg-brand-700 text-white shadow-lg shadow-brand-500/30 transform active:scale-95' }} rounded-xl transition-all font-black text-[15px] tracking-wide outline-none">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                d="M5 13l4 4L19 7"></path>
                        </svg>
                        {{ $disableSubmit ? __('Order Blocked') : __('Confirm & Submit') }}
                    </button>
                </div>
            @endif

        </div>
    </div>
</x-app-layout>
