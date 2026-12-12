<x-staff-layout :title="__('Reschedule requests')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Reschedule requests</h1>
            <p class="rn-sub">Online requests from customers</p>
        </div>

        <div class="rn-tabs">
            <a class="{{ $tab === 'pending' ? 'on' : '' }}"
               href="{{ route('reschedules.index', ['tab' => 'pending']) }}">Pending ({{ $counts['pending'] }})</a>
            <a class="{{ $tab === 'approved' ? 'on' : '' }}"
               href="{{ route('reschedules.index', ['tab' => 'approved']) }}">Approved ({{ $counts['approved'] }})</a>
            <a class="{{ $tab === 'declined' ? 'on' : '' }}"
               href="{{ route('reschedules.index', ['tab' => 'declined']) }}">Declined ({{ $counts['declined'] }})</a>
        </div>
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
    @error('note')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <div class="rn-split">
        <div class="rn-card">
            <table class="rn-table">
                <thead>
                    <tr>
                        <th>Requested</th>
                        <th>Customer</th>
                        <th>Current → requested</th>
                        <th>Reason</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $row)
                        <tr>
                            <td>{{ $row->created_at->format('D j M, g:i A') }}</td>
                            <td>
                                {{ $row->booking?->customer_name ?? '—' }}
                                <div class="rn-note">{{ $row->booking?->reference }}</div>
                            </td>
                            <td>
                                {{ $row->booking?->booking_date->format('D j M') }} ·
                                {{ hour_label($row->booking?->start_hour) }} · {{ $row->court?->name }}
                                <span class="rn-note">→</span>
                                {{ $row->requested_date->format('D j M') }} ·
                                {{ hour_label($row->requested_start_hour) }} · {{ $row->court?->name }}
                            </td>
                            <td>{{ \App\Models\RescheduleRequest::reasonLabel($row->reason) }}</td>
                            <td class="r">
                                <a class="rn-btn sm"
                                   href="{{ route('reschedules.index', ['tab' => $tab, 'request' => $row->id]) }}">Review</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <span class="rn-note">
                                    {{ $tab === 'pending' ? 'No request is waiting.' : 'No request here yet.' }}
                                </span>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <aside class="rn-side-panel">
            <h3>Review a request</h3>

            @if (! $selected)
                <p class="rn-note">Pick a request on the left.</p>
            @else
                <div class="rn-review">
                    <div>
                        <div class="rn-note">Customer</div>
                        {{ $selected->booking?->customer_name ?? '—' }}
                        <div class="rn-note">{{ $selected->booking?->reference }}</div>
                    </div>

                    <div>
                        <div class="rn-note">Now</div>
                        {{ $selected->booking?->booking_date->format('D j M') }} ·
                        {{ hour_label($selected->booking?->start_hour) }} · {{ $selected->court?->name }}
                    </div>

                    <div>
                        <div class="rn-note">Asked for</div>
                        {{ $selected->requested_date->format('D j M') }} ·
                        {{ hour_label($selected->requested_start_hour) }} · {{ $selected->court?->name }}
                    </div>

                    <div>
                        <div class="rn-note">Reason</div>
                        {{ \App\Models\RescheduleRequest::reasonLabel($selected->reason) }}
                        @if ($selected->note)
                            <div class="rn-note">{{ $selected->note }}</div>
                        @endif
                    </div>

                    @if ($tab === 'pending')
                        <p class="rn-note">Approve charges the ₱{{ number_format($fee, 2) }} fee to the POS cart.</p>

                        <form method="POST" action="{{ route('reschedules.approve', $selected) }}" class="rn-form">
                            @csrf
                            <button type="submit" class="rn-btn primary">Approve</button>
                        </form>

                        <form method="POST" action="{{ route('reschedules.decline', $selected) }}" class="rn-form">
                            @csrf
                            <label class="rn-field">Note (optional)
                                <input type="text" name="note" maxlength="500" value="{{ old('note') }}">
                            </label>
                            <button type="submit" class="rn-btn">Decline</button>
                        </form>
                    @else
                        <div>
                            <div class="rn-note">Decided</div>
                            {{ $selected->decided_at?->format('D j M, g:i A') ?? '—' }}
                            by {{ $selected->decidedBy?->name ?? '—' }}
                        </div>

                        @if ($selected->staff_note)
                            <div>
                                <div class="rn-note">Note</div>
                                {{ $selected->staff_note }}
                            </div>
                        @endif
                    @endif
                </div>
            @endif
        </aside>
    </div>
</x-staff-layout>
