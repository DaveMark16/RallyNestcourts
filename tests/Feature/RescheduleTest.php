<?php

use App\Models\Booking;
use App\Models\Court;
use App\Models\RescheduleRequest;
use App\Models\Setting;
use App\Models\User;

beforeEach(function () {
    Setting::current();

    $this->court = Court::create([
        'name' => 'Court 1',
        'is_active' => true,
        'sort_order' => 0,
    ]);

    $this->otherCourt = Court::create([
        'name' => 'Court 2',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->staff = User::factory()->create(['role' => 'onsite_manager']);
    $this->owner = User::factory()->create(['role' => 'owner']);
});

it('moves a booking to another court from the walk-in reschedule page', function () {
    $booking = Booking::create([
        'reference' => 'RN-2001',
        'customer_name' => 'Maria Santos',
        'court_id' => $this->court->id,
        'booking_date' => today(),
        'start_hour' => 9,
        'hours' => 2,
        'source' => 'online',
        'status' => 'paid',
        'amount' => 600,
    ]);

    $this->actingAs($this->staff)
        ->post(route('walkin-reschedule.send'), [
            'reference' => 'RN-2001',
            'date' => today()->toDateString(),
            'court_id' => $this->otherCourt->id,
            'start_hour' => 11,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('pos.index'));

    $booking->refresh();

    expect($booking->court_id)->toBe($this->otherCourt->id)
        ->and($booking->start_hour)->toBe(11);
});

it('refuses a second move while the reschedule fee waits in the POS cart', function () {
    $booking = Booking::create([
        'reference' => 'RN-2002',
        'customer_name' => 'Maria Santos',
        'court_id' => $this->court->id,
        'booking_date' => today(),
        'start_hour' => 9,
        'hours' => 2,
        'source' => 'online',
        'status' => 'paid',
        'amount' => 600,
    ]);

    $this->actingAs($this->staff)
        ->post(route('walkin-reschedule.send'), [
            'reference' => 'RN-2002',
            'date' => today()->toDateString(),
            'court_id' => $this->otherCourt->id,
            'start_hour' => 11,
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->staff)
        ->post(route('walkin-reschedule.send'), [
            'reference' => 'RN-2002',
            'date' => today()->toDateString(),
            'court_id' => $this->court->id,
            'start_hour' => 13,
        ])
        ->assertSessionHasErrors('reference');

    $booking->refresh();

    expect($booking->court_id)->toBe($this->otherCourt->id)
        ->and($booking->start_hour)->toBe(11);
});

it('refuses to approve a request when its booking is cancelled', function () {
    $booking = Booking::create([
        'reference' => 'RN-2003',
        'customer_name' => 'Maria Santos',
        'court_id' => $this->court->id,
        'booking_date' => today(),
        'start_hour' => 9,
        'hours' => 2,
        'source' => 'online',
        'status' => 'cancelled',
        'amount' => 600,
    ]);

    $request = RescheduleRequest::create([
        'booking_id' => $booking->id,
        'court_id' => $this->court->id,
        'requested_date' => today(),
        'requested_start_hour' => 13,
        'requested_hours' => 2,
        'reason' => 'rain',
        'status' => 'pending',
    ]);

    $this->actingAs($this->owner)
        ->post(route('reschedules.approve', $request))
        ->assertSessionHasErrors('request');

    $booking->refresh();
    $request->refresh();

    expect($request->status)->toBe('pending')
        ->and($booking->status)->toBe('cancelled')
        ->and($booking->start_hour)->toBe(9);
});
