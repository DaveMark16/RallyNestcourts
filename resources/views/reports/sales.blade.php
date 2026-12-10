<x-staff-layout :title="__('Sales report')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Sales report</h1>
            <p class="rn-sub">Money taken at the counter for the dates below.</p>
        </div>
        <span class="rn-head-actions">
            <a class="rn-btn"
               href="{{ route('reports.sales', ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'export' => 'csv']) }}">
                Export CSV
            </a>
            <button type="button" class="rn-btn" onclick="window.print()">Print</button>
            <a class="rn-btn"
               href="{{ route('reports.supplies', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">
                Supply report
            </a>
        </span>
    </div>

    <form method="GET" action="{{ route('reports.sales') }}" class="rn-filters">
        <label class="rn-field">From
            <input type="date" name="from" value="{{ $from->toDateString() }}">
        </label>
        <label class="rn-field">To
            <input type="date" name="to" value="{{ $to->toDateString() }}">
        </label>
        <button type="submit" class="rn-btn primary">Show</button>
        <a class="rn-btn" href="{{ route('reports.sales') }}">Today</a>
    </form>

    @error('from')
        <div class="rn-err">{{ $message }}</div>
    @enderror
    @error('to')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <p class="rn-note">
        {{ $from->format('j M Y') }} to {{ $to->format('j M Y') }}
    </p>

    <div class="rn-cards">
        <div class="rn-card">
            <span class="rn-label">Total sales</span>
            <span class="rn-value">₱{{ number_format($total, 2) }}</span>
            <span class="rn-note">{{ $count }} {{ $count === 1 ? 'sale' : 'sales' }}</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Cash</span>
            <span class="rn-value">₱{{ number_format($cash, 2) }}</span>
            <span class="rn-note">Paid at the counter</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">E-wallet</span>
            <span class="rn-value">₱{{ number_format($ewallet, 2) }}</span>
            <span class="rn-note">GCash and other wallets</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Average sale</span>
            <span class="rn-value">
                ₱{{ number_format($count > 0 ? $total / $count : 0, 2) }}
            </span>
            <span class="rn-note">Total divided by sales</span>
        </div>
    </div>

    <div class="rn-row">
        <div class="rn-card">
            <h3>Receipts</h3>

            @if ($sales->isEmpty())
                <p class="rn-note">No sale for these dates.</p>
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
                        @foreach ($sales as $sale)
                            <tr>
                                <td>{{ $sale->receipt_no }}</td>
                                <td>{{ $sale->sold_at->format('j M, g:i A') }}</td>
                                <td>{{ $sale->payment_method === 'cash' ? 'Cash' : 'E-wallet' }}</td>
                                <td class="r">₱{{ number_format((float) $sale->total, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @if ($count > $sales->count())
                    <p class="rn-note">Showing the latest {{ $sales->count() }} of {{ $count }} sales.</p>
                @endif
            @endif
        </div>

        <div class="rn-card">
            <h3>Where the money came from</h3>

            <div class="rn-kv">
                <span>Court fees</span>
                <span>₱{{ number_format($courtFees, 2) }}</span>
            </div>
            <div class="rn-kv">
                <span>Items</span>
                <span>₱{{ number_format($itemSales, 2) }}</span>
            </div>
            <div class="rn-kv">
                <span>Reschedule fees</span>
                <span>₱{{ number_format($rescheduleFees, 2) }}</span>
            </div>
            <div class="rn-kv">
                <span>Open play fees</span>
                <span>₱{{ number_format($openPlayFees, 2) }}</span>
            </div>
            <div class="rn-kv">
                <span>Total</span>
                <span>₱{{ number_format($total, 2) }}</span>
            </div>

            <h3>Top items</h3>

            @if ($topItems->isEmpty())
                <p class="rn-note">No item sold for these dates.</p>
            @else
                @foreach ($topItems as $line)
                    <div class="rn-kv">
                        <span>{{ $line->description }} × {{ $line->qty }}</span>
                        <span>₱{{ number_format((float) $line->total, 2) }}</span>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</x-staff-layout>
