<x-customer-layout :title="__('Booking terms')" :back="route('home')">
    <div class="rn-card rn-terms">
        @include('customer.partials.terms')
    </div>

    <div class="rn-card">
        <h3>Walk-ins</h3>
        <ul class="rn-pol">
            <li>Walk-ins pay the full court fee at the counter, in cash or by e-wallet, if a court is open.</li>
            <li>Online and walk-in bookings share one schedule, so a slot is never sold twice.</li>
        </ul>
    </div>

    <p class="rn-note">Courts are open daily, {{ hour_label($setting->open_hour) }} to {{ hour_label($setting->close_hour) }}.</p>
</x-customer-layout>
