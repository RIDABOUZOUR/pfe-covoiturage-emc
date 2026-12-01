<?php

namespace App\Domain\Trip;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Cycle de vie d'un trajet, piloté par le workflow « trip » (config/packages/workflow.yaml).
 * TranslatableInterface : EasyAdmin affiche le libellé français.
 */
enum TripStatus: string implements TranslatableInterface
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

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
