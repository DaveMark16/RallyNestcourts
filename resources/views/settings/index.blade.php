<x-staff-layout :title="__('Settings')">
    @php
        $canEdit = auth()->user()->role === 'owner';
    @endphp

    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Settings</h1>
            <p class="rn-sub">Prices, courts and opening hours</p>
        </div>
    </div>


    <div class="rn-split">
        <div class="rn-card">
            <form method="POST" action="{{ route('settings.update') }}" class="rn-form">
                @csrf
                @method('PATCH')

                <h3>Prices</h3>

                <div class="rn-field-row">
                    <label class="rn-field">Court rate per hour (₱)
                        <input type="number" name="court_rate" step="0.01" min="0"
                               value="{{ old('court_rate', number_format((float) $setting->court_rate, 2, '.', '')) }}"
                               required @disabled(! $canEdit)>
                    </label>

                    <label class="rn-field">Reschedule fee (₱)
                        <input type="number" name="reschedule_fee" step="0.01" min="0"
                               value="{{ old('reschedule_fee', number_format((float) $setting->reschedule_fee, 2, '.', '')) }}"
                               required @disabled(! $canEdit)>
                    </label>

                    <label class="rn-field">Open play fee per player (₱)
                        <input type="number" name="open_play_fee" step="0.01" min="0"
                               value="{{ old('open_play_fee', number_format((float) $setting->open_play_fee, 2, '.', '')) }}"
                               required @disabled(! $canEdit)>
                    </label>
                </div>

                <h3>Courts and hours</h3>

                <div class="rn-field-row">
                    <label class="rn-field">Number of courts
                        <select name="courts" required @disabled(! $canEdit)>
                            @for ($count = 1; $count <= 8; $count++)
                                <option value="{{ $count }}" @selected((int) old('courts', $courtCount) === $count)>
                                    {{ $count }}
                                </option>
                            @endfor
                        </select>
                    </label>

                    <label class="rn-field">Opens
                        <select name="open_hour" required @disabled(! $canEdit)>
                            @for ($hour = 0; $hour <= 23; $hour++)
                                <option value="{{ $hour }}" @selected((int) old('open_hour', $setting->open_hour) === $hour)>
                                    {{ hour_label($hour) }}
                                </option>
                            @endfor
                        </select>
                    </label>

                    <label class="rn-field">Closes
                        <select name="close_hour" required @disabled(! $canEdit)>
                            @for ($hour = 1; $hour <= 24; $hour++)
                                <option value="{{ $hour }}" @selected((int) old('close_hour', $setting->close_hour) === $hour)>
                                    {{ hour_label($hour) }}
                                </option>
                            @endfor
                        </select>
                    </label>
                </div>

                <h3>BIR invoice details</h3>
                <p class="rn-sub">Printed on every counter and online invoice. Copy them from the BIR Certificate of Registration (Form 2303).</p>

                <div class="rn-field-row">
                    <label class="rn-field">Registered name
                        <input type="text" name="registered_name" maxlength="150"
                               value="{{ old('registered_name', $setting->registered_name) }}" @disabled(! $canEdit)>
                    </label>

                    <label class="rn-field">TIN with branch code
                        <input type="text" name="tin" maxlength="20" placeholder="000-000-000-00000"
                               value="{{ old('tin', $setting->tin) }}" @disabled(! $canEdit)>
                    </label>
                </div>
                @error('tin') <div class="rn-err">{{ $message }}</div> @enderror

                <label class="rn-field">Registered business address
                    <input type="text" name="business_address" maxlength="255"
                           value="{{ old('business_address', $setting->business_address) }}" @disabled(! $canEdit)>
                </label>

                <label class="rn-field">BIR permit line (Acknowledgment Certificate or PTU number, date issued)
                    <input type="text" name="invoice_permit" maxlength="200"
                           value="{{ old('invoice_permit', $setting->invoice_permit) }}" @disabled(! $canEdit)>
                </label>

                <label class="rn-check">
                    <input type="hidden" name="vat_registered" value="0">
                    <input type="checkbox" name="vat_registered" value="1"
                           @checked(old('vat_registered', $setting->vat_registered)) @disabled(! $canEdit)>
                    <span>VAT-registered (shows 12% VAT apart on invoices; leave off for non-VAT)</span>
                </label>

                @if ($canEdit)
                    <div class="rn-head-actions">
                        <button type="submit" class="rn-btn primary">Save settings</button>
                        <a class="rn-btn" href="{{ route('settings.index') }}">Discard changes</a>
                    </div>
                @else
                    <p class="rn-note">Only the owner can change these values.</p>
                @endif
            </form>
        </div>

        <aside class="rn-side-panel">
            <h3>Why this matters</h3>

            <p class="rn-note">
                The court grid, booking page, POS and reports all read these values.
                So adding a third court or changing prices needs no code change.
                Try {{ $courtCount + 1 }} courts, then open Today's courts or the
                customer booking page.
            </p>
        </aside>
    </div>
</x-staff-layout>
