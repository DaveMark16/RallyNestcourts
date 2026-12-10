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
