<x-staff-layout :title="__('POS')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Point of sale</h1>
            <p class="rn-sub">Walk-in court fees, items and reschedule fees</p>
        </div>
        <a class="rn-btn" href="{{ route('pos.index', ['sales' => 1]) }}">Today's sales</a>
    </div>

    @error('cart')
        <div class="rn-err">{{ $message }}</div>
    @enderror
    @error('amount_received')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    @if ($showSales)
        <div class="rn-card">
            <h3>Today's sales</h3>

            @if ($todaySales->isEmpty())
                <p class="rn-note">No sale yet today.</p>
            @else
                <table class="rn-table">
                    <thead>
                        <tr>
                            <th>Receipt</th>
                            <th>Time</th>
                            <th>Payment</th>
                            <th class="r">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($todaySales as $sale)
                            <tr>
                                <td>{{ $sale->receipt_no }}</td>
                                <td>{{ $sale->sold_at?->format('g:i A') }}</td>
                                <td>{{ $sale->payment_method === 'cash' ? 'Cash' : 'E-wallet' }}</td>
                                <td class="r">₱{{ number_format((float) $sale->total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif

    <div class="rn-split">
        <div class="rn-pos">
            <form id="rn-pos-item-form" method="POST" action="{{ route('pos.items.add') }}">
                @csrf
            </form>

            <div class="rn-pos-filters">
                <div class="rn-tabs" id="rn-pos-tabs">
                    <button type="button" class="on" data-filter="all">All</button>
                    <button type="button" data-filter="fee">Court fees</button>
                    <button type="button" data-filter="item">Items</button>
                    <button type="button" data-filter="reschedule">Reschedule fees</button>
                </div>

                <label class="rn-field rn-pos-search">Search
                    <input type="search" id="rn-pos-search" placeholder="Item name" autocomplete="off">
                </label>
            </div>

            <div class="rn-pos-grid" id="rn-pos-grid">
                <a class="rn-pos-card" data-kind="fee" data-name="Court fee" href="{{ route('courts.index') }}">
                    <span class="rn-pos-kind">Court</span>
                    <span class="rn-pos-name">Court fee · 1 hr</span>
                    <span class="rn-pos-foot">
                        <span class="rn-pos-price">₱{{ number_format((float) $setting->court_rate) }}</span>
                        <span class="rn-pos-meta">From Today's courts</span>
                    </span>
                </a>

                <a class="rn-pos-card" data-kind="fee" data-name="Open play fee" href="{{ route('open-play.index') }}">
                    <span class="rn-pos-kind">Fee</span>
                    <span class="rn-pos-name">Open play · 1 player</span>
                    <span class="rn-pos-foot">
                        <span class="rn-pos-price">₱{{ number_format((float) $setting->open_play_fee) }}</span>
                        <span class="rn-pos-meta">From Open play</span>
                    </span>
                </a>

                @foreach ($items as $item)
                    @php
                        // A product photo sits in public/images/items/ and uses the item name.
                        $slug = \Illuminate\Support\Str::slug($item->name);
                        $photo = collect(['webp', 'png', 'jpg'])
                            ->map(fn ($ext) => 'images/items/'.$slug.'.'.$ext)
                            ->first(fn ($path) => file_exists(public_path($path)));

                        // A wide or square photo is shown whole. A tall one fills the strip.
                        $size = $photo ? @getimagesize(public_path($photo)) : null;
                        $wide = $size && ($size[0] / max(1, $size[1])) > 0.6;
                    @endphp
                    <button type="submit" form="rn-pos-item-form" name="item_id" value="{{ $item->id }}"
                            class="rn-pos-card{{ $photo ? ' media' : '' }}" data-kind="item" data-name="{{ $item->name }}">
                        @if ($photo)
                            <span class="rn-pos-thumb{{ $wide ? ' fit' : '' }}">
                                <img src="{{ asset($photo) }}" alt="">
                            </span>
                        @endif
                        <span class="rn-pos-main">
                            <span class="rn-pos-kind">{{ $item->is_rental ? 'Rental' : 'For sale' }}</span>
                            <span class="rn-pos-name">{{ $item->name }}</span>
                            <span class="rn-pos-foot">
                                <span class="rn-pos-price">₱{{ number_format((float) $item->price) }}</span>
                                @if ($item->is_rental)
                                    <span class="rn-pos-meta">Rental</span>
                                @elseif ($item->isLow())
                                    <span class="rn-pos-meta low">Low · {{ $item->stock }}</span>
                                @else
                                    <span class="rn-pos-meta">Stock {{ $item->stock }}</span>
                                @endif
                            </span>
                        </span>
                    </button>
                @endforeach

                <a class="rn-pos-card" data-kind="reschedule" data-name="Reschedule fee" href="{{ route('walkin-reschedule.index') }}">
                    <span class="rn-pos-kind">Fee</span>
                    <span class="rn-pos-name">Reschedule fee</span>
                    <span class="rn-pos-foot">
                        <span class="rn-pos-price">₱{{ number_format((float) $setting->reschedule_fee) }}</span>
                        <span class="rn-pos-meta">From Walk-in reschedule</span>
                    </span>
                </a>
            </div>

            <p class="rn-note">Sample items and prices. Manage them in Inventory and Settings.</p>
        </div>

        <aside class="rn-side-panel">
            <div class="rn-pos-head">
                <h3>Current sale</h3>
                @if (count($lines) > 0)
                    <form method="POST" action="{{ route('pos.lines.clear') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rn-linkbtn">Clear</button>
                    </form>
                @endif
            </div>

            @if (count($lines) === 0)
                <p class="rn-note">The sale is empty. Pick an item, or add a walk-in from Today's courts.</p>
            @else
                @foreach ($lines as $index => $line)
                    <div class="rn-sale-line">
                        <div class="rn-sale-body">
                            <div class="rn-sale-desc">{{ $line['description'] }}</div>
                            <div class="rn-sale-sub">{{ $line['sub'] }}</div>
                        </div>

                        @if ($line['kind'] === 'item')
                            <div class="rn-qty">
                                <form method="POST" action="{{ route('pos.lines.quantity', $index) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="delta" value="-1">
                                    <button type="submit" class="rn-qty-btn" aria-label="One less {{ $line['description'] }}"
                                            {{ $line['quantity'] <= 1 ? 'disabled' : '' }}>−</button>
                                </form>
                                <span>{{ $line['quantity'] }}</span>
                                <form method="POST" action="{{ route('pos.lines.quantity', $index) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="delta" value="1">
                                    <button type="submit" class="rn-qty-btn" aria-label="One more {{ $line['description'] }}">+</button>
                                </form>
                            </div>
                        @endif

                        <div class="rn-sale-right">
                            <b>₱{{ number_format($line['line_total']) }}</b>
                            <form method="POST" action="{{ route('pos.lines.remove', $index) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rn-sale-x" aria-label="Remove {{ $line['description'] }}">×</button>
                            </form>
                        </div>
                    </div>
                @endforeach

                <div class="rn-sale-rule"></div>

                <div class="rn-kv total">
                    <span>Total</span>
                    <b>₱{{ number_format($total) }}</b>
                </div>

                <form method="POST" action="{{ route('pos.checkout') }}" class="rn-form" id="rn-pos-checkout"
                      data-total="{{ number_format($total, 2, '.', '') }}">
                    @csrf

                    <div class="rn-field">Payment method
                        <div class="rn-seg">
                            <label>
                                <input type="radio" name="payment_method" value="cash" checked>
                                <span>Cash</span>
                            </label>
                            <label>
                                <input type="radio" name="payment_method" value="ewallet">
                                <span>E-wallet</span>
                            </label>
                        </div>
                    </div>

                    <label class="rn-field">Amount received (₱)
                        <input type="number" name="amount_received" id="rn-pos-received" step="0.01" min="0"
                               value="{{ number_format($total, 2, '.', '') }}">
                    </label>

                    <div class="rn-kv">
                        <span>Change</span>
                        <span id="rn-pos-change">₱0</span>
                    </div>

                    <label class="rn-field" id="rn-pos-ewallet" hidden>E-wallet reference (optional)
                        <input type="text" name="ewallet_ref" maxlength="100" placeholder="GCash reference">
                    </label>

                    <button type="submit" class="rn-btn primary block">Complete sale</button>
                </form>
            @endif
        </aside>
    </div>

    @if ($receipt)
        <div class="rn-overlay">
            <div class="rn-dialog rn-receipt" role="dialog" aria-modal="true" aria-label="Receipt {{ $receipt->receipt_no }}">
                <div class="rn-receipt-top">
                    <h3>Receipt {{ $receipt->receipt_no }}</h3>
                    <a class="rn-receipt-x" href="{{ route('pos.index') }}" aria-label="Close the receipt">×</a>
                </div>

                <div class="rn-receipt-brand">
                    <img src="{{ asset('images/rallynest-mark.jpg') }}" alt="">
                    <div>
                        <b>RallyNest Courts</b>
                        <span>Baguio District, Davao City</span>
                    </div>
                </div>

                <div class="rn-receipt-meta">
                    {{ $receipt->sold_at?->isToday() ? 'Today' : $receipt->sold_at?->format('D, j M') }},
                    {{ $receipt->sold_at?->format('g:i A') }} ·
                    {{ $receipt->payment_method === 'cash' ? 'Cash' : 'E-wallet' }}
                </div>

                <div class="rn-receipt-lines">
                    @foreach ($receipt->lines as $line)
                        <div class="rn-receipt-row">
                            <span>{{ $line->description }}{{ $line->quantity > 1 ? ' × '.$line->quantity : '' }}</span>
                            <span>₱{{ number_format((float) $line->line_total) }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="rn-receipt-rule"></div>

                <div class="rn-receipt-row"><span>Total</span><span>₱{{ number_format((float) $receipt->total) }}</span></div>
                <div class="rn-receipt-row"><span>Received</span><span>₱{{ number_format((float) $receipt->amount_received) }}</span></div>
                <div class="rn-receipt-row"><span>Change</span><span>₱{{ number_format((float) ($receipt->change_due ?? 0)) }}</span></div>

                <div class="rn-receipt-actions">
                    <button type="button" class="rn-btn" onclick="window.print()">Print</button>
                    <a class="rn-btn primary" href="{{ route('pos.index') }}">Done</a>
                </div>
            </div>
        </div>
    @endif

    @push('scripts')
        <script>
            (function () {
                // Filter the cards with the tabs and the search field.
                var tabs = document.querySelectorAll('#rn-pos-tabs button');
                var search = document.getElementById('rn-pos-search');
                var cards = document.querySelectorAll('#rn-pos-grid .rn-pos-card');
                var kind = 'all';

                function apply() {
                    var q = (search ? search.value : '').trim().toLowerCase();

                    cards.forEach(function (card) {
                        var okKind = kind === 'all' || card.dataset.kind === kind;
                        var okName = !q || card.dataset.name.toLowerCase().indexOf(q) !== -1;
                        card.hidden = !(okKind && okName);
                    });
                }

                tabs.forEach(function (tab) {
                    tab.addEventListener('click', function () {
                        tabs.forEach(function (other) { other.classList.remove('on'); });
                        tab.classList.add('on');
                        kind = tab.dataset.filter;
                        apply();
                    });
                });

                if (search) search.addEventListener('input', apply);

                // Change follows the amount received.
                var form = document.getElementById('rn-pos-checkout');
                if (!form) return;

                var received = document.getElementById('rn-pos-received');
                var change = document.getElementById('rn-pos-change');
                var total = Number(form.dataset.total);

                function peso(value) {
                    return '₱' + value.toLocaleString('en-US', { maximumFractionDigits: 2 });
                }

                function draw() {
                    change.textContent = peso(Math.max(0, (Number(received.value) || 0) - total));
                }

                received.addEventListener('input', draw);
                draw();

                // The e-wallet reference belongs to an e-wallet sale only.
                var ewallet = document.getElementById('rn-pos-ewallet');
                var methods = form.querySelectorAll('input[name="payment_method"]');

                function drawMethod() {
                    var picked = form.querySelector('input[name="payment_method"]:checked');
                    if (ewallet) ewallet.hidden = !picked || picked.value !== 'ewallet';
                }

                methods.forEach(function (input) { input.addEventListener('change', drawMethod); });
                drawMethod();
            })();
        </script>
    @endpush
</x-staff-layout>
