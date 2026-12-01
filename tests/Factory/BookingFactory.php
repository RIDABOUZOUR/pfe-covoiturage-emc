<?php

namespace App\Tests\Factory;

use App\Domain\Booking\BookingReference;
use App\Domain\Booking\BookingStatus;
use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des réservations sans passer par BookTrip, en occupant les places des tronçons comme lui.
 * Attributs : trip, passenger, from, to (positions ; par défaut le trajet complet), seats, status.
 *
 * @extends PersistentObjectFactory<Booking>
 */
final class BookingFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Booking::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'trip' => TripFactory::new(),
            'passenger' => UserFactory::new(),
            'from' => 0,
            'to' => null,
            'seats' => 1,
            'status' => BookingStatus::Confirmed,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Booking {
            $trip = $attributes['trip'];
            \assert($trip instanceof Trip);
            $passenger = $attributes['passenger'];
            \assert($passenger instanceof User);
            $from = $attributes['from'];
            $to = $attributes['to'] ?? \count($trip->getStops()) - 1;
            $seats = $attributes['seats'];

            $price = 0;
            foreach (\array_slice($trip->getSegments(), $from, $to - $from) as $segment) {
                $segment->reserve($seats);
                $price += $segment->getPriceCents();
            }
            $booking = new Booking(
                BookingReference::generate(),
                $trip,
                $passenger,
                $trip->getStops()[$from],
                $trip->getStops()[$to],
                $seats,
                $price * $seats,
                Uuid::v4()->toRfc4122(),
                Clock::get()->now(),
            );
            $booking->setStatus($attributes['status']);

            return $booking;
        });
    }
}
