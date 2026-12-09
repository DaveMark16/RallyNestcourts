<?php

use App\Models\Booking;
use App\Models\Court;
use App\Models\Setting;

beforeEach(function () {
    Setting::current();

    $this->court = Court::create([
        'name' => 'Court 1',
        'is_active' => true,
        'sort_order' => 0,
    ]);
});

it('lets a guest book a free slot online', function () {
    $this->post(route('booking.store'), [
        'court_id' => $this->court->id,
        'date' => today()->toDateString(),
        'start_hour' => 9,
        'hours' => 2,
        'name' => 'Maria Santos',
        'mobile' => '09171234567',
        'email' => 'maria@email.com',
        'agree' => '1',
    ])->assertRedirect();

    $booking = Booking::query()->first();

    expect($booking)->not->toBeNull()
        ->and($booking->source)->toBe('online')
        ->and($booking->status)->toBe('paid')
        ->and((float) $booking->amount)->toBe(600.0)
        ->and($booking->reference)->toStartWith('RN-');
});

it('refuses an online booking on a slot that is already taken', function () {
    Booking::create([
        'reference' => 'RN-1001',
        'customer_name' => 'Juan Dela Cruz',
        'court_id' => $this->court->id,
        'booking_date' => today(),
        'start_hour' => 9,
        'hours' => 1,
        'source' => 'walkin',
        'status' => 'paid',
        'amount' => 300,
    ]);

    $this->post(route('booking.store'), [
        'court_id' => $this->court->id,
        'date' => today()->toDateString(),
        'start_hour' => 9,
        'hours' => 1,
        'name' => 'Maria Santos',
        'mobile' => '09171234567',
        'agree' => '1',
    ])->assertSessionHasErrors('slot');

    expect(Booking::query()->count())->toBe(1);
});

it('finds a booking with the reference and the mobile number', function () {
    $booking = Booking::create([
        'reference' => 'RN-2001',
        'customer_name' => 'Maria Santos',
        'customer_mobile' => '09171234567',
        'court_id' => $this->court->id,
        'booking_date' => today(),
        'start_hour' => 18,
        'hours' => 1,
        'source' => 'online',
        'status' => 'paid',
        'amount' => 300,
    ]);

    $this->post(route('booking.find.result'), [
        'reference' => 'rn-2001',
        'mobile' => '09171234567',
    ])
        ->assertOk()
        ->assertSee($booking->reference);

    $this->post(route('booking.find.result'), [
        'reference' => 'RN-2001',
        'mobile' => '09000000000',
    ])
        ->assertOk()
        ->assertSee('No booking matches');
});
