<x-staff-layout :title="__('POS')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">POS</h1>
            <p class="rn-sub">Court fees and items in one sale. Stock goes down when the sale completes.</p>
        </div>
        <a class="rn-btn" href="{{ route('courts.index') }}">Today's courts</a>
    </div>

    @error('cart')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <div class="rn-split">
        <div class="rn-card">
            <h3>Current sale</h3>

            @if (count($lines) === 0)
                <p class="rn-note">The cart is empty. Add a walk-in from Today's courts, or pick an item on the right.</p>
            @else
                <table class="rn-table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th class="c">Qty</th>
                            <th class="r">Price</th>
                            <th class="r">Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $index => $line)
                            <tr>
                                <td>{{ $line['description'] }}</td>
                                <td class="c">{{ $line['quantity'] }}</td>
                                <td class="r">₱{{ number_format($line['unit_price'], 2) }}</td>
                                <td class="r">₱{{ number_format($line['line_total'], 2) }}</td>
                                <td class="r">
                                    <form method="POST" action="{{ route('pos.lines.remove', $index) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rn-btn sm">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="rn-total">
                    <span>Total</span>
                    <span>₱{{ number_format($total, 2) }}</span>
                </div>

                <form method="POST" action="{{ route('pos.checkout') }}" class="rn-form">
                    @csrf

                    <label class="rn-field">Payment method
                        <select name="payment_method">
                            <option value="cash">Cash</option>
                            <option value="ewallet">E-wallet</option>
                        </select>
                    </label>

                    <label class="rn-field">Amount received
                        <input type="number" name="amount_received" step="0.01" min="0"
                               value="{{ number_format($total, 2, '.', '') }}">
                    </label>
                    @error('amount_received')
                        <div class="rn-err">{{ $message }}</div>
                    @enderror

                    <label class="rn-field">E-wallet reference (optional)
                        <input type="text" name="ewallet_ref" maxlength="100" placeholder="GCash reference">
                    </label>

                    <button type="submit" class="rn-btn primary">Complete sale</button>
                </form>
            @endif
        </div>

        <aside class="rn-side-panel">
            <h3>Items</h3>

            @forelse ($items as $item)
                <div class="rn-item">
                    <div>
                        <b>{{ $item->name }}</b>
                        <span class="rn-note">{{ $item->category }} · {{ $item->stock }} in stock{{ $item->is_rental ? ' · rental' : '' }}</span>
                    </div>
                    <div class="rn-item-right">
                        <span>₱{{ number_format((float) $item->price) }}</span>
                        <form method="POST" action="{{ route('pos.items.add') }}">
                            @csrf
                            <input type="hidden" name="item_id" value="{{ $item->id }}">
                            <button type="submit" class="rn-btn sm">Add</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="rn-note">No items yet. Add stock in the Inventory module.</p>
            @endforelse
        </aside>
    </div>
</x-staff-layout>
