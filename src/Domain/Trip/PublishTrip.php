<?php

namespace App\Domain\Trip;

use App\Entity\Trip;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Publie un trajet (US-08) : il est visible dans les recherches dès l'enregistrement.
 *
 * Chaque étape après le départ crée le tronçon qui y mène, avec son prix et une capacité égale
 * aux places proposées. La distance et la durée par la route sont enregistrées si elles ont pu être
 * calculées (US-28) ; sinon le trajet est publié quand même.
 */
final readonly class PublishTrip
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator,
        private ClockInterface $clock,
        private TripRouteCalculator $routes,
    ) {
    }

    /**
     * @throws InvalidTripPlan     si une règle de publication n'est pas respectée
     * @throws VehicleNotAvailable si le véhicule n'appartient pas au conducteur ou est archivé
     */
    public function __invoke(User $driver, TripData $data): Trip
    {
        $violations = $this->validator->validate($data);
        if (\count($violations) > 0) {
            throw new InvalidTripPlan($violations);
        }

        $vehicle = $data->vehicle;
        \assert(null !== $vehicle && null !== $data->seats);
        if ($vehicle->getOwner() !== $driver || $vehicle->isArchived()) {
            throw new VehicleNotAvailable();
        }

        // US-28 : avant toute écriture, les demandes HTTP éventuelles ne retiennent rien en base.
        $legs = $this->routes->legsFor($data);

        $trip = new Trip($driver, $vehicle, $data->seats, $this->clock->now());
        foreach (array_values($data->stops) as $i => $stop) {
            \assert(null !== $stop->city && null !== $stop->at);
            $trip->addStop($stop->city, $stop->at, 0 === $i ? null : $stop->priceCents);
        }
        $this->routes->apply($trip, $legs);

        $this->entityManager->persist($trip);
        $this->entityManager->flush();

        return $trip;
    }
}
