<?php

use App\Models\OpenPlayPlayer;
use App\Models\OpenPlaySession;
use App\Models\Payment;
use App\Models\SaleLine;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Setting::current();
    $this->session = OpenPlaySession::create([
        'session_date' => today()->addDays(2), 'start_hour' => 19, 'hours' => 3, 'fee' => 150, 'max_players' => 2, 'status' => 'open',
    ]);
    $this->join = fn (array $extra = []) => $this->post(route('open-play.join.store', $this->session), $extra + [
        'name' => 'Maria Clara', 'mobile' => '09171234567', 'agree' => '1',
    ]);
});

it('offers a join button and shows the terms popup with the down payment', function () {
    $this->get(route('join-open-play'))->assertSee(route('open-play.join', $this->session));

    $this->get(route('open-play.join', $this->session))->assertOk()
        ->assertSee('id="rn-terms"', false)
        ->assertSee('Pay ₱75.00 down payment');
});

it('refuses to join without accepting the terms', function () {
    ($this->join)(['agree' => ''])->assertSessionHasErrors('agree');

    expect(OpenPlayPlayer::query()->count())->toBe(0);
});

it('takes a 50% down payment and leaves the player for the counter to check in', function () {
    config(['services.payments.simulate' => true]);
    ($this->join)();
    $player = OpenPlayPlayer::query()->first();

    expect($player->source)->toBe('online')->and($player->reference)->toStartWith('OP-');

    $staff = User::factory()->create(['role' => 'onsite_manager']);
    // Not on the staff list until the down payment is in.
    $this->actingAs($staff)->get(route('open-play.show', $this->session))->assertDontSee('Maria Clara');
    auth()->logout();

    $this->post(route('open-play.join.gcash', $player->reference), ['gcash_number' => '09171234567'])
        ->assertRedirect(route('open-play.join.done', $player->reference));

    $player->refresh();
    expect((float) $player->down_payment)->toBe(75.0)
        ->and($player->status)->toBe('pending')
        ->and((float) Payment::query()->where('open_play_player_id', $player->id)->value('amount'))->toBe(75.0);

    $this->actingAs($staff)->get(route('open-play.show', $this->session))->assertSee('Maria Clara')->assertSee('₱75.00 to pay');

    $this->actingAs($staff)->post(route('open-play.players.charge', [$this->session, $player]));
    $this->actingAs($staff)->post(route('pos.checkout'), ['payment_method' => 'cash', 'amount_received' => 100])
        ->assertSessionHasNoErrors();

    expect($player->refresh()->status)->toBe('paid')
        ->and((float) SaleLine::query()->value('line_total'))->toBe(75.0);
});

it('marks the down payment from the Xendit callback only for the full amount', function () {
    config(['services.xendit.secret_key' => 'xnd_development_example', 'services.xendit.callback_token' => 'cb']);
    Http::fake(['api.xendit.co/*' => Http::response(['id' => 'inv_op', 'invoice_url' => 'https://checkout-staging.xendit.co/web/inv_op'])]);

    ($this->join)();
    $player = OpenPlayPlayer::query()->first();
    $this->post(route('open-play.join.checkout', $player->reference))->assertRedirect('https://checkout-staging.xendit.co/web/inv_op');
    Http::assertSent(fn ($r) => (float) $r['amount'] === 75.0);

    $cb = fn (float $paid) => $this->postJson(route('webhooks.xendit'), [
        'id' => 'inv_op', 'status' => 'PAID', 'paid_amount' => $paid, 'payment_channel' => 'GCASH',
    ], ['x-callback-token' => 'cb'])->assertOk();

    $cb(50);
    expect($player->refresh()->down_payment)->toBeNull();

    $cb(75);
    expect((float) $player->refresh()->down_payment)->toBe(75.0);
});

it('frees the place when an online sign-up never pays, and stops joins when full', function () {
    ($this->join)();
    ($this->join)(['mobile' => '09170000002']);
    ($this->join)(['mobile' => '09170000003'])->assertSessionHasErrors('name');

    $this->travel(16)->minutes();
    $this->artisan('bookings:expire-holds')->assertSuccessful();

    expect(OpenPlayPlayer::query()->where('status', 'cancelled')->count())->toBe(2);
    ($this->join)(['mobile' => '09170000004'])->assertSessionHasNoErrors();
});

it('hides another guest\'s payment page', function () {
    ($this->join)();
    $ref = OpenPlayPlayer::query()->value('reference');
    session()->flush();
    $this->flushSession();

    $this->get(route('open-play.join.pay', $ref))->assertNotFound();
});
