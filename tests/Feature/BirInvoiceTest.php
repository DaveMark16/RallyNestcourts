<?php

use App\Models\Booking;
use App\Models\Court;
use App\Models\Payment;
use App\Models\Setting;

beforeEach(function () {
    Setting::current()->update([
        'registered_name' => 'RallyNest Courts',
        'tin' => '123-456-789-00000',
        'business_address' => 'Baguio District, Davao City',
        'vat_registered' => false,
        'invoice_permit' => 'Acknowledgment Certificate No. 0000-000-00000',
    ]);

    $this->court = Court::create(['name' => 'Court 1', 'is_active' => true, 'sort_order' => 0]);

    $this->book = fn (array $extra = []) => $this->post(route('booking.store'), $extra + [
        'date' => today()->addDay()->toDateString(),
        'slots' => $this->court->id.'-10',
        'name' => 'Maria Santos',
        'mobile' => '09171234567',
        'agree' => '1',
    ]);
});

it('numbers online invoices in order and shows the BIR details once paid', function () {
    ($this->book)(['buyer_tin' => '987-654-321-00000', 'buyer_address' => 'Ecoland, Davao City']);
    $first = Booking::query()->latest('id')->first();
    expect($first->invoice_seq)->toBeNull();

    $this->post(route('booking.pay.confirm', $first->reference));
    expect($first->refresh()->invoiceNo())->toBe('OI-000001');

    $this->get(route('booking.confirmed', $first->reference))
        ->assertSee('OI-000001')
        ->assertSee('Non-VAT Reg. TIN 123-456-789-00000')
        ->assertSee('TIN 987-654-321-00000')
        ->assertSee('THIS DOCUMENT IS NOT VALID FOR CLAIM OF INPUT TAX.');

    // Paying again does not take a new number.
    $this->post(route('booking.pay.confirm', $first->reference));
    expect($first->refresh()->invoice_seq)->toBe(1);

    $this->flushSession();
    ($this->book)(['slots' => $this->court->id.'-12', 'mobile' => '09181234567']);
    $second = Booking::query()->latest('id')->first();
    $this->post(route('booking.pay.confirm', $second->reference));

    expect($second->refresh()->invoiceNo())->toBe('OI-000002');
});

it('gives the Xendit-paid group one invoice number', function () {
    config(['services.xendit.secret_key' => 'xnd_development_example', 'services.xendit.callback_token' => 'cb']);

    $base = ['customer_name' => 'Maria', 'court_id' => $this->court->id, 'booking_date' => today()->addDay(),
        'hours' => 1, 'source' => 'online', 'status' => 'pending', 'amount' => 300, 'group_reference' => 'G-1',
        'hold_expires_at' => now()->addMinutes(15)];
    $a = Booking::create($base + ['reference' => 'RN-AAAAAA', 'start_hour' => 10]);
    $b = Booking::create($base + ['reference' => 'RN-BBBBBB', 'start_hour' => 14]);
    Payment::create(['booking_id' => $a->id, 'provider' => 'xendit', 'amount' => 600, 'status' => 'pending', 'provider_reference' => 'inv_9']);

    $this->postJson(route('webhooks.xendit'), ['id' => 'inv_9', 'status' => 'PAID', 'paid_amount' => 600, 'payment_channel' => 'GCASH'],
        ['x-callback-token' => 'cb'])->assertOk();

    expect($a->refresh()->invoice_seq)->toBe(1)->and($b->refresh()->invoice_seq)->toBe(1);
});

it('splits 12% VAT out of the price only for a VAT-registered seller', function () {
    $setting = Setting::current();
    expect($setting->vatBreakdown(1120))->toBeNull();

    $setting->update(['vat_registered' => true]);
    expect($setting->refresh()->vatBreakdown(1120))->toBe(['vatable' => 1000.0, 'vat' => 120.0]);
});

it('checks the buyer TIN format and needs both TIN and address', function () {
    ($this->book)(['buyer_tin' => '12-34'])->assertSessionHasErrors('buyer_tin');
    ($this->book)(['buyer_tin' => '123-456-789'])->assertSessionHasErrors('buyer_address');
    expect(Booking::query()->count())->toBe(0);
});

it('flags the invoice as not a BIR invoice until the TIN is set', function () {
    Setting::current()->update(['tin' => null]);
    ($this->book)();
    $booking = Booking::query()->first();
    $this->post(route('booking.pay.confirm', $booking->reference));

    $this->get(route('booking.confirmed', $booking->reference))->assertSee('Not a BIR invoice yet');
});

it('emails the invoice once after payment, and only with an email', function () {
    Illuminate\Support\Facades\Mail::fake();

    ($this->book)(['email' => 'maria@email.com']);
    $booking = Booking::query()->latest('id')->first();
    $this->post(route('booking.pay.confirm', $booking->reference));
    $this->post(route('booking.pay.confirm', $booking->reference));

    Illuminate\Support\Facades\Mail::assertSent(App\Mail\InvoiceMail::class, 1);
    Illuminate\Support\Facades\Mail::assertSent(App\Mail\InvoiceMail::class,
        fn ($mail) => $mail->hasTo('maria@email.com') && str_contains($mail->render(), 'OI-000001')
            && str_contains($mail->render(), 'THIS DOCUMENT IS NOT VALID FOR CLAIM OF INPUT TAX.'));

    $this->flushSession();
    ($this->book)(['slots' => $this->court->id.'-12', 'mobile' => '09181234567']);
    $this->post(route('booking.pay.confirm', Booking::query()->latest('id')->first()->reference));
    Illuminate\Support\Facades\Mail::assertSent(App\Mail\InvoiceMail::class, 1);
});

it('emails the invoice when Xendit confirms the payment', function () {
    Illuminate\Support\Facades\Mail::fake();
    config(['services.xendit.secret_key' => 'xnd_development_example', 'services.xendit.callback_token' => 'cb']);

    $booking = Booking::create(['reference' => 'RN-CCCCCC', 'customer_name' => 'Maria', 'customer_email' => 'maria@email.com',
        'court_id' => $this->court->id, 'booking_date' => today()->addDay(), 'start_hour' => 10, 'hours' => 1,
        'source' => 'online', 'status' => 'pending', 'amount' => 300, 'hold_expires_at' => now()->addMinutes(15)]);
    Payment::create(['booking_id' => $booking->id, 'provider' => 'xendit', 'amount' => 300, 'status' => 'pending', 'provider_reference' => 'inv_7']);

    $callback = ['id' => 'inv_7', 'status' => 'PAID', 'paid_amount' => 300, 'payment_channel' => 'GCASH'];
    $this->postJson(route('webhooks.xendit'), $callback, ['x-callback-token' => 'cb'])->assertOk();
    $this->postJson(route('webhooks.xendit'), ['status' => 'SETTLED'] + $callback, ['x-callback-token' => 'cb'])->assertOk();

    Illuminate\Support\Facades\Mail::assertSent(App\Mail\InvoiceMail::class, 1);
});

it('sends through the Gmail API and keeps the payment when Gmail fails', function () {
    config(['mail.default' => 'gmail', 'mail.mailers.gmail.client_id' => 'id', 'mail.mailers.gmail.client_secret' => 'secret',
        'mail.mailers.gmail.refresh_token' => 'refresh']);
    Illuminate\Support\Facades\Cache::forget('gmail-api-token');
    Illuminate\Support\Facades\Http::fake([
        'oauth2.googleapis.com/*' => Illuminate\Support\Facades\Http::response(['access_token' => 'tok']),
        'gmail.googleapis.com/*' => Illuminate\Support\Facades\Http::sequence()->push(['id' => 'm1'])->push('down', 500),
    ]);

    ($this->book)(['email' => 'maria@email.com']);
    $this->post(route('booking.pay.confirm', Booking::query()->latest('id')->first()->reference));

    Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->url() === 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send'
        && $request->hasHeader('Authorization', 'Bearer tok')
        && str_contains(base64_decode(strtr($request['raw'], '-_', '+/')), 'maria@email.com'));

    // Second payment: Gmail answers 500, but the booking is still paid.
    $this->flushSession();
    ($this->book)(['slots' => $this->court->id.'-12', 'mobile' => '09181234567', 'email' => 'juan@email.com']);
    $second = Booking::query()->latest('id')->first();
    $this->post(route('booking.pay.confirm', $second->reference))->assertRedirect(route('booking.confirmed', $second->reference));

    expect($second->refresh()->status)->toBe('paid');
});
