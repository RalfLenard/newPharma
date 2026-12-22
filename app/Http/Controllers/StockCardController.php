<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Transaction;
use App\Models\Transfer;
use Carbon\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class StockCardController extends Controller
{
    /**
     * Stock card page: every item with its full movement history.
     * The page builds the cards for the period you choose.
     */
    public function index(): Response
    {
        $items = Item::with('itemName')
            ->get()
            ->map(fn (Item $i) => [
                'id'                => $i->id,
                'name'              => $i->itemName?->name ?? $i->name ?? 'Unknown item',
                'brand'             => $i->brand,
                'vol'               => $i->vol,
                'lot'               => $i->lot,
                'exp'               => $this->dateOnly($i->exp),
                'sec'               => $i->sec,
                'fund'              => $i->fund,
                'unit'              => $i->unit ?? 'pcs',
                'unit_cost'         => (float) $i->unit_cost,
                'beginning_balance' => (int) $i->beginning_balance,
                'date_received'     => $this->dateOnly($i->date_received),
                'created_at'        => $this->dateOnly($i->created_at),
                'current_stock'     => (int) $i->current_stock,
                'archived'          => (bool) $i->archived,
            ])
            ->values();

        $transactions = Transaction::query()
            ->orderBy('date')
            ->orderBy('id')
            ->get(['id', 'item_id', 'type', 'qty', 'date', 'note', 'performed_by'])
            ->map(fn (Transaction $t) => [
                'id'           => $t->id,
                'item_id'      => $t->item_id,
                'type'         => $t->type,
                'qty'          => (int) $t->qty,
                'date'         => $this->dateOnly($t->date),
                'note'         => $t->note,
                'performed_by' => $t->performed_by,
            ])
            ->values();

        // Only what the stock card needs to label transfer rows
        $transfers = Transfer::query()
            ->whereNotNull('transaction_id')
            ->get(['id', 'transaction_id', 'destination', 'remarks'])
            ->values();

        return Inertia::render('StockCards/Index', [
            'items'        => $items,
            'transactions' => $transactions,
            'transfers'    => $transfers,
            'labSettings'  => ['name' => config('app.name')],
        ]);
    }

    /**
     * YYYY-MM-DD, or null.
     */
    private function dateOnly($value): ?string
    {
        return $value ? Carbon::parse($value)->toDateString() : null;
    }
}