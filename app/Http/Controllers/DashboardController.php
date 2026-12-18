<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Court;
use App\Models\Item;
use App\Models\OpenPlaySession;
use App\Models\RescheduleRequest;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Setting;
use App\Models\User;
use App\Services\Availability;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * The staff home, following the prototype: today's numbers, a short sales
     * chart, today on the courts, recent activity and what needs attention.
     */
    public function index(Availability $availability): View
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
            ->with('courts')
            ->withCount(['players' => fn ($query) => $query->where('status', '!=', 'cancelled')])
            ->orderBy('start_hour')
            ->get();

        // The same count feeds the "Needs attention" panel and the court cards,
        // so a cancelled player never shows up in either place.

        [$days, $chartTotal, $change] = $this->salesDays($today);
        $courtRows = $this->courtRows($data, $sessions);

        return view('dashboard', [
            'user' => auth()->user(),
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
     * online bookings that were paid on that day. Each day also keeps where
     * the money came from, for the chart tooltip.
     *
     * @return array{0: Collection<int, array<string, mixed>>, 1: float, 2: ?int}
     */
    private function salesDays(Carbon $today): array
    {
        $from = $today->copy()->subDays(13)->startOfDay();
        $to = $today->copy()->endOfDay();

        $lines = [];

        SaleLine::query()
            ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->whereBetween('sales.sold_at', [$from, $to])
            ->selectRaw('sales.sold_at as sold_at, sale_lines.kind as kind, sum(sale_lines.line_total) as total')
            ->groupBy('sales.sold_at', 'sale_lines.kind')
            ->get()
            ->each(function ($row) use (&$lines) {
                $key = Carbon::parse($row->sold_at)->toDateString();
                $lines[$key][$row->kind] = ($lines[$key][$row->kind] ?? 0) + (float) $row->total;
            });

        $online = Booking::query()
            ->where('source', 'online')
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$from, $to])
            ->get(['paid_at', 'amount', 'down_payment'])
            ->groupBy(fn (Booking $booking) => $booking->paid_at->toDateString())
            // Only what was paid online; balances collected at the counter are in the counter sales.
            ->map(fn ($rows) => (float) $rows->sum(fn (Booking $booking) => $booking->down_payment ?? $booking->amount));

        $days = collect(range(13, 0))->map(function (int $back) use ($today, $lines, $online) {
            $day = $today->copy()->subDays($back);
            $key = $day->toDateString();
            $kind = $lines[$key] ?? [];

            $walkins = (float) ($kind['court_fee'] ?? 0);
            $openPlay = (float) ($kind['open_play_fee'] ?? 0);
            $items = (float) ($kind['item'] ?? 0);
            $reschedule = (float) ($kind['reschedule_fee'] ?? 0);
            $paidOnline = (float) ($online[$key] ?? 0);

            return [
                'date' => $day,
                'label' => $day->format('j M'),
                'full' => $day->format('D, j M'),
                'online' => round($paidOnline, 2),
                'walkins' => round($walkins, 2),
                'openPlay' => round($openPlay, 2),
                'items' => round($items, 2),
                'reschedule' => round($reschedule, 2),
                'total' => round($walkins + $openPlay + $items + $reschedule + $paidOnline, 2),
            ];
        });

        $prevFrom = $today->copy()->subDays(27)->startOfDay();
        $prevTo = $today->copy()->subDays(14)->endOfDay();

        $before = (float) Sale::query()->whereBetween('sold_at', [$prevFrom, $prevTo])->sum('total')
            + (float) Booking::query()
                ->where('source', 'online')
                ->whereNotNull('paid_at')
                ->whereBetween('paid_at', [$prevFrom, $prevTo])
                ->sum(DB::raw('coalesce(down_payment, amount)'));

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
    private function courtRows(array $data, Collection $sessions): Collection
    {
        return $data['courts']->map(function (Court $court) use ($data, $sessions) {
            $cells = [];
            $used = 0;

            foreach ($data['hours'] as $hour) {
                $cell = $data['grid'][$court->id][$hour];

                $text = match ($cell['state']) {
                    'booked' => $cell['booking']->customer_name.' · '.($cell['booking']->source === 'walkin' ? 'Walk-in' : 'Online'),
                    'openplay' => 'Open play · '.$this->playersInLine($sessions, (int) $court->id, (int) $hour).' in line',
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
     * How many players wait in the open play session that covers this court hour.
     */
    private function playersInLine(Collection $sessions, int $courtId, int $hour): int
    {
        $session = $sessions->first(fn (OpenPlaySession $session) => $session->courts->contains('id', $courtId)
            && $hour >= $session->start_hour
            && $hour < $session->start_hour + $session->hours);

        return (int) ($session->players_count ?? 0);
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
