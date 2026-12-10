<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Staff list of every booking, with a cancel action for the owner and the
 * manager. Cancelling frees the slot at once, because availability only
 * counts pending and paid bookings.
 */
class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate([
            'date' => ['nullable', 'date'],
            'status' => ['nullable', 'in:pending,paid,cancelled'],
            'source' => ['nullable', 'in:online,walkin'],
            'q' => ['nullable', 'string', 'max:50'],
        ]);

        $value = (string) $request->input('date', '');
        $date = $value !== '' && Carbon::hasFormat($value, 'Y-m-d')
            ? Carbon::parse($value)->startOfDay()
            : null;

        $bookings = Booking::query()
            ->with('court')
            ->when($date, fn ($query) => $query->whereDate('booking_date', $date))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('source'), fn ($query) => $query->where('source', $request->input('source')))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.strtolower(trim((string) $request->input('q'))).'%';

                $query->where(function ($inner) use ($term) {
                    $inner->whereRaw('lower(reference) like ?', [$term])
                        ->orWhereRaw('lower(customer_name) like ?', [$term])
                        ->orWhereRaw('lower(customer_mobile) like ?', [$term]);
                });
            })
            ->orderByDesc('booking_date')
            ->orderBy('start_hour')
            ->orderBy('id')
            ->paginate(30)
            ->withQueryString();

        return view('bookings.index', [
            'bookings' => $bookings,
            'date' => $date,
            'status' => (string) $request->input('status', ''),
            'source' => (string) $request->input('source', ''),
            'query' => (string) $request->input('q', ''),
        ]);
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        if ($booking->status === 'cancelled') {
            return back()->withErrors(['booking' => 'This booking is already cancelled.']);
        }

        if ($booking->booking_date->lt(today())) {
            return back()->withErrors(['booking' => 'A past booking can no longer be cancelled.']);
        }

        $booking->update(['status' => 'cancelled']);

        AuditLog::record('booking.cancelled', $booking, [
            'reference' => $booking->reference,
            'date' => $booking->booking_date->toDateString(),
            'start_hour' => $booking->start_hour,
            'hours' => $booking->hours,
            'by' => $request->user()->id,
        ]);

        return back()->with('status', 'Booking '.$booking->reference.' cancelled. The slot is free again.');
    }
}
