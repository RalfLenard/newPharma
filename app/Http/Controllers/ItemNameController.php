<?php

namespace App\Http\Controllers;

use App\Models\ItemName;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ItemNameController extends Controller
{
    /**
     * Display all item names.
     */
    public function index(Request $request)
    {
        $itemNames = ItemName::query()
            ->withCount('items')
            ->when($request->search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%");
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('ItemNames/Index', [
            'itemNames' => $itemNames,
            'filters' => [
                'search' => $request->search,
            ],
        ]);
    }

    /**
     * Store a new item name.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        ItemName::create($validated);

        return redirect()
            ->route('item-names.index')
            ->with('success', 'Item name added successfully.');
    }

    /**
     * Update an existing item name.
     */
    public function update(Request $request, ItemName $itemName)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $itemName->update($validated);

        return redirect()
            ->route('item-names.index')
            ->with('success', 'Item name updated successfully.');
    }

    /**
     * Delete an item name.
     */
    public function destroy(ItemName $itemName)
    {
        // Prevent deleting names that are currently used by items.
        if ($itemName->items()->exists()) {
            return redirect()
                ->back()
                ->with('error', 'Cannot delete this item name because it is being used by existing items.');
        }

        $itemName->delete();

        return redirect()
            ->route('item-names.index')
            ->with('success', 'Item name deleted successfully.');
    }
}
