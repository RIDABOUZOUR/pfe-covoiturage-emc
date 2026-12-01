<?php

namespace App\Domain\Trip;

/**
 * Cycle de vie d'un trajet, piloté par le workflow « trip » (config/packages/workflow.yaml).
 */
enum TripStatus: string
{
    case Published = 'published';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Published => 'Publié',
            self::Cancelled => 'Annulé',
            self::Completed => 'Terminé',
        };
    }
}
