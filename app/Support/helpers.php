<?php

use App\Models\Booking;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * The clock label for one slot hour, for example 5:00 AM or 12:00 PM.
 * Hour 24 means midnight at closing time.
 */
function hour_label(int $hour): string
{
    $hour %= 24;
    $clock = $hour % 12 === 0 ? 12 : $hour % 12;

    return $clock.':00 '.($hour < 12 ? 'AM' : 'PM');
}

/**
 * A short age for a timestamp, for example "Today, 2:10 PM", "3 days ago"
 * or "Last week".
 */
function when_label(?CarbonInterface $at): string
{
    if (! $at) {
        return '—';
    }

    if ($at->isToday()) {
        return 'Today, '.$at->format('g:i A');
    }

    if ($at->isYesterday()) {
        return 'Yesterday, '.$at->format('g:i A');
    }

    $days = (int) $at->copy()->startOfDay()->diffInDays(now()->startOfDay());

    if ($days <= 6) {
        return $days.' '.($days === 1 ? 'day' : 'days').' ago';
    }

    if ($days <= 13) {
        return 'Last week';
    }

    return $at->format('j M Y');
}

/**
 * What one booked slot says on the court grid, for example
 * "M. Reyes · Online · Paid" or "Walk-in · Cash".
 */
function booking_slot_label(Booking $booking): string
{
    $parts = [];

    if ($booking->customer_name && $booking->customer_name !== 'Walk-in') {
        $parts[] = $booking->customer_name;
    }

    $parts[] = $booking->source === 'walkin' ? 'Walk-in' : 'Online';

    if ($booking->source === 'walkin') {
        $method = match ($booking->payment_method) {
            'cash' => 'Cash',
            'ewallet' => 'E-wallet',
            default => null,
        };

        if ($method) {
            $parts[] = $method;
        } elseif ($booking->status === 'pending') {
            $parts[] = 'To pay';
        }
    } else {
        $parts[] = $booking->status === 'paid' ? 'Paid' : ucfirst($booking->status);
    }

    return implode(' · ', $parts);
}

/**
 * A date and an hour in one label, for example "Mon, 9 Dec · 5:00 PM".
 */
function slot_label(CarbonInterface $date, int $hour): string
{
    return $date->format('D, j M').' · '.hour_label($hour);
}

/**
 * Round steps for a chart axis, so the marks read 0, 2,000, 4,000 and so on.
 *
 * @return array{top: float, divisions: int, ticks: list<float>}
 */
function chart_axis(float $max, int $target = 4): array
{
    if ($max <= 0) {
        return ['top' => 0.0, 'divisions' => 1, 'ticks' => [0.0]];
    }

    $raw = $max / max(1, $target);
    $power = 10 ** floor(log10($raw));

    $step = 10 * $power;

    foreach ([1, 2, 2.5, 5, 10] as $multiple) {
        if ($multiple * $power >= $raw) {
            $step = $multiple * $power;
            break;
        }
    }

    $top = ceil($max / $step) * $step;
    $divisions = max(1, (int) round($top / $step));

    $ticks = [];

    for ($i = $divisions; $i >= 0; $i--) {
        $ticks[] = $top * $i / $divisions;
    }

    return ['top' => $top, 'divisions' => $divisions, 'ticks' => $ticks];
}

/**
 * A CSV cell that Excel or Sheets will not run as a formula. Staff can type
 * item and player names, and the owner opens these exports.
 */
function csv_cell(mixed $value): mixed
{
    if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'".$value;
    }

    return $value;
}

/**
 * One text value from the request. A crafted ?key[]=x array gives the
 * default instead of a server error.
 */
function text_input(Request $request, string $key, string $default = ''): string
{
    $value = $request->input($key, $default);

    return is_scalar($value) ? (string) $value : $default;
}
