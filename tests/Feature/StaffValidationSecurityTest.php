<?php

use App\Models\Booking;
use App\Models\Court;
use App\Models\Item;
use App\Models\OpenPlaySession;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Setting::current();
    $this->court = Court::create(['name' => 'Court 1', 'is_active' => true, 'sort_order' => 0]);
    $this->owner = User::factory()->create(['role' => 'owner']);
    $this->manager = User::factory()->create(['role' => 'manager']);
    $this->onsite = User::factory()->create(['role' => 'onsite_manager']);
});

function paidBooking(Court $court, array $overrides = []): Booking
{
    return Booking::create($overrides + [
        'reference' => 'RN-'.strtoupper(Str::random(6)),
        'court_id' => $court->id,
        'booking_date' => today()->addDay()->toDateString(),
        'start_hour' => 10,
        'hours' => 1,
        'customer_name' => 'Maria',
        'customer_mobile' => '09171234567',
        'source' => 'online',
        'status' => 'paid',
        'amount' => 300,
    ]);
}

// [method, uri, roles that may use it]. Anyone else gets 403.
dataset('staff routes', [
    ['get', '/dashboard', ['owner', 'manager']],
    ['get', '/reports', ['owner', 'manager']],
    ['get', '/audit', ['owner', 'manager']],
    ['get', '/bookings', ['owner', 'manager']],
    ['post', '/bookings/1/cancel', ['owner', 'manager']],
    ['get', '/rain', ['owner', 'manager']],
    ['post', '/rain', ['owner', 'manager']],
    ['get', '/reschedules', ['owner', 'manager']],
    ['get', '/settings', ['owner', 'manager']],
    ['patch', '/settings', ['owner']],
    ['get', '/staff', ['owner']],
    ['post', '/staff', ['owner']],
    ['post', '/staff/password', ['owner']],
    ['patch', '/staff/1', ['owner']],
    ['get', '/courts-manage', ['owner']],
    ['post', '/courts-manage', ['owner']],
    ['patch', '/courts-manage/1', ['owner']],
    ['get', '/courts', ['owner', 'manager', 'onsite_manager']],
    ['get', '/pos', ['owner', 'manager', 'onsite_manager']],
    ['get', '/inventory', ['owner', 'manager', 'onsite_manager']],
    ['get', '/open-play', ['owner', 'manager', 'onsite_manager']],
]);

it('lets only the right roles reach each staff page', function (string $method, string $uri, array $allowed) {
    paidBooking($this->court);

    foreach (['owner' => $this->owner, 'manager' => $this->manager, 'onsite_manager' => $this->onsite] as $role => $user) {
        $status = $this->actingAs($user)->call(strtoupper($method), $uri)->status();

        in_array($role, $allowed, true)
            ? expect($status)->not->toBe(403, "$role was refused $method $uri")
            : expect($status)->toBe(403, "$role reached $method $uri");
    }
})->with('staff routes');

it('sends a signed out visitor to the login page from every staff page', function (string $method, string $uri) {
    $response = $this->call(strtoupper($method), $uri);

    // GETs go to login; writes without a session also fail the CSRF-free test client at auth.
    expect($response->status())->toBe(302);
    expect($response->headers->get('Location'))->toEndWith('/login');
})->with('staff routes');

it('stops a manager from making themselves owner', function () {
    $this->actingAs($this->manager)
        ->patch('/staff/'.$this->manager->id, ['role' => 'owner', 'is_active' => 1])
        ->assertForbidden();

    expect($this->manager->fresh()->role)->toBe('manager');
});

it('keeps a deactivated account from changing its password but lets it sign out', function () {
    $user = User::factory()->create(['is_active' => false]);

    $this->actingAs($user)->put('/password', [
        'current_password' => 'password', 'password' => 'NewPass123!', 'password_confirmation' => 'NewPass123!',
    ])->assertForbidden();

    $this->actingAs($user)->post('/logout')->assertRedirect('/');
});

it('signs out other browsers after the owner resets a staff password', function () {
    $this->actingAs($this->onsite)->get('/courts')->assertOk();

    $this->onsite->forceFill(['password' => 'a-brand-new-password'])->save();

    $this->get('/courts')->assertRedirect('/login');
});

it('refuses walk-ins on a switched off court, past closing or with a broken name', function () {
    $off = Court::create(['name' => 'Court 2', 'is_active' => false, 'sort_order' => 1]);
    $day = today()->addDay()->toDateString();

    $this->actingAs($this->onsite)
        ->post(route('walkin.store'), ['court_id' => $off->id, 'date' => $day, 'start_hour' => 10, 'hours' => 1])
        ->assertSessionHasErrors('slot');

    $this->actingAs($this->onsite)
        ->post(route('walkin.store'), ['court_id' => $this->court->id, 'date' => $day, 'start_hour' => 3, 'hours' => 1])
        ->assertSessionHasErrors('slot');

    $this->actingAs($this->onsite)
        ->post(route('walkin.store'), ['court_id' => $this->court->id, 'date' => $day, 'start_hour' => 22, 'hours' => 4])
        ->assertSessionHasErrors('slot');

    $this->actingAs($this->onsite)
        ->post(route('walkin.store'), ['court_id' => $this->court->id, 'date' => $day, 'start_hour' => 10, 'hours' => 1, 'name' => "Ana\nBad"])
        ->assertSessionHasErrors('name');

    $this->actingAs($this->onsite)
        ->post(route('walkin.store'), ['court_id' => $this->court->id, 'date' => today()->addYears(3)->toDateString(), 'start_hour' => 10, 'hours' => 1])
        ->assertSessionHasErrors('date');

    expect(Booking::count())->toBe(0);
});

it('refuses an open play session on a made up or switched off court', function () {
    $off = Court::create(['name' => 'Court 2', 'is_active' => false, 'sort_order' => 1]);
    $base = ['date' => today()->addDay()->toDateString(), 'start_hour' => 8, 'end_hour' => 10, 'fee' => 150, 'max_players' => 16];

    foreach (['999', (string) $off->id, 'abc'] as $courts) {
        $this->actingAs($this->onsite)
            ->post(route('open-play.store'), $base + ['courts' => $courts])
            ->assertSessionHasErrors('courts');
    }

    expect(OpenPlaySession::count())->toBe(0);
});

it('refuses to move a cancelled or past booking', function () {
    $cancelled = paidBooking($this->court, ['status' => 'cancelled']);
    $past = paidBooking($this->court, ['booking_date' => today()->subDay()->toDateString(), 'start_hour' => 12]);
    $to = ['date' => today()->addDays(2)->toDateString(), 'start_hour' => 15, 'reason' => 'rain'];

    $this->actingAs($this->onsite)->post(route('bookings.move', $cancelled), $to)->assertSessionHasErrors('slot');
    $this->actingAs($this->onsite)->post(route('bookings.move', $past), $to)->assertSessionHasErrors('slot');

    expect($cancelled->fresh()->start_hour)->toBe(10);
    expect($past->fresh()->start_hour)->toBe(12);
});

it('refuses an e-wallet sale that is short of the total', function () {
    $item = Item::create(['name' => 'Water', 'category' => 'Drinks', 'price' => 50, 'stock' => 10, 'reorder_level' => 1, 'is_sellable' => true, 'is_rental' => false, 'is_active' => true]);

    $this->actingAs($this->onsite)->post(route('pos.items.add'), ['item_id' => $item->id]);
    $this->actingAs($this->onsite)
        ->post(route('pos.checkout'), ['payment_method' => 'ewallet', 'amount_received' => 1])
        ->assertSessionHasErrors('amount_received');

    expect($item->fresh()->stock)->toBe(10);
});

it('stores staff emails in lower case so one address is one account', function () {
    $this->actingAs($this->owner)->post('/staff', [
        'name' => 'Ana', 'email' => 'Ana@Example.com', 'password' => 'password123', 'role' => 'manager',
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->post('/staff', [
        'name' => 'Ana 2', 'email' => 'ana@example.com', 'password' => 'password123', 'role' => 'manager',
    ])->assertSessionHasErrors('email');

    expect(User::where('email', 'ana@example.com')->count())->toBe(1);
});

it('will not switch off a court that still has a booking, or take a duplicate name', function () {
    paidBooking($this->court);

    $this->actingAs($this->owner)
        ->patch('/courts-manage/'.$this->court->id, ['name' => 'Court 1'])
        ->assertSessionHasErrors('is_active');

    expect($this->court->fresh()->is_active)->toBeTrue();

    $this->actingAs($this->owner)
        ->post('/courts-manage', ['name' => 'Court 1'])
        ->assertSessionHasErrors('name');
});

it('escapes formulas in the CSV exports', function () {
    Item::create(['name' => '=HYPERLINK("http://x")', 'category' => 'Drinks', 'price' => 50, 'stock' => 10, 'reorder_level' => 1, 'is_sellable' => true, 'is_rental' => false, 'is_active' => true]);

    $csv = $this->actingAs($this->owner)
        ->get('/reports?type=supply&export=csv')
        ->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")
        ->and($csv)->not->toContain("\n=HYPERLINK")
        ->and($csv)->not->toContain("\n\"=HYPERLINK");
});

it('shows every form error on staff pages, not only a few fields', function () {
    $this->actingAs($this->owner)
        ->from('/staff')
        ->followingRedirects()
        ->post('/staff', ['name' => 'Ana', 'email' => 'not-an-email', 'password' => 'x', 'role' => 'manager'])
        ->assertSee('valid email address')
        ->assertSee('at least 8 characters');

    $this->actingAs($this->onsite)
        ->from('/courts')
        ->followingRedirects()
        ->post(route('blocks.store'), ['court_id' => $this->court->id, 'date' => today()->addDay()->toDateString(), 'start_hour' => 2, 'hours' => 1])
        ->assertSee('That time is not free');
});

it('builds password reset links from the real host, not X-Forwarded-Host', function () {
    Notification::fake();

    $this->withHeaders(['X-Forwarded-Host' => 'evil.test'])
        ->post('/forgot-password', ['email' => $this->owner->email]);

    Notification::assertSentTo($this->owner, ResetPassword::class,
        function ($notification) {
            $url = $notification->toMail($this->owner)->actionUrl;

            return ! str_contains($url, 'evil.test');
        });
});

it('opens the court grid on today when the date in the link is broken', function () {
    foreach (['9999-99-99', 'nonsense', '2026-13-01'] as $date) {
        $this->actingAs($this->onsite)->get('/courts?date='.$date)->assertOk();
    }
});

it('answers crafted array parameters with a normal page, not a server error', function () {
    $this->get('/book?date[]=1')->assertOk();
    $this->get('/book/details?slots[]=1&date='.today()->addDay()->toDateString())->assertStatus(302);

    $this->actingAs($this->owner)->get('/courts?date[]=1')->assertOk();
    $this->actingAs($this->owner)->get('/walk-in-reschedule?date[]=1&reference[]=1')->assertOk();
    $this->actingAs($this->owner)->get('/inventory?panel[]=1')->assertOk();
    $this->actingAs($this->owner)->post('/staff', ['email' => ['x'], 'name' => 'A', 'password' => 'password123', 'role' => 'manager'])
        ->assertSessionHasErrors('email');
});
