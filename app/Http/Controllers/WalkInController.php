<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Services\Availability;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WalkInController extends Controller
{
    /**
     * Record a walk-in customer. The court fee goes to the POS cart,
     * and the booking becomes paid when the sale completes.
     */
    public function store(Request $request, Availability $availability): RedirectResponse
    {
        $data = $request->validate([
            'court_id' => ['required', 'integer', 'exists:courts,id'],
            'date' => ['required', 'date'],
            'start_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'hours' => ['required', 'integer', 'min:1', 'max:6'],
            'name' => ['nullable', 'string', 'max:100'],
            'mobile' => ['nullable', 'string', 'max:20'],
        ]);

        $date = Carbon::parse($data['date'])->startOfDay();

        if (! $availability->isFree((int) $data['court_id'], $date, (int) $data['start_hour'], (int) $data['hours'])) {
            return back()->withErrors(['slot' => 'That slot is no longer free. Pick another one.']);
        }

        $booking = Booking::create([
            'reference' => Booking::nextReference('W'),
            'customer_name' => ($data['name'] ?? null) ?: 'Walk-in',
            'customer_mobile' => ($data['mobile'] ?? null) ?: null,
            'court_id' => $data['court_id'],
            'booking_date' => $date,
            'start_hour' => $data['start_hour'],
            'hours' => $data['hours'],
            'source' => 'walkin',
            'status' => 'pending',
            'amount' => $availability->priceFor((int) $data['hours']),
            'hold_expires_at' => now()->addMinutes(30),
            'created_by' => $request->user()->id,
        ]);

        $cart = session('pos_cart', []);
        $cart[] = ['kind' => 'court_fee', 'booking_id' => $booking->id, 'quantity' => 1];
        session(['pos_cart' => $cart]);

        AuditLog::record('walkin.created', $booking, [
            'reference' => $booking->reference,
            'court_id' => $booking->court_id,
            'date' => $booking->booking_date->toDateString(),
            'start_hour' => $booking->start_hour,
            'hours' => $booking->hours,
        ]);

        return redirect()
            ->route('pos.index')
            ->with('status', 'Walk-in '.$booking->reference.' added. Complete the sale to confirm the court.');
    }
}
