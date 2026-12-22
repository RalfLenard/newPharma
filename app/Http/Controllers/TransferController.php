<?php

namespace App\Http\Controllers;

use App\Models\Transfer;
use App\Models\PrintTransfer;
use App\Models\Item;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;

class TransferController extends Controller
{
    /**
     * Transfers index page.
     */
    public function index()
    {
        $transfers = Transfer::with('item.itemName')
            ->latest()
            ->get()
            ->map(fn ($t) => [
                'id'             => $t->id,
                'item_id'        => $t->item_id,
                'qty'            => $t->qty,
                'destination'    => $t->destination,
                'remarks'        => $t->remarks,
                'date'           => $t->date,
                'created_at'     => $t->created_at,
                'transaction_id' => $t->transaction_id,
                'item_name'      => $t->item?->itemName?->name,
            ]);

        $items = Item::with('itemName')
            ->get()
            ->map(fn ($i) => [
                'id'            => $i->id,
                'name'          => $i->itemName?->name ?? $i->name,
                'unit'          => $i->unit ?? 'pcs',
                'current_stock' => (int) $i->current_stock,
                'received_date' => $this->receivedDate($i),
            ]);

        return Inertia::render('Transfers/Index', [
            'transfers' => $transfers,
            'items'     => $items,
        ]);
    }

    /**
     * Store a new transfer.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'qty' => ['required', 'integer', 'min:1'],
            'destination' => ['required', 'string', 'max:255'],
            'remarks' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
        ]);

        $transfer = DB::transaction(function () use ($validated) {
            $item = Item::lockForUpdate()->findOrFail($validated['item_id']);

            $this->ensureNotBeforeReceived($item, $validated['date']);

            $currentStock = $this->getCurrentStock($item);

            if ($currentStock < $validated['qty']) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'qty' => 'Insufficient stock. Current stock: ' . $currentStock,
                ]);
            }

            $noteParts = [
                'Transfer',
                $validated['date'],
                "To: {$validated['destination']}",
                $validated['remarks'],
            ];

            $transaction = Transaction::create([
                'item_id' => $item->id,
                'type' => 'out',
                'qty' => $validated['qty'],
                'date' => $validated['date'],
                'performed_by' => auth()->user()->name,
                'note' => implode(' | ', $noteParts),
            ]);

            $transfer = Transfer::create([
                'item_id' => $item->id,
                'qty' => $validated['qty'],
                'destination' => $validated['destination'],
                'remarks' => $validated['remarks'],
                'date' => $validated['date'],
                'created_by' => auth()->id(),
                'transaction_id' => $transaction->id,
            ]);

            $item->refreshCurrentStock();

            return $transfer;
        });

        if ($request->wantsJson()) {
            return response()->json([
                'message'  => 'Item transferred successfully.',
                'transfer' => $transfer->fresh(),
            ], 201);
        }

        return redirect()
            ->back()
            ->with('success', 'Item transferred successfully.');
    }

    /**
     * Update an existing transfer.
     */
    public function update(Request $request, Transfer $transfer)
    {
        $validated = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'qty' => ['required', 'integer', 'min:1'],
            'destination' => ['required', 'string', 'max:255'],
            'remarks' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
        ]);

        DB::transaction(function () use ($transfer, $validated) {
            $oldItemId = $transfer->item_id;
            $newItemId = (int) $validated['item_id'];

            $itemIds = collect([$oldItemId, $newItemId])
                ->unique()
                ->sort()
                ->values();

            $items = Item::whereIn('id', $itemIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $newItem = $items->get($newItemId);

            if (!$newItem) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'item_id' => 'The selected item could not be found.',
                ]);
            }

            $this->ensureNotBeforeReceived($newItem, $validated['date']);

            // Add back the old transfer quantity when checking available stock
            $availableStock = $this->getCurrentStock($newItem);

            if ($oldItemId == $newItemId) {
                $availableStock += $transfer->qty;
            }

            if ($availableStock < $validated['qty']) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'qty' => 'Insufficient stock. Available: ' . $availableStock,
                ]);
            }

            $note = implode(' | ', [
                'Transfer',
                $validated['date'],
                "To: {$validated['destination']}",
                $validated['remarks'],
            ]);

            $transaction = $transfer->transaction_id
                ? Transaction::find($transfer->transaction_id)
                : null;

            if (!$transaction) {
                $transaction = Transaction::create([
                    'item_id' => $newItemId,
                    'type' => 'out',
                    'qty' => $validated['qty'],
                    'date' => $validated['date'],
                    'performed_by' => auth()->user()->name,
                    'note' => $note,
                ]);
            } else {
                $transaction->update([
                    'item_id' => $newItemId,
                    'type' => 'out',
                    'qty' => $validated['qty'],
                    'date' => $validated['date'],
                    'note' => $note,
                ]);
            }

            $transfer->update([
                'item_id' => $newItemId,
                'qty' => $validated['qty'],
                'destination' => $validated['destination'],
                'remarks' => $validated['remarks'],
                'date' => $validated['date'],
                'transaction_id' => $transaction->id,
            ]);

            // Recalculate both affected items
            foreach ($itemIds as $itemId) {
                $items->get($itemId)?->refreshCurrentStock();
            }
        });

        if ($request->wantsJson()) {
            return response()->json([
                'message'  => 'Transfer updated successfully.',
                'transfer' => $transfer->fresh(),
            ]);
        }

        return redirect()
            ->back()
            ->with('success', 'Transfer updated successfully.');
    }

    /**
     * Delete a transfer and its linked transaction.
     */
    public function destroy(Request $request, Transfer $transfer)
    {
        DB::transaction(function () use ($transfer) {
            $item = Item::lockForUpdate()->findOrFail($transfer->item_id);

            if ($transfer->transaction_id) {
                Transaction::where('id', $transfer->transaction_id)->delete();
            }

            $transfer->delete();

            $item->refreshCurrentStock();
        });

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Transfer deleted successfully.']);
        }

        return redirect()
            ->back()
            ->with('success', 'Transfer deleted successfully.');
    }

    /**
     * The day the batch was received (date received, or the day it was added).
     */
    private function receivedDate(Item $item): ?string
    {
        $date = $item->date_received ?: $item->created_at;

        return $date ? \Carbon\Carbon::parse($date)->toDateString() : null;
    }

    /**
     * A transfer can't be dated before the batch was received.
     */
    private function ensureNotBeforeReceived(Item $item, string $date): void
    {
        $received = $this->receivedDate($item);

        if ($received && \Carbon\Carbon::parse($date)->toDateString() < $received) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'date' => 'The transfer date can\'t be before the item was received ('
                    . \Carbon\Carbon::parse($received)->format('M d, Y') . ').',
            ]);
        }
    }

    /**
     * Get current stock.
     */
    private function getCurrentStock(Item $item): int
    {
        return (int) $item->current_stock;
    }

    /**
     * Save print history and generate a reference ID.
     */
    public function print(Request $request)
    {
        $validated = $request->validate([
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'prepared_by_position' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();

        // Position comes from the user's account. If the account has none yet,
        // use the one typed in the form and save it to the account for next time.
        $position = filled($user->position)
            ? $user->position
            : trim((string) ($validated['prepared_by_position'] ?? ''));

        if ($position === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'prepared_by_position' => 'Please enter your position.',
            ]);
        }

        if (blank($user->position)) {
            $user->forceFill(['position' => $position])->save();
        }

        // "Prepared by" and position are always the logged-in user's
        $validated['prepared_by'] = $user->name;
        $validated['prepared_by_position'] = $position;

        $referenceId = DB::transaction(function () use ($validated) {
            $referenceId = $this->generateReferenceId();

            PrintTransfer::create([
                'reference_id' => $referenceId,
                'date_from' => $validated['date_from'],
                'date_to' => $validated['date_to'],
                'prepared_by' => $validated['prepared_by'],
                'prepared_by_position' => $validated['prepared_by_position'],
                'remarks' => $validated['remarks'] ?? null,
                'printed_by' => auth()->id(),
                'printed_at' => now(),
            ]);

            return $referenceId;
        });

        if ($request->wantsJson()) {
            return response()->json([
                'message'      => 'Transfer report prepared successfully.',
                'reference_id' => $referenceId,
            ]);
        }

        return redirect()
            ->back()
            ->with('success', 'Transfer report prepared successfully.')
            ->with('reference_id', $referenceId);
    }

    /**
     * Reprint an existing transfer report.
     */
    public function reprint(string $referenceId)
    {
        $printTransfer = PrintTransfer::where('reference_id', $referenceId)
            ->firstOrFail();

        $transfers = Transfer::with('item.itemName')
            ->whereBetween('created_at', [
                $printTransfer->date_from->format('Y-m-d') . ' 00:00:00',
                $printTransfer->date_to->format('Y-m-d') . ' 23:59:59',
            ])
            ->when(
                filled($printTransfer->remarks),
                fn ($q) => $q->where('remarks', $printTransfer->remarks)
            )
            ->latest()
            ->get();

        return Pdf::view('Print', [
            'transfers' => $transfers,
            'reference_id' => $printTransfer->reference_id,
            'date_from' => $printTransfer->date_from,
            'date_to' => $printTransfer->date_to,
            'prepared_by' => $printTransfer->prepared_by,
            'prepared_by_position' => $printTransfer->prepared_by_position,
            'remarks' => $printTransfer->remarks,
        ])
            ->landscape()
            ->format('A4')
            ->name($printTransfer->reference_id . '.pdf');
    }

    /**
     * Display print history.
     * Returns JSON for axios calls (used by the Print History tab),
     * or an Inertia page when visited directly.
     */
    public function printHistory(Request $request)
    {
        $history = PrintTransfer::with('printedBy')
            ->orderByDesc('printed_at')
            ->paginate(15)
            ->withQueryString();

        if ($request->wantsJson()) {
            return response()->json($history);
        }

        return Inertia::render('Transfers/PrintHistory', [
            'history' => $history,
        ]);
    }

    /**
     * Generate a unique reference ID.
     */
    private function generateReferenceId(): string
    {
        $year = now()->year;
        $prefix = $year . '-';

        $last = PrintTransfer::where('reference_id', 'like', $prefix . '%')
            ->orderByDesc('reference_id')
            ->lockForUpdate()
            ->first();

        $nextNumber = $last
            ? ((int) substr($last->reference_id, -4)) + 1
            : 1;

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Delete a print history record.
     */
    public function destroyPrint(Request $request, PrintTransfer $printTransfer)
    {
        $printTransfer->delete();

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Print history record deleted successfully.']);
        }

        return redirect()
            ->back()
            ->with('success', 'Print history record deleted successfully.');
    }
}