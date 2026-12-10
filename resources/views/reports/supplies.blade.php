<x-staff-layout :title="__('Supply report')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Supply report</h1>
            <p class="rn-sub">Stock that came in, stock that left, and what is left now.</p>
        </div>
        <span class="rn-head-actions">
            <a class="rn-btn"
               href="{{ route('reports.supplies', ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'export' => 'csv']) }}">
                Export CSV
            </a>
            <button type="button" class="rn-btn" onclick="window.print()">Print</button>
            <a class="rn-btn"
               href="{{ route('reports.sales', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">
                Sales report
            </a>
        </span>
    </div>

    <form method="GET" action="{{ route('reports.supplies') }}" class="rn-filters">
        <label class="rn-field">From
            <input type="date" name="from" value="{{ $from->toDateString() }}">
        </label>
        <label class="rn-field">To
            <input type="date" name="to" value="{{ $to->toDateString() }}">
        </label>
        <button type="submit" class="rn-btn primary">Show</button>
        <a class="rn-btn" href="{{ route('reports.supplies') }}">Today</a>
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
            <span class="rn-label">Received</span>
            <span class="rn-value">{{ $received }}</span>
            <span class="rn-note">Stock added in these dates</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Sold</span>
            <span class="rn-value">{{ $sold }}</span>
            <span class="rn-note">Pieces sold at the counter</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Count changes</span>
            <span class="rn-value">{{ $adjustments }}</span>
            <span class="rn-note">Pieces gained or lost at a count</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Low stock now</span>
            <span class="rn-value">{{ $lowCount }}</span>
            <span class="rn-note">{{ $lowCount === 0 ? 'Nothing to reorder' : 'At or below the reorder level' }}</span>
        </div>
    </div>

    <div class="rn-card">
        <h3>By item</h3>

        @if ($rows->isEmpty())
            <p class="rn-note">No item yet. Add stock in the Inventory module.</p>
        @else
            <table class="rn-table">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Category</th>
                        <th class="r">Received</th>
                        <th class="r">Sold</th>
                        <th class="r">Other out</th>
                        <th class="r">Count change</th>
                        <th class="r">Stock now</th>
                        <th class="c">Reorder</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>
                                <b>{{ $row['item']->name }}</b>
                                @unless ($row['item']->is_active)
                                    <span class="rn-badge">Inactive</span>
                                @endunless
                            </td>
                            <td>{{ $row['item']->category }}</td>
                            <td class="r">{{ $row['received'] }}</td>
                            <td class="r">{{ $row['sold'] }}</td>
                            <td class="r">{{ $row['other_out'] }}</td>
                            <td class="r">
                                {{ $row['adjustment'] > 0 ? '+' : '' }}{{ $row['adjustment'] }}
                            </td>
                            <td class="r">
                                {{ $row['item']->stock }}
                                @if ($row['item']->isLow())
                                    <span class="rn-badge warn">Low</span>
                                @endif
                            </td>
                            <td class="c">{{ $row['item']->reorder_level }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <p class="rn-note">
                "Count change" is the difference when staff set the stock to a counted number.
            </p>
        @endif
    </div>
</x-staff-layout>
