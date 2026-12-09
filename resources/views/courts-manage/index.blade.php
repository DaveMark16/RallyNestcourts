<x-staff-layout :title="__('Courts')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Courts</h1>
            <p class="rn-sub">Add a court, rename one, or close it.</p>
        </div>
        <span class="rn-badge">Owner only</span>
    </div>

    @if (session('status'))
        <div class="rn-flash">{{ session('status') }}</div>
    @endif

    <div class="rn-split">
        <div class="rn-card">
            <h3>Courts</h3>

            <table class="rn-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Order</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($courts as $court)
                        <tr>
                            <td>
                                <form method="POST" action="{{ route('courts-manage.update', $court) }}" class="rn-inline">
                                    @csrf
                                    @method('PATCH')
                                    <input type="text" name="name" value="{{ $court->name }}" maxlength="50" required>
                                    <input type="number" name="sort_order" value="{{ $court->sort_order }}" min="0" max="100" style="width:60px">
                                    <select name="is_active">
                                        <option value="1" @selected($court->is_active)>Active</option>
                                        <option value="0" @selected(! $court->is_active)>Inactive</option>
                                    </select>
                                    <button type="submit" class="rn-btn sm">Save</button>
                                </form>
                            </td>
                            <td>{{ $court->sort_order }}</td>
                            <td>
                                @if ($court->is_active)
                                    <span class="rn-badge green">Active</span>
                                @else
                                    <span class="rn-badge warn">Inactive</span>
                                @endif
                            </td>
                            <td></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <aside class="rn-side-panel">
            <h3>Add a court</h3>

            <form method="POST" action="{{ route('courts-manage.store') }}" class="rn-form">
                @csrf
                <label class="rn-field">Name
                    <input type="text" name="name" maxlength="50" placeholder="Court 3" required>
                </label>
                <label class="rn-field">Order
                    <input type="number" name="sort_order" min="0" max="100" value="{{ $courts->count() + 1 }}">
                </label>
                <label class="rn-check">
                    <input type="checkbox" name="is_active" value="1" checked>
                    <span>Active</span>
                </label>
                <button type="submit" class="rn-btn primary">Add court</button>
            </form>
        </aside>
    </div>
</x-staff-layout>
