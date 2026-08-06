<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Master Order Overview (All Team Tasks)') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-8">

            {{-- 🎛️ CUSTOM ADVANCED FILTER PANEL --}}
            <form method="GET" action="{{ url()->current() }}"
                class="bg-white p-6 sm:p-8 rounded-[2rem] shadow-sm border border-gray-100">

                @if (request()->has('view'))
                    <input type="hidden" name="view" value="{{ request('view') }}">
                @endif

                {{-- TOP ROW: Search & Status --}}
                <div class="flex flex-col md:flex-row gap-5 mb-6">
                    <div class="flex-1">
                        <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">
                            {{ __('Search Order') }}
                        </label>
                        <div class="relative group">
                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                <svg class="w-4 h-4 text-gray-400 group-focus-within:text-blue-500 transition-colors"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                            </div>
                            <input type="text" name="search" value="{{ request('search') }}"
                                placeholder="{{ __('Search Order #, Customer, or Staff Name...') }}"
                                class="w-full pl-10 pr-4 py-3 bg-gray-50 border-gray-200 text-gray-900 rounded-xl text-sm font-bold focus:ring-4 focus:ring-blue-500/10 focus:border-blue-400 transition-all placeholder-gray-400 outline-none">
                        </div>
                    </div>

                    <div class="w-full md:w-64">
                        <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">
                            {{ __('Order Status') }}
                        </label>
                        <select name="status"
                            class="w-full px-4 py-3 bg-gray-50 border-gray-200 text-gray-700 rounded-xl text-sm font-bold focus:ring-4 focus:ring-blue-500/10 focus:border-blue-400 transition-all uppercase outline-none cursor-pointer">
                            <option value="">{{ __('All Statuses') }}</option>
                            @foreach ($status as $statusName)
                                <option value="{{ $statusName }}"
                                    {{ request('status') == $statusName ? 'selected' : '' }}>
                                    {{ ucfirst(str_replace('_', ' ', $statusName)) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- BOTTOM ROW: Dates & Actions --}}
                <div class="flex flex-col md:flex-row gap-6 pt-6 border-t border-gray-50 items-end">

                    {{-- 1. Place Order Date Range --}}
                    <div class="flex-1 w-full">
                        <label
                            class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                    d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            {{ __('Place Order Date') }}
                        </label>
                        <div class="flex items-center gap-2">
                            <input type="date" name="start_date" value="{{ request('start_date') }}"
                                class="w-full bg-gray-50 border-gray-200 rounded-xl text-sm font-bold focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 transition-colors cursor-pointer text-gray-600">
                            <span class="text-gray-300 font-bold">-</span>
                            <input type="date" name="end_date" value="{{ request('end_date') }}"
                                class="w-full bg-gray-50 border-gray-200 rounded-xl text-sm font-bold focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 transition-colors cursor-pointer text-gray-600">
                        </div>
                    </div>

                    {{-- 2. Expected Delivery Date Range (Highlighted in Blue) --}}
                    <div class="flex-1 w-full">
                        <label
                            class="block text-[10px] font-black text-blue-600 uppercase tracking-widest mb-2 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                </path>
                            </svg>
                            {{ __('Expected Delivery Date') }}
                        </label>
                        <div class="flex items-center gap-2">
                            <input type="date" name="expected_start" value="{{ request('expected_start') }}"
                                class="w-full bg-blue-50/50 border-blue-200 text-blue-700 rounded-xl text-sm font-bold focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 transition-colors cursor-pointer">
                            <span class="text-gray-300 font-bold">-</span>
                            <input type="date" name="expected_end" value="{{ request('expected_end') }}"
                                class="w-full bg-blue-50/50 border-blue-200 text-blue-700 rounded-xl text-sm font-bold focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 transition-colors cursor-pointer">
                        </div>
                    </div>

                    {{-- 3. Filter Actions --}}
                    <div class="flex items-center gap-3 w-full md:w-auto mt-4 md:mt-0">
                        @if (request()->anyFilled(['search', 'status', 'start_date', 'end_date', 'expected_start', 'expected_end']))
                            <a href="{{ url()->current() }}{{ request()->has('view') ? '?view=' . request('view') : '' }}"
                                class="px-5 py-3 text-xs font-black uppercase text-gray-500 hover:text-red-600 hover:bg-red-50 rounded-xl transition-all whitespace-nowrap">
                                {{ __('Clear') }}
                            </a>
                        @endif
                        <button type="submit"
                            class="w-full md:w-auto px-8 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-black uppercase tracking-wider shadow-md shadow-blue-500/30 transition-all flex items-center justify-center gap-2 whitespace-nowrap">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                    d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z">
                                </path>
                            </svg>
                            {{ __('Filter') }}
                        </button>
                    </div>
                </div>
            </form>

            {{-- 📋 DATA TABLE --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-[2rem] border border-gray-100 p-6">
                @if ($allOrders->isEmpty())
                    <div class="flex flex-col items-center justify-center py-12 px-4 text-center">
                        <div
                            class="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mb-4 border border-gray-100">
                            <svg class="w-10 h-10 text-gray-300" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2">
                                </path>
                            </svg>
                        </div>
                        <h3 class="text-base font-bold text-gray-900 mb-1">{{ __('No Records Found') }}</h3>
                        <p class="text-sm text-gray-500">
                            {{ __('There are no team orders matching these exact filters.') }}</p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-gray-100">
                                    <th
                                        class="px-6 py-4 text-[10px] font-black uppercase text-gray-400 tracking-widest">
                                        {{ __('Order #') }}</th>
                                    <th
                                        class="px-6 py-4 text-[10px] font-black uppercase text-gray-400 tracking-widest">
                                        {{ __('Customer') }}</th>
                                    <th
                                        class="px-6 py-4 text-[10px] font-black uppercase text-gray-400 tracking-widest">
                                        {{ __('Handler') }}</th>
                                    <th
                                        class="px-6 py-4 text-[10px] font-black uppercase text-gray-400 tracking-widest">
                                        {{ __('Expected Delivery') }}</th>
                                    <th
                                        class="px-6 py-4 text-[10px] font-black uppercase text-gray-400 tracking-widest">
                                        {{ __('Status') }}</th>
                                    <th
                                        class="px-6 py-4 text-[10px] font-black uppercase text-gray-400 tracking-widest text-right">
                                        {{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                @foreach ($allOrders as $order)
                                    <tr class="hover:bg-gray-50/50 transition-colors">
                                        <td class="px-6 py-5 font-mono text-xs font-bold text-gray-900">
                                            {{ $order->order_number ?? __('DRAFT') }}
                                        </td>
                                        <td class="px-6 py-5 text-xs font-black text-gray-900 uppercase">
                                            {{ $order->user->name }}
                                        </td>

                                        <td class="px-6 py-5">
                                            @if ($order->handler_id)
                                                <span
                                                    class="text-[10px] font-black text-purple-700 bg-purple-50 px-2.5 py-1.5 rounded-lg border border-purple-100 uppercase whitespace-nowrap">
                                                    {{ $order->handler->name }}
                                                </span>
                                            @else
                                                <span
                                                    class="text-[10px] text-gray-400 italic uppercase tracking-wider font-bold">{{ __('Unassigned') }}</span>
                                            @endif
                                        </td>

                                        <td class="px-6 py-5">
                                            @if ($order->expected_delivery_date)
                                                <span
                                                    class="text-[10px] font-black text-blue-700 bg-blue-50 px-3 py-1.5 rounded-lg border border-blue-100 uppercase tracking-wider whitespace-nowrap">
                                                    {{ \Carbon\Carbon::parse($order->expected_delivery_date)->format('d M Y') }}
                                                </span>
                                            @else
                                                <span
                                                    class="text-[10px] text-gray-400 italic uppercase tracking-wider font-bold">{{ __('Not set') }}</span>
                                            @endif
                                        </td>

                                        <td class="px-6 py-5">
                                            <span
                                                class="px-3 py-1.5 rounded-lg text-[10px] font-black uppercase shadow-sm whitespace-nowrap border
                                                {{ $order->status === 'pending' ? 'bg-yellow-100 text-yellow-800 border-yellow-200' : '' }}
                                                {{ $order->status === 'cancellation_requested' ? 'bg-purple-100 text-purple-800 border-purple-200' : '' }}
                                                {{ $order->status === 'draft' ? 'bg-gray-100 text-gray-500 border-gray-200' : '' }}
                                                {{ !in_array($order->status, ['pending', 'draft', 'cancellation_requested']) ? 'bg-blue-50 text-blue-700 border-blue-200' : '' }}">
                                                {{ str_replace('_', ' ', $order->status) }}
                                            </span>
                                        </td>

                                        <td class="px-6 py-5 text-right">
                                            <div class="flex items-center justify-end gap-2">

                                                @if ($order->status === 'draft')
                                                    <span
                                                        class="text-[10px] font-bold text-gray-400 italic mr-2">{{ __('Customer Editing') }}</span>
                                                    <a href="{{ route('office.orders.show', $order) }}"
                                                        class="inline-block bg-white text-gray-600 hover:text-blue-600 hover:border-blue-200 px-4 py-2 rounded-xl text-[10px] font-black uppercase transition-all border border-gray-200 shadow-sm whitespace-nowrap">
                                                        {{ __('View') }}
                                                    </a>

                                                    {{-- 🚀 Strict Check: Only show Claim if NO handler AND NOT cancelled/received --}}
                                                @elseif (is_null($order->handler_id) && !in_array($order->status, ['cancelled', 'received']))
                                                    <form action="{{ route('office.orders.claim', $order) }}"
                                                        method="POST">
                                                        @csrf
                                                        <button type="submit"
                                                            class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-xl text-[10px] font-black uppercase shadow-md shadow-blue-500/20 whitespace-nowrap transition-colors">
                                                            {{ __('Claim Case') }}
                                                        </button>
                                                    </form>
                                                @else
                                                    @if (in_array($order->status, ['approved', 'in_transit', 'completed', 'received']))
                                                        <a href="{{ route('office.orders.pdf', $order) }}"
                                                            target="_blank"
                                                            class="inline-flex items-center gap-1.5 bg-red-50 text-red-700 hover:bg-red-100 px-3 py-2 rounded-xl text-[10px] font-black uppercase transition-colors border border-red-200 whitespace-nowrap"
                                                            title="View Order PDF">
                                                            <svg xmlns="http://www.w3.org/2000/svg"
                                                                class="h-3.5 w-3.5" fill="none"
                                                                viewBox="0 0 24 24" stroke="currentColor">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2.5"
                                                                    d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                                            </svg>
                                                            {{ __('View') }}
                                                        </a>

                                                        <a href="{{ route('office.orders.stock-order', $order) }}"
                                                            class="inline-flex items-center gap-1.5 bg-purple-50 text-purple-700 hover:bg-purple-100 px-3 py-2 rounded-xl text-[10px] font-black uppercase transition-colors border border-purple-200 whitespace-nowrap"
                                                            title="Download Stock Order">
                                                            <svg xmlns="http://www.w3.org/2000/svg"
                                                                class="h-3.5 w-3.5" fill="none"
                                                                viewBox="0 0 24 24" stroke="currentColor">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2.5"
                                                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                            </svg>
                                                            {{ __('Download') }}
                                                        </a>
                                                    @endif

                                                    <a href="{{ route('office.orders.show', $order) }}"
                                                        class="inline-flex items-center gap-1 bg-white text-blue-600 border border-blue-200 hover:bg-blue-600 hover:text-white px-4 py-2 rounded-xl text-[10px] font-black uppercase transition-all shadow-sm whitespace-nowrap">
                                                        {{ __('Manage') }}
                                                    </a>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-6 border-t border-gray-50 pt-4">{{ $allOrders->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
