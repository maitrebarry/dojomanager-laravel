<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Libellé d'une période d'un ou plusieurs jours : « 20/03/2027 », « 20 → 21/03/2027 », « 31/03 → 01/04/2027 ». */
class DateRange
{
    public static function label(?CarbonInterface $start, ?CarbonInterface $end): ?string
    {
        if (! $start) {
            return $end?->format('d/m/Y');
        }
        if (! $end || $end->lte($start)) {
            return $start->format('d/m/Y');
        }
        $from = match (true) {
            $start->isSameMonth($end) => $start->format('d'),
            $start->isSameYear($end) => $start->format('d/m'),
            default => $start->format('d/m/Y'),
        };

        return $from . ' → ' . $end->format('d/m/Y');
    }
}
