@php
    $hourLabel = fn (int $hour) => ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 || $hour === 24 ? 'AM' : 'PM');
    $labels = ['pending' => 'Waiting', 'approved' => 'Approved', 'declined' => 'Declined'];
@endphp

<x-staff-layout :title="__('Reschedule requests')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Reschedule requests</h1>
            <p class="rn-sub">Customers who asked to move their booking. The ₱{{ number_format($fee, 2) }} fee is charged when you approve.</p>
        </div>
        <span class="rn-badge">{{ $pending->count() }} waiting</span>
    </div>

    @if (session('status'))
        <div class="rn-flash">{{ session('status') }}</div>
    @endif

    @error('request')
        <div class="rn-err">{{ $message }}</div>
    @enderror
    @error('slot')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <div class="rn-card">
        <h3>Waiting for a decision</h3>

        @if ($pending->isEmpty())
            <p class="rn-note">No request is waiting.</p>
        @else
            <table class="rn-table">
                <thead>
                    <tr>
                        <th>Booking</th>
                        <th>Customer</th>
                        <th>Now</th>
                        <th>Asked for</th>
                        <th>Reason</th>
                        <th>Sent</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pending as $request)
                        <tr>
                            <td>
                                {{ $request->booking?->reference }}<br>
                                <span class="rn-note">{{ $request->court?->name }}</span>
                            </td>
                            <td>
                                {{ $request->booking?->customer_name }}<br>
                                <span class="rn-note">{{ $request->booking?->customer_mobile }}</span>
                            </td>
                            <td>
                                {{ $request->booking?->booking_date->format('D, j M') }}<br>
                                <span class="rn-note">{{ $hourLabel($request->booking?->start_hour) }} · {{ $request->booking?->hours }} hr</span>
                            </td>
                            <td>
                                {{ $request->requested_date->format('D, j M') }}<br>
                                <span class="rn-note">{{ $hourLabel($request->requested_start_hour) }} · {{ $request->requested_hours }} hr</span>
                            </td>
                            <td>{{ \App\Models\RescheduleRequest::reasonLabel($request->reason) }}</td>
                            <td>{{ $request->created_at->format('j M, g:i A') }}</td>
                            <td>
                                <form method="POST" action="{{ route('reschedules.approve', $request) }}" class="rn-inline">
                                    @csrf
                                    <button type="submit" class="rn-btn primary sm">Approve</button>
                                </form>

                                <form method="POST" action="{{ route('reschedules.decline', $request) }}" class="rn-inline">
                                    @csrf
                                    <input type="text" name="note" placeholder="Note (optional)" maxlength="500">
                                    <button type="submit" class="rn-btn sm">Decline</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($decided->isNotEmpty())
        <div class="rn-card">
            <h3>Decided recently</h3>

            <table class="rn-table">
                <thead>
                    <tr>
                        <th>Booking</th>
                        <th>Customer</th>
                        <th>Result</th>
                        <th>By</th>
                        <th>Decided</th>
                        <th>Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($decided as $request)
                        <tr>
                            <td>{{ $request->booking?->reference }}</td>
                            <td>{{ $request->booking?->customer_name }}</td>
                            <td>
                                <span class="rn-badge {{ $request->status === 'approved' ? 'green' : 'warn' }}">
                                    {{ $labels[$request->status] ?? ucfirst($request->status) }}
                                </span>
                            </td>
                            <td>{{ $request->decidedBy?->name ?? '—' }}</td>
                            <td>{{ $request->decided_at?->format('j M, g:i A') ?? '—' }}</td>
                            <td class="rn-note">{{ $request->staff_note ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-staff-layout>
