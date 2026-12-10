<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Court;
use App\Models\Item;
use App\Models\OpenPlaySession;
use App\Models\RescheduleRequest;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Services\Availability;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * The staff home, following the prototype: today's numbers, a short sales
     * chart, today on the courts, recent activity and what needs attention.
     */
    public function index(Request $request, Availability $availability): View
    {
        $today = today();
        $setting = $availability->setting();
        $data = $availability->forDate($today);

        $todaysBookings = Booking::query()
            ->whereDate('booking_date', $today)
            ->whereIn('status', ['pending', 'paid'])
            ->get();

        $online = $todaysBookings->where('source', 'online')->count();

        $pendingRequests = RescheduleRequest::query()->where('status', 'pending')->count();

        $lowStock = Item::query()
            ->where('is_active', true)
            ->where('is_rental', false)
            ->whereColumn('stock', '<=', 'reorder_level')
            ->orderBy('name')
            ->get();

        $sessions = OpenPlaySession::query()
            ->whereDate('session_date', $today)
            ->where('status', 'open')
            ->withCount('players')
            ->orderBy('start_hour')
            ->get();

        [$days, $chartTotal, $change] = $this->salesDays($today);
        $courtRows = $this->courtRows($data);

        return view('dashboard', [
            'user' => $request->user(),
            'setting' => $setting,
            'staffCount' => User::query()->where('is_active', true)->count(),
            'todayBookings' => $todaysBookings->count(),
            'onlineBookings' => $online,
            'walkInBookings' => $todaysBookings->count() - $online,
            'todaySales' => (float) $days->last()['total'],
            'pendingRequests' => $pendingRequests,
            'lowStock' => $lowStock,
            'sessions' => $sessions,
            'days' => $days,
            'chartMax' => max(1, (float) $days->max('total')),
            'chartTotal' => $chartTotal,
            'change' => $change,
            'courtRows' => $courtRows,
            'usedPercent' => $this->usedPercent($data, $courtRows),
            'nowLeft' => $this->nowLeft($setting),
            'cartCount' => count(session('pos_cart', [])),
            'recent' => AuditLog::query()->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get(),
        ]);
    }

    /**
     * One row per day for the last 14 days, with money from the counter plus
     * online bookings that were paid on that day.
     *
     * @return array{0: Collection<int, array{date: Carbon, label: string, total: float}>, 1: float, 2: ?int}
     */
    private function salesDays(Carbon $today): array
    {
        $from = $today->copy()->subDays(13)->startOfDay();

        $counter = Sale::query()
            ->whereBetween('sold_at', [$from, $today->copy()->endOfDay()])
            ->get(['sold_at', 'total'])
            ->groupBy(fn (Sale $sale) => $sale->sold_at->toDateString())
            ->map(fn ($rows) => (float) $rows->sum('total'));

        $online = Booking::query()
            ->where('source', 'online')
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$from, $today->copy()->endOfDay()])
            ->get(['paid_at', 'amount'])
            ->groupBy(fn (Booking $booking) => $booking->paid_at->toDateString())
            ->map(fn ($rows) => (float) $rows->sum('amount'));

        $days = collect(range(13, 0))->map(function (int $back) use ($today, $counter, $online) {
            $day = $today->copy()->subDays($back);
            $key = $day->toDateString();

            return [
                'date' => $day,
                'label' => $day->format('j M'),
                'total' => round(($counter[$key] ?? 0) + ($online[$key] ?? 0), 2),
            ];
        });

        $prevFrom = $today->copy()->subDays(27)->startOfDay();
        $prevTo = $today->copy()->subDays(14)->endOfDay();

        $before = (float) Sale::query()->whereBetween('sold_at', [$prevFrom, $prevTo])->sum('total')
            + (float) Booking::query()
                ->where('source', 'online')
                ->whereNotNull('paid_at')
                ->whereBetween('paid_at', [$prevFrom, $prevTo])
                ->sum('amount');

        $total = (float) $days->sum('total');
        $change = $before > 0 ? (int) round(($total - $before) / $before * 100) : null;

        return [$days, $total, $change];
    }

    /**
     * One strip per court for today: every hour with its state.
     *
     * @param  array{courts: Collection<int, Court>, hours: list<int>, grid: array<int, array<int, array{state: string, booking: ?Booking}>>}  $data
     * @return Collection<int, array{court: Court, cells: list<array{hour: int, state: string, text: string}>, used: int}>
     */
    private function courtRows(array $data): Collection
    {
        return $data['courts']->map(function (Court $court) use ($data) {
            $cells = [];
            $used = 0;

            foreach ($data['hours'] as $hour) {
                $cell = $data['grid'][$court->id][$hour];

                $text = match ($cell['state']) {
                    'booked' => $cell['booking']->customer_name.' · '.($cell['booking']->source === 'walkin' ? 'Walk-in' : 'Online'),
                    'openplay' => 'Open play',
                    'blocked' => 'Unavailable',
                    'past' => 'Past',
                    default => 'Free',
                };

                if (in_array($cell['state'], ['booked', 'openplay'], true)) {
                    $used++;
                }

                $cells[] = ['hour' => $hour, 'state' => $cell['state'], 'text' => $text];
            }

            return ['court' => $court, 'cells' => $cells, 'used' => $used];
        });
    }

    /**
     * @param  array{courts: Collection<int, Court>, hours: list<int>}  $data
     */
    private function usedPercent(array $data, Collection $courtRows): int
    {
        $slots = max(1, $data['courts']->count() * count($data['hours']));
        $used = $courtRows->sum('used');

        return (int) round($used / $slots * 100);
    }

    /**
     * Where "now" sits on today's strip, as a percentage from the left.
     */
    private function nowLeft(Setting $setting): ?float
    {
        $hour = (int) now()->format('G');

        if ($hour < $setting->open_hour || $hour >= $setting->close_hour) {
            return null;
        }

        $span = max(1, $setting->close_hour - $setting->open_hour);
        $offset = ($hour - $setting->open_hour) + ((int) now()->format('i') / 60);

        return round($offset / $span * 100, 2);
    }
}
