<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TransactionController extends Controller
{
    /** Rows-per-page choices allowed from the page. */
    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    /**
     * Display transaction logs with filters.
     */
    public function index(Request $request)
    {
        $query = Transaction::with([
            'item.itemName',
        ]);

        // Search by item name, brand, lot, note, or who did it
        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->whereHas('item', function ($itemQuery) use ($search) {
                    $itemQuery->whereHas('itemName', function ($nameQuery) use ($search) {
                        $nameQuery->where('name', 'LIKE', "%{$search}%");
                    })
                    ->orWhere('brand', 'LIKE', "%{$search}%")
                    ->orWhere('lot', 'LIKE', "%{$search}%");
                })
                ->orWhere('note', 'LIKE', "%{$search}%")
                ->orWhere('performed_by', 'LIKE', "%{$search}%");
            });
        }

        // Filter by transaction type ("wastage" = notes starting with [WASTAGE/)
        if ($request->type === 'wastage') {
            $query->where('note', 'LIKE', '[WASTAGE/%');
        } elseif (in_array($request->type, ['in', 'out', 'adj'], true)) {
            $query->where('type', $request->type);
        }

        // Filter by month (YYYY-MM)
        if ($request->filled('month')) {
            try {
                $date = Carbon::createFromFormat('!Y-m', $request->month);

                $query->whereYear('date', $date->year)
                    ->whereMonth('date', $date->month);
            } catch (\Exception $e) {
                // Ignore invalid month filters
            }
        }

        $perPage = in_array((int) $request->input('per_page'), self::PER_PAGE_OPTIONS, true)
            ? (int) $request->input('per_page')
            : 15;

        $transactions = $query
            ->latest('date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        // Months that have transactions, newest first, for the month filter
        $months = Transaction::query()
            ->select('date')
            ->distinct()
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m'))
            ->unique()
            ->sortDesc()
            ->values()
            ->map(fn ($m) => [
                'value' => $m,
                'label' => Carbon::createFromFormat('!Y-m', $m)->format('F Y'),
            ]);

        // Active items for the Stock in / Stock out form
        $items = Item::with('itemName')
            ->where('archived', false)
            ->get()
            ->map(fn (Item $i) => [
                'id' => $i->id,
                'name' => $i->itemName?->name ?? $i->name ?? 'Unknown item',
                'brand' => $i->brand,
                'lot' => $i->lot,
                'unit' => $i->unit ?? 'pcs',
                'current_stock' => (int) $i->current_stock,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return Inertia::render('Transactions/Index', [
            'transactions' => $transactions,
            'items' => $items,
            'months' => $months,
            'filters' => [
                'search' => $request->search,
                'type' => $request->type,
                'month' => $request->month,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Record a new stock transaction (In / Out / Adjustment).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'type' => ['required', 'in:in,out,adj'],
            'qty' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date'],
            'note' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($validated) {
            $item = Item::lockForUpdate()->findOrFail($validated['item_id']);

            // Stock out can't take more than what's on the shelf
            if ($validated['type'] === 'out' && $validated['qty'] > (int) $item->current_stock) {
                throw ValidationException::withMessages([
                    'qty' => 'Insufficient stock. Current stock: ' . (int) $item->current_stock,
                ]);
            }

            Transaction::create([
                'item_id' => $item->id,
                'type' => $validated['type'],
                'qty' => $validated['qty'],
                'date' => $validated['date'],
                'performed_by' => auth()->user()->name,
                'note' => $validated['note'] ?? null,
            ]);

            $item->refreshCurrentStock();
        });

        return redirect()
            ->back()
            ->with('success', 'Transaction recorded successfully.');
    }

    /**
     * Display the transaction edit page.
     */
    public function edit(Transaction $transaction)
    {
        $transaction->load('item.itemName');

        return Inertia::render('Transactions/Edit', [
            'transaction' => $transaction,
            'items' => Item::with('itemName')
                ->where('archived', false)
                ->orderBy('id', 'desc')
                ->get(),
        ]);
    }

    /**
     * Update an existing transaction.
     */
    public function update(Request $request, Transaction $transaction)
    {
        $validated = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'type' => ['required', 'in:in,out,adj'],
            'qty' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date'],
            'note' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($validated, $transaction) {
            // Get both old and new item IDs
            $oldItemId = $transaction->item_id;
            $newItemId = (int) $validated['item_id'];

            // Lock affected items in a consistent order
            $itemIds = collect([$oldItemId, $newItemId])
                ->unique()
                ->sort()
                ->values();

            $items = Item::whereIn('id', $itemIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Update transaction details
            $transaction->update([
                'item_id' => $newItemId,
                'type' => $validated['type'],
                'qty' => $validated['qty'],
                'date' => $validated['date'],
                'note' => $validated['note'] ?? null,
            ]);

            // Recalculate stock for the old and new items
            foreach ($itemIds as $itemId) {
                $items->get($itemId)?->refreshCurrentStock();
            }

            // Don't allow an edit that leaves the item below zero
            $newItem = $items->get($newItemId)?->fresh();
            if ($newItem && (int) $newItem->current_stock < 0) {
                throw ValidationException::withMessages([
                    'qty' => 'This change would make the stock negative.',
                ]);
            }
        });

        return redirect()
            ->back()
            ->with('success', 'Transaction updated successfully.');
    }

    /**
     * Delete a transaction.
     */
    public function destroy(Transaction $transaction)
    {
        DB::transaction(function () use ($transaction) {
            $item = Item::lockForUpdate()->findOrFail($transaction->item_id);

            $transaction->delete();

            $item->refreshCurrentStock();
        });

        return redirect()
            ->back()
            ->with('success', 'Transaction deleted successfully.');
    }
}