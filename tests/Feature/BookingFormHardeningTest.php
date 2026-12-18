<?php

use App\Models\Booking;
use App\Models\Court;
use App\Models\Setting;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Setting::current();

    $this->court = Court::create(['name' => 'Court 1', 'is_active' => true, 'sort_order' => 0]);
    $this->day = today()->addDay()->toDateString();

    $this->form = fn (array $overrides = []) => $overrides + [
        'date' => $this->day,
        'slots' => "{$this->court->id}-18",
        'name' => 'Maria Santos',
        'mobile' => '09171234567',
        'agree' => '1',
    ];
});

it('refuses a court that staff switched off, even by editing the link', function () {
    $closed = Court::create(['name' => 'Court 9', 'is_active' => false, 'sort_order' => 9]);

    $this->post(route('booking.store'), ($this->form)(['slots' => "{$closed->id}-18"]))
        ->assertSessionHasErrors('slot');

    $this->get(route('booking.details', ['date' => $this->day, 'slots' => "{$closed->id}-18"]))
        ->assertSessionHasErrors('slot');

    expect(Booking::count())->toBe(0);
});

it('caps how many unpaid hours one visitor can hold', function () {
    $two = Court::create(['name' => 'Court 2', 'is_active' => true, 'sort_order' => 1]);
    $six = fn (int $court) => implode(',', array_map(fn ($h) => "$court-$h", range(10, 15)));

    $this->post(route('booking.store'), ($this->form)(['slots' => $six($this->court->id)]))->assertRedirect();
    $this->post(route('booking.store'), ($this->form)(['slots' => $six($two->id)]))->assertSessionHasNoErrors();

    // 12 hours held: one more hour from the same visitor is refused.
    $this->post(route('booking.store'), ($this->form)(['slots' => "{$this->court->id}-20"]))
        ->assertSessionHasErrors('slot');
    expect(Booking::sum('hours'))->toEqual(12);

    // Another visitor can still book.
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
        ->post(route('booking.store'), ($this->form)(['slots' => "{$this->court->id}-20"]))
        ->assertSessionHasNoErrors();

    // After the hold window the same visitor can book again.
    $this->travel(16)->minutes();
    $this->post(route('booking.store'), ($this->form)(['slots' => "{$this->court->id}-21"]))
        ->assertSessionHasNoErrors();
});

it('accepts real mobile numbers', function (string $mobile) {
    $this->post(route('booking.store'), ($this->form)(['mobile' => $mobile]))->assertSessionHasNoErrors();
})->with(['09171234567', '0917 123 4567', '0917-123-4567', '+63 917 123 4567', '+639171234567']);

it('rejects fake mobile numbers', function (string $mobile) {
    $this->post(route('booking.store'), ($this->form)(['mobile' => $mobile]))->assertSessionHasErrors('mobile');
    expect(Booking::count())->toBe(0);
})->with([
    'one digit and dashes' => '0------',
    'too short' => '091712',
    'too long' => '0917123456789012',
    'letters' => '0917abc4567',
    'double space' => '0917  1234567',
    'markup' => '<script>alert(1)</script>',
    'sql' => "0917' OR '1'='1",
]);

it('rejects bad names, dates and hours', function (array $overrides, string $field) {
    $this->post(route('booking.store'), ($this->form)($overrides))->assertSessionHasErrors($field);
    expect(Booking::count())->toBe(0);
})->with([
    'blank name' => [['name' => '   '], 'name'],
    'name too long' => [['name' => str_repeat('a', 101)], 'name'],
    'line break in name' => [['name' => "Maria\nSantos"], 'name'],
    'bad email' => [['email' => 'not-an-email'], 'email'],
    'past date' => [['date' => '2020-01-01'], 'date'],
    'wrong date format' => [['date' => '12/25/2026'], 'date'],
    'no policy tick' => [['agree' => ''], 'agree'],
    'seven hours' => [['slots' => implode(',', array_map(fn ($h) => "1-$h", range(10, 16)))], 'slot'],
    'hour 99' => [['slots' => '1-99'], 'slot'],
    'no hours' => [['slots' => 'abc'], 'slot'],
    'court that does not exist' => [['slots' => '999-18'], 'slot'],
]);

it('refuses an hour that has already passed today and hours outside opening time', function () {
    Carbon::setTestNow(today()->setTime(15, 30));

    $this->post(route('booking.store'), ($this->form)(['date' => today()->toDateString(), 'slots' => "{$this->court->id}-10"]))
        ->assertSessionHasErrors('slot');
    $this->post(route('booking.store'), ($this->form)(['slots' => "{$this->court->id}-3"]))
        ->assertSessionHasErrors('slot');

    expect(Booking::count())->toBe(0);
});

it('ignores a posted price, status or reference', function () {
    $this->post(route('booking.store'), ($this->form)([
        'amount' => 1,
        'status' => 'paid',
        'reference' => 'RN-HACKED',
        'hold_expires_at' => '2099-01-01',
    ]))->assertRedirect();

    $booking = Booking::sole();

    expect((float) $booking->amount)->toBe(300.0)
        ->and($booking->status)->toBe('pending')
        ->and($booking->reference)->not->toBe('RN-HACKED')
        ->and($booking->hold_expires_at->lessThan(now()->addMinutes(16)))->toBeTrue();
});

it('shows a name with markup as plain text', function () {
    $this->post(route('booking.store'), ($this->form)(['name' => '<script>alert(1)</script>']));

    $this->get(route('booking.pay', Booking::sole()->reference))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false);
});
