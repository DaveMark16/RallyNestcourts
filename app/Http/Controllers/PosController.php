<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Item;
use App\Models\OpenPlayPlayer;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Setting;
use App\Models\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PosController extends Controller
{
    /**
     * The cart lives in the session. Prices are always read again from the
     * database, so a changed price or stock is never trusted from the browser.
     */
    public function index(Request $request): View
    {
        $lines = $this->priceLines();
        $showSales = $request->boolean('sales');

        return view('pos.index', [
            'items' => Item::query()
                ->where('is_active', true)
                ->where('is_sellable', true)
                ->orderBy('category')
                ->orderBy('name')
                ->get(),
            'lines' => $lines,
            'total' => round(array_sum(array_column($lines, 'line_total')), 2),
            'setting' => Setting::current(),
            'showSales' => $showSales,
            'todaySales' => $showSales
                ? Sale::query()->whereDate('sold_at', today())->orderByDesc('sold_at')->get()
                : collect(),
            // The receipt card opens once, right after a sale.
            'receipt' => session('receipt')
                ? Sale::query()->with('lines')->find(session('receipt'))
                : null,
        ]);
    }

    /**
     * Empty the sale. A held walk-in goes back to free.
     */
    public function clear(): RedirectResponse
    {
        foreach (session('pos_cart', []) as $line) {
            if (($line['kind'] ?? null) === 'court_fee') {
                Booking::query()
                    ->whereKey($line['booking_id'])
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled']);
            }
        }

        session()->forget('pos_cart');

        return back();
    }

    /**
     * Put the unpaid balance of an online booking (the 50% left after the
     * down payment) in the sale, once.
     */
    public function addBalance(Booking $booking): RedirectResponse
    {
        if ($booking->balanceDue() <= 0) {
            return redirect()->route('pos.index')->withErrors(['cart' => 'Booking '.$booking->reference.' has no balance to collect.']);
        }

        $cart = session('pos_cart', []);

        foreach ($cart as $line) {
            if (! empty($line['balance']) && (int) $line['booking_id'] === $booking->id) {
                return redirect()->route('pos.index');
            }
        }

        $cart[] = ['kind' => 'court_fee', 'booking_id' => $booking->id, 'balance' => true, 'quantity' => 1];
        session(['pos_cart' => $cart]);

        return redirect()->route('pos.index');
    }

    public function addItem(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer', Rule::exists('items', 'id')->where('is_active', true)->where('is_sellable', true)],
        ]);

        $cart = session('pos_cart', []);
        $cart[] = ['kind' => 'item', 'item_id' => (int) $data['item_id'], 'quantity' => 1];
        session(['pos_cart' => $cart]);

        return back();
    }

    /**
     * Change how many of one item the customer buys.
     */
    public function updateQuantity(Request $request, int $index): RedirectResponse
    {
        $data = $request->validate([
            'delta' => ['required', 'integer', 'in:-1,1'],
        ]);

        $cart = session('pos_cart', []);

        if (! isset($cart[$index]) || ($cart[$index]['kind'] ?? null) !== 'item') {
            return back();
        }

        $quantity = max(1, (int) ($cart[$index]['quantity'] ?? 1) + (int) $data['delta']);
        $item = Item::query()->find($cart[$index]['item_id'] ?? null);

        // A sale cannot go past the stock on hand.
        if ($item && ! $item->is_rental && $quantity > $item->stock) {
            return back()->withErrors([
                'cart' => $item->name.' has only '.$item->stock.' in stock.',
            ]);
        }

        $cart[$index]['quantity'] = $quantity;
        session(['pos_cart' => $cart]);

        return back();
    }

    public function removeLine(int $index): RedirectResponse
    {
        $cart = session('pos_cart', []);

        if (isset($cart[$index])) {
            $line = $cart[$index];

            // Removing the court fee releases the held slot.
            if ($line['kind'] === 'court_fee') {
                Booking::query()
                    ->whereKey($line['booking_id'])
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled']);
            }

            unset($cart[$index]);
            session(['pos_cart' => array_values($cart)]);
        }

        return back();
    }

    public function checkout(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', 'in:cash,ewallet'],
            'amount_received' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'ewallet_ref' => ['nullable', 'string', 'max:100'],
        ]);

        $lines = $this->priceLines();

        if ($lines === []) {
            return back()->withErrors(['cart' => 'The cart is empty.']);
        }

        $total = round(array_sum(array_column($lines, 'line_total')), 2);

        // An e-wallet payment must cover the total too, or the receipt shows a short sale as paid.
        if ((float) $data['amount_received'] < $total) {
            return back()->withErrors(['amount_received' => 'The amount received is less than the total.']);
        }

        $sale = DB::transaction(function () use ($lines, $total, $data, $request) {
            $sale = Sale::create([
                'receipt_no' => Sale::nextReceiptNo(),
                'source' => 'pos',
                'subtotal' => $total,
                'total' => $total,
                'payment_method' => $data['payment_method'],
                'amount_received' => $data['amount_received'],
                'change_due' => $data['payment_method'] === 'cash'
                    ? round((float) $data['amount_received'] - $total, 2)
                    : null,
                // A cash sale has no e-wallet reference.
                'ewallet_ref' => $data['payment_method'] === 'ewallet'
                    ? ($data['ewallet_ref'] ?? null)
                    : null,
                'sold_by' => $request->user()->id,
                'sold_at' => now(),
            ]);

            foreach ($lines as $line) {
                SaleLine::create([
                    'sale_id' => $sale->id,
                    'item_id' => $line['item_id'],
                    'kind' => $line['kind'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'line_total' => $line['line_total'],
                ]);

                if ($line['kind'] === 'item' && ! $line['rental']) {
                    $item = Item::query()->lockForUpdate()->find($line['item_id']);

                    if (! $item || $item->stock < $line['quantity']) {
                        throw ValidationException::withMessages([
                            'cart' => $line['description'].' does not have enough stock.',
                        ]);
                    }

                    $item->decrement('stock', $line['quantity']);

                    StockMovement::create([
                        'item_id' => $item->id,
                        'type' => 'sale',
                        'quantity' => -$line['quantity'],
                        'stock_after' => $item->stock,
                        'note' => 'Sale '.$sale->receipt_no,
                        'user_id' => $request->user()->id,
                    ]);
                }

                if ($line['kind'] === 'court_fee' && ! empty($line['balance'])) {
                    $booking = Booking::query()->whereKey($line['booking_id'])->lockForUpdate()->first();

                    // Another sale may have collected it since it was added.
                    if (! $booking || abs($booking->balanceDue() - $line['line_total']) > 0.005) {
                        throw ValidationException::withMessages([
                            'cart' => 'The balance for '.($booking?->reference ?? 'this booking').' was already collected or changed. Remove it and add it again.',
                        ]);
                    }

                    $booking->update(['balance_paid_at' => now()]);

                    AuditLog::record('booking.balance_paid', $booking, [
                        'reference' => $booking->reference,
                        'amount' => $line['line_total'],
                        'receipt_no' => $sale->receipt_no,
                    ]);
                } elseif ($line['kind'] === 'court_fee' && $line['booking_id']) {
                    $booking = Booking::query()->whereKey($line['booking_id'])->lockForUpdate()->first();

                    // The walk-in hold lasts 30 minutes. After that the slot is
                    // free again, so the sale must not confirm it.
                    if (! $booking || $booking->status !== 'pending'
                        || ($booking->hold_expires_at && $booking->hold_expires_at->isPast())) {
                        throw ValidationException::withMessages([
                            'cart' => 'The walk-in hold for '.($booking?->reference ?? 'this booking')
                                .' has ended. Add the walk-in again.',
                        ]);
                    }

                    $booking->update([
                        'status' => 'paid',
                        'paid_at' => now(),
                        'payment_method' => $data['payment_method'],
                    ]);
                }

                if ($line['kind'] === 'open_play_fee' && ! empty($line['player_id'])) {
                    OpenPlayPlayer::query()->whereKey($line['player_id'])->update([
                        'status' => 'paid',
                        'payment_method' => $data['payment_method'],
                        'checked_in_at' => now(),
                    ]);
                }
            }

            AuditLog::record('sale.completed', $sale, [
                'receipt_no' => $sale->receipt_no,
                'total' => $total,
                'payment_method' => $data['payment_method'],
            ]);

            return $sale;
        });

        session()->forget('pos_cart');

        return redirect()
            ->route('pos.index')
            ->with('receipt', $sale->id);
    }

    /**
     * @return list<array{kind: string, item_id: ?int, booking_id: ?int, description: string, sub: string, quantity: int, unit_price: float, line_total: float, rental: bool}>
     */
    private function priceLines(): array
    {
        $lines = [];

        foreach (session('pos_cart', []) as $line) {
            $quantity = max(1, (int) ($line['quantity'] ?? 1));

            if ($line['kind'] === 'open_play_fee') {
                $player = OpenPlayPlayer::query()->find($line['player_id'] ?? null);

                if (! $player || $player->status !== 'pending') {
                    continue;
                }

                // An online player already paid a down payment, so only the balance is due.
                $unit = $player->down_payment !== null
                    ? $player->balanceDue()
                    : round((float) ($line['unit_price'] ?? $player->amount), 2);

                $lines[] = [
                    'kind' => 'open_play_fee',
                    'item_id' => null,
                    'booking_id' => null,
                    'player_id' => $player->id,
                    'description' => $line['description'] ?? ('Open play · '.$player->name),
                    'sub' => 'Open play fee',
                    'quantity' => 1,
                    'unit_price' => $unit,
                    'line_total' => $unit,
                    'rental' => false,
                ];

                continue;
            }

            if ($line['kind'] === 'reschedule_fee') {
                $unit = round((float) ($line['unit_price'] ?? 0), 2);

                $lines[] = [
                    'kind' => 'reschedule_fee',
                    'item_id' => null,
                    'booking_id' => null,
                    'description' => $line['description'] ?? 'Reschedule fee',
                    'sub' => 'Reschedule fee',
                    'quantity' => 1,
                    'unit_price' => $unit,
                    'line_total' => $unit,
                    'rental' => false,
                ];

                continue;
            }

            if ($line['kind'] === 'court_fee' && ! empty($line['balance'])) {
                $booking = Booking::query()->with('court')->find($line['booking_id']);

                if (! $booking || $booking->balanceDue() <= 0) {
                    continue;
                }

                $unit = $booking->balanceDue();

                $lines[] = [
                    'kind' => 'court_fee',
                    'item_id' => null,
                    'booking_id' => $booking->id,
                    'balance' => true,
                    'description' => 'Balance '.$booking->reference.' · '.($booking->court?->name ?? 'Court').' · '
                        .$booking->booking_date->format('D, j M').' · '.hour_label($booking->start_hour),
                    'sub' => 'Online booking balance (50%)',
                    'quantity' => 1,
                    'unit_price' => $unit,
                    'line_total' => $unit,
                    'rental' => false,
                ];

                continue;
            }

            if ($line['kind'] === 'court_fee') {
                $booking = Booking::query()->with('court')->find($line['booking_id']);

                if (! $booking || $booking->status !== 'pending') {
                    continue;
                }

                $unit = (float) $booking->amount;
                $description = ($booking->court?->name ?? 'Court').' · '
                    .$booking->booking_date->format('D, j M').' · '
                    .hour_label($booking->start_hour).' to '
                    .hour_label($booking->start_hour + $booking->hours);

                $lines[] = [
                    'kind' => 'court_fee',
                    'item_id' => null,
                    'booking_id' => $booking->id,
                    'description' => $description,
                    'sub' => 'Walk-in court fee',
                    'quantity' => 1,
                    'unit_price' => $unit,
                    'line_total' => round($unit, 2),
                    'rental' => false,
                ];

                continue;
            }

            $item = Item::query()->find($line['item_id']);

            if (! $item) {
                continue;
            }

            $unit = (float) $item->price;

            $lines[] = [
                'kind' => 'item',
                'item_id' => $item->id,
                'booking_id' => null,
                'description' => $item->name,
                'sub' => $item->is_rental
                    ? 'Rental'
                    : '₱'.number_format($unit).' each',
                'quantity' => $quantity,
                'unit_price' => $unit,
                'line_total' => round($unit * $quantity, 2),
                'rental' => (bool) $item->is_rental,
            ];
        }

        return $lines;
    }
}
