<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\RescheduleRequest;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One place that moves a booking. The desk can move a booking at once (rain),
 * and the owner or the manager approves a customer request.
 */
class Rescheduler
{
    public function __construct(private Availability $availability) {}

    /**
     * Staff move, approved at once. The fee is charged through the POS.
     */
    public function moveNow(Booking $booking, CarbonInterface $date, int $startHour, string $reason, ?string $note, User $staff): RescheduleRequest
    {
        $this->ensureFree($booking, $date, $startHour);

        $from = $this->slotLabel($booking->booking_date, $booking->start_hour);

        return DB::transaction(function () use ($booking, $date, $startHour, $reason, $note, $staff, $from) {
            $request = RescheduleRequest::create([
                'booking_id' => $booking->id,
                'court_id' => $booking->court_id,
                'requested_date' => $date->toDateString(),
                'requested_start_hour' => $startHour,
                'requested_hours' => $booking->hours,
                'reason' => $reason,
                'status' => 'approved',
                'staff_note' => $note,
                'decided_by' => $staff->id,
                'decided_at' => now(),
            ]);

            $this->apply($booking, $request);

            AuditLog::record('booking.rescheduled', $booking, [
                'reference' => $booking->reference,
                'from' => $from,
                'to' => $this->slotLabel($booking->booking_date, $booking->start_hour),
                'reason' => $reason,
                'by' => 'staff',
            ]);

            return $request;
        });
    }

    /**
     * A customer asks for a new time. Nothing moves until a staff member approves.
     */
    public function request(Booking $booking, CarbonInterface $date, int $startHour, string $reason, ?string $note): RescheduleRequest
    {
        return DB::transaction(function () use ($booking, $date, $startHour, $reason, $note) {
            $request = RescheduleRequest::create([
                'booking_id' => $booking->id,
                'court_id' => $booking->court_id,
                'requested_date' => $date->toDateString(),
                'requested_start_hour' => $startHour,
                'requested_hours' => $booking->hours,
                'reason' => $reason,
                'status' => 'pending',
                'staff_note' => $note,
            ]);

            AuditLog::record('reschedule.requested', $booking, [
                'reference' => $booking->reference,
                'from' => $this->slotLabel($booking->booking_date, $booking->start_hour),
                'to' => $this->slotLabel($request->requested_date, $request->requested_start_hour),
                'reason' => $reason,
            ]);

            return $request;
        });
    }

    public function approve(RescheduleRequest $request, User $staff, ?string $note = null): void
    {
        $booking = $request->booking;

        if ($request->status !== 'pending' || ! $booking) {
            throw ValidationException::withMessages(['request' => 'This request is already decided.']);
        }

        $this->ensureFree($booking, $request->requested_date, $request->requested_start_hour);

        DB::transaction(function () use ($booking, $request, $staff, $note) {
            $request->update([
                'status' => 'approved',
                'staff_note' => $note ?: $request->staff_note,
                'decided_by' => $staff->id,
                'decided_at' => now(),
            ]);

            $this->apply($booking, $request);

            AuditLog::record('reschedule.approved', $booking, [
                'reference' => $booking->reference,
                'to' => $this->slotLabel($booking->booking_date, $booking->start_hour),
                'reason' => $request->reason,
            ]);
        });
    }

    public function decline(RescheduleRequest $request, User $staff, ?string $note = null): void
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['request' => 'This request is already decided.']);
        }

        $request->update([
            'status' => 'declined',
            'staff_note' => $note ?: $request->staff_note,
            'decided_by' => $staff->id,
            'decided_at' => now(),
        ]);

        AuditLog::record('reschedule.declined', $request->booking, [
            'reference' => $request->booking?->reference,
            'requested' => $this->slotLabel($request->requested_date, $request->requested_start_hour),
            'note' => $note,
        ]);
    }

    /**
     * Move the booking to the time on the request.
     */
    private function apply(Booking $booking, RescheduleRequest $request): void
    {
        $booking->update([
            'court_id' => $request->court_id,
            'booking_date' => $request->requested_date->toDateString(),
            'start_hour' => $request->requested_start_hour,
        ]);
    }

    /**
     * The requested time must be free. The booking itself is ignored,
     * because it holds the old time until this move completes.
     */
    private function ensureFree(Booking $booking, CarbonInterface $date, int $startHour): void
    {
        if (! $this->availability->isFree($booking->court_id, $date, $startHour, $booking->hours, $booking->id)) {
            throw ValidationException::withMessages([
                'slot' => 'That time is not free. Pick another time.',
            ]);
        }
    }

    private function slotLabel(CarbonInterface $date, int $startHour): string
    {
        $label = ($startHour % 12 === 0 ? 12 : $startHour % 12).':00 '.($startHour < 12 ? 'AM' : 'PM');

        return $date->format('D, j M').' · '.$label;
    }
}
