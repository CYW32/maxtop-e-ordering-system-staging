<?php

namespace App\Http\Controllers;

use App\Models\Catalog;
use App\Models\Item;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('view_catalogs');

        $query = Catalog::query();

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $catalogs = $query->withCount('items')->latest()->paginate(15)->withQueryString();

        return view('admin.catalogs.index', compact('catalogs'));
    }

    // 更新：将 Catalog 里的商品按分类打包，传给前端
    public function show(Catalog $catalog)
    {
        Gate::authorize('view_catalogs');

        // 载入商品及其所属分类
        $catalog->load('items.categories');

        // 将商品按分类名称重新分组，方便前端生成 3x3 界面
        $groupedItems = [];
        $uncategorized = [];

        foreach ($catalog->items as $item) {
            if ($item->categories->isEmpty()) {
                $uncategorized[] = $item;
            } else {
                foreach ($item->categories as $category) {
                    $groupedItems[$category->name]['category'] = $category;
                    $groupedItems[$category->name]['items'][] = $item;
                }
            }
        }

        // 按分类名称字母排序
        ksort($groupedItems);

        return view('admin.catalogs.show', compact('catalog', 'groupedItems', 'uncategorized'));
    }

    public function create()
    {
        // 获取所有带有活跃商品的分类
        $categories = Category::with([
            'items' => function ($query) {
                $query->where('status', 'active')->orderBy('name');
            },
        ])
            ->whereHas('items')
            ->orderBy('name')
            ->get();

        return view('admin.catalogs.create', compact('categories'));
    }

    public function store(Request $request)
    {
        if (!auth()->user()->can('view_catalogs') || !auth()->user()->can('create_catalogs') || !auth()->user()->can('edit_catalogs')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:catalogs,name',
            'items' => 'nullable|array',
            'items.*' => 'exists:items,id',
        ]);

        $catalog = Catalog::create([
            'name' => $validated['name'],
        ]);

        if ($request->has('items')) {
            $catalog->items()->sync($request->input('items', []));
        }

        return redirect()
            ->route('catalogs.index')
            ->with('success', "Catalog ({$catalog->name}) created successfully.");
    }

    public function edit(Catalog $catalog)
    {
        if (!auth()->user()->can('view_catalogs') || !auth()->user()->can('create_catalogs') || !auth()->user()->can('edit_catalogs')) {
            abort(403);
        }

        $categories = Category::with([
            'items' => function ($query) {
                $query->where('status', 'active')->orderBy('name');
            },
        ])
            ->whereHas('items')
            ->orderBy('name')
            ->get();

        $assignedItemIds = $catalog->items()->pluck('items.id')->toArray();

        return view('admin.catalogs.edit', compact('catalog', 'categories', 'assignedItemIds'));
    }

    public function update(Request $request, Catalog $catalog)
    {
        if (!auth()->user()->can('view_catalogs') || !auth()->user()->can('create_catalogs') || !auth()->user()->can('edit_catalogs')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:catalogs,name,' . $catalog->id,
            'items' => 'nullable|array',
            'items.*' => 'exists:items,id',
            'status' => 'sometimes|in:active,inactive',
        ]);

        $catalog->update([
            'name' => $validated['name'],
            'status' => $validated['status'] ?? $catalog->status,
        ]);

        if ($request->has('items')) {
            $catalog->items()->sync($request->input('items', []));
        } else {
            $catalog->items()->sync([]);
        }

        return redirect()
            ->route('catalogs.index')
            ->with('success', "Catalog ({$catalog->name}) updated successfully.");
    }

    public function destroy(Catalog $catalog)
    {
        Gate::authorize('edit_catalogs');

        if (!$catalog->canBeDeleted()) {
            return redirect()
                ->back()
                ->with('error', "Cannot delete Catalog ({$catalog->name}) while customers are assigned to it.");
        }

        $catalogName = $catalog->name;
        $catalog->delete();

        return redirect()
            ->route('catalogs.index')
            ->with('success', "Catalog ({$catalogName}) deleted successfully.");
    }
}
