<?php

use App\Models\Booking;
use App\Models\Court;
use App\Models\Payment;
use App\Models\SaleLine;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Setting::current();

    $this->court = Court::create(['name' => 'Court 1', 'is_active' => true, 'sort_order' => 0]);
    $this->day = today()->addDay()->toDateString();

    $this->book = fn (array $extra = []) => $this->post(route('booking.store'), $extra + [
        'date' => $this->day,
        'slots' => "{$this->court->id}-9,{$this->court->id}-10",
        'name' => 'Maria Santos',
        'mobile' => '09171234567',
        'agree' => '1',
    ]);
});

it('shows the terms popup and the down payment before payment', function () {
    $this->get(route('booking.details', ['date' => $this->day, 'slots' => "{$this->court->id}-9"]))
        ->assertOk()
        ->assertSee('id="rn-terms"', false)
        ->assertSee('Booking terms')
        ->assertSee('non-refundable')
        ->assertSee('Pay ₱150.00 down payment');
});

it('refuses a booking whose terms were not accepted', function () {
    ($this->book)(['agree' => ''])->assertSessionHasErrors(['agree' => 'Please read and accept the booking terms.']);

    expect(Booking::query()->count())->toBe(0);
});

it('charges only half online and leaves the rest due at the counter', function () {
    config(['services.payments.simulate' => true]);
    ($this->book)();
    $booking = Booking::query()->first();

    $this->post(route('booking.pay.confirm', $booking->reference));
    $booking->refresh();

    expect($booking->status)->toBe('paid')
        ->and((float) $booking->amount)->toBe(600.0)
        ->and((float) $booking->down_payment)->toBe(300.0)
        ->and($booking->balanceDue())->toBe(300.0)
        ->and((float) Payment::query()->value('amount'))->toBe(300.0);

    $this->get(route('booking.confirmed', $booking->reference))
        ->assertSee('Down payment paid')
        ->assertSee('Balance due at the counter');
});

it('asks Xendit for the down payment and accepts a callback for that amount', function () {
    config(['services.xendit.secret_key' => 'xnd_development_example', 'services.xendit.callback_token' => 'cb']);
    Http::fake(['api.xendit.co/*' => Http::response(['id' => 'inv_dp', 'invoice_url' => 'https://checkout-staging.xendit.co/web/inv_dp'])]);

    ($this->book)();
    $booking = Booking::query()->first();
    $this->post(route('booking.pay.checkout', $booking->reference));

    Http::assertSent(fn ($request) => (float) $request['amount'] === 300.0);

    $callback = fn (float $paid) => $this->postJson(route('webhooks.xendit'), [
        'id' => 'inv_dp', 'status' => 'PAID', 'amount' => $paid, 'paid_amount' => $paid, 'payment_channel' => 'GCASH',
    ], ['x-callback-token' => 'cb'])->assertOk();

    $callback(299);
    expect($booking->refresh()->status)->toBe('pending');

    $callback(300);
    expect($booking->refresh()->status)->toBe('paid')
        ->and($booking->balanceDue())->toBe(300.0);
});

it('lets staff collect the balance once through the POS', function () {
    config(['services.payments.simulate' => true]);
    ($this->book)();
    $booking = Booking::query()->first();
    $this->post(route('booking.pay.confirm', $booking->reference));

    $staff = User::factory()->create(['role' => 'onsite_manager']);

    $this->actingAs($staff)->post(route('pos.balance.add', $booking))->assertRedirect(route('pos.index'));
    $this->actingAs($staff)->post(route('pos.balance.add', $booking)); // a second tap must not add it twice

    $this->actingAs($staff)->post(route('pos.checkout'), ['payment_method' => 'cash', 'amount_received' => 500])
        ->assertSessionHasNoErrors();

    expect($booking->refresh()->balanceDue())->toBe(0.0)
        ->and($booking->balance_paid_at)->not->toBeNull()
        ->and(SaleLine::query()->count())->toBe(1)
        ->and((float) SaleLine::query()->value('line_total'))->toBe(300.0);

    $this->actingAs($staff)->post(route('pos.balance.add', $booking))->assertSessionHasErrors('cart');
});

it('does not let a guest add a balance to the POS', function () {
    $booking = Booking::create([
        'reference' => 'RN-DP0001', 'court_id' => $this->court->id, 'customer_name' => 'A', 'booking_date' => $this->day,
        'start_hour' => 9, 'hours' => 1, 'source' => 'online', 'status' => 'paid', 'amount' => 300, 'down_payment' => 150,
    ]);

    $this->post(route('pos.balance.add', $booking))->assertRedirect(route('login'));
});
