{{-- Booking terms. Shown on /policy and in the popup before payment.
     DRAFT wording: the owner should review it before going live. --}}
@php($rate = '₱'.number_format((float) $setting->court_rate))
@php($fee = '₱'.number_format((float) $setting->reschedule_fee, 2))
<section class="rn-terms-sec">
    <h3>Payment</h3>
    <ul class="rn-pol">
        <li>Courts are {{ $rate }} per court-hour. You can book up to 6 court-hours online in one go.</li>
        <li>You pay a <b>50% down payment</b> online to confirm the booking. Pay the remaining 50% at the counter before you play.</li>
        <li><b>The down payment is non-refundable.</b> It is not returned if you cancel, arrive late or do not show up.</li>
        <li>We hold your slot for 15 minutes while you pay. If the down payment does not go through in time, the slot is released.</li>
    </ul>
</section>

<section class="rn-terms-sec">
    <h3>On the day</h3>
    <ul class="rn-pol">
        <li>Show your booking reference at the counter and settle the balance when you arrive.</li>
        <li>Your time ends at the booked end time, even if you start late, so the next players can start.</li>
        <li>If you do not arrive within 15 minutes of your start time, we may treat the booking as a no-show and keep the down payment.</li>
    </ul>
</section>

<section class="rn-terms-sec">
    <h3>Changes and rain</h3>
    <ul class="rn-pol">
        <li>To change the time, send a request from "Find my booking" at least 24 hours before. The owner reviews it and charges a {{ $fee }} fee when it is approved. Your down payment moves to the new time.</li>
        <li>If rain stops play, we move your booking to the nearest free time and tell you the new schedule. The {{ $fee }} reschedule fee applies. If the new time does not work for you, tell us and we will find another one.</li>
    </ul>
</section>

<section class="rn-terms-sec">
    <h3>Court rules</h3>
    <ul class="rn-pol">
        <li>Wear non-marking court shoes. Follow the staff's instructions on court.</li>
        <li>No smoking, vaping or alcohol on the courts. Keep food off the playing area.</li>
        <li>You pay for any equipment or facility you damage.</li>
        <li>Play at your own risk. RallyNest is not liable for injuries or lost items.</li>
    </ul>
</section>
