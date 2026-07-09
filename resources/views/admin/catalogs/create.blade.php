<x-app-layout>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-8">

            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                <div class="flex items-center gap-4">
                    <a href="{{ route('catalogs.index') }}"
                        class="text-[11px] font-black uppercase text-gray-400 hover:text-gray-600 transition tracking-widest">
                        &larr; {{ __('Back To Catalogs') }}
                    </a>
                </div>
            </div>

            <form action="{{ route('catalogs.store') }}" method="POST" class="space-y-8">
                @csrf

                {{-- 目录名称输入区 --}}
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-[2.5rem] border border-gray-100 p-10">
                    <div
                        class="text-[10px] font-black uppercase text-gray-400 mb-6 tracking-widest flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="2.5">
                            <path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        {{ __('Catalog Identity') }}
                    </div>
                    <div class="max-w-xl">
                        <x-input-label for="name" :value="__('Catalog Folder Name')"
                            class="text-[10px] font-black uppercase text-gray-400 mb-1" />
                        <x-text-input id="name" name="name" type="text"
                            class="mt-1 block w-full text-lg font-bold text-gray-900 uppercase" :value="old('name')"
                            required autofocus placeholder="e.g. 2026 VIP MENU" />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>
                </div>

                {{-- 3x3 网格分类与商品选择区 --}}
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-[2.5rem] border border-gray-100 p-10">

                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-8">
                        <div>
                            <div
                                class="text-[10px] font-black uppercase text-gray-400 tracking-widest flex items-center gap-2 mb-2">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                    stroke-width="2.5">
                                    <path d="M4 6h16M4 10h16M4 14h16M4 18h16" />
                                </svg>
                                {{ __('Assign Products (3x3 Grid)') }}
                            </div>
                            <p class="text-[11px] font-bold text-gray-400">Search categories or products directly to
                                filter.</p>
                        </div>

                        {{-- 实时搜索框 --}}
                        <div class="w-full md:w-1/3 relative">
                            <input type="text" id="categorySearch" placeholder="🔍 Search Category, SKU or Name..."
                                class="w-full border-gray-300 rounded-xl shadow-sm focus:ring-blue-500 text-sm font-bold py-2.5 px-4">
                        </div>
                    </div>

                    @if ($categories->isEmpty())
                        <div
                            class="p-8 bg-gray-50 rounded-2xl border border-gray-100 text-gray-400 text-[11px] font-bold text-center uppercase tracking-wider">
                            {{ __('No categories with active products found.') }}
                        </div>
                    @else
                        <div id="gridContainer" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                            @foreach ($categories as $category)
                                <div class="category-card search-visible flex flex-col border border-gray-200 rounded-2xl overflow-hidden shadow-sm bg-white h-[350px]"
                                    data-name="{{ strtolower($category->name) }}">

                                    <div
                                        class="bg-gray-50 p-4 border-b border-gray-100 flex justify-between items-center shrink-0">
                                        <div>
                                            <h3
                                                class="text-sm font-black text-gray-800 uppercase tracking-wide truncate max-w-[150px]">
                                                {{ $category->name }}</h3>
                                            <span
                                                class="text-[10px] font-bold text-blue-500 uppercase">{{ $category->items->count() }}
                                                Items</span>
                                        </div>
                                        <button type="button"
                                            class="tick-all-btn text-[10px] font-bold uppercase bg-blue-50 text-blue-600 px-2 py-1.5 rounded-lg border border-blue-200 hover:bg-blue-100 transition">
                                            Tick All
                                        </button>
                                    </div>

                                    <div class="flex-1 overflow-y-auto p-3 custom-scrollbar space-y-2 bg-white">
                                        @foreach ($category->items as $item)
                                            <label
                                                class="item-label relative flex items-center p-3 border rounded-xl hover:bg-gray-50 transition cursor-pointer {{ in_array($item->id, old('items', [])) ? 'bg-blue-50 border-blue-200' : 'bg-white border-gray-100' }}">
                                                <input name="items[]" value="{{ $item->id }}" type="checkbox"
                                                    class="item-checkbox focus:ring-blue-500 h-4 w-4 text-blue-600 border-gray-300 rounded-md mr-3"
                                                    {{ in_array($item->id, old('items', [])) ? 'checked' : '' }}>
                                                <div class="flex-1 min-w-0">
                                                    <div
                                                        class="text-[9px] font-black text-blue-500 uppercase tracking-tighter truncate">
                                                        {{ $item->sku }}</div>
                                                    <div
                                                        class="text-xs font-bold text-gray-800 leading-tight mt-0.5 uppercase truncate item-text-name">
                                                        {{ $item->name }}</div>
                                                </div>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        {{-- 分页控制 --}}
                        <div class="flex items-center justify-between mt-8 pt-6 border-t border-gray-100">
                            <button type="button" id="prevPage"
                                class="px-4 py-2 bg-gray-100 text-gray-600 text-[11px] font-black uppercase rounded-lg hover:bg-gray-200 disabled:opacity-50 transition">
                                &larr; Prev
                            </button>
                            <div class="text-[11px] font-bold text-gray-500 uppercase tracking-widest" id="pageInfo">
                                Page 1 of X
                            </div>
                            <button type="button" id="nextPage"
                                class="px-4 py-2 bg-gray-100 text-gray-600 text-[11px] font-black uppercase rounded-lg hover:bg-gray-200 disabled:opacity-50 transition">
                                Next &rarr;
                            </button>
                        </div>
                    @endif
                </div>

                {{-- 提交按钮 --}}
                <div class="flex items-center justify-end gap-6 px-4 pb-10">
                    <button type="submit"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-8 py-3.5 rounded-[2rem] text-[11px] font-black uppercase tracking-[0.1em] transition-all shadow-lg shadow-blue-100">
                        {{ __('Create Folder & Save Products') }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- JS: 更新后的超级搜索 & 分页 --}}
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('categorySearch');
            const allCards = Array.from(document.querySelectorAll('.category-card'));
            let visibleCards = [...allCards];

            const itemsPerPage = 9;
            let currentPage = 1;
            let totalPages = Math.ceil(visibleCards.length / itemsPerPage);

            const prevBtn = document.getElementById('prevPage');
            const nextBtn = document.getElementById('nextPage');
            const pageInfo = document.getElementById('pageInfo');

            function renderPage() {
                allCards.forEach(card => card.style.display = 'none');

                const start = (currentPage - 1) * itemsPerPage;
                const end = start + itemsPerPage;

                visibleCards.slice(start, end).forEach(card => {
                    card.style.display = 'flex';
                });

                if (pageInfo) pageInfo.textContent = `Page ${currentPage} of ${totalPages || 1}`;
                if (prevBtn) prevBtn.disabled = currentPage === 1;
                if (nextBtn) nextBtn.disabled = currentPage === totalPages || totalPages === 0;
            }

            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const searchTerm = this.value.toLowerCase();

                    allCards.forEach(card => {
                        const catName = card.getAttribute('data-name');
                        const items = card.querySelectorAll('.item-label');
                        let hasVisibleItem = false;

                        items.forEach(item => {
                            const itemText = item.textContent.toLowerCase();
                            // 如果整个分类名匹配，或者商品名匹配，就显示该商品
                            if (catName.includes(searchTerm) || itemText.includes(
                                    searchTerm)) {
                                item.style.display = 'flex';
                                hasVisibleItem = true;
                            } else {
                                item.style.display = 'none';
                            }
                        });

                        if (hasVisibleItem) {
                            card.classList.add('search-visible');
                        } else {
                            card.classList.remove('search-visible');
                        }
                    });

                    visibleCards = allCards.filter(card => card.classList.contains('search-visible'));
                    totalPages = Math.ceil(visibleCards.length / itemsPerPage);
                    currentPage = 1;
                    renderPage();
                });
            }

            if (prevBtn) prevBtn.addEventListener('click', () => {
                if (currentPage > 1) {
                    currentPage--;
                    renderPage();
                }
            });
            if (nextBtn) nextBtn.addEventListener('click', () => {
                if (currentPage < totalPages) {
                    currentPage++;
                    renderPage();
                }
            });
            renderPage();

            // 勾选样式与逻辑
            document.querySelectorAll('.tick-all-btn').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const card = this.closest('.category-card');
                    // 只影响当前看得见（搜索过滤后）的 checkbox
                    const visibleLabels = Array.from(card.querySelectorAll('.item-label')).filter(
                        l => l.style.display !== 'none');
                    const checkboxes = visibleLabels.map(l => l.querySelector('.item-checkbox'));

                    let allChecked = checkboxes.every(cb => cb.checked);
                    checkboxes.forEach(cb => {
                        cb.checked = !allChecked;
                        const label = cb.closest('.item-label');
                        if (cb.checked) {
                            label.classList.add('bg-blue-50', 'border-blue-200');
                            label.classList.remove('bg-white', 'border-gray-100');
                        } else {
                            label.classList.remove('bg-blue-50', 'border-blue-200');
                            label.classList.add('bg-white', 'border-gray-100');
                        }
                    });
                    this.textContent = allChecked ? 'Tick All' : 'Untick All';
                });
            });

            document.querySelectorAll('.item-checkbox').forEach(cb => {
                cb.addEventListener('change', function() {
                    const label = this.closest('.item-label');
                    if (this.checked) {
                        label.classList.add('bg-blue-50', 'border-blue-200');
                        label.classList.remove('bg-white', 'border-gray-100');
                    } else {
                        label.classList.remove('bg-blue-50', 'border-blue-200');
                        label.classList.add('bg-white', 'border-gray-100');
                    }
                });
            });
        });
    </script>
</x-app-layout>
