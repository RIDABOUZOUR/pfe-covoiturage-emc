<?php

namespace App\Domain\Trip;

use Symfony\Component\Validator\Constraints as Assert;

/** US-12 : saisie de l'annulation, un motif facultatif transmis aux passagers. */
final class CancelTripData
{
    public const MAX_REASON_LENGTH = 300;

    #[Assert\Length(max: self::MAX_REASON_LENGTH, maxMessage: 'Le motif fait au plus {{ limit }} caractères.')]
    public ?string $reason = null;
}
