<?php

use Carbon\CarbonInterface;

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
