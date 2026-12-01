<?php

namespace App\Domain\Routing;

/**
 * US-28 : affichage d'une distance (« 173 km ») et d'une durée de route (« 2 h 05 », « 45 min »).
 */
final class RouteLabel
{
    public static function distance(int $meters): string
    {
        return \sprintf("%d\u{00A0}km", max(1, (int) round($meters / 1000)));
    }

    public static function duration(int $seconds): string
    {
        $minutes = max(1, (int) round($seconds / 60));
        if ($minutes < 60) {
            return \sprintf("%d\u{00A0}min", $minutes);
        }

        return \sprintf("%d\u{00A0}h\u{00A0}%02d", intdiv($minutes, 60), $minutes % 60);
    }
}
