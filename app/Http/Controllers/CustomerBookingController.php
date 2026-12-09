<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Court;
use App\Models\Setting;
use App\Services\Availability;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerBookingController extends Controller
{
    public function home(Availability $availability): View
    {
        return view('customer.home', [
            'setting' => $availability->setting(),
            'courts' => $availability->courts(),
        ]);
    }

    /**
     * The customer picks a date and a free hour. The chosen slot comes back
     * as query parameters, so the page needs no JavaScript.
     */
    public function slots(Request $request, Availability $availability): View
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

                for ($h = $hour; $h < $availability->setting()->close_hour; $h++) {
                    if (($data['grid'][$courtId][$h]['state'] ?? null) !== 'free') {
                        break;
                    }
                    $maxHours++;
                }
            }
        }

        return view('customer.slots', [
            'date' => $date,
            'courts' => $data['courts'],
            'hours' => $data['hours'],
            'grid' => $data['grid'],
            'selected' => $selected,
            'maxHours' => max(1, min(4, $maxHours)),
            'setting' => $availability->setting(),
            'days' => collect(range(0, 6))->map(fn (int $offset) => today()->addDays($offset)),
        ]);
    }

    public function details(Request $request, Availability $availability): View|RedirectResponse
    {
        $data = $request->validate([
            'court_id' => ['required', 'integer', 'exists:courts,id'],
            'date' => ['required', 'date'],
            'start_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'hours' => ['required', 'integer', 'min:1', 'max:6'],
        ]);

        $date = Carbon::parse($data['date'])->startOfDay();
        $court = Court::query()->find($data['court_id']);

        if (! $court || ! $availability->isFree((int) $data['court_id'], $date, (int) $data['start_hour'], (int) $data['hours'])) {
            return redirect()
                ->route('booking.slots', ['date' => $date->toDateString()])
                ->withErrors(['slot' => 'That slot is no longer free. Please pick another one.']);
        }

        return view('customer.details', [
            'court' => $court,
            'date' => $date,
            'startHour' => (int) $data['start_hour'],
            'hours' => (int) $data['hours'],
            'setting' => $availability->setting(),
            'total' => $availability->priceFor((int) $data['hours']),
        ]);
    }

    /**
     * Online payment is not connected yet, so the booking is confirmed at once.
     * When PayMongo is added, this becomes a pending booking plus a checkout page.
     */
    public function store(Request $request, Availability $availability): RedirectResponse
    {
        $data = $request->validate([
            'court_id' => ['required', 'integer', 'exists:courts,id'],
            'date' => ['required', 'date'],
            'start_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'hours' => ['required', 'integer', 'min:1', 'max:6'],
            'name' => ['required', 'string', 'max:100'],
            'mobile' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'agree' => ['accepted'],
        ], [
            'agree.accepted' => 'Please agree to the booking and rain policy.',
        ]);

        $date = Carbon::parse($data['date'])->startOfDay();

        if (! $availability->isFree((int) $data['court_id'], $date, (int) $data['start_hour'], (int) $data['hours'])) {
            return back()
                ->withInput()
                ->withErrors(['slot' => 'That slot was just booked. Please pick another time.']);
        }

        $booking = Booking::create([
            'reference' => Booking::nextReference('RN'),
            'customer_name' => $data['name'],
            'customer_mobile' => $data['mobile'],
            'customer_email' => $data['email'] ?? null,
            'court_id' => $data['court_id'],
            'booking_date' => $date,
            'start_hour' => $data['start_hour'],
            'hours' => $data['hours'],
            'source' => 'online',
            'status' => 'paid',
            'amount' => $availability->priceFor((int) $data['hours']),
            'paid_at' => now(),
        ]);

        AuditLog::record('booking.created', $booking, [
            'reference' => $booking->reference,
            'court_id' => $booking->court_id,
            'date' => $booking->booking_date->toDateString(),
            'start_hour' => $booking->start_hour,
            'hours' => $booking->hours,
            'amount' => (float) $booking->amount,
        ]);

        return redirect()->route('booking.confirmed', $booking->reference);
    }

    public function confirmed(Booking $booking): View
    {
        return view('customer.confirmed', [
            'booking' => $booking->load('court'),
        ]);
    }

    public function findForm(): View
    {
        return view('customer.find', ['booking' => null, 'searched' => false, 'setting' => Setting::current()]);
    }

    public function find(Request $request): View
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:20'],
            'mobile' => ['required', 'string', 'max:20'],
        ]);

        $booking = Booking::query()
            ->with('court')
            ->whereRaw('upper(reference) = ?', [strtoupper($data['reference'])])
            ->where('customer_mobile', $data['mobile'])
            ->first();

        return view('customer.find', [
            'booking' => $booking,
            'searched' => true,
            'setting' => Setting::current(),
            'reference' => $data['reference'],
            'mobile' => $data['mobile'],
        ]);
    }

    public function policy(Availability $availability): View
    {
        return view('customer.policy', [
            'setting' => $availability->setting(),
        ]);
    }
}
