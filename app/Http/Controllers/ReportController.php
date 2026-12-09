<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    /**
     * Sales report: money taken at the counter in the chosen dates.
     */
    public function sales(Request $request): View
    {
        [$from, $to] = $this->range($request);

        $base = Sale::query()->whereBetween('sold_at', [$from, $to]);
        $saleIds = (clone $base)->select('id');

        $byKind = SaleLine::query()
            ->whereIn('sale_id', $saleIds)
            ->selectRaw('kind, sum(line_total) as total, sum(quantity) as qty')
            ->groupBy('kind')
            ->get()
            ->keyBy('kind');

        return view('reports.sales', [
            'from' => $from,
            'to' => $to,
            'sales' => (clone $base)->orderByDesc('sold_at')->orderByDesc('id')->limit(100)->get(),
            'count' => (clone $base)->count(),
            'total' => (float) (clone $base)->sum('total'),
            'cash' => (float) (clone $base)->where('payment_method', 'cash')->sum('total'),
            'ewallet' => (float) (clone $base)->where('payment_method', 'ewallet')->sum('total'),
            'courtFees' => (float) ($byKind->get('court_fee')?->total ?? 0),
            'itemSales' => (float) ($byKind->get('item')?->total ?? 0),
            'rescheduleFees' => (float) ($byKind->get('reschedule_fee')?->total ?? 0),
            'openPlayFees' => (float) ($byKind->get('open_play_fee')?->total ?? 0),
            'topItems' => SaleLine::query()
                ->whereIn('sale_id', $saleIds)
                ->where('kind', 'item')
                ->selectRaw('description, sum(quantity) as qty, sum(line_total) as total')
                ->groupBy('description')
                ->orderByDesc('qty')
                ->limit(10)
                ->get(),
        ]);
    }

    /**
     * Supply report: what came in, what left and what is left in the stock
     * room for the chosen dates.
     */
    public function supplies(Request $request): View
    {
        [$from, $to] = $this->range($request);

        $moves = StockMovement::query()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('item_id, type, sum(quantity) as qty')
            ->groupBy('item_id', 'type')
            ->get()
            ->groupBy('item_id');

        $rows = Item::query()
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(function (Item $item) use ($moves) {
                $lines = $moves->get($item->id, collect());

                $qty = fn (string $type) => (float) ($lines->firstWhere('type', $type)?->qty ?? 0);

                return [
                    'item' => $item,
                    'received' => (int) $qty('in'),
                    'sold' => (int) abs($qty('sale')),
                    'other_out' => (int) abs($qty('out')),
                    'adjustment' => (int) $qty('adjustment'),
                    'moved' => $lines->isNotEmpty(),
                ];
            });

        return view('reports.supplies', [
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'received' => $rows->sum('received'),
            'sold' => $rows->sum('sold'),
            'adjustments' => $rows->sum(fn (array $row) => abs($row['adjustment'])),
            'lowCount' => $rows->filter(fn (array $row) => $row['item']->isLow())->count(),
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(Request $request): array
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $from = Carbon::parse($request->input('from') ?: today()->toDateString())->startOfDay();
        $to = Carbon::parse($request->input('to') ?: today()->toDateString())->endOfDay();

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }
}
