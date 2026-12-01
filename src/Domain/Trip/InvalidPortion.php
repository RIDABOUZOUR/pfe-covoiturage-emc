<?php

namespace App\Domain\Trip;

final class InvalidPortion extends \DomainException
{
    public function __construct(int $from, int $to, int $lastPosition)
    {
        parent::__construct(\sprintf(
            'Portion invalide (%d → %d) : la montée doit être avant la descente, entre les étapes 0 et %d.',
            $from,
            $to,
            $lastPosition,
        ));
    }
}
