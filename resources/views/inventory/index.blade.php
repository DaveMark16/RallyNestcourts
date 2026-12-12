<x-staff-layout :title="__('Inventory')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Inventory</h1>
            <p class="rn-sub">Supplies and items sold at the counter</p>
        </div>
        <div class="rn-head-actions">
            <a class="rn-btn" href="{{ route('inventory.index', ['panel' => 'adjust', 'low' => $lowOnly ? 1 : null]) }}">Adjust stock</a>
            <a class="rn-btn" href="{{ route('inventory.index', ['panel' => 'new', 'low' => $lowOnly ? 1 : null]) }}">+ New item</a>
            <a class="rn-btn primary" href="{{ route('inventory.index', ['panel' => 'in', 'low' => $lowOnly ? 1 : null]) }}">Stock in</a>
        </div>
    </div>

    @if (session('status'))
        <div class="rn-flash">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="rn-err">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @if ($lowCount > 0)
        <div class="rn-card rn-low-banner">
            <span>
                <b>{{ $lowCount }} {{ $lowCount === 1 ? 'item is' : 'items are' }} low on stock:</b>
                {{ implode(', ', $lowNames) }}
            </span>
            @if ($lowOnly)
                <a class="rn-btn sm" href="{{ route('inventory.index', ['panel' => $panel]) }}">Show all items</a>
            @else
                <a class="rn-btn sm" href="{{ route('inventory.index', ['panel' => $panel, 'low' => 1]) }}">Show low stock</a>
            @endif
        </div>
    @endif

    <div class="rn-split">
        <div class="rn-card">
            <div class="rn-table-scroll">
                <table class="rn-table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Category</th>
                            <th class="c">In stock</th>
                            <th class="c">Reorder at</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th>Last updated</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($shown as $item)
                            <tr>
                                <td>
                                    <a class="rn-item-link" href="{{ route('inventory.index', ['panel' => 'edit', 'item' => $item->id]) }}">{{ $item->name }}</a>
                                    @unless ($item->is_active)
                                        <div class="rn-note">Inactive</div>
                                    @endunless
                                </td>
                                <td>
                                    {{ $item->category }}
                                    @if ($item->is_rental)
                                        <div class="rn-note">Rental</div>
                                    @endif
                                </td>
                                <td class="c">{{ $item->stock }}</td>
                                <td class="c">{{ $item->reorder_level }}</td>
                                <td>
                                    @if ($item->is_sellable || $item->is_rental)
                                        ₱{{ number_format((float) $item->price) }}
                                    @else
                                        Not sold
                                    @endif
                                </td>
                                <td>
                                    @if ($item->isLow())
                                        <span class="rn-badge warn">Low</span>
                                    @else
                                        <span class="rn-badge">OK</span>
                                    @endif
                                </td>
                                <td class="rn-note">{{ when_label($item->updated_at) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <span class="rn-note">
                                        {{ $lowOnly ? 'No item is low on stock.' : 'No items yet. Add the first item with "+ New item".' }}
                                    </span>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <aside class="rn-side-panel">
            @if ($panel === 'new')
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

                    <label class="rn-field">Reorder at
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

                    <button type="submit" class="rn-btn primary full">Add item</button>
                    <a class="rn-btn" href="{{ route('inventory.index', ['panel' => 'in']) }}">Cancel</a>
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

                    <label class="rn-field">Reorder at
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

                    <button type="submit" class="rn-btn primary full">Save item</button>
                    <a class="rn-btn" href="{{ route('inventory.index', ['panel' => 'in']) }}">Cancel</a>
                </form>
            @elseif ($panel === 'adjust')
                <h3>Adjust stock</h3>

                <form method="POST" action="{{ route('inventory.stock-panel') }}" class="rn-form">
                    @csrf
                    <input type="hidden" name="mode" value="adjust">

                    <label class="rn-field">Item
                        <select name="item_id" required>
                            <option value="">Select item</option>
                            @foreach ($items as $item)
                                <option value="{{ $item->id }}" @selected(old('item_id') == $item->id)>
                                    {{ $item->name }} ({{ $item->stock }} in stock)
                                </option>
                            @endforeach
                        </select>
                    </label>

                    <label class="rn-field">Counted stock
                        <input type="number" name="quantity" min="0" max="100000"
                               value="{{ old('quantity') }}" placeholder="16" required>
                    </label>

                    <label class="rn-field">Note
                        <input type="text" name="note" maxlength="200" value="{{ old('note') }}"
                               placeholder="Stock check, breakage, etc.">
                    </label>

                    <button type="submit" class="rn-btn primary full">Save counted stock</button>
                </form>

                <p class="rn-note">
                    Use this after a stock check. The number becomes the new stock.
                    Every change is saved as a stock movement and in the audit log.
                    See the <a href="{{ route('inventory.movements') }}">stock history</a>.
                </p>
            @else
                <h3>Stock in</h3>

                <form method="POST" action="{{ route('inventory.stock-panel') }}" class="rn-form">
                    @csrf
                    <input type="hidden" name="mode" value="in">

                    <label class="rn-field">Item
                        <select name="item_id" required>
                            <option value="">Select item</option>
                            @foreach ($items as $item)
                                <option value="{{ $item->id }}" @selected(old('item_id') == $item->id)>
                                    {{ $item->name }} ({{ $item->stock }} in stock)
                                </option>
                            @endforeach
                        </select>
                    </label>

                    <label class="rn-field">Quantity
                        <input type="number" name="quantity" min="1" max="100000"
                               value="{{ old('quantity') }}" placeholder="24" required>
                    </label>

                    <label class="rn-field">Note
                        <input type="text" name="note" maxlength="200" value="{{ old('note') }}"
                               placeholder="Delivery, supplier, etc.">
                    </label>

                    <button type="submit" class="rn-btn primary full">Save stock in</button>
                </form>

                <p class="rn-note">
                    Every change is saved as a stock movement and in the audit log.
                    See the <a href="{{ route('inventory.movements') }}">stock history</a>.
                </p>
            @endif
        </aside>
    </div>
</x-staff-layout>
