<?php

namespace App\Tests\Unit\Domain\Booking;

use App\Domain\Booking\BookingReference;
use PHPUnit\Framework\TestCase;

/**
 * US-15 : chaque réservation reçoit une référence unique, facile à dicter.
 */
final class BookingReferenceTest extends TestCase
{
    public function testLaReferenceAUnFormatCourtSansCaracteresAmbigus(): void
    {
        for ($i = 0; $i < 200; ++$i) {
            $reference = BookingReference::generate();
            self::assertMatchesRegularExpression(BookingReference::PATTERN, $reference);
            self::assertDoesNotMatchRegularExpression('/[01OI]/', substr($reference, 3));
        }
    }

    public function testDeuxReferencesTireesSontDifferentes(): void
    {
        $references = array_map(static fn (): string => BookingReference::generate(), range(1, 1000));

        self::assertCount(1000, array_unique($references));
    }
}
