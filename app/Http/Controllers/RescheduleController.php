<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\RescheduleRequest;
use App\Models\Setting;
use App\Services\Rescheduler;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RescheduleController extends Controller
{
    /**
     * Customer page: the requests that wait for the owner or the manager.
     */
    public function index(): View
    {
        return view('reschedules.index', [
            'pending' => RescheduleRequest::query()
                ->pending()
                ->with(['booking', 'court'])
                ->orderBy('id')
                ->get(),
            'decided' => RescheduleRequest::query()
                ->whereIn('status', ['approved', 'declined'])
                ->with(['booking', 'court', 'decidedBy'])
                ->latest('decided_at')
                ->limit(20)
                ->get(),
            'fee' => (float) Setting::current()->reschedule_fee,
        ]);
    }

    /**
     * A customer asks for a new time from the find page.
     */
    public function request(Request $request, Rescheduler $rescheduler): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:20'],
            'mobile' => ['required', 'string', 'max:20'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'start_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'reason' => ['required', 'in:rain,schedule_conflict,other'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $setting = Setting::current();
        $startHour = (int) $data['start_hour'];

        if ($startHour < $setting->open_hour || $startHour >= $setting->close_hour) {
            return back()
                ->withInput()
                ->withErrors(['start_hour' => 'Pick a time inside our open hours.']);
        }

        $booking = Booking::query()
            ->whereRaw('upper(reference) = ?', [strtoupper($data['reference'])])
            ->where('customer_mobile', $data['mobile'])
            ->first();

        if (! $booking) {
            return back()
                ->withInput()
                ->withErrors(['reference' => 'No booking matches that reference and mobile number.']);
        }

        if (! in_array($booking->status, ['paid', 'pending'], true) || $booking->booking_date->lt(today())) {
            return back()
                ->withInput()
                ->withErrors(['reference' => 'This booking can no longer be moved. Please call the counter.']);
        }

        if ($booking->rescheduleRequests()->pending()->exists()) {
            return back()
                ->withInput()
                ->withErrors(['reference' => 'You already asked to move this booking. Please wait for our call.']);
        }

        $rescheduler->request(
            $booking,
            Carbon::parse($data['date'])->startOfDay(),
            $startHour,
            $data['reason'],
            $data['note'] ?? null,
        );

        return redirect()->route('booking.reschedule.sent', $booking->reference);
    }

    /**
     * Customer page: the request is in, the owner has not decided yet.
     */
    public function sent(Booking $booking): View|RedirectResponse
    {
        $reschedule = $booking->rescheduleRequests()->latest('id')->first();

        if (! $reschedule) {
            return redirect()->route('booking.find');
        }

        return view('customer.reschedule-sent', [
            'booking' => $booking->load('court'),
            'reschedule' => $reschedule,
            'fee' => (float) Setting::current()->reschedule_fee,
        ]);
    }

    /**
     * Staff move at the desk, for example when rain stops play.
     */
    public function move(Request $request, Booking $booking, Rescheduler $rescheduler): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'start_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'reason' => ['required', 'in:rain,schedule_conflict,other'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $booking->load('court');
        $from = $this->slotLabel($booking->booking_date, $booking->start_hour);

        try {
            $rescheduler->moveNow(
                $booking,
                Carbon::parse($data['date'])->startOfDay(),
                (int) $data['start_hour'],
                $data['reason'],
                $data['note'] ?? null,
                $request->user(),
            );
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        }

        $fee = $this->addFeeToCart($booking);

        return redirect()
            ->route('pos.index')
            ->with('status', 'Booking '.$booking->reference.' moved from '.$from
                .' to '.$this->slotLabel($booking->booking_date, $booking->start_hour)
                .'. The ₱'.number_format($fee, 2).' reschedule fee is in the cart.');
    }

    public function approve(Request $request, RescheduleRequest $rescheduleRequest, Rescheduler $rescheduler): RedirectResponse
    {
        try {
            $rescheduler->approve($rescheduleRequest, $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        $booking = $rescheduleRequest->booking;
        $fee = $this->addFeeToCart($booking);

        return redirect()
            ->route('reschedules.index')
            ->with('status', 'Approved. '.$booking->reference.' is now on '
                .$this->slotLabel($booking->booking_date, $booking->start_hour)
                .'. The ₱'.number_format($fee, 2).' fee is in the POS cart.');
    }

    public function decline(Request $request, RescheduleRequest $rescheduleRequest, Rescheduler $rescheduler): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $rescheduler->decline($rescheduleRequest, $request->user(), $data['note'] ?? null);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('reschedules.index')
            ->with('status', 'Request declined. The booking stays where it is.');
    }

    /**
     * Put the reschedule fee in the POS cart, so staff collect it at the counter.
     */
    private function addFeeToCart(Booking $booking): float
    {
        $fee = round((float) Setting::current()->reschedule_fee, 2);

        $cart = session('pos_cart', []);
        $cart[] = [
            'kind' => 'reschedule_fee',
            'item_id' => null,
            'booking_id' => null,
            'description' => 'Reschedule fee · '.$booking->reference,
            'quantity' => 1,
            'unit_price' => $fee,
        ];
        session(['pos_cart' => $cart]);

        return $fee;
    }

    private function slotLabel(\Carbon\CarbonInterface $date, int $hour): string
    {
        $label = ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 ? 'AM' : 'PM');

        return $date->format('D, j M').' · '.$label;
    }
}
