<?php

namespace App\Http\Controllers;

use App\Models\Dispense;
use App\Models\Item;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DispenseController extends Controller
{
    /**
     * Dispense records page.
     */
    public function index(): Response
    {
        $dispenses = Dispense::with('dispenseItems.item.itemName')
            ->latest()
            ->get()
            ->map(fn (Dispense $d) => [
                'id'                    => $d->id,
                'reference_no'          => $d->reference_no,
                'full_name'             => $d->full_name,
                'brgy'                  => $d->brgy,
                'date_of_birth'         => $d->date_of_birth
                    ? Carbon::parse($d->date_of_birth)->toDateString()
                    : null,
                'sex'                   => $d->sex,
                'has_philhealth'        => (bool) $d->has_philhealth,
                'philhealth_number'     => $d->philhealth_number,
                'philhealth_facility'   => $d->philhealth_facility,
                'qty'                   => (int) $d->qty,
                'dispense_by'           => $d->dispense_by,
                'dispense_by_position'  => $d->dispense_by_position,
                'received_by'           => $d->received_by,
                'receiver_relationship' => $d->receiver_relationship,
                'print_count'           => (int) $d->print_count,
                'printed_at'            => $d->printed_at,
                'created_at'            => $d->created_at,
                'dispense_items'        => $d->dispenseItems->map(fn ($line) => [
                    'id'      => $line->id,
                    'item_id' => $line->item_id,
                    'qty'     => (int) $line->qty,
                    'item'    => $line->item ? [
                        'id'   => $line->item->id,
                        'name' => $this->itemLabel($line->item),
                        'unit' => $line->item->unit ?? 'pcs',
                    ] : null,
                ])->values(),
            ]);

        $items = Item::with('itemName')
            ->get()
            ->map(fn (Item $i) => [
                'id'            => $i->id,
                'name'          => $this->itemLabel($i),
                'brand'         => $i->brand,
                'vol'           => $i->vol,
                'lot'           => $i->lot,
                'exp'           => $i->exp
                    ? Carbon::parse($i->exp)->toDateString()
                    : null,
                'sec'           => $i->sec,
                'unit'          => $i->unit ?? 'pcs',
                'archived'      => (bool) $i->archived,
                'current_stock' => (int) $i->current_stock,
            ]);

        return Inertia::render('Dispenses/Index', [
            'dispenses'   => $dispenses,
            'items'       => $items,
            'labSettings' => ['name' => config('app.name')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $lines] = $this->validated($request);

        // "Dispensed by" is always the logged-in user, with their position
        $user = $request->user();
        $data['dispense_by'] = $user->name;
        $data['dispense_by_position'] = $user->position;

        DB::transaction(function () use ($data, $lines) {
            $dispense = Dispense::create($data + [
                'qty' => collect($lines)->sum('qty'),   // total of all item lines
            ]);

            $dispense->dispenseItems()->createMany($lines);

            // Log a stock "out" transaction for every dispensed item
            $this->recordStockOut($dispense, $lines);
        });

        return back()->with('success', 'Dispense record saved.');
    }

    public function update(Request $request, Dispense $dispense): RedirectResponse
    {
        [$data, $lines] = $this->validated($request);

        // Editing keeps the person who originally dispensed. Old records saved
        // before this change get filled in with the current user.
        if (blank($dispense->dispense_by)) {
            $data['dispense_by'] = $request->user()->name;
            $data['dispense_by_position'] = $request->user()->position;
        }

        DB::transaction(function () use ($dispense, $data, $lines) {
            $dispense->update($data + ['qty' => collect($lines)->sum('qty')]);

            // Items on the old record, so their stock is recalculated too
            $oldItemIds = $dispense->dispenseItems()->pluck('item_id')->all();

            $dispense->dispenseItems()->delete();
            $dispense->dispenseItems()->createMany($lines);

            // Remove the old log entries (stock goes back), then log the new ones.
            // If stock is insufficient, everything (including the delete) is rolled back.
            $this->clearStockOut($dispense, $oldItemIds);
            $this->recordStockOut($dispense, $lines);
        });

        return back()->with('success', 'Dispense record updated.');
    }

    public function destroy(Dispense $dispense): RedirectResponse
    {
        DB::transaction(function () use ($dispense) {
            $itemIds = $dispense->dispenseItems()->pluck('item_id')->all();

            $this->clearStockOut($dispense, $itemIds);   // stock goes back to the shelf
            $dispense->delete();                         // dispense_items rows cascade
        });

        return back()->with('success', 'Dispense record deleted.');
    }

    /**
     * Printable dispense slip (Blade view). Opens in a new browser tab.
     */
    public function print(Dispense $dispense): View
    {
        $dispense->load('dispenseItems.item.itemName');

        // keep a simple print history
        $dispense->forceFill([
            'printed_at'  => now(),
            'print_count' => $dispense->print_count + 1,
        ])->saveQuietly();

        return view('Dispense', [
            'dispense' => $dispense,
            'labName'  => config('app.name'),
        ]);
    }

    /**
     * Landscape report: who received ONE specific item.
     * GET ?item_id=1[&month=2026-10]
     */
    public function itemReport(Request $request): View
    {
        $v = $request->validate([
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'month'   => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

        $item  = Item::with('itemName')->findOrFail($v['item_id']);
        $month = $v['month'] ?? null;

        // Full item name built from whatever fields exist (empty ones are skipped)
        $fullName = collect([
                $this->itemLabel($item),
                $item->generic_name ?? null,
                $item->brand ?? null,
                $item->strength ?? $item->dosage ?? null,
                $item->form ?? null,
                $item->unit ?? null,
            ])
            ->filter()
            ->unique()
            ->implode(' ');

        $dispenses = Dispense::query()
            ->with(['dispenseItems' => fn ($q) => $q->where('item_id', $item->id)])
            ->whereHas('dispenseItems', fn ($q) => $q->where('item_id', $item->id))
            ->when($month, function ($q) use ($month) {
                [$y, $m] = explode('-', $month);
                $q->whereYear('created_at', $y)->whereMonth('created_at', $m);
            })
            ->orderBy('created_at')
            ->get();

        $rows = $dispenses->map(function (Dispense $d) {
            $name         = trim((string) $d->full_name);
            $receiver     = trim((string) $d->received_by);
            $relationship = trim((string) $d->receiver_relationship);

            // Did the patient pick it up personally?
            $isPersonal = strcasecmp($name, $receiver) === 0
                || in_array(strtolower($relationship), ['self', 'personal', 'patient'], true);

            return [
                'date'         => $d->created_at->format('M d, Y'),
                'reference_no' => $d->reference_no ?: '—',
                'patient'      => $name,
                'age'          => $d->date_of_birth ? Carbon::parse($d->date_of_birth)->age : '—',
                'brgy'         => $d->brgy ?: '—',
                'qty'          => (int) $d->dispenseItems->sum('qty'),
                'received_by'  => $isPersonal ? 'Personal' : $receiver,
                'relationship' => $isPersonal ? '—' : ($relationship ?: '—'),
            ];
        });

        return view('DispenseItemReport', [
            'labName'    => config('app.name'),
            'item'       => $item,
            'itemName'   => $fullName,
            'rows'       => $rows,
            'totalQty'   => $rows->sum('qty'),
            'monthLabel' => $month ? Carbon::createFromFormat('!Y-m', $month)->format('F Y') : 'All dates',
            'generated'  => now()->format('M d, Y h:i A'),
        ]);
    }

    /* ───────────── Helpers ───────────── */

    /**
     * Display name of an item (from the item_names table, falling back to the item itself).
     */
    private function itemLabel(Item $item): string
    {
        return $item->itemName?->name ?? $item->name ?? 'Unknown item';
    }

    /**
     * Unique marker stored at the end of the transaction note so we can
     * find/remove the transactions that belong to one dispense record.
     */
    private function marker(Dispense $dispense): string
    {
        return "(Dispense #{$dispense->id})";
    }

    /**
     * Delete this dispense's "out" transactions and recalculate stock
     * for the items that were on it.
     *
     * @param array<int, int> $itemIds
     */
    private function clearStockOut(Dispense $dispense, array $itemIds = []): void
    {
        Transaction::where('type', 'out')
            ->where('note', 'like', '%' . $this->marker($dispense))
            ->delete();

        if ($itemIds) {
            Item::whereIn('id', array_unique($itemIds))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->each(fn (Item $item) => $item->refreshCurrentStock());
        }
    }

    /**
     * Create one "out" transaction per line, after checking stock,
     * then recalculate each item's current stock.
     *
     * @param array<int, array{item_id:int, qty:int}> $lines
     */
    private function recordStockOut(Dispense $dispense, array $lines): void
    {
        $items = Item::with('itemName')
            ->whereIn('id', collect($lines)->pluck('item_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $date = $dispense->created_at->toDateString();

        foreach ($lines as $line) {
            $item      = $items[$line['item_id']];
            $available = (int) $item->current_stock;

            if ($line['qty'] > $available) {
                throw ValidationException::withMessages([
                    'items' => "Not enough stock for \"{$this->itemLabel($item)}\" (available: {$available}, requested: {$line['qty']}).",
                ]);
            }

            Transaction::create([
                'item_id'      => $item->id,
                'type'         => 'out',
                'qty'          => $line['qty'],
                'date'         => $date,
                'performed_by' => $dispense->dispense_by,
                'note'         => "Dispensed to {$dispense->full_name} " . $this->marker($dispense),
            ]);

            $item->refreshCurrentStock();
        }
    }

    /* ───────────── Validation ───────────── */

    /**
     * @return array{0: array, 1: array<int, array{item_id:int, qty:int}>}
     */
    private function validated(Request $request): array
    {
        $v = $request->validate([
            // Patient information
            'full_name'           => ['required', 'string', 'max:255'],
            'brgy'                => ['nullable', 'string', 'max:255'],
            'date_of_birth'       => ['nullable', 'date', 'before_or_equal:today'],
            'sex'                 => ['nullable', Rule::in(['Male', 'Female'])],

            // PhilHealth
            'has_philhealth'      => ['boolean'],
            'philhealth_number'   => ['nullable', 'string', 'regex:/^\d{2}-?\d{9}-?\d$/'],
            'philhealth_facility' => ['nullable', 'string', 'max:255'],

            // Items
            'items'               => ['required', 'array', 'min:1'],
            'items.*.item_id'     => ['required', 'integer', 'distinct', 'exists:items,id'],
            'items.*.qty'         => ['required', 'integer', 'min:1'],

            // Dispensing ("dispense_by" is set from the logged-in user, not the form)
            'received_by'           => ['required', 'string', 'max:255'],
            'receiver_relationship' => ['nullable', 'string', 'max:255'],
        ], [
            'items.required' => 'Add at least one item to dispense.',
            'items.min'      => 'Add at least one item to dispense.',
        ]);

        $lines = collect($v['items'])
            ->map(fn ($l) => ['item_id' => (int) $l['item_id'], 'qty' => (int) $l['qty']])
            ->values()
            ->all();

        unset($v['items']);

        $v['has_philhealth'] = (bool) ($v['has_philhealth'] ?? false);
        if (! $v['has_philhealth']) {
            $v['philhealth_number']   = null;
            $v['philhealth_facility'] = null;
        }

        return [$v, $lines];
    }
}