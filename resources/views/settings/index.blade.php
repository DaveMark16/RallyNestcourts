<x-staff-layout :title="__('Settings')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Settings</h1>
            <p class="rn-sub">Rates and open hours. Only the owner can change them.</p>
        </div>
        <span class="rn-badge">{{ auth()->user()->role === 'owner' ? 'Owner only' : 'View only' }}</span>
    </div>

    @if ($errors->any())
        <div class="rn-err">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="rn-split">
        <div class="rn-card">
            <h3>Rates and hours</h3>

            @if (auth()->user()->role !== 'owner')
                <p class="rn-note">
                    Only the owner can change the rates and the open hours. You can view them here.
                </p>
            @else
            <form method="POST" action="{{ route('settings.update') }}" class="rn-form">
                @csrf
                @method('PATCH')

                <label class="rn-field">Court rate per hour (₱)
                    <input type="number" name="court_rate" step="0.01" min="0"
                           value="{{ old('court_rate', number_format((float) $setting->court_rate, 2, '.', '')) }}" required>
                </label>

                <label class="rn-field">Reschedule fee (₱)
                    <input type="number" name="reschedule_fee" step="0.01" min="0"
                           value="{{ old('reschedule_fee', number_format((float) $setting->reschedule_fee, 2, '.', '')) }}" required>
                </label>

                <label class="rn-field">Open play fee per player (₱)
                    <input type="number" name="open_play_fee" step="0.01" min="0"
                           value="{{ old('open_play_fee', number_format((float) $setting->open_play_fee, 2, '.', '')) }}" required>
                </label>

                <label class="rn-field">First hour
                    <select name="open_hour" required>
                        @for ($hour = 0; $hour <= 23; $hour++)
                            <option value="{{ $hour }}" @selected((int) old('open_hour', $setting->open_hour) === $hour)>
                                {{ hour_label($hour) }}
                            </option>
                        @endfor
                    </select>
                </label>

                <label class="rn-field">Last hour
                    <select name="close_hour" required>
                        @for ($hour = 1; $hour <= 24; $hour++)
                            <option value="{{ $hour }}" @selected((int) old('close_hour', $setting->close_hour) === $hour)>
                                {{ hour_label($hour) }}
                            </option>
                        @endfor
                    </select>
                </label>

                <button type="submit" class="rn-btn primary">Save settings</button>
            </form>
            @endif
        </div>

        <aside class="rn-side-panel">
            <h3>Now</h3>

            <div class="rn-kv">
                <span>Court rate</span>
                <span>₱{{ number_format((float) $setting->court_rate, 2) }} / hour</span>
            </div>
            <div class="rn-kv">
                <span>Reschedule fee</span>
                <span>₱{{ number_format((float) $setting->reschedule_fee, 2) }}</span>
            </div>
            <div class="rn-kv">
                <span>Open play</span>
                <span>₱{{ number_format((float) $setting->open_play_fee, 2) }} / player</span>
            </div>
            <div class="rn-kv">
                <span>Open</span>
                <span>{{ hour_label($setting->open_hour) }}</span>
            </div>
            <div class="rn-kv">
                <span>Close</span>
                <span>{{ hour_label($setting->close_hour) }}</span>
            </div>

            <p class="rn-note">
                A new rate applies to new bookings only. Bookings already paid keep their amount.
            </p>
            <p class="rn-note">
                The first hour must be before the last hour. Every save is written to the audit log.
            </p>
        </aside>
    </div>
</x-staff-layout>
