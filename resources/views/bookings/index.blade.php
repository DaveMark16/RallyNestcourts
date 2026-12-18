<x-staff-layout :title="__('Bookings')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Bookings</h1>
            <p class="rn-sub">Every court booking, online and walk-in. Cancel frees the slot at once.</p>
        </div>
        <span class="rn-badge">{{ $bookings->total() }} {{ $bookings->total() === 1 ? 'booking' : 'bookings' }}</span>
    </div>

    <form method="GET" action="{{ route('bookings.index') }}" class="rn-filters">
        <label class="rn-field">Date
            <input type="date" name="date" value="{{ $date?->toDateString() }}" onchange="this.form.submit()">
        </label>
        <label class="rn-field">Status
            <select name="status" onchange="this.form.submit()">
                <option value="">All status</option>
                <option value="paid" @selected($status === 'paid')>Paid</option>
                <option value="pending" @selected($status === 'pending')>Pending</option>
                <option value="cancelled" @selected($status === 'cancelled')>Cancelled</option>
            </select>
        </label>
        <label class="rn-field">Source
            <select name="source" onchange="this.form.submit()">
                <option value="">All sources</option>
                <option value="online" @selected($source === 'online')>Online</option>
                <option value="walkin" @selected($source === 'walkin')>Walk-in</option>
            </select>
        </label>
        <label class="rn-field rn-field-wide">Search
            <input type="search" name="q" value="{{ $query }}" placeholder="Reference, name or mobile">
        </label>
    </form>


    <div class="rn-card">
        @if ($bookings->isEmpty())
            <p class="rn-note">No booking for this filter.</p>
        @else
            <div class="rn-table-scroll">
            <table class="rn-table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Customer</th>
                        <th>Court</th>
                        <th>When</th>
                        <th>Source</th>
                        <th>Status</th>
                        <th class="r">Amount</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($bookings as $booking)
                        <tr>
                            <td>{{ $booking->reference }}</td>
                            <td>
                                {{ $booking->customer_name }}
                                @if ($booking->customer_mobile)
                                    <span class="rn-note">{{ $booking->customer_mobile }}</span>
                                @endif
                            </td>
                            <td>{{ $booking->court?->name ?? '—' }}</td>
                            <td>
                                {{ $booking->booking_date->format('j M Y') }} ·
                                {{ hour_label($booking->start_hour) }}–{{ hour_label($booking->start_hour + $booking->hours) }}
                            </td>
                            <td>{{ $booking->source === 'online' ? 'Online' : 'Walk-in' }}</td>
                            <td>
                                <span class="rn-badge {{ $booking->status === 'cancelled' ? '' : ($booking->status === 'paid' ? 'ok' : 'warn') }}">
                                    {{ ucfirst($booking->status) }}
                                </span>
                            </td>
                            <td class="r">
                                ₱{{ number_format((float) $booking->amount, 2) }}
                                @if ($booking->balanceDue() > 0)
                                    <form method="POST" action="{{ route('pos.balance.add', $booking) }}">
                                        @csrf
                                        <button type="submit" class="rn-btn sm" title="Add the unpaid balance to the POS">Collect ₱{{ number_format($booking->balanceDue(), 2) }}</button>
                                    </form>
                                @endif
                            </td>
                            <td class="r">
                                @if ($booking->status !== 'cancelled' && $booking->booking_date->gte(today()))
                                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}"
                                          onsubmit="return confirm('Cancel booking {{ $booking->reference }}?');">
                                        @csrf
                                        <button type="submit" class="rn-btn sm">Cancel</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            <div class="rn-pager">
                <span class="rn-note">
                    Showing {{ $bookings->firstItem() }}–{{ $bookings->lastItem() }} of {{ $bookings->total() }}
                </span>
                <span class="rn-head-actions">
                    @if ($bookings->previousPageUrl())
                        <a class="rn-btn sm" href="{{ $bookings->previousPageUrl() }}">Previous</a>
                    @endif
                    @if ($bookings->nextPageUrl())
                        <a class="rn-btn sm" href="{{ $bookings->nextPageUrl() }}">Next</a>
                    @endif
                </span>
            </div>
        @endif
    </div>
</x-staff-layout>
