{{-- Terms popup: the form's Pay button (#rn-pay) opens it; only "Agree and pay" submits. Needs $down and $balance. --}}
        <dialog class="rn-dialog rn-terms-dialog" id="rn-terms" aria-labelledby="rn-terms-title"
                @if ($errors->has('agree')) data-open @endif>
            <h2 id="rn-terms-title">Booking terms</h2>
            <p class="rn-note">Please read these before you pay.</p>

            <div class="rn-terms-due">
                <div class="rn-kv"><span>Down payment now</span><span>₱{{ number_format($down, 2) }}</span></div>
                <div class="rn-kv"><span>Balance at the counter</span><span>₱{{ number_format($balance, 2) }}</span></div>
            </div>

            <div class="rn-terms-body" tabindex="0" aria-label="Booking terms">
                @include('customer.partials.terms')
            </div>

            <label class="rn-check">
                <input type="checkbox" name="agree" value="1" id="rn-agree" @checked(old('agree'))>
                <span>I have read and agree to the booking terms, and I understand the down payment is non-refundable.</span>
            </label>
            @error('agree') <div class="rn-err">{{ $message }}</div> @enderror

            <div class="rn-terms-actions">
                <button type="button" class="rn-btn" id="rn-terms-back">Back</button>
                <button type="submit" class="rn-btn primary" id="rn-terms-ok" disabled>Agree and pay</button>
            </div>
        </dialog>
    <script>
        (function () {
            var form = document.getElementById('rn-pay').form;
            var dialog = document.getElementById('rn-terms');
            var agree = document.getElementById('rn-agree');
            var ok = document.getElementById('rn-terms-ok');

            function sync() { ok.disabled = !agree.checked; }
            agree.addEventListener('change', sync);
            sync();

            // Pay opens the terms first; only "Agree and pay" sends the form.
            form.addEventListener('submit', function (e) {
                if (e.submitter === ok && agree.checked) return;
                e.preventDefault();
                if (form.reportValidity()) dialog.showModal();
            });
            document.getElementById('rn-terms-back').addEventListener('click', function () { dialog.close(); });
            dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
            if (dialog.hasAttribute('data-open')) dialog.showModal();
        })();
    </script>
