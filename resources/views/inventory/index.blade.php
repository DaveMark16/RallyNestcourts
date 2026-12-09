<x-staff-layout :title="__('Inventory')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Inventory</h1>
            <p class="rn-sub">Stock for the counter. Every change is written to the stock history.</p>
        </div>
        <div class="rn-head-actions">
            <a class="rn-btn" href="{{ route('inventory.movements') }}">Stock history</a>
            <a class="rn-btn primary" href="{{ route('inventory.index', ['new' => 1]) }}">New item</a>
        </div>
    </div>

    @if ($errors->any())
        <div class="rn-err">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="rn-cards">
        <div class="rn-card">
            <span class="rn-label">Items</span>
            <span class="rn-value">{{ $items->count() }}</span>
            <span class="rn-note">{{ $items->where('is_active', true)->count() }} active</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">For sale</span>
            <span class="rn-value">{{ $items->where('is_sellable', true)->count() }}</span>
            <span class="rn-note">{{ $items->where('is_rental', true)->count() }} for rent</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Low stock</span>
            <span class="rn-value">{{ $lowCount }}</span>
            <span class="rn-note">{{ $lowCount === 0 ? 'Nothing to reorder' : 'At or below the reorder level' }}</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Stock value</span>
            <span class="rn-value">₱{{ number_format($stockValue) }}</span>
            <span class="rn-note">Sellable items at their price</span>
        </div>
    </div>

    <div class="rn-split">
        <div class="rn-card">
            <h3>Stock</h3>

            <table class="rn-table">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Category</th>
                        <th class="r">Price</th>
                        <th class="c">Stock</th>
                        <th class="c">Reorder</th>
                        <th>Change stock</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>
                                <b>{{ $item->name }}</b>
                                <div class="rn-note">
                                    @if ($item->is_rental)
                                        Rental
                                    @elseif ($item->is_sellable)
                                        For sale
                                    @else
                                        Not for sale
                                    @endif
                                    @unless ($item->is_active)
                                        · Inactive
                                    @endunless
                                </div>
                            </td>
                            <td>{{ $item->category }}</td>
                            <td class="r">₱{{ number_format((float) $item->price, 2) }}</td>
                            <td class="c">
                                {{ $item->stock }}
                                @if ($item->isLow())
                                    <span class="rn-badge warn">Low</span>
                                @endif
                            </td>
                            <td class="c">{{ $item->reorder_level }}</td>
                            <td>
                                <form method="POST" action="{{ route('inventory.stock', $item) }}" class="rn-mini">
                                    @csrf
                                    <input type="number" name="quantity" min="0" max="100000"
                                           value="{{ $item->stock }}" aria-label="Stock number for {{ $item->name }}">
                                    <button type="submit" name="mode" value="in" class="rn-btn sm">Add</button>
                                    <button type="submit" name="mode" value="adjust" class="rn-btn sm">Set</button>
                                </form>
                            </td>
                            <td class="r">
                                <a class="rn-btn sm" href="{{ route('inventory.index', ['edit' => $item->id]) }}">Edit</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7"><span class="rn-note">No items yet. Add the first item on the right.</span></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <p class="rn-note">
                "Add" puts more stock in. "Set" records a counted stock, for example after a stock check.
            </p>
        </div>

        <aside class="rn-side-panel">
            @if ($creating)
                <h3>New item</h3>

                <form method="POST" action="{{ route('inventory.store') }}" class="rn-form">
                    @csrf

                    <label class="rn-field">Name
                        <input type="text" name="name" maxlength="100" value="{{ old('name') }}" required>
                    </label>

                    <label class="rn-field">Category
                        <input type="text" name="category" maxlength="50" list="rn-categories"
                               value="{{ old('category', 'Supplies') }}" required>
                        <datalist id="rn-categories">
                            @foreach ($categories as $category)
                                <option value="{{ $category }}"></option>
                            @endforeach
                        </datalist>
                    </label>

                    <label class="rn-field">Price (₱)
                        <input type="number" name="price" step="0.01" min="0" value="{{ old('price', '0') }}" required>
                    </label>

                    <label class="rn-field">Stock now
                        <input type="number" name="stock" min="0" value="{{ old('stock', '0') }}" required>
                    </label>

                    <label class="rn-field">Reorder level
                        <input type="number" name="reorder_level" min="0" value="{{ old('reorder_level', '0') }}" required>
                    </label>

                    <label class="rn-check">
                        <input type="checkbox" name="is_sellable" value="1" @checked(old('is_sellable', true))>
                        <span>Show this item in the POS</span>
                    </label>

                    <label class="rn-check">
                        <input type="checkbox" name="is_rental" value="1" @checked(old('is_rental'))>
                        <span>Rental (stock does not go down when sold)</span>
                    </label>

                    <button type="submit" class="rn-btn primary">Add item</button>
                    <a class="rn-btn" href="{{ route('inventory.index') }}">Cancel</a>
                </form>
            @elseif ($editing)
                <h3>Edit item</h3>

                <form method="POST" action="{{ route('inventory.update', $editing) }}" class="rn-form">
                    @csrf
                    @method('PATCH')

                    <label class="rn-field">Name
                        <input type="text" name="name" maxlength="100" value="{{ old('name', $editing->name) }}" required>
                    </label>

                    <label class="rn-field">Category
                        <input type="text" name="category" maxlength="50" list="rn-categories"
                               value="{{ old('category', $editing->category) }}" required>
                        <datalist id="rn-categories">
                            @foreach ($categories as $category)
                                <option value="{{ $category }}"></option>
                            @endforeach
                        </datalist>
                    </label>

                    <label class="rn-field">Price (₱)
                        <input type="number" name="price" step="0.01" min="0"
                               value="{{ old('price', number_format((float) $editing->price, 2, '.', '')) }}" required>
                    </label>

                    <label class="rn-field">Reorder level
                        <input type="number" name="reorder_level" min="0"
                               value="{{ old('reorder_level', $editing->reorder_level) }}" required>
                    </label>

                    <label class="rn-check">
                        <input type="checkbox" name="is_sellable" value="1" @checked(old('is_sellable', $editing->is_sellable))>
                        <span>Show this item in the POS</span>
                    </label>

                    <label class="rn-check">
                        <input type="checkbox" name="is_rental" value="1" @checked(old('is_rental', $editing->is_rental))>
                        <span>Rental</span>
                    </label>

                    <label class="rn-check">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing->is_active))>
                        <span>Active</span>
                    </label>

                    <button type="submit" class="rn-btn primary">Save item</button>
                    <a class="rn-btn" href="{{ route('inventory.index') }}">Cancel</a>
                </form>
            @else
                <h3>Stock</h3>
                <p class="rn-note">
                    Each row has a number box. "Add" puts more stock in. "Set" records a counted stock.
                </p>
                <div class="rn-kv">
                    <span>Items</span>
                    <span>{{ $items->count() }}</span>
                </div>
                <div class="rn-kv">
                    <span>Low stock</span>
                    <span>{{ $lowCount }}</span>
                </div>
                <div class="rn-kv">
                    <span>Stock value</span>
                    <span>₱{{ number_format($stockValue) }}</span>
                </div>
                <a class="rn-btn" href="{{ route('inventory.index', ['new' => 1]) }}">New item</a>
            @endif
        </aside>
    </div>

    <div class="rn-card">
        <h3>Last stock changes</h3>

        @if ($recent->isEmpty())
            <p class="rn-note">No stock change yet.</p>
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
                    @foreach ($recent as $movement)
                        <tr>
                            <td>{{ $movement->created_at->format('j M, g:i A') }}</td>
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
        @endif

        <a class="rn-btn sm" href="{{ route('inventory.movements') }}">All stock changes</a>
    </div>
</x-staff-layout>
