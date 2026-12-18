<?php

use App\Models\Booking;
use App\Models\Court;
use App\Models\OpenPlayGame;
use App\Models\OpenPlayPlayer;
use App\Models\OpenPlaySession;
use App\Models\Setting;
use App\Models\User;

it('sends browser security headers', function () {
    Setting::current();

    $this->get(route('policy'))
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('stops one visitor from holding many slots in a minute', function () {
    foreach (range(1, 5) as $i) {
        $this->post(route('booking.store'))->assertStatus(302);
    }

    $this->post(route('booking.store'))->assertStatus(429);
});

it('rejects a mobile number with letters or a far future date', function () {
    $court = Court::create(['name' => 'Court 1', 'is_active' => true, 'sort_order' => 0]);

    $this->post(route('booking.store'), [
        'court_id' => $court->id,
        'date' => today()->addYears(5)->toDateString(),
        'start_hour' => 18,
        'hours' => 1,
        'name' => 'Maria',
        'mobile' => '<script>',
        'agree' => '1',
    ])->assertSessionHasErrors(['mobile', 'date']);

    expect(Booking::count())->toBe(0);
});

it('keeps a deactivated staff member out of the profile page', function () {
    $user = User::factory()->create(['is_active' => false]);

    $this->actingAs($user)->get('/profile')->assertForbidden();
});

it('stops the only owner from deleting their own account', function () {
    $owner = User::factory()->create(['role' => 'owner', 'is_active' => true]);

    $this->actingAs($owner)
        ->delete('/profile', ['password' => 'password'])
        ->assertSessionHasErrorsIn('userDeletion', 'password');

    expect($owner->fresh())->not->toBeNull();
});

it('puts only paid open play players on court and refuses a game from another session', function () {
    Setting::current();
    $court = Court::create(['name' => 'Court 1', 'is_active' => true, 'sort_order' => 0]);
    $staff = User::factory()->create();
    $session = OpenPlaySession::create([
        'session_date' => today(), 'start_hour' => 8, 'hours' => 2, 'fee' => 150,
        'max_players' => 20, 'status' => 'open', 'created_by' => $staff->id,
    ]);
    $session->courts()->attach($court->id);

    foreach (range(1, 4) as $i) {
        OpenPlayPlayer::create([
            'open_play_session_id' => $session->id, 'name' => 'P'.$i, 'source' => 'walkin',
            'status' => $i === 4 ? 'pending' : 'paid', 'amount' => 150, 'queue_position' => $i,
        ]);
    }

    $this->actingAs($staff)
        ->post(route('open-play.games.start', $session))
        ->assertSessionHasErrors('game');

    $other = OpenPlaySession::create([
        'session_date' => today(), 'start_hour' => 10, 'hours' => 2, 'fee' => 150,
        'max_players' => 20, 'status' => 'open', 'created_by' => $staff->id,
    ]);
    $game = OpenPlayGame::create(['open_play_session_id' => $other->id, 'court_id' => $court->id, 'started_at' => now()]);

    $this->actingAs($staff)
        ->post(route('open-play.games.end', [$session, $game]))
        ->assertNotFound();
});
