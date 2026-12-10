<?php

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Court;
use App\Models\Setting;
use App\Models\User;
use App\Services\Availability;

beforeEach(function () {
    Setting::current();

    $this->court = Court::create([
        'name' => 'Court 1',
        'is_active' => true,
        'sort_order' => 0,
    ]);

    $this->owner = User::factory()->create(['role' => 'owner']);
});

function staffBooking(Court $court, array $attributes = []): Booking
{
    return Booking::create($attributes + [
        'reference' => 'RN-3001',
        'customer_name' => 'Maria Santos',
        'court_id' => $court->id,
        'booking_date' => today()->addDay(),
        'start_hour' => 5,
        'hours' => 1,
        'source' => 'online',
        'status' => 'paid',
        'amount' => 300,
    ]);
}

it('refuses to shorten the open hours when a booking would fall outside', function () {
    $booking = staffBooking($this->court);

    $this->actingAs($this->owner)
        ->from(route('settings.index'))
        ->patch(route('settings.update'), [
            'court_rate' => 300,
            'reschedule_fee' => 100,
            'open_play_fee' => 150,
            'open_hour' => 6,
            'close_hour' => 24,
        ])
        ->assertSessionHasErrors('open_hour');

    expect(Setting::current()->open_hour)->toBe(5)
        ->and($booking->fresh()->start_hour)->toBe(5);
});

it('saves the open hours when no booking falls outside them', function () {
    staffBooking($this->court, [
        'reference' => 'RN-3002',
        'start_hour' => 7,
    ]);

    $this->actingAs($this->owner)
        ->patch(route('settings.update'), [
            'court_rate' => 350,
            'reschedule_fee' => 100,
            'open_play_fee' => 150,
            'open_hour' => 6,
            'close_hour' => 23,
        ])
        ->assertSessionHasNoErrors();

    expect(Setting::current()->open_hour)->toBe(6)
        ->and(Setting::current()->close_hour)->toBe(23);
});

it('cancels a booking, frees the slot and writes the audit log', function () {
    $booking = staffBooking($this->court);

    $this->actingAs($this->owner)
        ->post(route('bookings.cancel', $booking))
        ->assertSessionHasNoErrors();

    expect($booking->fresh()->status)->toBe('cancelled')
        ->and(AuditLog::query()->where('action', 'booking.cancelled')->exists())->toBeTrue()
        ->and(app(Availability::class)->isFree($this->court->id, today()->addDay(), 5, 1))->toBeTrue();
});

it('refuses to cancel a past booking', function () {
    $booking = staffBooking($this->court, [
        'reference' => 'RN-3003',
        'booking_date' => today()->subDay(),
    ]);

    $this->actingAs($this->owner)
        ->post(route('bookings.cancel', $booking))
        ->assertSessionHasErrors('booking');

    expect($booking->fresh()->status)->toBe('paid');
});
