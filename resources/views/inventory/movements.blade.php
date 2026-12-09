<x-staff-layout :title="__('Stock history')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Stock history</h1>
            <p class="rn-sub">Every stock change, newest first.</p>
        </div>
        <a class="rn-btn" href="{{ route('inventory.index') }}">Back to inventory</a>
    </div>

    <form method="GET" action="{{ route('inventory.movements') }}" class="rn-filters">
        <label class="rn-field">Item
            <select name="item">
                <option value="">All items</option>
                @foreach ($items as $item)
                    <option value="{{ $item->id }}" @selected($itemId === $item->id)>{{ $item->name }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="rn-btn primary">Show</button>
        <a class="rn-btn" href="{{ route('inventory.movements') }}">Reset</a>
    </form>

    <div class="rn-card">
        @if ($movements->isEmpty())
            <p class="rn-note">No stock change for this filter.</p>
        @else
            <table class="rn-table">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Item</th>
                        <th>Type</th>
                        <th class="r">Change</th>
                        <th class="r">Stock after</th>
                        <th>Note</th>
                        <th>By</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($movements as $movement)
                        <tr>
                            <td>{{ $movement->created_at->format('j M Y, g:i A') }}</td>
                            <td>{{ $movement->item?->name ?? 'Removed item' }}</td>
                            <td>{{ ucfirst($movement->type) }}</td>
                            <td class="r">{{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}</td>
                            <td class="r">{{ $movement->stock_after }}</td>
                            <td>{{ $movement->note }}</td>
                            <td>{{ $movement->user?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="rn-pager">
                <span class="rn-note">
                    Showing {{ $movements->firstItem() }}–{{ $movements->lastItem() }} of {{ $movements->total() }}
                </span>
                <span class="rn-head-actions">
                    @if ($movements->previousPageUrl())
                        <a class="rn-btn sm" href="{{ $movements->previousPageUrl() }}">Previous</a>
                    @endif
                    @if ($movements->nextPageUrl())
                        <a class="rn-btn sm" href="{{ $movements->nextPageUrl() }}">Next</a>
                    @endif
                </span>
            </div>
        @endif
    </div>
</x-staff-layout>
