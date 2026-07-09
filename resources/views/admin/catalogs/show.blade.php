<x-app-layout>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-8">
            <div class="flex items-center gap-6 mb-6">

                <div class="flex items-center gap-4">
                    <a href="{{ route('catalogs.index') }}"
                        class="text-xs font-black uppercase text-gray-400 hover:text-gray-600 transition tracking-widest">
                        &larr; {{ __('Back To Catalogs') }}
                    </a>
                    @can('edit_catalogs')
                        <a href="{{ route('catalogs.edit', $catalog) }}"
                            class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2.5 rounded-2xl text-[10px] font-black uppercase transition-all shadow-lg shadow-blue-100 flex items-center gap-2">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path
                                    d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                            </svg>
                            {{ __('Edit') }}
                        </a>
                    @endcan
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-[2.5rem] border border-gray-100 p-10">
                <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-6">
                    <div>
                        <div class="text-[10px] font-black uppercase text-gray-400 mb-2 tracking-widest">Catalog Name
                        </div>
                        <div class="text-3xl font-black text-gray-900 uppercase">{{ $catalog->name }}</div>
                    </div>
                    <div class="flex gap-8">
                        <div>
                            <div class="text-[10px] font-black uppercase text-gray-400 mb-1 tracking-widest">Total
                                Products</div>
                            <div class="text-xl font-bold text-blue-600">{{ $catalog->items->count() }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-[2.5rem] border border-gray-100 p-10">
                <div
                    class="text-[10px] font-black uppercase text-gray-400 tracking-widest flex items-center gap-2 mb-8">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path d="M4 6h16M4 10h16M4 14h16M4 18h16" />
                    </svg>
                    {{ __('Assigned Products by Category') }}
                </div>

                @if (empty($groupedItems) && empty($uncategorized))
                    <div
                        class="p-8 bg-gray-50 rounded-2xl border border-gray-100 text-gray-400 text-[11px] font-bold text-center uppercase tracking-wider">
                        {{ __('No products assigned to this catalog yet.') }}
                    </div>
                @else
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        @foreach ($groupedItems as $categoryName => $data)
                            <div
                                class="flex flex-col border border-gray-200 rounded-2xl overflow-hidden shadow-sm bg-white h-[350px]">
                                <div
                                    class="bg-gray-50 p-4 border-b border-gray-100 flex justify-between items-center shrink-0">
                                    <div>
                                        <h3
                                            class="text-sm font-black text-gray-800 uppercase tracking-wide truncate max-w-[200px]">
                                            {{ $categoryName }}</h3>
                                    </div>
                                    <span
                                        class="bg-blue-100 text-blue-700 px-2 py-1 rounded-md text-[10px] font-bold">{{ count($data['items']) }}
                                        Items</span>
                                </div>
                                <div class="flex-1 overflow-y-auto p-3 custom-scrollbar space-y-2 bg-white">
                                    @foreach ($data['items'] as $item)
                                        <div class="flex items-center p-3 border border-gray-100 bg-gray-50 rounded-xl">
                                            <div class="flex-1 min-w-0">
                                                <div
                                                    class="text-[9px] font-black text-gray-400 uppercase tracking-tighter truncate">
                                                    {{ $item->sku }}</div>
                                                <div
                                                    class="text-xs font-bold text-gray-800 leading-tight mt-0.5 uppercase truncate">
                                                    {{ $item->name }}</div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

        </div>
    </div>
</x-app-layout>
