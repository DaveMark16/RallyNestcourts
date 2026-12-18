<?php

use App\Http\Controllers\CustomerBookingController;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Court;
use App\Models\Payment;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Setting::current();

    $this->one = Court::create(['name' => 'Court 1', 'is_active' => true, 'sort_order' => 0]);
    $this->two = Court::create(['name' => 'Court 2', 'is_active' => true, 'sort_order' => 1]);
    $this->day = today()->addDay()->toDateString();

    $this->book = fn (string $slots) => $this->post(route('booking.store'), [
        'date' => $this->day,
        'slots' => $slots,
        'name' => 'Maria Santos',
        'mobile' => '09171234567',
        'agree' => '1',
    ]);
});

it('joins picked hours into one booking per court and back-to-back run', function () {
    $picks = [[2, 9], [1, 14], [1, 9], [1, 10]];
    sort($picks);

    expect(CustomerBookingController::runs($picks))->toBe([
        ['court_id' => 1, 'start_hour' => 9, 'hours' => 2],
        ['court_id' => 1, 'start_hour' => 14, 'hours' => 1],
        ['court_id' => 2, 'start_hour' => 9, 'hours' => 1],
    ]);
});

it('shows picked hours on several courts with one total', function () {
    $this->get(route('booking.slots', ['date' => $this->day, 'slots' => "{$this->one->id}-9,{$this->two->id}-15"]))
        ->assertOk()
        ->assertSee('Court 1 · 9:00 AM to 10:00 AM', false)
        ->assertSee('₱600.00', false);
});

it('holds separate hours on two courts together, as one group', function () {
    ($this->book)("{$this->one->id}-9,{$this->one->id}-10,{$this->one->id}-14,{$this->two->id}-9")
        ->assertRedirect();

    $bookings = Booking::query()->orderBy('court_id')->orderBy('start_hour')->get();
    $first = $bookings->first();

    expect($bookings)->toHaveCount(3)
        ->and($bookings->pluck('hours')->all())->toBe([2, 1, 1])
        ->and($bookings->sum('amount'))->toEqual(1200)
        ->and($bookings->pluck('group_reference')->unique()->all())->toBe([$first->reference])
        ->and($bookings->pluck('hold_expires_at')->map->toDateTimeString()->unique())->toHaveCount(1)
        ->and($bookings->pluck('status')->unique()->all())->toBe(['pending']);

    $this->get(route('booking.pay', $first->reference))
        ->assertOk()
        ->assertSee('₱1,200.00', false);
});

it('books none of the hours when one of them is taken', function () {
    Booking::create([
        'reference' => 'RN-TAKEN1', 'customer_name' => 'Juan', 'court_id' => $this->two->id,
        'booking_date' => $this->day, 'start_hour' => 9, 'hours' => 1,
        'source' => 'walkin', 'status' => 'paid', 'amount' => 300,
    ]);

    ($this->book)("{$this->one->id}-9,{$this->two->id}-9")->assertSessionHasErrors('slot');

    expect(Booking::query()->count())->toBe(1);
});

it('refuses more hours than the cap in one checkout', function () {
    $slots = collect(range(8, 8 + CustomerBookingController::MAX_HOURS))
        ->map(fn ($hour) => "{$this->one->id}-{$hour}")->implode(',');

    ($this->book)($slots)->assertSessionHasErrors('slot');

    expect(Booking::query()->count())->toBe(0);
});

it('refuses a court that does not exist', function () {
    ($this->book)("{$this->one->id}-9,999-9")->assertSessionHasErrors('slot');

    expect(Booking::query()->count())->toBe(0);
});

it('marks every booking of the group paid with the simulator', function () {
    config(['services.payments.simulate' => true]);

    ($this->book)("{$this->one->id}-9,{$this->two->id}-11");
    $first = Booking::query()->orderBy('id')->first();

    $this->post(route('booking.pay.confirm', $first->reference))
        ->assertRedirect(route('booking.confirmed', $first->reference));

    expect(Booking::query()->pluck('status')->unique()->all())->toBe(['paid'])
        ->and(Payment::query()->count())->toBe(1)
        ->and((float) Payment::query()->value('amount'))->toBe(300.0); // 50% down payment of 600
});

it('releases the whole group when the hold ends', function () {
    ($this->book)("{$this->one->id}-9,{$this->two->id}-11");

    $this->travel(16)->minutes();
    $this->artisan('bookings:expire-holds')->assertSuccessful();

    expect(Booking::query()->pluck('status')->unique()->all())->toBe(['cancelled']);
});

describe('with Xendit', function () {
    beforeEach(function () {
        config([
            'services.xendit.secret_key' => 'xnd_development_example',
            'services.xendit.callback_token' => 'cb_token_example',
        ]);

        Http::fake(['api.xendit.co/*' => Http::response([
            'id' => 'inv_group',
            'invoice_url' => 'https://checkout-staging.xendit.co/web/inv_group',
        ])]);

        ($this->book)("{$this->one->id}-9,{$this->one->id}-10,{$this->two->id}-15");
        $this->first = Booking::query()->orderBy('id')->first();

        $this->post(route('booking.pay.checkout', $this->first->reference))
            ->assertRedirect('https://checkout-staging.xendit.co/web/inv_group');

        $this->callback = fn () => $this->postJson(route('webhooks.xendit'), [
            'id' => 'inv_group', 'status' => 'PAID', 'amount' => 450, 'paid_amount' => 450,
            'payment_channel' => 'GCASH', 'currency' => 'PHP',
        ], ['x-callback-token' => 'cb_token_example']);
    });

    it('sends one invoice for the group down payment and extends every hold', function () {
        Http::assertSent(fn ($request) => (float) $request['amount'] === 450.0
            && str_contains($request['description'], 'Court 2'));

        expect((float) Payment::query()->value('amount'))->toBe(450.0)
            ->and(Booking::query()->pluck('hold_expires_at')->every(fn ($at) => $at->gt(now()->addMinutes(20))))->toBeTrue();
    });

    it('marks every booking paid from one callback', function () {
        ($this->callback)()->assertOk();

        expect(Booking::query()->pluck('status')->unique()->all())->toBe(['paid'])
            ->and(Booking::query()->pluck('payment_method')->unique()->all())->toBe(['gcash']);
    });

    it('marks none paid when one slot was taken after the hold ended', function () {
        $this->travel(31)->minutes();

        Booking::create([
            'reference' => 'RN-LATE01', 'customer_name' => 'Juan', 'court_id' => $this->two->id,
            'booking_date' => $this->day, 'start_hour' => 15, 'hours' => 1,
            'source' => 'walkin', 'status' => 'paid', 'amount' => 300,
        ]);

        ($this->callback)()->assertOk();

        expect(Booking::query()->where('group_reference', $this->first->reference)->where('status', 'paid')->count())->toBe(0)
            ->and(AuditLog::query()->where('action', 'booking.payment_conflict')->exists())->toBeTrue();
    });
});
