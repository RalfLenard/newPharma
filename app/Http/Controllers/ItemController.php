<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ItemName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ItemController extends Controller
{
    /** Items expiring within this many days count as "expiring soon". */
    private const NEAR_EXPIRY_DAYS = 90;

    /** Stock at or below this % of the quantity received counts as "low stock". */
    private const LOW_STOCK_PERCENT = 20;

    /** Rows-per-page choices allowed from the page. */
    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    /** Alert filters the page can ask for with ?alert=… */
    private const ALERTS = ['expired', 'near_expiry', 'low_stock', 'out_of_stock', 'needs_order', 'on_order'];

    /**
     * Display a listing of items.
     */
    public function index(Request $request)
    {
        $query = Item::with([
            'itemName',
            'latestTransaction',
        ]);

        // Search by item name, brand, or lot number
        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->whereHas('itemName', function ($subQuery) use ($search) {
                    $subQuery->where('name', 'LIKE', "%{$search}%");
                })
                ->orWhere('brand', 'LIKE', "%{$search}%")
                ->orWhere('lot', 'LIKE', "%{$search}%");
            });
        }

        // Filter by section
        if ($request->filled('section')) {
            $query->where('sec', $request->section);
        }

        // Filter by status
        if ($request->status === 'active') {
            $query->where('archived', false);
        } elseif ($request->status === 'archived') {
            $query->where('archived', true);
        }

        // Filter by alert card (expired, near expiry, low stock, …)
        $alert = in_array($request->alert, self::ALERTS, true) ? $request->alert : null;

        if ($alert) {
            $this->applyAlert($query, $alert);
        }

        // Group by category first (items with no category go last),
        // so the page can show one section per category
        $query->orderByRaw("CASE WHEN sec IS NULL OR TRIM(sec) = '' THEN 1 ELSE 0 END")
            ->orderBy('sec');

        // Inside each category: most urgent first when an alert card is selected
        match ($alert) {
            'expired', 'near_expiry' => $query->orderBy('exp'),
            'low_stock', 'out_of_stock', 'needs_order' => $query->orderBy('current_stock'),
            'on_order' => $query->orderBy('current_stock')->orderByDesc('order_qty'),
            default => $query->latest(),
        };

        $perPage = in_array((int) $request->input('per_page'), self::PER_PAGE_OPTIONS, true)
            ? (int) $request->input('per_page')
            : 15;

        $items = $query
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('Items/Index', [
            'items' => $items,
            'itemNames' => ItemName::orderBy('name')->get(['id', 'name']),

            // Every category typed on an item, for the "All categories" filter
            'sections' => Item::whereNotNull('sec')
                ->where('sec', '!=', '')
                ->distinct()
                ->orderBy('sec')
                ->pluck('sec'),

            // Counts for the alert cards at the top of the page
            'alerts' => $this->alertCounts(),

            // Item names that already have a healthy or on-order batch,
            // so their low / empty batches don't need ordering again
            'coveredItemNames' => $this->coveredItemNamesQuery()
                ->distinct()
                ->pluck('item_name_id')
                ->values(),
            'alertSettings' => [
                'near_expiry_days' => self::NEAR_EXPIRY_DAYS,
                'low_stock_percent' => self::LOW_STOCK_PERCENT,
            ],

            'filters' => [
                'search' => $request->search,
                'section' => $request->section,
                'status' => $request->status,
                'alert' => $alert,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Store a newly created item.
     */
    public function store(Request $request)
    {
        $validated = $request->validate($this->rules() + [
            // Set when this new batch is the delivery of another item's order
            'received_from_id' => ['nullable', 'integer', 'exists:items,id'],
        ]);

        $receivedFromId = $validated['received_from_id'] ?? null;
        unset($validated['received_from_id']);

        $validated = $this->withDefaults($validated);

        $remaining = DB::transaction(function () use ($validated, $receivedFromId) {
            $item = Item::create($validated);

            // Start current_stock at the beginning balance
            $item->refreshCurrentStock();

            if (! $receivedFromId) {
                return null;
            }

            // Take the quantity just received off the order. A partial delivery
            // leaves the rest on order (e.g. 1000 ordered, 500 received → 500 left).
            $orderedItem = Item::lockForUpdate()->findOrFail($receivedFromId);
            $received = (int) ($validated['beginning_balance'] ?? 0);
            $left = max(0, (int) $orderedItem->order_qty - $received);

            $orderedItem->update(['order_qty' => $left]);

            return $left;
        });

        $message = match (true) {
            $remaining === null => 'Item created successfully.',
            $remaining > 0 => "Delivery received. {$remaining} still on order.",
            default => 'Order fully received. A new batch was added and the order was cleared.',
        };

        return redirect()
            ->back()
            ->with('success', $message);
    }

    /**
     * Display the specified item.
     */
    public function show(Item $item)
    {
        $item->load([
            'itemName',
            'transactions',
            'transfers',
        ]);

        return Inertia::render('Items/Show', [
            'item' => $item,
        ]);
    }

    /**
     * Update the specified item.
     */
    public function update(Request $request, Item $item)
    {
        $validated = $this->withDefaults($request->validate($this->rules()));

        $item->update($validated);

        // The beginning balance may have changed
        $item->refreshCurrentStock();

        return redirect()
            ->back()
            ->with('success', 'Item updated successfully.');
    }

    /**
     * Archive the specified item.
     */
    public function destroy(Request $request, Item $item)
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $item->update([
            'archived' => true,
            'archived_date' => now()->toDateString(),
            'archived_reason' => $validated['reason'] ?? null,
        ]);

        return redirect()
            ->back()
            ->with('success', 'Item archived successfully.');
    }

    /**
     * Restore an archived item.
     */
    public function restore(Item $item)
    {
        $item->update([
            'archived' => false,
            'archived_date' => null,
            'archived_reason' => null,
        ]);

        return redirect()
            ->back()
            ->with('success', 'Item restored successfully.');
    }

    /* ───────────── Alerts ───────────── */

    /**
     * Narrow a query to one alert group. Only active (not archived) items count.
     */
    private function applyAlert(Builder $query, string $alert): Builder
    {
        $today = now()->toDateString();
        $soon = now()->addDays(self::NEAR_EXPIRY_DAYS)->toDateString();
        $lowRatio = self::LOW_STOCK_PERCENT / 100;

        $query->where('archived', false);

        return match ($alert) {
            // Past expiry and still on the shelf
            'expired' => $query
                ->whereNotNull('exp')
                ->whereDate('exp', '<', $today)
                ->where('current_stock', '>', 0),

            // Expires within NEAR_EXPIRY_DAYS and still on the shelf
            'near_expiry' => $query
                ->whereNotNull('exp')
                ->whereDate('exp', '>=', $today)
                ->whereDate('exp', '<=', $soon)
                ->where('current_stock', '>', 0),

            // Some stock left, but at or below LOW_STOCK_PERCENT of what was received
            'low_stock' => $query
                ->where('current_stock', '>', 0)
                ->where('beginning_balance', '>', 0)
                ->whereRaw('current_stock <= beginning_balance * ?', [$lowRatio]),

            // Nothing left
            'out_of_stock' => $query
                ->where('current_stock', '<=', 0),

            // Low or out of stock, nothing on order, and no other batch of the
            // same item name is on order or still well stocked (e.g. just received)
            'needs_order' => $query
                ->where(function ($q) use ($lowRatio) {
                    $q->where('current_stock', '<=', 0)
                        ->orWhere(function ($q2) use ($lowRatio) {
                            $q2->where('beginning_balance', '>', 0)
                                ->whereRaw('current_stock <= beginning_balance * ?', [$lowRatio]);
                        });
                })
                ->where(function ($q) {
                    $q->whereNull('order_qty')->orWhere('order_qty', '<=', 0);
                })
                ->whereNotIn('item_name_id', $this->coveredItemNamesQuery()->select('item_name_id')),

            // Has a quantity on order
            'on_order' => $query
                ->where('order_qty', '>', 0),

            default => $query,
        };
    }

    /**
     * Active batches that "cover" their item name: something is on order,
     * or the batch still has healthy stock (above the low-stock level).
     */
    private function coveredItemNamesQuery(): Builder
    {
        $lowRatio = self::LOW_STOCK_PERCENT / 100;

        return Item::query()
            ->where('archived', false)
            ->whereNotNull('item_name_id')
            ->where(function ($q) use ($lowRatio) {
                $q->where('order_qty', '>', 0)
                    ->orWhere(function ($q2) use ($lowRatio) {
                        $q2->where('current_stock', '>', 0)
                            ->where(function ($q3) use ($lowRatio) {
                                $q3->where('beginning_balance', '<=', 0)
                                    ->orWhereRaw('current_stock > beginning_balance * ?', [$lowRatio]);
                            });
                    });
            });
    }

    /**
     * How many active items fall in each alert group.
     *
     * @return array<string, int>
     */
    private function alertCounts(): array
    {
        $counts = [];

        foreach (self::ALERTS as $alert) {
            $counts[$alert] = $this->applyAlert(Item::query(), $alert)->count();
        }

        return $counts;
    }

    /* ───────────── Validation ───────────── */

    /**
     * Validation rules shared by store() and update().
     */
    private function rules(): array
    {
        return [
            'item_name_id' => ['required', 'integer', 'exists:item_names,id'],
            'vol' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'sec' => ['nullable', 'string', 'max:255'],
            'lot' => ['nullable', 'string', 'max:255'],
            'exp' => ['nullable', 'date'],
            'fund' => ['nullable', 'string', 'max:255'],
            'order_qty' => ['nullable', 'integer', 'min:0'],
            'beginning_balance' => ['nullable', 'integer', 'min:0'],
            'unit' => ['required', 'string', 'max:255'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'quarter_delivered' => ['nullable', 'string', 'max:255'],
            'date_received' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ];
    }

    /**
     * Defaults for optional numeric fields (empty inputs arrive as null).
     */
    private function withDefaults(array $validated): array
    {
        $validated['order_qty'] = $validated['order_qty'] ?? 0;
        $validated['beginning_balance'] = $validated['beginning_balance'] ?? 0;
        $validated['unit_cost'] = $validated['unit_cost'] ?? 0;

        return $validated;
    }
}