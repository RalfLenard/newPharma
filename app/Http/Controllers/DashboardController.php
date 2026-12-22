<?php

namespace App\Http\Controllers;

use App\Models\Dispense;
use App\Models\DispenseItem;
use App\Models\Item;
use App\Models\Transaction;
use App\Models\Transfer;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Items at or below this stock level count as "low stock" (overridable with ?low_stock=). */
    private const LOW_STOCK_DEFAULT = 10;

    /** Items expiring within this many days are flagged. */
    private const EXPIRY_WARNING_DAYS = 90;

    /** How many months the trend chart shows (ending at the "to" month). */
    private const TREND_MONTHS = 6;

    public function __invoke(Request $request): Response
    {
        $validated = $request->validate([
            'from'      => ['nullable', 'date'],
            'to'        => ['nullable', 'date', 'after_or_equal:from'],
            'low_stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $from = isset($validated['from'])
            ? Carbon::parse($validated['from'])->startOfDay()
            : now()->startOfMonth();
        $to = isset($validated['to'])
            ? Carbon::parse($validated['to'])->endOfDay()
            : now()->endOfDay();
        $lowStock = (int) ($validated['low_stock'] ?? self::LOW_STOCK_DEFAULT);

        $today = today();
        $expiryLimit = today()->addDays(self::EXPIRY_WARNING_DAYS);

        return Inertia::render('Dashboard', [
            'filters' => [
                'from'        => $from->toDateString(),
                'to'          => $to->toDateString(),
                'low_stock'   => $lowStock,
                'expiry_days' => self::EXPIRY_WARNING_DAYS,
            ],
            'summary'            => $this->summary($lowStock, $today, $expiryLimit),
            'period'             => $this->periodStats($from, $to),
            'trend'              => $this->trend($to),
            'topItems'           => $this->topDispensedItems($from, $to),
            'byBarangay'         => $this->dispensesByBarangay($from, $to),
            'bySex'              => $this->dispensesBySex($from, $to),
            'philhealth'         => $this->philhealthSplit($from, $to),
            'stockByFund'        => $this->stockByFund(),
            'lowStockItems'      => $this->lowStockItems($lowStock),
            'expiringItems'      => $this->expiringItems($today, $expiryLimit),
            'recentTransactions' => $this->recentTransactions(),
            'recentDispenses'    => $this->recentDispenses(),
            'recentTransfers'    => $this->recentTransfers(),
        ]);
    }

    /* ------------------------------------------------------------------
     |  Current inventory snapshot (not affected by the date filter)
     * ------------------------------------------------------------------ */

    private function summary(int $lowStock, CarbonInterface $today, CarbonInterface $expiryLimit): array
    {
        $stock = $this->activeItems()
            ->selectRaw('COUNT(*) as items')
            ->selectRaw('COALESCE(SUM(current_stock), 0) as units')
            ->selectRaw('COALESCE(SUM(current_stock * unit_cost), 0) as value')
            ->toBase()
            ->first();

        $expired = $this->activeItems()
            ->where('current_stock', '>', 0)
            ->whereDate('exp', '<', $today)
            ->selectRaw('COUNT(*) as items')
            ->selectRaw('COALESCE(SUM(current_stock * unit_cost), 0) as value')
            ->toBase()
            ->first();

        return [
            'items'         => (int) $stock->items,
            'units'         => (int) $stock->units,
            'value'         => round((float) $stock->value, 2),
            'low_stock'     => $this->activeItems()
                ->where('current_stock', '>', 0)
                ->where('current_stock', '<=', $lowStock)
                ->count(),
            'out_of_stock'  => $this->activeItems()
                ->whereRaw('COALESCE(current_stock, 0) <= 0')
                ->count(),
            'expiring_soon' => $this->activeItems()
                ->where('current_stock', '>', 0)
                ->whereDate('exp', '>=', $today)
                ->whereDate('exp', '<=', $expiryLimit)
                ->count(),
            'expired'       => (int) $expired->items,
            'expired_value' => round((float) $expired->value, 2),
        ];
    }

    private function stockByFund(): Collection
    {
        return $this->activeItems()
            ->selectRaw("COALESCE(NULLIF(fund, ''), 'Unspecified') as fund_label")
            ->selectRaw('COUNT(*) as items')
            ->selectRaw('COALESCE(SUM(current_stock), 0) as units')
            ->selectRaw('COALESCE(SUM(current_stock * unit_cost), 0) as value')
            ->groupBy('fund_label')
            ->orderByDesc('value')
            ->toBase()
            ->get()
            ->map(fn ($row) => [
                'fund'  => $row->fund_label,
                'items' => (int) $row->items,
                'units' => (int) $row->units,
                'value' => round((float) $row->value, 2),
            ]);
    }

    private function lowStockItems(int $lowStock): Collection
    {
        return $this->activeItems()
            ->with('itemName:id,name')
            ->whereRaw('COALESCE(current_stock, 0) <= ?', [$lowStock])
            ->orderByRaw('COALESCE(current_stock, 0)')
            ->limit(10)
            ->get()
            ->map(fn (Item $item) => [
                'id'            => $item->id,
                'label'         => $this->itemLabel($item),
                'unit'          => $item->unit,
                'fund'          => $item->fund,
                'current_stock' => (int) $item->current_stock,
            ]);
    }

    private function expiringItems(CarbonInterface $today, CarbonInterface $expiryLimit): Collection
    {
        return $this->activeItems()
            ->with('itemName:id,name')
            ->where('current_stock', '>', 0)
            ->whereNotNull('exp')
            ->whereDate('exp', '<=', $expiryLimit) // includes already-expired stock
            ->orderBy('exp')
            ->limit(10)
            ->get()
            ->map(fn (Item $item) => [
                'id'            => $item->id,
                'label'         => $this->itemLabel($item),
                'lot'           => $item->lot,
                'exp'           => $item->exp?->toDateString(),
                'days_left'     => (int) $today->diffInDays($item->exp, false),
                'current_stock' => (int) $item->current_stock,
                'unit'          => $item->unit,
            ]);
    }

    /* ------------------------------------------------------------------
     |  Activity inside the selected date range
     * ------------------------------------------------------------------ */

    private function periodStats(CarbonInterface $from, CarbonInterface $to): array
    {
        $dispenses = Dispense::query()->whereBetween('created_at', [$from, $to]);

        $patients = DB::query()
            ->fromSub(
                (clone $dispenses)->select('full_name', 'date_of_birth')->distinct(),
                'patients'
            )
            ->count();

        $unitsDispensed = (int) DispenseItem::query()
            ->join('dispenses', 'dispenses.id', '=', 'dispense_items.dispense_id')
            ->whereBetween('dispenses.created_at', [$from, $to])
            ->sum('dispense_items.qty');

        $movement = Transaction::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('type, SUM(qty) as total')
            ->groupBy('type')
            ->toBase()
            ->pluck('total', 'type');

        $transfers = Transfer::query()
            ->whereBetween('date', [$from, $to])
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(qty), 0) as units')
            ->toBase()
            ->first();

        return [
            'dispenses'       => (clone $dispenses)->count(),
            'patients'        => $patients,
            'units_dispensed' => $unitsDispensed,
            'stock_in'        => (int) ($movement['in'] ?? 0),
            'stock_out'       => (int) ($movement['out'] ?? 0),
            'adjustments'     => (int) ($movement['adj'] ?? 0),
            'transfers'       => (int) $transfers->total,
            'units_transferred' => (int) $transfers->units,
        ];
    }

    /** Monthly in / out / dispensed for the last TREND_MONTHS months. */
    private function trend(CarbonInterface $to): Collection
    {
        $end = $to->copy()->startOfMonth();
        $start = $end->copy()->subMonths(self::TREND_MONTHS - 1);
        $rangeEnd = $end->copy()->endOfMonth();

        $txMonth = $this->monthExpr('date');
        $tx = Transaction::query()
            ->whereBetween('date', [$start->toDateString(), $rangeEnd->toDateString()])
            ->selectRaw("{$txMonth} as ym, type, SUM(qty) as total")
            ->groupByRaw("{$txMonth}, type")
            ->toBase()
            ->get()
            ->groupBy('ym')
            ->map(fn (Collection $rows) => $rows->pluck('total', 'type'));

        $dMonth = $this->monthExpr('dispenses.created_at');
        $dispensed = DispenseItem::query()
            ->join('dispenses', 'dispenses.id', '=', 'dispense_items.dispense_id')
            ->whereBetween('dispenses.created_at', [$start, $rangeEnd])
            ->selectRaw("{$dMonth} as ym, SUM(dispense_items.qty) as total")
            ->groupByRaw($dMonth)
            ->toBase()
            ->pluck('total', 'ym');

        return collect(CarbonPeriod::create($start, '1 month', $end))
            ->map(function ($month) use ($tx, $dispensed) {
                $ym = $month->format('Y-m');

                return [
                    'key'       => $ym,
                    'label'     => $month->format('M Y'),
                    'short'     => $month->format('M'),
                    'in'        => (int) ($tx->get($ym)?->get('in') ?? 0),
                    'out'       => (int) ($tx->get($ym)?->get('out') ?? 0),
                    'adj'       => (int) ($tx->get($ym)?->get('adj') ?? 0),
                    'dispensed' => (int) ($dispensed[$ym] ?? 0),
                ];
            })
            ->values();
    }

    private function topDispensedItems(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return DispenseItem::query()
            ->join('dispenses', 'dispenses.id', '=', 'dispense_items.dispense_id')
            ->join('items', 'items.id', '=', 'dispense_items.item_id')
            ->leftJoin('item_names', 'item_names.id', '=', 'items.item_name_id')
            ->whereBetween('dispenses.created_at', [$from, $to])
            ->select('items.id', 'item_names.name', 'items.vol', 'items.brand', 'items.unit')
            ->selectRaw('SUM(dispense_items.qty) as total')
            ->groupBy('items.id', 'item_names.name', 'items.vol', 'items.brand', 'items.unit')
            ->orderByDesc('total')
            ->limit(10)
            ->toBase()
            ->get()
            ->map(fn ($row) => [
                'id'    => $row->id,
                'label' => collect([$row->name, $row->vol, $row->brand])->filter()->implode(' · ') ?: 'Item #'.$row->id,
                'unit'  => $row->unit,
                'total' => (int) $row->total,
            ]);
    }

    private function dispensesByBarangay(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return Dispense::query()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("COALESCE(NULLIF(brgy, ''), 'Unspecified') as brgy_label, COUNT(*) as total")
            ->groupBy('brgy_label')
            ->orderByDesc('total')
            ->limit(10)
            ->toBase()
            ->get()
            ->map(fn ($row) => ['label' => $row->brgy_label, 'total' => (int) $row->total]);
    }

    private function dispensesBySex(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return Dispense::query()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("COALESCE(NULLIF(sex, ''), 'Unspecified') as sex_label, COUNT(*) as total")
            ->groupBy('sex_label')
            ->orderByDesc('total')
            ->toBase()
            ->get()
            ->map(fn ($row) => ['label' => ucfirst($row->sex_label), 'total' => (int) $row->total]);
    }

    private function philhealthSplit(CarbonInterface $from, CarbonInterface $to): array
    {
        $base = Dispense::query()->whereBetween('created_at', [$from, $to]);
        $total = (clone $base)->count();
        $with = (clone $base)->where('has_philhealth', true)->count();

        return ['with' => $with, 'without' => $total - $with, 'total' => $total];
    }

    /* ------------------------------------------------------------------
     |  Recent activity feeds
     * ------------------------------------------------------------------ */

    private function recentTransactions(): Collection
    {
        return Transaction::query()
            ->with('item.itemName:id,name')
            ->latest('date')
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (Transaction $t) => [
                'id'           => $t->id,
                'type'         => $t->type,
                'qty'          => (int) $t->qty,
                'date'         => $t->date?->toDateString(),
                'item'         => $this->itemLabel($t->item),
                'performed_by' => $t->performed_by,
                'note'         => $t->note,
            ]);
    }

    private function recentDispenses(): Collection
    {
        return Dispense::query()
            ->withCount('dispenseItems')
            ->withSum('dispenseItems', 'qty')
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (Dispense $d) => [
                'id'           => $d->id,
                'reference_no' => $d->reference_no,
                'full_name'    => $d->full_name,
                'brgy'         => $d->brgy,
                'items'        => (int) $d->dispense_items_count,
                'qty'          => (int) $d->dispense_items_sum_qty,
                'dispense_by'  => $d->dispense_by,
                'created_at'   => $d->created_at?->format('Y-m-d H:i'),
            ]);
    }

    private function recentTransfers(): Collection
    {
        return Transfer::query()
            ->with('item.itemName:id,name')
            ->latest('date')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (Transfer $t) => [
                'id'          => $t->id,
                'item'        => $this->itemLabel($t->item),
                'qty'         => (int) $t->qty,
                'destination' => $t->destination,
                'date'        => $t->date?->toDateString(),
            ]);
    }

    /* ------------------------------------------------------------------
     |  Helpers
     * ------------------------------------------------------------------ */

    /** Items that are not archived (treats NULL as not archived). */
    private function activeItems(): Builder
    {
        return Item::query()->where(fn (Builder $q) => $q
            ->where('archived', false)
            ->orWhereNull('archived'));
    }

    private function itemLabel(?Item $item): string
    {
        if (! $item) {
            return '—';
        }

        return collect([$item->itemName?->name, $item->vol, $item->brand])
            ->filter()
            ->implode(' · ') ?: 'Item #'.$item->id;
    }

    /** "YYYY-MM" expression for the current database driver. */
    private function monthExpr(string $column): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', {$column})",
            'pgsql'  => "to_char({$column}, 'YYYY-MM')",
            'sqlsrv' => "FORMAT({$column}, 'yyyy-MM')",
            default  => "DATE_FORMAT({$column}, '%Y-%m')", // mysql / mariadb
        };
    }
}