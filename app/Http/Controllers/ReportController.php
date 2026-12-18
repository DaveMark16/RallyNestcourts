<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Item;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * Reports: sales and supply from one page, with tabs.
     */
    public function index(Request $request): View|StreamedResponse
    {
        $type = $request->query('type') === 'supply' ? 'supply' : 'sales';
        $period = $request->query('period') === 'monthly' ? 'monthly' : 'daily';
        [$from, $to] = $this->range($request);

        if ($request->query('export') === 'csv') {
            return $type === 'supply'
                ? $this->suppliesCsv($this->supplyRows($from, $to), $from, $to)
                : $this->salesCsv(Sale::query()->whereBetween('sold_at', [$from, $to]), $from, $to);
        }

        $data = [
            'type' => $type,
            'period' => $period,
            'from' => $from,
            'to' => $to,
        ];

        if ($type === 'supply') {
            $rows = $this->supplyRows($from, $to);

            return view('reports.index', $data + [
                'rows' => $rows,
                'received' => $rows->sum('received'),
                'sold' => $rows->sum('sold'),
                'adjustments' => $rows->sum(fn (array $row) => abs($row['adjustment'])),
                'lowCount' => $rows->filter(fn (array $row) => $row['item']->isLow())->count(),
            ]);
        }

        return view('reports.index', $data + $this->salesData($from, $to, $period));
    }

    /**
     * Old sales link: open the sales tab.
     */
    public function sales(Request $request): RedirectResponse
    {
        return redirect()->route('reports.index', $this->tabQuery($request, 'sales'));
    }

    /**
     * Old supply link: open the supply tab.
     */
    public function supplies(Request $request): RedirectResponse
    {
        return redirect()->route('reports.index', $this->tabQuery($request, 'supply'));
    }

    /**
     * Money taken in the dates: counter sales plus bookings paid online.
     *
     * @return array<string, mixed>
     */
    private function salesData(Carbon $from, Carbon $to, string $period): array
    {
        $base = Sale::query()->whereBetween('sold_at', [$from, $to]);
        $saleIds = (clone $base)->select('id');

        $byKind = SaleLine::query()
            ->whereIn('sale_id', $saleIds)
            ->selectRaw('kind, sum(line_total) as total, sum(quantity) as qty')
            ->groupBy('kind')
            ->get()
            ->keyBy('kind');

        $count = (clone $base)->count();
        $counter = (float) (clone $base)->sum('total');

        $onlineRows = Booking::query()
            ->where('source', 'online')
            // A cancelled booking keeps its non-refundable down payment.
            ->where(fn ($q) => $q->where('status', 'paid')
                ->orWhere(fn ($q) => $q->where('status', 'cancelled')->whereNotNull('down_payment')->whereNotNull('paid_at')))
            ->whereDate('booking_date', '>=', $from->toDateString())
            ->whereDate('booking_date', '<=', $to->toDateString())
            ->get(['booking_date', 'amount', 'down_payment']);

        // Only what was paid online; balances collected at the counter are in the counter sales.
        $online = (float) $onlineRows->sum(fn (Booking $booking) => (float) ($booking->down_payment ?? $booking->amount));

        $lineRows = SaleLine::query()
            ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->whereBetween('sales.sold_at', [$from, $to])
            ->selectRaw('sales.sold_at as sold_at, sale_lines.kind as kind, sum(sale_lines.line_total) as total')
            ->groupBy('sales.sold_at', 'sale_lines.kind')
            ->get();

        $series = $this->series($from, $to, $period, $lineRows, $onlineRows);
        $latest = $series === [] ? null : $series[array_key_last($series)];

        return [
            'sales' => (clone $base)->orderByDesc('sold_at')->orderByDesc('id')->limit(100)->get(),
            'count' => $count,
            'counter' => $counter,
            'online' => $online,
            'total' => $counter + $online,
            'cash' => (float) (clone $base)->where('payment_method', 'cash')->sum('total'),
            'ewallet' => (float) (clone $base)->where('payment_method', 'ewallet')->sum('total'),
            'courtFees' => (float) ($byKind->get('court_fee')?->total ?? 0),
            'itemSales' => (float) ($byKind->get('item')?->total ?? 0),
            'rescheduleFees' => (float) ($byKind->get('reschedule_fee')?->total ?? 0),
            'openPlayFees' => (float) ($byKind->get('open_play_fee')?->total ?? 0),
            'series' => $series,
            'seriesMax' => $series === [] ? 0.0 : max(array_column($series, 'total')),
            'latest' => $latest,
            'topItems' => SaleLine::query()
                ->whereIn('sale_id', $saleIds)
                ->where('kind', 'item')
                ->selectRaw('description, sum(quantity) as qty, sum(line_total) as total')
                ->groupBy('description')
                ->orderByDesc('qty')
                ->limit(10)
                ->get(),
        ];
    }

    /**
     * One row per day or per month: where the money came from and the total.
     *
     * @param  Collection<int, SaleLine>  $lines
     * @param  Collection<int, Booking>  $online
     * @return list<array<string, mixed>>
     */
    private function series(Carbon $from, Carbon $to, string $period, Collection $lines, Collection $online): array
    {
        $keys = [];
        $cursor = $from->copy()->startOfDay();

        if ($period === 'monthly') {
            $cursor->startOfMonth();

            while ($cursor->lte($to) && count($keys) < 36) {
                $keys[$cursor->format('Y-m')] = [
                    'label' => $cursor->format('M'),
                    'full' => $cursor->format('M Y'),
                    'online' => 0.0,
                    'walkins' => 0.0,
                    'openPlay' => 0.0,
                    'items' => 0.0,
                    'reschedule' => 0.0,
                    'total' => 0.0,
                ];
                $cursor->addMonthNoOverflow();
            }
        } else {
            while ($cursor->lte($to) && count($keys) < 370) {
                $keys[$cursor->format('Y-m-d')] = [
                    'label' => (string) $cursor->day,
                    'full' => $cursor->format('D, j M'),
                    'online' => 0.0,
                    'walkins' => 0.0,
                    'openPlay' => 0.0,
                    'items' => 0.0,
                    'reschedule' => 0.0,
                    'total' => 0.0,
                ];
                $cursor->addDay();
            }
        }

        foreach ($lines as $line) {
            $soldAt = Carbon::parse($line->sold_at);
            $key = $period === 'monthly' ? $soldAt->format('Y-m') : $soldAt->toDateString();

            if (! isset($keys[$key])) {
                continue;
            }

            $amount = (float) $line->total;

            match ($line->kind) {
                'court_fee' => $keys[$key]['walkins'] += $amount,
                'open_play_fee' => $keys[$key]['openPlay'] += $amount,
                'item' => $keys[$key]['items'] += $amount,
                'reschedule_fee' => $keys[$key]['reschedule'] += $amount,
                default => null,
            };

            $keys[$key]['total'] += $amount;
        }

        foreach ($online as $booking) {
            $key = $period === 'monthly'
                ? $booking->booking_date->format('Y-m')
                : $booking->booking_date->toDateString();

            if (! isset($keys[$key])) {
                continue;
            }

            $amount = (float) ($booking->down_payment ?? $booking->amount);
            $keys[$key]['online'] += $amount;
            $keys[$key]['total'] += $amount;
        }

        return array_values($keys);
    }

    /**
     * Stock that came in, stock that left and what is left now.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function supplyRows(Carbon $from, Carbon $to): Collection
    {
        $moves = StockMovement::query()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('item_id, type, sum(quantity) as qty')
            ->groupBy('item_id', 'type')
            ->get()
            ->groupBy('item_id');

        return Item::query()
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
    }

    /**
     * @return array<string, string>
     */
    private function tabQuery(Request $request, string $type): array
    {
        return array_filter([
            'type' => $type,
            'period' => $request->query('period'),
            'from' => $request->query('from'),
            'to' => $request->query('to'),
        ], fn ($value) => $value !== null && $value !== '');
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

        $from = $this->dateOr($request->input('from'), today()->subDays(29))->startOfDay();
        $to = $this->dateOr($request->input('to'), today())->endOfDay();

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }

    /**
     * The same sales query as the screen, written as one CSV row per sale line.
     *
     * @param  Builder<Sale>  $base
     */
    private function salesCsv($base, Carbon $from, Carbon $to): StreamedResponse
    {
        return response()->streamDownload(function () use ($base) {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['Receipt', 'Sold at', 'Payment', 'Kind', 'Description', 'Quantity', 'Line total']);

            foreach ((clone $base)->orderBy('sold_at')->orderBy('id')->get() as $sale) {
                $lines = SaleLine::query()->where('sale_id', $sale->id)->orderBy('id')->get();

                foreach ($lines as $line) {
                    fputcsv($out, array_map('csv_cell', [
                        $sale->receipt_no,
                        $sale->sold_at->toDateTimeString(),
                        $sale->payment_method,
                        $line->kind,
                        $line->description,
                        $line->quantity,
                        $line->line_total,
                    ]));
                }
            }

            fclose($out);
        }, 'sales-'.$from->toDateString().'-'.$to->toDateString().'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * The same supply numbers as the screen, one row per item.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function suppliesCsv($rows, Carbon $from, Carbon $to): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['Item', 'Category', 'Received', 'Sold', 'Other out', 'Adjustment', 'Stock now', 'Low']);

            foreach ($rows as $row) {
                fputcsv($out, array_map('csv_cell', [
                    $row['item']->name,
                    $row['item']->category,
                    $row['received'],
                    $row['sold'],
                    $row['other_out'],
                    $row['adjustment'],
                    $row['item']->stock,
                    $row['item']->isLow() ? 'Yes' : 'No',
                ]));
            }

            fclose($out);
        }, 'supplies-'.$from->toDateString().'-'.$to->toDateString().'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    private function dateOr(mixed $value, Carbon $fallback): Carbon
    {
        $value = (string) $value;

        if ($value !== '' && Carbon::hasFormat($value, 'Y-m-d')) {
            return Carbon::parse($value);
        }

        return $fallback;
    }
}
