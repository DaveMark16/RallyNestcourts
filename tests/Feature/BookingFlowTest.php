<?php

use App\Models\Booking;
use App\Models\Court;
use App\Models\Item;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;

beforeEach(function () {
    Setting::current();

    $this->court = Court::create([
        'name' => 'Court 1',
        'is_active' => true,
        'sort_order' => 0,
    ]);

    $this->staff = User::factory()->create(['role' => 'onsite_manager']);
});

it('records a walk-in and puts the court fee in the POS cart', function () {
    $this->actingAs($this->staff)
        ->post(route('walkin.store'), [
            'court_id' => $this->court->id,
            'date' => today()->toDateString(),
            'start_hour' => 9,
            'hours' => 2,
            'name' => 'Juan Dela Cruz',
        ])
        ->assertRedirect(route('pos.index'));

    $booking = Booking::query()->first();

    expect($booking)->not->toBeNull()
        ->and($booking->source)->toBe('walkin')
        ->and($booking->status)->toBe('pending')
        ->and((float) $booking->amount)->toBe(600.0);
});

it('refuses a walk-in on a slot that is already booked', function () {
    Booking::create([
        'reference' => 'RN-1001',
        'customer_name' => 'Maria Santos',
        'court_id' => $this->court->id,
        'booking_date' => today(),
        'start_hour' => 9,
        'hours' => 1,
        'source' => 'online',
        'status' => 'paid',
        'amount' => 300,
    ]);

    $this->actingAs($this->staff)
        ->post(route('walkin.store'), [
            'court_id' => $this->court->id,
            'date' => today()->toDateString(),
            'start_hour' => 9,
            'hours' => 1,
        ])
        ->assertSessionHasErrors('slot');

    expect(Booking::query()->count())->toBe(1);
});

it('refuses a sale after the 30-minute walk-in hold ends', function () {
    $this->actingAs($this->staff)->post(route('walkin.store'), [
        'court_id' => $this->court->id,
        'date' => today()->toDateString(),
        'start_hour' => 11,
        'hours' => 1,
    ])->assertRedirect(route('pos.index'));

    $this->travel(31)->minutes();

    $this->actingAs($this->staff)
        ->post(route('pos.checkout'), [
            'payment_method' => 'cash',
            'amount_received' => 1000,
        ])
        ->assertSessionHasErrors('cart');

    expect(Sale::query()->count())->toBe(0)
        ->and(Booking::query()->first()->status)->toBe('pending');
});

it('completes a sale, marks the walk-in paid and deducts stock', function () {
    $item = Item::create([
        'name' => 'Bottled water',
        'category' => 'Drinks',
        'price' => 25,
        'stock' => 10,
        'reorder_level' => 2,
        'is_sellable' => true,
        'is_rental' => false,
        'is_active' => true,
    ]);

    $this->actingAs($this->staff)->post(route('walkin.store'), [
        'court_id' => $this->court->id,
        'date' => today()->toDateString(),
        'start_hour' => 10,
        'hours' => 1,
    ]);

    $this->actingAs($this->staff)->post(route('pos.items.add'), ['item_id' => $item->id]);

    $this->actingAs($this->staff)
        ->post(route('pos.checkout'), [
            'payment_method' => 'cash',
            'amount_received' => 400,
        ])
        ->assertRedirect(route('pos.index'));

    expect(Sale::query()->count())->toBe(1)
        ->and((float) Sale::query()->first()->total)->toBe(325.0)
        ->and(Booking::query()->first()->status)->toBe('paid')
        ->and($item->fresh()->stock)->toBe(9);
});
