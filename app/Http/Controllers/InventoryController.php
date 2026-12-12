<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Item;
use App\Models\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InventoryController extends Controller
{
    /**
     * The stock room. Stock numbers only change through the forms here, so
     * every change leaves a line in stock_movements.
     */
    public function index(Request $request): View
    {
        $items = Item::query()->orderBy('category')->orderBy('name')->get();
        $lowItems = $items->filter(fn (Item $item) => $item->isLow())->values();
        $lowOnly = $request->boolean('low');

        $panel = (string) $request->query('panel', 'in');
        $panel = in_array($panel, ['in', 'adjust', 'new', 'edit'], true) ? $panel : 'in';

        return view('inventory.index', [
            'items' => $items,
            'shown' => $lowOnly ? $lowItems : $items,
            'lowOnly' => $lowOnly,
            'lowCount' => $lowItems->count(),
            'lowNames' => $lowItems->pluck('name')->all(),
            'panel' => $panel,
            'editing' => $panel === 'edit' && $request->filled('item')
                ? $items->firstWhere('id', (int) $request->query('item'))
                : null,
            'categories' => $items->pluck('category')->unique()->sort()->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('items', 'name')],
            'category' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'reorder_level' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        $item = DB::transaction(function () use ($request, $data) {
            $item = Item::create([
                'name' => $data['name'],
                'category' => $data['category'],
                'price' => $data['price'],
                'stock' => $data['stock'],
                'reorder_level' => $data['reorder_level'],
                'is_sellable' => $request->boolean('is_sellable'),
                'is_rental' => $request->boolean('is_rental'),
                'is_active' => true,
            ]);

            if ($item->stock > 0) {
                StockMovement::create([
                    'item_id' => $item->id,
                    'type' => 'in',
                    'quantity' => $item->stock,
                    'stock_after' => $item->stock,
                    'note' => 'Opening stock',
                    'user_id' => $request->user()->id,
                ]);
            }

            AuditLog::record('item.created', $item, [
                'name' => $item->name,
                'stock' => $item->stock,
                'price' => (float) $item->price,
            ]);

            return $item;
        });

        return redirect()
            ->route('inventory.index')
            ->with('status', $item->name.' added with '.$item->stock.' in stock.');
    }

    /**
     * Price, category and flags are editable here. The stock number is not:
     * it changes only through the stock forms below.
     */
    public function update(Request $request, Item $item): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('items', 'name')->ignore($item->id)],
            'category' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'reorder_level' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        $item->update([
            'name' => $data['name'],
            'category' => $data['category'],
            'price' => $data['price'],
            'reorder_level' => $data['reorder_level'],
            'is_sellable' => $request->boolean('is_sellable'),
            'is_rental' => $request->boolean('is_rental'),
            'is_active' => $request->boolean('is_active'),
        ]);

        AuditLog::record('item.updated', $item, $item->only([
            'name', 'category', 'price', 'reorder_level', 'is_sellable', 'is_rental', 'is_active',
        ]));

        return redirect()
            ->route('inventory.index')
            ->with('status', $item->name.' saved.');
    }

    /**
     * Two modes: "in" adds the quantity to the stock, "adjust" sets the stock
     * to the counted number.
     */
    public function stock(Request $request, Item $item): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:in,adjust'],
            'quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $mode = (string) $data['mode'];
        $quantity = (int) $data['quantity'];

        if ($mode === 'in' && $quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'Enter at least 1 to add stock.',
            ]);
        }

        $after = DB::transaction(function () use ($request, $item, $mode, $quantity, $data) {
            $item = Item::query()->lockForUpdate()->findOrFail($item->id);

            $before = $item->stock;
            $after = $mode === 'in' ? $before + $quantity : $quantity;
            $delta = $after - $before;

            if ($delta === 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'The stock number did not change.',
                ]);
            }

            $item->update(['stock' => $after]);

            StockMovement::create([
                'item_id' => $item->id,
                'type' => $mode === 'in' ? 'in' : 'adjustment',
                'quantity' => $delta,
                'stock_after' => $after,
                'note' => ($data['note'] ?? null) ?: ($mode === 'in' ? 'Stock received' : 'Counted stock'),
                'user_id' => $request->user()->id,
            ]);

            AuditLog::record('stock.'.$mode, $item, [
                'item' => $item->name,
                'before' => $before,
                'after' => $after,
            ]);

            return $after;
        });

        $message = $mode === 'in'
            ? $quantity.' added to '.$item->name.'. Stock is now '.$after.'.'
            : $item->name.' counted at '.$after.'.';

        return redirect()->route('inventory.index')->with('status', $message);
    }

    /**
     * The stock panel on the inventory page picks the item in a dropdown, so it
     * posts to this route and then reuses the per-item stock logic.
     */
    public function stockFromPanel(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer', 'exists:items,id'],
        ]);

        return $this->stock($request, Item::query()->findOrFail((int) $data['item_id']));
    }

    public function movements(Request $request): View
    {
        $itemId = $request->integer('item');

        return view('inventory.movements', [
            'movements' => StockMovement::query()
                ->with(['item', 'user'])
                ->when($itemId > 0, fn ($query) => $query->where('item_id', $itemId))
                ->orderByDesc('id')
                ->paginate(50)
                ->withQueryString(),
            'items' => Item::query()->orderBy('category')->orderBy('name')->get(),
            'itemId' => $itemId,
        ]);
    }
}
