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
        // A typed or broken date in the link falls back to today instead of a server error.
        $value = text_input($request, 'date');
        $date = Carbon::hasFormat($value, 'Y-m-d') && strtotime($value) !== false
            ? Carbon::parse($value)->startOfDay()
            : today();

        $data = $availability->forDate($date);

        $selection = $availability->selection(
            $data,
            $request->filled('court') ? (int) $request->input('court') : null,
            $request->filled('hour') ? (int) $request->input('hour') : null,
        );

        // A booked slot opens the panel with the move form (rain reschedule).
        $booking = null;

        if ($request->filled('booking')) {
            $booking = Booking::query()->with('court')->find((int) $request->input('booking'));
        }

        // The "+ Walk-in booking" buttons open the panel on the first free
        // slot of the day, so the button always leads to a working form.
        $walkIn = null;

        foreach ($data['hours'] as $hour) {
            foreach ($data['courts'] as $court) {
                if (($data['grid'][$court->id][$hour]['state'] ?? null) === 'free') {
                    $walkIn = ['court_id' => $court->id, 'hour' => $hour];
                    break 2;
                }
            }
        }

        return view('courts.index', [
            'date' => $date,
            'walkIn' => $walkIn,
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
            'selected' => $selection['selected'],
            'maxHours' => $selection['maxHours'],
            'setting' => $availability->setting(),
            'days' => collect(range(0, 6))->map(fn (int $offset) => today()->addDays($offset)),
        ]);
    }
}
