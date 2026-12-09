<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\CourtBlock;
use App\Services\Availability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CourtScheduleController extends Controller
{
    /**
     * The court grid of one day, with the walk-in form on the side.
     */
    public function index(Request $request, Availability $availability): View
    {
        $date = $request->filled('date')
            ? Carbon::parse((string) $request->input('date'))->startOfDay()
            : today();

        $data = $availability->forDate($date);

        $selected = null;
        $maxHours = 0;

        if ($request->filled('court') && $request->filled('hour')) {
            $courtId = (int) $request->input('court');
            $hour = (int) $request->input('hour');

            if (($data['grid'][$courtId][$hour]['state'] ?? null) === 'free') {
                $selected = ['court_id' => $courtId, 'hour' => $hour];

                // How many hours in a row stay free from this slot.
                $limit = $availability->setting()->close_hour;
                for ($h = $hour; $h < $limit; $h++) {
                    if (($data['grid'][$courtId][$h]['state'] ?? null) !== 'free') {
                        break;
                    }
                    $maxHours++;
                }
            }
        }

        // A booked slot opens the panel with the move form (rain reschedule).
        $booking = null;

        if ($request->filled('booking')) {
            $booking = Booking::query()->with('court')->find((int) $request->input('booking'));
        }

        return view('courts.index', [
            'date' => $date,
            'courts' => $data['courts'],
            'hours' => $data['hours'],
            'grid' => $data['grid'],
            'booking' => $booking,
            'blocks' => CourtBlock::query()
                ->with('court')
                ->whereDate('block_date', $date->toDateString())
                ->orderBy('start_hour')
                ->get(),
            'fee' => (float) $availability->setting()->reschedule_fee,
            'selected' => $selected,
            'maxHours' => max(1, min(6, $maxHours)),
            'setting' => $availability->setting(),
            'days' => collect(range(0, 6))->map(fn (int $offset) => today()->addDays($offset)),
        ]);
    }
}
